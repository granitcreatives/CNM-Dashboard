/**
 * CNM Legacy REFOCUS Timer Workspace
 */
(function () {
    'use strict';

    window.switchRefocusTab = function (tabName) {
        var tabTimer = document.getElementById('refocus-timer-tab-content');
        var tabInsights = document.getElementById('refocus-insights-tab-content');
        var btnTimer = document.getElementById('tab-btn-timer');
        var btnInsights = document.getElementById('tab-btn-insights');
        if (!tabTimer || !tabInsights || !btnTimer || !btnInsights) return;

        if (tabName === 'timer') {
            tabTimer.style.display = 'block';
            tabInsights.style.display = 'none';
            btnTimer.style.color = 'var(--primary-gold)';
            btnTimer.style.borderBottomColor = 'var(--primary-gold)';
            btnTimer.style.fontWeight = '800';
            btnInsights.style.color = 'var(--text-muted)';
            btnInsights.style.borderBottomColor = 'transparent';
            btnInsights.style.fontWeight = '700';
        } else {
            tabTimer.style.display = 'none';
            tabInsights.style.display = 'block';
            btnTimer.style.color = 'var(--text-muted)';
            btnTimer.style.borderBottomColor = 'transparent';
            btnTimer.style.fontWeight = '700';
            btnInsights.style.color = 'var(--primary-gold)';
            btnInsights.style.borderBottomColor = 'var(--primary-gold)';
            btnInsights.style.fontWeight = '800';
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
        var bootEl = document.getElementById('cnmRefocusTimerBoot');
        if (!bootEl) return;

        var boot = {};
        try {
            boot = JSON.parse(bootEl.textContent || '{}');
        } catch (err) {
            boot = {};
        }

        var allTopics = Array.isArray(boot.topics) ? boot.topics : [];
        var allSubTopics = Array.isArray(boot.subTopics) ? boot.subTopics : [];
        var restNonce = boot.nonce || '';

        var subjectSelect = document.getElementById('subject_id');
        var topicSelect = document.getElementById('topic_id');
        var subTopicSelect = document.getElementById('sub_topic_id');
        if (!subjectSelect || !topicSelect || !subTopicSelect) return;

        window.filterTopics = function () {
            var subjectId = parseInt(subjectSelect.value, 10);
            topicSelect.innerHTML = '<option value="">-- Choose Topic --</option>';
            subTopicSelect.innerHTML = '<option value="">-- Choose Sub-Topic --</option>';
            if (!subjectId) return;

            allTopics
                .filter(function (t) { return parseInt(t.subject_id, 10) === subjectId; })
                .forEach(function (t) {
                    var opt = document.createElement('option');
                    opt.value = t.topic_id;
                    opt.textContent = t.topic_name;
                    topicSelect.appendChild(opt);
                });
        };

        window.filterSubTopics = function () {
            var topicId = parseInt(topicSelect.value, 10);
            subTopicSelect.innerHTML = '<option value="">-- Choose Sub-Topic --</option>';
            if (!topicId) return;

            allSubTopics
                .filter(function (s) { return parseInt(s.topic_id, 10) === topicId; })
                .forEach(function (s) {
                    var opt = document.createElement('option');
                    opt.value = s.sub_topic_id;
                    opt.textContent = s.sub_topic_name;
                    subTopicSelect.appendChild(opt);
                });
        };

        var targetDuration = 1500;
        var actualDuration = 0;
        var pauseCount = 0;
        var distractionCount = 0;
        var remainingSeconds = 1500;
        var timerInterval = null;
        var sessionState = 'setup';
        var isBreakPhase = false;
        var selfRatingValue = 5;
        var tabSwitchCount = 0;
        var windowBlurCount = 0;
        var totalPauseDuration = 0;
        var pauseStartTime = null;

        function updateTimerDisplay() {
            var m = Math.floor(remainingSeconds / 60).toString().padStart(2, '0');
            var s = (remainingSeconds % 60).toString().padStart(2, '0');
            var disp = document.getElementById('timer-display-time');
            if (disp) disp.textContent = m + ':' + s;
            document.title = '[' + m + ':' + s + '] REFOCUS';

            var ring = document.getElementById('timer-progress-ring');
            if (ring) {
                var total = isBreakPhase ? 300 : targetDuration;
                var offset = (remainingSeconds / total) * 691;
                ring.style.strokeDashoffset = offset;
            }
        }

        function calculateFocusScore() {
            var score = 100 + (pauseCount * -3) + (distractionCount * -5);
            return Math.max(0, Math.min(100, score));
        }

        window.setDurationPreset = function (seconds, btn) {
            document.querySelectorAll('.preset-btn').forEach(function (b) {
                b.classList.remove('active');
                b.style.background = 'rgba(255,255,255,0.05)';
                b.style.color = 'var(--cnm-text-primary, #fff)';
            });
            if (btn) {
                btn.classList.add('active');
                btn.style.background = 'var(--primary-gold)';
                btn.style.color = '#000';
            }
            var customEl = document.getElementById('custom_duration');
            if (customEl) customEl.value = '';
            targetDuration = seconds;
            remainingSeconds = seconds;
            updateTimerDisplay();
        };

        window.setCustomDuration = function (input) {
            document.querySelectorAll('.preset-btn').forEach(function (b) {
                b.classList.remove('active');
                b.style.background = 'rgba(255,255,255,0.05)';
                b.style.color = 'var(--cnm-text-primary, #fff)';
            });
            var mins = parseInt(input.value, 10) || 0;
            if (mins > 0) {
                targetDuration = mins * 60;
                remainingSeconds = targetDuration;
                updateTimerDisplay();
            }
        };

        window.startFocusSession = function () {
            if (!subjectSelect.value || !topicSelect.value || !subTopicSelect.value) {
                if (window.CNMUI) window.CNMUI.toast('Please select Subject, Topic and Sub-topic to start.', 'warning');
                return;
            }

            actualDuration = 0;
            pauseCount = 0;
            distractionCount = 0;
            remainingSeconds = targetDuration;
            isBreakPhase = false;

            document.getElementById('stat-distractions').textContent = '0';
            document.getElementById('stat-pauses').textContent = '0';
            document.getElementById('stat-focus-score').textContent = '100';

            document.getElementById('view-setup').style.display = 'none';
            document.getElementById('view-timer').style.display = 'flex';
            sessionState = 'running';

            updateTimerDisplay();
            startTimerLoop();
            startHeartbeatSync();
        };

        function startTimerLoop() {
            clearInterval(timerInterval);
            timerInterval = setInterval(function () {
                if (sessionState === 'running') {
                    remainingSeconds--;
                    if (!isBreakPhase) {
                        actualDuration++;
                    }
                    updateTimerDisplay();

                    if (remainingSeconds <= 0) {
                        clearInterval(timerInterval);
                        if (isBreakPhase) {
                            endBreak();
                        } else {
                            endFocusSession();
                        }
                    }
                }
            }, 1000);
        }

        window.logDistraction = function () {
            distractionCount++;
            document.getElementById('stat-distractions').textContent = distractionCount;
            document.getElementById('stat-focus-score').textContent = calculateFocusScore();

            var ring = document.getElementById('timer-progress-ring');
            if (ring) {
                ring.style.stroke = 'var(--cnm-rose, #f43f5e)';
                setTimeout(function () {
                    ring.style.stroke = 'var(--primary-gold)';
                }, 500);
            }
        };

        window.togglePauseResume = function () {
            var btn = document.getElementById('btn-pause-resume');
            if (sessionState === 'running') {
                sessionState = 'paused';
                pauseCount++;
                pauseStartTime = Date.now();
                document.getElementById('stat-pauses').textContent = pauseCount;
                document.getElementById('stat-focus-score').textContent = calculateFocusScore();
                btn.textContent = 'Resume';
                btn.style.background = 'var(--primary-emerald)';
                startHeartbeatSync();
            } else if (sessionState === 'paused') {
                sessionState = 'running';
                if (pauseStartTime) {
                    totalPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
                    pauseStartTime = null;
                }
                btn.textContent = 'Pause';
                btn.style.background = 'var(--primary-gold)';
                startHeartbeatSync();
            }
        };

        window.cancelSession = async function () {
            var confirmed = window.CNMUI
                ? await window.CNMUI.confirm('Are you sure you want to discard this focus study session? Progress will not be saved.', {
                    title: 'Discard Focus Session',
                    confirmText: 'Discard Session',
                    cancelText: 'Keep Studying',
                    danger: true
                })
                : false;
            if (confirmed) {
                resetTimerWorkspace();
            }
        };

        function endFocusSession() {
            sessionState = 'rating';
            clearInterval(timerInterval);

            var minsTotal = Math.floor(targetDuration / 60);
            var expEl = document.getElementById('rating-explanation-text');
            if (expEl) {
                expEl.innerHTML = 'Awesome job! You completed a <strong>' + minsTotal + ' minutes</strong> focus session with <strong>' + distractionCount + ' distractions</strong>.';
            }

            document.getElementById('view-timer').style.display = 'none';
            document.getElementById('view-rating').style.display = 'flex';
            window.setRatingValue(5);
        }

        window.setRatingValue = function (rating) {
            selfRatingValue = rating;
            document.querySelectorAll('.star-btn').forEach(function (btn, idx) {
                if (idx < rating) {
                    btn.innerHTML = '★';
                    btn.style.color = 'var(--primary-gold)';
                    btn.style.transform = 'scale(1.15)';
                } else {
                    btn.innerHTML = '☆';
                    btn.style.color = 'rgba(255,255,255,0.15)';
                    btn.style.transform = 'scale(1)';
                }
            });
        };

        window.submitSessionTelemetry = function () {
            var btn = document.getElementById('btn-submit-telemetry');
            btn.disabled = true;
            btn.textContent = 'Saving Telemetry...';

            var tempPauseDuration = totalPauseDuration;
            if (sessionState === 'paused' && pauseStartTime) {
                tempPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
            }

            var payload = {
                subject_id: parseInt(subjectSelect.value, 10),
                topic_id: parseInt(topicSelect.value, 10) || 0,
                sub_topic_id: parseInt(subTopicSelect.value, 10) || 0,
                duration_seconds: actualDuration,
                planned_duration_seconds: targetDuration,
                pause_count: pauseCount,
                distraction_count: distractionCount,
                self_rating: selfRatingValue,
                notes: document.getElementById('notes').value,
                tab_switch_count: tabSwitchCount,
                window_blur_count: windowBlurCount,
                total_pause_duration: tempPauseDuration
            };

            fetch('/wp-json/cnm-dashboard/v1/refocus/session', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify(payload)
            })
            .then(function (response) {
                if (!response.ok) throw new Error('Telemetry sync failed.');
                return response.json();
            })
            .then(function () {
                document.getElementById('view-rating').style.display = 'none';
                document.getElementById('view-break').style.display = 'flex';
                sessionState = 'running';
                isBreakPhase = true;
                remainingSeconds = 300;
                btn.disabled = false;
                btn.textContent = 'Sync Focus Telemetry';
                updateTimerDisplay();
                startTimerLoop();
            })
            .catch(function (err) {
                if (window.CNMUI) window.CNMUI.toast(err.message || 'Could not sync focus telemetry.', 'error');
                btn.disabled = false;
                btn.textContent = 'Sync Focus Telemetry';
            });
        };

        window.skipBreak = function () {
            clearInterval(timerInterval);
            resetTimerWorkspace();
        };

        function endBreak() {
            if (window.CNMUI) window.CNMUI.toast('Break phase completed! Time to refocus.', 'info');
            resetTimerWorkspace();
        }

        function resetTimerWorkspace() {
            clearActiveSession();
            clearInterval(timerInterval);
            sessionState = 'setup';
            isBreakPhase = false;

            document.getElementById('view-timer').style.display = 'none';
            document.getElementById('view-rating').style.display = 'none';
            document.getElementById('view-break').style.display = 'none';
            document.getElementById('view-setup').style.display = 'block';

            targetDuration = 1500;
            remainingSeconds = 1500;
            document.getElementById('notes').value = '';
            document.title = 'REFOCUS Timer - CNM Student OS';

            document.querySelectorAll('.preset-btn').forEach(function (b, idx) {
                b.classList.remove('active');
                if (idx === 0) {
                    b.classList.add('active');
                    b.style.background = 'var(--primary-gold)';
                    b.style.color = '#000';
                } else {
                    b.style.background = 'rgba(255,255,255,0.05)';
                    b.style.color = 'var(--cnm-text-primary, #fff)';
                }
            });
            document.getElementById('custom_duration').value = '';
            updateTimerDisplay();
        }

        function escapeJs(str) {
            return str ? str.replace(/'/g, "\\'").replace(/\n/g, '\\n').replace(/\r/g, '') : '';
        }

        window.cnmFocusPageChange = function (page) {
            window.loadRefocusHistory(page);
        };

        window.loadRefocusHistory = function (page) {
            if (page === undefined) page = 1;
            var container = document.getElementById('focus-history-table-container');
            if (!container) return;

            container.innerHTML = '<p class="cnm-u-text-center cnm-text-muted cnm-p-6">Loading session history...</p>';

            fetch('/wp-json/cnm-dashboard/v1/refocus/history?page=' + page + '&limit=10', {
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function (res) {
                if (!res.ok) throw new Error('Could not fetch history.');
                return res.json();
            })
            .then(function (res) {
                var history = res.data || [];
                var pag = res.pagination || { current_page: 1, total_pages: 1 };

                if (history.length === 0) {
                    container.innerHTML = '<p class="cnm-fs-sm cnm-text-muted cnm-u-text-center cnm-py-6">No completed study blocks logged yet.</p>';
                    document.getElementById('focus-history-pagination').style.display = 'none';
                    return;
                }

                var html = '<div class="cnm-overflow-x-auto cnm-u-w-full"><table class="cnm-u-w-full cnm-border-collapse cnm-text-left cnm-fs-sm"><thead class="cnm-bg-inset cnm-border-b"><tr>' +
                    '<th class="cnm-pad-card-sm cnm-text-muted cnm-u-text-10 cnm-uppercase cnm-u-font-bold cnm-tracking-wide">Date</th>' +
                    '<th class="cnm-pad-card-sm cnm-text-muted cnm-u-text-10 cnm-uppercase cnm-u-font-bold cnm-tracking-wide">Topic Concept</th>' +
                    '<th class="cnm-pad-card-sm cnm-text-muted cnm-u-text-10 cnm-uppercase cnm-u-font-bold cnm-tracking-wide">Duration (Actual / Target)</th>' +
                    '<th class="cnm-pad-card-sm cnm-text-muted cnm-u-text-10 cnm-uppercase cnm-u-font-bold cnm-tracking-wide">Focus Score</th>' +
                    '<th class="cnm-pad-card-sm cnm-text-muted cnm-u-text-10 cnm-uppercase cnm-u-font-bold cnm-tracking-wide">Self Rating</th>' +
                    '<th class="cnm-pad-card-sm cnm-text-muted cnm-u-text-10 cnm-uppercase cnm-u-font-bold cnm-tracking-wide cnm-u-text-right">Actions</th>' +
                    '</tr></thead><tbody>';

                history.forEach(function (row) {
                    var dateObj = new Date(row.completedAt.replace(/-/g, '/'));
                    var dateStr = dateObj.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric', hour: '2-digit', minute: '2-digit' });
                    var parsedRating = (row.selfRating !== null && row.selfRating !== undefined && row.selfRating !== '') ? Number(row.selfRating) : NaN;
                    var hasRating = Number.isInteger(parsedRating) && parsedRating >= 1 && parsedRating <= 5;
                    var stars = hasRating
                        ? ('★'.repeat(parsedRating) + '☆'.repeat(5 - parsedRating))
                        : '<span class="cnm-text-muted cnm-fs-sm">Unrated</span>';
                    var editRatingArg = hasRating ? parsedRating : 'null';

                    html += '<tr class="cnm-border-b cnm-bg-subtle cnm-transition-colors">' +
                        '<td class="cnm-pad-card-sm cnm-text-white cnm-u-font-semi">' + dateStr + '</td>' +
                        '<td class="cnm-pad-card-sm"><strong class="cnm-text-white cnm-u-block cnm-fs-md">' + (row.subTopicName || 'Concept') + '</strong>' +
                        '<span class="cnm-u-text-10 cnm-text-muted cnm-u-mt-1 cnm-u-block cnm-u-font-semi">' + row.subjectName + ' • ' + row.topicName + '</span></td>' +
                        '<td class="cnm-pad-card-sm cnm-text-white">' + Math.round(row.durationSeconds / 60) + ' Min <span class="cnm-fs-xs cnm-text-muted">/ ' + Math.round(row.plannedDurationSeconds / 60) + ' Min</span></td>' +
                        '<td class="cnm-pad-card-sm"><strong class="cnm-text-gold cnm-fs-md">' + Math.round(row.focusRatio * 100) + '%</strong></td>' +
                        '<td class="cnm-pad-card-sm cnm-text-gold cnm-fs-base">' + stars + '</td>' +
                        '<td class="cnm-pad-card-sm cnm-u-text-right cnm-u-flex cnm-u-gap-2 cnm-u-justify-end cnm-u-items-center">' +
                        '<button onclick="openEditFocusModal(' + row.sessionId + ', \'' + escapeJs(row.notes) + '\', ' + editRatingArg + ')" title="Edit" class="cnm-bg-transparent cnm-border-none cnm-text-gold cnm-u-cursor-pointer cnm-fs-base">✏️</button>' +
                        '<button onclick="deleteFocusSession(' + row.sessionId + ')" title="Delete" class="cnm-bg-transparent cnm-border-none cnm-text-error cnm-u-cursor-pointer cnm-fs-base">🗑️</button>' +
                        '</td></tr>';
                });

                html += '</tbody></table></div>';
                container.innerHTML = html;
                if (typeof window.cnmRenderPagination === 'function') {
                    window.cnmRenderPagination('focus-history-pagination', pag.current_page, pag.total_pages, 'cnmFocusPageChange');
                }
            })
            .catch(function (err) {
                container.innerHTML = '<p class="cnm-u-text-center cnm-u-text-error cnm-p-6">Failed to load session history: ' + err.message + '</p>';
            });
        };

        var editSelfRating = null;
        window.openEditFocusModal = function (id, notes, rating) {
            document.getElementById('edit-session-id').value = id;
            document.getElementById('edit-session-notes').value = notes;
            window.setEditRating((rating !== null && rating !== undefined && Number(rating) >= 1 && Number(rating) <= 5) ? Number(rating) : null);
            document.getElementById('editFocusModal').style.display = 'flex';
        };

        window.closeEditFocusModal = function () {
            document.getElementById('editFocusModal').style.display = 'none';
        };

        window.setEditRating = function (rating) {
            var valid = (rating !== null && rating !== undefined && Number(rating) >= 1 && Number(rating) <= 5) ? Number(rating) : null;
            editSelfRating = valid;
            document.querySelectorAll('#edit-stars-container span').forEach(function (span, idx) {
                if (valid !== null && idx < valid) {
                    span.innerHTML = '★';
                    span.style.color = 'var(--primary-gold)';
                } else {
                    span.innerHTML = '☆';
                    span.style.color = 'rgba(255,255,255,0.15)';
                }
            });
        };

        window.submitEditFocus = function () {
            var id = document.getElementById('edit-session-id').value;
            var notes = document.getElementById('edit-session-notes').value;

            fetch('/wp-json/cnm-dashboard/v1/refocus/session/edit', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({
                    session_id: id,
                    notes: notes,
                    self_rating: editSelfRating
                })
            })
            .then(function (res) {
                if (!res.ok) throw new Error('Failed to update session.');
                return res.json();
            })
            .then(function () {
                window.closeEditFocusModal();
                window.loadRefocusHistory(1);
            })
            .catch(function (err) {
                if (window.CNMUI) window.CNMUI.toast(err.message || 'Failed to update session.', 'error');
            });
        };

        window.deleteFocusSession = async function (id) {
            var confirmed = window.CNMUI
                ? await window.CNMUI.confirm('Are you sure you want to delete this study session?', {
                    title: 'Delete Study Session',
                    confirmText: 'Delete Session',
                    cancelText: 'Cancel',
                    danger: true
                })
                : false;
            if (!confirmed) return;

            fetch('/wp-json/cnm-dashboard/v1/refocus/session/delete', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify({ session_id: id })
            })
            .then(function (res) {
                if (!res.ok) throw new Error('Failed to delete session.');
                return res.json();
            })
            .then(function () {
                window.loadRefocusHistory(1);
            })
            .catch(function (err) {
                if (window.CNMUI) window.CNMUI.toast(err.message || 'Failed to delete session.', 'error');
            });
        };

        var syncInterval = null;

        function startHeartbeatSync() {
            if (syncInterval) clearInterval(syncInterval);
            var intervalMs = 5000;
            if (document.hidden || document.visibilityState === 'hidden') {
                intervalMs = 60000;
            } else if (sessionState === 'paused' || sessionState === 'setup') {
                intervalMs = 20000;
            }
            syncInterval = setInterval(function () {
                if (sessionState === 'running' || sessionState === 'paused') {
                    syncActiveSession();
                }
            }, intervalMs);
        }

        document.addEventListener('visibilitychange', function () {
            if (document.hidden) tabSwitchCount++;
            startHeartbeatSync();
        });

        window.addEventListener('blur', function () {
            windowBlurCount++;
        });

        function buildSyncPayload() {
            var tempPauseDuration = totalPauseDuration;
            if (sessionState === 'paused' && pauseStartTime) {
                tempPauseDuration += Math.floor((Date.now() - pauseStartTime) / 1000);
            }
            return {
                subject_id: parseInt(subjectSelect.value, 10),
                topic_id: parseInt(topicSelect.value, 10) || 0,
                sub_topic_id: parseInt(subTopicSelect.value, 10) || 0,
                target_duration: targetDuration,
                remaining_seconds: remainingSeconds,
                actual_duration: actualDuration,
                pause_count: pauseCount,
                distraction_count: distractionCount,
                session_state: sessionState,
                notes: document.getElementById('notes').value,
                is_break_phase: isBreakPhase ? 1 : 0,
                tab_switch_count: tabSwitchCount,
                window_blur_count: windowBlurCount,
                total_pause_duration: tempPauseDuration
            };
        }

        function syncActiveSession() {
            fetch('/wp-json/cnm-dashboard/v1/refocus/session/sync', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': restNonce
                },
                body: JSON.stringify(buildSyncPayload())
            }).catch(function (err) { console.error('Heartbeat sync failed:', err); });
        }

        function clearActiveSession() {
            if (syncInterval) clearInterval(syncInterval);
            fetch('/wp-json/cnm-dashboard/v1/refocus/session/active', {
                method: 'DELETE',
                headers: { 'X-WP-Nonce': restNonce }
            }).catch(function (err) { console.error('Clear sync failed:', err); });
        }

        function checkForActiveSession() {
            fetch('/wp-json/cnm-dashboard/v1/refocus/session/active', {
                method: 'GET',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function (res) { return res.status === 200 ? res.json() : null; })
            .then(function (data) {
                if (!data) return;
                subjectSelect.value = data.subject_id;
                subjectSelect.dispatchEvent(new Event('change'));

                setTimeout(function () {
                    if (data.topic_id) {
                        topicSelect.value = data.topic_id;
                        topicSelect.dispatchEvent(new Event('change'));
                    }
                    setTimeout(function () {
                        if (data.sub_topic_id) {
                            subTopicSelect.value = data.sub_topic_id;
                        }
                    }, 100);
                }, 100);

                targetDuration = parseInt(data.target_duration, 10);
                remainingSeconds = parseInt(data.remaining_seconds, 10);
                actualDuration = parseInt(data.actual_duration, 10);
                pauseCount = parseInt(data.pause_count, 10);
                distractionCount = parseInt(data.distraction_count, 10);
                sessionState = data.session_state;
                isBreakPhase = data.is_break_phase == 1;
                document.getElementById('notes').value = data.notes || '';
                tabSwitchCount = parseInt(data.tab_switch_count, 10) || 0;
                windowBlurCount = parseInt(data.window_blur_count, 10) || 0;
                totalPauseDuration = parseInt(data.total_pause_duration, 10) || 0;

                document.getElementById('stat-distractions').textContent = distractionCount;
                document.getElementById('stat-pauses').textContent = pauseCount;
                document.getElementById('stat-focus-score').textContent = calculateFocusScore();

                document.getElementById('view-setup').style.display = 'none';
                document.getElementById(isBreakPhase ? 'view-break' : 'view-timer').style.display = 'flex';

                updateTimerDisplay();
                startTimerLoop();
                startHeartbeatSync();
            });
        }

        window.addEventListener('beforeunload', function () {
            if (sessionState === 'running' || sessionState === 'paused') {
                fetch('/wp-json/cnm-dashboard/v1/refocus/session/sync', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify(buildSyncPayload()),
                    keepalive: true
                });
            }
        });

        window.loadRefocusHistory(1);
        checkForActiveSession();
    });
})();
