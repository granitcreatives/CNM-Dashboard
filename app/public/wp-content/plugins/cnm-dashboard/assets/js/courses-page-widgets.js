/**
 * CNM Courses Page Widgets (Concept Doubts & Course Outline Add-to-Plan)
 */
(function () {
    'use strict';

    function parseJsonIsland(id) {
        var el = document.getElementById(id);
        if (!el) return null;
        try {
            return JSON.parse(el.textContent || '{}');
        } catch (err) {
            return null;
        }
    }

    function initConceptDoubts() {
        var boot = parseJsonIsland('cnmCourseDoubtsBoot');
        if (!boot) return;

        var REST_NONCE = boot.nonce || '';
        var SITE_URL = boot.siteUrl || '';

        document.addEventListener('click', function (e) {
            var toggleBtn = e.target.closest('[data-thread-toggle]');
            if (toggleBtn) {
                var doubtId = toggleBtn.getAttribute('data-thread-toggle');
                var pane = document.getElementById('cnm-thread-' + doubtId);
                if (pane) {
                    var isHidden = (pane.style.display === 'none' || pane.style.display === '');
                    pane.style.display = isHidden ? 'block' : 'none';
                }
            }
        });

        var openBtn = document.getElementById('cnmBtnOpenConceptDoubt');
        var modal = document.getElementById('cnmConceptDoubtModal');
        var closeBtn = document.getElementById('cnmBtnCloseConceptModal');
        var cancelBtn = document.getElementById('cnmBtnCancelConceptModal');
        var form = document.getElementById('cnmConceptDoubtForm');
        var statusEl = document.getElementById('cnmModalStatusNotice');

        function openModal() {
            if (!modal) return;
            modal.hidden = false;
            modal.style.display = 'flex';
            var titleInp = document.getElementById('cnmDoubtTitleInput');
            if (titleInp) titleInp.focus();
        }

        function closeModal() {
            if (!modal) return;
            modal.hidden = true;
            modal.style.display = 'none';
            if (statusEl) {
                statusEl.style.display = 'none';
                statusEl.textContent = '';
            }
        }

        if (openBtn) openBtn.addEventListener('click', openModal);
        if (closeBtn) closeBtn.addEventListener('click', closeModal);
        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }

        if (form) {
            form.addEventListener('submit', function (e) {
                e.preventDefault();
                var select = document.getElementById('cnmDoubtLessonSelect');
                var opt = select ? select.options[select.selectedIndex] : null;
                var lessonId = select ? parseInt(select.value, 10) : 1;
                var courseId = opt ? parseInt(opt.getAttribute('data-course-id') || '1', 10) : 1;
                var title = (document.getElementById('cnmDoubtTitleInput').value || '').trim();
                var content = (document.getElementById('cnmDoubtContentInput').value || '').trim();

                if (!title || !content) {
                    if (window.CNMUI) window.CNMUI.toast('Please enter both a summary title and detailed question.', 'warning');
                    return;
                }

                var subBtn = document.getElementById('cnmBtnSubmitConceptDoubt');
                if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Submitting...'; }

                var actionId = 'act_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
                var payload = {
                    course_id: courseId,
                    lesson_id: lessonId,
                    title: title,
                    content: content,
                    action_id: actionId,
                    doubt_type: 'conceptual',
                    reference_type: 'general'
                };

                fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': REST_NONCE
                    },
                    body: JSON.stringify(payload)
                })
                .then(function (res) { return res.json(); })
                .then(function (data) {
                    if (data.success || data.doubt_id) {
                        if (typeof window.cnmCelebrateWin === 'function') {
                            window.cnmCelebrateWin({
                                title: 'Concept Doubt Logged ✓',
                                subtext: 'Faculty mentor will review and provide a structured explanation.',
                                tone: 'gold'
                            });
                        }
                        closeModal();
                        window.location.reload();
                    } else {
                        if (window.CNMUI) window.CNMUI.toast(data.error || data.message || 'Failed to submit doubt.', 'error');
                        if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Concept Doubt →'; }
                    }
                })
                .catch(function () {
                    if (window.CNMUI) window.CNMUI.toast('Network error submitting doubt.', 'error');
                    if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Concept Doubt →'; }
                });
            });
        }

        document.addEventListener('submit', function (e) {
            var replyForm = e.target.closest('.cnm-doubt-reply-form');
            if (!replyForm) return;
            e.preventDefault();

            var doubtId = replyForm.getAttribute('data-doubt-id');
            var textarea = replyForm.querySelector('.cnm-reply-input');
            var text = (textarea ? textarea.value : '').trim();
            if (!text) return;

            var subBtn = replyForm.querySelector('button[type="submit"]');
            if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Posting...'; }

            var actionId = 'rep_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);

            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reply', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': REST_NONCE
                },
                body: JSON.stringify({ content: text, action_id: actionId })
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success || data.reply) {
                    var list = document.getElementById('cnm-replies-' + doubtId);
                    if (list) {
                        var card = document.createElement('div');
                        card.style.background = 'var(--cnm-surface-elevated, #0B111D)';
                        card.style.border = '1px solid var(--cnm-border-subtle, #1E2D42)';
                        card.style.borderRadius = '10px';
                        card.style.padding = '12px 14px';

                        var header = document.createElement('div');
                        header.style.display = 'flex';
                        header.style.justifyContent = 'space-between';
                        header.style.marginBottom = '6px';

                        var author = document.createElement('strong');
                        author.style.fontSize = '12px';
                        author.style.color = 'var(--cnm-text-muted, #94A3B8)';
                        author.textContent = 'You';

                        var time = document.createElement('span');
                        time.style.fontSize = '11px';
                        time.style.color = 'var(--cnm-text-subtle, #64748B)';
                        time.textContent = 'Just now';

                        header.appendChild(author);
                        header.appendChild(time);

                        var body = document.createElement('div');
                        body.style.fontSize = '13px';
                        body.style.color = 'var(--cnm-text-secondary, #CBD5E1)';
                        body.style.lineHeight = '1.5';
                        body.style.whiteSpace = 'pre-wrap';
                        body.setAttribute('data-no-i18n', '1');
                        body.textContent = text;

                        card.appendChild(header);
                        card.appendChild(body);
                        list.appendChild(card);
                        if (typeof window.cnmRenderMath === 'function') {
                            window.cnmRenderMath(card);
                        }
                    }
                    if (textarea) textarea.value = '';
                } else {
                    if (window.CNMUI) window.CNMUI.toast(data.error || 'Failed to post reply.', 'error');
                }
                if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
            })
            .catch(function () {
                if (window.CNMUI) window.CNMUI.toast('Network error.', 'error');
                if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
            });
        });

        document.addEventListener('click', function (e) {
            var resBtn = e.target.closest('.cnm-resolve-doubt-btn');
            if (resBtn) {
                var doubtId = resBtn.getAttribute('data-doubt-id');
                var actionId = 'res_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
                fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/resolve', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ action_id: actionId })
                }).then(function () { window.location.reload(); });
                return;
            }

            var reoBtn = e.target.closest('.cnm-reopen-doubt-btn');
            if (reoBtn) {
                var reoId = reoBtn.getAttribute('data-doubt-id');
                var reoAction = 'reo_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
                fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + reoId + '/reopen', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                    body: JSON.stringify({ action_id: reoAction })
                }).then(function () { window.location.reload(); });
            }
        });
    }

    function initCourseOutlineAddToPlan() {
        var outlineBoot = parseJsonIsland('cnmCourseOutlineBoot');
        var buttons = document.querySelectorAll('.cnm-add-to-plan-btn');
        if (!buttons.length) return;
        var plannerFallbackUrl = (outlineBoot && outlineBoot.plannerUrl) ? outlineBoot.plannerUrl : '/dashboard/refocus/weekly-planner';

        buttons.forEach(function (btn) {
            btn.addEventListener('click', async function (e) {
                e.preventDefault();
                e.stopPropagation();
                if (btn.disabled || btn.dataset.added === '1') return;
                var title = btn.getAttribute('data-task-title') || 'Study Session';
                var subject = btn.getAttribute('data-task-subject') || 'physics';
                var duration = Math.max(10, parseInt(btn.getAttribute('data-task-duration'), 10) || 30);
                var sourceId = btn.getAttribute('data-source-id') || '';
                var sourceUrl = btn.getAttribute('data-source-url') || '';
                var completionCriterion = btn.getAttribute('data-completion-criterion') || ('Complete ' + title);
                if (!btn.dataset.actionId) {
                    btn.dataset.actionId = 'plan_lesson_' + (sourceId || subject) + '_' + duration;
                }
                var actionId = btn.dataset.actionId;
                var originalText = btn.textContent;
                btn.disabled = true;
                btn.textContent = 'Adding...';

                var root = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root : '/wp-json/';
                var nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

                try {
                    var res = await fetch(root + 'cnm-dashboard/v1/plan/task/create', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-WP-Nonce': nonce
                        },
                        body: JSON.stringify({
                            title: title,
                            subject: subject,
                            duration: duration,
                            action_id: actionId,
                            source: 'lesson',
                            source_id: sourceId,
                            source_url: sourceUrl,
                            completion_criterion: completionCriterion
                        })
                    });
                    if (res.ok) {
                        btn.dataset.added = '1';
                        btn.textContent = '✓ Added to Plan';
                        btn.style.color = 'var(--cnm-success, #34d399)';
                        btn.style.borderColor = 'rgba(52, 211, 153, 0.4)';
                        btn.disabled = true;
                    } else {
                        btn.textContent = originalText;
                        btn.disabled = false;
                        window.location.href = plannerFallbackUrl + '?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                    }
                } catch (err) {
                    btn.textContent = originalText;
                    btn.disabled = false;
                    window.location.href = plannerFallbackUrl + '?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                }
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        initConceptDoubts();
        initCourseOutlineAddToPlan();
    });
})();
