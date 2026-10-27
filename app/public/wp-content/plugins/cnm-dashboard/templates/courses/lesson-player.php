<?php
/**
 * Student Lesson Player Template
 *
 * Implements approved shared visual system for lesson playback,
 * notes persistence, server-side evaluated checkpoints, and contextual doubts.
 *
 * @var array  $lesson         Lesson data including course, progress, and navigation.
 * @var array  $courseOutline  Full course outline with sections and lessons.
 * @var string $savedNote      Existing student note for this lesson.
 * @var int    $studentId      Target student identifier.
 * @var string $stream_url     Signed media delivery endpoint URL.
 * @var string $rest_nonce     WordPress REST API nonce.
 * @var array  $checkpoint     Checkpoint payload with questions and active attempt.
 * @var array  $doubts         List of doubts linked to this lesson.
 */

$progress = $lesson['progress'] ?? [];
$isCompleted = !empty($progress['is_completed']);
$lastPosition = (int) ($progress['last_position_seconds'] ?? 0);
$coveragePercent = (float) ($progress['coverage_percent'] ?? 0.0);
$legacyProgress = (float) ($progress['legacy_progress_percent'] ?? 0.0);
$provenance = (string) ($progress['provenance'] ?? '');
$threshold = (int) ($lesson['effective_completion_threshold_pct'] ?? 85);
$duration = (int) ($lesson['duration_seconds'] ?? 0);
// No invented fallback: an unconfigured duration is shown as unknown and earns no coverage server-side.
$durationLabel = $duration > 0 ? gmdate('i:s', $duration) : '--:--';

$nextLesson = $lesson['next_lesson'] ?? null;
$prevLesson = $lesson['previous_lesson'] ?? null;

$productCode = strtoupper((string) ($lesson['product_code'] ?? 'RECONNECT'));
$subjectName = strtoupper((string) ($lesson['subject_name'] ?? '')); // no invented subject
$courseTitle = $lesson['course_title'] ?? 'Course';

// Flatten outline lessons for "In this chapter" sidebar navigation
$allCourseLessons = [];
if (!empty($courseOutline['sections'])) {
    foreach ($courseOutline['sections'] as $sec) {
        foreach ($sec['lessons'] ?? [] as $sl) {
            $allCourseLessons[] = $sl;
        }
    }
}
if (!empty($courseOutline['unsectioned_lessons'])) {
    foreach ($courseOutline['unsectioned_lessons'] as $ul) {
        $allCourseLessons[] = $ul;
    }
}
if (empty($allCourseLessons)) {
    $allCourseLessons = [$lesson];
}
?>
<div class="cnm-lms-player-container" data-lesson-id="<?php echo esc_attr($lesson['id']); ?>" data-student-id="<?php echo esc_attr($studentId); ?>" data-threshold="<?php echo esc_attr($threshold); ?>" data-saved-position="<?php echo esc_attr($lastPosition); ?>" data-is-completed="<?php echo $isCompleted ? '1' : '0'; ?>" data-coverage-percent="<?php echo esc_attr($coveragePercent); ?>">
    <!-- Top Header -->
    <div class="title-row">
        <div>
            <div class="eyebrow"><?php echo esc_html($productCode); ?><?php if ($subjectName !== ''): ?> / <?php echo esc_html($subjectName); ?><?php endif; ?></div>
            <h1><?php echo esc_html($lesson['title']); ?></h1>
            <p><?php echo esc_html($courseTitle); ?><?php if (!empty($lesson['topic_name'])): ?> · <?php echo esc_html($lesson['topic_name']); ?><?php endif; ?></p>
        </div>
        <div class="date">
            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/' . ($lesson['course_id'] ?? ''))); ?>">← Course Outline</a>
        </div>
    </div>

    <!-- Main Grid -->
    <div class="grid">
        <!-- Left: Video Viewport & Interaction Tabs -->
        <div class="stack">
            <!-- Video Player Card -->
            <div class="card" style="padding: 0; overflow: hidden; background: #000; border: 1px solid var(--line);">
                <div id="cnm-video-wrapper" style="position: relative; width: 100%; aspect-ratio: 16 / 9; background: #000; display: flex; flex-direction: column;">
                    <video id="cnm-lms-video-element"
                        src="<?php echo esc_url($stream_url ?? ''); ?>"
                        playsinline
                        preload="metadata"
                        style="width: 100%; flex: 1; min-height: 0; background: #000; object-fit: contain; display: block;"
                    ></video>

                    <!-- Player Controls Bar -->
                    <div class="cnm-player-controls-bar" style="background: #141715; border-top: 1px solid var(--line); padding: 10px 18px;">
                        <!-- Scrubber Track -->
                        <div id="cnm-scrubber-track" style="height: 6px; width: 100%; background: #2c302c; border-radius: 3px; position: relative; cursor: pointer; margin-bottom: 8px;">
                            <div id="cnm-scrubber-fill" style="height: 100%; width: <?php echo esc_attr($duration > 0 ? min(100, max(0, ($lastPosition / $duration) * 100)) : 0); ?>%; background: var(--gold); border-radius: 3px; transition: width 0.1s linear;"></div>
                        </div>

                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                            <div style="display: flex; align-items: center; gap: 14px;">
                                <button type="button" id="cnm-btn-toggle-play" class="btn" style="padding: 4px 12px; font-size: 12px;">
                                    <span>▶ Play</span>
                                </button>
                                <span id="cnm-time-readout" style="color: var(--muted); font-size: 12px; font-family: monospace;">
                                    <?php echo esc_html(gmdate('i:s', $lastPosition)); ?> / <?php echo esc_html($durationLabel); ?>
                                </span>
                            </div>
                            <div style="display: flex; align-items: center; gap: 10px;">
                                <span id="cnm-completion-badge" class="tag <?php echo $isCompleted ? 'gold' : ''; ?>">
                                    <?php echo $isCompleted ? '✓ Completed' : round($coveragePercent) . '% watched (Req: ' . $threshold . '%)'; ?>
                                </span>
                                <?php if (!$isCompleted && in_array($provenance, ['legacy_unvalidated', 'migrated_validated'], true) && $legacyProgress > 0): ?>
                                    <span id="cnm-legacy-provenance-badge" class="tag" style="background: rgba(255,255,255,0.06); color: var(--muted);" title="Historical unvalidated progress: <?php echo esc_attr(round($legacyProgress)); ?>%">
                                        Legacy: <?php echo esc_html(round($legacyProgress)); ?>% (Unvalidated)
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div id="cnm-playback-status" role="status" aria-live="polite" class="mini" style="display: none; margin-top: 8px; color: #f0b36b;"></div>
                        <?php if (empty($stream_url)): ?>
                            <div class="mini" style="margin-top: 8px; color: #f0b36b;">No video is configured for this lesson yet. Progress cannot be recorded.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Interaction Tabs Card -->
            <div class="card">
                <div class="tabs" id="cnm-lesson-tabs">
                    <button type="button" class="active" data-tab="key-idea">Key idea</button>
                    <button type="button" data-tab="notes">My notes</button>
                    <button type="button" data-tab="checkpoint">Checkpoint</button>
                </div>

                <!-- Tab Pane 1: Key Idea -->
                <div class="cnm-tab-pane" id="pane-key-idea">
                    <h3><?php echo esc_html($lesson['title']); ?></h3>
                    <?php if (!empty($lesson['description'])): ?>
                        <div style="color: var(--muted); line-height: 1.7; margin: 12px 0 20px;">
                            <?php echo wp_kses_post($lesson['description']); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($lesson['resource_url'])): ?>
                        <div style="background: #111610; border: 1px solid var(--line); border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <small style="letter-spacing: 0.5px; text-transform: uppercase;">Protected Study Material</small>
                                <div style="font-weight: 600; color: var(--text); margin-top: 2px;">
                                    📄 <?php echo esc_html($lesson['resource_title'] ?: ($lesson['title'] . ' Notes')); ?>
                                </div>
                            </div>
                            <a href="<?php echo esc_url($lesson['resource_url']); ?>" target="_blank" rel="noopener noreferrer" class="btn" style="padding: 6px 12px; font-size: 12px;">
                                View PDF ↗
                            </a>
                        </div>
                    <?php endif; ?>

                    <div style="border-top: 1px solid var(--line); padding-top: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                        <div class="mini">
                            Duration: <strong style="color: var(--text);"><?php echo esc_html($durationLabel); ?></strong> · 
                            Threshold: <strong style="color: var(--text);"><?php echo esc_html($threshold); ?>%</strong>
                        </div>
                        <div>
                            <?php if ($isCompleted): ?>
                                <span class="tag gold" style="font-size: 12px; padding: 6px 14px;">✓ Lesson Completed</span>
                            <?php else: ?>
                                <button type="button" id="cnm-btn-complete-lesson" class="btn primary" style="opacity: <?php echo ($coveragePercent >= $threshold) ? '1' : '0.5'; ?>;" <?php echo ($coveragePercent < $threshold) ? 'disabled' : ''; ?>>
                                    Mark Lesson Completed
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Tab Pane 2: My Notes -->
                <div class="cnm-tab-pane" id="pane-notes" style="display: none;">
                    <label for="cnm-student-note" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text);">A note for your next revision</label>
                    <textarea id="cnm-student-note" rows="5" placeholder="Record your key takeaways, formula variations, or questions to revisit..." style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 12px; margin-bottom: 12px; font-family: inherit; font-size: 13px; box-sizing: border-box;"><?php echo esc_textarea($savedNote ?? ''); ?></textarea>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span id="cnm-note-status" class="mini"></span>
                        <button type="button" id="cnm-btn-save-note" class="btn primary">Save note</button>
                    </div>
                </div>

                <!-- Tab Pane 3: Checkpoint -->
                <?php
                $chk = $checkpoint ?? null;
                $chkAttempt = $chk['active_attempt'] ?? null;
                $isChkCompleted = !empty($chkAttempt) && ($chkAttempt['status'] ?? '') === 'completed';
                $savedAnswers = !empty($chkAttempt['saved_answers']) && is_array($chkAttempt['saved_answers']) ? $chkAttempt['saved_answers'] : [];
                $detailedResults = !empty($chkAttempt['detailed_results']) && is_array($chkAttempt['detailed_results']) ? $chkAttempt['detailed_results'] : [];
                ?>
                <div class="cnm-tab-pane" id="pane-checkpoint" style="display: none;">
                    <?php if (!$chk): ?>
                        <div style="text-align: center; padding: 32px 16px;">
                            <h3>No Checkpoint Available</h3>
                            <p class="mini">This lesson does not currently have an assigned checkpoint diagnostic.</p>
                        </div>
                    <?php else: ?>
                        <!-- Checkpoint Header -->
                        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--line); padding-bottom: 14px; margin-bottom: 18px; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <h3 id="cnm-checkpoint-title" style="margin: 0;"><?php echo esc_html($chk['title']); ?></h3>
                                <p class="mini" style="margin: 4px 0 0;">Topic Diagnostic &amp; Conceptual Validation Checkpoint</p>
                            </div>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <span class="tag">Passing: <?php echo esc_html($chk['passing_percentage']); ?>%</span>
                                <span class="tag">Questions: <?php echo esc_html($chk['total_questions']); ?></span>
                                <span id="cnm-checkpoint-status-badge" class="tag <?php echo $isChkCompleted ? 'gold' : ''; ?>">
                                    <?php echo $isChkCompleted ? 'Completed' : (!empty($savedAnswers) ? 'Resumed' : 'Ready'); ?>
                                </span>
                            </div>
                        </div>

                        <div id="cnm-checkpoint-error-box" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 10px 14px; font-size: 13px; margin-bottom: 16px;"></div>
                        <div id="cnm-checkpoint-success-box" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 10px 14px; font-size: 13px; margin-bottom: 16px;"></div>

                        <!-- Results Panel (Visible if completed or after submit) -->
                        <div id="cnm-checkpoint-results-panel" style="<?php echo $isChkCompleted ? 'display: block;' : 'display: none;'; ?> margin-bottom: 24px;">
                            <div class="card" style="background: #111610; border: 1px solid var(--line); margin-bottom: 20px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px;">
                                    <div>
                                        <small>Earned Score</small>
                                        <div class="metric" style="margin: 4px 0;">
                                            <span id="cnm-result-score-percent"><?php echo esc_html($chkAttempt['score_percentage'] ?? 0); ?></span>%
                                            <span style="font-size: 14px; color: var(--muted);">(<span id="cnm-result-correct-count"><?php echo esc_html($chkAttempt['correct_count'] ?? 0); ?></span> / <span id="cnm-result-total-count"><?php echo esc_html($chkAttempt['total_questions'] ?? 0); ?></span> correct)</span>
                                        </div>
                                    </div>
                                    <div>
                                        <?php 
                                        $passed = !empty($chkAttempt) && ((float)($chkAttempt['score_percentage'] ?? 0) >= (float)($chk['passing_percentage'] ?? 80));
                                        ?>
                                        <span id="cnm-result-outcome-badge" class="tag <?php echo $passed ? 'gold' : ''; ?>" style="font-size: 13px; padding: 6px 14px; font-weight: 700;">
                                            <?php echo $passed ? '✓ PASSED' : '✕ NEEDS REVIEW'; ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <!-- Detailed Review Breakdown -->
                            <div id="cnm-checkpoint-results-list" style="display: flex; flex-direction: column; gap: 14px;">
                                <?php if (!empty($detailedResults)): ?>
                                    <?php foreach ($detailedResults as $qResult): 
                                        $qId = $qResult['question_id'];
                                        $isQCorrect = !empty($qResult['is_correct']);
                                        $userAns = $qResult['student_answer'] ?? '—';
                                        $correctAns = $qResult['correct_answer'] ?? '';
                                    ?>
                                        <div class="card" style="background: #141715; border-left: 3px solid <?php echo $isQCorrect ? 'var(--green)' : 'var(--gold)'; ?>;">
                                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 8px;">
                                                <strong>Question #<?php echo esc_html($qResult['order_index'] ?? $qId); ?></strong>
                                                <span class="tag <?php echo $isQCorrect ? '' : 'gold'; ?>"><?php echo $isQCorrect ? 'Correct' : 'Incorrect'; ?></span>
                                            </div>
                                            <div style="font-size: 13px; margin-bottom: 8px;"><?php echo esc_html($qResult['question_text'] ?? $qResult['prompt'] ?? ''); ?></div>
                                            <div class="mini">
                                                Your answer: <strong style="color: var(--text);"><?php echo esc_html($userAns); ?></strong> · 
                                                Correct: <strong style="color: var(--gold);"><?php echo esc_html($correctAns); ?></strong>
                                            </div>
                                            <?php if (!empty($qResult['explanation'])): ?>
                                                <div class="feedback" style="margin-top: 10px; font-size: 12px;">
                                                    <?php echo esc_html($qResult['explanation']); ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!$isQCorrect): ?>
                                                <div style="margin-top: 12px;">
                                                    <button type="button" class="btn sm cnm-btn-add-revision" data-question-id="<?php echo esc_attr($qId); ?>" data-attempt-id="<?php echo esc_attr($chkAttempt['id'] ?? 0); ?>" data-checkpoint-id="<?php echo esc_attr($chk['id'] ?? 0); ?>" style="font-size: 12px; padding: 6px 14px; background: rgba(245, 158, 11, 0.1); border: 1px solid var(--gold); color: var(--gold);">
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

                                <div id="cnm-quiz-questions-list" style="display: flex; flex-direction: column; gap: 20px; margin-bottom: 24px;">
                                    <?php foreach ($chk['questions'] as $qIdx => $q): 
                                        $qId = (int) $q['id'];
                                        $selectedChoice = $savedAnswers[$qId] ?? null;
                                    ?>
                                        <div class="cnm-quiz-question-box" data-question-id="<?php echo esc_attr($qId); ?>">
                                            <div style="font-weight: 600; margin-bottom: 10px; color: var(--text);">
                                                <?php echo esc_html($qIdx + 1); ?>. <?php echo esc_html($q['question_text'] ?? $q['prompt'] ?? ''); ?>
                                            </div>
                                            <div style="display: flex; flex-direction: column; gap: 8px;">
                                                <?php foreach ($q['choices'] as $ch): 
                                                    $isSel = ($selectedChoice === $ch['id']);
                                                ?>
                                                    <label class="answer <?php echo $isSel ? 'selected' : ''; ?>" style="display: flex; align-items: center; gap: 10px; cursor: pointer;">
                                                        <input type="radio" name="checkpoint_q_<?php echo esc_attr($qId); ?>" value="<?php echo esc_attr($ch['id']); ?>" <?php echo $isSel ? 'checked' : ''; ?> class="cnm-quiz-choice-input" style="accent-color: var(--gold); cursor: pointer;">
                                                        <strong style="color: var(--gold);"><?php echo esc_html($ch['id']); ?>.</strong>
                                                        <span><?php echo esc_html($ch['text']); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>

                                <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid var(--line); padding-top: 16px; flex-wrap: wrap; gap: 12px;">
                                    <div id="cnm-checkpoint-save-status" class="mini">
                                        <?php echo !empty($savedAnswers) ? 'Answers restored from previous save.' : 'Select your choices above.'; ?>
                                    </div>
                                    <div style="display: flex; gap: 10px;">
                                        <button type="button" id="cnm-btn-save-checkpoint-progress" class="btn">
                                            💾 Save Progress
                                        </button>
                                        <button type="button" id="cnm-btn-retry-checkpoint-submit" class="btn" style="display: none; background: #eab308; color: #000;">
                                            🔄 Retry Submission
                                        </button>
                                        <button type="submit" id="cnm-btn-submit-checkpoint" class="btn primary">
                                            Submit Checkpoint →
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="section-note" style="margin-top: 24px;">
                    Lesson coverage records exposure. Your checkpoint gives separate evidence of understanding.
                </div>
            </div>
        </div>

        <!-- Right Stack: Chapter Navigation & Doubts -->
        <div class="stack">
            <!-- Chapter Syllabus Navigation -->
            <div class="card">
                <div class="section-head" style="margin-bottom: 12px;">
                    <h3>In this chapter</h3>
                </div>
                <div class="lesson-nav">
                    <?php foreach ($allCourseLessons as $idx => $cLesson): 
                        $cId = (int) $cLesson['id'];
                        $isSelected = ($cId === (int) $lesson['id']);
                        $isLessonDone = !empty($cLesson['is_completed']);
                        $cDuration = (int) ($cLesson['duration_seconds'] ?? 0);
                    ?>
                        <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $cId)); ?>" class="btn text <?php echo $isSelected ? 'selected' : ''; ?>" style="display: flex; justify-content: space-between; align-items: center; width: 100%; text-align: left; padding: 14px 10px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? '#292e24' : 'transparent'; ?>; text-decoration: none;">
                            <span style="font-size: 13px;">
                                <?php if ($isLessonDone): ?>✓ <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                                <?php echo esc_html($cLesson['title']); ?>
                            </span>
                            <?php if ($cDuration > 0): ?>
                                <small style="color: var(--muted);"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
                            <?php endif; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Contextual Doubt Creation -->
            <div class="card">
                <div class="section-head" style="margin-bottom: 8px;">
                    <h3>Something unclear?</h3>
                </div>
                <p class="mini" style="margin: 0 0 14px 0;">Your question stays linked to this lesson, so your tutor has the context.</p>
                <button type="button" id="cnm-btn-toggle-ask-doubt" class="btn text" style="font-weight: 600; padding: 0;">Ask a doubt →</button>

                <div id="cnm-doubt-form-box" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line);">
                    <div id="cnm-doubt-form-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 8px; font-size: 12px; margin-bottom: 10px;"></div>
                    <div id="cnm-doubt-form-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 8px; font-size: 12px; margin-bottom: 10px;"></div>

                    <input type="text" id="cnm-doubt-title-input" placeholder="Title / Core question..." style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; font-size: 12px; box-sizing: border-box;">
                    
                    <div style="margin-bottom: 8px;">
                        <select id="cnm-doubt-reference-type" style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 6px 10px; font-size: 12px;">
                            <option value="general">General Concept</option>
                            <option value="video_timestamp">Current Video Timestamp</option>
                        </select>
                    </div>

                    <textarea id="cnm-doubt-content-input" placeholder="Describe the formula, calculation, or step where you are stuck..." rows="3" style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; font-size: 12px; box-sizing: border-box;"></textarea>

                    <div style="display: flex; justify-content: flex-end; gap: 8px;">
                        <button type="button" id="cnm-btn-cancel-doubt" class="btn" style="padding: 5px 12px; font-size: 12px;">Cancel</button>
                        <button type="button" id="cnm-btn-submit-doubt" class="btn primary" style="padding: 5px 14px; font-size: 12px;">Submit Doubt</button>
                    </div>
                </div>

                <!-- Existing Doubts List -->
                <div id="cnm-doubts-list-container" style="margin-top: 16px; display: flex; flex-direction: column; gap: 10px;">
                    <?php if (!empty($doubts)): ?>
                        <?php foreach ($doubts as $d): ?>
                            <div class="cnm-doubt-row" style="background: #111610; border: 1px solid var(--line); border-radius: 6px; padding: 10px 12px; font-size: 12px;">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px;">
                                    <strong style="color: var(--text);"><?php echo esc_html($d['title']); ?></strong>
                                    <span class="tag" style="font-size: 9px;"><?php echo esc_html(strtoupper($d['status'])); ?></span>
                                </div>
                                <p class="mini" style="margin: 0;"><?php echo esc_html(wp_strip_all_tags(mb_strimwidth($d['content'], 0, 70, '...'))); ?></p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
window.cnm_rest = { nonce: '<?php echo esc_js($rest_nonce ?? wp_create_nonce("wp_rest")); ?>' };

document.addEventListener('DOMContentLoaded', function() {
    var playerWrapper = document.querySelector('.cnm-lms-player-container');
    if (!playerWrapper) return;

    var video = document.getElementById('cnm-lms-video-element');
    var playBtn = document.getElementById('cnm-btn-toggle-play');
    var completeBtn = document.getElementById('cnm-btn-complete-lesson');
    var scrubberFill = document.getElementById('cnm-scrubber-fill');
    var scrubberTrack = document.getElementById('cnm-scrubber-track');
    var timeReadout = document.getElementById('cnm-time-readout');
    var completionBadge = document.getElementById('cnm-completion-badge');
    var playbackStatus = document.getElementById('cnm-playback-status');

    var lessonId = parseInt(playerWrapper.getAttribute('data-lesson-id'), 10);
    var studentId = parseInt(playerWrapper.getAttribute('data-student-id'), 10);
    var threshold = parseInt(playerWrapper.getAttribute('data-threshold'), 10);
    var savedPosition = parseInt(playerWrapper.getAttribute('data-saved-position') || '0', 10);
    var isCompleted = playerWrapper.getAttribute('data-is-completed') === '1';
    var restNonce = (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '');

    // ------------------------------------------------------------------
    // Playback heartbeats
    // Every heartbeat carries a per-page playback session id and an increasing
    // sequence number. Requests are serialized so the server sees them in order.
    // The server decides what counts as watched coverage; the client never
    // reports coverage, only media position and the event that produced it.
    // ------------------------------------------------------------------
    var playbackSessionId = 'pb_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);
    var heartbeatSeq = 0;
    var heartbeatChain = Promise.resolve();
    var lastHeartbeatTime = 0;
    var lastPlayPos = 0;
    var segmentOpen = false;
    var accessLost = false;
    var mediaFailed = false;

    function formatTime(s) {
        if (isNaN(s) || s < 0 || !isFinite(s)) s = 0;
        var mins = Math.floor(s / 60);
        var secs = Math.floor(s % 60);
        return (mins < 10 ? '0' : '') + mins + ':' + (secs < 10 ? '0' : '') + secs;
    }

    function setStatus(msg, tone) {
        if (!playbackStatus) return;
        if (!msg) { playbackStatus.style.display = 'none'; playbackStatus.textContent = ''; playbackStatus.removeAttribute('data-state'); return; }
        playbackStatus.textContent = msg;
        playbackStatus.setAttribute('data-state', tone || 'warning');
        playbackStatus.style.color = tone === 'error' ? '#f87171' : '#f0b36b';
        playbackStatus.style.display = 'block';
    }

    function setCompleteEnabled(enabled) {
        if (!completeBtn || isCompleted) return;
        completeBtn.disabled = !enabled;
        completeBtn.style.opacity = enabled ? '1' : '0.5';
        completeBtn.style.cursor = enabled ? 'pointer' : 'not-allowed';
    }

    function handleAccessLost() {
        accessLost = true;
        segmentOpen = false;
        if (video && !video.paused) video.pause();
        if (playBtn) playBtn.disabled = true;
        setCompleteEnabled(false);
        setStatus('Your access to this lesson is no longer active. Playback progress is not being saved.', 'error');
    }

    // fixedPos: position captured earlier (pre-seek flush); otherwise read when the request is actually sent.
    function enqueueHeartbeat(eventName, fixedPos) {
        if (accessLost || mediaFailed || !video) return heartbeatChain;
        lastHeartbeatTime = Date.now();
        heartbeatChain = heartbeatChain.then(function() {
            if (accessLost) return;
            var pos = (typeof fixedPos === 'number') ? fixedPos : video.currentTime;
            var dur = video.duration;
            heartbeatSeq += 1;
            return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/progress', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    position_seconds: Math.round((pos || 0) * 100) / 100,
                    duration_seconds: (dur && isFinite(dur)) ? Math.round(dur) : 0,
                    student_id: studentId,
                    telemetry: {
                        event: eventName,
                        session_id: playbackSessionId,
                        seq: heartbeatSeq,
                        playback_rate: video.playbackRate || 1
                    }
                })
            }).then(function(res) {
                if (res.status === 401 || res.status === 403) { handleAccessLost(); return null; }
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            }).then(function(data) {
                if (!data) return;
                if (!data.success || !data.progress) throw new Error('Progress was not acknowledged');
                var covPct = parseFloat(data.progress.coverage_percent !== undefined ? data.progress.coverage_percent : data.progress.progress_percent) || 0;
                if (!isCompleted && completionBadge) {
                    completionBadge.textContent = Math.round(covPct) + '% watched (Req: ' + threshold + '%)';
                }
                setCompleteEnabled(covPct >= threshold);
                if (playbackStatus && playbackStatus.getAttribute('data-state') === 'save-failed') setStatus('');
            }).catch(function() {
                // No optimistic update: the badge keeps the last value the server confirmed. Unsaved outage coverage is not credited.
                setStatus('Progress could not be saved. Watched time during connection loss is not credited. Please check your connection before continuing.', 'warning');
                if (playbackStatus) playbackStatus.setAttribute('data-state', 'save-failed');
            });
        });
        return heartbeatChain;
    }

    if (video) {
        video.addEventListener('loadedmetadata', function() {
            var dur = video.duration || 0;
            if (savedPosition > 0 && savedPosition < dur) {
                video.currentTime = savedPosition;
                lastPlayPos = savedPosition;
            }
            if (timeReadout) timeReadout.textContent = formatTime(video.currentTime) + ' / ' + formatTime(dur);
        });

        video.addEventListener('error', function() {
            mediaFailed = true;
            segmentOpen = false;
            if (playBtn) playBtn.disabled = true;
            setStatus('This video could not be loaded. No progress is being recorded. Please reload the page or try again later.', 'error');
        });

        video.addEventListener('play', function() {
            if (playBtn) playBtn.innerHTML = '<span>⏸ Pause</span>';
            segmentOpen = true;
            lastPlayPos = video.currentTime;
            enqueueHeartbeat('play');
        });

        video.addEventListener('pause', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            if (video.seeking) return; // seek handling below closes the segment
            if (video.ended) return;   // the 'ended' handler closes the final segment
            if (segmentOpen) enqueueHeartbeat('pause');
            segmentOpen = false;
        });

        video.addEventListener('seeking', function() {
            // Close the segment actually played before the jump, at the last observed play position.
            if (segmentOpen) enqueueHeartbeat('playback', lastPlayPos);
        });

        video.addEventListener('seeked', function() {
            lastPlayPos = video.currentTime;
            if (timeReadout) timeReadout.textContent = formatTime(video.currentTime) + ' / ' + formatTime(video.duration);
            enqueueHeartbeat('seek');
            segmentOpen = !video.paused;
        });

        video.addEventListener('timeupdate', function() {
            var cur = video.currentTime;
            var dur = video.duration;
            if (!dur || isNaN(dur) || dur <= 0) return;
            if (scrubberFill) scrubberFill.style.width = Math.min(100, (cur / dur) * 100) + '%';
            if (timeReadout) timeReadout.textContent = formatTime(cur) + ' / ' + formatTime(dur);
            if (video.seeking || video.paused) return;
            lastPlayPos = cur;
            if (segmentOpen && (Date.now() - lastHeartbeatTime > 4000)) enqueueHeartbeat('playback');
        });

        video.addEventListener('ended', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            if (segmentOpen) enqueueHeartbeat('ended');
            segmentOpen = false;
        });

        video.addEventListener('click', function() {
            if (video.paused) { video.play(); } else { video.pause(); }
        });
    }

    if (playBtn && video) {
        playBtn.addEventListener('click', function() {
            if (mediaFailed || accessLost) return;
            if (video.paused) {
                var p = video.play();
                if (p && p.catch) p.catch(function() { setStatus('Playback could not start. Please try again.', 'error'); });
            } else {
                video.pause();
            }
        });
    }

    if (scrubberTrack && video) {
        scrubberTrack.addEventListener('click', function(e) {
            var rect = scrubberTrack.getBoundingClientRect();
            var pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            if (video.duration && !isNaN(video.duration)) {
                video.currentTime = pct * video.duration;
            }
        });
    }

    // Mark Lesson Completed button (server re-checks persisted coverage)
    var pendingCompletionActionId = null;
    if (completeBtn) {
        completeBtn.addEventListener('click', function() {
            if (completeBtn.disabled) return;
            completeBtn.disabled = true;
            completeBtn.textContent = 'Recording completion...';

            if (!pendingCompletionActionId) {
                pendingCompletionActionId = 'comp_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
            }

            // Flush queued heartbeats first so the server evaluates the latest validated coverage.
            heartbeatChain.then(function() {
                return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/complete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify({
                        action_id: pendingCompletionActionId,
                        position_seconds: video ? Math.round(video.currentTime * 100) / 100 : 0,
                        duration_seconds: video && isFinite(video.duration) ? Math.round(video.duration) : 0,
                        student_id: studentId
                    })
                });
            })
            .then(function(res) {
                if (res.status === 401 || res.status === 403) { handleAccessLost(); return null; }
                return res.json().then(function(data) { return { ok: res.ok, data: data }; });
            })
            .then(function(r) {
                if (!r) { completeBtn.textContent = 'Mark Lesson Completed'; return; }
                if (r.ok && r.data && r.data.success) {
                    pendingCompletionActionId = null;
                    window.location.reload();
                    return;
                }
                setStatus('Lesson not marked complete: ' + ((r.data && (r.data.message || r.data.error)) || 'the server did not confirm completion.'), 'warning');
                completeBtn.textContent = 'Retry completion';
                completeBtn.disabled = false;
            })
            .catch(function() {
                setStatus('Lesson not marked complete: the request failed. Your watched progress is unchanged. Please retry.', 'error');
                completeBtn.textContent = 'Retry completion';
                completeBtn.disabled = false;
            });
        });
    }

    // Tabs Navigation
    var tabs = document.querySelectorAll('#cnm-lesson-tabs button');
    var panes = document.querySelectorAll('.cnm-tab-pane');
    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            var target = tab.getAttribute('data-tab');
            tabs.forEach(function(t) { t.classList.remove('active'); });
            tab.classList.add('active');
            panes.forEach(function(p) {
                if (p.id === 'pane-' + target) {
                    p.style.display = 'block';
                } else {
                    p.style.display = 'none';
                }
            });
        });
    });

    // ------------------------------------------------------------------
    // Private notes
    // Unsaved drafts live in sessionStorage under a key scoped to the authenticated
    // student AND lesson. Drafts belonging to any other account (or the older
    // unscoped key format) are purged on load, so switching accounts in the same
    // tab can never surface another student's text.
    // ------------------------------------------------------------------
    var noteInput = document.getElementById('cnm-student-note');
    var btnSaveNote = document.getElementById('cnm-btn-save-note');
    var noteStatus = document.getElementById('cnm-note-status');
    var DRAFT_PREFIX = 'cnm-note-draft:';
    var draftKey = DRAFT_PREFIX + studentId + ':' + lessonId;
    var ownPrefix = DRAFT_PREFIX + studentId + ':';

    try {
        for (var i = sessionStorage.length - 1; i >= 0; i--) {
            var k = sessionStorage.key(i);
            if (!k) continue;
            var legacy = /^cnm-note-\d+$/.test(k);
            var foreign = k.indexOf(DRAFT_PREFIX) === 0 && k.indexOf(ownPrefix) !== 0;
            if (legacy || foreign) sessionStorage.removeItem(k);
        }
    } catch (e) {}

    function setNoteStatus(msg, color) {
        if (!noteStatus) return;
        noteStatus.textContent = msg;
        noteStatus.style.color = color || '';
    }

    if (noteInput) {
        var ownDraft = null;
        try { ownDraft = sessionStorage.getItem(draftKey); } catch (e) {}
        if (ownDraft !== null && ownDraft !== noteInput.value) {
            noteInput.value = ownDraft;
            setNoteStatus('Unsaved draft restored on this device.', 'var(--gold)');
        }
        noteInput.addEventListener('input', function() {
            try { sessionStorage.setItem(draftKey, noteInput.value); } catch (e) {}
        });
    }

    if (btnSaveNote && noteInput) {
        btnSaveNote.addEventListener('click', function() {
            var noteVal = noteInput.value.trim();
            try { sessionStorage.setItem(draftKey, noteVal); } catch (e) {}
            btnSaveNote.disabled = true;
            setNoteStatus('Saving note...');

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/note', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ note: noteVal })
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnSaveNote.disabled = false;
                if (r.ok && r.data && r.data.success && parseInt(r.data.student_id, 10) === studentId) {
                    try { sessionStorage.removeItem(draftKey); } catch (e) {}
                    setNoteStatus('✓ Note saved to your account.', 'var(--green)');
                } else {
                    setNoteStatus('Not saved to your account. Your draft is kept on this device for this account only.', '#f87171');
                }
            })
            .catch(function() {
                btnSaveNote.disabled = false;
                setNoteStatus('Not saved to your account. Your draft is kept on this device for this account only.', '#f87171');
            });
        });
    }

    // Checkpoint Interaction (Save & Server-side Submit)
    var chkForm = document.getElementById('cnm-checkpoint-quiz-form');
    var btnSaveChk = document.getElementById('cnm-btn-save-checkpoint-progress');
    var btnSubmitChk = document.getElementById('cnm-btn-submit-checkpoint');
    var btnRetryChk = document.getElementById('cnm-btn-retry-checkpoint-submit');
    var chkSaveStatus = document.getElementById('cnm-checkpoint-save-status');
    var chkErrorBox = document.getElementById('cnm-checkpoint-error-box');
    var chkSuccessBox = document.getElementById('cnm-checkpoint-success-box');
    var chkInteractivePanel = document.getElementById('cnm-checkpoint-interactive-panel');
    var chkResultsPanel = document.getElementById('cnm-checkpoint-results-panel');

    var chkIdEl = document.getElementById('cnm-chk-quiz-checkpoint-id');
    var chkId = chkIdEl ? parseInt(chkIdEl.value, 10) : 0;
    var chkAttemptNumEl = document.getElementById('cnm-chk-quiz-attempt-number');
    var chkAttemptNumber = chkAttemptNumEl ? parseInt(chkAttemptNumEl.value, 10) : 1;

    var pendingChkActionId = null;

    function gatherAnswers() {
        var ans = {};
        document.querySelectorAll('.cnm-quiz-question-box').forEach(function(box) {
            var qId = box.getAttribute('data-question-id');
            var radio = box.querySelector('.cnm-quiz-choice-input:checked');
            if (radio) {
                ans[qId] = radio.value;
            }
        });
        return ans;
    }

    // Highlight selected choices visually
    document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(input) {
        input.addEventListener('change', function() {
            var questionBox = input.closest('.cnm-quiz-question-box');
            if (questionBox) {
                questionBox.querySelectorAll('.answer').forEach(function(lbl) { lbl.classList.remove('selected'); });
                var parentLbl = input.closest('.answer');
                if (parentLbl) parentLbl.classList.add('selected');
            }
        });
    });

    if (btnSaveChk) {
        btnSaveChk.addEventListener('click', function() {
            var answers = gatherAnswers();
            btnSaveChk.disabled = true;
            if (chkSaveStatus) chkSaveStatus.textContent = 'Saving progress...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/save', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
                },
                body: JSON.stringify({
                    saved_answers: answers,
                    attempt_number: chkAttemptNumber,
                    student_id: studentId
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnSaveChk.disabled = false;
                if (data.success) {
                    if (chkSaveStatus) {
                        chkSaveStatus.textContent = '✓ Progress saved (' + data.saved_count + ' answers).';
                        chkSaveStatus.style.color = 'var(--green)';
                    }
                } else {
                    if (chkSaveStatus) {
                        chkSaveStatus.textContent = 'Failed to save: ' + (data.message || data.error);
                        chkSaveStatus.style.color = '#f87171';
                    }
                }
            })
            .catch(function(err) {
                btnSaveChk.disabled = false;
                if (chkSaveStatus) {
                    chkSaveStatus.textContent = 'Error: ' + err.message;
                    chkSaveStatus.style.color = '#f87171';
                }
            });
        });
    }

    function submitCheckpointEval() {
        if (chkErrorBox) chkErrorBox.style.display = 'none';
        if (chkSuccessBox) chkSuccessBox.style.display = 'none';
        if (btnSubmitChk) {
            btnSubmitChk.disabled = true;
            btnSubmitChk.textContent = 'Evaluating on server...';
        }

        var answers = gatherAnswers();
        if (!pendingChkActionId) {
            pendingChkActionId = 'chk_sub_' + chkId + '_s' + studentId + '_a' + chkAttemptNumber + '_' + Date.now();
        }

        fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/submit', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
            },
            body: JSON.stringify({
                action_id: pendingChkActionId,
                answers: answers,
                attempt_number: chkAttemptNumber,
                student_id: studentId
            })
        })
        .then(function(res) {
            return res.text().then(function(t) {
                try {
                    var json = JSON.parse(t);
                    if (!res.ok) throw new Error(json.message || json.error || 'Server error ' + res.status);
                    return json;
                } catch(e) {
                    if (!res.ok) throw new Error('HTTP ' + res.status + ': ' + t.substring(0, 100));
                    throw e;
                }
            });
        })
        .then(function(data) {
            pendingChkActionId = null;
            if (data.success && (data.evaluation || data.score_percentage !== undefined)) {
                // Switch to results panel
                if (chkInteractivePanel) chkInteractivePanel.style.display = 'none';
                if (chkResultsPanel) chkResultsPanel.style.display = 'block';

                var evalData = data.evaluation || data;
                var scoreEl = document.getElementById('cnm-result-score-percent');
                var correctEl = document.getElementById('cnm-result-correct-count');
                var totalEl = document.getElementById('cnm-result-total-count');
                var badgeEl = document.getElementById('cnm-result-outcome-badge');

                if (scoreEl) scoreEl.textContent = evalData.score_percentage;
                if (correctEl) correctEl.textContent = evalData.correct_count;
                if (totalEl) totalEl.textContent = evalData.total_questions;

                var isPass = evalData.passed !== undefined ? evalData.passed : evalData.is_passed;
                if (badgeEl) {
                    badgeEl.textContent = isPass ? '✓ PASSED' : '✕ NEEDS REVIEW';
                    badgeEl.className = 'tag ' + (isPass ? 'gold' : '');
                }

                // Render question explanations
                var listEl = document.getElementById('cnm-checkpoint-results-list');
                var resultsList = evalData.results || (evalData.attempt ? evalData.attempt.detailed_results : []);
                if (listEl && Array.isArray(resultsList)) {
                    listEl.innerHTML = '';
                    resultsList.forEach(function(r, idx) {
                        var card = document.createElement('div');
                        card.className = 'card';
                        card.style.background = '#141715';
                        card.style.borderLeft = '3px solid ' + (r.is_correct ? 'var(--green)' : 'var(--gold)');
                        var currentAttemptId = (evalData.attempt && evalData.attempt.id) ? evalData.attempt.id : (typeof chkAttemptId !== 'undefined' ? chkAttemptId : 0);
                        var mistakeRevisionBtn = '';
                        if (!r.is_correct) {
                            mistakeRevisionBtn = '<div style="margin-top:12px;">' +
                                '<button type="button" class="btn sm cnm-btn-add-revision" data-question-id="' + (r.question_id || (idx + 1)) + '" data-attempt-id="' + currentAttemptId + '" data-checkpoint-id="' + chkId + '" style="font-size:12px; padding:6px 14px; background:rgba(245, 158, 11, 0.1); border:1px solid var(--gold); color:var(--gold);">' +
                                'Add to Revision Queue →' +
                                '</button>' +
                                '</div>';
                        }
                        card.innerHTML = '<div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">' +
                            '<strong>Question #' + (idx + 1) + '</strong>' +
                            '<span class="tag ' + (r.is_correct ? '' : 'gold') + '">' + (r.is_correct ? 'Correct' : 'Incorrect') + '</span>' +
                            '</div>' +
                            '<div style="font-size:13px; margin-bottom:8px;">' + (r.question_text || r.prompt || '') + '</div>' +
                            '<div class="mini">Your answer: <strong style="color:var(--text);">' + (r.student_answer || '—') + '</strong> · Correct: <strong style="color:var(--gold);">' + (r.correct_answer || '') + '</strong></div>' +
                            (r.explanation ? '<div class="feedback" style="margin-top:10px; font-size:12px;">' + r.explanation + '</div>' : '') +
                            mistakeRevisionBtn;
                        listEl.appendChild(card);
                    });
                }
            } else {
                if (chkErrorBox) {
                    chkErrorBox.textContent = 'Submission error: ' + (data.message || data.error);
                    chkErrorBox.style.display = 'block';
                }
                if (btnSubmitChk) {
                    btnSubmitChk.disabled = false;
                    btnSubmitChk.textContent = 'Submit Checkpoint →';
                }
            }
        })
        .catch(function(err) {
            if (chkErrorBox) {
                chkErrorBox.textContent = 'Network or submission error: ' + err.message + '. Preserving retry identity.';
                chkErrorBox.style.display = 'block';
            }
            if (btnSubmitChk) btnSubmitChk.style.display = 'none';
            if (btnRetryChk) {
                btnRetryChk.style.display = 'inline-block';
                btnRetryChk.onclick = submitCheckpointEval;
            }
        });
    }

    if (chkForm) {
        chkForm.addEventListener('submit', function(e) {
            e.preventDefault();
            submitCheckpointEval();
        });
    }

    // Interactive Revision Link Handler
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-add-revision');
        if (!btn) return;

        var qId = btn.getAttribute('data-question-id');
        var aId = btn.getAttribute('data-attempt-id') || 0;
        var cId = btn.getAttribute('data-checkpoint-id') || chkId;

        var originalText = btn.textContent;
        btn.disabled = true;
        btn.textContent = 'Adding to Revision...';

        fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/mistake/add-to-revision', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
            },
            body: JSON.stringify({
                checkpoint_id: parseInt(cId, 10),
                attempt_id: parseInt(aId, 10),
                question_id: parseInt(qId, 10),
                student_id: studentId
            })
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            btn.disabled = false;
            if (data.success) {
                if (data.already_linked) {
                    btn.textContent = '✓ Already in Revision Queue';
                    btn.style.borderColor = 'var(--text-muted, #94a3b8)';
                    btn.style.color = 'var(--text-muted, #94a3b8)';
                } else {
                    btn.textContent = '✓ Added to Revision Queue';
                    btn.style.borderColor = 'var(--green, #10b981)';
                    btn.style.color = 'var(--green, #10b981)';
                }
            } else {
                btn.textContent = originalText;
                alert('Failed to add to revision queue: ' + (data.message || data.error));
            }
        })
        .catch(function(err) {
            btn.disabled = false;
            btn.textContent = originalText;
            alert('Network error adding to revision queue: ' + err.message);
        });
    });

    // Contextual Doubts Form
    var toggleDoubtBtn = document.getElementById('cnm-btn-toggle-ask-doubt');
    var doubtFormBox = document.getElementById('cnm-doubt-form-box');
    var btnCancelDoubt = document.getElementById('cnm-btn-cancel-doubt');
    var btnSubmitDoubt = document.getElementById('cnm-btn-submit-doubt');

    if (toggleDoubtBtn && doubtFormBox) {
        toggleDoubtBtn.addEventListener('click', function() {
            doubtFormBox.style.display = (doubtFormBox.style.display === 'none' || !doubtFormBox.style.display) ? 'block' : 'none';
        });
    }

    if (btnCancelDoubt && doubtFormBox) {
        btnCancelDoubt.addEventListener('click', function() {
            doubtFormBox.style.display = 'none';
        });
    }

    if (btnSubmitDoubt) {
        btnSubmitDoubt.addEventListener('click', function() {
            var titleInput = document.getElementById('cnm-doubt-title-input');
            var contentInput = document.getElementById('cnm-doubt-content-input');
            var refTypeInput = document.getElementById('cnm-doubt-reference-type');
            var errBox = document.getElementById('cnm-doubt-form-error');
            var succBox = document.getElementById('cnm-doubt-form-success');

            var titleVal = titleInput ? titleInput.value.trim() : '';
            var contentVal = contentInput ? contentInput.value.trim() : '';
            var refType = refTypeInput ? refTypeInput.value : 'general';

            if (!titleVal || !contentVal) {
                if (errBox) {
                    errBox.textContent = 'Please enter both a title and description for your doubt.';
                    errBox.style.display = 'block';
                }
                return;
            }

            btnSubmitDoubt.disabled = true;
            btnSubmitDoubt.textContent = 'Submitting...';
            if (errBox) errBox.style.display = 'none';

            var payload = {
                student_id: studentId,
                course_id: parseInt(<?php echo (int)($lesson['course_id'] ?? 0); ?>, 10),
                lesson_id: lessonId,
                title: titleVal,
                content: contentVal,
                reference_type: refType
            };

            if (refType === 'video_timestamp' && video) {
                payload.video_timestamp_seconds = Math.round(video.currentTime);
            }

            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnSubmitDoubt.disabled = false;
                btnSubmitDoubt.textContent = 'Submit Doubt';
                if (data.success) {
                    if (succBox) {
                        succBox.textContent = '✓ Doubt submitted successfully to faculty.';
                        succBox.style.display = 'block';
                    }
                    if (titleInput) titleInput.value = '';
                    if (contentInput) contentInput.value = '';
                    setTimeout(function() {
                        if (doubtFormBox) doubtFormBox.style.display = 'none';
                        if (succBox) succBox.style.display = 'none';
                    }, 2000);
                } else {
                    if (errBox) {
                        errBox.textContent = 'Submission failed: ' + (data.message || data.error);
                        errBox.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                btnSubmitDoubt.disabled = false;
                btnSubmitDoubt.textContent = 'Submit Doubt';
                if (errBox) {
                    errBox.textContent = 'Network error: ' + err.message;
                    errBox.style.display = 'block';
                }
            });
        });
    }
});
</script>
