/**
 * CNM Lesson Player — Core Video, HLS, Anti-Piracy Watermark, Telemetry & Bookmarks Module
 * Extracted from templates/courses/lesson-player.php (M07).
 */
(function() {
    'use strict';

    function onReady(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    onReady(function() {
    var CFG = window.CNM_LESSON_PLAYER_CONFIG || {};
    var playerWrapper = document.querySelector('.cnm-lms-player-container');
    if (!playerWrapper) return;

    var video = document.getElementById('cnm-lms-video-element');
    var videoContainer = document.getElementById('cnm-video-container');
    var watermarkEl = document.getElementById('cnmVideoWatermark');
    var activeHlsInstance = null;

    function attachCnmVideoSource(videoEl, streamUrl) {
        if (!videoEl || !streamUrl) return;
        var isHls = /\.m3u8(\?|$)/i.test(streamUrl);

        if (activeHlsInstance && typeof activeHlsInstance.destroy === 'function') {
            try { activeHlsInstance.destroy(); } catch (e) {}
            activeHlsInstance = null;
        }

        if (!isHls) {
            videoEl.src = streamUrl;
            return;
        }

        // 1. Native HLS support (Safari / iOS / Edge native)
        if (typeof videoEl.canPlayType === 'function' && videoEl.canPlayType(CFG.hlsMimeType || 'application/vnd.apple.mpegurl') !== '') {
            videoEl.src = streamUrl;
            return;
        }

        // 2. MSE HLS via window.Hls if already loaded
        function bindHlsJs() {
            if (window.Hls && typeof window.Hls.isSupported === 'function' && window.Hls.isSupported()) {
                activeHlsInstance = new window.Hls({ enableWorker: true, lowLatencyMode: false });
                activeHlsInstance.loadSource(streamUrl);
                activeHlsInstance.attachMedia(videoEl);
                return true;
            }
            return false;
        }

        if (bindHlsJs()) {
            return;
        }

        // 3. Optional dynamically configured local HLS.js bundle fallback, else native source fallback
        if (window.CNM_HLS_JS_URL && !document.querySelector('script[data-cnm-hls-loader="1"]')) {
            var hs = document.createElement('script');
            hs.src = window.CNM_HLS_JS_URL;
            hs.setAttribute('data-cnm-hls-loader', '1');
            hs.onload = function() {
                if (!bindHlsJs()) {
                    videoEl.src = streamUrl;
                }
            };
            hs.onerror = function() {
                videoEl.src = streamUrl;
            };
            document.head.appendChild(hs);
        } else {
            videoEl.src = streamUrl;
        }
    }

    if (video && video.getAttribute('data-is-hls') === '1') {
        var initialHlsUrl = video.getAttribute('data-stream-url') || '';
        if (initialHlsUrl) {
            attachCnmVideoSource(video, initialHlsUrl);
        }
    }

    // Dynamic Anti-Piracy Moving Watermark — repositions across corners every 18s during playback
    if (watermarkEl && video) {
        var wmPositions = [
            { top: '14px', right: '16px', bottom: 'auto', left: 'auto' },
            { top: 'auto', right: '16px', bottom: '20px', left: 'auto' },
            { top: 'auto', right: 'auto', bottom: '20px', left: '16px' },
            { top: '14px', right: 'auto', bottom: 'auto', left: '16px' },
            { top: '18%',  right: '18px', bottom: 'auto', left: 'auto' },
            { top: 'auto', right: 'auto', bottom: '22%',  left: '18px' }
        ];
        var wmIdx = 0;
        var wmTimer = null;

        function moveWatermarkPosition() {
            wmIdx = (wmIdx + 1) % wmPositions.length;
            var pos = wmPositions[wmIdx];
            watermarkEl.style.top = pos.top;
            watermarkEl.style.right = pos.right;
            watermarkEl.style.bottom = pos.bottom;
            watermarkEl.style.left = pos.left;
        }

        function startWatermarkRotation() {
            if (wmTimer) return;
            wmTimer = window.setInterval(function() {
                if (!video.paused && !video.ended) {
                    moveWatermarkPosition();
                }
            }, 18000);
        }

        function stopWatermarkRotation() {
            if (wmTimer) {
                window.clearInterval(wmTimer);
                wmTimer = null;
            }
        }

        video.addEventListener('play', startWatermarkRotation);
        video.addEventListener('pause', stopWatermarkRotation);
        video.addEventListener('ended', stopWatermarkRotation);
    }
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
    var restNonce = (typeof cnm_rest !== 'undefined' && cnm_rest.nonce) ? cnm_rest.nonce : (CFG.restNonce || '');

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

    window.__cnmWaitForHeartbeatIdle = function() {
        return heartbeatChain;
    };

    function roundMediaDurationSeconds(s) {
        var n = parseFloat(s);
        if (isNaN(n) || !isFinite(n) || n <= 0) return 0;
        return Math.max(1, Math.round(n));
    }

    function formatTime(s) {
        if (isNaN(s) || s < 0 || !isFinite(s)) s = 0;
        var totalSec = Math.floor(s);
        var mins = Math.floor(totalSec / 60);
        var secs = totalSec % 60;
        return (mins < 10 ? '0' : '') + mins + ':' + (secs < 10 ? '0' : '') + secs;
    }

    function formatDuration(s) {
        var rounded = roundMediaDurationSeconds(s);
        if (rounded <= 0) return '--:--';
        return formatTime(rounded);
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
            var actualMediaPos = (video && typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            var pos = (typeof fixedPos === 'number') ? fixedPos : actualMediaPos;
            var dur = getEffectiveDuration();
            var hasFiniteDur = hasFiniteMediaDuration();
            heartbeatSeq += 1;
            return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/progress', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    position_seconds: Math.round((pos || 0) * 100) / 100,
                    duration_seconds: (dur && isFinite(dur)) ? roundMediaDurationSeconds(dur) : 0,
                    student_id: studentId,
                    telemetry: {
                        event: eventName,
                        session_id: playbackSessionId,
                        seq: heartbeatSeq,
                        playback_rate: video.playbackRate || 1,
                        media_duration_seconds: hasFiniteDur ? Math.round(video.duration * 100) / 100 : 0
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
                var watchedSec = parseFloat(data.progress.watched_seconds || 0) || 0;
                playerWrapper.setAttribute('data-coverage-percent', String(covPct));
                playerWrapper.setAttribute('data-watched-seconds', String(Math.round(watchedSec * 100) / 100));
                if (data.progress.last_position_seconds !== undefined) {
                    playerWrapper.setAttribute('data-saved-position', String(parseInt(data.progress.last_position_seconds, 10) || 0));
                }
                if (!isCompleted && completionBadge) {
                    completionBadge.textContent = Math.round(covPct) + '% watched (Req: ' + threshold + '%)';
                }
                setCompleteEnabled(covPct >= threshold);
                if (covPct >= threshold) {
                    var rowViewing = document.getElementById('cnm-next-step-viewing-row');
                    if (rowViewing) {
                        rowViewing.setAttribute('data-viewing-state', 'completed');
                        var txtViewingEl = rowViewing.querySelector('.cnm-evidence-text');
                        if (txtViewingEl) txtViewingEl.textContent = 'Viewed · 100% coverage';
                    }
                }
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

            var lessonTitle = CFG.lessonTitle || 'Lesson';
            var subjectName = CFG.subjectName || 'General';

            var payload = {
                title: lessonTitle,
                subject: subjectName,
                chapter: lessonTitle,
                task_type: CFG.planTaskType || 'Theory',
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
    // Video Controls, Clamped Seeking, Audio/Speed, & Events
    // ------------------------------------------------------------------
    var authoritativeDuration = parseInt(playerWrapper.getAttribute('data-duration') || '0', 10) || 0;
    var configuredDuration = parseInt(playerWrapper.getAttribute('data-configured-duration') || playerWrapper.getAttribute('data-duration') || '0', 10) || 0;
    var pendingRestorePosition = savedPosition > 0 ? savedPosition : 0;
    var metadataInitialized = false;
    var suppressMediaSeekEvent = false;
    var durationDiscrepancyNote = document.getElementById('cnm-duration-discrepancy-note');
    var muteBtn = document.getElementById('cnm-btn-mute');
    var muteLabel = document.getElementById('cnm-mute-label');
    var volumeSlider = document.getElementById('cnm-volume-slider');

    function hasFiniteMediaDuration() {
        return Boolean(video && typeof video.duration === 'number' && !isNaN(video.duration) && isFinite(video.duration) && video.duration > 0);
    }

    function getEffectiveDuration() {
        if (hasFiniteMediaDuration()) {
            return video.duration;
        }
        return authoritativeDuration > 0 ? authoritativeDuration : 0;
    }

    function clampTimestampToDuration(targetSec) {
        var sec = parseFloat(targetSec);
        if (isNaN(sec) || !isFinite(sec) || sec < 0) sec = 0;
        if (hasFiniteMediaDuration()) {
            var actualDur = video.duration;
            if (sec > actualDur) {
                sec = actualDur;
            }
            return sec;
        }
        if (authoritativeDuration > 0 && sec > authoritativeDuration) {
            sec = authoritativeDuration;
        }
        return sec;
    }

    function seekVideoClamped(targetSec, isInitialRestore) {
        if (!video) return 0;
        var requested = parseFloat(targetSec);
        if (isNaN(requested) || !isFinite(requested)) requested = 0;

        // Before finite media metadata arrives, do not claim that a seek has been restored
        // or fabricate a playback position; queue it until loadedmetadata establishes video.duration.
        if (!hasFiniteMediaDuration()) {
            pendingRestorePosition = Math.max(0, requested);
            playerWrapper.setAttribute('data-position-restored', '0');
            playerWrapper.setAttribute('data-pending-seek-position', String(Math.floor(pendingRestorePosition)));
            return 0;
        }

        var dur = video.duration;
        var wasClamped = (requested < 0 || requested > dur);
        var clamped = Math.max(0, Math.min(dur, requested));
        var prevMediaTime = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;

        suppressMediaSeekEvent = Boolean(isInitialRestore);
        try {
            video.currentTime = clamped;
        } catch (e) {}

        var actualNow = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : clamped;
        lastPlayPos = actualNow;
        savedPosition = Math.floor(actualNow);
        playerWrapper.setAttribute('data-saved-position', String(savedPosition));
        playerWrapper.setAttribute('data-actual-media-position', String(Math.round(actualNow * 100) / 100));
        playerWrapper.setAttribute('data-position-restored', '1');
        playerWrapper.setAttribute('data-last-seek-clamped', wasClamped ? '1' : '0');
        if (savedPosition > 0) {
            playerWrapper.setAttribute('data-has-saved-position', '1');
        }
        if (timeReadout) {
            timeReadout.textContent = formatTime(actualNow) + ' / ' + formatDuration(dur);
        }
        if (scrubberFill && dur > 0) {
            scrubberFill.style.width = Math.min(100, Math.max(0, (actualNow / dur) * 100)) + '%';
        }
        updateScrubberAria(actualNow, dur);

        if (!isInitialRestore && Math.abs(prevMediaTime - clamped) < 0.01 && !video.seeking) {
            enqueueHeartbeat('seek', actualNow);
        }
        return actualNow;
    }

    function updateScrubberAria(cur, dur) {
        if (!scrubberTrack) return;
        var curSec = Math.floor(cur || 0);
        var durSec = roundMediaDurationSeconds(dur);
        scrubberTrack.setAttribute('aria-valuenow', curSec);
        if (durSec > 0) {
            scrubberTrack.setAttribute('aria-valuemax', durSec);
        }
        scrubberTrack.setAttribute('aria-valuetext', formatTime(curSec) + ' of ' + formatTime(durSec));
    }

    function showVideoUnavailableState(reasonText, stateCode) {
        mediaFailed = true;
        segmentOpen = false;
        if (playBtn) playBtn.disabled = true;
        var unavailBox = document.getElementById('cnm-video-unavailable-state');
        var unavailReason = document.getElementById('cnm-video-unavailable-reason');
        var unavailPosWrap = document.getElementById('cnm-video-unavailable-saved-pos');
        var unavailPosSpan = document.getElementById('cnm-unavailable-saved-pos');
        var actualPos = (hasFiniteMediaDuration() && video && video.currentTime > 0) ? Math.floor(video.currentTime) : 0;
        var knownPos = Math.floor(Math.max(actualPos, savedPosition || 0));
        if (unavailPosSpan) {
            unavailPosSpan.textContent = formatTime(knownPos);
        }
        if (unavailPosWrap) {
            unavailPosWrap.style.display = (knownPos > 0) ? 'block' : 'none';
        }
        if (unavailReason) {
            if (reasonText) {
                unavailReason.textContent = reasonText;
                unavailReason.style.display = 'block';
            } else {
                unavailReason.textContent = '';
                unavailReason.style.display = 'none';
            }
        }
        if (unavailBox) {
            unavailBox.setAttribute('data-video-state', stateCode || 'unavailable');
            unavailBox.style.display = 'flex';
        }
    }

    function onMetadataReady() {
        if (!video || !hasFiniteMediaDuration()) return;
        metadataInitialized = true;
        var dur = video.duration;
        var roundedDur = roundMediaDurationSeconds(dur);
        authoritativeDuration = roundedDur;
        playerWrapper.setAttribute('data-duration', String(roundedDur));
        playerWrapper.setAttribute('data-duration-provisional', '0');
        playerWrapper.setAttribute('data-media-duration', String(Math.round(dur * 100) / 100));
        if (timeReadout) {
            timeReadout.setAttribute('data-duration-provisional', '0');
        }

        // Explicitly detect and surface any discrepancy between configured duration and actual media duration
        var hasMismatch = (configuredDuration > 0 && Math.abs(configuredDuration - roundedDur) >= 2);
        playerWrapper.setAttribute('data-duration-mismatch', hasMismatch ? '1' : '0');
        if (durationDiscrepancyNote) {
            durationDiscrepancyNote.setAttribute('data-duration-mismatch', hasMismatch ? '1' : '0');
            if (hasMismatch) {
                durationDiscrepancyNote.textContent = 'Media duration (' + formatDuration(dur) + ') differs from configured metadata (' + formatDuration(configuredDuration) + '). Playback and timestamps are governed by actual media length.';
                durationDiscrepancyNote.style.display = 'block';
            } else {
                durationDiscrepancyNote.textContent = '';
                durationDiscrepancyNote.style.display = 'none';
            }
        }

        // Clamp outline buttons to actual finite video.duration
        document.querySelectorAll('.cnm-outline-seek-btn').forEach(function(btn) {
            var rawAttr = btn.getAttribute('data-raw-timestamp') || btn.getAttribute('data-timestamp') || '0';
            var rawTs = parseInt(rawAttr, 10);
            if (!isNaN(rawTs)) {
                var clampedTs = Math.max(0, Math.min(Math.floor(dur), rawTs));
                btn.setAttribute('data-timestamp', String(clampedTs));
                btn.setAttribute('data-timestamp-clamped', rawTs > dur ? '1' : '0');
                var badge = btn.querySelector('.cnm-outline-time-badge');
                if (badge) {
                    badge.textContent = formatTime(clampedTs);
                }
            }
        });

        if (pendingRestorePosition !== null && pendingRestorePosition > 0) {
            var targetRestore = pendingRestorePosition;
            pendingRestorePosition = null;
            seekVideoClamped(targetRestore, true);
        } else {
            pendingRestorePosition = null;
            var cur = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            playerWrapper.setAttribute('data-position-restored', '1');
            playerWrapper.setAttribute('data-actual-media-position', String(Math.round(cur * 100) / 100));
            if (timeReadout) {
                timeReadout.textContent = formatTime(cur) + ' / ' + formatDuration(dur);
            }
            if (scrubberFill) {
                scrubberFill.style.width = (dur > 0 ? Math.min(100, Math.max(0, (cur / dur) * 100)) : 0) + '%';
            }
            updateScrubberAria(cur, dur);
        }

        // Check if honest captions track exists
        if (captionsBtn && video.textTracks && video.textTracks.length > 0) {
            captionsBtn.style.display = 'inline-flex';
            var trk = video.textTracks[0];
            var isShowing = (trk.mode === 'showing');
            captionsBtn.setAttribute('aria-pressed', isShowing ? 'true' : 'false');
            captionsBtn.style.color = isShowing ? 'var(--gold)' : 'var(--muted)';
        }
    }

    if (video) {
        video.addEventListener('loadedmetadata', function() {
            onMetadataReady();
        });
        video.addEventListener('durationchange', function() {
            if (!metadataInitialized && hasFiniteMediaDuration()) {
                onMetadataReady();
            }
        });
        if (video.readyState >= 1 && hasFiniteMediaDuration()) {
            onMetadataReady();
        }

        video.addEventListener('error', function() {
            showVideoUnavailableState('', 'unavailable');
            setStatus('This video could not be loaded. No progress is being recorded. Please retry the video or open lesson resources below.', 'error');
        });

        video.addEventListener('play', function() {
            if (playBtn) playBtn.innerHTML = '<span>⏸ Pause</span>';
            segmentOpen = true;
            var cur = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            lastPlayPos = cur;
            enqueueHeartbeat('play', cur);
        });

        video.addEventListener('pause', function() {
            if (playBtn) playBtn.innerHTML = '<span>▶ Play</span>';
            if (video.seeking) return;
            if (video.ended) return;
            var cur = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : 0;
            if (segmentOpen) enqueueHeartbeat('pause', cur);
            segmentOpen = false;
        });

        video.addEventListener('seeking', function() {
            if (suppressMediaSeekEvent) return;
            if (segmentOpen) enqueueHeartbeat('playback', lastPlayPos);
        });

        video.addEventListener('seeked', function() {
            var clampedNow = clampTimestampToDuration(video.currentTime);
            if (Math.abs(clampedNow - video.currentTime) > 0.5) {
                try { video.currentTime = clampedNow; } catch (e) {}
            }
            var actualNow = (typeof video.currentTime === 'number' && !isNaN(video.currentTime)) ? video.currentTime : clampedNow;
            lastPlayPos = actualNow;
            savedPosition = Math.floor(actualNow);
            playerWrapper.setAttribute('data-saved-position', String(savedPosition));
            playerWrapper.setAttribute('data-actual-media-position', String(Math.round(actualNow * 100) / 100));
            playerWrapper.setAttribute('data-position-restored', '1');
            if (savedPosition > 0) playerWrapper.setAttribute('data-has-saved-position', '1');
            var dur = getEffectiveDuration();
            if (timeReadout) timeReadout.textContent = formatTime(actualNow) + ' / ' + (dur > 0 ? formatDuration(dur) : '--:--');
            if (scrubberFill && dur > 0) {
                scrubberFill.style.width = Math.min(100, Math.max(0, (actualNow / dur) * 100)) + '%';
            }
            updateScrubberAria(actualNow, dur);
            if (suppressMediaSeekEvent) {
                suppressMediaSeekEvent = false;
                return;
            }
            enqueueHeartbeat('seek', actualNow);
            segmentOpen = !video.paused;
        });

        video.addEventListener('timeupdate', function() {
            if (video.seeking || video.paused || suppressMediaSeekEvent) return;
            var cur = video.currentTime;
            var dur = getEffectiveDuration();
            if (!dur || isNaN(dur) || dur <= 0) return;
            if (scrubberFill) scrubberFill.style.width = Math.min(100, (cur / dur) * 100) + '%';
            if (timeReadout) timeReadout.textContent = formatTime(cur) + ' / ' + formatDuration(dur);
            updateScrubberAria(cur, dur);
            playerWrapper.setAttribute('data-actual-media-position', String(Math.round(cur * 100) / 100));
            if (cur > 0) {
                savedPosition = Math.floor(cur);
                playerWrapper.setAttribute('data-saved-position', String(savedPosition));
                playerWrapper.setAttribute('data-has-saved-position', '1');
            }
            lastPlayPos = cur;
            if (segmentOpen && (Date.now() - lastHeartbeatTime > 4000)) enqueueHeartbeat('playback', cur);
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

    // Mute / Unmute & Volume Controls
    function syncAudioControls() {
        if (!video) return;
        var isMuted = video.muted || video.volume === 0;
        if (muteBtn) {
            muteBtn.setAttribute('aria-pressed', isMuted ? 'true' : 'false');
            muteBtn.style.color = isMuted ? '#f0b36b' : 'var(--text-primary, #F4F7FC)';
        }
        if (muteLabel) {
            muteLabel.textContent = isMuted ? 'Muted' : 'Audio';
        }
        if (volumeSlider && !isMuted) {
            volumeSlider.value = String(video.volume);
        } else if (volumeSlider && isMuted) {
            volumeSlider.value = '0';
        }
    }
    if (muteBtn && video) {
        muteBtn.addEventListener('click', function() {
            video.muted = !video.muted;
            if (!video.muted && video.volume === 0) {
                video.volume = 1;
            }
            syncAudioControls();
        });
    }
    if (volumeSlider && video) {
        volumeSlider.addEventListener('input', function() {
            var v = Math.max(0, Math.min(1, parseFloat(volumeSlider.value || '1')));
            video.volume = v;
            video.muted = (v === 0);
            syncAudioControls();
        });
    }

    // Pro Playback Speed Pill Bar + localStorage Persistence (0.75x .. 2.0x)
    var speeds = [0.75, 1.0, 1.25, 1.5, 1.75, 2.0];
    var proQuickSpeeds = [1.0, 1.25, 1.5, 1.75, 2.0];
    var SPEED_STORAGE_KEY = 'cnm_reconnect_playback_speed';
    var currentSpeedIdx = 1; // defaults to 1.0x
    var speedPills = document.querySelectorAll('#cnm-pro-speed-pill-bar .cnm-rcx-speed-pill');
    var hudToastEl = document.getElementById('cnm-rcx-hud-toast');
    var hudToastTimer = null;

    function showHudToast(msg) {
        if (!hudToastEl) return;
        hudToastEl.textContent = msg;
        hudToastEl.classList.add('is-visible');
        if (hudToastTimer) clearTimeout(hudToastTimer);
        hudToastTimer = setTimeout(function() {
            hudToastEl.classList.remove('is-visible');
        }, 1600);
    }

    function formatSpeedButtonLabel(rate) {
        if (rate === 0.75 || rate === 1.25 || rate === 1.75) return rate.toFixed(2) + 'x';
        return rate.toFixed(1) + 'x';
    }

    function applyPlaybackSpeed(rate, persistPref, toastPrefix) {
        var numericRate = parseFloat(rate);
        if (isNaN(numericRate) || numericRate < 0.5 || numericRate > 3) numericRate = 1.0;
        var matchedIdx = speeds.indexOf(numericRate);
        if (matchedIdx !== -1) currentSpeedIdx = matchedIdx;

        if (video) {
            try { video.playbackRate = numericRate; } catch (err) {}
        }
        if (speedBtn) {
            speedBtn.textContent = formatSpeedButtonLabel(numericRate);
        }
        speedPills.forEach(function(pill) {
            var pSpeed = parseFloat(pill.getAttribute('data-speed') || '1');
            var isMatch = Math.abs(pSpeed - numericRate) < 0.01;
            pill.classList.toggle('is-active', isMatch);
            pill.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
        });
        if (persistPref) {
            try { window.localStorage.setItem(SPEED_STORAGE_KEY, String(numericRate)); } catch (err) {}
        }
        if (toastPrefix) {
            showHudToast(toastPrefix + ' ' + formatSpeedButtonLabel(numericRate));
        }
    }

    (function restoreSavedPlaybackSpeed() {
        var savedStr = null;
        try { savedStr = window.localStorage.getItem(SPEED_STORAGE_KEY); } catch (err) {}
        if (savedStr === null && window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.playback_speed) {
            savedStr = String(window.CNM_STUDENT_PREFS.prefs.tools.playback_speed);
        }
        if (savedStr !== null) {
            var parsed = parseFloat(savedStr);
            if (!isNaN(parsed) && speeds.indexOf(parsed) !== -1) {
                applyPlaybackSpeed(parsed, false, '');
            }
        }
        if (video) {
            video.addEventListener('loadedmetadata', function() {
                var curRate = speeds[currentSpeedIdx] || 1.0;
                if (Math.abs((video.playbackRate || 1.0) - curRate) > 0.01) {
                    try { video.playbackRate = curRate; } catch (err) {}
                }
            });
        }
    })();

    if (speedBtn && video) {
        speedBtn.addEventListener('click', function() {
            currentSpeedIdx = (currentSpeedIdx + 1) % speeds.length;
            applyPlaybackSpeed(speeds[currentSpeedIdx], true, '⚡ Speed');
        });
    }

    speedPills.forEach(function(pill) {
        pill.addEventListener('click', function() {
            var targetRate = parseFloat(pill.getAttribute('data-speed') || '1');
            applyPlaybackSpeed(targetRate, true, '⚡ Speed');
        });
    });

    // Cinema Focus Dimmer Mode & Keyboard Shortcuts HUD Popover
    var btnCinemaMode = document.getElementById('cnm-btn-cinema-mode');
    var cinemaBackdrop = document.getElementById('cnm-cinema-dimmer-backdrop');
    var cinemaExitPill = document.getElementById('cnm-cinema-exit-pill');
    var btnShortcutsHud = document.getElementById('cnm-btn-shortcuts-hud');
    var shortcutsPopover = document.getElementById('cnm-shortcuts-hud-popover');
    var btnCloseShortcutsHud = document.getElementById('cnm-btn-close-shortcuts-hud');

    function toggleCinemaMode(forceState) {
        var nextActive = (typeof forceState === 'boolean')
            ? forceState
            : !document.body.classList.contains('cnm-reconnect-cinema-active');
        document.body.classList.toggle('cnm-reconnect-cinema-active', nextActive);
        if (btnCinemaMode) {
            btnCinemaMode.classList.toggle('is-active', nextActive);
            btnCinemaMode.setAttribute('aria-pressed', nextActive ? 'true' : 'false');
        }
        showHudToast(nextActive ? '🎭 Cinema Focus ON' : '🎭 Cinema Focus OFF');
    }

    if (btnCinemaMode) {
        btnCinemaMode.addEventListener('click', function() { toggleCinemaMode(); });
    }
    if (cinemaBackdrop) {
        cinemaBackdrop.addEventListener('click', function() { toggleCinemaMode(false); });
    }
    if (cinemaExitPill) {
        cinemaExitPill.addEventListener('click', function() { toggleCinemaMode(false); });
    }

    function setShortcutsPopoverOpen(open) {
        if (!shortcutsPopover || !btnShortcutsHud) return;
        if (open) {
            shortcutsPopover.removeAttribute('hidden');
            btnShortcutsHud.classList.add('is-active');
            btnShortcutsHud.setAttribute('aria-expanded', 'true');
        } else {
            shortcutsPopover.setAttribute('hidden', 'hidden');
            btnShortcutsHud.classList.remove('is-active');
            btnShortcutsHud.setAttribute('aria-expanded', 'false');
        }
    }

    if (btnShortcutsHud && shortcutsPopover) {
        btnShortcutsHud.addEventListener('click', function(e) {
            e.stopPropagation();
            var isOpen = !shortcutsPopover.hasAttribute('hidden');
            setShortcutsPopoverOpen(!isOpen);
        });
    }
    if (btnCloseShortcutsHud) {
        btnCloseShortcutsHud.addEventListener('click', function() {
            setShortcutsPopoverOpen(false);
        });
    }
    document.addEventListener('click', function(e) {
        if (shortcutsPopover && !shortcutsPopover.hasAttribute('hidden')) {
            if (!shortcutsPopover.contains(e.target) && e.target !== btnShortcutsHud && (!btnShortcutsHud || !btnShortcutsHud.contains(e.target))) {
                setShortcutsPopoverOpen(false);
            }
        }
    });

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
                    captionsBtn.setAttribute('aria-pressed', 'false');
                    captionsBtn.style.color = 'var(--muted)';
                } else {
                    track.mode = 'showing';
                    captionsBtn.setAttribute('aria-pressed', 'true');
                    captionsBtn.style.color = 'var(--gold)';
                }
            }
        });
    }

    // Keyboard Shortcuts (Space Play/Pause, J/L +-10s, S Speed, B Bookmark, F Cinema Dimmer, ArrowLeft/Right +-5s, M Mute)
    // Strictly ignored when focus is inside input, textarea, select, or contenteditable!
    window.addEventListener('keydown', function(e) {
        if (e.ctrlKey || e.metaKey || e.altKey) return;
        var activeEl = document.activeElement;
        var activeTag = activeEl ? activeEl.tagName.toLowerCase() : '';
        if (activeTag === 'input' || activeTag === 'textarea' || activeTag === 'select') return;
        if (activeEl && (activeEl.isContentEditable || (activeEl.closest && activeEl.closest('[contenteditable="true"], [contenteditable=""]')))) return;
        if (activeEl && activeEl.id === 'cnm-visual-stage') return;

        if (e.key === 'Escape') {
            if (shortcutsPopover && !shortcutsPopover.hasAttribute('hidden')) {
                setShortcutsPopoverOpen(false);
                return;
            }
            if (document.body.classList.contains('cnm-reconnect-cinema-active')) {
                toggleCinemaMode(false);
                return;
            }
        }

        if (e.key === 'f' || e.key === 'F') {
            e.preventDefault();
            toggleCinemaMode();
            return;
        }

        if (!video) return;

        if (e.code === 'Space' || e.key === ' ') {
            if (activeTag === 'button' || activeTag === 'summary' || activeTag === 'a') return;
            e.preventDefault();
            if (video.paused) {
                video.play();
                showHudToast('▶ Playing');
            } else {
                video.pause();
                showHudToast('⏸ Paused');
            }
        } else if (e.key === 'j' || e.key === 'J') {
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) - 10);
            showHudToast('⏪ -10s');
        } else if (e.key === 'l' || e.key === 'L') {
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) + 10);
            showHudToast('⏩ +10s');
        } else if (e.key === 's' || e.key === 'S') {
            e.preventDefault();
            var curSpd = speeds[currentSpeedIdx] || 1.0;
            var pIdx = proQuickSpeeds.indexOf(curSpd);
            var nextSpd = proQuickSpeeds[(pIdx + 1) % proQuickSpeeds.length];
            applyPlaybackSpeed(nextSpd, true, '⚡ Speed');
        } else if (e.key === 'b' || e.key === 'B') {
            var saveMomentBtnEl = document.getElementById('cnm-btn-save-moment');
            if (saveMomentBtnEl) {
                e.preventDefault();
                saveMomentBtnEl.click();
                showHudToast('🔖 Moment Bookmarked');
            }
        } else if (e.code === 'ArrowLeft' || e.key === 'ArrowLeft') {
            if (activeEl === scrubberTrack) return;
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) - 5);
        } else if (e.code === 'ArrowRight' || e.key === 'ArrowRight') {
            if (activeEl === scrubberTrack) return;
            e.preventDefault();
            seekVideoClamped((video.currentTime || 0) + 5);
        } else if (e.key === 'm' || e.key === 'M') {
            if (muteBtn) muteBtn.click();
        }
    });

    if (scrubberTrack && video) {
        scrubberTrack.addEventListener('click', function(e) {
            var rect = scrubberTrack.getBoundingClientRect();
            var pct = Math.max(0, Math.min(1, (e.clientX - rect.left) / rect.width));
            var dur = getEffectiveDuration();
            if (dur > 0) {
                seekVideoClamped(pct * dur);
            }
        });

        // Accessible slider keyboard behavior (ArrowLeft/Right, PageUp/Down, Home, End)
        scrubberTrack.addEventListener('keydown', function(e) {
            var dur = getEffectiveDuration();
            if (dur <= 0) return;
            var step = 5;
            var handled = true;

            switch (e.key) {
                case 'ArrowRight':
                case 'ArrowUp':
                    seekVideoClamped((video.currentTime || 0) + step);
                    break;
                case 'ArrowLeft':
                case 'ArrowDown':
                    seekVideoClamped((video.currentTime || 0) - step);
                    break;
                case 'PageUp':
                    seekVideoClamped((video.currentTime || 0) + 30);
                    break;
                case 'PageDown':
                    seekVideoClamped((video.currentTime || 0) - 30);
                    break;
                case 'Home':
                    seekVideoClamped(0);
                    break;
                case 'End':
                    seekVideoClamped(dur);
                    break;
                default:
                    handled = false;
                    break;
            }

            if (handled) {
                e.preventDefault();
                e.stopPropagation();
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
                var hasFiniteDur = hasFiniteMediaDuration();
                return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/complete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                    body: JSON.stringify({
                        action_id: pendingCompletionActionId,
                        position_seconds: video ? Math.round(video.currentTime * 100) / 100 : 0,
                        duration_seconds: hasFiniteDur ? roundMediaDurationSeconds(video.duration) : 0,
                        student_id: studentId,
                        telemetry: {
                            media_duration_seconds: hasFiniteDur ? Math.round(video.duration * 100) / 100 : 0
                        }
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
                    seekVideoClamped(ts);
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
                        var drawerCard = document.querySelector('.cnm-drawer-moment-card[data-bookmark-id="' + bmId + '"]');
                        if (drawerCard) drawerCard.remove();
                        if (typeof window.__cnmSyncSavedDoubtsCounts === 'function') {
                            window.__cnmSyncSavedDoubtsCounts();
                        }
                    } else {
                        delBtn.textContent = '✕';
                        delBtn.disabled = false;
                        if (window.CNMUI) window.CNMUI.toast('Could not delete moment: ' + (d.message || d.error || 'Please try again.'), 'error');
                    }
                })
                .catch(function(err) {
                    delBtn.textContent = '✕';
                    delBtn.disabled = false;
                    if (window.CNMUI) window.CNMUI.toast('Error deleting moment: ' + (err.message || 'Please try again.'), 'error');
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
                var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime)) : 0;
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
                    btnSaveMoment.textContent = 'Save Moment';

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
                    if (typeof window.__cnmUpsertDrawerMomentCard === 'function') {
                        window.__cnmUpsertDrawerMomentCard(bm);
                    }
                    if (typeof window.__cnmSyncSavedDoubtsCounts === 'function') {
                        window.__cnmSyncSavedDoubtsCounts();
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

    // ------------------------------------------------------------------
    // Video Unavailable Recovery & Playback Focus Helper
    // ------------------------------------------------------------------
    var isPreviewMode = playerWrapper ? (playerWrapper.getAttribute('data-preview') === '1') : false;
    var btnRetryVideo = document.getElementById('cnm-btn-retry-video');
    var linkViewResources = document.getElementById('cnm-link-view-resources');
    if (btnRetryVideo && video) {
        btnRetryVideo.addEventListener('click', function() {
            if (hasFiniteMediaDuration() && video.currentTime > 0) {
                savedPosition = Math.max(savedPosition, Math.floor(video.currentTime));
            }
            if (savedPosition > 0) {
                pendingRestorePosition = savedPosition;
            }
            metadataInitialized = false;
            playerWrapper.setAttribute('data-position-restored', '0');
            btnRetryVideo.disabled = true;
            setStatus('Retrying video stream...', 'warning');
            var sessionUrl = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/session' + (isPreviewMode ? '?preview=1' : '');
            fetch(sessionUrl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify(isPreviewMode ? { preview: 1 } : {})
            })
            .then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(d) {
                    return { status: res.status, ok: res.ok, data: d };
                });
            })
            .then(function(r) {
                btnRetryVideo.disabled = false;
                if (r.status === 401) {
                    showVideoUnavailableState('Video could not be loaded.', 'session_expired');
                    return;
                }
                if (r.status === 403) {
                    var code403 = (r.data && r.data.error === 'unpublished') ? 'unpublished' : 'access_removed';
                    showVideoUnavailableState('Video could not be loaded.', code403);
                    return;
                }
                if (r.status === 404) {
                    showVideoUnavailableState('Video could not be loaded.', 'unpublished');
                    return;
                }
                if (!r.ok || r.status >= 500) {
                    showVideoUnavailableState('Video could not be loaded.', 'network_error');
                    return;
                }
                var unavailBox = document.getElementById('cnm-video-unavailable-state');
                if (unavailBox) unavailBox.style.display = 'none';
                mediaFailed = false;
                if (playBtn) playBtn.disabled = false;
                if (r.data && r.data.stream_url) {
                    attachCnmVideoSource(video, r.data.stream_url);
                }
                video.load();
            })
            .catch(function() {
                btnRetryVideo.disabled = false;
                showVideoUnavailableState('Video could not be loaded.', 'network_error');
            });
        });
    }
    if (linkViewResources) {
        linkViewResources.addEventListener('click', function() {
            var visTab = document.getElementById('tab-visuals');
            var fcTab = document.getElementById('tab-formula-chart');
            var hbTab = document.getElementById('tab-handbook');
            var keyTab = document.getElementById('tab-key-idea');
            if (visTab && visTab.getAttribute('data-expect-published') === '1') {
                visTab.click();
            } else if (hbTab && hbTab.getAttribute('data-expect-published') === '1') {
                hbTab.click();
            } else if (fcTab && fcTab.getAttribute('data-expect-published') === '1') {
                fcTab.click();
            } else if (keyTab) {
                keyTab.click();
            }
            var suppCard = document.getElementById('cnm-lesson-supplements-card');
            if (suppCard) suppCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    function restoreFocusToPlaybackControl() {
        var focusTarget = document.getElementById('cnm-btn-toggle-play') || document.getElementById('tab-key-idea');
        if (focusTarget) {
            try {
                focusTarget.focus({ preventScroll: false });
            } catch (e) {
                try { focusTarget.focus(); } catch (e2) {}
            }
        }
    }

    // Return to explanation button handler: seeks video to timestamp, pauses, switches to key-idea tab, restores focus
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-return-explanation');
        if (!btn) return;
        var ts = parseInt(btn.getAttribute('data-timestamp'), 10);
        if (isNaN(ts) || ts < 0) return;
        if (video) {
            video.pause();
            if (typeof seekVideoClamped === 'function') {
                seekVideoClamped(ts);
            } else {
                video.currentTime = ts;
            }
        }
        if (window.CNMLessonPlayer && typeof window.CNMLessonPlayer.switchLessonTab === 'function') {
            window.CNMLessonPlayer.switchLessonTab('key-idea', false);
        }
        if (video) {
            video.pause();
        }
        restoreFocusToPlaybackControl();
    });

    // Expose shared core API & DOM context for lesson-player-tabs.js and lesson-player-checkpoint.js
    window.attachCnmVideoSource = attachCnmVideoSource;
    window.CNMLessonPlayer = {
        config: CFG,
        playerWrapper: playerWrapper,
        video: video,
        videoContainer: videoContainer,
        playBtn: playBtn,
        momentsList: momentsList,
        lessonId: lessonId,
        studentId: studentId,
        restNonce: restNonce,
        attachCnmVideoSource: attachCnmVideoSource,
        formatTime: formatTime,
        setStatus: setStatus,
        hasFiniteMediaDuration: hasFiniteMediaDuration,
        clampTimestampToDuration: clampTimestampToDuration,
        seekVideoClamped: seekVideoClamped,
        showVideoUnavailableState: showVideoUnavailableState,
        attachMomentChipEvents: attachMomentChipEvents,
        applyPlaybackSpeed: applyPlaybackSpeed,
        restoreFocusToPlaybackControl: restoreFocusToPlaybackControl,
        switchLessonTab: null,
        practiceReveal: null
    };

    // ------------------------------------------------------------------
    // Wave 3: 1-Click "Lock into Spaced Recall" Bridge (Pro HUD & Formula Cards)
    // ------------------------------------------------------------------
    (function initSpacedRecallBridge() {
        var rootWrap = document.querySelector('.cnm-lms-player-container');
        if (!rootWrap || rootWrap.getAttribute('data-parent-readonly') === '1') {
            return;
        }

        var sendBtn = document.getElementById('cnmSendToRecallBtn');
        var popover = document.getElementById('cnmRecallBridgePopover');
        var closeBtn = document.getElementById('cnmRecallCloseBtn');
        var cancelBtn = document.getElementById('cnmRecallCancelBtn');
        var submitBtn = document.getElementById('cnmRecallSubmitBtn');
        var titleInput = document.getElementById('cnmRecallConceptTitle');
        var subjectInput = document.getElementById('cnmRecallSubject');
        var promptInput = document.getElementById('cnmRecallPrompt');
        var noteInput = document.getElementById('cnmRecallShortNote');
        var linkInput = document.getElementById('cnmRecallChapterLink');
        var linkPreview = document.getElementById('cnmRecallDeepLinkPreview');
        var errBox = document.getElementById('cnmRecallErrorMsg');
        var toastEl = document.getElementById('cnmRecallConfirmToast');
        var toastTextEl = document.getElementById('cnmRecallConfirmToastText');
        var videoEl = document.getElementById('cnm-lms-video-element');
        var shortcutsPop = document.getElementById('cnm-shortcuts-hud-popover');
        var shortcutsBtnEl = document.getElementById('cnm-btn-shortcuts-hud');

        var defaultLessonTitle = rootWrap.getAttribute('data-lesson-title') || 'Concept Lesson';
        var defaultSubject = rootWrap.getAttribute('data-lesson-subject') || 'General';
        var baseLessonUrl = rootWrap.getAttribute('data-lesson-base-url') || window.location.pathname;
        var toastTimer = null;
        var isSubmittingPopover = false;

        function fmtTimeSec(sec) {
            var s = Math.max(0, Math.floor(sec || 0));
            var m = Math.floor(s / 60);
            var rem = s % 60;
            return (m < 10 ? '0' : '') + m + ':' + (rem < 10 ? '0' : '') + rem;
        }

        function showRecallConfirmToast(message) {
            if (!toastEl) return;
            if (toastTextEl) {
                toastTextEl.textContent = message || 'Locked into Spaced Recall Queue ✓';
            }
            toastEl.removeAttribute('hidden');
            if (toastTimer) clearTimeout(toastTimer);
            toastTimer = setTimeout(function() {
                toastEl.setAttribute('hidden', 'hidden');
            }, 4200);
        }

        function setRecallError(msg) {
            if (!errBox) return;
            if (msg) {
                errBox.textContent = msg;
                errBox.removeAttribute('hidden');
            } else {
                errBox.textContent = '';
                errBox.setAttribute('hidden', 'hidden');
            }
        }

        function setRecallPopoverOpen(open) {
            if (!popover || !sendBtn) return;
            if (open) {
                if (shortcutsPop && !shortcutsPop.hasAttribute('hidden')) {
                    shortcutsPop.setAttribute('hidden', 'hidden');
                    if (shortcutsBtnEl) {
                        shortcutsBtnEl.classList.remove('is-active');
                        shortcutsBtnEl.setAttribute('aria-expanded', 'false');
                    }
                }
                var curSec = (videoEl && typeof videoEl.currentTime === 'number' && !isNaN(videoEl.currentTime))
                    ? Math.floor(videoEl.currentTime)
                    : 0;
                var computedLink = curSec > 3
                    ? (baseLessonUrl + (baseLessonUrl.indexOf('?') === -1 ? '?' : '&') + 't=' + curSec)
                    : baseLessonUrl;
                computedLink = computedLink.slice(0, 250);
                if (linkInput) linkInput.value = computedLink;
                if (linkPreview) {
                    linkPreview.textContent = curSec > 3
                        ? ('🔗 Deep link: Lesson @ ' + fmtTimeSec(curSec))
                        : '🔗 Deep link: Lesson Workspace';
                    linkPreview.setAttribute('title', computedLink);
                }
                setRecallError('');
                popover.removeAttribute('hidden');
                sendBtn.classList.add('is-active');
                sendBtn.setAttribute('aria-expanded', 'true');
                if (promptInput) {
                    try { promptInput.focus({ preventScroll: true }); } catch (e) {}
                }
            } else {
                popover.setAttribute('hidden', 'hidden');
                sendBtn.classList.remove('is-active');
                sendBtn.setAttribute('aria-expanded', 'false');
            }
        }

        function postReviewQueueItem(payload) {
            var activeNonce = (typeof restNonce === 'string' && restNonce)
                ? restNonce
                : ((window.cnm_rest && window.cnm_rest.nonce) ? window.cnm_rest.nonce : '');
            return fetch('/wp-json/cnm-dashboard/v1/review-queue/items', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': activeNonce
                },
                body: JSON.stringify(payload)
            }).then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(body) {
                    return { ok: res.ok, status: res.status, body: body };
                });
            });
        }

        if (sendBtn && popover) {
            sendBtn.addEventListener('click', function(e) {
                e.stopPropagation();
                var isOpen = !popover.hasAttribute('hidden');
                setRecallPopoverOpen(!isOpen);
            });
        }

        if (closeBtn) {
            closeBtn.addEventListener('click', function() {
                setRecallPopoverOpen(false);
            });
        }
        if (cancelBtn) {
            cancelBtn.addEventListener('click', function() {
                setRecallPopoverOpen(false);
            });
        }

        document.addEventListener('click', function(e) {
            if (popover && !popover.hasAttribute('hidden')) {
                if (!popover.contains(e.target) && e.target !== sendBtn && (!sendBtn || !sendBtn.contains(e.target))) {
                    setRecallPopoverOpen(false);
                }
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && popover && !popover.hasAttribute('hidden')) {
                e.stopPropagation();
                setRecallPopoverOpen(false);
            }
        });

        if (submitBtn) {
            submitBtn.addEventListener('click', function() {
                if (isSubmittingPopover) return;
                var cTitle = titleInput ? titleInput.value.trim() : '';
                var cSubj = subjectInput ? subjectInput.value.trim() : '';
                var cPrompt = promptInput ? promptInput.value.trim() : '';
                var cNote = noteInput ? noteInput.value.trim() : '';
                var cLink = linkInput ? linkInput.value.trim() : baseLessonUrl;

                if (!cTitle) {
                    setRecallError('Please enter a concept or formula title.');
                    if (titleInput) titleInput.focus();
                    return;
                }

                isSubmittingPopover = true;
                submitBtn.disabled = true;
                var origLabel = submitBtn.textContent;
                submitBtn.textContent = '⏳ Locking...';
                setRecallError('');

                postReviewQueueItem({
                    concept_title: cTitle.slice(0, 220),
                    subject: (cSubj || defaultSubject || 'General').slice(0, 80),
                    chapter_link: cLink.slice(0, 250),
                    recall_prompt: cPrompt,
                    short_note: cNote
                }).then(function(res) {
                    isSubmittingPopover = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                    if (res.ok && res.body && res.body.success) {
                        setRecallPopoverOpen(false);
                        if (sendBtn) sendBtn.classList.add('is-queued');
                        showRecallConfirmToast('Locked into Spaced Recall Queue ✓');
                    } else {
                        var errTxt = (res.body && (res.body.error || res.body.message))
                            ? String(res.body.error || res.body.message)
                            : 'Unable to save right now. Please try again.';
                        setRecallError(errTxt);
                    }
                }).catch(function() {
                    isSubmittingPopover = false;
                    submitBtn.disabled = false;
                    submitBtn.textContent = origLabel;
                    setRecallError('Network error while saving to Spaced Recall. Your draft is preserved.');
                });
            });
        }

        // 1-Tap Formula Card Queue Recall Micro-Action (SSR + Dynamic Formula Cards)
        document.addEventListener('click', function(e) {
            var fBtn = e.target && e.target.closest ? e.target.closest('.cnm-btn-queue-formula-recall') : null;
            if (!fBtn || fBtn.disabled) return;
            if (fBtn.classList.contains('is-queued')) {
                showRecallConfirmToast('Locked into Spaced Recall Queue ✓');
                return;
            }

            var fId = fBtn.getAttribute('data-formula-id') || 'formula_0';
            var fName = (fBtn.getAttribute('data-formula-name') || 'Formula').trim();
            var fExpr = (fBtn.getAttribute('data-formula-expr') || '').trim();
            var fUnits = (fBtn.getAttribute('data-formula-units') || '').trim();
            var fCond = (fBtn.getAttribute('data-formula-cond') || '').trim();

            var sep = baseLessonUrl.indexOf('?') === -1 ? '?' : '&';
            var formulaDeepLink = (baseLessonUrl + sep + 'tab=formula-chart&formula_id=' + encodeURIComponent(fId) + '#formula-card-' + encodeURIComponent(fId)).slice(0, 250);
            var noteParts = [];
            if (fExpr) noteParts.push(fExpr);
            if (fUnits) noteParts.push('SI Unit: ' + fUnits);
            if (fCond) noteParts.push('Validity: ' + fCond);

            fBtn.disabled = true;
            fBtn.textContent = '⏳ Locking...';

            postReviewQueueItem({
                concept_title: (defaultLessonTitle + ' — ' + fName).slice(0, 220),
                subject: (defaultSubject || 'General').slice(0, 80),
                chapter_link: formulaDeepLink,
                recall_prompt: 'State the exact formula, SI units, and validity conditions for ' + fName + '.',
                short_note: noteParts.join(' | ')
            }).then(function(res) {
                fBtn.disabled = false;
                if (res.ok && res.body && res.body.success) {
                    fBtn.classList.add('is-queued');
                    fBtn.textContent = '✓ Queued Recall';
                    showRecallConfirmToast('Locked into Spaced Recall Queue ✓');
                } else {
                    fBtn.textContent = '🧠 Queue Recall';
                    if (typeof showHudToast === 'function') {
                        showHudToast('Could not queue formula right now');
                    }
                }
            }).catch(function() {
                fBtn.disabled = false;
                fBtn.textContent = '🧠 Queue Recall';
                if (typeof showHudToast === 'function') {
                    showHudToast('Network error — please retry');
                }
            });
        });
    })();

    // Udemy-Style Chapter Engagement & Resources Bar Handlers
    (function initUdemyChapterEngagementBar() {
        var btnUdemyBm = document.getElementById('cnm-btn-udemy-bookmark-chapter');
        var btnUdemyDbt = document.getElementById('cnm-btn-udemy-ask-doubt-chapter');
        var contentPills = document.querySelectorAll('.cnm-udemy-content-pill');

        if (btnUdemyBm) {
            btnUdemyBm.addEventListener('click', function() {
                var saveMomentBtn = document.getElementById('cnm-btn-save-moment');
                if (saveMomentBtn && !saveMomentBtn.disabled) {
                    saveMomentBtn.click();
                    try { saveMomentBtn.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {}
                } else {
                    var openDrawerBtn = document.getElementById('cnm-btn-open-reconnect-drawer');
                    if (openDrawerBtn) openDrawerBtn.click();
                }
            });
        }

        if (btnUdemyDbt) {
            btnUdemyDbt.addEventListener('click', function() {
                var doubtCard = document.getElementById('cnm-doubt-card');
                var doubtFormBox = document.getElementById('cnm-doubt-form-box');
                var toggleDoubtBtn = document.getElementById('cnm-btn-toggle-ask-doubt');
                var doubtTitleInp = document.getElementById('cnm-doubt-title-input');

                if (doubtFormBox && doubtFormBox.style.display === 'none' && toggleDoubtBtn) {
                    toggleDoubtBtn.click();
                } else if (doubtFormBox) {
                    doubtFormBox.style.display = 'block';
                }
                if (doubtCard && typeof doubtCard.scrollIntoView === 'function') {
                    doubtCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                if (doubtTitleInp && typeof doubtTitleInp.focus === 'function') {
                    setTimeout(function() {
                        try { doubtTitleInp.focus({ preventScroll: true }); } catch (e) {}
                    }, 120);
                }
            });
        }

        contentPills.forEach(function(pill) {
            pill.addEventListener('click', function() {
                var resKey = pill.getAttribute('data-jump-resource') || 'video';
                contentPills.forEach(function(p) { p.classList.toggle('is-active', p === pill); });

                if (resKey === 'video') {
                    if (window.CNMLessonPlayer && typeof window.CNMLessonPlayer.switchLessonTab === 'function') {
            window.CNMLessonPlayer.switchLessonTab('key-idea', false);
        }
                    var vidCard = document.getElementById('cnm-rcx-video-player-card') || document.getElementById('cnm-video-container');
                    if (vidCard && typeof vidCard.scrollIntoView === 'function') {
                        vidCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'handbook') {
                    var tabHb = document.getElementById('tab-handbook');
                    if (tabHb) tabHb.click();
                    var suppCard = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard && typeof suppCard.scrollIntoView === 'function') {
                        suppCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'formula-chart') {
                    var tabFc = document.getElementById('tab-formula-chart');
                    if (tabFc) tabFc.click();
                    var suppCard2 = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard2 && typeof suppCard2.scrollIntoView === 'function') {
                        suppCard2.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'checkpoint') {
                    var tabChk = document.getElementById('tab-checkpoint');
                    if (tabChk) tabChk.click();
                    var suppCard3 = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard3 && typeof suppCard3.scrollIntoView === 'function') {
                        suppCard3.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                    return;
                }

                if (resKey === 'practice-exercise') {
                    var handoffCard = document.getElementById('cnm-practice-handoff-card') || document.getElementById('cnm-practice-not-published-card');
                    if (handoffCard && typeof handoffCard.scrollIntoView === 'function') {
                        handoffCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return;
                    }
                    var tabChkFallback = document.getElementById('tab-checkpoint');
                    if (tabChkFallback) tabChkFallback.click();
                    var suppCard4 = document.getElementById('cnm-lesson-supplements-card');
                    if (suppCard4 && typeof suppCard4.scrollIntoView === 'function') {
                        suppCard4.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }
            });
        });
    })();
    });
})();
