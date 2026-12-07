/**
 * CNM Lesson Player — Checkpoint MCQ Attempts, Attempt #1 Freeze, Worked Solutions, REINFORCE Loop & 3-Dot Stepper Module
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
    var LP = window.CNMLessonPlayer;
    if (!LP || !LP.playerWrapper) return;
    var CFG = window.CNM_LESSON_PLAYER_CONFIG || LP.config || {};
    var playerWrapper = LP.playerWrapper;
    var video = LP.video;
    var lessonId = LP.lessonId;
    var studentId = LP.studentId;
    var restNonce = LP.restNonce;
    var seekVideoClamped = LP.seekVideoClamped;
    var applyPlaybackSpeed = LP.applyPlaybackSpeed;
    var restoreFocusToPlaybackControl = LP.restoreFocusToPlaybackControl;

    // ------------------------------------------------------------------
    // Checkpoint Diagnostic Interaction
    // ------------------------------------------------------------------
    var chkForm = document.getElementById('cnm-checkpoint-quiz-form');
    var btnSaveChk = document.getElementById('cnm-btn-save-checkpoint-progress');
    var btnSubmitChk = document.getElementById('cnm-btn-submit-checkpoint');
    var btnRetryChk = document.getElementById('cnm-btn-retry-checkpoint-submit');
    var btnPracticeAgainChk = document.getElementById('cnm-btn-practice-again-checkpoint');
    var chkSaveStatus = document.getElementById('cnm-checkpoint-save-status');
    var chkErrorBox = document.getElementById('cnm-checkpoint-error-box');
    var chkSuccessBox = document.getElementById('cnm-checkpoint-success-box');
    var chkInteractivePanel = document.getElementById('cnm-checkpoint-interactive-panel');
    var chkResultsPanel = document.getElementById('cnm-checkpoint-results-panel');

    var chkIdEl = document.getElementById('cnm-chk-quiz-checkpoint-id');
    var chkId = chkIdEl ? parseInt(chkIdEl.value, 10) : 0;
    var chkAttemptNumEl = document.getElementById('cnm-chk-quiz-attempt-number');
    var chkAttemptNumber = chkAttemptNumEl ? parseInt(chkAttemptNumEl.value, 10) : 1;
    var chkCompletedActionIdEl = document.getElementById('cnm-chk-completed-action-id');
    var chkCompletedActionId = chkCompletedActionIdEl ? (chkCompletedActionIdEl.value || '') : '';
    var chkDraftKey = 'cnm-chk-draft:' + studentId + ':' + chkId + ':' + chkAttemptNumber;

    // Restore draft answers on page load
    try {
        var rawChkDraft = localStorage.getItem(chkDraftKey);
        if (rawChkDraft) {
            var draftObj = JSON.parse(rawChkDraft);
            if (draftObj && typeof draftObj === 'object') {
                Object.keys(draftObj).forEach(function(qId) {
                    var val = draftObj[qId];
                    var rad = document.querySelector('input[name="checkpoint_q_' + qId + '"][value="' + val + '"]');
                    if (rad && !rad.checked) {
                        rad.checked = true;
                        var questionBox = rad.closest('.cnm-quiz-question-box');
                        if (questionBox) {
                            questionBox.querySelectorAll('.answer').forEach(function(lbl) { lbl.classList.remove('selected'); });
                            var parentLbl = rad.closest('.answer');
                            if (parentLbl) parentLbl.classList.add('selected');
                        }
                    }
                });
            }
        }
    } catch(e) {}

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
            // Auto-persist draft to localStorage
            try {
                var curAnswers = gatherAnswers();
                localStorage.setItem(chkDraftKey, JSON.stringify(curAnswers));
            } catch(e) {}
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

    var CHK_SUBMIT_PENDING_KEY = 'cnm-chk-submit-pending:' + studentId + ':' + chkId;
    var pendingChkSubmit = null;
    try {
        var rawChkPending = localStorage.getItem(CHK_SUBMIT_PENDING_KEY) || sessionStorage.getItem(CHK_SUBMIT_PENDING_KEY);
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

    function clearPendingChkSubmit() {
        pendingChkSubmit = null;
        try {
            localStorage.removeItem(CHK_SUBMIT_PENDING_KEY);
            sessionStorage.removeItem(CHK_SUBMIT_PENDING_KEY);
        } catch (e) {}
    }

    // Reconcile pending checkpoint submission on page load (handles reload after lost response OR reload after failed request)
    if (pendingChkSubmit) {
        if (chkResultsPanel && chkResultsPanel.style.display !== 'none' && (!chkCompletedActionId || chkCompletedActionId === pendingChkSubmit.actionId)) {
            var recoveredId = pendingChkSubmit.actionId;
            var recoveredAtt = pendingChkSubmit.attemptNumber || chkAttemptNumber;
            window.__cnmRecoveredCheckpointSubmit = {
                action_id: recoveredId,
                attempt_number: recoveredAtt,
                recovered: true
            };
            clearPendingChkSubmit();
            try { localStorage.removeItem(chkDraftKey); } catch (e) {}
            if (chkSuccessBox) {
                chkSuccessBox.textContent = '✓ Recovered completed checkpoint submission (' + recoveredId + ') without duplicate records.';
                chkSuccessBox.style.display = 'block';
            }
        } else if (chkInteractivePanel && chkInteractivePanel.style.display !== 'none') {
            setQuizInputsLockedForSubmit(true, pendingChkSubmit.answers);
            if (chkErrorBox) {
                chkErrorBox.textContent = 'Unresolved checkpoint submission preserved (' + pendingChkSubmit.actionId + '). Preserving retry identity and answers.';
                chkErrorBox.style.display = 'block';
            }
            if (btnSubmitChk) btnSubmitChk.style.display = 'none';
            if (btnRetryChk) {
                btnRetryChk.style.display = 'inline-block';
                btnRetryChk.onclick = submitCheckpointEval;
            }
        }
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
            try {
                localStorage.setItem(CHK_SUBMIT_PENDING_KEY, JSON.stringify(pendingChkSubmit));
                sessionStorage.setItem(CHK_SUBMIT_PENDING_KEY, JSON.stringify(pendingChkSubmit));
            } catch (e) {}
        }
        var submitActionId = pendingChkSubmit.actionId;
        var answers = pendingChkSubmit.answers;
        var submitAttemptNum = pendingChkSubmit.attemptNumber || chkAttemptNumber;
        setQuizInputsLockedForSubmit(true, answers);

        var fetchPromise;
        if (window.__cnmSimulateCheckpointFailOnce) {
            window.__cnmSimulateCheckpointFailOnce = false;
            fetchPromise = Promise.reject(new Error('Simulated failed checkpoint request before commit'));
        } else {
            fetchPromise = fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/submit', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    action_id: submitActionId,
                    answers: answers,
                    attempt_number: submitAttemptNum,
                    student_id: studentId
                })
            });
        }

        fetchPromise
        .then(function(res) {
            return res.text().then(function(t) {
                var json = null;
                try { json = JSON.parse(t); } catch (e) { json = null; }
                return { ok: res.ok, status: res.status, data: json, raw: t };
            });
        })
        .then(function(resp) {
            if (window.__cnmSimulateCheckpointLostResponseOnce) {
                window.__cnmSimulateCheckpointLostResponseOnce = false;
                throw new Error('Simulated lost checkpoint response after server commit');
            }
            var data = resp.data || {};
            if (resp.ok && data.success && (data.evaluation || data.score_percentage !== undefined)) {
                var evalData = data.evaluation || data;
                window.__cnmLastCheckpointSubmit = {
                    action_id: submitActionId,
                    attempt_number: submitAttemptNum,
                    evaluation: evalData
                };
                clearPendingChkSubmit();
                setQuizInputsLockedForSubmit(false, null);
                if (chkInteractivePanel) chkInteractivePanel.style.display = 'none';
                if (chkResultsPanel) chkResultsPanel.style.display = 'block';
                if (chkCompletedActionIdEl) chkCompletedActionIdEl.value = submitActionId;

                var statusBadgeEl = document.getElementById('cnm-checkpoint-status-badge');
                if (statusBadgeEl) {
                    statusBadgeEl.textContent = 'Completed';
                    statusBadgeEl.classList.add('gold');
                }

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

                var masteryCelebEl = document.getElementById('cnm-checkpoint-mastery-celebration');
                if (masteryCelebEl) {
                    if (isPass) {
                        var celebHead = document.getElementById('cnm-checkpoint-celebration-heading');
                        if (celebHead) {
                            celebHead.textContent = (submitAttemptNum === 1)
                                ? '✦ Independent First-Attempt Mastery Unlocked!'
                                : '✓ Checkpoint Passed — Ready to Lock It In!';
                        }
                        masteryCelebEl.style.display = 'flex';
                        masteryCelebEl.classList.remove('is-celebrating');
                        void masteryCelebEl.offsetWidth;
                        masteryCelebEl.classList.add('is-celebrating');
                    } else {
                        masteryCelebEl.style.display = 'none';
                        masteryCelebEl.classList.remove('is-celebrating');
                    }
                }

                var rowFirst = document.getElementById('cnm-next-step-first-attempt-row');
                var rowLater = document.getElementById('cnm-next-step-later-practice-row');
                if (submitAttemptNum === 1 && rowFirst) {
                    var passText = isPass ? 'Passed' : 'Needs review';
                    rowFirst.setAttribute('data-first-attempt-state', isPass ? 'passed' : 'needs_review');
                    var txtEl = rowFirst.querySelector('.cnm-evidence-text');
                    if (txtEl) {
                        txtEl.textContent = 'First-attempt check: ' + evalData.correct_count + ' of ' + evalData.total_questions + ' correct (' + Math.round(evalData.score_percentage) + '% · ' + passText + ')';
                    }
                } else if (submitAttemptNum > 1 && rowLater) {
                    var retryCount = submitAttemptNum - 1;
                    rowLater.setAttribute('data-later-practice-retries', String(retryCount));
                    var txtLaterEl = rowLater.querySelector('.cnm-evidence-text');
                    if (txtLaterEl) {
                        txtLaterEl.textContent = 'Practice after feedback: ' + retryCount + ' retry (' + evalData.correct_count + ' of ' + evalData.total_questions + ')';
                    }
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
                        card.style.background = '#111A2B';
                        card.setAttribute('data-question-id', r.question_id || (idx + 1));
                        card.style.borderLeft = '3px solid ' + (r.is_correct ? 'var(--green)' : 'var(--gold)');
                        var currentAttemptId = (evalData.attempt && evalData.attempt.id) ? evalData.attempt.id : (typeof chkAttemptId !== 'undefined' ? chkAttemptId : 0);
                        var mistakeRevisionBtn = '';
                        if (!r.is_correct) {
                            mistakeRevisionBtn = '<div style="margin-top:12px;">' +
                                '<button type="button" class="btn sm cnm-btn-add-revision" data-question-id="' + (r.question_id || (idx + 1)) + '" data-attempt-id="' + currentAttemptId + '" data-checkpoint-id="' + chkId + '" style="min-height:44px; min-width:44px; font-size:12px; padding:8px 14px; background:rgba(245, 158, 11, 0.1); border:1px solid var(--gold); color:var(--gold);">' +
                                'Add to Revision Queue →' +
                                '</button>' +
                                '</div>';
                        }
                        var expTs = r.explanation_timestamp_seconds != null ? parseInt(r.explanation_timestamp_seconds, 10) : (r.video_timestamp_seconds != null ? parseInt(r.video_timestamp_seconds, 10) : null);
                        if (expTs == null && r.explanation) {
                            var tm = r.explanation.match(/(?:\[|\bat\s+|\(@\s*|\()(\d{1,2}):(\d{2})(?:\]|\))?/i);
                            if (tm) { expTs = parseInt(tm[1], 10) * 60 + parseInt(tm[2], 10); }
                        }
                        var returnBtn = '';
                        if (expTs != null && !isNaN(expTs) && expTs >= 0) {
                            var min = Math.floor(expTs / 60);
                            var sec = expTs % 60;
                            var timeStr = (min < 10 ? '0' : '') + min + ':' + (sec < 10 ? '0' : '') + sec;
                            returnBtn = '<div style="margin-top:8px;">' +
                                '<button type="button" class="btn sm cnm-btn-return-explanation" data-timestamp="' + expTs + '" style="min-height:44px; min-width:44px; font-size:12px; padding:8px 14px; background:rgba(59, 130, 246, 0.12); border:1px solid #3b82f6; color:#60a5fa; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">' +
                                '<span>▶</span> Return to explanation (' + timeStr + ') →' +
                                '</button></div>';
                        }
                        card.innerHTML = '<div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:8px;">' +
                            '<strong>Question #' + (idx + 1) + '</strong>' +
                            '<span class="tag ' + (r.is_correct ? '' : 'gold') + '">' + (r.is_correct ? 'Correct' : 'Incorrect') + '</span>' +
                            '</div>' +
                            '<div data-no-i18n="1" style="font-size:13px; margin-bottom:8px;">' + (r.question_text || r.prompt || '') + '</div>' +
                            '<div class="mini">Your answer: <strong style="color:var(--text);">' + (r.student_answer || r.user_choice || '—') + '</strong> · Correct: <strong style="color:var(--gold);">' + (r.correct_answer || r.correct_choice || '') + '</strong></div>' +
                            (r.explanation ? '<div class="feedback" data-no-i18n="1" style="margin-top:10px; font-size:12px;">' + r.explanation + '</div>' : '') +
                            (returnBtn || '') +
                            mistakeRevisionBtn;
                        listEl.appendChild(card);
                    });
                    if (typeof window.cnmRenderMath === 'function') {
                        window.cnmRenderMath(listEl);
                    }
                }
                try {
                    localStorage.removeItem(chkDraftKey);
                } catch(e) {}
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
                chkErrorBox.textContent = 'Network or submission error: ' + err.message + '. Preserving retry identity (' + submitActionId + ') and answers.';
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

    if (btnPracticeAgainChk) {
        btnPracticeAgainChk.addEventListener('click', function() {
            btnPracticeAgainChk.disabled = true;
            btnPracticeAgainChk.textContent = 'Starting practice retry...';
            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/retake', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ student_id: studentId })
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
                if (data && data.success && data.attempt) {
                    chkAttemptNumber = parseInt(data.attempt.attempt_number, 10) || (chkAttemptNumber + 1);
                    if (chkAttemptNumEl) chkAttemptNumEl.value = String(chkAttemptNumber);
                    chkDraftKey = 'cnm-chk-draft:' + studentId + ':' + chkId + ':' + chkAttemptNumber;
                    clearPendingChkSubmit();
                    document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
                        inp.checked = false;
                        inp.disabled = false;
                        var lbl = inp.closest('.answer');
                        if (lbl) lbl.classList.remove('selected');
                    });
                    if (chkResultsPanel) chkResultsPanel.style.display = 'none';
                    if (chkInteractivePanel) chkInteractivePanel.style.display = 'block';
                    if (btnSubmitChk) {
                        btnSubmitChk.style.display = 'inline-block';
                        btnSubmitChk.disabled = false;
                        btnSubmitChk.textContent = 'Submit Practice Retry →';
                    }
                    var statusBadgeEl = document.getElementById('cnm-checkpoint-status-badge');
                    if (statusBadgeEl) {
                        statusBadgeEl.textContent = 'Practice Retry #' + chkAttemptNumber;
                        statusBadgeEl.classList.remove('gold');
                    }
                }
            })
            .catch(function() {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
            });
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
                if (window.CNMUI) window.CNMUI.toast('Failed to add to revision queue: ' + (data.message || data.error || 'Please try again.'), 'error');
            }
        })
        .catch(function(err) {
            btn.disabled = false;
            btn.textContent = originalText;
            if (window.CNMUI) window.CNMUI.toast('Network error adding to revision queue: ' + (err.message || 'Please try again.'), 'error');
        });
    });

    // Next Learning Action: "Check understanding" button
    var btnNextCheckUnderstanding = document.getElementById('cnm-btn-next-check-understanding');
    if (btnNextCheckUnderstanding) {
        btnNextCheckUnderstanding.addEventListener('click', function() {
            var chkTab = document.getElementById('tab-checkpoint');
            if (chkTab) chkTab.click();
            var chkPane = document.getElementById('pane-checkpoint');
            if (chkPane) chkPane.scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    }

    // Checkpoint: "Practice again (recorded separately)" button
    var btnPracticeAgainChk = document.getElementById('cnm-btn-practice-again-checkpoint');
    if (btnPracticeAgainChk && chkId > 0) {
        btnPracticeAgainChk.addEventListener('click', function() {
            btnPracticeAgainChk.disabled = true;
            btnPracticeAgainChk.textContent = 'Starting practice retry...';
            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/retake', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ student_id: studentId })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
                var nextAttemptNum = (d && d.attempt_number) ? parseInt(d.attempt_number, 10) : (chkAttemptNumber + 1);
                chkAttemptNumber = nextAttemptNum;
                if (chkAttemptNumEl) chkAttemptNumEl.value = String(chkAttemptNumber);
                CHK_SUBMIT_PENDING_KEY = 'cnm-chk-submit-pending:' + studentId + ':' + chkId + ':' + chkAttemptNumber;
                clearPendingChkSubmit();
                document.querySelectorAll('.cnm-quiz-choice-input').forEach(function(inp) {
                    inp.checked = false;
                    inp.disabled = false;
                    var lbl = inp.closest('.answer');
                    if (lbl) lbl.classList.remove('selected');
                });
                if (chkResultsPanel) chkResultsPanel.style.display = 'none';
                if (chkInteractivePanel) chkInteractivePanel.style.display = 'block';
                if (btnSubmitChk) {
                    btnSubmitChk.disabled = false;
                    btnSubmitChk.style.display = 'inline-block';
                    btnSubmitChk.textContent = 'Submit Practice Retry →';
                }
            })
            .catch(function() {
                btnPracticeAgainChk.disabled = false;
                btnPracticeAgainChk.textContent = '↻ Practice again (recorded separately)';
            });
        });
    }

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
            allocate_retry_on_completed: true,
            attempt_number: chkAttemptNumber, student_id: studentId,
            action_id: pending.id
        }).then(function(r) {
            var d = r.data || {};
            if (d.success) {
                if (d.attempt_number) {
                    chkAttemptNumber = d.attempt_number;
                }
                practiceClearPending(kind, qid);
                practiceHideError(ctrl);
                var box = ctrl.querySelector(kind === 'hint' ? '.cnm-practice-hint' : '.cnm-practice-solution');
                box.querySelector(kind === 'hint' ? '.cnm-practice-hint-text' : '.cnm-practice-solution-text').textContent = (kind === 'hint' ? d.hint : d.solution) || '';
                box.style.display = 'block';
                if (typeof window.cnmRenderMath === 'function') {
                    window.cnmRenderMath(box);
                }
                ctrl.setAttribute(kind === 'hint' ? 'data-hint-seen' : 'data-solution-seen', '1');
                renderPracticeStatus(ctrl);
                if (kind === 'solution') {
                    var entryRevealBtn = document.getElementById('cnm-btn-solution-entry-reveal');
                    if (entryRevealBtn) {
                        entryRevealBtn.disabled = true;
                        entryRevealBtn.textContent = 'Worked solution revealed';
                    }
                    var entryBanner = document.getElementById('cnm-reinforce-solution-entry-banner');
                    if (entryBanner) {
                        var confMsg = document.getElementById('cnm-solution-revealed-confirmation');
                        if (!confMsg) {
                            confMsg = document.createElement('div');
                            confMsg.id = 'cnm-solution-revealed-confirmation';
                            confMsg.className = 'mini';
                            confMsg.style.marginTop = '10px';
                            confMsg.style.padding = '8px 12px';
                            confMsg.style.background = 'rgba(16, 185, 129, 0.12)';
                            confMsg.style.border = '1px solid rgba(16, 185, 129, 0.35)';
                            confMsg.style.borderRadius = '8px';
                            confMsg.style.color = '#34D399';
                            entryBanner.appendChild(confMsg);
                        }
                        if (d.preserved_first_attempt_independent) {
                            var fa = (typeof practiceBoot !== 'undefined' && practiceBoot && practiceBoot.first_attempt_summary) ? practiceBoot.first_attempt_summary : null;
                            if (fa && fa.total_questions > 0) {
                                confMsg.textContent = 'Solution viewed. Your earlier independent first attempt (' + (fa.independently_solved || 0) + ' of ' + fa.total_questions + ' solved independently) remains preserved as evidence.';
                            } else {
                                confMsg.textContent = 'Solution viewed. Your earlier independent first attempt remains preserved as evidence.';
                            }
                        } else {
                            confMsg.textContent = 'Solution viewed. Recorded separately as solution viewed — this question will not count as independently solved.';
                        }
                    }
                }
            } else if (d.error === 'attempt_first') {
                if (kind === 'solution') {
                    var entryBtnGate = document.getElementById('cnm-btn-solution-entry-reveal');
                    if (entryBtnGate && entryBtnGate.textContent !== 'Worked solution revealed') {
                        entryBtnGate.disabled = false;
                    }
                }
                practiceClearPending(kind, qid);
                gate.setAttribute('data-kind', kind);
                gate.style.display = 'block';
            } else {
                if (kind === 'solution') {
                    var entryBtnErr = document.getElementById('cnm-btn-solution-entry-reveal');
                    if (entryBtnErr && entryBtnErr.textContent !== 'Worked solution revealed') {
                        entryBtnErr.disabled = false;
                    }
                }
                if (r.status >= 400 && r.status < 500) practiceClearPending(kind, qid);
                practiceShowError(ctrl, d.message || 'Could not reveal this. Nothing was recorded.', retry);
            }
        }).catch(function() {
            if (kind === 'solution') {
                var entryBtnCatch = document.getElementById('cnm-btn-solution-entry-reveal');
                if (entryBtnCatch && entryBtnCatch.textContent !== 'Worked solution revealed') {
                    entryBtnCatch.disabled = false;
                }
            }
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

        if (practiceBoot && practiceBoot.firstAttemptSummary && ((summary.attempt_number || 0) > 1 || (chkAttemptNumber > 1))) {
            var pres = document.createElement('div');
            pres.id = 'cnm-practice-first-attempt-preserved';
            pres.className = 'mini';
            pres.style.marginTop = '6px';
            pres.style.padding = '6px 10px';
            pres.style.background = 'rgba(59, 130, 246, 0.12)';
            pres.style.border = '1px solid rgba(96, 165, 250, 0.35)';
            pres.style.borderRadius = '6px';
            pres.style.color = '#93C5FD';
            var firstSol = practiceBoot.firstAttemptSummary.independently_solved || 0;
            var firstTot = practiceBoot.firstAttemptSummary.total_questions || 0;
            pres.textContent = 'Preserved Attempt #1 evidence: ' + firstSol + ' of ' + firstTot + ' solved independently · Latest attempt (#' + (summary.attempt_number || chkAttemptNumber) + ') recorded separately.';
            box.appendChild(pres);
        }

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
            q.setAttribute('data-no-i18n', '1');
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
                    var s2 = document.createElement('span'); s2.setAttribute('data-no-i18n', '1'); s2.textContent = ch.text;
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
        if (typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(host);
        }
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

    // Register practiceReveal on shared player bridge for Solution handoff button in tabs module
    LP.practiceReveal = practiceReveal;

    // Phase A Wave 1 & 2: 3-Dot Lesson Finish Bar, PEE Starter Chips & Low-Score Decompression Card
    (function() {
        function markStepDone(stepId) {
            var el = document.getElementById(stepId);
            if (!el || el.classList.contains("is-done")) return;
            el.classList.add("is-done");
            var dot = el.querySelector(".cnm-finish-dot");
            if (dot) { dot.textContent = "\u2713"; }
        }

        ["tab-visuals", "tab-formula-chart"].forEach(function(tid) {
            var tBtn = document.getElementById(tid);
            if (tBtn) {
                tBtn.addEventListener("click", function() { markStepDone("cnmFinishStepVisuals"); });
            }
        });

        var peeChipsWrap = document.getElementById("cnmPeeStarterChips");
        var explainTextarea = document.getElementById("cnm-student-explain-text");
        if (peeChipsWrap && explainTextarea) {
            peeChipsWrap.addEventListener("click", function(e) {
                var chip = e.target && e.target.closest ? e.target.closest(".cnm-starter-chip") : null;
                if (!chip || explainTextarea.disabled) return;
                var starter = chip.getAttribute("data-pee-starter") || "";
                if (!starter) return;
                var cur = explainTextarea.value.trim();
                explainTextarea.value = cur ? (cur + " " + starter) : (starter + " ");
                explainTextarea.focus();
                explainTextarea.dispatchEvent(new Event("input", { bubbles: true }));
            });
        }

        var resultsPanel = document.getElementById("cnm-checkpoint-results-panel");
        var scoreSpan = document.getElementById("cnm-result-score-percent");
        var decompHost = document.getElementById("cnmConceptCheckDecompressionHost");

        function syncCheckpointDecompression() {
            if (!resultsPanel) return;
            var isVisible = resultsPanel.style.display !== "none";
            if (isVisible) { markStepDone("cnmFinishStepCheck"); }
            if (!decompHost || !scoreSpan) return;
            while (decompHost.firstChild) { decompHost.removeChild(decompHost.firstChild); }
            if (!isVisible) return;
            var scoreVal = parseFloat(scoreSpan.textContent || "0");
            if (isNaN(scoreVal) || scoreVal >= 50) return;

            var card = document.createElement("section");
            card.id = "cnmConceptCheckDecompressionCard";
            card.className = "cnm-low-score-decompression";
            card.setAttribute("role", "status");

            var h3 = document.createElement("h3");
            h3.className = "cnm-low-score-decompression__title";
            h3.textContent = "You finished the concept check \u2014 and uncovered fixable gaps worth locking in.";
            card.appendChild(h3);

            var p = document.createElement("p");
            p.className = "cnm-low-score-decompression__copy";
            p.textContent = "A tough first attempt is simply clear diagnostic feedback. Pick one calm next step below:";
            card.appendChild(p);

            var actions = document.createElement("div");
            actions.className = "cnm-low-score-decompression__actions";

            var reviewBtn = document.createElement("button");
            reviewBtn.type = "button";
            reviewBtn.className = "btn primary";
            reviewBtn.style.minHeight = "44px";
            reviewBtn.textContent = "Review 1 Missed Question";
            reviewBtn.addEventListener("click", function() {
                var listEl = document.getElementById("cnm-checkpoint-results-list");
                if (listEl && typeof listEl.scrollIntoView === "function") {
                    listEl.scrollIntoView({ behavior: "smooth", block: "start" });
                }
            });
            actions.appendChild(reviewBtn);

            var resetLink = document.createElement("a");
            resetLink.className = "btn";
            resetLink.style.minHeight = "44px";
            resetLink.style.display = "inline-flex";
            resetLink.style.alignItems = "center";
            resetLink.href = decompHost.getAttribute("data-reset-url") || "/dashboard/rewire/reset";
            resetLink.textContent = "Take a 60-Second Reset First";
            actions.appendChild(resetLink);

            card.appendChild(actions);
            decompHost.appendChild(card);
        }

        if (resultsPanel && typeof MutationObserver === "function") {
            var chkObs = new MutationObserver(syncCheckpointDecompression);
            chkObs.observe(resultsPanel, { attributes: true, attributeFilter: ["style"] });
            if (scoreSpan) { chkObs.observe(scoreSpan, { childList: true, characterData: true, subtree: true }); }
        }
        var celebratedSubmit = (resultsPanel && resultsPanel.style.display !== "none");
        function maybeCelebrateCheckpointSubmit() {
            if (!resultsPanel) return;
            var vis = resultsPanel.style.display !== "none";
            if (vis && !celebratedSubmit) {
                celebratedSubmit = true;
                if (typeof window.cnmCelebrateWin === "function") {
                    window.cnmCelebrateWin({ title: "Checkpoint completed \u2713", subtext: "Checkpoint completed.", tone: "emerald" });
                }
            }
        }
        if (resultsPanel && typeof MutationObserver === "function") {
            new MutationObserver(maybeCelebrateCheckpointSubmit).observe(resultsPanel, { attributes: true, attributeFilter: ["style"] });
        }

        // Optional Practice Pace Pacer & Calm Untimed Mode toggle
        var pacerEl = document.getElementById("cnmPracticePacePacer");
        var elapsedEl = document.getElementById("cnmPracticeElapsedSec");
        var paceReadout = document.getElementById("cnmPracticePaceReadout");
        var calmBtn = document.getElementById("cnmToggleCalmPaceBtn");
        var comboCountEl = document.getElementById("cnmPracticeComboCount");
        if (pacerEl && elapsedEl && calmBtn) {
            var calmMode = false;
            if (window.CNM_STUDENT_PREFS && window.CNM_STUDENT_PREFS.prefs && window.CNM_STUDENT_PREFS.prefs.tools && window.CNM_STUDENT_PREFS.prefs.tools.calm_timers) {
                calmMode = true;
                calmBtn.setAttribute("aria-pressed", "true");
                calmBtn.textContent = "Show Pace Pacer";
                if (paceReadout) { paceReadout.style.visibility = "hidden"; }
            }
            var qSecs = 0;
            var combo = 0;
            var pacerTimer = setInterval(function() {
                var pane = document.getElementById("pane-checkpoint");
                if (calmMode || !pane || pane.style.display === "none") return;
                qSecs++;
                elapsedEl.textContent = String(qSecs) + "s";
            }, 1000);
            window.addEventListener("pagehide", function() { clearInterval(pacerTimer); });
            calmBtn.addEventListener("click", function() {
                calmMode = !calmMode;
                calmBtn.setAttribute("aria-pressed", calmMode ? "true" : "false");
                calmBtn.textContent = calmMode ? "Show Pace Pacer" : "Calm Untimed Mode";
                if (paceReadout) { paceReadout.style.visibility = calmMode ? "hidden" : "visible"; }
            });
            window.addEventListener("cnm:prefs-changed", function(ev) {
                var p = ev.detail && ev.detail.prefs ? ev.detail.prefs : null;
                if (!p) return;
                if (p.tools && typeof p.tools.playback_speed !== "undefined") {
                    applyPlaybackSpeed(p.tools.playback_speed, false, "");
                }
                if (p.tools && typeof p.tools.calm_timers !== "undefined" && calmBtn && paceReadout) {
                    calmMode = !!p.tools.calm_timers;
                    calmBtn.setAttribute("aria-pressed", calmMode ? "true" : "false");
                    calmBtn.textContent = calmMode ? "Show Pace Pacer" : "Calm Untimed Mode";
                    paceReadout.style.visibility = calmMode ? "hidden" : "visible";
                }
            });
            var chkPane = document.getElementById("pane-checkpoint");
            if (chkPane) {
                chkPane.addEventListener("change", function(e) {
                    if (e.target && e.target.type === "radio") {
                        qSecs = 0;
                        elapsedEl.textContent = "0s";
                        combo++;
                        if (comboCountEl) { comboCountEl.textContent = String(combo); }
                    }
                });
            }
        }

        syncCheckpointDecompression();
    })();

    });
})();
