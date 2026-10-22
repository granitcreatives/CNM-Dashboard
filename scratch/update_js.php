<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js';
$content = file_get_contents($file);

$js = "\r\n\r\n/* ==========================================================================\r\n" .
"   CNM LMS Sprint 1: Interactive Lecture Player & Telemetry Heartbeats\r\n" .
"   ========================================================================== */\r\n" .
"document.addEventListener('DOMContentLoaded', function() {\r\n" .
"    const playerContainer = document.querySelector('.cnm-lms-player-container');\r\n" .
"    if (!playerContainer) return;\r\n" .
"\r\n" .
"    const lessonId = parseInt(playerContainer.getAttribute('data-lesson-id'), 10);\r\n" .
"    const studentId = parseInt(playerContainer.getAttribute('data-student-id'), 10);\r\n" .
"    const threshold = parseInt(playerContainer.getAttribute('data-threshold'), 10) || 85;\r\n" .
"\r\n" .
"    let sessionToken = null;\r\n" .
"    let isPlaying = false;\r\n" .
"    let currentPosition = 0;\r\n" .
"    let duration = 600; // fallback duration in seconds\r\n" .
"    let timerInterval = null;\r\n" .
"    let completionActionId = 'act_compl_' + lessonId + '_' + studentId + '_' + Math.random().toString(36).substr(2, 9);\r\n" .
"\r\n" .
"    const playBtn = document.getElementById('cnm-play-button');\r\n" .
"    const toggleBtn = document.getElementById('cnm-btn-toggle-play');\r\n" .
"    const scrubberFill = document.getElementById('cnm-scrubber-fill');\r\n" .
"    const timeReadout = document.getElementById('cnm-time-readout');\r\n" .
"    const completeBtn = document.getElementById('cnm-btn-complete-lesson');\r\n" .
"    const completionBadge = document.getElementById('cnm-completion-badge');\r\n" .
"\r\n" .
"    function formatTime(secs) {\r\n" .
"        const m = Math.floor(secs / 60);\r\n" .
"        const s = Math.floor(secs % 60);\r\n" .
"        return (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;\r\n" .
"    }\r\n" .
"\r\n" .
"    async function initSession() {\r\n" .
"        if (sessionToken) return true;\r\n" .
"        try {\r\n" .
"            const res = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/session', {\r\n" .
"                method: 'POST',\r\n" .
"                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': (window.wpApiSettings ? window.wpApiSettings.nonce : '') },\r\n" .
"                body: JSON.stringify({ student_id: studentId })\r\n" .
"            });\r\n" .
"            const data = await res.json();\r\n" .
"            if (data.session_token) {\r\n" .
"                sessionToken = data.session_token;\r\n" .
"                return true;\r\n" .
"            }\r\n" .
"        } catch (e) {\r\n" .
"            console.error('Session init error:', e);\r\n" .
"        }\r\n" .
"        return false;\r\n" .
"    }\r\n" .
"\r\n" .
"    async function sendHeartbeat() {\r\n" .
"        try {\r\n" .
"            const pct = Math.min(100, (currentPosition / duration) * 100);\r\n" .
"            await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/progress', {\r\n" .
"                method: 'POST',\r\n" .
"                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': (window.wpApiSettings ? window.wpApiSettings.nonce : '') },\r\n" .
"                body: JSON.stringify({\r\n" .
"                    student_id: studentId,\r\n" .
"                    position_seconds: currentPosition,\r\n" .
"                    duration_seconds: duration,\r\n" .
"                    telemetry: { client_timestamp: Date.now(), playback_rate: 1.0 }\r\n" .
"                })\r\n" .
"            });\r\n" .
"            if (pct >= threshold && completeBtn) {\r\n" .
"                completeBtn.removeAttribute('disabled');\r\n" .
"            }\r\n" .
"        } catch (e) {\r\n" .
"            console.error('Heartbeat error:', e);\r\n" .
"        }\r\n" .
"    }\r\n" .
"\r\n" .
"    async function completeLesson() {\r\n" .
"        if (!completeBtn || completeBtn.disabled) return;\r\n" .
"        completeBtn.disabled = true;\r\n" .
"        completeBtn.textContent = 'Recording Completion...';\r\n" .
"        try {\r\n" .
"            const res = await fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/complete', {\r\n" .
"                method: 'POST',\r\n" .
"                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': (window.wpApiSettings ? window.wpApiSettings.nonce : '') },\r\n" .
"                body: JSON.stringify({\r\n" .
"                    student_id: studentId,\r\n" .
"                    action_id: completionActionId,\r\n" .
"                    position_seconds: currentPosition,\r\n" .
"                    duration_seconds: duration,\r\n" .
"                    telemetry: { client_timestamp: Date.now() }\r\n" .
"                })\r\n" .
"            });\r\n" .
"            const data = await res.json();\r\n" .
"            if (data.success) {\r\n" .
"                completeBtn.textContent = '✓ Lesson Completed';\r\n" .
"                if (completionBadge) {\r\n" .
"                    completionBadge.className = 'cnm-status-pill cnm-status-pill-completed';\r\n" .
"                    completionBadge.textContent = '✓ Completed';\r\n" .
"                }\r\n" .
"            } else {\r\n" .
"                completeBtn.disabled = false;\r\n" .
"                completeBtn.textContent = 'Mark Lesson as Completed';\r\n" .
"                alert(data.message || 'Completion requirement not met.');\r\n" .
"            }\r\n" .
"        } catch (e) {\r\n" .
"            console.error('Completion error:', e);\r\n" .
"            completeBtn.disabled = false;\r\n" .
"            completeBtn.textContent = 'Mark Lesson as Completed';\r\n" .
"        }\r\n" .
"    }\r\n" .
"\r\n" .
"    if (completeBtn) {\r\n" .
"        completeBtn.addEventListener('click', completeLesson);\r\n" .
"    }\r\n" .
"});\r\n";

if (strpos($content, "\r\n") === false) {
    $js = str_replace("\r\n", "\n", $js);
}

$content .= $js;
file_put_contents($file, $content);
echo "Successfully appended LMS JS\n";
