<?php
/**
 * Student Lesson Player Template - Video-Led Chapter Workspace
 *
 * Implements approved shared visual system for lesson playback,
 * server-backed saved moments (bookmarks), contextual timestamped doubts,
 * notes persistence, server-side evaluated checkpoints, and configured next learning actions.
 *
 * @var array  $lesson                  Lesson data including course, progress, and navigation.
 * @var array  $courseOutline           Full course outline with sections and lessons.
 * @var string $savedNote               Existing student note for this lesson.
 * @var int    $studentId               Target student identifier.
 * @var string $stream_url              Signed media delivery endpoint URL.
 * @var string $rest_nonce              WordPress REST API nonce.
 * @var array  $checkpoint              Checkpoint payload with questions and active attempt.
 * @var array  $doubts                  List of doubts linked to this lesson.
 * @var array  $bookmarks               List of student-owned saved moments/bookmarks for this lesson.
 * @var array  $nextAction              Configured next learning action metadata.
 * @var array  $existing_review_prompts Existing prompts already in review queue.
 * @var array  $existing_review_uids    Existing item UIDs in review queue.
 */

$progress = $lesson['progress'] ?? [];
$isCompleted = !empty($progress['is_completed']);
$lastPosition = (int) ($progress['last_position_seconds'] ?? 0);
$coveragePercent = (float) ($progress['coverage_percent'] ?? 0.0);
$legacyProgress = (float) ($progress['legacy_progress_percent'] ?? 0.0);
$provenance = (string) ($progress['provenance'] ?? '');
$threshold = (int) ($lesson['effective_completion_threshold_pct'] ?? 85);
$duration = (int) ($lesson['duration_seconds'] ?? 0);
// Honest duration: an unconfigured duration is shown as unknown and earns no coverage server-side.
$durationLabel = $duration > 0 ? gmdate('i:s', $duration) : '--:--';

$nextLesson = $lesson['next_lesson'] ?? null;
$prevLesson = $lesson['previous_lesson'] ?? null;

$productCode = strtoupper((string) ($lesson['product_code'] ?? 'RECONNECT'));
$subjectName = strtoupper((string) ($lesson['subject_name'] ?? ''));
$courseTitle = $lesson['course_title'] ?? 'Course';

// 5 Program Identities
$programBadgeLabel = match ($productCode) {
    'RECONNECT' => 'RECONNECT · animated concept teaching',
    'REINFORCE' => 'REINFORCE · animated problem-solving teaching and independent practice',
    'REFOCUS'   => 'REFOCUS · study strategy, planning, execution and mentorship',
    'REWIRE'    => 'REWIRE · guided mindset and study-pattern work',
    'RISE'      => 'RISE · exam-performance preparation and rehearsal',
    default     => esc_html($productCode) . ' · Academic Workspace',
};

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

$lessonBookmarks = is_array($bookmarks ?? null) ? $bookmarks : [];

// REINFORCE academic loop state (server-authoritative; empty for other programs)
$isReinforce = ($productCode === 'REINFORCE');
$practice = is_array($practiceState ?? null) ? $practiceState : [];
$practiceEngagement = is_array($practice['engagement'] ?? null) ? $practice['engagement'] : [];
$practiceRevealed = is_array($practice['revealed'] ?? null) ? $practice['revealed'] : [];
$linkedConceptId = (int) ($lesson['linked_concept_lesson_id'] ?? 0);
$linkedConceptTitle = (string) ($lesson['linked_concept_lesson']['title'] ?? 'the matching concept lesson');
$mediaMissing = empty($stream_url);
?>
<div class="cnm-lms-player-container" data-lesson-id="<?php echo esc_attr($lesson['id']); ?>" data-student-id="<?php echo esc_attr($studentId); ?>" data-threshold="<?php echo esc_attr($threshold); ?>" data-saved-position="<?php echo esc_attr($lastPosition); ?>" data-is-completed="<?php echo $isCompleted ? '1' : '0'; ?>" data-coverage-percent="<?php echo esc_attr($coveragePercent); ?>">

    <!-- Top Header & Breadcrumb -->
    <div class="title-row" style="margin-bottom: 24px; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div>
            <div class="eyebrow" style="margin-bottom: 6px;"><?php echo esc_html($programBadgeLabel); ?><?php if ($subjectName !== ''): ?> / <?php echo esc_html($subjectName); ?><?php endif; ?></div>
            <h1 style="margin: 0 0 6px 0;"><?php echo esc_html($lesson['title']); ?></h1>
            <p style="margin: 0; color: var(--muted); font-size: 13px;">
                <?php echo esc_html($courseTitle); ?><?php if (!empty($lesson['topic_name'])): ?> · <?php echo esc_html($lesson['topic_name']); ?><?php endif; ?>
            </p>
        </div>
        <div class="cnm-title-action date" style="display: flex; gap: 10px; align-items: center;">
            <?php if (!empty($_GET['return_to']) && $_GET['return_to'] === 'plan'): ?>
                <a class="btn" id="cnm-btn-return-to-plan" href="<?php echo esc_url(site_url('/dashboard#plan')); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Weekly Plan">
                    &larr; Return to Plan
                </a>
            <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'refocus_home'): ?>
                <a class="btn" id="cnm-btn-return-to-refocus" href="<?php echo esc_url(site_url('/dashboard/refocus')); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to REFOCUS Overview">
                    &larr; Return to REFOCUS
                </a>
            <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'rank_snapshot'): ?>
                <a class="btn" id="cnm-btn-return-to-rank-snapshot" href="<?php echo esc_url(site_url('/dashboard/refocus/rank-snapshot')); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Rank Snapshot">
                    &larr; Return to Rank Snapshot
                </a>
            <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'blueprint'): ?>
                <a class="btn" id="cnm-btn-return-to-blueprint" href="<?php echo esc_url(site_url('/dashboard/refocus/blueprint')); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to 90-Day Blueprint">
                    &larr; Return to 90-Day Blueprint
                </a>
            <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'weekly_planner'): ?>
                <a class="btn" id="cnm-btn-return-to-weekly-planner" href="<?php echo esc_url(site_url('/dashboard/refocus/weekly-planner')); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Weekly Planner">
                    &larr; Return to Weekly Planner
                </a>
            <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'daily_missions'):
                $dmReturnArgs = [];
                if (!empty($_GET['return_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['return_date'])) {
                    $dmReturnArgs['date'] = sanitize_text_field((string) $_GET['return_date']);
                }
                if (!empty($_GET['task_id'])) {
                    $dmReturnArgs['highlight_task'] = sanitize_text_field((string) $_GET['task_id']);
                }
                $dmReturnUrl = add_query_arg($dmReturnArgs, site_url('/dashboard/refocus/daily-missions'));
            ?>
                <a class="btn" id="cnm-btn-return-to-daily-missions" href="<?php echo esc_url($dmReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Daily Missions">
                    &larr; Return to Daily Missions
                </a>
            <?php elseif (!empty($_GET['return_to']) && $_GET['return_to'] === 'focus_blocks'):
                $fbReturnArgs = [];
                if (!empty($_GET['focus_task_id'])) {
                    $fbReturnArgs['focus_task_id'] = sanitize_text_field((string) $_GET['focus_task_id']);
                } elseif (!empty($_GET['task_id'])) {
                    $fbReturnArgs['focus_task_id'] = sanitize_text_field((string) $_GET['task_id']);
                }
                if (!empty($_GET['return_date']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $_GET['return_date'])) {
                    $fbReturnArgs['return_date'] = sanitize_text_field((string) $_GET['return_date']);
                }
                $fbReturnUrl = add_query_arg($fbReturnArgs, site_url('/dashboard/refocus/focus-blocks'));
            ?>
                <a class="btn" id="cnm-btn-return-to-focus-blocks" href="<?php echo esc_url($fbReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Focus Blocks">
                    &larr; Return to Focus Blocks
                </a>
            <?php endif; ?>
            <a class="btn" href="<?php echo esc_url(site_url('/dashboard/courses/' . ($lesson['course_id'] ?? ''))); ?>">
                ← Course Outline
            </a>
        </div>
    </div>

    <!-- Mobile Chapter Outline Drawer (Collapsible behind labelled control on <= 760px) -->
    <details class="cnm-chapter-outline-drawer">
        <summary>
            <span>📖 In this chapter (<?php echo count($allCourseLessons); ?> lessons)</span>
            <span style="font-size: 11px; color: var(--gold);">Toggle Outline ▾</span>
        </summary>
        <div style="padding: 6px 0;">
            <?php foreach ($allCourseLessons as $idx => $cLesson): 
                $cId = (int) $cLesson['id'];
                $isSelected = ($cId === (int) $lesson['id']);
                $isLessonDone = !empty($cLesson['is_completed']);
                $cDuration = (int) ($cLesson['duration_seconds'] ?? 0);
            ?>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $cId)); ?>" class="cnm-mobile-outline-link <?php echo $isSelected ? 'selected' : ''; ?>" data-lesson-id="<?php echo esc_attr($cId); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? '#292e24' : 'transparent'; ?>; text-decoration: none; font-size: 13px;">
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
    </details>

    <?php if ($isReinforce): ?>
        <!-- REINFORCE: how the practice loop works (the animated lecture below stays the primary teaching surface) -->
        <div class="card" id="cnm-reinforce-flow" style="margin-bottom: 16px; padding: 14px 18px;">
            <div class="eyebrow" style="margin-bottom: 6px;">Problem-solving loop</div>
            <ol style="margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.7; color: var(--muted);">
                <li><strong style="color: var(--text);">Watch</strong> the animated problem-solving walkthrough.</li>
                <li><strong style="color: var(--text);">Try each question yourself first.</strong> Hints and the worked solution unlock after your attempt.</li>
                <li>A hint is recorded as <em>assisted</em>; a viewed solution is recorded separately and never counts as solving it yourself.</li>
                <li>Mistakes go to your Revision Queue and return later as a <strong style="color: var(--text);">reassessment</strong>.</li>
            </ol>
            <?php if ($linkedConceptId > 0): ?>
                <p class="mini" style="margin: 10px 0 0;">Need the idea first? <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $linkedConceptId)); ?>" id="cnm-link-concept-lesson"><?php echo esc_html($linkedConceptTitle); ?> (RECONNECT) →</a></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- Main Grid Layout -->
    <div class="grid">
        <!-- Left Column: Dominant Video Viewport & Interaction Tabs -->
        <div class="stack">
            <!-- Video Player Card -->
            <div class="card" style="padding: 0; overflow: hidden; background: #000; border: 1px solid var(--line);">
                <!-- Dominant 16:9 Viewport -->
                <div id="cnm-video-container" class="cnm-video-container" tabindex="0" role="region" aria-label="Video Player Viewport">
                    <video id="cnm-lms-video-element"
                        src="<?php echo esc_url($stream_url ?? ''); ?>"
                        playsinline
                        preload="metadata"
                        aria-label="<?php echo esc_attr($lesson['title']); ?>"
                    ></video>
                </div>

                <!-- Controls Bar (Placed directly underneath, NEVER shrinks teaching area) -->
                <div class="cnm-player-controls-bar">
                    <!-- Scrubber Track -->
                    <div id="cnm-scrubber-track" class="cnm-scrubber-track" role="slider" aria-label="Seek video position" aria-valuemin="0" aria-valuemax="<?php echo esc_attr($duration); ?>" aria-valuenow="<?php echo esc_attr($lastPosition); ?>" tabindex="0">
                        <div id="cnm-scrubber-fill" class="cnm-scrubber-fill" style="width: <?php echo esc_attr($duration > 0 ? min(100, max(0, ($lastPosition / $duration) * 100)) : 0); ?>%;"></div>
                    </div>

                    <!-- Bottom Controls Row -->
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <button type="button" id="cnm-btn-toggle-play" class="cnm-ctrl-btn" aria-label="Play or pause video">
                                <span>▶ Play</span>
                            </button>
                            <span id="cnm-time-readout" style="color: var(--muted); font-size: 12px; font-family: monospace;">
                                <?php echo esc_html(gmdate('i:s', $lastPosition)); ?> / <?php echo esc_html($durationLabel); ?>
                            </span>
                        </div>

                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <!-- Playback Speed Toggle -->
                            <button type="button" id="cnm-btn-speed" class="cnm-ctrl-btn" aria-label="Change playback speed" title="Click to cycle speed">
                                1.0x
                            </button>

                            <!-- Honest Captions Button (shown only if real track exists) -->
                            <button type="button" id="cnm-btn-captions" class="cnm-ctrl-btn" style="display: none;" aria-label="Toggle subtitles/captions">
                                [CC]
                            </button>

                            <!-- Fullscreen Button -->
                            <button type="button" id="cnm-btn-fullscreen" class="cnm-ctrl-btn" aria-label="Toggle Fullscreen">
                                ⛶ Fullscreen
                            </button>

                            <!-- Completion Badge -->
                            <span id="cnm-completion-badge" class="tag <?php echo $isCompleted ? 'gold' : ''; ?>">
                                <?php echo $isCompleted ? '✓ Completed' : round($coveragePercent) . '% watched (Req: ' . $threshold . '%)'; ?>
                            </span>
                            <?php if (!$isCompleted && in_array($provenance, ['legacy_unvalidated', 'migrated_validated'], true) && $legacyProgress > 0): ?>
                                <span id="cnm-legacy-provenance-badge" class="tag" style="background: rgba(255,255,255,0.06); color: var(--muted);" title="Historical unvalidated progress: <?php echo esc_attr(round($legacyProgress)); ?>%">
                                    Legacy: <?php echo esc_html(round($legacyProgress)); ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Saved Moments (Bookmarks) Toolbar Row -->
                    <div class="cnm-saved-moments-section">
                        <button type="button" id="cnm-btn-add-to-plan" class="cnm-ctrl-btn" style="border-color: rgba(223, 193, 130, 0.4); color: var(--gold);" aria-label="Schedule this lesson into your weekly plan">
                            &#128197; + Add to plan
                        </button>
                        <span id="cnm-plan-save-status" class="mini" style="display: none; color: var(--gold); margin-right: 4px;"></span>
                        <button type="button" id="cnm-btn-save-moment" class="cnm-ctrl-btn" style="border-color: rgba(223, 193, 130, 0.4); color: var(--gold);" aria-label="Bookmark current video timestamp">
                            🔖 Save Moment
                        </button>
                        <span id="cnm-moment-save-status" class="mini" style="display: none; color: var(--gold); margin-right: 4px;"></span>
                        <div id="cnm-saved-moments-list" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <?php foreach ($lessonBookmarks as $bm): 
                                $bmTs = (int) ($bm['timestamp_seconds'] ?? 0);
                                $bmTitle = !empty($bm['title']) ? $bm['title'] : sprintf('Moment at %02d:%02d', floor($bmTs / 60), $bmTs % 60);
                                $bmId = (int) ($bm['id'] ?? 0);
                            ?>
                                <div class="cnm-moment-chip" data-bookmark-id="<?php echo esc_attr($bmId); ?>" data-timestamp="<?php echo esc_attr($bmTs); ?>" role="group" aria-label="Saved moment at <?php echo esc_attr(gmdate('i:s', $bmTs)); ?>">
                                    <button type="button" class="cnm-moment-jump-btn" data-timestamp="<?php echo esc_attr($bmTs); ?>" aria-label="Jump to moment at <?php echo esc_attr(gmdate('i:s', $bmTs) . ': ' . $bmTitle); ?>">
                                        ⏱ <span><?php echo esc_html(gmdate('i:s', $bmTs)); ?></span> <span class="cnm-moment-title"><?php echo esc_html($bmTitle); ?></span>
                                    </button>
                                    <button type="button" class="cnm-moment-del-btn" data-del-id="<?php echo esc_attr($bmId); ?>" aria-label="Remove moment at <?php echo esc_attr(gmdate('i:s', $bmTs)); ?>" title="Remove moment">✕</button>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Add to Plan Dialog Modal -->
                    <dialog id="cnm-dialog-add-plan" style="background: #1b201b; color: var(--text); border: 1px solid #495041; border-radius: 14px; padding: 24px; width: min(480px, calc(100% - 32px)); box-shadow: 0 20px 60px rgba(0,0,0,0.8); z-index: 10000;">
                        <h2 style="font-size: 20px; margin: 0 0 10px 0; color: var(--gold);">&#128197; Add Lesson to Plan</h2>
                        <p class="mini" style="margin: 0 0 16px 0; color: var(--muted);">Schedule a dedicated study block for &ldquo;<?php echo esc_html($lesson['title']); ?>&rdquo; into your Weekly Plan or Today.</p>
                        
                        <label for="cnm-plan-modal-date" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Scheduled Date</label>
                        <input type="date" id="cnm-plan-modal-date" value="<?php echo esc_attr(wp_date('Y-m-d')); ?>" min="<?php echo esc_attr(wp_date('Y-m-d')); ?>" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; margin-bottom: 14px; box-sizing: border-box;">

                        <label for="cnm-plan-modal-duration" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Estimated Minutes</label>
                        <input type="number" id="cnm-plan-modal-duration" value="25" min="5" max="240" step="5" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; margin-bottom: 14px; box-sizing: border-box;">

                        <label for="cnm-plan-modal-criterion" style="display: block; font-size: 12px; color: var(--muted); margin-bottom: 5px;">Done means... (Explicit Completion Condition)</label>
                        <textarea id="cnm-plan-modal-criterion" rows="2" style="width: 100%; background: #111610; color: var(--text); border: 1px solid #414a3c; border-radius: 6px; padding: 10px; margin-bottom: 16px; box-sizing: border-box;"><?php echo $isReinforce ? 'Watch the walkthrough, then attempt every practice question yourself before any hint or solution' : 'Complete concept explanation and solve Checkpoint understanding check'; ?></textarea>

                        <div id="cnm-plan-modal-error" style="display: none; color: #f87171; font-size: 12px; margin-bottom: 12px;"></div>

                        <div style="display: flex; justify-content: flex-end; gap: 10px;">
                            <button type="button" id="cnm-btn-cancel-add-plan" class="btn text" style="color: var(--muted);">Cancel</button>
                            <button type="button" id="cnm-btn-confirm-add-plan" class="btn primary">Add to Plan &rarr;</button>
                        </div>
                    </dialog>

                    <!-- Playback Status Alerts -->
                    <div id="cnm-playback-status" role="status" aria-live="polite" class="mini" style="display: none; margin-top: 8px; color: #f0b36b;"></div>
                    <?php if ($isReinforce && !empty($stream_url) && !empty($mediaPlaceholder)): ?>
                        <div id="cnm-reinforce-media-placeholder" role="note" style="margin-top: 8px; padding: 10px 12px; border: 1px dashed #f0b36b; border-radius: 8px; color: #f0b36b; font-size: 12px; line-height: 1.5;">
                            <strong>Placeholder clip:</strong> this site is still serving a local placeholder video, not the real animated problem-solving walkthrough. The real lecture has not been delivered yet.
                        </div>
                    <?php endif; ?>
                    <?php if (empty($stream_url)): ?>
                        <?php if ($isReinforce): ?>
                            <div id="cnm-reinforce-media-gap" role="note" style="margin-top: 8px; padding: 10px 12px; border: 1px dashed #f0b36b; border-radius: 8px; color: #f0b36b; font-size: 12px; line-height: 1.5;">
                                <strong>Content gap:</strong> the animated problem-solving lecture for this lesson has not been uploaded yet. You can still attempt the practice questions, but no walkthrough is available and progress cannot be recorded. A PDF is supplementary and does not replace the lecture.
                            </div>
                        <?php else: ?>
                            <div class="mini" style="margin-top: 8px; color: #f0b36b;">No video stream is configured for this lesson. Progress cannot be recorded.</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Interaction Tabs Card -->
            <div class="card">
                <div class="tabs" id="cnm-lesson-tabs" role="tablist">
                    <button type="button" class="active" data-tab="key-idea" role="tab" aria-selected="true" id="tab-key-idea">Key idea</button>
                    <button type="button" data-tab="notes" role="tab" aria-selected="false" id="tab-notes">My notes</button>
                    <button type="button" data-tab="checkpoint" role="tab" aria-selected="false" id="tab-checkpoint"><?php echo $isReinforce ? 'Practice' : 'Checkpoint'; ?></button>
                </div>

                <!-- Tab Pane 1: Key Idea -->
                <div class="cnm-tab-pane" id="pane-key-idea" role="tabpanel" aria-labelledby="tab-key-idea">
                    <h3 style="margin-top: 4px;"><?php echo esc_html($lesson['title']); ?></h3>
                    <?php if (!empty($lesson['description'])): ?>
                        <div style="color: var(--muted); line-height: 1.7; margin: 12px 0 20px;">
                            <?php echo wp_kses_post($lesson['description']); ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($lesson['resource_url'])): ?>
                        <div style="background: #111610; border: 1px solid var(--line); border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
                            <div>
                                <small style="letter-spacing: 0.5px; text-transform: uppercase;"><?php echo $isReinforce ? 'Supplementary material (PDF)' : 'Protected Study Material'; ?></small>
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
                <div class="cnm-tab-pane" id="pane-notes" role="tabpanel" aria-labelledby="tab-notes" style="display: none;">
                    <label for="cnm-student-note" style="display: block; margin-bottom: 8px; font-weight: 600; color: var(--text);">A note for your next revision</label>
                    <textarea id="cnm-student-note" rows="5" placeholder="Record your key takeaways, formula variations, or questions to revisit..." style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 12px; margin-bottom: 12px; font-family: inherit; font-size: 13px; box-sizing: border-box;"><?php echo esc_textarea($savedNote ?? ''); ?></textarea>
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                        <span id="cnm-note-status" class="mini"></span>
                        <button type="button" id="cnm-btn-save-note" class="btn primary">Save note</button>
                    </div>
                </div>

                <!-- Tab Pane 3: Checkpoint Diagnostic -->
                <?php
                $chk = $checkpoint ?? null;
                $chkAttempt = $chk['active_attempt'] ?? null;
                $isChkCompleted = !empty($chkAttempt) && ($chkAttempt['status'] ?? '') === 'completed';
                $savedAnswers = !empty($chkAttempt['saved_answers']) && is_array($chkAttempt['saved_answers']) ? $chkAttempt['saved_answers'] : [];
                $detailedResults = !empty($chkAttempt['detailed_results']) && is_array($chkAttempt['detailed_results']) ? $chkAttempt['detailed_results'] : [];
                ?>
                <div class="cnm-tab-pane" id="pane-checkpoint" role="tabpanel" aria-labelledby="tab-checkpoint" style="display: none;">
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
                                <p class="mini" style="margin: 4px 0 0;"><?php echo $isReinforce ? 'Independent practice &middot; attempt first, then hint, then worked solution' : 'Topic Diagnostic &amp; Conceptual Validation Checkpoint'; ?></p>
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
                                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                        <?php 
                                        $passed = !empty($chkAttempt) && ((float)($chkAttempt['score_percentage'] ?? 0) >= (float)($chk['passing_percentage'] ?? 80));
                                        $completedAttemptId = !empty($isChkCompleted) ? (int) ($chkAttempt['id'] ?? 0) : 0;
                                        $mockAutopsyAttemptUrl = $completedAttemptId > 0
                                            ? add_query_arg('attempt_id', $completedAttemptId, site_url('/dashboard/refocus/mock-autopsy'))
                                            : site_url('/dashboard/refocus/mock-autopsy');
                                        ?>
                                        <span id="cnm-result-outcome-badge" class="tag <?php echo $passed ? 'gold' : ''; ?>" style="font-size: 13px; padding: 6px 14px; font-weight: 700;">
                                            <?php echo $passed ? '✓ PASSED' : '✕ NEEDS REVIEW'; ?>
                                        </span>
                                        <a id="cnm-checkpoint-mock-autopsy-link"
                                           class="btn sm"
                                           href="<?php echo esc_url($mockAutopsyAttemptUrl); ?>"
                                           data-base-url="<?php echo esc_url(site_url('/dashboard/refocus/mock-autopsy')); ?>"
                                           style="<?php echo $completedAttemptId > 0 ? 'display: inline-flex;' : 'display: none;'; ?> align-items: center; gap: 6px; font-size: 12px; font-weight: 700; padding: 7px 14px; background: rgba(242, 184, 75, 0.14); border: 1px solid rgba(242, 184, 75, 0.45); color: #F2B84B; text-decoration: none; border-radius: 6px;">
                                            Analyse in Mock Autopsy &rarr;
                                        </a>
                                    </div>
                                </div>
                            </div>

                            <!-- REINFORCE evidence summary: independent / assisted / solution-viewed are reported separately -->
                            <?php if ($isReinforce): ?>
                                <div id="cnm-practice-summary" class="card" style="background: #111610; border: 1px solid var(--line); margin-bottom: 20px; display: none;" role="status" aria-live="polite"></div>
                                <div id="cnm-practice-capture-status" class="mini" style="margin-bottom: 14px; display: none;" role="status" aria-live="polite">
                                    <span id="cnm-practice-capture-text"></span>
                                    <button type="button" id="cnm-practice-capture-retry" class="btn sm" style="display: none; margin-left: 8px;">Retry saving mistakes to Revision</button>
                                </div>
                            <?php endif; ?>

                            <!-- Detailed Review Breakdown -->
                            <div id="cnm-checkpoint-results-list" style="display: flex; flex-direction: column; gap: 14px;">
                                <?php if (!empty($detailedResults)): ?>
                                    <?php foreach ($detailedResults as $qResult): 
                                        $qId = (int) $qResult['question_id'];
                                        $isQCorrect = !empty($qResult['is_correct']);
                                        $userAns = $qResult['student_answer'] ?? $qResult['user_choice'] ?? '—';
                                        $correctAns = $qResult['correct_answer'] ?? $qResult['correct_choice'] ?? '';
                                    ?>
                                        <div class="card" id="checkpoint-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>" style="background: #141715; border-left: 3px solid <?php echo $isQCorrect ? 'var(--green)' : 'var(--gold)'; ?>;">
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
                                        <div class="cnm-quiz-question-box" id="checkpoint-active-q-<?php echo esc_attr($qId); ?>" data-question-id="<?php echo esc_attr($qId); ?>">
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
                                            <?php if ($isReinforce):
                                                $eng = $practiceEngagement[$qId] ?? [];
                                                $rv = $practiceRevealed[$qId] ?? [];
                                                $hintSeen = !empty($eng['hint_viewed']);
                                                $solSeen  = !empty($eng['solution_viewed']);
                                                $hasHint  = !empty($q['has_hint']);
                                            ?>
                                                <div class="cnm-practice-controls" data-question-id="<?php echo esc_attr($qId); ?>" data-locked="<?php echo !empty($eng['answer_locked']) ? '1' : '0'; ?>" data-hint-seen="<?php echo $hintSeen ? '1' : '0'; ?>" data-solution-seen="<?php echo $solSeen ? '1' : '0'; ?>" style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed var(--line);">
                                                    <div class="cnm-practice-status mini" role="status" aria-live="polite" style="margin-bottom: 8px;"></div>
                                                    <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                                        <?php if ($hasHint): ?>
                                                            <button type="button" class="btn sm cnm-practice-reveal" data-kind="hint" style="min-height: 40px;">💡 Show hint</button>
                                                        <?php endif; ?>
                                                        <button type="button" class="btn sm cnm-practice-reveal" data-kind="solution" style="min-height: 40px;">📖 Show worked solution</button>
                                                    </div>
                                                    <div class="cnm-practice-gate mini" style="display: none; margin-top: 8px; color: #f0b36b;">
                                                        <span>Try this one yourself first &mdash; pick your answer and hints unlock. If you reveal now it is recorded as assisted.</span>
                                                        <button type="button" class="btn sm cnm-practice-skip" style="margin-left: 6px;">Reveal anyway (assisted)</button>
                                                    </div>
                                                    <div class="cnm-practice-error mini" style="display: none; margin-top: 8px; color: #f87171;">
                                                        <span class="cnm-practice-error-text"></span>
                                                        <button type="button" class="btn sm cnm-practice-retry" style="margin-left: 6px;">Retry</button>
                                                    </div>
                                                    <div class="feedback cnm-practice-hint" style="margin-top: 10px; font-size: 12px; <?php echo $hintSeen ? '' : 'display: none;'; ?>"><strong>Hint (assisted):</strong> <span class="cnm-practice-hint-text"><?php echo esc_html($rv['hint'] ?? ''); ?></span></div>
                                                    <div class="feedback cnm-practice-solution" style="margin-top: 10px; font-size: 12px; <?php echo $solSeen ? '' : 'display: none;'; ?>"><strong>Worked solution (viewed &mdash; not counted as independent):</strong> <span class="cnm-practice-solution-text"><?php echo esc_html($rv['solution'] ?? ''); ?></span></div>
                                                </div>
                                            <?php endif; ?>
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

                    <?php if ($isReinforce): ?>
                        <!-- Reassessment of captured mistakes (rendered from server state; answers are checked on the server) -->
                        <div id="cnm-reassess-card" class="card" style="margin-top: 20px; background: #111610; border: 1px solid var(--line); display: none;">
                            <h4 style="margin: 0 0 6px 0;">Reassess your earlier mistakes</h4>
                            <p class="mini" style="margin: 0 0 12px 0;">Each missed question comes back once for an independent attempt, after your revision. No hints are offered here.</p>
                            <div id="cnm-reassess-list" style="display: flex; flex-direction: column; gap: 14px;"></div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="section-note" style="margin-top: 24px;">
                    Lesson coverage records exposure. Your checkpoint gives separate evidence of understanding.
                </div>
            </div>
        </div>

        <!-- Right Column: Next Learning Action, Chapter Navigation & Contextual Doubts -->
        <div class="stack">
            <!-- Next Learning Action Card -->
            <?php if (!empty($nextAction)): ?>
                <div class="cnm-next-action-card">
                    <small style="color: var(--gold); text-transform: uppercase; font-size: 10px; letter-spacing: 1px; font-weight: 700; display: block; margin-bottom: 6px;">
                        Next Learning Action
                    </small>
                    <div style="font-size: 15px; font-weight: 600; color: var(--text); margin-bottom: 8px;">
                        <?php echo esc_html($nextAction['title']); ?>
                    </div>
                    <p class="mini" style="margin: 0 0 14px 0;">
                        <?php echo ($nextAction['type'] === 'next_lesson') ? 'Progress sequentially to solidify this chapter\'s concepts.' : 'You have completed all published lessons in this chapter.'; ?>
                    </p>
                    <a href="<?php echo esc_url($nextAction['url']); ?>" class="btn primary" style="width: 100%; box-sizing: border-box; justify-content: center;">
                        <?php echo esc_html($nextAction['label'] ?? 'Continue →'); ?>
                    </a>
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
                    ?>
                        <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $cId)); ?>" class="btn text <?php echo $isSelected ? 'selected' : ''; ?>" style="display: flex; justify-content: space-between; align-items: center; width: 100%; text-align: left; padding: 14px 10px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? '#292e24' : 'transparent'; ?>; text-decoration: none;">
                            <span style="font-size: 13px;">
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
            <div class="card">
                <div class="section-head" style="margin-bottom: 8px;">
                    <h3>Something unclear?</h3>
                </div>
                <p class="mini" style="margin: 0 0 14px 0;">Your question is linked to this exact moment so your faculty has full context.</p>
                <button type="button" id="cnm-btn-toggle-ask-doubt" class="btn text" style="font-weight: 600; padding: 0;">Ask a doubt →</button>

                <div id="cnm-doubt-form-box" style="display: none; margin-top: 14px; padding-top: 14px; border-top: 1px solid var(--line);">
                    <!-- Stable Context Pill -->
                    <div id="cnm-doubt-context-indicator" class="cnm-doubt-context-pill">
                        📍 Linking doubt to: <?php echo esc_html($lesson['title']); ?> @ <span id="cnm-doubt-locked-time">00:00</span>
                    </div>

                    <div id="cnm-doubt-form-error" style="display: none; background: rgba(239,68,68,0.15); border: 1px solid rgba(239,68,68,0.3); color: #f87171; border-radius: 6px; padding: 8px; font-size: 12px; margin-bottom: 10px;"></div>
                    <div id="cnm-doubt-form-success" style="display: none; background: rgba(16,185,129,0.15); border: 1px solid rgba(16,185,129,0.3); color: #34d399; border-radius: 6px; padding: 8px; font-size: 12px; margin-bottom: 10px;"></div>

                    <input type="text" id="cnm-doubt-title-input" placeholder="Title / Core question..." style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; font-size: 12px; box-sizing: border-box;">

                    <textarea id="cnm-doubt-content-input" placeholder="Describe the formula, calculation, or concept where you are stuck..." rows="3" style="width: 100%; background: #111610; color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 8px 10px; margin-bottom: 10px; font-size: 12px; box-sizing: border-box;"></textarea>

                    <div style="display: flex; justify-content: flex-end; gap: 8px;">
                        <button type="button" id="cnm-btn-discard-doubt" class="btn" style="padding: 5px 12px; font-size: 12px; display: none; color: #f87171;" title="Discard local pending request. Does not delete any records that may have already been saved on the server.">Discard Pending Request</button>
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
<?php if ($isReinforce): ?>
window.CNM_PRACTICE = <?php echo wp_json_encode([
    'enabled'        => true,
    'checkpointId'   => (int) ($checkpoint['checkpoint_id'] ?? 0),
    'attemptNumber'  => $practice['attempt_number'] ?? null,
    'completed'      => !empty($practice['completed']),
    'summary'        => $practice['summary'] ?? null,
    'capturePending' => (int) ($practice['capture_pending'] ?? 0),
    'reassessments'  => $practice['reassessments'] ?? [],
    'mediaMissing'   => $mediaMissing,
]); ?>;
<?php endif; ?>

document.addEventListener('DOMContentLoaded', function() {
    var playerWrapper = document.querySelector('.cnm-lms-player-container');
    if (!playerWrapper) return;

    var video = document.getElementById('cnm-lms-video-element');
    var videoContainer = document.getElementById('cnm-video-container');
    var playBtn = document.getElementById('cnm-btn-toggle-play');
    var completeBtn = document.getElementById('cnm-btn-complete-lesson');
    var scrubberFill = document.getElementById('cnm-scrubber-fill');
    var scrubberTrack = document.getElementById('cnm-scrubber-track');
    var timeReadout = document.getElementById('cnm-time-readout');
    var completionBadge = document.getElementById('cnm-completion-badge');
    var playbackStatus = document.getElementById('cnm-playback-status');

    var speedBtn = document.getElementById('cnm-btn-speed');
    var captionsBtn = document.getElementById('cnm-btn-captions');
    var fullscreenBtn = document.getElementById('cnm-btn-fullscreen');

    var btnSaveMoment = document.getElementById('cnm-btn-save-moment');
    var momentSaveStatus = document.getElementById('cnm-moment-save-status');
    var momentsList = document.getElementById('cnm-saved-moments-list');

    var lessonId = parseInt(playerWrapper.getAttribute('data-lesson-id'), 10);
    var studentId = parseInt(playerWrapper.getAttribute('data-student-id'), 10);
    var threshold = parseInt(playerWrapper.getAttribute('data-threshold'), 10);
    var savedPosition = parseInt(playerWrapper.getAttribute('data-saved-position') || '0', 10);
    var isCompleted = playerWrapper.getAttribute('data-is-completed') === '1';
    var restNonce = (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '');

    // ------------------------------------------------------------------
    // Playback Heartbeats & Watched Coverage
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
                setStatus('Progress could not be saved. Watched time during connection loss is not credited. Please check your connection before continuing.', 'warning');
                if (playbackStatus) playbackStatus.setAttribute('data-state', 'save-failed');
            });
        });
        return heartbeatChain;
    }

    // ------------------------------------------------------------------
    // Add to Plan Modal Handler (Connected REFOCUS Journey)
    // ------------------------------------------------------------------
    var btnAddToPlan = document.getElementById('cnm-btn-add-to-plan');
    var dialogAddPlan = document.getElementById('cnm-dialog-add-plan');
    var btnCancelAddPlan = document.getElementById('cnm-btn-cancel-add-plan');
    var btnConfirmAddPlan = document.getElementById('cnm-btn-confirm-add-plan');
    var planSaveStatus = document.getElementById('cnm-plan-save-status');
    var planModalError = document.getElementById('cnm-plan-modal-error');
    var pendingPlanActionId = null;

    if (btnAddToPlan && dialogAddPlan) {
        btnAddToPlan.addEventListener('click', function() {
            if (planModalError) planModalError.style.display = 'none';
            pendingPlanActionId = 'plan_lesson_' + lessonId + '_' + studentId + '_' + Date.now();
            if (typeof dialogAddPlan.showModal === 'function') {
                dialogAddPlan.showModal();
            } else {
                dialogAddPlan.style.display = 'block';
            }
        });
    }

    if (btnCancelAddPlan && dialogAddPlan) {
        btnCancelAddPlan.addEventListener('click', function() {
            if (typeof dialogAddPlan.close === 'function') {
                dialogAddPlan.close();
            } else {
                dialogAddPlan.style.display = 'none';
            }
        });
    }

    if (btnConfirmAddPlan) {
        btnConfirmAddPlan.addEventListener('click', function() {
            var dateInput = document.getElementById('cnm-plan-modal-date');
            var durInput = document.getElementById('cnm-plan-modal-duration');
            var critInput = document.getElementById('cnm-plan-modal-criterion');

            var targetDate = dateInput ? dateInput.value.trim() : '';
            var durationMins = durInput ? (parseInt(durInput.value, 10) || 25) : 25;
            var criterionText = critInput ? critInput.value.trim() : '';

            if (!targetDate) {
                if (planModalError) {
                    planModalError.textContent = 'Please select a scheduled date.';
                    planModalError.style.display = 'block';
                }
                return;
            }

            btnConfirmAddPlan.disabled = true;
            btnConfirmAddPlan.textContent = 'Adding...';
            if (planModalError) planModalError.style.display = 'none';

            var lessonTitle = <?php echo json_encode($lesson['title'] ?? 'Lesson'); ?>;
            var subjectName = <?php echo json_encode($subjectName ?: 'General'); ?>;

            var payload = {
                title: lessonTitle,
                subject: subjectName,
                chapter: lessonTitle,
                task_type: <?php echo $isReinforce ? "'Practice'" : "'Theory'"; ?>,
                date: targetDate,
                duration: durationMins,
                completion_criterion: criterionText,
                source: 'lesson',
                source_id: lessonId,
                source_url: '/dashboard/courses/lesson/' + lessonId + '?return_to=plan',
                source_title: lessonTitle,
                action_id: pendingPlanActionId || ('plan_lesson_' + lessonId + '_' + studentId + '_' + Date.now())
            };

            fetch('/wp-json/cnm-dashboard/v1/plan/task/create', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, data: d }; }); })
            .then(function(r) {
                btnConfirmAddPlan.disabled = false;
                btnConfirmAddPlan.textContent = 'Add to Plan →';
                if (r.ok && r.data && r.data.success) {
                    if (typeof dialogAddPlan.close === 'function') {
                        dialogAddPlan.close();
                    } else {
                        dialogAddPlan.style.display = 'none';
                    }
                    if (planSaveStatus) {
                        planSaveStatus.textContent = r.data.already_existed ? '✓ Already in Plan' : '✓ Added to Plan!';
                        planSaveStatus.style.display = 'inline';
                        setTimeout(function() { planSaveStatus.style.display = 'none'; }, 3000);
                    }
                } else {
                    if (planModalError) {
                        planModalError.textContent = (r.data && (r.data.message || r.data.error)) || 'Unable to add to plan.';
                        planModalError.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                btnConfirmAddPlan.disabled = false;
                btnConfirmAddPlan.textContent = 'Add to Plan →';
                if (planModalError) {
                    planModalError.textContent = 'Network error: ' + err.message;
                    planModalError.style.display = 'block';
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // Video Controls & Events
    // ------------------------------------------------------------------
    if (video) {
        video.addEventListener('loadedmetadata', function() {
            var dur = video.duration || 0;
            if (savedPosition > 0 && savedPosition < dur) {
                video.currentTime = savedPosition;
                lastPlayPos = savedPosition;
            }
            if (timeReadout) timeReadout.textContent = formatTime(video.currentTime) + ' / ' + formatTime(dur);

            // Check if honest captions track exists
            if (captionsBtn && video.textTracks && video.textTracks.length > 0) {
                captionsBtn.style.display = 'inline-flex';
            }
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
            if (video.seeking) return;
            if (video.ended) return;
            if (segmentOpen) enqueueHeartbeat('pause');
            segmentOpen = false;
        });

        video.addEventListener('seeking', function() {
            if (segmentOpen) enqueueHeartbeat('playback', lastPlayPos);
        });

        video.addEventListener('seeked', function() {
            lastPlayPos = video.currentTime;
            if (timeReadout) timeReadout.textContent = formatTime(video.currentTime) + ' / ' + formatTime(video.duration);
            enqueueHeartbeat('seek');
            segmentOpen = !video.paused;
        });

        function updateScrubberAria(cur, dur) {
            if (!scrubberTrack) return;
            var curSec = Math.floor(cur || 0);
            var durSec = Math.floor(dur || 0);
            scrubberTrack.setAttribute('aria-valuenow', curSec);
            if (durSec > 0) {
                scrubberTrack.setAttribute('aria-valuemax', durSec);
            }
            scrubberTrack.setAttribute('aria-valuetext', formatTime(curSec) + ' of ' + formatTime(durSec));
        }

        video.addEventListener('timeupdate', function() {
            var cur = video.currentTime;
            var dur = video.duration;
            if (!dur || isNaN(dur) || dur <= 0) return;
            if (scrubberFill) scrubberFill.style.width = Math.min(100, (cur / dur) * 100) + '%';
            if (timeReadout) timeReadout.textContent = formatTime(cur) + ' / ' + formatTime(dur);
            updateScrubberAria(cur, dur);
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

    // Playback Speed Cycling: 1.0x -> 1.25x -> 1.5x -> 2.0x -> 1.0x
    var speeds = [1.0, 1.25, 1.5, 2.0];
    var currentSpeedIdx = 0;
    if (speedBtn && video) {
        speedBtn.addEventListener('click', function() {
            currentSpeedIdx = (currentSpeedIdx + 1) % speeds.length;
            var newSpeed = speeds[currentSpeedIdx];
            video.playbackRate = newSpeed;
            speedBtn.textContent = (newSpeed === 1.25 ? '1.25' : newSpeed.toFixed(1)) + 'x';
        });
    }

    // Fullscreen Toggle
    if (fullscreenBtn && videoContainer) {
        fullscreenBtn.addEventListener('click', function() {
            if (!document.fullscreenElement) {
                if (videoContainer.requestFullscreen) {
                    videoContainer.requestFullscreen();
                } else if (videoContainer.webkitRequestFullscreen) {
                    videoContainer.webkitRequestFullscreen();
                }
            } else {
                if (document.exitFullscreen) {
                    document.exitFullscreen();
                }
            }
        });
    }

    // Honest Captions Toggle
    if (captionsBtn && video) {
        captionsBtn.addEventListener('click', function() {
            if (video.textTracks && video.textTracks.length > 0) {
                var track = video.textTracks[0];
                if (track.mode === 'showing') {
                    track.mode = 'hidden';
                    captionsBtn.style.color = 'var(--muted)';
                } else {
                    track.mode = 'showing';
                    captionsBtn.style.color = 'var(--gold)';
                }
            }
        });
    }

    // Keyboard Shortcuts (Space, ArrowLeft, ArrowRight, F)
    window.addEventListener('keydown', function(e) {
        var activeTag = document.activeElement ? document.activeElement.tagName.toLowerCase() : '';
        if (activeTag === 'input' || activeTag === 'textarea' || activeTag === 'select' || activeTag === 'button' || activeTag === 'summary' || activeTag === 'a') return;
        if (!video) return;

        if (e.code === 'Space' || e.key === ' ') {
            e.preventDefault();
            if (video.paused) { video.play(); } else { video.pause(); }
        } else if (e.code === 'ArrowLeft' || e.key === 'ArrowLeft') {
            e.preventDefault();
            video.currentTime = Math.max(0, video.currentTime - 5);
        } else if (e.code === 'ArrowRight' || e.key === 'ArrowRight') {
            e.preventDefault();
            video.currentTime = Math.min(video.duration || 0, video.currentTime + 5);
        } else if (e.key === 'f' || e.key === 'F') {
            if (fullscreenBtn) fullscreenBtn.click();
        }
    });

    if (scrubberTrack && video) {
        scrubberTrack.addEventListener('click', function(e) {
            var rect = scrubberTrack.getBoundingClientRect();
            var pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            if (video.duration && !isNaN(video.duration)) {
                video.currentTime = pct * video.duration;
                updateScrubberAria(video.currentTime, video.duration);
            }
        });

        // Accessible slider keyboard behavior (ArrowLeft/Right, PageUp/Down, Home, End)
        scrubberTrack.addEventListener('keydown', function(e) {
            if (!video.duration || isNaN(video.duration)) return;
            var step = 5;
            var dur = video.duration;
            var handled = true;

            switch (e.key) {
                case 'ArrowRight':
                case 'ArrowUp':
                    video.currentTime = Math.min(dur, video.currentTime + step);
                    break;
                case 'ArrowLeft':
                case 'ArrowDown':
                    video.currentTime = Math.max(0, video.currentTime - step);
                    break;
                case 'PageUp':
                    video.currentTime = Math.min(dur, video.currentTime + 30);
                    break;
                case 'PageDown':
                    video.currentTime = Math.max(0, video.currentTime - 30);
                    break;
                case 'Home':
                    video.currentTime = 0;
                    break;
                case 'End':
                    video.currentTime = dur;
                    break;
                default:
                    handled = false;
                    break;
            }

            if (handled) {
                e.preventDefault();
                e.stopPropagation();
                updateScrubberAria(video.currentTime, dur);
            }
        });
    }

    // Mark Lesson Completed button
    var pendingCompletionActionId = null;
    if (completeBtn) {
        completeBtn.addEventListener('click', function() {
            if (completeBtn.disabled) return;
            completeBtn.disabled = true;
            completeBtn.textContent = 'Recording completion...';

            if (!pendingCompletionActionId) {
                pendingCompletionActionId = 'comp_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
            }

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

    // ------------------------------------------------------------------
    // Saved Moments (Bookmarks) Capability: Keyboard-Operable & Idempotent Retry Loop
    // ------------------------------------------------------------------
    function attachMomentChipEvents(chip) {
        var jumpBtn = chip.querySelector('.cnm-moment-jump-btn');
        if (jumpBtn) {
            jumpBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var ts = parseInt(jumpBtn.getAttribute('data-timestamp'), 10);
                if (!isNaN(ts) && video) {
                    video.currentTime = ts;
                    if (video.paused) video.play();
                }
            });
        }

        var delBtn = chip.querySelector('.cnm-moment-del-btn');
        if (delBtn) {
            delBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var bmId = parseInt(delBtn.getAttribute('data-del-id'), 10);
                if (!bmId) return;
                delBtn.textContent = '...';
                delBtn.disabled = true;

                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks/' + bmId, {
                    method: 'DELETE',
                    headers: { 'X-WP-Nonce': restNonce }
                })
                .then(function(res) { return res.json(); })
                .then(function(d) {
                    if (d.success) {
                        chip.remove();
                    } else {
                        delBtn.textContent = '✕';
                        delBtn.disabled = false;
                        alert('Could not delete moment: ' + (d.message || d.error));
                    }
                })
                .catch(function(err) {
                    delBtn.textContent = '✕';
                    delBtn.disabled = false;
                    alert('Error deleting moment: ' + err.message);
                });
            });
        }
    }

    // Attach to existing pre-rendered chips
    document.querySelectorAll('.cnm-moment-chip').forEach(attachMomentChipEvents);

    var pendingBookmark = null;

    if (btnSaveMoment) {
        btnSaveMoment.addEventListener('click', function() {
            var payload;
            if (pendingBookmark) {
                // Preserve originally captured timestamp and action ID on retry:
                // DO NOT read video.currentTime again!
                payload = pendingBookmark;
            } else {
                var ts = video ? Math.floor(video.currentTime) : 0;
                var title = 'Moment at ' + formatTime(ts);
                var actionId = 'bm_' + lessonId + '_' + studentId + '_' + ts + '_' + Date.now();
                pendingBookmark = {
                    timestamp_seconds: ts,
                    title: title,
                    action_id: actionId
                };
                payload = pendingBookmark;
            }

            btnSaveMoment.disabled = true;
            if (momentSaveStatus) {
                momentSaveStatus.style.display = 'inline';
                momentSaveStatus.textContent = 'Saving...';
            }

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnSaveMoment.disabled = false;
                if (data.success && data.bookmark) {
                    // Confirmed acceptance: clear pending bookmark
                    pendingBookmark = null;
                    btnSaveMoment.textContent = '🔖 Save Moment';

                    if (momentSaveStatus) {
                        momentSaveStatus.textContent = data.already_saved ? '✓ Saved' : '✓ Moment saved!';
                        setTimeout(function() { momentSaveStatus.style.display = 'none'; }, 2000);
                    }

                    // If not already in DOM, append chip using safe DOM creation (Item 2 & 3)
                    var bm = data.bookmark;
                    var existingChip = document.querySelector('.cnm-moment-chip[data-timestamp="' + bm.timestamp_seconds + '"]');
                    if (!existingChip && momentsList) {
                        var chip = document.createElement('div');
                        chip.className = 'cnm-moment-chip';
                        chip.setAttribute('data-bookmark-id', bm.id);
                        chip.setAttribute('data-timestamp', bm.timestamp_seconds);
                        chip.setAttribute('role', 'group');
                        chip.setAttribute('aria-label', 'Saved moment at ' + formatTime(bm.timestamp_seconds));

                        var jumpBtn = document.createElement('button');
                        jumpBtn.type = 'button';
                        jumpBtn.className = 'cnm-moment-jump-btn';
                        jumpBtn.setAttribute('data-timestamp', bm.timestamp_seconds);
                        jumpBtn.setAttribute('aria-label', 'Jump to moment at ' + formatTime(bm.timestamp_seconds) + ': ' + (bm.title || ''));

                        var iconText = document.createTextNode('⏱ ');
                        jumpBtn.appendChild(iconText);

                        var timeSpan = document.createElement('span');
                        timeSpan.textContent = formatTime(bm.timestamp_seconds);
                        jumpBtn.appendChild(timeSpan);

                        var spaceNode = document.createTextNode(' ');
                        jumpBtn.appendChild(spaceNode);

                        var titleSpan = document.createElement('span');
                        titleSpan.className = 'cnm-moment-title';
                        titleSpan.textContent = bm.title || '';
                        jumpBtn.appendChild(titleSpan);

                        var delBtn = document.createElement('button');
                        delBtn.type = 'button';
                        delBtn.className = 'cnm-moment-del-btn';
                        delBtn.setAttribute('data-del-id', bm.id);
                        delBtn.setAttribute('aria-label', 'Remove moment at ' + formatTime(bm.timestamp_seconds));
                        delBtn.setAttribute('title', 'Remove moment');
                        delBtn.textContent = '✕';

                        chip.appendChild(jumpBtn);
                        chip.appendChild(delBtn);
                        momentsList.appendChild(chip);
                        attachMomentChipEvents(chip);
                    }
                } else {
                    // Preserve pendingBookmark for retry
                    btnSaveMoment.textContent = '↻ Retry Save at ' + formatTime(payload.timestamp_seconds);
                    if (momentSaveStatus) {
                        momentSaveStatus.textContent = 'Error: ' + (data.message || data.error);
                        setTimeout(function() { momentSaveStatus.style.display = 'none'; }, 4000);
                    }
                }
            })
            .catch(function(err) {
                // Preserve pendingBookmark for retry
                btnSaveMoment.disabled = false;
                btnSaveMoment.textContent = '↻ Retry Save at ' + formatTime(payload.timestamp_seconds);
                if (momentSaveStatus) {
                    momentSaveStatus.textContent = 'Failed: ' + err.message;
                    setTimeout(function() { momentSaveStatus.style.display = 'none'; }, 4000);
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // Tabs Navigation
    // ------------------------------------------------------------------
    var tabs = document.querySelectorAll('#cnm-lesson-tabs button');
    var panes = document.querySelectorAll('.cnm-tab-pane');
    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            var target = tab.getAttribute('data-tab');
            tabs.forEach(function(t) {
                t.classList.remove('active');
                t.setAttribute('aria-selected', 'false');
            });
            tab.classList.add('active');
            tab.setAttribute('aria-selected', 'true');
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
    // Student Notes Persistence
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
                    setNoteStatus('Not saved to your account. Your draft is kept on this device.', '#f87171');
                }
            })
            .catch(function() {
                btnSaveNote.disabled = false;
                setNoteStatus('Not saved to your account. Your draft is kept on this device.', '#f87171');
            });
        });
    }

    // ------------------------------------------------------------------
    // Checkpoint Diagnostic Interaction
    // ------------------------------------------------------------------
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
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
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

    var CHK_SUBMIT_PENDING_KEY = 'cnm-chk-submit-pending:' + studentId + ':' + chkId + ':' + chkAttemptNumber;
    var pendingChkSubmit = null;
    try {
        var rawChkPending = sessionStorage.getItem(CHK_SUBMIT_PENDING_KEY);
        if (rawChkPending) {
            var parsedChk = JSON.parse(rawChkPending);
            if (parsedChk && parsedChk.actionId && parsedChk.answers && typeof parsedChk.answers === 'object') {
                pendingChkSubmit = parsedChk;
            }
        }
    } catch (e) {}

    function setQuizInputsLockedForSubmit(locked, frozenAnswers) {
        document.querySelectorAll('.cnm-quiz-question-box').forEach(function(box) {
            var qId = box.getAttribute('data-question-id');
            var targetVal = (frozenAnswers && frozenAnswers[qId] !== undefined) ? String(frozenAnswers[qId]) : null;
            box.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
                if (targetVal !== null) {
                    inp.checked = (inp.value === targetVal);
                    var lbl = inp.closest('.answer');
                    if (lbl) lbl.classList.toggle('selected', inp.checked);
                }
                inp.disabled = !!locked;
            });
        });
    }

    if (pendingChkSubmit && chkInteractivePanel && chkInteractivePanel.style.display !== 'none') {
        setQuizInputsLockedForSubmit(true, pendingChkSubmit.answers);
        if (chkErrorBox) {
            chkErrorBox.textContent = 'Unresolved checkpoint submission preserved. Preserving retry identity and answers.';
            chkErrorBox.style.display = 'block';
        }
        if (btnSubmitChk) btnSubmitChk.style.display = 'none';
        if (btnRetryChk) {
            btnRetryChk.style.display = 'inline-block';
            btnRetryChk.onclick = submitCheckpointEval;
        }
    }

    function clearPendingChkSubmit() {
        pendingChkSubmit = null;
        try { sessionStorage.removeItem(CHK_SUBMIT_PENDING_KEY); } catch (e) {}
    }

    function submitCheckpointEval() {
        if (chkErrorBox) chkErrorBox.style.display = 'none';
        if (chkSuccessBox) chkSuccessBox.style.display = 'none';
        if (btnRetryChk) btnRetryChk.style.display = 'none';
        if (btnSubmitChk) {
            btnSubmitChk.style.display = 'inline-block';
            btnSubmitChk.disabled = true;
            btnSubmitChk.textContent = 'Evaluating on server...';
        }

        if (!pendingChkSubmit || !pendingChkSubmit.actionId || !pendingChkSubmit.answers) {
            pendingChkSubmit = {
                actionId: 'chk_sub_' + chkId + '_s' + studentId + '_a' + chkAttemptNumber + '_' + Date.now(),
                answers: gatherAnswers(),
                attemptNumber: chkAttemptNumber
            };
            try { sessionStorage.setItem(CHK_SUBMIT_PENDING_KEY, JSON.stringify(pendingChkSubmit)); } catch (e) {}
        }
        var submitActionId = pendingChkSubmit.actionId;
        var answers = pendingChkSubmit.answers;
        setQuizInputsLockedForSubmit(true, answers);

        fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/submit', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                action_id: submitActionId,
                answers: answers,
                attempt_number: chkAttemptNumber,
                student_id: studentId
            })
        })
        .then(function(res) {
            return res.text().then(function(t) {
                var json = null;
                try { json = JSON.parse(t); } catch (e) { json = null; }
                return { ok: res.ok, status: res.status, data: json, raw: t };
            });
        })
        .then(function(resp) {
            var data = resp.data || {};
            if (resp.ok && data.success && (data.evaluation || data.score_percentage !== undefined)) {
                clearPendingChkSubmit();
                setQuizInputsLockedForSubmit(false, null);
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

                var autopsyLinkEl = document.getElementById('cnm-checkpoint-mock-autopsy-link');
                var submittedAttemptId = (evalData.attempt && evalData.attempt.id) ? evalData.attempt.id : (evalData.attempt_id || (typeof chkAttemptId !== 'undefined' ? chkAttemptId : 0));
                if (autopsyLinkEl && submittedAttemptId) {
                    var baseAutopsyUrl = autopsyLinkEl.getAttribute('data-base-url') || '/dashboard/refocus/mock-autopsy';
                    autopsyLinkEl.href = baseAutopsyUrl + (baseAutopsyUrl.indexOf('?') !== -1 ? '&' : '?') + 'attempt_id=' + encodeURIComponent(submittedAttemptId);
                    autopsyLinkEl.style.display = 'inline-flex';
                }

                var listEl = document.getElementById('cnm-checkpoint-results-list');
                var resultsList = evalData.results || (evalData.attempt ? evalData.attempt.detailed_results : []);
                if (listEl && Array.isArray(resultsList)) {
                    listEl.innerHTML = '';
                    resultsList.forEach(function(r, idx) {
                        var card = document.createElement('div');
                        card.className = 'card';
                        card.style.background = '#141715';
                        card.setAttribute('data-question-id', r.question_id || (idx + 1));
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
                            '<div class="mini">Your answer: <strong style="color:var(--text);">' + (r.student_answer || r.user_choice || '—') + '</strong> · Correct: <strong style="color:var(--gold);">' + (r.correct_answer || r.correct_choice || '') + '</strong></div>' +
                            (r.explanation ? '<div class="feedback" style="margin-top:10px; font-size:12px;">' + r.explanation + '</div>' : '') +
                            mistakeRevisionBtn;
                        listEl.appendChild(card);
                    });
                }
                if (typeof practiceAfterSubmit === 'function') { practiceAfterSubmit(data); }
            } else if (resp.status >= 500 || !resp.data) {
                if (chkErrorBox) {
                    chkErrorBox.textContent = 'Server error (' + resp.status + '): ' + (data.message || data.error || 'Temporary failure') + '. Preserving retry identity and answers.';
                    chkErrorBox.style.display = 'block';
                }
                if (btnSubmitChk) btnSubmitChk.style.display = 'none';
                if (btnRetryChk) {
                    btnRetryChk.style.display = 'inline-block';
                    btnRetryChk.onclick = submitCheckpointEval;
                }
            } else {
                clearPendingChkSubmit();
                setQuizInputsLockedForSubmit(false, null);
                if (chkErrorBox) {
                    chkErrorBox.textContent = 'Submission error: ' + (data.message || data.error || ('HTTP ' + resp.status));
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
                chkErrorBox.textContent = 'Network or submission error: ' + err.message + '. Preserving retry identity and answers.';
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
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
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

    // ------------------------------------------------------------------
    // REINFORCE academic loop: independent attempt first, separate assisted / solution-viewed evidence,
    // mistake-capture feedback and later reassessment. Evidence is recorded and decided on the server.
    // ------------------------------------------------------------------
    var practiceBoot = window.CNM_PRACTICE || null;
    var PRACTICE_BASE = '/wp-json/cnm-dashboard/v1/practice/';

    function practiceRandomId(prefix) {
        return prefix + '_' + chkId + '_s' + studentId + '_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 8);
    }
    function practiceRequest(method, path, body) {
        var opts = { method: method, headers: { 'X-WP-Nonce': restNonce } };
        if (body) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(body);
        }
        return fetch(PRACTICE_BASE + path, opts).then(function(res) {
            return res.text().then(function(t) {
                var json;
                try { json = JSON.parse(t); } catch (e) { json = { error: 'bad_response', message: 'Unexpected server response.' }; }
                return { status: res.status, data: json };
            });
        });
    }
    function practicePendingKey(kind, id) { return 'cnm-practice-pending:' + studentId + ':' + lessonId + ':' + kind + ':' + id; }
    function practiceGetPending(kind, id) {
        try {
            var rec = JSON.parse(sessionStorage.getItem(practicePendingKey(kind, id)) || 'null');
            return (rec && rec.id) ? rec : null;
        } catch (e) { return null; }
    }
    // Unresolved requests retain BOTH their original action_id identity AND original payload across retries/reloads.
    function practiceEnsurePending(kind, id, payload) {
        var existing = practiceGetPending(kind, id);
        if (existing) return existing;
        var rec = { id: practiceRandomId(kind), payload: payload || {} };
        try { sessionStorage.setItem(practicePendingKey(kind, id), JSON.stringify(rec)); } catch (e) {}
        return rec;
    }
    function practiceClearPending(kind, id) { try { sessionStorage.removeItem(practicePendingKey(kind, id)); } catch (e) {} }

    function practiceSetQuestionChoicesLocked(qid, locked, forcedChoice) {
        var box = document.querySelector('.cnm-quiz-question-box[data-question-id="' + qid + '"]');
        if (!box) return;
        box.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
            if (forcedChoice !== null && forcedChoice !== undefined && forcedChoice !== '') {
                inp.checked = (inp.value === String(forcedChoice));
                var lbl = inp.closest('.answer');
                if (lbl) lbl.classList.toggle('selected', inp.checked);
            }
            inp.disabled = !!locked;
        });
    }

    function practiceShowError(ctrl, message, retryFn) {
        var box = ctrl.querySelector('.cnm-practice-error');
        if (!box) return;
        box.querySelector('.cnm-practice-error-text').textContent = message;
        box.style.display = 'block';
        ctrl._retry = retryFn;
    }
    function practiceHideError(ctrl) {
        var box = ctrl.querySelector('.cnm-practice-error');
        if (box) box.style.display = 'none';
        ctrl._retry = null;
    }

    function renderPracticeStatus(ctrl) {
        var el = ctrl.querySelector('.cnm-practice-status');
        if (!el) return;
        var locked = ctrl.getAttribute('data-locked') === '1';
        var hint = ctrl.getAttribute('data-hint-seen') === '1';
        var sol = ctrl.getAttribute('data-solution-seen') === '1';
        var mode = sol ? 'solution_viewed' : (hint ? 'assisted' : (locked ? 'independent' : 'unanswered'));
        var text = {
            solution_viewed: 'Solution viewed \u2014 this question will not count as independently solved.',
            assisted: 'Assisted \u2014 a hint was viewed for this question.',
            independent: 'Independent attempt recorded \u2713 \u2014 hints and the worked solution are now available.',
            unanswered: 'Not attempted yet \u2014 choose your answer to record your independent attempt.'
        }[mode];
        el.textContent = text;
        el.style.color = (mode === 'independent') ? 'var(--green)' : (mode === 'unanswered' ? 'var(--muted)' : '#f0b36b');
        ctrl.setAttribute('data-mode', mode);
    }

    function practiceRecordAnswer(qid, choice) {
        var ctrl = document.querySelector('.cnm-practice-controls[data-question-id="' + qid + '"]');
        if (!ctrl || ctrl.getAttribute('data-locked') === '1') return;
        var pending = practiceEnsurePending('answer', qid, { choice_id: choice, attempt_number: chkAttemptNumber });
        var authoritativeChoice = (pending.payload && pending.payload.choice_id) ? pending.payload.choice_id : choice;
        practiceSetQuestionChoicesLocked(qid, true, authoritativeChoice);
        var retry = function() { practiceRecordAnswer(qid, authoritativeChoice); };
        practiceRequest('POST', 'answer', {
            checkpoint_id: chkId, question_id: parseInt(qid, 10), choice_id: authoritativeChoice,
            attempt_number: chkAttemptNumber, student_id: studentId,
            action_id: pending.id
        }).then(function(r) {
            if (r.data && r.data.success) {
                var serverChoice = r.data.choice_id || authoritativeChoice;
                practiceClearPending('answer', qid);
                ctrl.setAttribute('data-locked', '1');
                practiceSetQuestionChoicesLocked(qid, false, serverChoice);
                practiceHideError(ctrl);
                renderPracticeStatus(ctrl);
            } else if (r.status >= 400 && r.status < 500) {
                practiceClearPending('answer', qid);
                practiceSetQuestionChoicesLocked(qid, false, null);
                practiceShowError(ctrl, (r.data && r.data.message) || 'Your attempt could not be recorded.', retry);
            } else {
                practiceShowError(ctrl, ((r.data && r.data.message) || 'Your attempt could not be confirmed.') + ' Original answer locked for retry.', retry);
            }
        }).catch(function() {
            practiceShowError(ctrl, 'Network problem: your attempt was not recorded yet. Original answer locked for retry.', retry);
        });
    }

    function practiceReveal(ctrl, kind, skip) {
        var qid = ctrl.getAttribute('data-question-id');
        var gate = ctrl.querySelector('.cnm-practice-gate');
        var locked = ctrl.getAttribute('data-locked') === '1';
        if (!locked && !skip) {
            gate.setAttribute('data-kind', kind);
            gate.style.display = 'block';
            return;
        }
        gate.style.display = 'none';
        var pending = practiceEnsurePending(kind, qid, { kind: kind, skip_attempt: !!skip });
        var effectiveSkip = (pending.payload && pending.payload.skip_attempt !== undefined) ? !!pending.payload.skip_attempt : !!skip;
        var retry = function() { practiceReveal(ctrl, kind, effectiveSkip); };
        practiceRequest('POST', 'reveal', {
            checkpoint_id: chkId, question_id: parseInt(qid, 10), kind: kind, skip_attempt: effectiveSkip,
            attempt_number: chkAttemptNumber, student_id: studentId,
            action_id: pending.id
        }).then(function(r) {
            var d = r.data || {};
            if (d.success) {
                practiceClearPending(kind, qid);
                practiceHideError(ctrl);
                var box = ctrl.querySelector(kind === 'hint' ? '.cnm-practice-hint' : '.cnm-practice-solution');
                box.querySelector(kind === 'hint' ? '.cnm-practice-hint-text' : '.cnm-practice-solution-text').textContent = (kind === 'hint' ? d.hint : d.solution) || '';
                box.style.display = 'block';
                ctrl.setAttribute(kind === 'hint' ? 'data-hint-seen' : 'data-solution-seen', '1');
                renderPracticeStatus(ctrl);
            } else if (d.error === 'attempt_first') {
                practiceClearPending(kind, qid);
                gate.setAttribute('data-kind', kind);
                gate.style.display = 'block';
            } else {
                if (r.status >= 400 && r.status < 500) practiceClearPending(kind, qid);
                practiceShowError(ctrl, d.message || 'Could not reveal this. Nothing was recorded.', retry);
            }
        }).catch(function() {
            practiceShowError(ctrl, 'Network problem: nothing was revealed or recorded. Retry to continue.', retry);
        });
    }

    function renderPracticeSummary(summary) {
        var box = document.getElementById('cnm-practice-summary');
        if (!box || !summary) return;
        var c = summary.counts || {};
        var ind = (c.independent_correct || 0) + (c.independent_incorrect || 0);
        var asst = (c.assisted_correct || 0) + (c.assisted_incorrect || 0);
        var sv = (c.solution_viewed_correct || 0) + (c.solution_viewed_incorrect || 0);
        box.textContent = '';
        var h = document.createElement('div');
        h.style.fontWeight = '700';
        h.textContent = 'Practice evidence: ' + (summary.independently_solved || 0) + ' of ' + (summary.total_questions || 0) + ' solved independently';
        var l = document.createElement('div');
        l.className = 'mini';
        l.style.marginTop = '6px';
        l.id = 'cnm-practice-summary-breakdown';
        l.textContent = 'Independent attempts: ' + ind + ' (' + (c.independent_correct || 0) + ' correct) \u00b7 Assisted (hint): ' + asst + ' \u00b7 Solution viewed: ' + sv + ' \u00b7 Not attempted: ' + (c.unanswered || 0);
        var n = document.createElement('div');
        n.className = 'mini';
        n.style.marginTop = '6px';
        n.textContent = summary.evidence_note || '';
        box.appendChild(h); box.appendChild(l); box.appendChild(n);
        box.style.display = 'block';

        var labels = { independent: null, assisted: 'Assisted (hint)', solution_viewed: 'Solution viewed', unanswered: 'Not attempted' };
        (summary.questions || []).forEach(function(q) {
            var card = document.querySelector('#cnm-checkpoint-results-list [data-question-id="' + q.question_id + '"]');
            if (!card) return;
            var old = card.querySelector('.cnm-mode-badge');
            if (old) old.parentNode.removeChild(old);
            var label = labels[q.mode];
            if (q.mode === 'independent') label = q.is_correct ? 'Solved independently' : 'Independent attempt';
            var b = document.createElement('span');
            b.className = 'tag cnm-mode-badge';
            b.setAttribute('data-mode', q.mode);
            b.setAttribute('data-independent-solve', q.counts_as_independent_solve ? '1' : '0');
            b.style.marginLeft = '6px';
            b.textContent = label;
            var headerRow = card.firstElementChild;
            if (headerRow) headerRow.appendChild(b);
        });
    }

    function renderCapture(practice) {
        var box = document.getElementById('cnm-practice-capture-status');
        var txt = document.getElementById('cnm-practice-capture-text');
        var retryBtn = document.getElementById('cnm-practice-capture-retry');
        if (!box || !txt || !practice) return;
        box.style.display = 'block';
        var needRetry = false;
        if (practice.error) {
            txt.textContent = 'Your answers are saved, but adding mistakes to your Revision Queue did not finish.';
            needRetry = true;
        } else {
            var c = practice.capture || {};
            if (!c.missed) {
                txt.textContent = 'No mistakes to review \u2014 nothing was added to your Revision Queue.';
            } else {
                txt.textContent = c.missed + ' mistake(s) captured: ' + c.newly_added + ' newly added, ' + c.already_in_revision + ' already in your Revision Queue. Each returns later as a reassessment.';
                if (c.failed > 0) { txt.textContent += ' ' + c.failed + ' could not be saved yet.'; needRetry = true; }
            }
        }
        if (retryBtn) retryBtn.style.display = needRetry ? 'inline-block' : 'none';
    }

    function renderReassessments(list) {
        var card = document.getElementById('cnm-reassess-card');
        var host = document.getElementById('cnm-reassess-list');
        if (!card || !host) return;
        host.textContent = '';
        if (!list || !list.length) { card.style.display = 'none'; return; }
        card.style.display = 'block';
        list.forEach(function(item) {
            var wrap = document.createElement('div');
            wrap.className = 'cnm-reassess-item';
            wrap.setAttribute('data-reassessment-id', item.id);
            wrap.setAttribute('data-status', item.status);
            wrap.style.cssText = 'background:#141715; border:1px solid var(--line); border-radius:8px; padding:12px 14px;';
            var q = document.createElement('div');
            q.style.cssText = 'font-weight:600; margin-bottom:8px;';
            q.textContent = item.question_text;
            wrap.appendChild(q);
            var state = document.createElement('div');
            state.className = 'mini cnm-reassess-state';
            state.setAttribute('role', 'status');
            wrap.appendChild(state);
            if (item.status === 'passed') {
                practiceClearPending('reassess', item.id);
                state.textContent = '\u2713 Passed independently';
                state.style.color = 'var(--green)';
            } else if (!item.is_due) {
                practiceClearPending('reassess', item.id);
                if (item.status === 'failed') {
                    state.textContent = 'Not correct last time \u2014 rescheduled for ' + item.due_date + ' after revision.';
                    state.style.color = '#f0b36b';
                } else {
                    state.textContent = 'Opens on ' + item.due_date + ' (after your revision).';
                }
            } else {
                var pendingRa = practiceGetPending('reassess', item.id);
                var lockedChoice = (pendingRa && pendingRa.payload && pendingRa.payload.choice_id) ? String(pendingRa.payload.choice_id) : null;
                if (lockedChoice) {
                    state.textContent = 'Unresolved answer preserved. Press submit again \u2014 it will not be counted twice.';
                    state.style.color = '#f87171';
                } else if (item.status === 'failed') {
                    state.textContent = 'Scheduled reassessment ready \u2014 answer independently without hints.';
                    state.style.color = '#f0b36b';
                }
                var form = document.createElement('div');
                form.className = 'cnm-reassess-form';
                form.style.cssText = 'display:flex; flex-direction:column; gap:8px; margin-top:8px;';
                item.choices.forEach(function(ch) {
                    var lab = document.createElement('label');
                    lab.className = 'answer';
                    lab.style.cssText = 'display:flex; align-items:center; gap:10px; cursor:pointer; min-height:44px;';
                    var inp = document.createElement('input');
                    inp.type = 'radio';
                    inp.name = 'reassess_' + item.id;
                    inp.value = ch.id;
                    inp.className = 'cnm-reassess-choice';
                    inp.style.accentColor = 'var(--gold)';
                    if (lockedChoice !== null) {
                        inp.checked = (ch.id === lockedChoice);
                        inp.disabled = true;
                    }
                    var s1 = document.createElement('strong'); s1.style.color = 'var(--gold)'; s1.textContent = ch.id + '.';
                    var s2 = document.createElement('span'); s2.textContent = ch.text;
                    lab.appendChild(inp); lab.appendChild(s1); lab.appendChild(s2);
                    form.appendChild(lab);
                });
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn primary cnm-reassess-submit';
                btn.style.minHeight = '44px';
                btn.textContent = 'Submit reassessment';
                btn.addEventListener('click', function() { submitReassessment(item, wrap, btn); });
                form.appendChild(btn);
                wrap.appendChild(form);
                var fb = document.createElement('div');
                fb.className = 'feedback cnm-reassess-feedback';
                fb.style.cssText = 'display:none; margin-top:10px; font-size:12px;';
                wrap.appendChild(fb);
            }
            host.appendChild(wrap);
        });
    }

    function submitReassessment(item, wrap, btn) {
        var existingPending = practiceGetPending('reassess', item.id);
        var picked = wrap.querySelector('.cnm-reassess-choice:checked');
        var state = wrap.querySelector('.cnm-reassess-state');
        var fb = wrap.querySelector('.cnm-reassess-feedback');
        var chosenVal = (existingPending && existingPending.payload && existingPending.payload.choice_id)
            ? String(existingPending.payload.choice_id)
            : (picked ? picked.value : '');
        if (!chosenVal) { state.textContent = 'Choose an answer first.'; state.style.color = '#f0b36b'; return; }
        var pending = practiceEnsurePending('reassess', item.id, { choice_id: chosenVal });
        chosenVal = (pending.payload && pending.payload.choice_id) ? String(pending.payload.choice_id) : chosenVal;
        wrap.querySelectorAll('.cnm-reassess-choice').forEach(function(inp) {
            inp.checked = (inp.value === chosenVal);
            inp.disabled = true;
        });
        btn.disabled = true;
        state.textContent = 'Checking on the server...';
        practiceRequest('POST', 'reassess', {
            reassessment_id: item.id, choice_id: chosenVal, action_id: pending.id, student_id: studentId
        }).then(function(r) {
            btn.disabled = false;
            var d = r.data || {};
            if (d.success) {
                practiceClearPending('reassess', item.id);
                state.style.color = d.is_correct ? 'var(--green)' : '#f0b36b';
                if (d.is_correct) {
                    state.textContent = '\u2713 Correct \u2014 passed independently.';
                    fb.textContent = 'Correct answer: ' + d.correct_choice_id + '. ' + (d.explanation || '');
                    fb.style.display = 'block';
                    refreshReassessments();
                } else {
                    state.textContent = '\u2715 Not correct this time \u2014 rescheduled for ' + (d.due_date || 'your next revision day') + ' after revision.';
                    fb.textContent = 'Correct answer: ' + d.correct_choice_id + '. ' + (d.explanation || '');
                    fb.style.display = 'block';
                    // Feedback was revealed and reassessment is now rescheduled server-side: remove immediate retry form.
                    btn.style.display = 'none';
                    wrap.setAttribute('data-status', 'failed');
                }
            } else if (r.status >= 400 && r.status < 500) {
                practiceClearPending('reassess', item.id);
                wrap.querySelectorAll('.cnm-reassess-choice').forEach(function(inp) { inp.disabled = false; });
                state.style.color = '#f87171';
                state.textContent = (d.message || 'Could not record your answer.');
            } else {
                state.style.color = '#f87171';
                state.textContent = (d.message || 'Could not record your answer.') + ' Original answer locked; press submit again to retry.';
            }
        }).catch(function() {
            btn.disabled = false;
            state.style.color = '#f87171';
            state.textContent = 'Network problem: your answer was not confirmed. Press submit again \u2014 it will not be counted twice.';
        });
    }

    function refreshReassessments() {
        return practiceRequest('GET', 'reassessments?lesson_id=' + lessonId + '&student_id=' + studentId).then(function(r) {
            if (r.data && r.data.success) renderReassessments(r.data.reassessments || []);
        }).catch(function() {});
    }

    function runCapture(attemptNumber) {
        return practiceRequest('POST', 'capture', {
            checkpoint_id: chkId, attempt_number: attemptNumber, student_id: studentId
        }).then(function(r) {
            if (r.data && r.data.success) {
                renderCapture(r.data.practice);
                return refreshReassessments();
            }
            renderCapture({ error: 'capture_failed' });
        }).catch(function() { renderCapture({ error: 'capture_failed' }); });
    }

    function practiceAfterSubmit(data) {
        if (!practiceBoot || !data) return;
        var pr = data.practice || null;
        if (pr && pr.summary) renderPracticeSummary(pr.summary);
        if (pr) renderCapture(pr);
        refreshReassessments();
    }

    if (practiceBoot && practiceBoot.enabled) {
        document.querySelectorAll('.cnm-practice-controls').forEach(function(ctrl) {
            renderPracticeStatus(ctrl);
            var qid = ctrl.getAttribute('data-question-id');
            if (ctrl.getAttribute('data-locked') === '1') {
                practiceClearPending('answer', qid);
            } else {
                var pendingAns = practiceGetPending('answer', qid);
                if (pendingAns && pendingAns.payload && pendingAns.payload.choice_id) {
                    var lockedAns = String(pendingAns.payload.choice_id);
                    practiceSetQuestionChoicesLocked(qid, true, lockedAns);
                    practiceShowError(ctrl, 'Unresolved attempt preserved. Retry to confirm your locked answer.', function() {
                        practiceRecordAnswer(qid, lockedAns);
                    });
                }
            }
        });
        document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(input) {
            input.addEventListener('change', function() {
                var box = input.closest('.cnm-quiz-question-box');
                if (box) practiceRecordAnswer(box.getAttribute('data-question-id'), input.value);
            });
        });
        document.addEventListener('click', function(e) {
            var rb = e.target.closest('.cnm-practice-reveal');
            if (rb) { practiceReveal(rb.closest('.cnm-practice-controls'), rb.getAttribute('data-kind'), false); return; }
            var sk = e.target.closest('.cnm-practice-skip');
            if (sk) {
                var c = sk.closest('.cnm-practice-controls');
                practiceReveal(c, c.querySelector('.cnm-practice-gate').getAttribute('data-kind') || 'solution', true);
                return;
            }
            var rt = e.target.closest('.cnm-practice-retry');
            if (rt) { var c2 = rt.closest('.cnm-practice-controls'); if (c2 && c2._retry) c2._retry(); return; }
            if (e.target.closest('#cnm-practice-capture-retry')) { runCapture(practiceBoot.attemptNumber || chkAttemptNumber); }
        });
        if (practiceBoot.summary) renderPracticeSummary(practiceBoot.summary);
        renderReassessments(practiceBoot.reassessments || []);
        if (practiceBoot.completed && practiceBoot.capturePending > 0) {
            runCapture(practiceBoot.attemptNumber || chkAttemptNumber);
        }
    }
    // ------------------------------------------------------------------
    // Contextual Timestamped Doubts Form: Single Pending Action ID & Idempotent Submission Loop
    // ------------------------------------------------------------------
    var toggleDoubtBtn = document.getElementById('cnm-btn-toggle-ask-doubt');
    var doubtFormBox = document.getElementById('cnm-doubt-form-box');
    var btnCancelDoubt = document.getElementById('cnm-btn-cancel-doubt');
    var btnDiscardDoubt = document.getElementById('cnm-btn-discard-doubt');
    var btnSubmitDoubt = document.getElementById('cnm-btn-submit-doubt');
    var lockedTimeSpan = document.getElementById('cnm-doubt-locked-time');

    var capturedDoubtTimestamp = 0;
    var DOUBT_PREFIX = 'cnm-doubt-draft:';
    var DOUBT_DRAFT_KEY = DOUBT_PREFIX + studentId + ':' + lessonId;
    var DOUBT_PENDING_KEY = 'cnm-doubt-pending:' + studentId + ':' + lessonId;
    var pendingDoubt = null;

    function restoreDoubtState() {
        var titleInput = document.getElementById('cnm-doubt-title-input');
        var contentInput = document.getElementById('cnm-doubt-content-input');
        var errBox = document.getElementById('cnm-doubt-form-error');

        // Check for preserved pending submission first (across reload / re-auth / failed attempt)
        try {
            var rawPending = sessionStorage.getItem(DOUBT_PENDING_KEY);
            if (rawPending) {
                pendingDoubt = JSON.parse(rawPending);
                if (pendingDoubt && pendingDoubt.actionId) {
                    if (titleInput && pendingDoubt.title) {
                        titleInput.value = pendingDoubt.title;
                        titleInput.readOnly = true;
                    }
                    if (contentInput && pendingDoubt.content) {
                        contentInput.value = pendingDoubt.content;
                        contentInput.readOnly = true;
                    }
                    if (pendingDoubt.timestamp !== undefined) {
                        capturedDoubtTimestamp = pendingDoubt.timestamp;
                        if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
                    }
                    if (btnSubmitDoubt) btnSubmitDoubt.textContent = '↻ Retry Submission';
                    if (btnDiscardDoubt) {
                        btnDiscardDoubt.textContent = 'Discard Pending Request';
                        btnDiscardDoubt.style.display = 'inline-block';
                    }
                    if (errBox) {
                        errBox.textContent = '⚠️ Preserved unresolved submission from earlier attempt. Retrying will check and resend the original submission. Input fields are locked to preserve submission identity. Click "Discard Pending Request" to start a new doubt (local browser state only; does not delete server records).';
                        errBox.style.display = 'block';
                    }
                    return true;
                }
            }
        } catch (e) {}

        // Fall back to stored draft (editable)
        if (titleInput) titleInput.readOnly = false;
        if (contentInput) contentInput.readOnly = false;
        try {
            var rawDraft = sessionStorage.getItem(DOUBT_DRAFT_KEY);
            if (rawDraft) {
                var draft = JSON.parse(rawDraft);
                if (draft) {
                    if (titleInput && draft.title) titleInput.value = draft.title;
                    if (contentInput && draft.content) contentInput.value = draft.content;
                    if (draft.timestamp !== undefined) {
                        capturedDoubtTimestamp = draft.timestamp;
                        if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
                    }
                }
            }
        } catch (e) {}
        return false;
    }

    // Initialize state on page load
    restoreDoubtState();

    if (toggleDoubtBtn && doubtFormBox) {
        toggleDoubtBtn.addEventListener('click', function() {
            var isOpen = (doubtFormBox.style.display === 'block');
            if (isOpen) {
                doubtFormBox.style.display = 'none';
            } else {
                var hasPending = restoreDoubtState();
                if (!hasPending && !pendingDoubt) {
                    // Capture timestamp at the exact moment form opens
                    capturedDoubtTimestamp = video ? Math.floor(video.currentTime) : 0;
                    if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
                }
                doubtFormBox.style.display = 'block';
                saveDoubtDraft();
            }
        });
    }

    // Save draft on typing (only when no unresolved submission is pending)
    var titleInput = document.getElementById('cnm-doubt-title-input');
    var contentInput = document.getElementById('cnm-doubt-content-input');
    function saveDoubtDraft() {
        if (pendingDoubt && pendingDoubt.actionId) return;
        try {
            sessionStorage.setItem(DOUBT_DRAFT_KEY, JSON.stringify({
                title: titleInput ? titleInput.value : '',
                content: contentInput ? contentInput.value : '',
                timestamp: capturedDoubtTimestamp
            }));
        } catch (e) {}
    }
    if (titleInput) titleInput.addEventListener('input', saveDoubtDraft);
    if (contentInput) contentInput.addEventListener('input', saveDoubtDraft);

    if (btnCancelDoubt && doubtFormBox) {
        btnCancelDoubt.addEventListener('click', function() {
            doubtFormBox.style.display = 'none';
        });
    }

    if (btnDiscardDoubt) {
        btnDiscardDoubt.addEventListener('click', function() {
            try {
                sessionStorage.removeItem(DOUBT_PENDING_KEY);
                sessionStorage.removeItem(DOUBT_DRAFT_KEY);
            } catch (e) {}
            pendingDoubt = null;
            if (titleInput) {
                titleInput.value = '';
                titleInput.readOnly = false;
            }
            if (contentInput) {
                contentInput.value = '';
                contentInput.readOnly = false;
            }
            var errBox = document.getElementById('cnm-doubt-form-error');
            if (errBox) {
                errBox.style.display = 'none';
                errBox.textContent = '';
            }
            if (btnSubmitDoubt) {
                btnSubmitDoubt.disabled = false;
                btnSubmitDoubt.textContent = 'Submit Doubt';
            }
            btnDiscardDoubt.style.display = 'none';
        });
    }

    if (btnSubmitDoubt) {
        btnSubmitDoubt.addEventListener('click', function() {
            var errBox = document.getElementById('cnm-doubt-form-error');
            var succBox = document.getElementById('cnm-doubt-form-success');

            // Preserve submission identity across retries:
            // If already pending, reuse existing pending identity, title, content, timestamp (DO NOT MUTATE)
            var isRetry = !!(pendingDoubt && pendingDoubt.actionId);

            if (!isRetry) {
                var titleVal = titleInput ? titleInput.value.trim() : '';
                var contentVal = contentInput ? contentInput.value.trim() : '';

                if (!titleVal || !contentVal) {
                    if (errBox) {
                        errBox.textContent = 'Please enter both a title and description for your doubt.';
                        errBox.style.display = 'block';
                    }
                    return;
                }

                var doubtActionId = 'dbt_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).substring(2, 8);
                pendingDoubt = {
                    actionId: doubtActionId,
                    title: titleVal,
                    content: contentVal,
                    timestamp: capturedDoubtTimestamp
                };
            } else {
                // Ensure inputs reflect the immutable pending payload
                if (titleInput) titleInput.value = pendingDoubt.title;
                if (contentInput) contentInput.value = pendingDoubt.content;
                capturedDoubtTimestamp = pendingDoubt.timestamp;
                if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
            }

            // Lock pending fields read-only while unresolved
            if (titleInput) titleInput.readOnly = true;
            if (contentInput) contentInput.readOnly = true;

            btnSubmitDoubt.disabled = true;
            btnSubmitDoubt.textContent = isRetry ? 'Checking/resending submission...' : 'Submitting to faculty...';
            if (errBox) errBox.style.display = 'none';

            // Immediately persist pending submission to survive network failure or page reload
            try {
                sessionStorage.setItem(DOUBT_PENDING_KEY, JSON.stringify(pendingDoubt));
            } catch (e) {}

            var payload = {
                action_id: pendingDoubt.actionId,
                student_id: studentId,
                course_id: parseInt(<?php echo (int)($lesson['course_id'] ?? 0); ?>, 10),
                lesson_id: lessonId,
                title: pendingDoubt.title,
                content: pendingDoubt.content,
                reference_type: 'video_timestamp',
                video_timestamp_seconds: pendingDoubt.timestamp
            };

            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; }); })
            .then(function(r) {
                btnSubmitDoubt.disabled = false;
                if (r.ok && r.data && r.data.success) {
                    // Confirmed acceptance: clear pending state and draft
                    try {
                        sessionStorage.removeItem(DOUBT_PENDING_KEY);
                        sessionStorage.removeItem(DOUBT_DRAFT_KEY);
                    } catch (e) {}
                    pendingDoubt = null;
                    btnSubmitDoubt.textContent = 'Submit Doubt';
                    if (btnDiscardDoubt) btnDiscardDoubt.style.display = 'none';

                    if (succBox) {
                        succBox.textContent = '✓ Doubt submitted successfully to faculty.';
                        succBox.style.display = 'block';
                    }
                    if (titleInput) {
                        titleInput.value = '';
                        titleInput.readOnly = false;
                    }
                    if (contentInput) {
                        contentInput.value = '';
                        contentInput.readOnly = false;
                    }

                    // Render authoritative saved record returned by server (Requirement 4)
                    var serverRecord = (r.data && r.data.doubt) ? r.data.doubt : {};
                    var displayTitle = serverRecord.title || payload.title;
                    var displayContent = serverRecord.content || payload.content;
                    var displayStatus = (serverRecord.status || 'OPEN').toUpperCase();

                    var list = document.getElementById('cnm-doubts-list-container');
                    if (list) {
                        var row = document.createElement('div');
                        row.className = 'cnm-doubt-row';
                        row.style.background = '#111610';
                        row.style.border = '1px solid var(--line)';
                        row.style.borderRadius = '6px';
                        row.style.padding = '10px 12px';
                        row.style.fontSize = '12px';

                        var header = document.createElement('div');
                        header.style.display = 'flex';
                        header.style.justifyContent = 'space-between';
                        header.style.alignItems = 'center';
                        header.style.marginBottom = '4px';

                        var titleStrong = document.createElement('strong');
                        titleStrong.style.color = 'var(--text)';
                        titleStrong.textContent = displayTitle; // Authoritative title via safe textContent

                        var badgeSpan = document.createElement('span');
                        badgeSpan.className = 'tag';
                        badgeSpan.style.fontSize = '9px';
                        badgeSpan.textContent = displayStatus;

                        header.appendChild(titleStrong);
                        header.appendChild(badgeSpan);

                        var pEl = document.createElement('p');
                        pEl.className = 'mini';
                        pEl.style.margin = '0';
                        var previewText = displayContent.length > 70 ? (displayContent.substring(0, 70) + '...') : displayContent;
                        pEl.textContent = previewText; // Authoritative content via safe textContent

                        row.appendChild(header);
                        row.appendChild(pEl);
                        list.prepend(row);
                    }

                    setTimeout(function() {
                        if (doubtFormBox) doubtFormBox.style.display = 'none';
                        if (succBox) succBox.style.display = 'none';
                    }, 2000);
                } else {
                    // Failed or ambiguous response: keep fields locked read-only and offer retry
                    if (titleInput) titleInput.readOnly = true;
                    if (contentInput) contentInput.readOnly = true;
                    btnSubmitDoubt.textContent = '↻ Retry Submission';
                    if (btnDiscardDoubt) {
                        btnDiscardDoubt.textContent = 'Discard Pending Request';
                        btnDiscardDoubt.style.display = 'inline-block';
                    }
                    if (errBox) {
                        errBox.textContent = 'Submission unresolved (' + r.status + '): ' + ((r.data && (r.data.message || r.data.error)) || 'Unknown response') + '. Your original submission is locked and preserved. Retrying will check and resend the original submission.';
                        errBox.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                // Network failure or lost response: keep fields locked read-only and offer retry
                btnSubmitDoubt.disabled = false;
                if (titleInput) titleInput.readOnly = true;
                if (contentInput) contentInput.readOnly = true;
                btnSubmitDoubt.textContent = '↻ Retry Submission';
                if (btnDiscardDoubt) {
                    btnDiscardDoubt.textContent = 'Discard Pending Request';
                    btnDiscardDoubt.style.display = 'inline-block';
                }
                if (errBox) {
                    errBox.textContent = 'Network error: ' + err.message + '. Your submission identity and payload are locked and preserved. Retrying will check and resend the original submission.';
                    errBox.style.display = 'block';
                }
            });
        });
    }
});
</script>
