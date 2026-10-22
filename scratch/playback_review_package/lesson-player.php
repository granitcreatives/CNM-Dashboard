<?php
/**
 * Student Lesson Player Template
 *
 * @var array  $lesson     Lesson data including course, progress, and navigation.
 * @var int    $studentId  Target student identifier.
 * @var string $stream_url Signed media delivery endpoint URL.
 * @var string $rest_nonce WordPress REST API nonce.
 */
$progress = $lesson['progress'] ?? [];
$isCompleted = !empty($progress['is_completed']);
$lastPosition = (int) ($progress['last_position_seconds'] ?? 0);
$progressPercent = (float) ($progress['progress_percent'] ?? 0.0);
$threshold = (int) ($lesson['effective_completion_threshold_pct'] ?? 85);
$duration = (int) ($lesson['duration_seconds'] ?? 0);
if ($duration <= 0) {
    $duration = 1800;
}
$nextLesson = $lesson['next_lesson'] ?? null;
$prevLesson = $lesson['previous_lesson'] ?? null;
?>
<div class="cnm-lms-player-container" data-lesson-id="<?php echo esc_attr($lesson['id']); ?>" data-student-id="<?php echo esc_attr($studentId); ?>" data-threshold="<?php echo esc_attr($threshold); ?>" data-saved-position="<?php echo esc_attr($lastPosition); ?>" style="max-width: 1100px; margin: 0 auto; padding: 20px 16px;">
    <!-- Navigation Breadcrumb -->
    <div class="cnm-player-nav-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-back-link" style="color: #94a3b8; text-decoration: none; font-size: 13.5px; display: flex; align-items: center; gap: 6px;">
            &larr; Back to Course Catalogue
        </a>
        <div class="cnm-player-nav-title" style="display: flex; align-items: center; gap: 8px; font-size: 13.5px;">
            <span class="cnm-course-badge" style="color: #D6AF36; font-weight: 600;"><?php echo esc_html($lesson['course_title'] ?? 'Course'); ?></span>
            <span class="cnm-nav-separator" style="color: #475569;">/</span>
            <span class="cnm-lesson-name" style="color: #e2e8f0;"><?php echo esc_html($lesson['title']); ?></span>
        </div>
    </div>

    <!-- Video Viewport Frame -->
    <div class="cnm-player-viewport-card" style="background: #000; border: 1px solid rgba(255,255,255,0.1); border-radius: 12px; overflow: hidden; box-shadow: 0 10px 30px rgba(0,0,0,0.5); margin-bottom: 24px;">
        <div class="cnm-video-container" id="cnm-video-wrapper" style="position: relative; width: 100%; aspect-ratio: 16 / 9; background: #000; display: flex; flex-direction: column;">
            <!-- Real HTML5 Video Element -->
            <video id="cnm-lms-video-element"
                src="<?php echo esc_url($stream_url ?? ''); ?>"
                playsinline
                preload="metadata"
                style="width: 100%; flex: 1; min-height: 0; background: #000; object-fit: contain; display: block;"
            ></video>

            <!-- Player Controls Bar -->
            <div class="cnm-player-controls-bar" style="background: rgba(15, 20, 26, 0.95); border-top: 1px solid rgba(255,255,255,0.08); padding: 10px 18px; display: flex; flex-direction: column; justify-content: center;">
                <!-- Scrubber Track -->
                <div class="cnm-player-progress-track" id="cnm-scrubber-track" style="height: 6px; width: 100%; background: rgba(255,255,255,0.15); border-radius: 3px; position: relative; cursor: pointer; margin-bottom: 8px;">
                    <div class="cnm-player-progress-fill" id="cnm-scrubber-fill" style="height: 100%; width: <?php echo esc_attr($progressPercent); ?>%; background: #D6AF36; border-radius: 3px;"></div>
                </div>

                <div class="cnm-player-controls-row" style="display: flex; justify-content: space-between; align-items: center;">
                    <div style="display: flex; align-items: center; gap: 14px;">
                        <button type="button" id="cnm-btn-toggle-play" style="background: transparent; border: none; color: #fff; font-size: 14px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px;">
                            <span>▶ Play</span>
                        </button>
                        <span class="cnm-time-display" id="cnm-time-readout" style="color: #94a3b8; font-size: 13px; font-family: monospace;">
                            <?php echo esc_html(gmdate('i:s', $lastPosition)); ?> / <?php echo esc_html(gmdate('i:s', $duration)); ?>
                        </span>
                    </div>
                    <div class="cnm-controls-right" style="display: flex; align-items: center; gap: 12px;">
                        <span id="cnm-completion-badge" style="font-size: 12px; font-weight: 700; padding: 4px 10px; border-radius: 20px; <?php echo $isCompleted ? 'background: rgba(16,185,129,0.15); color: #34d399; border: 1px solid rgba(16,185,129,0.3);' : 'background: rgba(214,175,54,0.15); color: #D6AF36; border: 1px solid rgba(214,175,54,0.3);'; ?>">
                            <?php echo $isCompleted ? '✓ Completed' : esc_html($progressPercent) . '% Viewed (Req: ' . esc_html($threshold) . '%)'; ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Lesson Overview & Actions Card -->
    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 24px; margin-bottom: 32px;">
        <!-- Left: Lesson Details -->
        <div style="background: #161c24; border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 24px;">
            <?php if (!empty($lesson['subject_name'])): ?>
                <div class="cnm-taxonomy-breadcrumb" style="display: flex; align-items: center; gap: 8px; font-size: 12px; color: #94a3b8; margin-bottom: 12px; flex-wrap: wrap;">
                    <span style="background: rgba(214,175,54,0.15); color: #D6AF36; padding: 2px 8px; border-radius: 4px; font-weight: 600; font-size: 11px;">TAXONOMY</span>
                    <span><?php echo esc_html($lesson['subject_name']); ?></span>
                    <?php if (!empty($lesson['topic_name'])): ?>
                        <span>&rsaquo;</span>
                        <span><?php echo esc_html($lesson['topic_name']); ?></span>
                    <?php endif; ?>
                    <?php if (!empty($lesson['sub_topic_name'])): ?>
                        <span>&rsaquo;</span>
                        <span style="color: #cbd5e1; font-weight: 600;"><?php echo esc_html($lesson['sub_topic_name']); ?></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <h1 style="color: #fff; font-size: 22px; font-weight: 700; margin: 0 0 12px 0;">
                <?php echo esc_html($lesson['title']); ?>
            </h1>
            <?php if (!empty($lesson['description'])): ?>
                <div style="color: #94a3b8; font-size: 14.5px; line-height: 1.6; margin-bottom: 20px;">
                    <?php echo wp_kses_post($lesson['description']); ?>
                </div>
            <?php endif; ?>

            <div style="display: flex; gap: 16px; font-size: 13px; color: #64748b; border-top: 1px solid rgba(255,255,255,0.06); padding-top: 16px;">
                <span>Duration: <strong style="color: #cbd5e1;"><?php echo round($duration / 60); ?> mins</strong></span>
                <span>Threshold: <strong style="color: #cbd5e1;"><?php echo esc_html($threshold); ?>%</strong></span>
                <span>Program: <strong style="color: #D6AF36;"><?php echo esc_html(strtoupper($lesson['product_code'] ?? 'GENERAL')); ?></strong></span>
            </div>

            <?php if (!empty($lesson['linked_practice_lesson'])): ?>
                <div class="cnm-crosslink-card" style="margin-top: 20px; background: rgba(59,130,246,0.08); border: 1px solid rgba(59,130,246,0.25); border-radius: 8px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #60a5fa; font-weight: 700; margin-bottom: 3px;">
                            REINFORCE &bull; Problem-Solving & Worked Solutions
                        </div>
                        <div style="font-size: 14px; font-weight: 600; color: #fff;">
                            <?php echo esc_html($lesson['linked_practice_lesson']['title']); ?>
                        </div>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $lesson['linked_practice_lesson']['id'])); ?>" style="background: #2563eb; color: #fff; text-decoration: none; padding: 8px 14px; border-radius: 5px; font-size: 12.5px; font-weight: 600; white-space: nowrap;">
                        Practice Problems &rarr;
                    </a>
                </div>
            <?php endif; ?>

            <?php if (!empty($lesson['linked_concept_lesson'])): ?>
                <div class="cnm-crosslink-card" style="margin-top: 20px; background: rgba(214,175,54,0.08); border: 1px solid rgba(214,175,54,0.25); border-radius: 8px; padding: 14px 18px; display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.5px; color: #D6AF36; font-weight: 700; margin-bottom: 3px;">
                            RECONNECT &bull; Core Theory & Notes
                        </div>
                        <div style="font-size: 14px; font-weight: 600; color: #fff;">
                            <?php echo esc_html($lesson['linked_concept_lesson']['title']); ?>
                        </div>
                    </div>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $lesson['linked_concept_lesson']['id'])); ?>" style="background: #D6AF36; color: #000; text-decoration: none; padding: 8px 14px; border-radius: 5px; font-size: 12.5px; font-weight: 700; white-space: nowrap;">
                        Review Concept &rarr;
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Right: Completion & Journey Actions -->
        <div style="background: #161c24; border: 1px solid rgba(255,255,255,0.08); border-radius: 10px; padding: 24px; display: flex; flex-direction: column; justify-content: space-between;">
            <div>
                <h3 style="color: #fff; font-size: 16px; font-weight: 600; margin: 0 0 12px 0;">Lecture Progress</h3>
                
                <div style="margin-bottom: 16px;">
                    <div style="display: flex; justify-content: space-between; font-size: 12.5px; margin-bottom: 6px;">
                        <span style="color: #94a3b8;">Completion Threshold</span>
                        <strong style="color: #fff;"><?php echo esc_html($threshold); ?>%</strong>
                    </div>
                    <div style="height: 8px; width: 100%; background: rgba(255,255,255,0.1); border-radius: 4px; overflow: hidden;">
                        <div id="cnm-threshold-progress-bar" style="height: 100%; width: <?php echo esc_attr(min(100, $progressPercent)); ?>%; background: <?php echo $isCompleted ? '#34d399' : '#D6AF36'; ?>; border-radius: 4px; transition: width 0.3s ease;"></div>
                    </div>
                </div>

                <?php if ($isCompleted): ?>
                    <div style="background: rgba(16,185,129,0.1); border: 1px solid rgba(16,185,129,0.25); border-radius: 6px; padding: 12px; margin-bottom: 16px;">
                        <div style="color: #34d399; font-weight: 700; font-size: 13px; margin-bottom: 2px;">✓ Lecture Finished</div>
                        <div style="color: #94a3b8; font-size: 12px;">Completed on <?php echo esc_html($progress['completed_at'] ?? 'recently'); ?>.</div>
                    </div>
                <?php else: ?>
                    <p style="color: #94a3b8; font-size: 12.5px; margin: 0 0 16px 0; line-height: 1.4;">
                        Watch past the <?php echo esc_html($threshold); ?>% mark to satisfy completion and unlock the next syllabus lesson.
                    </p>
                <?php endif; ?>
            </div>

            <div>
                <?php if ($isCompleted && !empty($nextLesson)): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $nextLesson['id'])); ?>" class="cnm-btn" style="display: block; text-align: center; background: #D6AF36; color: #000; font-weight: 700; text-decoration: none; padding: 12px 18px; border-radius: 6px; font-size: 14px;">
                        Continue Next Lesson &rarr;
                    </a>
                <?php elseif ($isCompleted): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn" style="display: block; text-align: center; background: #3b82f6; color: #fff; font-weight: 700; text-decoration: none; padding: 12px 18px; border-radius: 6px; font-size: 14px;">
                        Back to Course Catalogue
                    </a>
                <?php else: ?>
                    <button type="button" id="cnm-btn-complete-lesson" class="cnm-btn" style="width: 100%; background: #D6AF36; color: #000; font-weight: 700; border: none; padding: 12px 18px; border-radius: 6px; font-size: 14px; cursor: pointer; opacity: <?php echo ($progressPercent >= $threshold) ? '1' : '0.5'; ?>;" <?php echo ($progressPercent < $threshold) ? 'disabled' : ''; ?>>
                        Mark Lesson Completed
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Navigation Footer -->
    <div style="display: flex; justify-content: space-between; align-items: center; border-top: 1px solid rgba(255,255,255,0.08); padding-top: 20px;">
        <div>
            <?php if (!empty($prevLesson)): ?>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $prevLesson['id'])); ?>" style="color: #94a3b8; text-decoration: none; font-size: 13.5px; display: flex; align-items: center; gap: 6px;">
                    &larr; Previous: <?php echo esc_html($prevLesson['title']); ?>
                </a>
            <?php endif; ?>
        </div>
        <div>
            <?php if (!empty($nextLesson)): ?>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $nextLesson['id'])); ?>" style="color: #D6AF36; text-decoration: none; font-size: 13.5px; font-weight: 600; display: flex; align-items: center; gap: 6px;">
                    Next: <?php echo esc_html($nextLesson['title']); ?> &rarr;
                </a>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
window.cnm_rest = window.cnm_rest || { nonce: '<?php echo esc_js($rest_nonce ?? wp_create_nonce("wp_rest")); ?>' };
document.addEventListener('DOMContentLoaded', function() {
    var playerWrapper = document.querySelector('.cnm-lms-player-container');
    if (!playerWrapper) return;

    var video = document.getElementById('cnm-lms-video-element');
    var playBtn = document.getElementById('cnm-btn-toggle-play');
    var completeBtn = document.getElementById('cnm-btn-complete-lesson');
    var scrubberFill = document.getElementById('cnm-scrubber-fill');
    var scrubberTrack = document.getElementById('cnm-scrubber-track');
    var timeReadout = document.getElementById('cnm-time-readout');
    var thresholdBar = document.getElementById('cnm-threshold-progress-bar');
    var completionBadge = document.getElementById('cnm-completion-badge');

    var lessonId = parseInt(playerWrapper.getAttribute('data-lesson-id'), 10);
    var studentId = parseInt(playerWrapper.getAttribute('data-student-id'), 10);
    var threshold = parseInt(playerWrapper.getAttribute('data-threshold'), 10);
    var savedPosition = parseInt(playerWrapper.getAttribute('data-saved-position') || '0', 10);

    var lastHeartbeatTime = 0;
    var isCompleted = <?php echo $isCompleted ? 'true' : 'false'; ?>;

    function formatTime(s) {
        if (isNaN(s) || s < 0) s = 0;
        var mins = Math.floor(s / 60);
        var secs = Math.floor(s % 60);
        return (mins < 10 ? '0' : '') + mins + ':' + (secs < 10 ? '0' : '') + secs;
    }

    function sendHeartbeat(pos, dur) {
        if (!pos || isNaN(pos)) pos = 0;
        if (!dur || isNaN(dur)) dur = 0;
        lastHeartbeatTime = Date.now();

        fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/progress', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
            },
            body: JSON.stringify({
                position_seconds: Math.round(pos),
                duration_seconds: Math.round(dur),
                student_id: studentId
            })
        }).catch(function() {});
    }

    if (video) {
        // 1. Restore saved position on loadedmetadata
        video.addEventListener('loadedmetadata', function() {
            var dur = video.duration || 0;
            if (savedPosition > 0 && savedPosition < dur) {
                video.currentTime = savedPosition;
            }
            if (timeReadout) {
                timeReadout.textContent = formatTime(video.currentTime) + ' / ' + formatTime(dur);
            }
        });

        // 2. Play / Pause events update toggle button
        video.addEventListener('play', function() {
            if (playBtn) playBtn.innerHTML = '<span>⏸ Pause</span>';
        });

        video.addEventListener('pause', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            sendHeartbeat(video.currentTime, video.duration);
        });

        // 3. Derive progress and completion enablement directly from native timeupdate
        video.addEventListener('timeupdate', function() {
            var cur = video.currentTime;
            var dur = video.duration;
            if (!dur || isNaN(dur) || dur <= 0) return;

            var pct = Math.min(100, (cur / dur) * 100);
            if (scrubberFill) scrubberFill.style.width = pct + '%';
            if (thresholdBar) thresholdBar.style.width = pct + '%';
            if (timeReadout) timeReadout.textContent = formatTime(cur) + ' / ' + formatTime(dur);

            // Enable completion button only when media currentTime meets or exceeds threshold
            if (pct >= threshold && completeBtn && !isCompleted) {
                completeBtn.disabled = false;
                completeBtn.style.opacity = '1';
                completeBtn.style.cursor = 'pointer';
            }

            // Periodic heartbeat (every 5 seconds during playback)
            if (Date.now() - lastHeartbeatTime > 5000) {
                sendHeartbeat(cur, dur);
            }
        });

        // 4. On seeked, update readout and fire heartbeat
        video.addEventListener('seeked', function() {
            var cur = video.currentTime;
            var dur = video.duration;
            if (timeReadout) timeReadout.textContent = formatTime(cur) + ' / ' + formatTime(dur);
            sendHeartbeat(cur, dur);
        });

        // 5. On ended
        video.addEventListener('ended', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            sendHeartbeat(video.duration, video.duration);
        });

        // Video click toggles play/pause
        video.addEventListener('click', function() {
            if (video.paused) {
                video.play();
            } else {
                video.pause();
            }
        });
    }

    // Play/Pause button click
    if (playBtn && video) {
        playBtn.addEventListener('click', function() {
            if (video.paused) {
                video.play();
            } else {
                video.pause();
            }
        });
    }

    // Scrubber click seeks video (triggers native HTML5 seeking/seeked media events)
    if (scrubberTrack && video) {
        scrubberTrack.addEventListener('click', function(e) {
            var rect = scrubberTrack.getBoundingClientRect();
            var clickX = e.clientX - rect.left;
            var pct = Math.max(0, Math.min(1, clickX / rect.width));
            if (video.duration && !isNaN(video.duration)) {
                video.currentTime = pct * video.duration;
            }
        });
    }

    // Mark Lesson Completed button
    if (completeBtn) {
        completeBtn.addEventListener('click', function() {
            completeBtn.disabled = true;
            completeBtn.textContent = 'Recording Completion...';

            var pos = video ? Math.round(video.currentTime) : 0;
            var dur = video ? Math.round(video.duration) : 0;
            var actionId = 'lesson_' + lessonId + '_' + studentId + '_' + Date.now();

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/complete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
                },
                body: JSON.stringify({
                    action_id: actionId,
                    position_seconds: pos,
                    duration_seconds: dur,
                    student_id: studentId
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.success) {
                    window.location.reload();
                } else {
                    alert('Could not complete lesson: ' + (data.message || data.error));
                    completeBtn.disabled = false;
                    completeBtn.textContent = 'Mark Lesson Completed';
                }
            })
            .catch(function(err) {
                alert('Request failed: ' + err.message);
                completeBtn.disabled = false;
                completeBtn.textContent = 'Mark Lesson Completed';
            });
        });
    }
});
</script>
