/**
 * CNM Student <-> Mentor Direct Chat Thread UI
 */
(function () {
    'use strict';

    function init() {
        var root = document.getElementById('cnmMentorChatPanel');
        if (!root) return;

        var apiBase = root.getAttribute('data-api-base') || '/wp-json/cnm-dashboard/v1/courses/mentor-chat';
        var nonce = root.getAttribute('data-rest-nonce') || '';
        var threads = [];
        var activeThreadId = 0;

        var listEl = document.getElementById('cnmMentorThreadList');
        var messagesEl = document.getElementById('cnmMentorMessages');
        var activeTitleEl = document.getElementById('cnmMentorActiveTitle');
        var composerForm = document.getElementById('cnmMentorComposerForm');
        var messageInput = document.getElementById('cnmMentorMessageInput');
        var newThreadForm = document.getElementById('cnmMentorNewThreadForm');

        function escapeHtml(str) {
            var div = document.createElement('div');
            div.textContent = str == null ? '' : String(str);
            return div.innerHTML;
        }

        function toast(msg, type) {
            if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
                window.CNMUI.toast(msg, type || 'info');
            }
        }

        function req(url, options) {
            var opts = options || {};
            opts.credentials = 'same-origin';
            opts.headers = Object.assign({
                'Content-Type': 'application/json',
                'X-WP-Nonce': nonce
            }, opts.headers || {});
            return fetch(url, opts).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (d) {
                    if (!r.ok) throw new Error((d && (d.error || d.message)) || 'Request failed');
                    return d;
                });
            });
        }

        function renderThreads() {
            if (!listEl) return;
            if (threads.length === 0) {
                listEl.innerHTML = '<div class="cnm-learning-empty"><p>No mentor conversations yet. Start a thread to ask your mentor for study guidance.</p></div>';
                if (activeTitleEl) activeTitleEl.textContent = 'Select or start a mentor thread';
                if (messagesEl) messagesEl.innerHTML = '<div class="cnm-learning-empty"><p>Messages with your mentor will appear here.</p></div>';
                return;
            }
            if (!activeThreadId || !threads.some(function (t) { return Number(t.id) === Number(activeThreadId); })) {
                activeThreadId = Number(threads[0].id);
            }
            listEl.innerHTML = threads.map(function (t) {
                var active = Number(t.id) === Number(activeThreadId);
                return '<button type="button" class="cnm-mentor-thread-btn ' + (active ? 'is-active' : '') + '" data-thread-id="' + Number(t.id) + '">' +
                    '<strong data-no-i18n="1">' + escapeHtml(t.title || 'Mentor Thread') + '</strong>' +
                    '<div class="cnm-learning-kpi__meta">' + escapeHtml(t.subject_name || 'Mentorship') + ' &middot; ' + escapeHtml(t.status || 'open') + '</div>' +
                    '</button>';
            }).join('');

            var current = threads.find(function (t) { return Number(t.id) === Number(activeThreadId); });
            if (current) {
                if (activeTitleEl) activeTitleEl.textContent = current.title || 'Mentor Conversation';
                renderMessages(Array.isArray(current.messages) ? current.messages : []);
            }
        }

        function renderMessages(msgs) {
            if (!messagesEl) return;
            if (!msgs || msgs.length === 0) {
                messagesEl.innerHTML = '<div class="cnm-learning-empty"><p>Send a message to start chatting.</p></div>';
                return;
            }
            messagesEl.innerHTML = msgs.map(function (m) {
                var isStudent = m.author_role === 'student';
                return '<div class="cnm-mentor-bubble ' + (isStudent ? 'cnm-mentor-bubble--student' : 'cnm-mentor-bubble--staff') + '" data-no-i18n="1">' +
                    '<div class="cnm-learning-kpi__meta">' + (isStudent ? 'You' : 'Mentor') + ' &middot; ' + escapeHtml(m.created_at || '') + '</div>' +
                    '<div>' + escapeHtml(m.content || '') + '</div>' +
                    '</div>';
            }).join('');
            messagesEl.scrollTop = messagesEl.scrollHeight;
        }

        function loadThreads() {
            req(apiBase + '/threads', { method: 'GET' }).then(function (res) {
                threads = Array.isArray(res.threads) ? res.threads : [];
                renderThreads();
            }).catch(function () {
                if (listEl) listEl.innerHTML = '<div class="cnm-learning-empty"><p>Could not load mentor threads.</p></div>';
            });
        }

        if (listEl) {
            listEl.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-thread-id]');
                if (!btn) return;
                activeThreadId = Number(btn.getAttribute('data-thread-id')) || 0;
                renderThreads();
            });
        }

        if (newThreadForm) {
            newThreadForm.addEventListener('submit', function (e) {
                e.preventDefault();
                var fd = new FormData(newThreadForm);
                req(apiBase + '/threads', {
                    method: 'POST',
                    body: JSON.stringify({
                        title: fd.get('title'),
                        subject_name: fd.get('subject_name') || 'Mentorship',
                        message: fd.get('message'),
                        action_id: 'mchat_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7)
                    })
                }).then(function (res) {
                    if (res.thread) {
                        threads.unshift(res.thread);
                        activeThreadId = Number(res.thread.id);
                    }
                    newThreadForm.reset();
                    renderThreads();
                    toast('Mentor chat thread started.', 'success');
                }).catch(function (err) {
                    toast(err.message || 'Unable to create mentor thread.', 'error');
                });
            });
        }

        if (composerForm && messageInput) {
            composerForm.addEventListener('submit', function (e) {
                e.preventDefault();
                if (!activeThreadId) {
                    toast('Start or select a mentor thread first.', 'info');
                    return;
                }
                var text = messageInput.value.trim();
                if (!text) return;
                req(apiBase + '/threads/' + activeThreadId + '/messages', {
                    method: 'POST',
                    body: JSON.stringify({
                        message: text,
                        action_id: 'mmsg_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7)
                    })
                }).then(function (res) {
                    messageInput.value = '';
                    var target = threads.find(function (t) { return Number(t.id) === Number(activeThreadId); });
                    if (target && Array.isArray(res.messages)) {
                        target.messages = res.messages;
                    }
                    renderThreads();
                }).catch(function (err) {
                    toast(err.message || 'Could not send message.', 'error');
                });
            });
        }

        loadThreads();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
