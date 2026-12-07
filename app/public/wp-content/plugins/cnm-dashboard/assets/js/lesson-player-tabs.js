/**
 * CNM Lesson Player — Tabs, Notes, Concept Visuals, Formula Chart, Handbook, Predict & Explore, Doubts & Drawer Module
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
    var videoContainer = LP.videoContainer;
    var playBtn = LP.playBtn;
    var momentsList = LP.momentsList;
    var lessonId = LP.lessonId;
    var studentId = LP.studentId;
    var restNonce = LP.restNonce;
    var attachCnmVideoSource = LP.attachCnmVideoSource;
    var formatTime = LP.formatTime;
    var setStatus = LP.setStatus;
    var hasFiniteMediaDuration = LP.hasFiniteMediaDuration;
    var clampTimestampToDuration = LP.clampTimestampToDuration;
    var seekVideoClamped = LP.seekVideoClamped;
    var showVideoUnavailableState = LP.showVideoUnavailableState;
    var attachMomentChipEvents = LP.attachMomentChipEvents;
    var restoreFocusToPlaybackControl = LP.restoreFocusToPlaybackControl;

    // Tabs Navigation (Pause on Separate Reading/Viewing Surface; Never Reset Position)
    // ------------------------------------------------------------------
    var tabs = document.querySelectorAll('#cnm-lesson-tabs button');
    var panes = document.querySelectorAll('.cnm-tab-pane');
    var separateReadingTabs = { 'visuals': true, 'formula-chart': true, 'handbook': true, 'explore': true };

    function switchLessonTab(targetTabName, skipSupplementSync) {
        if (separateReadingTabs[targetTabName] && video && !video.paused) {
            // Pause playback when entering a separate viewing/reading surface without altering currentTime
            video.pause();
        }
        tabs.forEach(function(t) {
            var isMatch = (t.getAttribute('data-tab') === targetTabName);
            t.classList.toggle('active', isMatch);
            t.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        panes.forEach(function(p) {
            var isTargetPane = (p.id === 'pane-' + targetTabName);
            p.style.display = isTargetPane ? 'block' : 'none';
            if (isTargetPane && typeof window.cnmRenderMath === 'function') {
                try { window.cnmRenderMath(p); } catch (e) {}
            }
        });
        if (separateReadingTabs[targetTabName] && !skipSupplementSync && typeof refreshLessonSupplements === 'function') {
            refreshLessonSupplements(targetTabName, false);
        }
        if (targetTabName === 'handbook' && typeof restoreHandbookSectionContext === 'function') {
            restoreHandbookSectionContext();
        }

        var btnHandoffAttempt = document.getElementById('cnm-btn-handoff-attempt-problem');
        var btnHandoffSolution = document.getElementById('cnm-btn-handoff-solution-lesson');
        if (btnHandoffAttempt) {
            try {
                var u = new URL(btnHandoffAttempt.href, window.location.origin);
                u.searchParams.set('from_reconnect_tab', targetTabName);
                btnHandoffAttempt.href = u.pathname + u.search + u.hash;
            } catch(e) {}
        }
        if (btnHandoffSolution) {
            try {
                var u2 = new URL(btnHandoffSolution.href, window.location.origin);
                u2.searchParams.set('from_reconnect_tab', targetTabName);
                btnHandoffSolution.href = u2.pathname + u2.search + u2.hash;
            } catch(e) {}
        }
    }

    tabs.forEach(function(tab) {
        tab.addEventListener('click', function() {
            var target = tab.getAttribute('data-tab');
            switchLessonTab(target, false);
        });
    });

    try {
        var initParams = new URLSearchParams(window.location.search);
        var initTab = initParams.get('tab');
        var initEntry = initParams.get('practice_entry');
        if (initEntry === 'attempt' && document.getElementById('pane-checkpoint')) {
            switchLessonTab('checkpoint', false);
        } else if (initTab && document.getElementById('pane-' + initTab)) {
            switchLessonTab(initTab, false);
        }
    } catch(e) {}

    var btnRevisitExp = document.getElementById('cnm-btn-unavailable-revisit-explanation');
    if (btnRevisitExp) {
        btnRevisitExp.addEventListener('click', function() {
            var targetTab = document.getElementById('pane-video') ? 'video' : (document.getElementById('pane-key-idea') ? 'key-idea' : null);
            if (targetTab && typeof switchLessonTab === 'function') {
                switchLessonTab(targetTab, false);
            }
            if (videoContainer) {
                videoContainer.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
            if (video) {
                try {
                    video.currentTime = 0;
                    video.pause();
                } catch(e) {}
            }
        });
    }

    var btnSolTryFirst = document.getElementById('cnm-btn-solution-entry-try-first');
    if (btnSolTryFirst) {
        btnSolTryFirst.addEventListener('click', function() {
            if (typeof switchLessonTab === 'function') {
                switchLessonTab('checkpoint', false);
            }
            var chkPane = document.getElementById('pane-checkpoint');
            if (chkPane) {
                chkPane.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        });
    }

    var btnSolReveal = document.getElementById('cnm-btn-solution-entry-reveal');
    if (btnSolReveal) {
        btnSolReveal.addEventListener('click', function() {
            if (typeof switchLessonTab === 'function') {
                switchLessonTab('checkpoint', false);
            }
            var firstCtrl = document.querySelector('.cnm-practice-controls');
            if (firstCtrl && typeof LP.practiceReveal === 'function') {
                btnSolReveal.disabled = true;
                LP.practiceReveal(firstCtrl, 'solution', true);
            }
        });
    }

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

    // Register tab switcher on shared player bridge
    LP.switchLessonTab = switchLessonTab;

    // ------------------------------------------------------------------
    // Predict -> Explore -> Explain Controller
    // ------------------------------------------------------------------
    (function initExplorationModule() {
        var paneExplore = document.getElementById('pane-explore');
        if (!paneExplore) return;

        var lessonIdVal = parseInt(CFG.lessonId || lessonId || 0, 10);
        var nonce = restNonce || CFG.restNonce || '';
        var restBase = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonIdVal + '/exploration';

        var statusMsg = document.getElementById('cnm-explore-status-msg');
        var retryBar = document.getElementById('cnm-explore-retry-bar');
        var btnRetryExploreOp = document.getElementById('cnm-btn-retry-explore-op');
        var statusBadge = document.getElementById('cnm-explore-status-badge');
        var cardPredict = document.getElementById('cnm-card-predict');
        var cardExplore = document.getElementById('cnm-card-explore');
        var cardExplain = document.getElementById('cnm-card-explain');

        var btnLockPredict = document.getElementById('cnm-btn-lock-prediction');
        var rSlider = document.getElementById('cnm-explore-r-slider');
        var readoutR = document.getElementById('cnm-readout-r');
        var readoutCalc = document.getElementById('cnm-readout-calc');
        var readoutI = document.getElementById('cnm-readout-i');
        var btnStepDec = document.getElementById('cnm-btn-step-dec');
        var btnStepInc = document.getElementById('cnm-btn-step-inc');
        var btnPresetHalf = document.getElementById('cnm-btn-preset-half');
        var btnPresetOne = document.getElementById('cnm-btn-preset-one');
        var btnResetExplore = document.getElementById('cnm-btn-reset-explore');
        var btnGotoExplain = document.getElementById('cnm-btn-goto-explain');

        var svgM1 = document.getElementById('cnm-svg-m1');
        var svgM1Text = document.getElementById('cnm-svg-m1-text');
        var svgM2 = document.getElementById('cnm-svg-m2');
        var svgM2Text = document.getElementById('cnm-svg-m2-text');
        var svgDistLine = document.getElementById('cnm-svg-dist-line');
        var svgDistText = document.getElementById('cnm-svg-dist-text');

        var studentExplainText = document.getElementById('cnm-student-explain-text');
        var explainUnsavedDraftIndicator = document.getElementById('cnm-explain-unsaved-draft-indicator');
        var btnSubmitExplain = document.getElementById('cnm-btn-submit-explain');
        var keyPointsBox = document.getElementById('cnm-authored-key-points-box');
        var keyPointsList = document.getElementById('cnm-key-points-list');
        var comparisonChoicesList = document.getElementById('cnm-comparison-choices-list');
        var btnSaveReflection = document.getElementById('cnm-btn-save-reflection');
        var btnSkipReflection = document.getElementById('cnm-btn-skip-reflection');
        var btnReturnPlayback = document.getElementById('cnm-btn-explore-return-playback');

        var isPredictionLockedJs = !!(CFG.exploration && CFG.exploration.isPredictionLocked);
        var isExplainUnlockedJs = !!(CFG.exploration && CFG.exploration.isExplainUnlocked);
        var isKeyPointsRevealedJs = !!(CFG.exploration && CFG.exploration.isKeyPointsRevealed);
        var clientSeq = (CFG.exploration && parseInt(CFG.exploration.clientSeq, 10)) || 0;
        var latestAppliedSeq = clientSeq;
        var hasUnsavedLocalModelAdjustment = false;
        var committedExplanationText = String((CFG.exploration && CFG.exploration.committedExplanationText) || '');

        var EXP_DRAFT_KEY = 'cnm-exp-draft:' + studentId + ':' + lessonIdVal;
        var EXP_PENDING_KEY = 'cnm-exp-pending:' + studentId + ':' + lessonIdVal;
        var pendingExploreOp = null;

        try {
            var rawPendingExp = localStorage.getItem(EXP_PENDING_KEY);
            if (rawPendingExp) {
                var parsedExp = JSON.parse(rawPendingExp);
                if (parsedExp && parsedExp.action_id && parsedExp.step) {
                    pendingExploreOp = parsedExp;
                }
            }
        } catch (e) {}

        function hasDistinctNewerExplainDraft() {
            try {
                var savedExpDraft = localStorage.getItem(EXP_DRAFT_KEY);
                if (savedExpDraft === null || savedExpDraft.trim() === '') return false;
                var cleanDraft = savedExpDraft.trim();
                var cleanCommitted = String(committedExplanationText || '').trim();
                var cleanPending = (pendingExploreOp && pendingExploreOp.step === 'explain' && pendingExploreOp.payload && pendingExploreOp.payload.explanation_text)
                    ? String(pendingExploreOp.payload.explanation_text).trim()
                    : '';
                if (cleanDraft === cleanCommitted) return false;
                if (cleanPending !== '' && cleanDraft === cleanPending && cleanCommitted === '') return false;
                return true;
            } catch (e) {
                return false;
            }
        }

        function syncExplainDraftIndicator() {
            if (!explainUnsavedDraftIndicator) return;
            var showIndicator = false;
            var cleanCommitted = String(committedExplanationText || '').trim();
            if (hasDistinctNewerExplainDraft()) {
                showIndicator = true;
            } else if (studentExplainText && cleanCommitted !== '') {
                var curEditorVal = studentExplainText.value.trim();
                if (curEditorVal !== '' && curEditorVal !== cleanCommitted) {
                    showIndicator = true;
                }
            }
            explainUnsavedDraftIndicator.style.display = showIndicator ? 'block' : 'none';
            var expInd = document.getElementById('cnm-explain-status-indicator');
            if (expInd && showIndicator && cleanCommitted !== '') {
                expInd.textContent = 'Unsaved draft (saved on server)';
            }
        }

        // Restore private explanation draft from localStorage on load (even when an older submission exists)
        if (studentExplainText) {
            try {
                var savedExpDraft = localStorage.getItem(EXP_DRAFT_KEY);
                if (savedExpDraft !== null && savedExpDraft.trim() !== '') {
                    var cleanSavedDraft = savedExpDraft.trim();
                    var cleanServerExp = String(committedExplanationText || '').trim();
                    if (cleanServerExp === '' || cleanSavedDraft !== cleanServerExp) {
                        studentExplainText.value = savedExpDraft;
                    }
                }
            } catch (e) {}
            syncExplainDraftIndicator();
            studentExplainText.addEventListener('input', function() {
                try {
                    localStorage.setItem(EXP_DRAFT_KEY, studentExplainText.value);
                } catch (e) {}
                syncExplainDraftIndicator();
            });
        }

        function savePendingExploreOp(op) {
            pendingExploreOp = op;
            try {
                localStorage.setItem(EXP_PENDING_KEY, JSON.stringify(op));
            } catch (e) {}
        }

        function clearPendingExploreOp() {
            pendingExploreOp = null;
            try {
                localStorage.removeItem(EXP_PENDING_KEY);
            } catch (e) {}
            if (retryBar) retryBar.style.display = 'none';
        }

        function showExploreNotice(msg, isError, showRetry) {
            if (!statusMsg) return;
            statusMsg.textContent = msg;
            statusMsg.style.display = 'block';
            statusMsg.style.background = isError ? 'rgba(239,68,68,0.15)' : 'rgba(16,185,129,0.15)';
            statusMsg.style.border = isError ? '1px solid rgba(239,68,68,0.3)' : '1px solid rgba(16,185,129,0.3)';
            statusMsg.style.color = isError ? '#f87171' : '#34d399';
            if (retryBar) {
                retryBar.style.display = (showRetry && pendingExploreOp) ? 'block' : 'none';
            }
        }

        function bindComparisonRadioListeners() {
            var compRadios = document.querySelectorAll('input[name="cnm_reflection_comparison"]');
            compRadios.forEach(function(rad) {
                rad.addEventListener('change', function() {
                    document.querySelectorAll('#cnm-card-explain label.answer').forEach(function(l) {
                        l.classList.remove('selected');
                        l.style.borderColor = '#2B3B52';
                        l.style.background = '#070E1B';
                    });
                    var parentLbl = rad.closest('label.answer');
                    if (parentLbl) {
                        parentLbl.classList.add('selected');
                        parentLbl.style.borderColor = '#F2B84B';
                        parentLbl.style.background = 'rgba(242,184,75,0.08)';
                    }
                });
            });
        }
        bindComparisonRadioListeners();

        function applyVisualCoordinatesAndReadouts(rVal, iVal, isWithheld) {
            rVal = Math.max(0.20, Math.min(2.00, parseFloat(rVal) || 0.50));
            if (rSlider) rSlider.value = rVal.toFixed(2);
            if (readoutR) readoutR.textContent = rVal.toFixed(2) + ' m';

            var cx1 = 300 - (rVal * 120);
            var cx2 = 300 + (rVal * 120);
            if (svgM1) svgM1.setAttribute('cx', cx1);
            if (svgM1Text) svgM1Text.setAttribute('x', cx1);
            if (svgM2) svgM2.setAttribute('cx', cx2);
            if (svgM2Text) svgM2Text.setAttribute('x', cx2);
            if (svgDistLine) {
                svgDistLine.setAttribute('x1', cx1);
                svgDistLine.setAttribute('x2', cx2);
            }
            if (svgDistText) svgDistText.textContent = 'r = ' + rVal.toFixed(2) + ' m (each side)';

            if (isWithheld || !isPredictionLockedJs) {
                if (readoutCalc) {
                    readoutCalc.setAttribute('data-withheld', '1');
                    readoutCalc.textContent = 'Lock in prediction to reveal';
                }
                if (readoutI) {
                    readoutI.setAttribute('data-withheld', '1');
                    readoutI.textContent = 'Lock in prediction to reveal';
                }
            } else {
                var effectiveI = (typeof iVal === 'number' && !isNaN(iVal)) ? iVal : (2.0 * 1.00 * (rVal * rVal));
                if (readoutCalc) {
                    readoutCalc.setAttribute('data-withheld', '0');
                    readoutCalc.innerHTML = '2 &times; 1.00 &times; (' + rVal.toFixed(2) + ')&sup2;';
                }
                if (readoutI) {
                    readoutI.setAttribute('data-withheld', '0');
                    readoutI.textContent = effectiveI.toFixed(4) + ' kg·m²';
                }
            }
        }

        function unlockExploreStep(stateData) {
            isPredictionLockedJs = true;
            var lockedChoice = (stateData && stateData.prediction_choice) ? stateData.prediction_choice : '';
            if (cardExplore) {
                cardExplore.removeAttribute('inert');
                cardExplore.removeAttribute('aria-disabled');
                cardExplore.style.opacity = '1';
                cardExplore.style.pointerEvents = 'auto';
            }
            [btnResetExplore, btnStepDec, btnStepInc, btnPresetHalf, btnPresetOne, rSlider, btnGotoExplain].forEach(function(el) {
                if (el) el.disabled = false;
            });
            document.querySelectorAll('input[name="cnm_predict_choice"]').forEach(function(r) {
                if (lockedChoice && r.value === lockedChoice) {
                    r.checked = true;
                    var pLbl = r.closest('label.answer');
                    if (pLbl) {
                        pLbl.classList.add('selected');
                        pLbl.style.borderColor = '#F2B84B';
                        pLbl.style.background = 'rgba(242,184,75,0.08)';
                    }
                }
                r.disabled = true;
            });
            var currentLockBtn = document.getElementById('cnm-btn-lock-prediction');
            if (currentLockBtn && currentLockBtn.parentNode) {
                var banner = document.createElement('div');
                banner.id = 'cnm-prediction-locked-banner';
                banner.style.background = 'rgba(16,185,129,0.12)';
                banner.style.border = '1px solid rgba(16,185,129,0.3)';
                banner.style.borderRadius = '6px';
                banner.style.padding = '10px 14px';
                banner.style.color = '#34d399';
                banner.style.fontSize = '13px';
                banner.innerHTML = '✓ Your prediction (Option <strong>' + (lockedChoice || '') + '</strong>) is locked in. The simulation model is unlocked below.';
                currentLockBtn.parentNode.replaceChild(banner, currentLockBtn);
            }
            var lockInd = document.getElementById('cnm-predict-lock-indicator');
            if (lockInd) {
                lockInd.textContent = 'Locked in';
                lockInd.classList.add('gold');
            }
            var rVal = (stateData && typeof stateData.distance_r === 'number') ? stateData.distance_r : (rSlider ? parseFloat(rSlider.value) : 0.50);
            var iVal = (stateData && typeof stateData.computed_i === 'number') ? stateData.computed_i : (2.0 * 1.00 * rVal * rVal);
            applyVisualCoordinatesAndReadouts(rVal, iVal, false);
        }

        function unlockExplainStep(stateData) {
            isExplainUnlockedJs = true;
            if (cardExplain) {
                cardExplain.removeAttribute('inert');
                cardExplain.removeAttribute('aria-disabled');
                cardExplain.style.opacity = '1';
                cardExplain.style.pointerEvents = 'auto';
            }
            if (studentExplainText) studentExplainText.disabled = false;
            if (btnSubmitExplain) btnSubmitExplain.disabled = false;
            var expInd = document.getElementById('cnm-explain-status-indicator');
            if (expInd && expInd.textContent.trim() === 'Locked') {
                expInd.textContent = 'Drafting';
            }
        }

        function renderRevealedComparisonSurface(specData, stateData) {
            isKeyPointsRevealedJs = true;
            if (!keyPointsBox) return;
            if (keyPointsList && specData && Array.isArray(specData.authored_key_points) && specData.authored_key_points.length > 0) {
                keyPointsList.innerHTML = '';
                specData.authored_key_points.forEach(function(kp) {
                    var item = document.createElement('div');
                    item.className = 'cnm-key-point-item';
                    item.style.cssText = 'background: #070E1B; border: 1px solid #1E293B; border-radius: 6px; padding: 12px;';
                    var t = document.createElement('div');
                    t.style.cssText = 'font-weight: 600; color: #38BDF8; font-size: 13.5px; margin-bottom: 4px;';
                    t.textContent = kp.title || '';
                    var d = document.createElement('div');
                    d.style.cssText = 'font-size: 13px; color: #BBC7D8; line-height: 1.5;';
                    d.textContent = kp.detail || '';
                    item.appendChild(t);
                    item.appendChild(d);
                    keyPointsList.appendChild(item);
                });
            }
            if (comparisonChoicesList && specData && Array.isArray(specData.comparison_choices) && specData.comparison_choices.length > 0) {
                var selectedComp = (stateData && stateData.comparison_choice) ? stateData.comparison_choice : '';
                comparisonChoicesList.innerHTML = '';
                specData.comparison_choices.forEach(function(cOpt) {
                    var isCSel = (selectedComp === cOpt.id);
                    var lbl = document.createElement('label');
                    lbl.className = 'answer' + (isCSel ? ' selected' : '');
                    lbl.style.cssText = 'display: flex; align-items: center; gap: 10px; min-height: 44px; padding: 8px 12px; border: 1px solid ' + (isCSel ? '#F2B84B' : '#2B3B52') + '; border-radius: 6px; background: ' + (isCSel ? 'rgba(242,184,75,0.08)' : '#070E1B') + '; cursor: pointer;';
                    var rad = document.createElement('input');
                    rad.type = 'radio';
                    rad.name = 'cnm_reflection_comparison';
                    rad.value = cOpt.id;
                    rad.checked = isCSel;
                    rad.style.cssText = 'accent-color: #F2B84B; cursor: pointer;';
                    var sp = document.createElement('span');
                    sp.style.cssText = 'color: #F4F7FC; font-size: 13px;';
                    sp.textContent = cOpt.label || '';
                    lbl.appendChild(rad);
                    lbl.appendChild(sp);
                    comparisonChoicesList.appendChild(lbl);
                });
                bindComparisonRadioListeners();
            }
            keyPointsBox.removeAttribute('inert');
            keyPointsBox.removeAttribute('aria-hidden');
            keyPointsBox.style.display = 'block';
            if (btnSaveReflection) btnSaveReflection.disabled = false;
            if (btnSkipReflection) btnSkipReflection.disabled = false;
        }

        function applyAuthoritativeExplorationPayload(data, preserveNewerDraft) {
            if (!data) return;
            var st = data.state || {};
            var sp = data.spec || null;
            var srvSeq = typeof st.client_seq === 'number'
                ? st.client_seq
                : (typeof st.last_client_seq === 'number' ? st.last_client_seq : null);
            if (srvSeq !== null && srvSeq > latestAppliedSeq) {
                latestAppliedSeq = srvSeq;
                clientSeq = Math.max(clientSeq, srvSeq);
            }
            if (st.prediction_locked) {
                unlockExploreStep(st);
            }
            var explainUnlockedFromState = !!(
                st.explain_unlocked ||
                st.step === 'explain' ||
                st.step === 'completed' ||
                st.key_points_revealed ||
                st.student_explanation
            );
            if (explainUnlockedFromState) {
                unlockExplainStep(st);
            }
            if (st.student_explanation) {
                committedExplanationText = String(st.student_explanation);
            }
            if (st.student_explanation && studentExplainText) {
                var savedDraftNow = null;
                try { savedDraftNow = localStorage.getItem(EXP_DRAFT_KEY); } catch (e) {}
                var hasDistinctDraft = (savedDraftNow !== null && savedDraftNow.trim() !== '' && savedDraftNow.trim() !== String(st.student_explanation).trim());
                if ((preserveNewerDraft || hasDistinctDraft) && hasDistinctDraft) {
                    studentExplainText.value = savedDraftNow;
                } else {
                    studentExplainText.value = st.student_explanation;
                }
            }
            if (st.key_points_revealed) {
                renderRevealedComparisonSurface(sp, st);
            }
            if (st.comparison_choice || st.reflection_skipped) {
                if (statusBadge) statusBadge.textContent = 'Completed';
                var expInd = document.getElementById('cnm-explain-status-indicator');
                if (expInd) {
                    expInd.textContent = 'Completed';
                    expInd.classList.add('gold');
                }
            } else if (st.key_points_revealed) {
                if (statusBadge) statusBadge.textContent = 'Comparing';
                var expInd2 = document.getElementById('cnm-explain-status-indicator');
                if (expInd2) expInd2.textContent = 'Comparison pending';
            } else if (explainUnlockedFromState) {
                if (statusBadge) statusBadge.textContent = 'Explaining';
                var expInd3 = document.getElementById('cnm-explain-status-indicator');
                if (expInd3) expInd3.textContent = 'Drafting';
            } else if (st.prediction_locked) {
                if (statusBadge) statusBadge.textContent = 'Exploring';
            }
            syncExplainDraftIndicator();
        }

        function cleanupCommittedExplainDraft(committedText) {
            try {
                if (committedText) {
                    committedExplanationText = String(committedText);
                }
                var currentSavedDraft = localStorage.getItem(EXP_DRAFT_KEY);
                var cleanCommitted = String(committedText || '').trim();
                if (!currentSavedDraft || currentSavedDraft.trim() === '' || currentSavedDraft.trim() === cleanCommitted) {
                    localStorage.removeItem(EXP_DRAFT_KEY);
                    return false;
                }
                return true;
            } catch (e) {
                return false;
            }
        }

        function executeExploreMutation(stepName, endpointSuffix, basePayload, onSuccess, onFailReset) {
            if (pendingExploreOp && pendingExploreOp.action_id && pendingExploreOp.step !== stepName) {
                if (typeof onFailReset === 'function') onFailReset();
                showExploreNotice(
                    'An unresolved ' + pendingExploreOp.step + ' submission (' + pendingExploreOp.action_id + ') is still pending. Please retry it first before starting another step.',
                    true,
                    true
                );
                return Promise.resolve(false);
            }

            var op = (pendingExploreOp && pendingExploreOp.step === stepName)
                ? pendingExploreOp
                : {
                    action_id: 'exp_' + stepName + '_' + lessonIdVal + '_s' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7),
                    step: stepName,
                    endpoint: endpointSuffix,
                    payload: Object.assign({}, basePayload)
                };
            savePendingExploreOp(op);

            var reqPayload = Object.assign({}, op.payload, { action_id: op.action_id });
            var reqPromise;
            if (window.__cnmSimulateExplorationFailOnce) {
                window.__cnmSimulateExplorationFailOnce = false;
                reqPromise = Promise.reject(new Error('Simulated failed exploration request before commit'));
            } else {
                reqPromise = fetch(restBase + op.endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                    body: JSON.stringify(reqPayload)
                });
            }

            return reqPromise
            .then(function(res) {
                return res.text().then(function(t) {
                    var json = null;
                    try { json = JSON.parse(t); } catch (e) { json = null; }
                    return { ok: res.ok, status: res.status, data: json };
                });
            })
            .then(function(resp) {
                if (window.__cnmSimulateExplorationLostResponseOnce) {
                    window.__cnmSimulateExplorationLostResponseOnce = false;
                    throw new Error('Simulated lost exploration response after server commit');
                }
                var data = resp.data || {};
                if (resp.ok && data.success) {
                    window.__cnmLastExplorationOp = {
                        action_id: op.action_id,
                        step: op.step,
                        replayed: !!data.replayed,
                        state: data.state
                    };
                    clearPendingExploreOp();
                    var hasNewerDraft = false;
                    if (op.step === 'explain') {
                        hasNewerDraft = cleanupCommittedExplainDraft(op.payload && op.payload.explanation_text);
                    }
                    applyAuthoritativeExplorationPayload(data, hasNewerDraft);
                    if (typeof onSuccess === 'function') onSuccess(data, op);
                    return true;
                } else if (resp.status >= 400 && resp.status < 500) {
                    clearPendingExploreOp();
                    if (typeof onFailReset === 'function') onFailReset();
                    showExploreNotice((data && data.message) || 'Request rejected (' + resp.status + ').', true, false);
                    return false;
                } else {
                    if (typeof onFailReset === 'function') onFailReset();
                    showExploreNotice(((data && data.message) || 'Temporary server error.') + ' Preserving operation ID (' + op.action_id + ') for retry.', true, true);
                    return false;
                }
            })
            .catch(function(err) {
                if (typeof onFailReset === 'function') onFailReset();
                showExploreNotice('Network or response error: ' + err.message + '. Preserving operation ID (' + op.action_id + ') and draft for retry.', true, true);
                return false;
            });
        }

        // Reconcile any unresolved pending operation on page load
        if (pendingExploreOp && pendingExploreOp.action_id) {
            fetch(restBase + '?action_id=' + encodeURIComponent(pendingExploreOp.action_id), {
                method: 'GET',
                headers: { 'X-WP-Nonce': nonce }
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d && d.success && d.reconciled && d.reconciled.found && d.reconciled.status === 'committed') {
                    var recOp = pendingExploreOp;
                    window.__cnmRecoveredExplorationOp = {
                        action_id: recOp.action_id,
                        step: recOp.step,
                        reconciled: true
                    };
                    clearPendingExploreOp();
                    var hasNewerDraftRec = false;
                    if (recOp.step === 'explain') {
                        hasNewerDraftRec = cleanupCommittedExplainDraft(recOp.payload && recOp.payload.explanation_text);
                    }
                    applyAuthoritativeExplorationPayload(d, hasNewerDraftRec);
                    showExploreNotice('✓ Recovered saved ' + recOp.step + ' submission (' + recOp.action_id + ') from server without duplicate writes.', false, false);
                } else if (pendingExploreOp) {
                    if (pendingExploreOp.step === 'predict' && pendingExploreOp.payload && pendingExploreOp.payload.prediction_choice) {
                        var rad = document.querySelector('input[name="cnm_predict_choice"][value="' + pendingExploreOp.payload.prediction_choice + '"]');
                        if (rad && !rad.disabled) rad.checked = true;
                    }
                    if (pendingExploreOp.step === 'explain' && pendingExploreOp.payload && pendingExploreOp.payload.explanation_text && studentExplainText) {
                        var newerLocalDraft = null;
                        try { newerLocalDraft = localStorage.getItem(EXP_DRAFT_KEY); } catch (e) {}
                        if (newerLocalDraft && newerLocalDraft.trim() !== '') {
                            studentExplainText.value = newerLocalDraft;
                        } else {
                            studentExplainText.value = pendingExploreOp.payload.explanation_text;
                        }
                        syncExplainDraftIndicator();
                    }
                    showExploreNotice('Unresolved ' + pendingExploreOp.step + ' submission preserved (' + pendingExploreOp.action_id + '). Click Retry to resend.', true, true);
                }
            })
            .catch(function() {
                if (pendingExploreOp) {
                    showExploreNotice('Unresolved ' + pendingExploreOp.step + ' submission preserved (' + pendingExploreOp.action_id + '). Click Retry to resend.', true, true);
                }
            });
        }

        if (btnRetryExploreOp) {
            btnRetryExploreOp.addEventListener('click', function() {
                if (!pendingExploreOp) return;
                var retryOpSnapshot = pendingExploreOp;
                executeExploreMutation(
                    retryOpSnapshot.step,
                    retryOpSnapshot.endpoint,
                    retryOpSnapshot.payload,
                    function(data, completedOp) {
                        var stepLabel = (completedOp && completedOp.step) ? completedOp.step : retryOpSnapshot.step;
                        if (stepLabel === 'explain' && btnSubmitExplain) {
                            btnSubmitExplain.disabled = false;
                            btnSubmitExplain.textContent = 'Update Explanation & Reveal Key Points';
                        }
                        showExploreNotice('✓ Preserved ' + stepLabel + ' submission completed on retry!', false, false);
                    }
                );
            });
        }

        // Live calculation and SVG update (with monotonic client_seq protection)
        function updateModelVisual(rVal, syncServer, isReset) {
            if (!isPredictionLockedJs) {
                showExploreNotice('Please lock in your prediction in Step 1 before adjusting the model.', true, false);
                return Promise.resolve(false);
            }
            rVal = Math.max(0.20, Math.min(2.00, parseFloat(rVal) || 0.50));
            if (!isReset) {
                applyVisualCoordinatesAndReadouts(rVal, 2.0 * 1.00 * (rVal * rVal), false);
            }
            if (!syncServer) {
                hasUnsavedLocalModelAdjustment = true;
                return Promise.resolve(true);
            }
            hasUnsavedLocalModelAdjustment = false;
            var reqSeq = ++clientSeq;
            if (!isReset) {
                latestAppliedSeq = reqSeq;
            }
            var actionId = 'exp_model_' + lessonIdVal + '_s' + studentId + '_seq' + reqSeq + '_' + Date.now();
            return fetch(restBase + '/explore', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
                body: JSON.stringify({
                    distance_r: rVal,
                    reset: !!isReset,
                    client_seq: reqSeq,
                    action_id: actionId
                })
            })
            .then(function(res) { return res.json().then(function(d) { return { ok: res.ok, status: res.status, data: d }; }); })
            .then(function(r) {
                if (r.ok && r.data && r.data.success && r.data.state) {
                    var st = r.data.state;
                    var srvSeq = typeof st.client_seq === 'number'
                        ? st.client_seq
                        : (typeof st.last_client_seq === 'number' ? st.last_client_seq : reqSeq);
                    var wasStale = !!(r.data.ignored_stale || r.data.stale_ignored || r.data.applied === false);
                    var matchedAction = (r.data.action_id === actionId) && !wasStale;

                    if (matchedAction) {
                        if (reqSeq >= latestAppliedSeq && srvSeq >= latestAppliedSeq) {
                            latestAppliedSeq = Math.max(latestAppliedSeq, srvSeq);
                            clientSeq = Math.max(clientSeq, srvSeq);
                            applyVisualCoordinatesAndReadouts(st.distance_r, st.computed_i, false);
                        }
                        return true;
                    }

                    if (wasStale && reqSeq >= latestAppliedSeq) {
                        latestAppliedSeq = Math.max(latestAppliedSeq, srvSeq);
                        clientSeq = Math.max(clientSeq, srvSeq);
                        applyVisualCoordinatesAndReadouts(st.distance_r, st.computed_i, false);
                    }
                    return false;
                }
                return false;
            })
            .catch(function() { return false; });
        }

        // Radio highlight for predict options
        var predictRadios = document.querySelectorAll('input[name="cnm_predict_choice"]');
        predictRadios.forEach(function(rad) {
            rad.addEventListener('change', function() {
                document.querySelectorAll('#cnm-predict-options-list label.answer').forEach(function(l) {
                    l.classList.remove('selected');
                    l.style.borderColor = '#2B3B52';
                    l.style.background = '#111A2B';
                });
                var parentLbl = rad.closest('label.answer');
                if (parentLbl) {
                    parentLbl.classList.add('selected');
                    parentLbl.style.borderColor = '#F2B84B';
                    parentLbl.style.background = 'rgba(242,184,75,0.08)';
                }
            });
        });

        // Step 1: Lock in prediction
        if (btnLockPredict) {
            btnLockPredict.addEventListener('click', function() {
                var chosenVal = (pendingExploreOp && pendingExploreOp.step === 'predict' && pendingExploreOp.payload)
                    ? pendingExploreOp.payload.prediction_choice
                    : null;
                if (!chosenVal) {
                    var checkedOpt = document.querySelector('input[name="cnm_predict_choice"]:checked');
                    if (!checkedOpt) {
                        showExploreNotice('Please select a prediction option to lock in your physical hypothesis.', true, false);
                        return;
                    }
                    chosenVal = checkedOpt.value;
                }
                btnLockPredict.disabled = true;
                btnLockPredict.textContent = 'Locking in...';
                executeExploreMutation(
                    'predict',
                    '/predict',
                    { prediction_choice: chosenVal },
                    function() {
                        showExploreNotice('Prediction successfully locked in. Interactive model unlocked!', false, false);
                    },
                    function() {
                        var b = document.getElementById('cnm-btn-lock-prediction');
                        if (b) {
                            b.disabled = false;
                            b.textContent = 'Lock in Prediction & Unlock Model →';
                        }
                    }
                );
            });
        }

        // Step 2: Slider & Stepper listeners
        if (rSlider) {
            rSlider.addEventListener('input', function() {
                updateModelVisual(parseFloat(rSlider.value), false, false);
            });
            rSlider.addEventListener('change', function() {
                updateModelVisual(parseFloat(rSlider.value), true, false);
            });
            rSlider.addEventListener('keydown', function(e) {
                var cur = parseFloat(rSlider.value);
                if (e.key === 'ArrowLeft' || e.key === 'ArrowDown') {
                    e.preventDefault();
                    updateModelVisual(Math.max(0.20, cur - 0.05), true, false);
                } else if (e.key === 'ArrowRight' || e.key === 'ArrowUp') {
                    e.preventDefault();
                    updateModelVisual(Math.min(2.00, cur + 0.05), true, false);
                }
            });
        }

        if (btnStepDec) {
            btnStepDec.addEventListener('click', function() {
                var cur = parseFloat(rSlider ? rSlider.value : 0.50);
                updateModelVisual(Math.max(0.20, cur - 0.05), true, false);
            });
        }
        if (btnStepInc) {
            btnStepInc.addEventListener('click', function() {
                var cur = parseFloat(rSlider ? rSlider.value : 0.50);
                updateModelVisual(Math.min(2.00, cur + 0.05), true, false);
            });
        }
        if (btnPresetHalf) {
            btnPresetHalf.addEventListener('click', function() {
                updateModelVisual(0.50, true, false);
            });
        }
        if (btnPresetOne) {
            btnPresetOne.addEventListener('click', function() {
                updateModelVisual(1.00, true, false);
            });
        }
        if (btnResetExplore) {
            btnResetExplore.addEventListener('click', function() {
                if (!isPredictionLockedJs) return;
                btnResetExplore.disabled = true;
                updateModelVisual(0.50, true, true).then(function(confirmed) {
                    btnResetExplore.disabled = false;
                    if (confirmed) {
                        showExploreNotice('Model distance reset to 0.50 m on server. Prediction choice preserved.', false, false);
                    } else {
                        showExploreNotice('Could not confirm model reset on server. Please retry.', true, false);
                    }
                });
            });
        }
        if (btnGotoExplain) {
            btnGotoExplain.addEventListener('click', function() {
                if (!isPredictionLockedJs) return;
                if (isExplainUnlockedJs && !(pendingExploreOp && pendingExploreOp.step === 'continue_explain')) {
                    if (studentExplainText) {
                        studentExplainText.focus();
                        studentExplainText.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    }
                    return;
                }
                var curR = Math.max(0.20, Math.min(2.00, parseFloat(rSlider ? rSlider.value : 0.50) || 0.50));
                var continuePayload = { continue_to_explain: true };
                if (hasUnsavedLocalModelAdjustment) {
                    var contSeq = ++clientSeq;
                    latestAppliedSeq = contSeq;
                    hasUnsavedLocalModelAdjustment = false;
                    continuePayload.distance_r = curR;
                    continuePayload.client_seq = contSeq;
                }
                btnGotoExplain.disabled = true;
                btnGotoExplain.textContent = 'Continuing to Explain...';
                executeExploreMutation(
                    'continue_explain',
                    '/explore',
                    continuePayload,
                    function(data) {
                        btnGotoExplain.disabled = false;
                        btnGotoExplain.textContent = 'Proceed to Explanation & Reflection →';
                        unlockExplainStep(data && data.state ? data.state : null);
                        showExploreNotice('Exploration recorded. Step 3 (Explain & Self-Reflect) is now unlocked below.', false, false);
                        if (studentExplainText) {
                            studentExplainText.focus();
                            studentExplainText.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    },
                    function() {
                        btnGotoExplain.disabled = false;
                        btnGotoExplain.textContent = 'Proceed to Explanation & Reflection →';
                    }
                );
            });
        }

        // Step 3: Explanation submit
        if (btnSubmitExplain && studentExplainText) {
            btnSubmitExplain.addEventListener('click', function() {
                if (!isExplainUnlockedJs) {
                    showExploreNotice('Please continue from Step 2 (Explore) before submitting your explanation.', true, false);
                    return;
                }
                var textVal = (pendingExploreOp && pendingExploreOp.step === 'explain' && pendingExploreOp.payload && pendingExploreOp.payload.explanation_text)
                    ? pendingExploreOp.payload.explanation_text
                    : studentExplainText.value.trim();
                if (textVal === '') {
                    showExploreNotice('Please provide your explanation before revealing authored key points.', true, false);
                    return;
                }
                if (!(pendingExploreOp && pendingExploreOp.step === 'explain')) {
                    try { localStorage.setItem(EXP_DRAFT_KEY, textVal); } catch (e) {}
                }
                btnSubmitExplain.disabled = true;
                btnSubmitExplain.textContent = 'Saving explanation...';
                executeExploreMutation(
                    'explain',
                    '/explain',
                    { explanation_text: textVal },
                    function() {
                        btnSubmitExplain.disabled = false;
                        btnSubmitExplain.textContent = 'Update Explanation & Reveal Key Points';
                        showExploreNotice('Explanation saved! Compare your reasoning with the authored key points below.', false, false);
                    },
                    function() {
                        btnSubmitExplain.disabled = false;
                        btnSubmitExplain.textContent = 'Save Explanation & Reveal Key Points →';
                    }
                );
            });
        }

        if (btnSaveReflection) {
            btnSaveReflection.addEventListener('click', function() {
                var chosenComp = (pendingExploreOp && pendingExploreOp.step === 'reflect' && pendingExploreOp.payload && pendingExploreOp.payload.comparison_choice)
                    ? pendingExploreOp.payload.comparison_choice
                    : null;
                if (!chosenComp) {
                    var checkedComp = document.querySelector('input[name="cnm_reflection_comparison"]:checked');
                    if (!checkedComp) {
                        showExploreNotice('Please select how closely your explanation matched, or choose Skip.', true, false);
                        return;
                    }
                    chosenComp = checkedComp.value;
                }
                btnSaveReflection.disabled = true;
                btnSaveReflection.textContent = 'Saving...';
                executeExploreMutation(
                    'reflect',
                    '/reflect',
                    { comparison_choice: chosenComp, skipped: false },
                    function() {
                        btnSaveReflection.disabled = false;
                        btnSaveReflection.textContent = 'Save Reflection';
                        showExploreNotice('Reflection recorded! You may now return to lesson playback.', false, false);
                    },
                    function() {
                        btnSaveReflection.disabled = false;
                        btnSaveReflection.textContent = 'Save Reflection';
                    }
                );
            });
        }

        if (btnSkipReflection) {
            btnSkipReflection.addEventListener('click', function() {
                btnSkipReflection.disabled = true;
                executeExploreMutation(
                    'reflect',
                    '/reflect',
                    { skipped: true },
                    function() {
                        btnSkipReflection.disabled = false;
                        showExploreNotice('Reflection skipped. You may now return to lesson playback.', false, false);
                    },
                    function() {
                        btnSkipReflection.disabled = false;
                    }
                );
            });
        }

        // Return to playback button: switch tab to key-idea, strictly keep playback paused, and restore focus!
        if (btnReturnPlayback) {
            btnReturnPlayback.addEventListener('click', function() {
                if (video) {
                    video.pause();
                }
                if (typeof switchLessonTab === 'function') {
                    switchLessonTab('key-idea', false);
                }
                if (video) {
                    video.pause();
                }
                restoreFocusToPlaybackControl();
            });
        }
    })();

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
    var localDraftBadge = document.getElementById('cnm-doubt-local-draft-badge');
    function saveDoubtDraft() {
        if (pendingDoubt && pendingDoubt.actionId) return;
        try {
            sessionStorage.setItem(DOUBT_DRAFT_KEY, JSON.stringify({
                title: titleInput ? titleInput.value : '',
                content: contentInput ? contentInput.value : '',
                timestamp: capturedDoubtTimestamp
            }));
            if (localDraftBadge && ((titleInput && titleInput.value) || (contentInput && contentInput.value))) {
                localDraftBadge.textContent = '✓ Saved as private draft on this device';
                localDraftBadge.style.color = '#34D399';
            }
        } catch (e) {
            if (localDraftBadge) {
                localDraftBadge.textContent = 'Private draft (local storage unavailable)';
                localDraftBadge.style.color = '#f0b36b';
            }
        }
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
                course_id: parseInt(CFG.courseId || 0, 10),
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
                    var serverRecord = (r.data && r.data.doubt) ? r.data.doubt : {
                        id: r.data.doubt_id || 0,
                        title: payload.title,
                        content: payload.content,
                        status: 'open',
                        timestamp_seconds: payload.video_timestamp_seconds,
                        replies: []
                    };
                    if (typeof window.__cnmUpsertMainColumnDoubtCard === 'function') {
                        window.__cnmUpsertMainColumnDoubtCard(serverRecord);
                    }
                    if (typeof window.__cnmUpsertDrawerDoubtCard === 'function') {
                        window.__cnmUpsertDrawerDoubtCard(serverRecord);
                    }
                    if (typeof window.__cnmSyncSavedDoubtsCounts === 'function') {
                        window.__cnmSyncSavedDoubtsCounts();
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


    // ------------------------------------------------------------------
    // RECONNECT v1: Resource Return, Visuals, Formula Chart & Handbook View
    // ------------------------------------------------------------------
    var isPreviewMode = playerWrapper ? (playerWrapper.getAttribute('data-preview') === '1') : false;
    function returnToLessonFromResource() {
        switchLessonTab('key-idea', true);
        if (videoContainer) {
            videoContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        if (playBtn && !playBtn.disabled) {
            playBtn.focus({ preventScroll: true });
        }
    }

    var btnReturnFromVisual = document.getElementById('cnm-btn-return-from-visual');
    if (btnReturnFromVisual) {
        btnReturnFromVisual.addEventListener('click', returnToLessonFromResource);
    }
    var btnReturnFromFormula = document.getElementById('cnm-btn-return-from-formula');
    if (btnReturnFromFormula) {
        btnReturnFromFormula.addEventListener('click', returnToLessonFromResource);
    }
    var btnReturnFromHb = document.getElementById('cnm-btn-return-from-handbook');
    if (btnReturnFromHb) {
        btnReturnFromHb.addEventListener('click', returnToLessonFromResource);
    }

    // Live Resource Availability State Handler (Visuals, Formula Reference, Handbook)
    var supplementRequestSeq = { 'visuals': 0, 'formula-chart': 0, 'handbook': 0 };

    function getResourceContentWrap(resourceType) {
        if (resourceType === 'visuals') return document.getElementById('cnm-visual-viewer-content');
        if (resourceType === 'formula-chart') return document.getElementById('cnm-formula-viewer-content');
        return document.getElementById('cnm-handbook-reader-content');
    }

    function renderResourceLiveBanner(resourceType, stateCode, titleText, detailText, showRetry) {
        var banner = document.getElementById('cnm-resource-live-state-' + resourceType);
        var contentWrap = getResourceContentWrap(resourceType);
        if (!banner) return;
        banner.setAttribute('data-resource-state', stateCode);
        if (stateCode === 'ready') {
            banner.style.display = 'none';
            banner.innerHTML = '';
            if (contentWrap) contentWrap.style.display = 'block';
            return;
        }
        if (contentWrap && stateCode !== 'loading') {
            contentWrap.style.display = 'none';
        }
        banner.style.display = 'block';
        banner.innerHTML = '';

        var row = document.createElement('div');
        row.style.cssText = 'display:flex; justify-content:space-between; align-items:center; gap:12px; flex-wrap:wrap; text-align:left;';

        var textCol = document.createElement('div');
        var strongEl = document.createElement('strong');
        strongEl.style.cssText = 'display:block; color:#F4F7FC; margin-bottom:4px;';
        strongEl.textContent = titleText;
        var spanEl = document.createElement('span');
        spanEl.className = 'muted';
        spanEl.style.cssText = 'color:#BBC7D8; line-height:1.5;';
        spanEl.textContent = detailText;
        textCol.appendChild(strongEl);
        textCol.appendChild(spanEl);
        row.appendChild(textCol);

        var actionsCol = document.createElement('div');
        actionsCol.style.cssText = 'display:flex; gap:8px; align-items:center; flex-wrap:wrap;';
        if (showRetry) {
            var retryBtn = document.createElement('button');
            retryBtn.type = 'button';
            retryBtn.id = 'cnm-resource-retry-' + resourceType;
            retryBtn.className = 'btn primary cnm-btn-retry-resource';
            retryBtn.setAttribute('data-resource-type', resourceType);
            retryBtn.style.cssText = 'background:#F2B84B; color:#070E1B; border-color:#F2B84B; font-weight:700;';
            retryBtn.textContent = 'Retry resource';
            retryBtn.addEventListener('click', function() {
                refreshLessonSupplements(resourceType, true);
            });
            actionsCol.appendChild(retryBtn);
        }
        var backBtn = document.createElement('button');
        backBtn.type = 'button';
        backBtn.className = 'btn';
        backBtn.textContent = '← Return to lesson';
        backBtn.addEventListener('click', returnToLessonFromResource);
        actionsCol.appendChild(backBtn);
        row.appendChild(actionsCol);

        banner.appendChild(row);
    }

    function rebuildVisualsViewerFromPayload(visuals, unavailableVisuals) {
        if (!Array.isArray(visuals) || visuals.length === 0) {
            return false;
        }
        var selectorList = document.getElementById('cnm-visual-selector-list');
        var partialBox = document.getElementById('cnm-visual-partial-unavailable');
        var activeBtnEl = document.querySelector('.cnm-visual-select-btn.primary');
        var urlVisualId = '';
        try {
            var vParams = new URLSearchParams(window.location.search);
            urlVisualId = vParams.get('visual_id') || vParams.get('visual') || '';
        } catch (e) {}
        var prevSelectedId = urlVisualId || (activeBtnEl ? (activeBtnEl.getAttribute('data-visual-id') || '') : '');
        if (!prevSelectedId) {
            try { prevSelectedId = sessionStorage.getItem(VISUAL_MEM_KEY) || ''; } catch (e) {}
        }

        var buttons = [];
        var matchedBtn = null;
        if (selectorList) {
            selectorList.innerHTML = '';
            visuals.forEach(function(vis, vIdx) {
                var vId = String(vis.id || ('vis_' + vIdx));
                var vUrl = String(vis.url || '');
                if (isPreviewMode && vUrl && vUrl.indexOf('preview=1') === -1) {
                    vUrl += (vUrl.indexOf('?') === -1 ? '?preview=1' : '&preview=1');
                }
                var vTitle = String(vis.title || ('Diagram #' + (vIdx + 1)));
                var vLabel = String(vis.label || 'Concept Diagram');
                var vAlt = String(vis.alt_text || vTitle || 'Concept diagram');
                var vCaption = String(vis.caption || '');

                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn cnm-visual-select-btn';
                btn.setAttribute('data-visual-id', vId);
                btn.setAttribute('data-url', vUrl);
                btn.setAttribute('data-title', vTitle);
                btn.setAttribute('data-label', vLabel);
                btn.setAttribute('data-alt', vAlt);
                btn.setAttribute('data-caption', vCaption);
                btn.textContent = vTitle;
                btn.addEventListener('click', function() {
                    selectConceptVisualButton(btn, true);
                });
                selectorList.appendChild(btn);
                buttons.push(btn);
                if (prevSelectedId && vId === prevSelectedId) {
                    matchedBtn = btn;
                }
            });
            selectorList.style.display = visuals.length > 1 ? 'flex' : 'none';
        }

        var removedSelectionNote = '';
        if (prevSelectedId && !matchedBtn) {
            removedSelectionNote = 'The previously selected diagram is no longer available. Showing the first available diagram.';
        }

        if (partialBox) {
            var unavailCount = Array.isArray(unavailableVisuals) ? unavailableVisuals.length : 0;
            if (unavailCount > 0 || removedSelectionNote) {
                partialBox.innerHTML = '';
                var strongNote = document.createElement('strong');
                strongNote.style.color = '#F2B84B';
                strongNote.textContent = 'Note: ';
                partialBox.appendChild(strongNote);
                var msgParts = [];
                if (removedSelectionNote) msgParts.push(removedSelectionNote);
                if (unavailCount > 0) msgParts.push(unavailCount + ' additional diagram(s) registered for this lesson are currently unavailable.');
                partialBox.appendChild(document.createTextNode(msgParts.join(' ')));
                partialBox.setAttribute('data-resource-state', unavailCount > 0 ? 'unavailable' : 'notice');
                partialBox.style.display = 'block';
            } else {
                partialBox.innerHTML = '';
                partialBox.setAttribute('data-resource-state', 'ready');
                partialBox.style.display = 'none';
            }
        }

        var targetBtn = matchedBtn || buttons[0] || null;
        if (targetBtn) {
            selectConceptVisualButton(targetBtn, Boolean(matchedBtn));
            var altSpan = document.getElementById('cnm-visual-viewer-alt-text');
            if (altSpan) {
                altSpan.textContent = targetBtn.getAttribute('data-alt') || targetBtn.getAttribute('data-title') || 'Concept diagram';
            }
        }

        var tabVis = document.getElementById('tab-visuals');
        if (tabVis) tabVis.setAttribute('data-expect-published', '1');
        var saveVisBtn = document.getElementById('cnm-btn-save-visual');
        var askVisBtn = document.getElementById('cnm-btn-ask-visual');
        if (saveVisBtn) saveVisBtn.style.display = 'inline-flex';
        if (askVisBtn) askVisBtn.style.display = 'inline-flex';
        return true;
    }

    function rebuildFormulaViewerFromPayload(formulaChart) {
        if (!formulaChart || typeof formulaChart !== 'object') return false;
        var entries = Array.isArray(formulaChart.entries) && formulaChart.entries.length
            ? formulaChart.entries
            : (Array.isArray(formulaChart.formulas) ? formulaChart.formulas : []);
        if (!entries.length) return false;

        var titleEl = document.getElementById('cnm-formula-chart-title');
        if (titleEl) {
            titleEl.textContent = String(formulaChart.title || 'Formula Chart');
        }
        var overviewBox = document.getElementById('cnm-formula-chart-overview');
        var overviewText = document.getElementById('cnm-formula-chart-overview-text');
        var ovVal = String(formulaChart.overview || formulaChart.summary || '').trim();
        if (overviewBox) {
            if (ovVal) {
                if (overviewText) {
                    overviewText.textContent = ovVal;
                } else {
                    overviewBox.innerHTML = '';
                    var st = document.createElement('strong');
                    st.style.color = '#F2B84B';
                    st.textContent = 'Axis & Reference Conditions: ';
                    overviewBox.appendChild(st);
                    var sp = document.createElement('span');
                    sp.id = 'cnm-formula-chart-overview-text';
                    sp.textContent = ovVal;
                    overviewBox.appendChild(sp);
                }
                overviewBox.style.display = 'block';
            } else {
                overviewBox.style.display = 'none';
            }
        }

        var listEl = document.getElementById('cnm-formula-entries-list');
        if (!listEl) return false;
        listEl.innerHTML = '';

        entries.forEach(function(fEntry, fIdx) {
            var fName = String(fEntry.name || fEntry.label || 'Relation');
            var fExpr = String(fEntry.expression || '');
            var fUnits = String(fEntry.units || '');
            var fCond = String(fEntry.conditions || '');
            var fId = String(fEntry.id || ('formula_' + fIdx));
            var fAccessible = String(fEntry.accessible_text || (fName + ': ' + fExpr + (fUnits ? ' (SI Unit: ' + fUnits + ')' : '')));

            var card = document.createElement('div');
            card.className = 'cnm-formula-entry-card';
            card.id = 'formula-card-' + fId;
            card.setAttribute('data-formula-id', fId);
            card.setAttribute('data-formula-name', fName);
            card.setAttribute('data-formula-expr', fExpr);
            card.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 14px 16px; min-width: 0; scroll-margin-top: 90px;';

            var hdr = document.createElement('div');
            hdr.style.cssText = 'display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 8px;';
            var nameStrong = document.createElement('strong');
            nameStrong.className = 'cnm-formula-entry-name';
            nameStrong.textContent = fName;
            hdr.appendChild(nameStrong);

            var rightCtrl = document.createElement('div');
            rightCtrl.style.cssText = 'display: flex; align-items: center; gap: 6px; flex-wrap: wrap;';
            if (fUnits) {
                var unitTag = document.createElement('span');
                unitTag.className = 'tag gold';
                unitTag.textContent = 'SI Unit: ' + fUnits;
                rightCtrl.appendChild(unitTag);
            }
            var isParentRo = playerWrapper ? (playerWrapper.getAttribute('data-parent-readonly') === '1') : false;
            if (!isParentRo) {
                var queueRecallFBtn = document.createElement('button');
                queueRecallFBtn.type = 'button';
                queueRecallFBtn.className = 'btn cnm-btn-queue-formula-recall';
                queueRecallFBtn.setAttribute('data-formula-id', fId);
                queueRecallFBtn.setAttribute('data-formula-name', fName);
                queueRecallFBtn.setAttribute('data-formula-expr', fExpr);
                queueRecallFBtn.setAttribute('data-formula-units', fUnits);
                queueRecallFBtn.setAttribute('data-formula-cond', fCond);
                queueRecallFBtn.textContent = '🧠 Queue Recall';
                rightCtrl.appendChild(queueRecallFBtn);
            }
            var saveFBtn = document.createElement('button');
            saveFBtn.type = 'button';
            saveFBtn.className = 'btn cnm-btn-save-formula';
            saveFBtn.setAttribute('data-formula-id', fId);
            saveFBtn.setAttribute('data-formula-name', fName);
            saveFBtn.setAttribute('data-formula-expr', fExpr);
            saveFBtn.textContent = 'Save formula';

            var askFBtn = document.createElement('button');
            askFBtn.type = 'button';
            askFBtn.className = 'btn cnm-btn-ask-formula';
            askFBtn.setAttribute('data-formula-id', fId);
            askFBtn.setAttribute('data-formula-name', fName);
            askFBtn.setAttribute('data-formula-expr', fExpr);
            askFBtn.textContent = 'Ask about this formula';

            rightCtrl.appendChild(saveFBtn);
            rightCtrl.appendChild(askFBtn);
            hdr.appendChild(rightCtrl);
            card.appendChild(hdr);

            var exprBox = document.createElement('div');
            exprBox.className = 'cnm-formula-expression-box';
            exprBox.setAttribute('role', 'math');
            exprBox.setAttribute('aria-label', fAccessible);
            exprBox.textContent = fExpr;
            card.appendChild(exprBox);

            if (fCond) {
                var condP = document.createElement('p');
                condP.className = 'mini';
                condP.style.cssText = 'margin: 0 0 10px 0; color: #BBC7D8;';
                var condStrong = document.createElement('strong');
                condStrong.textContent = 'Validity / Axis Condition: ';
                condP.appendChild(condStrong);
                condP.appendChild(document.createTextNode(fCond));
                card.appendChild(condP);
            }

            if (Array.isArray(fEntry.symbols) && fEntry.symbols.length > 0) {
                var tblWrap = document.createElement('div');
                tblWrap.className = 'cnm-formula-symbols-wrap';
                tblWrap.style.cssText = 'overflow-x: auto; max-width: 100%;';
                var tbl = document.createElement('table');
                tbl.className = 'cnm-formula-symbols-table';
                var thead = document.createElement('thead');
                var trHead = document.createElement('tr');
                ['Symbol', 'Physical Meaning', 'Unit'].forEach(function(colText) {
                    var th = document.createElement('th');
                    th.textContent = colText;
                    trHead.appendChild(th);
                });
                thead.appendChild(trHead);
                tbl.appendChild(thead);

                var tbody = document.createElement('tbody');
                fEntry.symbols.forEach(function(sym) {
                    var tr = document.createElement('tr');
                    var tdSym = document.createElement('td');
                    tdSym.className = 'cnm-formula-sym-cell';
                    tdSym.textContent = String(sym.symbol || '');
                    var tdMean = document.createElement('td');
                    tdMean.className = 'cnm-formula-meaning-cell';
                    tdMean.textContent = String(sym.meaning || '');
                    var tdUnit = document.createElement('td');
                    tdUnit.className = 'cnm-formula-unit-cell';
                    tdUnit.textContent = String(sym.unit || '');
                    tr.appendChild(tdSym);
                    tr.appendChild(tdMean);
                    tr.appendChild(tdUnit);
                    tbody.appendChild(tr);
                });
                tbl.appendChild(tbody);
                tblWrap.appendChild(tbl);
                card.appendChild(tblWrap);
            }

            listEl.appendChild(card);
        });

        if (typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(listEl);
        }

        var tabFc = document.getElementById('tab-formula-chart');
        if (tabFc) tabFc.setAttribute('data-expect-published', '1');
        return true;
    }

    function bindHandbookSectionCardActions(scopeEl) {
        if (!scopeEl) return;
        scopeEl.querySelectorAll('.cnm-btn-save-hb-section').forEach(function(sBtn) {
            if (sBtn.getAttribute('data-bound') === '1') return;
            sBtn.setAttribute('data-bound', '1');
            sBtn.addEventListener('click', function() {
                var secId = sBtn.getAttribute('data-section-id') || 'sec_1';
                var secTitle = sBtn.getAttribute('data-section-title') || 'Handbook Section';
                var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
                if (typeof window.__cnmSaveReferenceToDrawer === 'function') {
                    window.__cnmSaveReferenceToDrawer({
                        reference_type: 'handbook_section',
                        source_id: secId,
                        source_title: secTitle,
                        source_context: 'Handbook Section: ' + secTitle,
                        title: 'Handbook: ' + secTitle,
                        timestamp_seconds: ts
                    }, sBtn, '✓ Section saved', 'Save section');
                }
            });
        });
        scopeEl.querySelectorAll('.cnm-btn-ask-hb-section').forEach(function(aBtn) {
            if (aBtn.getAttribute('data-bound') === '1') return;
            aBtn.setAttribute('data-bound', '1');
            aBtn.addEventListener('click', function() {
                var secId = aBtn.getAttribute('data-section-id') || 'sec_1';
                var secTitle = aBtn.getAttribute('data-section-title') || 'Handbook Section';
                var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
                if (typeof window.__cnmOpenDrawerDoubtComposer === 'function') {
                    window.__cnmOpenDrawerDoubtComposer({
                        reference_type: 'handbook_section',
                        source_id: secId,
                        source_title: 'Handbook: ' + secTitle,
                        source_context: 'Handbook Section: ' + secTitle,
                        timestamp_seconds: ts,
                        triggerEl: aBtn
                    });
                }
            });
        });
    }

    function rebuildHandbookViewerFromPayload(handbook) {
        if (!handbook || typeof handbook !== 'object') return false;
        var sections = Array.isArray(handbook.sections) ? handbook.sections : [];
        var hasPdf = Boolean(handbook.has_pdf && (handbook.pdf_download_url || handbook.pdf_url));
        if (!sections.length && !hasPdf) {
            return false;
        }

        // Snapshot previous active section ID and title BEFORE rebuilding DOM
        var prevSnapshot = null;
        if (currentHbSectionId) {
            var oldCard = document.getElementById('hb-section-' + currentHbSectionId);
            prevSnapshot = {
                id: currentHbSectionId,
                title: oldCard ? (oldCard.getAttribute('data-section-title') || '') : ''
            };
        } else {
            try {
                var rawMem = sessionStorage.getItem(HB_SECTION_MEM_KEY);
                if (rawMem) prevSnapshot = JSON.parse(rawMem);
            } catch (e) {}
        }

        var hbTitleEl = document.getElementById('cnm-handbook-reader-title');
        if (hbTitleEl && handbook.title) {
            hbTitleEl.textContent = String(handbook.title);
        }
        var hbSumEl = document.getElementById('cnm-handbook-reader-summary');
        if (hbSumEl) {
            var sumText = String(handbook.summary || handbook.subtitle || '').trim();
            hbSumEl.textContent = sumText;
            hbSumEl.style.display = sumText ? 'block' : 'none';
        }

        var pdfLinkEl = document.getElementById('cnm-handbook-pdf-link');
        if (pdfLinkEl) {
            var dlUrl = String(handbook.pdf_download_url || handbook.pdf_url || '');
            if (hasPdf && dlUrl) {
                pdfLinkEl.href = dlUrl;
                pdfLinkEl.style.display = 'inline-flex';
            } else {
                pdfLinkEl.style.display = 'none';
            }
        }
        var pdfUnavailEl = document.getElementById('cnm-handbook-pdf-unavailable-notice');
        if (pdfUnavailEl) {
            var isPdfUnavail = (handbook.pdf_status === 'unavailable');
            pdfUnavailEl.setAttribute('data-resource-state', isPdfUnavail ? 'unavailable' : 'ready');
            pdfUnavailEl.style.display = isPdfUnavail ? 'block' : 'none';
        }

        var sectionsWrap = document.getElementById('cnm-handbook-sections-wrap');
        var tocCountEl = document.getElementById('cnm-handbook-toc-count');
        var tocNavEl = document.getElementById('cnm-handbook-toc-nav');
        var articleBodyEl = document.getElementById('cnm-handbook-article-body');

        if (!sections.length) {
            if (sectionsWrap) sectionsWrap.style.display = 'none';
            var tabHbOnlyPdf = document.getElementById('tab-handbook');
            if (tabHbOnlyPdf) tabHbOnlyPdf.setAttribute('data-expect-published', '1');
            return true;
        }

        if (sectionsWrap) sectionsWrap.style.display = 'block';
        if (tocCountEl) tocCountEl.textContent = String(sections.length);
        if (tocNavEl) tocNavEl.innerHTML = '';
        if (articleBodyEl) articleBodyEl.innerHTML = '';

        sections.forEach(function(hbSec, sIdx) {
            var secId = String(hbSec.id || ('sec_' + (sIdx + 1)));
            var secTitle = String(hbSec.title || hbSec.heading || ('Section ' + (sIdx + 1)));
            var cleanSecTitle = secTitle.replace(/^\d+\.\s*/, '');
            var rawSecContent = String(hbSec.content || hbSec.body || '');
            var renderedSecHtml = String(hbSec.rendered_html || '');
            var formulaNote = String(hbSec.formula_note || '');
            var keyTakeaway = String(hbSec.key_takeaway || '');

            if (tocNavEl) {
                var tocLink = document.createElement('a');
                tocLink.href = '#hb-section-' + secId;
                tocLink.className = 'btn cnm-hb-toc-link';
                tocLink.setAttribute('data-sec-idx', String(sIdx));
                tocLink.setAttribute('data-section-id', secId);
                tocLink.setAttribute('data-section-title', secTitle);
                tocLink.textContent = (sIdx + 1) + '. ' + cleanSecTitle;
                tocLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    showHandbookSectionNotice('');
                    if (hbSearchInput && hbSearchInput.value) {
                        hbSearchInput.value = '';
                        filterHandbookSections();
                    }
                    setActiveHandbookSection(secId, true, true);
                });
                tocNavEl.appendChild(tocLink);
            }

            if (articleBodyEl) {
                var art = document.createElement('article');
                art.id = 'hb-section-' + secId;
                art.className = 'cnm-handbook-section-card';
                art.setAttribute('data-sec-idx', String(sIdx));
                art.setAttribute('data-section-id', secId);
                art.setAttribute('data-section-title', secTitle);
                art.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 10px; padding: 18px; scroll-margin-top: 90px;';

                var topRow = document.createElement('div');
                topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; margin-bottom: 10px;';

                var h4 = document.createElement('h4');
                h4.className = 'cnm-handbook-section-heading';
                var titleSpan = document.createElement('span');
                titleSpan.textContent = (sIdx + 1) + '. ' + cleanSecTitle;
                h4.appendChild(titleSpan);

                var anchorLink = document.createElement('a');
                anchorLink.href = '#hb-section-' + secId;
                anchorLink.className = 'cnm-hb-section-anchor-link mini';
                anchorLink.setAttribute('data-section-id', secId);
                anchorLink.setAttribute('data-section-title', secTitle);
                anchorLink.setAttribute('aria-label', 'Direct link to section ' + secTitle);
                anchorLink.style.cssText = 'color: #F2B84B; text-decoration: none; font-weight: 600;';
                anchorLink.textContent = '#';
                h4.appendChild(anchorLink);
                topRow.appendChild(h4);

                var btnCol = document.createElement('div');
                btnCol.style.cssText = 'display: flex; gap: 6px; flex-wrap: wrap;';
                var saveBtn = document.createElement('button');
                saveBtn.type = 'button';
                saveBtn.className = 'btn cnm-btn-save-hb-section';
                saveBtn.setAttribute('data-section-id', secId);
                saveBtn.setAttribute('data-section-title', secTitle);
                saveBtn.textContent = 'Save section';
                var askBtn = document.createElement('button');
                askBtn.type = 'button';
                askBtn.className = 'btn cnm-btn-ask-hb-section';
                askBtn.setAttribute('data-section-id', secId);
                askBtn.setAttribute('data-section-title', secTitle);
                askBtn.textContent = 'Ask doubt';
                btnCol.appendChild(saveBtn);
                btnCol.appendChild(askBtn);
                topRow.appendChild(btnCol);
                art.appendChild(topRow);

                var contentDiv = document.createElement('div');
                contentDiv.className = 'cnm-hb-section-content';
                contentDiv.style.cssText = 'color: #BBC7D8; margin-bottom: 10px; overflow-x: auto;';
                if (renderedSecHtml) {
                    contentDiv.innerHTML = renderedSecHtml;
                } else {
                    contentDiv.textContent = rawSecContent;
                }
                art.appendChild(contentDiv);

                var plainBody = (contentDiv.textContent || rawSecContent || '').toLowerCase();
                art.setAttribute('data-search-text', (secTitle + ' ' + plainBody + ' ' + formulaNote + ' ' + keyTakeaway).toLowerCase());

                if (formulaNote) {
                    var fnDiv = document.createElement('div');
                    fnDiv.className = 'cnm-hb-formula-note';
                    fnDiv.textContent = formulaNote;
                    art.appendChild(fnDiv);
                }
                if (keyTakeaway) {
                    var ktDiv = document.createElement('div');
                    ktDiv.className = 'cnm-hb-key-takeaway';
                    var ktStrong = document.createElement('strong');
                    ktStrong.textContent = 'Key Takeaway: ';
                    ktDiv.appendChild(ktStrong);
                    ktDiv.appendChild(document.createTextNode(keyTakeaway));
                    art.appendChild(ktDiv);
                }

                bindHandbookSectionCardActions(art);
                articleBodyEl.appendChild(art);
            }
        });

        if (articleBodyEl && typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(articleBodyEl);
        }

        var tabHb = document.getElementById('tab-handbook');
        if (tabHb) tabHb.setAttribute('data-expect-published', '1');

        restoreHandbookSectionContext(sections, prevSnapshot);
        if (hbSearchInput && hbSearchInput.value) {
            filterHandbookSections();
        }
        return true;
    }

    function refreshLessonSupplements(resourceType, isManualRefresh) {
        var reqSeq = (supplementRequestSeq[resourceType] || 0) + 1;
        supplementRequestSeq[resourceType] = reqSeq;

        var tabEl = document.getElementById('tab-' + resourceType);
        var expectPub = tabEl ? (tabEl.getAttribute('data-expect-published') || '0') : '0';
        var contentWrap = getResourceContentWrap(resourceType);
        if (isManualRefresh || !contentWrap) {
            renderResourceLiveBanner(
                resourceType,
                'loading',
                'Loading resource...',
                'Checking latest availability and access for this lesson resource.',
                false
            );
        }
        var suppUrl = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/supplements?resource=' + encodeURIComponent(resourceType) + '&expect_published=' + encodeURIComponent(expectPub) + (isPreviewMode ? '&preview=1' : '') + '&_t=' + Date.now();
        return fetch(suppUrl, {
            method: 'GET',
            headers: { 'X-WP-Nonce': restNonce }
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { status: res.status, ok: res.ok, data: d };
            });
        })
        .then(function(r) {
            if (supplementRequestSeq[resourceType] !== reqSeq) {
                return; // Out-of-order stale response ignored
            }
            if (r.status === 401) {
                renderResourceLiveBanner(
                    resourceType,
                    'session_expired',
                    'Session expired.',
                    'Your login session has expired. Please sign in again to view this lesson resource.',
                    true
                );
                return;
            }
            if (r.status === 403) {
                if (r.data && r.data.error === 'unpublished') {
                    renderResourceLiveBanner(
                        resourceType,
                        'unpublished',
                        'This resource was unpublished after the page was opened.',
                        'This lesson or resource is no longer published. Return to the chapter map or continue with other available resources.',
                        false
                    );
                } else {
                    renderResourceLiveBanner(
                        resourceType,
                        'access_removed',
                        'Access removed.',
                        'Your entitlement for this course or resource is no longer active.',
                        true
                    );
                }
                return;
            }
            if (r.status === 404) {
                renderResourceLiveBanner(
                    resourceType,
                    'unpublished',
                    'This resource was unpublished after the page was opened.',
                    'This lesson or resource is no longer published.',
                    false
                );
                return;
            }
            if (!r.ok || r.status >= 500 || !r.data || !r.data.success) {
                renderResourceLiveBanner(
                    resourceType,
                    'network_error',
                    'Network or server failure.',
                    'Could not verify or load this lesson resource due to a temporary server or connection error.',
                    true
                );
                return;
            }

            var statusKey = resourceType === 'visuals'
                ? 'visuals_status'
                : (resourceType === 'formula-chart' ? 'formula_chart_status' : 'handbook_status');
            var resStatus = r.data[statusKey] || 'none';
            var resState = r.data.resource_state || resStatus;

            if (resState === 'unpublished' || (resStatus === 'none' && expectPub === '1')) {
                renderResourceLiveBanner(
                    resourceType,
                    'unpublished',
                    'This resource was unpublished after the page was opened.',
                    'This resource has been unpublished since you opened the lesson.',
                    false
                );
                return;
            }
            if (resStatus === 'unavailable' || resState === 'unavailable') {
                renderResourceLiveBanner(
                    resourceType,
                    'unavailable',
                    'Resource unavailable.',
                    'This resource is published for this lesson, but its file or content is currently unavailable.',
                    true
                );
                return;
            }
            if (resStatus === 'none') {
                renderResourceLiveBanner(
                    resourceType,
                    'no_resource_published',
                    'No resource published.',
                    'No ' + resourceType.replace('-', ' ') + ' resource has been published for this lesson yet.',
                    false
                );
                return;
            }

            // Rebuild DOM from fresh authoritative payload before reporting ready
            var renderedOk = false;
            if (resourceType === 'visuals') {
                renderedOk = rebuildVisualsViewerFromPayload(r.data.visuals || [], r.data.unavailable_visuals || []);
            } else if (resourceType === 'formula-chart') {
                renderedOk = rebuildFormulaViewerFromPayload(r.data.formula_chart || null);
            } else if (resourceType === 'handbook') {
                renderedOk = rebuildHandbookViewerFromPayload(r.data.handbook || null);
            }

            if (!renderedOk) {
                renderResourceLiveBanner(
                    resourceType,
                    'unavailable',
                    'Resource unavailable.',
                    'This resource is published for this lesson, but no valid content could be rendered.',
                    true
                );
                return;
            }

            renderResourceLiveBanner(resourceType, 'ready', '', '', false);
        })
        .catch(function() {
            if (supplementRequestSeq[resourceType] !== reqSeq) {
                return;
            }
            renderResourceLiveBanner(
                resourceType,
                'network_error',
                'Network or server failure.',
                'Could not reach the server to load this lesson resource. Check your connection and retry.',
                true
            );
        });
    }
    window.cnmRefreshLessonSupplements = refreshLessonSupplements;
    document.querySelectorAll('.cnm-btn-refresh-supplement').forEach(function(rBtn) {
        rBtn.addEventListener('click', function() {
            var resType = rBtn.getAttribute('data-resource') || 'handbook';
            refreshLessonSupplements(resType, true);
        });
    });

    // Lesson Outline Timestamp Seek Buttons
    document.querySelectorAll('.cnm-outline-seek-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var ts = parseInt(btn.getAttribute('data-timestamp') || '0', 10);
            if (!isNaN(ts) && video) {
                seekVideoClamped(ts, false);
            }
        });
    });

    // "Ask about this moment" direct action button
    function openContextualDoubtAtCurrentMoment(prefillPrefix) {
        var hasPending = restoreDoubtState();
        if (!hasPending && !pendingDoubt) {
            capturedDoubtTimestamp = video ? Math.floor(video.currentTime || 0) : 0;
            if (lockedTimeSpan) lockedTimeSpan.textContent = formatTime(capturedDoubtTimestamp);
            if (prefillPrefix && titleInput && !titleInput.value) {
                titleInput.value = prefillPrefix;
            }
        }
        if (doubtFormBox) {
            doubtFormBox.style.display = 'block';
        }
        var previewTimeEl = document.getElementById('cnm-doubt-preview-time');
        if (previewTimeEl) previewTimeEl.textContent = formatTime(capturedDoubtTimestamp);
        saveDoubtDraft();
        var doubtCard = document.getElementById('cnm-doubt-card');
        if (doubtCard) doubtCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (titleInput && !titleInput.readOnly) titleInput.focus();
    }

    var btnAskMoment = document.getElementById('cnm-btn-ask-moment');
    if (btnAskMoment) {
        btnAskMoment.addEventListener('click', function() {
            openContextualDoubtAtCurrentMoment('');
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            if (typeof window.__cnmOpenDrawerDoubtComposer === 'function') {
                window.__cnmOpenDrawerDoubtComposer({
                    reference_type: 'video_moment',
                    source_id: 't_' + ts,
                    source_title: (CFG.lessonTitle || 'Lesson') + ' @ ' + formatTime(ts),
                    source_context: 'Video moment at ' + formatTime(ts),
                    timestamp_seconds: ts,
                    triggerEl: btnAskMoment
                });
            }
        });
    }

    // Explicit Share Preview Button before Faculty Submission
    var btnPreviewDoubt = document.getElementById('cnm-btn-preview-doubt');
    var sharePreviewBox = document.getElementById('cnm-doubt-share-preview-box');
    if (btnPreviewDoubt && sharePreviewBox) {
        btnPreviewDoubt.addEventListener('click', function() {
            var isShown = sharePreviewBox.style.display === 'block';
            if (isShown) {
                sharePreviewBox.style.display = 'none';
                btnPreviewDoubt.textContent = 'Preview Share';
            } else {
                var pTime = document.getElementById('cnm-doubt-preview-time');
                var pTitle = document.getElementById('cnm-doubt-preview-title');
                var pBody = document.getElementById('cnm-doubt-preview-body');
                if (pTime) pTime.textContent = formatTime(capturedDoubtTimestamp);
                if (pTitle) pTitle.textContent = (titleInput && titleInput.value.trim()) ? titleInput.value.trim() : '(Untitled question)';
                if (pBody) pBody.textContent = (contentInput && contentInput.value.trim()) ? contentInput.value.trim() : '(No question details entered yet)';
                sharePreviewBox.style.display = 'block';
                btnPreviewDoubt.textContent = 'Hide Preview';
            }
        });
    }

    // Concept Visual / Diagram Viewer (Zoom, Pan, Pointer Drag, Reset, Switcher, Error State, Memory)
    var visualStage = document.getElementById('cnm-visual-stage');
    var visualImg = document.getElementById('cnm-visual-stage-img');
    var visualErrorState = document.getElementById('cnm-visual-error-state');
    var btnRetryVisualImg = document.getElementById('cnm-btn-retry-visual-img');
    var visualZoomReadout = document.getElementById('cnm-visual-zoom-readout');
    var btnZoomIn = document.getElementById('cnm-visual-zoom-in');
    var btnZoomOut = document.getElementById('cnm-visual-zoom-out');
    var btnZoomReset = document.getElementById('cnm-visual-zoom-reset');
    var btnPanLeft = document.getElementById('cnm-visual-pan-left');
    var btnPanUp = document.getElementById('cnm-visual-pan-up');
    var btnPanDown = document.getElementById('cnm-visual-pan-down');
    var btnPanRight = document.getElementById('cnm-visual-pan-right');
    var visualZoom = 1;
    var visualPanX = 0;
    var visualPanY = 0;
    var VISUAL_MEM_KEY = 'cnm-active-visual:' + studentId + ':' + lessonId;

    function applyVisualTransform() {
        if (!visualImg) return;
        visualImg.style.transform = 'translate(' + visualPanX + 'px, ' + visualPanY + 'px) scale(' + visualZoom + ')';
        if (visualZoomReadout) visualZoomReadout.textContent = Math.round(visualZoom * 100) + '%';
    }
    if (visualImg) {
        visualImg.addEventListener('error', function() {
            visualImg.style.display = 'none';
            if (visualErrorState) {
                visualErrorState.style.display = 'block';
                visualErrorState.setAttribute('data-resource-state', 'unavailable');
            }
        });
        visualImg.addEventListener('load', function() {
            visualImg.style.display = 'block';
            if (visualErrorState) {
                visualErrorState.style.display = 'none';
            }
        });
    }
    if (btnRetryVisualImg && visualImg) {
        btnRetryVisualImg.addEventListener('click', function() {
            var currentSrc = visualImg.getAttribute('src') || '';
            if (!currentSrc) return;
            var sep = currentSrc.indexOf('?') === -1 ? '?' : '&';
            var baseSrc = currentSrc.replace(/([?&])_retry=\d+/, '');
            visualImg.src = baseSrc + sep + '_retry=' + Date.now();
        });
    }
    if (btnZoomIn) {
        btnZoomIn.addEventListener('click', function() {
            visualZoom = Math.min(3, Math.round((visualZoom + 0.25) * 100) / 100);
            applyVisualTransform();
        });
    }
    if (btnZoomOut) {
        btnZoomOut.addEventListener('click', function() {
            visualZoom = Math.max(0.5, Math.round((visualZoom - 0.25) * 100) / 100);
            applyVisualTransform();
        });
    }
    if (btnZoomReset) {
        btnZoomReset.addEventListener('click', function() {
            visualZoom = 1;
            visualPanX = 0;
            visualPanY = 0;
            applyVisualTransform();
        });
    }
    if (btnPanLeft) {
        btnPanLeft.addEventListener('click', function() {
            visualPanX += 32;
            applyVisualTransform();
        });
    }
    if (btnPanRight) {
        btnPanRight.addEventListener('click', function() {
            visualPanX -= 32;
            applyVisualTransform();
        });
    }
    if (btnPanUp) {
        btnPanUp.addEventListener('click', function() {
            visualPanY += 32;
            applyVisualTransform();
        });
    }
    if (btnPanDown) {
        btnPanDown.addEventListener('click', function() {
            visualPanY -= 32;
            applyVisualTransform();
        });
    }
    if (visualStage) {
        var isDraggingVisual = false;
        var dragStartX = 0;
        var dragStartY = 0;
        var dragOriginPanX = 0;
        var dragOriginPanY = 0;

        visualStage.addEventListener('pointerdown', function(e) {
            if (e.target && e.target.closest('button')) return;
            isDraggingVisual = true;
            dragStartX = e.clientX;
            dragStartY = e.clientY;
            dragOriginPanX = visualPanX;
            dragOriginPanY = visualPanY;
            visualStage.style.cursor = 'grabbing';
            if (visualStage.setPointerCapture && e.pointerId !== undefined) {
                try { visualStage.setPointerCapture(e.pointerId); } catch (err) {}
            }
        });
        visualStage.addEventListener('pointermove', function(e) {
            if (!isDraggingVisual) return;
            visualPanX = Math.round(dragOriginPanX + (e.clientX - dragStartX));
            visualPanY = Math.round(dragOriginPanY + (e.clientY - dragStartY));
            applyVisualTransform();
        });
        var stopVisualDrag = function(e) {
            if (!isDraggingVisual) return;
            isDraggingVisual = false;
            visualStage.style.cursor = 'grab';
            if (visualStage.releasePointerCapture && e && e.pointerId !== undefined) {
                try { visualStage.releasePointerCapture(e.pointerId); } catch (err) {}
            }
        };
        visualStage.addEventListener('pointerup', stopVisualDrag);
        visualStage.addEventListener('pointercancel', stopVisualDrag);

        visualStage.addEventListener('keydown', function(e) {
            var handled = true;
            if (e.key === '+' || e.key === '=') {
                visualZoom = Math.min(3, Math.round((visualZoom + 0.25) * 100) / 100);
            } else if (e.key === '-' || e.key === '_') {
                visualZoom = Math.max(0.5, Math.round((visualZoom - 0.25) * 100) / 100);
            } else if (e.key === '0') {
                visualZoom = 1; visualPanX = 0; visualPanY = 0;
            } else if (e.key === 'ArrowLeft') {
                visualPanX += 24;
            } else if (e.key === 'ArrowRight') {
                visualPanX -= 24;
            } else if (e.key === 'ArrowUp') {
                visualPanY += 24;
            } else if (e.key === 'ArrowDown') {
                visualPanY -= 24;
            } else {
                handled = false;
            }
            if (handled) {
                e.preventDefault();
                e.stopPropagation();
                applyVisualTransform();
            }
        });
    }
    function selectConceptVisualButton(vBtn, persistChoice) {
        if (!vBtn) return;
        document.querySelectorAll('.cnm-visual-select-btn').forEach(function(b) {
            b.classList.remove('primary');
            b.setAttribute('aria-pressed', 'false');
        });
        vBtn.classList.add('primary');
        vBtn.setAttribute('aria-pressed', 'true');
        if (visualErrorState) visualErrorState.style.display = 'none';
        if (visualImg) {
            visualImg.style.display = 'block';
            visualImg.src = vBtn.getAttribute('data-url') || '';
            visualImg.alt = vBtn.getAttribute('data-alt') || 'Concept diagram';
        }
        var badge = document.getElementById('cnm-visual-viewer-badge');
        var title = document.getElementById('cnm-visual-viewer-title');
        var cap = document.getElementById('cnm-visual-viewer-caption');
        var altDesc = document.getElementById('cnm-visual-viewer-alt-desc');
        var altSpan = document.getElementById('cnm-visual-viewer-alt-text');
        var newAlt = vBtn.getAttribute('data-alt') || '';
        var newCap = vBtn.getAttribute('data-caption') || '';
        if (badge) badge.textContent = vBtn.getAttribute('data-label') || 'Concept Diagram';
        if (title) title.textContent = vBtn.getAttribute('data-title') || '';
        if (cap) cap.textContent = newCap || ('Diagram description: ' + newAlt);
        if (altSpan) altSpan.textContent = newAlt || vBtn.getAttribute('data-title') || 'Concept diagram';
        if (altDesc) {
            if (newAlt && newCap && newAlt !== newCap) {
                altDesc.textContent = 'Accessible description: ' + newAlt;
                altDesc.style.display = 'block';
            } else {
                altDesc.style.display = 'none';
            }
        }
        visualZoom = 1; visualPanX = 0; visualPanY = 0;
        applyVisualTransform();
        if (persistChoice !== false) {
            try {
                sessionStorage.setItem(VISUAL_MEM_KEY, vBtn.getAttribute('data-visual-id') || '');
            } catch (e) {}
        }
    }
    document.querySelectorAll('.cnm-visual-select-btn').forEach(function(vBtn) {
        vBtn.addEventListener('click', function() {
            selectConceptVisualButton(vBtn, true);
        });
    });
    try {
        var initUrlVisualId = '';
        try {
            var initVParams = new URLSearchParams(window.location.search);
            initUrlVisualId = initVParams.get('visual_id') || initVParams.get('visual') || '';
        } catch (e) {}
        var rememberedVisualId = initUrlVisualId || sessionStorage.getItem(VISUAL_MEM_KEY);
        if (rememberedVisualId) {
            var remVisualBtn = document.querySelector('.cnm-visual-select-btn[data-visual-id="' + rememberedVisualId.replace(/"/g, '\\"') + '"]');
            if (remVisualBtn) {
                selectConceptVisualButton(remVisualBtn, Boolean(initUrlVisualId));
            }
        }
    } catch (e) {}

    // Handbook View: Text Size, Search, TOC/Section Memory, Prev/Next Section, Save Section, Contextual Doubt, & Return
    var hbArticleBody = document.getElementById('cnm-handbook-article-body');
    var HB_FONTSIZE_KEY = 'cnm-hb-fontsize:' + studentId;
    var HB_SECTION_MEM_KEY = 'cnm-hb-active-section:' + studentId + ':' + lessonId;

    function applyHandbookFontSize(sizeVal, persist) {
        var cleanSize = (sizeVal === '15px' || sizeVal === '16px' || sizeVal === '18px' || sizeVal === '13px' || sizeVal === '17px') ? sizeVal : '16px';
        if (cleanSize === '13px') cleanSize = '15px';
        if (cleanSize === '17px') cleanSize = '18px';
        document.querySelectorAll('.cnm-hb-fontsize-btn').forEach(function(b) {
            var isMatch = (b.getAttribute('data-size') === cleanSize);
            b.classList.toggle('primary', isMatch);
            b.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
        });
        if (hbArticleBody) {
            hbArticleBody.style.fontSize = cleanSize;
        }
        if (persist !== false) {
            try { localStorage.setItem(HB_FONTSIZE_KEY, cleanSize); } catch (e) {}
        }
    }
    document.querySelectorAll('.cnm-hb-fontsize-btn').forEach(function(fBtn) {
        fBtn.addEventListener('click', function() {
            applyHandbookFontSize(fBtn.getAttribute('data-size') || '16px', true);
        });
    });
    try {
        var savedHbSize = localStorage.getItem(HB_FONTSIZE_KEY);
        if (savedHbSize) applyHandbookFontSize(savedHbSize, false);
    } catch (e) {}

    var hbSearchInput = document.getElementById('cnm-handbook-search-input');
    var hbSearchCount = document.getElementById('cnm-handbook-search-count');
    var hbNoMatches = document.getElementById('cnm-handbook-no-matches');
    var hbClearBtn = document.getElementById('cnm-btn-clear-handbook-search');
    var hbEditBtn = document.getElementById('cnm-btn-edit-handbook-search');
    function filterHandbookSections() {
        if (!hbSearchInput) return;
        var q = hbSearchInput.value.trim().toLowerCase();
        var cards = document.querySelectorAll('.cnm-handbook-section-card');
        var matchCount = 0;
        cards.forEach(function(card) {
            var hay = (card.getAttribute('data-search-text') || '').toLowerCase();
            var match = !q || hay.indexOf(q) !== -1;
            card.style.display = match ? 'block' : 'none';
            if (match) matchCount++;
        });
        if (hbSearchCount) {
            hbSearchCount.textContent = q ? (matchCount + ' of ' + cards.length + ' sections match') : '';
        }
        if (hbNoMatches) {
            hbNoMatches.style.display = (q && matchCount === 0) ? 'block' : 'none';
        }
    }
    if (hbSearchInput) hbSearchInput.addEventListener('input', filterHandbookSections);
    if (hbClearBtn && hbSearchInput) {
        hbClearBtn.addEventListener('click', function() {
            hbSearchInput.value = '';
            filterHandbookSections();
            hbSearchInput.focus();
        });
    }
    if (hbEditBtn && hbSearchInput) {
        hbEditBtn.addEventListener('click', function() {
            hbSearchInput.focus();
            if (hbSearchInput.select) hbSearchInput.select();
        });
    }

    var hbSectionNotice = document.getElementById('cnm-handbook-section-notice');
    var hbPrevBtn = document.getElementById('cnm-hb-prev-section');
    var hbNextBtn = document.getElementById('cnm-hb-next-section');
    var hbActiveIndicator = document.getElementById('cnm-hb-active-section-indicator');
    var currentHbSectionId = '';

    function showHandbookSectionNotice(msg) {
        if (!hbSectionNotice) return;
        if (!msg) {
            hbSectionNotice.style.display = 'none';
            hbSectionNotice.textContent = '';
            return;
        }
        hbSectionNotice.textContent = msg;
        hbSectionNotice.style.display = 'block';
    }

    function getHandbookSectionCards() {
        return Array.prototype.slice.call(document.querySelectorAll('.cnm-handbook-section-card'));
    }

    function setActiveHandbookSection(sectionId, scrollIntoView, persistMemory) {
        var cards = getHandbookSectionCards();
        if (!cards.length) return false;
        var targetIndex = -1;
        for (var i = 0; i < cards.length; i++) {
            if (cards[i].getAttribute('data-section-id') === sectionId) {
                targetIndex = i;
                break;
            }
        }
        if (targetIndex === -1) return false;

        var targetCard = cards[targetIndex];
        var secTitle = targetCard.getAttribute('data-section-title') || ('Section ' + (targetIndex + 1));
        currentHbSectionId = sectionId;

        cards.forEach(function(c, idx) {
            c.style.borderColor = (idx === targetIndex) ? 'rgba(242,184,75,0.65)' : '#2B3B52';
            c.setAttribute('data-active-section', (idx === targetIndex) ? '1' : '0');
        });
        document.querySelectorAll('.cnm-hb-toc-link').forEach(function(link) {
            var isAct = link.getAttribute('data-section-id') === sectionId;
            link.classList.remove('primary');
            link.style.borderColor = isAct ? '#F2B84B' : '#2B3B52';
            link.style.background = isAct ? 'rgba(242,184,75,0.14)' : 'rgba(22,34,56,0.7)';
            link.style.color = isAct ? '#F2B84B' : '#F4F7FC';
            link.setAttribute('aria-current', isAct ? 'location' : 'false');
        });
        if (hbActiveIndicator) {
            var cleanIndTitle = secTitle.replace(/^\d+\.\s*/, '');
            hbActiveIndicator.textContent = 'Section ' + (targetIndex + 1) + ' of ' + cards.length + ' · ' + cleanIndTitle;
        }
        if (hbPrevBtn) {
            hbPrevBtn.disabled = (targetIndex <= 0);
        }
        if (hbNextBtn) {
            hbNextBtn.disabled = (targetIndex >= cards.length - 1);
        }
        if (persistMemory !== false) {
            try {
                sessionStorage.setItem(HB_SECTION_MEM_KEY, JSON.stringify({
                    id: sectionId,
                    title: secTitle
                }));
            } catch (e) {}
            if (window.history && window.history.replaceState) {
                var activePane = document.getElementById('pane-handbook');
                if (activePane && activePane.style.display !== 'none') {
                    window.history.replaceState(null, '', '#hb-section-' + sectionId);
                }
            }
        }
        if (scrollIntoView && targetCard.scrollIntoView) {
            targetCard.scrollIntoView({ behavior: 'auto', block: 'nearest' });
        }
        return true;
    }

    document.querySelectorAll('.cnm-hb-toc-link').forEach(function(link) {
        link.addEventListener('click', function(e) {
            e.preventDefault();
            var secId = link.getAttribute('data-section-id') || '';
            showHandbookSectionNotice('');
            if (hbSearchInput && hbSearchInput.value) {
                hbSearchInput.value = '';
                filterHandbookSections();
            }
            setActiveHandbookSection(secId, true, true);
        });
    });

    if (hbPrevBtn) {
        hbPrevBtn.addEventListener('click', function() {
            var cards = getHandbookSectionCards();
            var idx = cards.findIndex(function(c) { return c.getAttribute('data-section-id') === currentHbSectionId; });
            if (idx > 0) {
                showHandbookSectionNotice('');
                setActiveHandbookSection(cards[idx - 1].getAttribute('data-section-id') || '', true, true);
            }
        });
    }
    if (hbNextBtn) {
        hbNextBtn.addEventListener('click', function() {
            var cards = getHandbookSectionCards();
            var idx = cards.findIndex(function(c) { return c.getAttribute('data-section-id') === currentHbSectionId; });
            if (idx >= 0 && idx < cards.length - 1) {
                showHandbookSectionNotice('');
                setActiveHandbookSection(cards[idx + 1].getAttribute('data-section-id') || '', true, true);
            }
        });
    }

    function restoreHandbookSectionContext(liveSectionsOpt, prevSnapshotOpt) {
        var cards = getHandbookSectionCards();
        if (!cards.length) return;

        var requestedHashId = '';
        if (window.location.hash && window.location.hash.indexOf('#hb-section-') === 0) {
            requestedHashId = decodeURIComponent(window.location.hash.substring('#hb-section-'.length));
        }
        var requestedUrlSectionId = '';
        try {
            var hbUrlParams = new URLSearchParams(window.location.search);
            requestedUrlSectionId = hbUrlParams.get('section_id') || hbUrlParams.get('section') || '';
        } catch (e) {}
        var rememberedObj = prevSnapshotOpt || null;
        if (!rememberedObj) {
            try {
                var rawMem = sessionStorage.getItem(HB_SECTION_MEM_KEY);
                if (rawMem) rememberedObj = JSON.parse(rawMem);
            } catch (e) {}
        }

        var targetId = requestedUrlSectionId || requestedHashId || ((rememberedObj && rememberedObj.id) ? String(rememberedObj.id) : '');
        var rememberedTitle = (!requestedUrlSectionId && rememberedObj && rememberedObj.title) ? String(rememberedObj.title) : '';

        if (Array.isArray(liveSectionsOpt) && targetId) {
            var liveMatch = null;
            for (var i = 0; i < liveSectionsOpt.length; i++) {
                if (String(liveSectionsOpt[i].id || '') === targetId) {
                    liveMatch = liveSectionsOpt[i];
                    break;
                }
            }
            if (!liveMatch) {
                showHandbookSectionNotice('The section you were viewing is no longer available in this Handbook. Showing the first available section.');
                setActiveHandbookSection(cards[0].getAttribute('data-section-id') || '', false, true);
                return;
            }
            var liveTitle = String(liveMatch.title || liveMatch.heading || '');
            if (rememberedTitle && liveTitle && rememberedTitle !== liveTitle) {
                showHandbookSectionNotice('Section heading updated to: "' + liveTitle + '".');
            } else {
                showHandbookSectionNotice('');
            }
            setActiveHandbookSection(targetId, false, true);
            return;
        }

        if (targetId) {
            var foundInDom = setActiveHandbookSection(targetId, Boolean(requestedHashId || requestedUrlSectionId), Boolean(requestedUrlSectionId));
            if (!foundInDom) {
                showHandbookSectionNotice('The section you were viewing is no longer available in this Handbook. Showing the first available section.');
                setActiveHandbookSection(cards[0].getAttribute('data-section-id') || '', false, true);
            } else if (rememberedTitle && !Array.isArray(liveSectionsOpt)) {
                var matchedCard = document.getElementById('hb-section-' + targetId);
                var currentDomTitle = matchedCard ? (matchedCard.getAttribute('data-section-title') || '') : '';
                if (currentDomTitle && currentDomTitle !== rememberedTitle) {
                    showHandbookSectionNotice('Section heading updated to: "' + currentDomTitle + '".');
                    setActiveHandbookSection(targetId, false, true);
                }
            }
        } else {
            setActiveHandbookSection(cards[0].getAttribute('data-section-id') || '', false, false);
        }
    }

    restoreHandbookSectionContext(null, null);
    if (window.location.hash && window.location.hash.indexOf('#hb-section-') === 0) {
        switchLessonTab('handbook', true);
    }

    bindHandbookSectionCardActions(document.getElementById('cnm-handbook-article-body'));


    // ------------------------------------------------------------------
    // RECONNECT Slice 3: Saved Moments & Doubts Contextual Drawer Controller,
    // Saved References (4 Types), Private Doubt Drafts, Explicit Submission,
    // Replies & Resolution, and Save / Submission Recovery
    // ------------------------------------------------------------------
    var reconnectDrawer = document.getElementById('cnm-reconnect-drawer');
    var workspaceMain = document.getElementById('cnm-lesson-workspace-main');
    var btnOpenDrawer = document.getElementById('cnm-btn-open-reconnect-drawer');
    var btnCloseDrawer = document.getElementById('cnm-btn-close-reconnect-drawer');
    var unsavedGuardBox = document.getElementById('cnm-drawer-unsaved-close-guard');
    var btnGuardKeep = document.getElementById('cnm-btn-guard-keep-editing');
    var btnGuardSaveClose = document.getElementById('cnm-btn-guard-save-and-close');
    var btnGuardDiscardClose = document.getElementById('cnm-btn-guard-discard-and-close');

    var isReconnectDrawerOpen = false;
    var drawerReturnFocusEl = null;
    var currentDrawerFilter = 'all';

    // Account- and draft-scoped browser recovery storage
    var S3_RECOVERY_PREFIX = 'cnm-s3-doubt-recovery:';
    var S3_OWN_PREFIX = S3_RECOVERY_PREFIX + studentId + ':';
    var S3_UNCERTAIN_KEY = S3_OWN_PREFIX + lessonId + ':uncertain';
    try {
        for (var sIdx = sessionStorage.length - 1; sIdx >= 0; sIdx--) {
            var sKey = sessionStorage.key(sIdx);
            if (!sKey) continue;
            if (sKey.indexOf(S3_RECOVERY_PREFIX) === 0 && sKey.indexOf(S3_OWN_PREFIX) !== 0) {
                sessionStorage.removeItem(sKey);
            }
        }
    } catch (e) {}

    function showDrawerRecoveryBanner(titleText, msgText, showCopyBtn, copyPayloadText) {
        var banner = document.getElementById('cnm-drawer-doubt-recovery-banner');
        var titleEl = document.getElementById('cnm-drawer-recovery-title');
        var msgEl = document.getElementById('cnm-drawer-recovery-message');
        var copyBtn = document.getElementById('cnm-btn-copy-expired-draft');
        var fallbackArea = document.getElementById('cnm-expired-draft-copy-fallback');
        if (!banner) return;
        if (titleEl) titleEl.textContent = titleText || 'Notice';
        if (msgEl) msgEl.textContent = msgText || '';
        if (copyBtn) {
            copyBtn.style.display = showCopyBtn ? 'inline-flex' : 'none';
            copyBtn.setAttribute('data-copy-text', copyPayloadText || '');
        }
        if (fallbackArea) {
            fallbackArea.value = copyPayloadText || '';
            fallbackArea.style.display = 'none';
        }
        banner.style.display = 'block';
    }

    function hideDrawerRecoveryBanner() {
        var banner = document.getElementById('cnm-drawer-doubt-recovery-banner');
        var fallbackArea = document.getElementById('cnm-expired-draft-copy-fallback');
        if (banner) banner.style.display = 'none';
        if (fallbackArea) fallbackArea.style.display = 'none';
    }

    var btnDismissRecovery = document.getElementById('cnm-btn-dismiss-recovery-banner');
    if (btnDismissRecovery) {
        btnDismissRecovery.addEventListener('click', hideDrawerRecoveryBanner);
    }

    var btnCopyExpiredDraft = document.getElementById('cnm-btn-copy-expired-draft');
    if (btnCopyExpiredDraft) {
        btnCopyExpiredDraft.addEventListener('click', function() {
            var fallbackArea = document.getElementById('cnm-expired-draft-copy-fallback');
            var msgEl = document.getElementById('cnm-drawer-recovery-message');
            var textToCopy = btnCopyExpiredDraft.getAttribute('data-copy-text') || '';
            if (!textToCopy) {
                var tEl = document.getElementById('cnm-drawer-doubt-title');
                var nEl = document.getElementById('cnm-drawer-doubt-context-note');
                textToCopy = (tEl ? tEl.value : '') + (nEl && nEl.value ? ('\n\nContext: ' + nEl.value) : '');
            }
            if (window.__cnmSimulateClipboardFailure || !navigator.clipboard || typeof navigator.clipboard.writeText !== 'function') {
                if (fallbackArea) {
                    fallbackArea.value = textToCopy;
                    fallbackArea.style.display = 'block';
                    fallbackArea.focus();
                    if (fallbackArea.select) fallbackArea.select();
                }
                if (msgEl) {
                    msgEl.textContent = 'Automatic clipboard copy was blocked or unavailable. Your full draft is selected in the box below so you can copy it manually.';
                }
                return;
            }
            navigator.clipboard.writeText(textToCopy).then(function() {
                if (msgEl) {
                    msgEl.textContent = '✓ Your draft text has been copied to the clipboard.';
                }
            }).catch(function() {
                if (fallbackArea) {
                    fallbackArea.value = textToCopy;
                    fallbackArea.style.display = 'block';
                    fallbackArea.focus();
                    if (fallbackArea.select) fallbackArea.select();
                }
                if (msgEl) {
                    msgEl.textContent = 'Automatic clipboard copy failed. Your full draft is selected in the box below so you can copy it manually.';
                }
            });
        });
    }

    function safeWriteRecoveryStorage(subKey, obj) {
        try {
            if (window.__cnmSimulateStorageUnavailable) {
                throw new Error('Storage disabled');
            }
            sessionStorage.setItem(S3_OWN_PREFIX + lessonId + ':' + subKey, JSON.stringify(obj));
            return true;
        } catch (e) {
            showDrawerRecoveryBanner(
                'Browser draft recovery storage is unavailable',
                'Local browser storage could not be accessed. Your text remains editable in this window; please save or copy your draft before leaving the page.',
                true,
                (obj && obj.title ? obj.title : '') + (obj && obj.context_note ? ('\n\nContext: ' + obj.context_note) : '')
            );
            return false;
        }
    }

    function safeReadRecoveryStorage(subKey) {
        try {
            if (window.__cnmSimulateStorageUnavailable) {
                return null;
            }
            var raw = sessionStorage.getItem(S3_OWN_PREFIX + lessonId + ':' + subKey);
            return raw ? JSON.parse(raw) : null;
        } catch (e) {
            return null;
        }
    }

    function safeRemoveRecoveryStorage(subKey) {
        try {
            sessionStorage.removeItem(S3_OWN_PREFIX + lessonId + ':' + subKey);
        } catch (e) {}
    }

    function getDrawerFocusableControls() {
        if (!reconnectDrawer || !isReconnectDrawerOpen) return [];
        var candidates = reconnectDrawer.querySelectorAll(
            'button:not([disabled]), [href], input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
        );
        var visible = [];
        candidates.forEach(function(el) {
            if (el.offsetWidth > 0 || el.offsetHeight > 0 || el.getClientRects().length > 0) {
                var style = window.getComputedStyle(el);
                if (style.display !== 'none' && style.visibility !== 'hidden') {
                    visible.push(el);
                }
            }
        });
        return visible;
    }

    function switchDrawerTab(tabName) {
        var target = (tabName === 'doubts') ? 'doubts' : 'moments';
        document.querySelectorAll('.cnm-drawer-tab-btn').forEach(function(b) {
            var isMatch = (b.getAttribute('data-drawer-tab') === target);
            b.classList.toggle('primary', isMatch);
            b.setAttribute('aria-selected', isMatch ? 'true' : 'false');
        });
        var mPane = document.getElementById('cnm-drawer-pane-moments');
        var dPane = document.getElementById('cnm-drawer-pane-doubts');
        if (mPane) mPane.style.display = (target === 'moments') ? 'block' : 'none';
        if (dPane) dPane.style.display = (target === 'doubts') ? 'block' : 'none';
    }

    function openReconnectDrawer(activeTab, triggerEl, focusTargetSelector) {
        if (!reconnectDrawer) return;
        // Mutual exclusion with mobile navigation drawer (#cnm-mobile-drawer)
        var mobileNavDrawer = document.getElementById('cnm-mobile-drawer');
        var mobileNavCloseBtn = document.getElementById('cnm-mobile-drawer-close');
        if (mobileNavDrawer && !mobileNavDrawer.hasAttribute('hidden')) {
            if (mobileNavCloseBtn) mobileNavCloseBtn.click();
        }

        if (!isReconnectDrawerOpen) {
            drawerReturnFocusEl = triggerEl || document.activeElement || btnOpenDrawer;
        }
        // Opening the drawer pauses active video playback cleanly without altering currentTime
        if (video && !video.paused) {
            video.pause();
        }

        isReconnectDrawerOpen = true;
        if (workspaceMain) {
            workspaceMain.setAttribute('inert', '');
            workspaceMain.inert = true;
            workspaceMain.setAttribute('aria-hidden', 'true');
        }
        document.body.classList.add('cnm-reconnect-drawer-open');
        document.body.style.overflow = 'hidden';

        reconnectDrawer.removeAttribute('hidden');
        reconnectDrawer.removeAttribute('inert');
        reconnectDrawer.inert = false;
        reconnectDrawer.setAttribute('aria-hidden', 'false');
        reconnectDrawer.setAttribute('aria-modal', 'true');
        reconnectDrawer.classList.add('is-open');
        reconnectDrawer.style.display = 'flex';

        if (activeTab) {
            switchDrawerTab(activeTab);
        }

        var targetFocus = focusTargetSelector ? reconnectDrawer.querySelector(focusTargetSelector) : null;
        if (!targetFocus || targetFocus.offsetParent === null) {
            targetFocus = btnCloseDrawer || getDrawerFocusableControls()[0] || reconnectDrawer;
        }
        if (targetFocus && typeof targetFocus.focus === 'function') {
            targetFocus.focus({ preventScroll: true });
        }
    }

    // Mutual exclusion if mobile navigation toggle is clicked while reconnect drawer is open
    var mobileDrawerToggleBtn = document.getElementById('cnm-mobile-drawer-toggle');
    if (mobileDrawerToggleBtn) {
        mobileDrawerToggleBtn.addEventListener('click', function() {
            if (isReconnectDrawerOpen) {
                forceCloseReconnectDrawer(true);
            }
        });
    }

    var isComposerOpen = false;
    var isComposerDirty = false;

    function forceCloseReconnectDrawer(skipFocusReturn) {
        if (!reconnectDrawer) return;
        isReconnectDrawerOpen = false;
        if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';

        if (workspaceMain) {
            workspaceMain.removeAttribute('inert');
            workspaceMain.inert = false;
            workspaceMain.removeAttribute('aria-hidden');
        }
        document.body.classList.remove('cnm-reconnect-drawer-open');
        document.body.style.overflow = '';

        reconnectDrawer.classList.remove('is-open');
        reconnectDrawer.style.display = 'none';
        reconnectDrawer.setAttribute('hidden', '');
        reconnectDrawer.setAttribute('inert', '');
        reconnectDrawer.inert = true;
        reconnectDrawer.setAttribute('aria-hidden', 'true');
        reconnectDrawer.setAttribute('aria-modal', 'false');

        // Closing restores lesson context and position without unexpected autoplay
        if (!skipFocusReturn) {
            var returnEl = (drawerReturnFocusEl && document.body.contains(drawerReturnFocusEl) && drawerReturnFocusEl.offsetParent !== null)
                ? drawerReturnFocusEl
                : btnOpenDrawer;
            if (returnEl && typeof returnEl.focus === 'function') {
                returnEl.focus({ preventScroll: true });
            }
        }
    }

    function requestCloseReconnectDrawer() {
        if (!isReconnectDrawerOpen) return;
        if (isComposerOpen && isComposerDirty) {
            switchDrawerTab('doubts');
            if (unsavedGuardBox) {
                unsavedGuardBox.style.display = 'block';
                if (btnGuardKeep) btnGuardKeep.focus();
            }
            return;
        }
        forceCloseReconnectDrawer(false);
    }

    if (btnOpenDrawer) {
        btnOpenDrawer.addEventListener('click', function() {
            openReconnectDrawer('moments', btnOpenDrawer);
        });
    }
    if (btnCloseDrawer) {
        btnCloseDrawer.addEventListener('click', function() {
            requestCloseReconnectDrawer();
        });
    }
    if (btnGuardKeep) {
        btnGuardKeep.addEventListener('click', function() {
            if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';
            var titleEl = document.getElementById('cnm-drawer-doubt-title');
            if (titleEl) titleEl.focus();
        });
    }
    if (btnGuardDiscardClose) {
        btnGuardDiscardClose.addEventListener('click', function() {
            isComposerDirty = false;
            closeDrawerDoubtComposer(true);
            if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';
            forceCloseReconnectDrawer(false);
        });
    }
    if (btnGuardSaveClose) {
        btnGuardSaveClose.addEventListener('click', function() {
            savePrivateDraftToServer(true);
        });
    }

    // Focus containment (Tab / Shift+Tab) & Escape handling while Drawer is open
    document.addEventListener('keydown', function(e) {
        if (!isReconnectDrawerOpen || !reconnectDrawer) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopPropagation();
            requestCloseReconnectDrawer();
            return;
        }
        if (e.key === 'Tab') {
            var focusables = getDrawerFocusableControls();
            if (!focusables.length) {
                e.preventDefault();
                return;
            }
            var firstEl = focusables[0];
            var lastEl = focusables[focusables.length - 1];
            var active = document.activeElement;
            var inside = reconnectDrawer.contains(active);
            if (e.shiftKey) {
                if (!inside || active === firstEl) {
                    e.preventDefault();
                    lastEl.focus();
                }
            } else {
                if (!inside || active === lastEl) {
                    e.preventDefault();
                    firstEl.focus();
                }
            }
        }
    }, true);

    document.addEventListener('focusin', function(e) {
        if (!isReconnectDrawerOpen || !reconnectDrawer) return;
        if (e.target && !reconnectDrawer.contains(e.target)) {
            var focusables = getDrawerFocusableControls();
            var fallback = btnCloseDrawer || focusables[0];
            if (fallback && typeof fallback.focus === 'function') {
                fallback.focus({ preventScroll: true });
            }
        }
    }, true);

    window.addEventListener('resize', function() {
        if (!isReconnectDrawerOpen) {
            document.body.classList.remove('cnm-reconnect-drawer-open');
            document.body.style.overflow = '';
            if (workspaceMain) {
                workspaceMain.removeAttribute('inert');
                workspaceMain.inert = false;
                workspaceMain.removeAttribute('aria-hidden');
            }
        }
    });

    document.querySelectorAll('.cnm-drawer-tab-btn').forEach(function(tBtn) {
        tBtn.addEventListener('click', function() {
            switchDrawerTab(tBtn.getAttribute('data-drawer-tab') || 'moments');
        });
    });

    function applyDrawerMomentsFilter(filterVal) {
        currentDrawerFilter = filterVal || 'all';
        document.querySelectorAll('.cnm-drawer-filter-btn').forEach(function(b) {
            b.classList.toggle('primary', (b.getAttribute('data-filter') || 'all') === currentDrawerFilter);
        });
        document.querySelectorAll('.cnm-drawer-moment-card').forEach(function(card) {
            var refType = card.getAttribute('data-reference-type') || 'video_moment';
            var kind = card.getAttribute('data-kind') || (refType === 'video_moment' ? 'moment' : 'resource');
            var visible = (currentDrawerFilter === 'all') ||
                          (currentDrawerFilter === refType) ||
                          (currentDrawerFilter === kind);
            card.style.display = visible ? 'block' : 'none';
        });
    }

    document.querySelectorAll('.cnm-drawer-filter-btn').forEach(function(fBtn) {
        fBtn.addEventListener('click', function() {
            applyDrawerMomentsFilter(fBtn.getAttribute('data-filter') || 'all');
        });
    });

    function syncSavedDoubtsCounts() {
        var bmCount = document.querySelectorAll('#cnm-drawer-moments-items .cnm-drawer-moment-card').length;
        var dbtCount = document.querySelectorAll('#cnm-drawer-doubts-list .cnm-drawer-doubt-card').length;
        var drCount = document.querySelectorAll('#cnm-drawer-drafts-list .cnm-drawer-draft-card').length;

        var savedCountSpan = document.getElementById('cnm-drawer-saved-count');
        var doubtsCountSpan = document.getElementById('cnm-drawer-doubts-count');
        var draftsCountSpan = document.getElementById('cnm-drawer-drafts-count');
        if (savedCountSpan) savedCountSpan.textContent = String(bmCount);
        if (doubtsCountSpan) doubtsCountSpan.textContent = String(dbtCount);
        if (draftsCountSpan) draftsCountSpan.textContent = String(drCount);
        if (btnOpenDrawer) {
            btnOpenDrawer.textContent = 'Saved & Doubts (' + bmCount + ' · ' + dbtCount + ')';
        }

        var mItems = document.getElementById('cnm-drawer-moments-items');
        var mEmpty = document.getElementById('cnm-drawer-moments-empty');
        if (bmCount === 0 && mItems && !mEmpty) {
            var emptyDiv = document.createElement('div');
            emptyDiv.id = 'cnm-drawer-moments-empty';
            emptyDiv.className = 'mini';
            emptyDiv.style.cssText = 'padding: 16px; text-align: center; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; font-size: 14px;';
            emptyDiv.textContent = 'No saved moments or resource references in this lesson yet.';
            mItems.appendChild(emptyDiv);
        } else if (bmCount > 0 && mEmpty) {
            mEmpty.remove();
        }

        var dList = document.getElementById('cnm-drawer-drafts-list');
        var dEmpty = document.getElementById('cnm-drawer-drafts-empty');
        if (drCount === 0 && dList && !dEmpty) {
            var drEmptyDiv = document.createElement('div');
            drEmptyDiv.id = 'cnm-drawer-drafts-empty';
            drEmptyDiv.className = 'mini';
            drEmptyDiv.style.cssText = 'padding: 10px 12px; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; color: #9FB0C7; font-size: 13px;';
            drEmptyDiv.textContent = 'No saved private drafts for this lesson.';
            dList.appendChild(drEmptyDiv);
        } else if (drCount > 0 && dEmpty) {
            dEmpty.remove();
        }

        var dbtList = document.getElementById('cnm-drawer-doubts-list');
        var dbtEmpty = document.getElementById('cnm-drawer-doubts-empty');
        if (dbtCount === 0 && dbtList && !dbtEmpty) {
            var dbtEmptyDiv = document.createElement('div');
            dbtEmptyDiv.id = 'cnm-drawer-doubts-empty';
            dbtEmptyDiv.className = 'mini';
            dbtEmptyDiv.style.cssText = 'padding: 16px; text-align: center; background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; font-size: 14px;';
            dbtEmptyDiv.textContent = 'No questions submitted for this lesson yet.';
            dbtList.appendChild(dbtEmptyDiv);
        } else if (dbtCount > 0 && dbtEmpty) {
            dbtEmpty.remove();
        }
    }
    window.__cnmSyncSavedDoubtsCounts = syncSavedDoubtsCounts;

    function showSavedStatusMessage(text, isError) {
        var box = document.getElementById('cnm-drawer-saved-status-msg');
        if (!box) return;
        if (!text) {
            box.style.display = 'none';
            box.textContent = '';
            return;
        }
        box.textContent = text;
        box.style.borderColor = isError ? 'rgba(248,113,113,0.45)' : 'rgba(52,211,153,0.45)';
        box.style.color = isError ? '#f87171' : '#34d399';
        box.style.display = 'block';
    }

    function upsertDrawerMomentCard(bm) {
        if (!bm || !bm.id) return;
        var container = document.getElementById('cnm-drawer-moments-items');
        if (!container) return;
        var bmId = parseInt(bm.id, 10);
        var bmTs = parseInt(bm.timestamp_seconds || 0, 10) || 0;
        var bmRefType = String(bm.reference_type || 'video_moment');
        var bmSourceId = String(bm.source_id || ('t_' + bmTs));
        var bmSourceTitle = String(bm.source_title || '');
        var bmSourceCtx = (bm.source_context && typeof bm.source_context === 'object')
            ? String(bm.source_context.summary || bm.source_context.source_title || '')
            : String(bm.source_context || '');
        var bmSourceStatus = String(bm.source_status || 'available');
        var bmStatusMsg = String(bm.source_status_message || '');
        var bmTitle = String(bm.title || ('Moment at ' + formatTime(bmTs)));
        var bmNote = String(bm.note || '');
        var isResRef = (bmRefType !== 'video_moment');

        var typeBadgeLabel = 'Video Moment';
        var openBtnLabel = '▶ ' + formatTime(bmTs);
        if (bmRefType === 'concept_visual') {
            typeBadgeLabel = 'Concept Visual';
            openBtnLabel = 'Open Visual';
        } else if (bmRefType === 'formula_resource') {
            typeBadgeLabel = 'Formula';
            openBtnLabel = 'Open Formula';
        } else if (bmRefType === 'handbook_section') {
            typeBadgeLabel = 'Handbook Section';
            openBtnLabel = 'Open Section';
        }
        var canOpenSource = (bmSourceStatus !== 'removed' && bmSourceStatus !== 'unavailable');

        var existing = container.querySelector('.cnm-drawer-moment-card[data-bookmark-id="' + bmId + '"]');
        var card = existing || document.createElement('div');
        card.className = 'cnm-drawer-moment-card';
        card.setAttribute('data-bookmark-id', String(bmId));
        card.setAttribute('data-reference-type', bmRefType);
        card.setAttribute('data-source-id', bmSourceId);
        card.setAttribute('data-source-title', bmSourceTitle);
        card.setAttribute('data-source-context', bmSourceCtx);
        card.setAttribute('data-source-status', bmSourceStatus);
        card.setAttribute('data-timestamp', String(bmTs));
        card.setAttribute('data-kind', isResRef ? 'resource' : 'moment');
        card.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px;';
        card.innerHTML = '';

        var topRow = document.createElement('div');
        topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;';
        var typeTag = document.createElement('span');
        typeTag.className = 'tag';
        typeTag.textContent = typeBadgeLabel;
        topRow.appendChild(typeTag);

        if (bmSourceStatus === 'revised' || bmSourceStatus === 'removed' || bmSourceStatus === 'unavailable') {
            var stTag = document.createElement('span');
            stTag.className = 'tag cnm-bm-source-status-badge' + (bmSourceStatus === 'revised' ? ' gold' : '');
            stTag.setAttribute('data-status', bmSourceStatus);
            stTag.textContent = bmSourceStatus === 'revised' ? 'Updated' : (bmSourceStatus === 'removed' ? 'Removed' : 'Unavailable');
            if (bmSourceStatus === 'removed') {
                stTag.style.color = '#f87171';
                stTag.style.borderColor = 'rgba(248,113,113,0.4)';
            }
            topRow.appendChild(stTag);
        }
        card.appendChild(topRow);

        var bodyDiv = document.createElement('div');
        bodyDiv.style.marginBottom = '6px';
        var lblStrong = document.createElement('strong');
        lblStrong.className = 'cnm-drawer-bm-label';
        lblStrong.style.cssText = 'display: block; color: #F4F7FC; font-size: 15px; word-break: break-word;';
        lblStrong.textContent = bmTitle;
        bodyDiv.appendChild(lblStrong);

        if (bmSourceTitle && bmSourceTitle !== bmTitle) {
            var srcTitleDiv = document.createElement('div');
            srcTitleDiv.className = 'mini cnm-drawer-bm-source-title';
            srcTitleDiv.style.cssText = 'color: #9FB0C7; font-size: 13px;';
            srcTitleDiv.textContent = 'Source: ' + bmSourceTitle;
            bodyDiv.appendChild(srcTitleDiv);
        }
        if (bmNote) {
            var noteDiv = document.createElement('div');
            noteDiv.className = 'mini cnm-drawer-bm-note';
            noteDiv.style.cssText = 'color: #BBC7D8; margin-top: 2px; font-size: 13px;';
            noteDiv.textContent = bmNote;
            bodyDiv.appendChild(noteDiv);
        }
        card.appendChild(bodyDiv);

        if (bmSourceStatus !== 'available' && bmStatusMsg) {
            var noticeBox = document.createElement('div');
            noticeBox.className = 'cnm-bm-source-status-notice mini';
            noticeBox.style.cssText = 'background: rgba(242, 184, 75, 0.08); border: 1px solid rgba(242, 184, 75, 0.35); border-radius: 6px; padding: 8px 10px; margin-bottom: 8px; color: #BBC7D8; font-size: 13px;';
            noticeBox.textContent = bmStatusMsg;
            card.appendChild(noticeBox);
        }

        var actionsRow = document.createElement('div');
        actionsRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;';
        var openBtn = document.createElement('button');
        openBtn.type = 'button';
        openBtn.className = 'btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn';
        openBtn.setAttribute('data-bookmark-id', String(bmId));
        openBtn.setAttribute('data-reference-type', bmRefType);
        openBtn.setAttribute('data-source-id', bmSourceId);
        openBtn.setAttribute('data-timestamp', String(bmTs));
        openBtn.style.color = '#F2B84B';
        openBtn.textContent = openBtnLabel;
        if (!canOpenSource) {
            openBtn.disabled = true;
            openBtn.setAttribute('aria-disabled', 'true');
        }
        actionsRow.appendChild(openBtn);

        var rightBtns = document.createElement('div');
        rightBtns.style.cssText = 'display: flex; gap: 6px; flex-wrap: wrap;';
        var askBtn = document.createElement('button');
        askBtn.type = 'button';
        askBtn.className = 'btn sm cnm-drawer-ask-ref-btn';
        askBtn.setAttribute('data-bookmark-id', String(bmId));
        askBtn.setAttribute('data-reference-type', bmRefType);
        askBtn.setAttribute('data-source-id', bmSourceId);
        askBtn.setAttribute('data-source-title', bmSourceTitle || bmTitle);
        askBtn.setAttribute('data-source-context', bmSourceCtx);
        askBtn.setAttribute('data-timestamp', String(bmTs));
        askBtn.textContent = 'Ask doubt';

        var editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'btn sm cnm-drawer-edit-label-btn';
        editBtn.setAttribute('data-bookmark-id', String(bmId));
        editBtn.textContent = '✎ Label';

        var delReqBtn = document.createElement('button');
        delReqBtn.type = 'button';
        delReqBtn.className = 'btn sm cnm-drawer-request-delete-bm-btn';
        delReqBtn.setAttribute('data-bookmark-id', String(bmId));
        delReqBtn.style.color = '#f87171';
        delReqBtn.textContent = 'Remove';

        rightBtns.appendChild(askBtn);
        rightBtns.appendChild(editBtn);
        rightBtns.appendChild(delReqBtn);
        actionsRow.appendChild(rightBtns);
        card.appendChild(actionsRow);

        var edDiv = document.createElement('div');
        edDiv.className = 'cnm-drawer-label-editor';
        edDiv.style.cssText = 'display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;';
        var edLbl = document.createElement('label');
        edLbl.className = 'mini';
        edLbl.style.cssText = 'color: #BBC7D8; font-size: 13px;';
        edLbl.textContent = 'Personal label';
        var edInp = document.createElement('input');
        edInp.type = 'text';
        edInp.className = 'cnm-drawer-label-input';
        edInp.value = bmTitle;
        edInp.setAttribute('aria-label', 'Personal bookmark label');
        var edBtns = document.createElement('div');
        edBtns.style.cssText = 'display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;';
        var cancelLblBtn = document.createElement('button');
        cancelLblBtn.type = 'button';
        cancelLblBtn.className = 'btn sm cnm-drawer-cancel-label-btn';
        cancelLblBtn.setAttribute('data-bookmark-id', String(bmId));
        cancelLblBtn.textContent = 'Cancel';
        var saveLblBtn = document.createElement('button');
        saveLblBtn.type = 'button';
        saveLblBtn.className = 'btn primary sm cnm-drawer-save-label-btn';
        saveLblBtn.setAttribute('data-bookmark-id', String(bmId));
        saveLblBtn.textContent = 'Save label';
        edBtns.appendChild(cancelLblBtn);
        edBtns.appendChild(saveLblBtn);
        edDiv.appendChild(edLbl);
        edDiv.appendChild(edInp);
        edDiv.appendChild(edBtns);
        card.appendChild(edDiv);

        var delConfirmDiv = document.createElement('div');
        delConfirmDiv.className = 'cnm-drawer-delete-confirm';
        delConfirmDiv.style.cssText = 'display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid rgba(248,113,113,0.35);';
        var delMsg = document.createElement('div');
        delMsg.className = 'mini';
        delMsg.style.cssText = 'color: #F4F7FC; font-size: 13px;';
        delMsg.textContent = 'Remove this saved reference? Your lesson coverage, checkpoints, and doubts will not be affected.';
        var delBtns = document.createElement('div');
        delBtns.style.cssText = 'display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap;';
        var cancelDelBtn = document.createElement('button');
        cancelDelBtn.type = 'button';
        cancelDelBtn.className = 'btn sm cnm-drawer-cancel-delete-bm-btn';
        cancelDelBtn.setAttribute('data-bookmark-id', String(bmId));
        cancelDelBtn.textContent = 'Keep reference';
        var confirmDelBtn = document.createElement('button');
        confirmDelBtn.type = 'button';
        confirmDelBtn.className = 'btn sm cnm-drawer-confirm-delete-bm-btn';
        confirmDelBtn.setAttribute('data-bookmark-id', String(bmId));
        confirmDelBtn.style.cssText = 'background: rgba(239,68,68,0.2); border-color: rgba(239,68,68,0.5); color: #f87171;';
        confirmDelBtn.textContent = 'Confirm remove';
        delBtns.appendChild(cancelDelBtn);
        delBtns.appendChild(confirmDelBtn);
        delConfirmDiv.appendChild(delMsg);
        delConfirmDiv.appendChild(delBtns);
        card.appendChild(delConfirmDiv);

        if (!existing) {
            container.appendChild(card);
        }
        applyDrawerMomentsFilter(currentDrawerFilter);
        syncSavedDoubtsCounts();
    }
    window.__cnmUpsertDrawerMomentCard = upsertDrawerMomentCard;

    function saveLessonReference(opts, triggerBtn, savedLabel, defaultLabel) {
        var refType = opts.reference_type || 'video_moment';
        var ts = (opts.timestamp_seconds !== undefined) ? parseInt(opts.timestamp_seconds, 10) : (video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0);
        var sourceId = opts.source_id || ('t_' + ts);
        var sourceTitle = opts.source_title || '';
        var sourceCtx = opts.source_context || '';
        var title = opts.title || sourceTitle || ('Moment at ' + formatTime(ts));
        var actionId = opts.action_id || ('bm_' + refType + '_' + lessonId + '_' + studentId + '_' + Date.now());

        if (triggerBtn) {
            triggerBtn.disabled = true;
            triggerBtn.textContent = 'Saving...';
        }

        return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                reference_type: refType,
                source_id: sourceId,
                source_title: sourceTitle,
                source_context: sourceCtx,
                title: title,
                timestamp_seconds: ts,
                action_id: actionId
            })
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { ok: res.ok, status: res.status, data: d };
            });
        })
        .then(function(r) {
            if (triggerBtn) triggerBtn.disabled = false;
            if (r.ok && r.data && r.data.success && r.data.bookmark) {
                var bm = r.data.bookmark;
                if (triggerBtn) {
                    triggerBtn.textContent = r.data.already_saved ? '✓ Already saved' : (savedLabel || '✓ Saved');
                }
                upsertDrawerMomentCard(bm);
                showSavedStatusMessage(r.data.already_saved ? '✓ Reference is already in your Saved list.' : '✓ Reference saved to this lesson.', false);
                if (bm.reference_type === 'video_moment' && momentsList) {
                    var existingChip = document.querySelector('.cnm-moment-chip[data-bookmark-id="' + bm.id + '"]');
                    if (!existingChip) {
                        var chip = document.createElement('div');
                        chip.className = 'cnm-moment-chip';
                        chip.setAttribute('data-bookmark-id', bm.id);
                        chip.setAttribute('data-reference-type', 'video_moment');
                        chip.setAttribute('data-source-id', bm.source_id || ('t_' + bm.timestamp_seconds));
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
                        jumpBtn.appendChild(document.createTextNode(' '));
                        var titleSpan = document.createElement('span');
                        titleSpan.className = 'cnm-moment-title';
                        titleSpan.textContent = bm.title || '';
                        jumpBtn.appendChild(titleSpan);

                        var delBtn = document.createElement('button');
                        delBtn.type = 'button';
                        delBtn.className = 'cnm-moment-del-btn';
                        delBtn.setAttribute('data-del-id', bm.id);
                        delBtn.setAttribute('aria-label', 'Remove moment at ' + formatTime(bm.timestamp_seconds));
                        delBtn.textContent = '✕';

                        chip.appendChild(jumpBtn);
                        chip.appendChild(delBtn);
                        momentsList.appendChild(chip);
                        attachMomentChipEvents(chip);
                    }
                }
                return r;
            }
            if (triggerBtn) triggerBtn.textContent = defaultLabel || 'Retry save';
            var errMsg = (r.data && (r.data.message || r.data.error)) || 'Could not save reference.';
            showSavedStatusMessage(errMsg, true);
            return r;
        })
        .catch(function() {
            if (triggerBtn) {
                triggerBtn.disabled = false;
                triggerBtn.textContent = defaultLabel || 'Retry save';
            }
            showSavedStatusMessage('Network error while saving reference. Please retry.', true);
        });
    }
    window.__cnmSaveReferenceToDrawer = saveLessonReference;

    var btnDrawerSaveMoment = document.getElementById('cnm-drawer-save-current-moment-btn');
    if (btnDrawerSaveMoment) {
        btnDrawerSaveMoment.addEventListener('click', function() {
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            saveLessonReference({
                reference_type: 'video_moment',
                source_id: 't_' + ts,
                source_title: 'Video moment at ' + formatTime(ts),
                source_context: (CFG.lessonTitle || 'Lesson') + ' @ ' + formatTime(ts),
                title: 'Moment at ' + formatTime(ts),
                timestamp_seconds: ts
            }, btnDrawerSaveMoment, '✓ Video moment saved', '+ Save current video moment');
        });
    }

    function getActiveVisualMetadata() {
        var activeBtn = document.querySelector('.cnm-visual-select-btn.primary') || document.querySelector('.cnm-visual-select-btn');
        var vId = activeBtn ? (activeBtn.getAttribute('data-visual-id') || 'vis_0') : 'vis_0';
        var titleEl = document.getElementById('cnm-visual-viewer-title');
        var capEl = document.getElementById('cnm-visual-viewer-caption');
        var vTitle = activeBtn ? (activeBtn.getAttribute('data-title') || '') : '';
        if (!vTitle && titleEl) vTitle = titleEl.textContent.trim();
        if (!vTitle) vTitle = 'Concept Diagram';
        var vCap = activeBtn ? (activeBtn.getAttribute('data-caption') || '') : (capEl ? capEl.textContent.trim() : '');
        return { id: vId, title: vTitle, caption: vCap };
    }

    var btnSaveVisual = document.getElementById('cnm-btn-save-visual');
    if (btnSaveVisual) {
        btnSaveVisual.addEventListener('click', function() {
            var visMeta = getActiveVisualMetadata();
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            saveLessonReference({
                reference_type: 'concept_visual',
                source_id: visMeta.id,
                source_title: visMeta.title,
                source_context: visMeta.caption || visMeta.title,
                title: 'Visual: ' + visMeta.title,
                timestamp_seconds: ts
            }, btnSaveVisual, '✓ Visual saved', 'Save visual');
        });
    }

    var btnAskVisual = document.getElementById('cnm-btn-ask-visual');
    if (btnAskVisual) {
        btnAskVisual.addEventListener('click', function() {
            var visMeta = getActiveVisualMetadata();
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            openDrawerDoubtComposer({
                reference_type: 'concept_visual',
                source_id: visMeta.id,
                source_title: 'Visual: ' + visMeta.title,
                source_context: visMeta.caption || visMeta.title,
                timestamp_seconds: ts,
                triggerEl: btnAskVisual
            });
        });
    }

    function openSavedReferenceTarget(refType, sourceId, ts) {
        var cleanTs = parseInt(ts || 0, 10) || 0;
        if (refType === 'concept_visual') {
            switchLessonTab('visuals', true);
            if (sourceId) {
                var vBtn = document.querySelector('.cnm-visual-select-btn[data-visual-id="' + sourceId.replace(/"/g, '\\"') + '"]');
                if (vBtn) selectConceptVisualButton(vBtn, true);
            }
            requestCloseReconnectDrawer();
            return;
        }
        if (refType === 'formula_resource') {
            switchLessonTab('formula-chart', true);
            requestCloseReconnectDrawer();
            if (sourceId) {
                var fCard = document.getElementById('formula-card-' + sourceId) ||
                            document.querySelector('.cnm-formula-entry-card[data-formula-id="' + sourceId.replace(/"/g, '\\"') + '"]');
                if (fCard) {
                    document.querySelectorAll('.cnm-formula-entry-card').forEach(function(c) {
                        c.style.borderColor = (c === fCard) ? '#F2B84B' : '#2B3B52';
                    });
                    if (fCard.scrollIntoView) fCard.scrollIntoView({ behavior: 'auto', block: 'nearest' });
                }
            }
            return;
        }
        if (refType === 'handbook_section') {
            switchLessonTab('handbook', true);
            if (sourceId) {
                setActiveHandbookSection(sourceId, true, true);
            }
            requestCloseReconnectDrawer();
            return;
        }
        // Default: video_moment
        switchLessonTab('key-idea', true);
        if (video) {
            seekVideoClamped(cleanTs, false);
        }
        requestCloseReconnectDrawer();
    }

    // ------------------------------------------------------------------
    // Private Doubt Drafts, Submission Preview, Uncertain Submission & Threads
    // ------------------------------------------------------------------
    var composerBox = document.getElementById('cnm-drawer-doubt-composer');
    var composerContextPill = document.getElementById('cnm-drawer-composer-context-pill');
    var composerContextLabel = document.getElementById('cnm-drawer-composer-context-label');
    var composerTitleInput = document.getElementById('cnm-drawer-doubt-title');
    var composerNoteInput = document.getElementById('cnm-drawer-doubt-context-note');
    var composerErrorBox = document.getElementById('cnm-drawer-composer-error');
    var composerStatusBox = document.getElementById('cnm-drawer-composer-status');
    var composerForkNotice = document.getElementById('cnm-drawer-composer-fork-notice');
    var previewBox = document.getElementById('cnm-drawer-submission-preview');
    var composerFieldsWrap = document.getElementById('cnm-drawer-composer-fields');
    var composerActionsWrap = document.getElementById('cnm-drawer-composer-actions');

    var activeComposerDraft = {
        draft_uid: '',
        reference_type: 'video_moment',
        source_id: 't_0',
        source_title: '',
        source_context: '',
        timestamp_seconds: 0,
        title: '',
        context_note: '',
        action_id: ''
    };

    var uncertainSubmission = safeReadRecoveryStorage('uncertain') || null;
    if (uncertainSubmission && uncertainSubmission.action_id) {
        // Restore visible pending state on reload even if the notice was hidden in the previous view
        uncertainSubmission.hidden_banner = false;
    }
    var isSubmittingDoubt = false;

    function renderUncertainSubmissionBox() {
        var box = document.getElementById('cnm-drawer-uncertain-submission-box');
        var pill = document.getElementById('cnm-drawer-uncertain-hidden-pill');
        var pillOp = document.getElementById('cnm-uncertain-pill-op-id');
        var origTitle = document.getElementById('cnm-uncertain-original-title');
        var origNote = document.getElementById('cnm-uncertain-original-note');
        var statusTxt = document.getElementById('cnm-uncertain-status-text');
        var badge = document.getElementById('cnm-uncertain-op-badge');
        if (!box) return;
        if (!uncertainSubmission || !uncertainSubmission.action_id) {
            box.style.display = 'none';
            if (pill) pill.style.display = 'none';
            return;
        }
        if (origTitle) origTitle.textContent = uncertainSubmission.title || '';
        if (origNote) origNote.textContent = uncertainSubmission.context_note || '';
        if (statusTxt && uncertainSubmission.statusMessage) {
            statusTxt.textContent = uncertainSubmission.statusMessage;
        }
        if (badge) {
            badge.textContent = uncertainSubmission.badgeText || 'Checking';
        }
        if (pillOp) {
            pillOp.textContent = uncertainSubmission.action_id;
        }
        if (uncertainSubmission.hidden_banner) {
            box.style.display = 'none';
            if (pill) pill.style.display = 'flex';
        } else {
            if (pill) pill.style.display = 'none';
            box.style.display = 'block';
        }
    }
    renderUncertainSubmissionBox();

    function setComposerError(msg) {
        if (!composerErrorBox) return;
        if (!msg) {
            composerErrorBox.style.display = 'none';
            composerErrorBox.textContent = '';
            return;
        }
        composerErrorBox.textContent = msg;
        composerErrorBox.style.display = 'block';
    }

    function setComposerStatus(msg) {
        if (!composerStatusBox) return;
        if (!msg) {
            composerStatusBox.style.display = 'none';
            composerStatusBox.textContent = '';
            return;
        }
        composerStatusBox.textContent = msg;
        composerStatusBox.style.display = 'block';
    }

    function openDrawerDoubtComposer(opts) {
        opts = opts || {};
        openReconnectDrawer('doubts', opts.triggerEl || null, '#cnm-drawer-doubt-title');
        setComposerError('');
        setComposerStatus('');
        if (previewBox) previewBox.style.display = 'none';
        if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
        if (composerActionsWrap) composerActionsWrap.style.display = 'flex';
        if (composerForkNotice) composerForkNotice.style.display = 'none';

        var shouldInitContext = !isComposerOpen || !isComposerDirty || Boolean(opts.forceLoadDraft);
        if (shouldInitContext) {
            var ts = (opts.timestamp_seconds !== undefined)
                ? (parseInt(opts.timestamp_seconds, 10) || 0)
                : (video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0);
            var refType = opts.reference_type || 'video_moment';
            var srcId = opts.source_id || ('t_' + ts);
            var lessonTitleStr = (CFG.lessonTitle || 'Lesson');
            var srcTitle = opts.source_title || (lessonTitleStr + ' @ ' + formatTime(ts));
            var srcCtx = opts.source_context || ('Video moment at ' + formatTime(ts));
            var draftUid = opts.draft_uid || ('dr_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7));

            activeComposerDraft = {
                draft_uid: draftUid,
                reference_type: refType,
                source_id: srcId,
                source_title: srcTitle,
                source_context: srcCtx,
                timestamp_seconds: ts,
                title: opts.title || '',
                context_note: opts.context_note || '',
                action_id: ''
            };

            if (composerContextPill) {
                composerContextPill.setAttribute('data-ref-type', refType);
                composerContextPill.setAttribute('data-source-id', srcId);
                composerContextPill.setAttribute('data-timestamp', String(ts));
            }
            if (composerContextLabel) {
                composerContextLabel.textContent = srcTitle;
            }
            if (composerTitleInput) composerTitleInput.value = activeComposerDraft.title;
            if (composerNoteInput) composerNoteInput.value = activeComposerDraft.context_note;
            isComposerDirty = false;
        }

        isComposerOpen = true;
        if (composerBox) composerBox.style.display = 'block';
        if (composerTitleInput) composerTitleInput.focus({ preventScroll: true });
    }
    window.__cnmOpenDrawerDoubtComposer = openDrawerDoubtComposer;

    function closeDrawerDoubtComposer(forceDiscard) {
        if (!forceDiscard && isComposerDirty) {
            if (unsavedGuardBox) {
                unsavedGuardBox.style.display = 'block';
                if (btnGuardKeep) btnGuardKeep.focus();
            }
            return;
        }
        isComposerOpen = false;
        isComposerDirty = false;
        if (composerBox) composerBox.style.display = 'none';
        if (previewBox) previewBox.style.display = 'none';
        if (composerForkNotice) composerForkNotice.style.display = 'none';
        setComposerError('');
        setComposerStatus('');
    }

    function handleComposerInputEdit() {
        var newTitle = composerTitleInput ? composerTitleInput.value : '';
        var newNote = composerNoteInput ? composerNoteInput.value : '';

        // If an uncertain submission exists for the same draft_uid / action_id, fork a new draft identity
        // so edited content is NEVER resent under the original operation ID!
        if (uncertainSubmission && uncertainSubmission.action_id &&
            (activeComposerDraft.action_id === uncertainSubmission.action_id ||
             activeComposerDraft.draft_uid === uncertainSubmission.draft_uid)) {
            if (newTitle !== uncertainSubmission.title || newNote !== uncertainSubmission.context_note) {
                activeComposerDraft.draft_uid = 'dr_fork_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 6);
                activeComposerDraft.action_id = '';
                if (composerForkNotice) composerForkNotice.style.display = 'inline';
            }
        } else {
            activeComposerDraft.action_id = '';
        }

        activeComposerDraft.title = newTitle;
        activeComposerDraft.context_note = newNote;
        isComposerDirty = true;
        safeWriteRecoveryStorage('draft_' + activeComposerDraft.draft_uid, activeComposerDraft);
    }

    if (composerTitleInput) composerTitleInput.addEventListener('input', handleComposerInputEdit);
    if (composerNoteInput) composerNoteInput.addEventListener('input', handleComposerInputEdit);

    var btnDrawerNewDoubt2 = document.getElementById('cnm-drawer-new-doubt-btn');
    if (btnDrawerNewDoubt2) {
        btnDrawerNewDoubt2.addEventListener('click', function() {
            var ts = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            openDrawerDoubtComposer({
                reference_type: 'video_moment',
                source_id: 't_' + ts,
                source_title: (CFG.lessonTitle || 'Lesson') + ' @ ' + formatTime(ts),
                source_context: 'Video moment at ' + formatTime(ts),
                timestamp_seconds: ts,
                triggerEl: btnDrawerNewDoubt2,
                forceLoadDraft: !isComposerDirty
            });
        });
    }

    var btnCloseComposer = document.getElementById('cnm-btn-close-composer');
    if (btnCloseComposer) {
        btnCloseComposer.addEventListener('click', function() {
            closeDrawerDoubtComposer(false);
        });
    }

    function upsertDrawerDraftCard(dr) {
        if (!dr || !dr.draft_uid) return;
        var list = document.getElementById('cnm-drawer-drafts-list');
        if (!list) return;
        var uid = String(dr.draft_uid);
        var existing = list.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + uid.replace(/"/g, '\\"') + '"]');
        var card = existing || document.createElement('div');
        card.className = 'cnm-drawer-draft-card';
        card.setAttribute('data-draft-uid', uid);
        card.setAttribute('data-reference-type', dr.reference_type || 'video_moment');
        card.setAttribute('data-source-id', dr.source_id || 't_0');
        card.setAttribute('data-source-title', dr.source_title || '');
        var drCtxStr = (dr.source_context && typeof dr.source_context === 'object')
            ? String(dr.source_context.summary || dr.source_context.source_title || '')
            : String(dr.source_context || '');
        card.setAttribute('data-source-context', drCtxStr);
        card.setAttribute('data-timestamp', String(dr.timestamp_seconds || 0));
        card.setAttribute('data-title', dr.title || '');
        card.setAttribute('data-context-note', dr.context_note || '');
        card.style.cssText = 'background: #070E1B; border: 1px solid rgba(56,189,248,0.35); border-radius: 8px; padding: 12px;';
        card.innerHTML = '';

        var hdr = document.createElement('div');
        hdr.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 6px;';
        var tag = document.createElement('span');
        tag.className = 'tag';
        tag.style.cssText = 'color: #38bdf8; border-color: rgba(56,189,248,0.4);';
        tag.textContent = 'Private draft';
        var ctxSpan = document.createElement('span');
        ctxSpan.className = 'mini';
        ctxSpan.style.cssText = 'color: #9FB0C7; font-size: 12px;';
        ctxSpan.textContent = dr.source_title || formatTime(dr.timestamp_seconds || 0);
        hdr.appendChild(tag);
        hdr.appendChild(ctxSpan);
        card.appendChild(hdr);

        var titleStrong = document.createElement('strong');
        titleStrong.style.cssText = 'display: block; color: #F4F7FC; font-size: 14px; margin-bottom: 4px;';
        titleStrong.textContent = dr.title || '(Untitled draft)';
        card.appendChild(titleStrong);

        if (dr.context_note) {
            var noteP = document.createElement('p');
            noteP.className = 'mini';
            noteP.style.cssText = 'margin: 0 0 8px 0; color: #BBC7D8; font-size: 13px;';
            noteP.textContent = dr.context_note;
            card.appendChild(noteP);
        }

        var btnRow = document.createElement('div');
        btnRow.style.cssText = 'display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;';
        var resumeBtn = document.createElement('button');
        resumeBtn.type = 'button';
        resumeBtn.className = 'btn sm primary cnm-btn-resume-draft';
        resumeBtn.setAttribute('data-draft-uid', uid);
        resumeBtn.textContent = 'Resume draft';
        var delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'btn sm cnm-btn-delete-draft';
        delBtn.setAttribute('data-draft-uid', uid);
        delBtn.style.color = '#f87171';
        delBtn.textContent = 'Discard';
        btnRow.appendChild(resumeBtn);
        btnRow.appendChild(delBtn);
        card.appendChild(btnRow);

        if (!existing) {
            list.prepend(card);
        }
        syncSavedDoubtsCounts();
    }

    function savePrivateDraftToServer(closeAfterSave) {
        var titleVal = composerTitleInput ? composerTitleInput.value.trim() : '';
        var noteVal = composerNoteInput ? composerNoteInput.value.trim() : '';
        if (!titleVal && !noteVal) {
            setComposerError('Please enter a question or note before saving a private draft.');
            return Promise.resolve(false);
        }
        setComposerError('');
        setComposerStatus('Saving private draft...');
        var saveBtn = document.getElementById('cnm-btn-save-private-draft');
        if (saveBtn) saveBtn.disabled = true;

        var payload = {
            draft_uid: activeComposerDraft.draft_uid || ('dr_' + lessonId + '_' + studentId + '_' + Date.now()),
            reference_type: activeComposerDraft.reference_type || 'video_moment',
            source_id: activeComposerDraft.source_id || ('t_' + (activeComposerDraft.timestamp_seconds || 0)),
            source_title: activeComposerDraft.source_title || '',
            source_context: activeComposerDraft.source_context || '',
            timestamp_seconds: activeComposerDraft.timestamp_seconds || 0,
            title: titleVal,
            context_note: noteVal
        };
        activeComposerDraft.draft_uid = payload.draft_uid;
        activeComposerDraft.title = titleVal;
        activeComposerDraft.context_note = noteVal;

        return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/doubt-drafts', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify(payload)
        })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { ok: res.ok, status: res.status, data: d };
            });
        })
        .then(function(r) {
            if (saveBtn) saveBtn.disabled = false;
            if (r.ok && r.data && r.data.success && r.data.draft) {
                isComposerDirty = false;
                safeRemoveRecoveryStorage('draft_' + payload.draft_uid);
                upsertDrawerDraftCard(r.data.draft);
                setComposerStatus('✓ Private draft saved. Only visible to you.');
                if (unsavedGuardBox) unsavedGuardBox.style.display = 'none';
                if (closeAfterSave) {
                    forceCloseReconnectDrawer(false);
                }
                return true;
            }
            var copyStr = titleVal + (noteVal ? ('\n\nContext: ' + noteVal) : '');
            if (r.status === 401) {
                setComposerStatus('');
                setComposerError('Your session has expired. Your draft remains editable here; copy it below before signing in again.');
                showDrawerRecoveryBanner(
                    'Session expired — your draft is preserved',
                    'Your login session expired before the draft could be saved to the server. Your text is preserved below; use Copy draft text before signing in again.',
                    true,
                    copyStr
                );
                return false;
            }
            if (r.status === 403 || r.status === 404) {
                var isUnpub = (r.status === 404 || (r.data && r.data.error === 'unpublished'));
                setComposerStatus('');
                setComposerError((r.data && r.data.message) || (isUnpub ? 'This lesson was unpublished while you were editing.' : 'Your access to this course was removed while you were editing.'));
                showDrawerRecoveryBanner(
                    isUnpub ? 'Lesson unpublished during editing' : 'Course access removed during editing',
                    'Server saving and submission are unavailable for this lesson, but your editable text is preserved below so you can copy it.',
                    true,
                    copyStr
                );
                return false;
            }
            if (r.status === 409) {
                setComposerStatus('');
                setComposerError((r.data && r.data.message) || 'This draft has already been submitted and cannot be overwritten as a private draft.');
                return false;
            }
            safeWriteRecoveryStorage('draft_' + payload.draft_uid, activeComposerDraft);
            setComposerStatus('');
            setComposerError(((r.data && (r.data.message || r.data.error)) || 'Could not save draft right now.') + ' Your editable text is preserved in this window.');
            return false;
        })
        .catch(function() {
            if (saveBtn) saveBtn.disabled = false;
            safeWriteRecoveryStorage('draft_' + payload.draft_uid, activeComposerDraft);
            setComposerStatus('');
            setComposerError('Network error while saving private draft. Your editable text is preserved in this window; please retry.');
            return false;
        });
    }

    var btnSavePrivateDraft = document.getElementById('cnm-btn-save-private-draft');
    if (btnSavePrivateDraft) {
        btnSavePrivateDraft.addEventListener('click', function() {
            savePrivateDraftToServer(false);
        });
    }

    var btnDiscardPrivateDraft = document.getElementById('cnm-btn-discard-private-draft');
    if (btnDiscardPrivateDraft) {
        btnDiscardPrivateDraft.addEventListener('click', function() {
            var uid = activeComposerDraft.draft_uid;
            isComposerDirty = false;
            if (uid) {
                safeRemoveRecoveryStorage('draft_' + uid);
                var existingCard = document.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + uid.replace(/"/g, '\\"') + '"]');
                if (existingCard) {
                    fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/doubt-drafts/' + encodeURIComponent(uid), {
                        method: 'DELETE',
                        headers: { 'X-WP-Nonce': restNonce }
                    }).then(function() {
                        existingCard.remove();
                        syncSavedDoubtsCounts();
                    }).catch(function() {});
                }
            }
            closeDrawerDoubtComposer(true);
        });
    }

    var btnOpenSubPreview = document.getElementById('cnm-btn-open-submission-preview');
    var btnBackFromPreview = document.getElementById('cnm-btn-back-from-preview');
    var btnConfirmSubmitDoubt = document.getElementById('cnm-btn-confirm-submit-doubt');

    if (btnOpenSubPreview) {
        btnOpenSubPreview.addEventListener('click', function() {
            var qVal = composerTitleInput ? composerTitleInput.value.trim() : '';
            var nVal = composerNoteInput ? composerNoteInput.value.trim() : '';
            if (!qVal) {
                setComposerError('Please enter your question before reviewing for submission.');
                if (composerTitleInput) composerTitleInput.focus();
                return;
            }
            setComposerError('');
            setComposerStatus('');
            var pQuestion = document.getElementById('cnm-preview-question-text');
            var pNote = document.getElementById('cnm-preview-context-note-text');
            var pSource = document.getElementById('cnm-preview-source-context-text');
            if (pQuestion) pQuestion.textContent = qVal;
            if (pNote) {
                pNote.textContent = nVal ? ('Context: ' + nVal) : '(No additional context note)';
            }
            if (pSource) {
                pSource.textContent = activeComposerDraft.source_title || ((CFG.lessonTitle || 'Lesson') + ' @ ' + formatTime(activeComposerDraft.timestamp_seconds || 0));
            }
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'none';
            if (composerActionsWrap) composerActionsWrap.style.display = 'none';
            if (previewBox) previewBox.style.display = 'block';
            if (btnConfirmSubmitDoubt) btnConfirmSubmitDoubt.focus();
        });
    }

    if (btnBackFromPreview) {
        btnBackFromPreview.addEventListener('click', function() {
            if (previewBox) previewBox.style.display = 'none';
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
            if (composerActionsWrap) composerActionsWrap.style.display = 'flex';
            if (composerTitleInput) composerTitleInput.focus();
        });
    }

    function upsertMainColumnDoubtCard(d) {
        if (!d || !d.id) return;
        var list = document.getElementById('cnm-doubts-list-container');
        if (!list) return;
        var dId = parseInt(d.id, 10);
        var dStatus = String(d.status || 'open').toLowerCase();
        var dReplies = Array.isArray(d.replies) ? d.replies : [];

        var existing = document.getElementById('student-doubt-' + dId);
        var card = existing || document.createElement('div');
        card.id = 'student-doubt-' + dId;
        card.className = 'cnm-student-doubt-card cnm-doubt-row';
        card.setAttribute('data-doubt-id', String(dId));
        card.style.cssText = 'background: #070E1B; border: 1px solid var(--line); border-radius: 6px; padding: 10px 12px;';
        card.innerHTML = '';

        var hdr = document.createElement('div');
        hdr.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 4px;';
        var st = document.createElement('strong');
        st.style.color = 'var(--text)';
        st.textContent = d.title || '';
        var pill = document.createElement('span');
        pill.className = 'tag cnm-doubt-status-pill' + (dStatus === 'answered' ? ' gold' : '');
        pill.textContent = dStatus.toUpperCase();
        hdr.appendChild(st);
        hdr.appendChild(pill);
        card.appendChild(hdr);

        var p = document.createElement('p');
        p.className = 'mini';
        p.style.margin = '0 0 8px 0';
        var rawBody = String(d.content || '');
        p.textContent = rawBody.length > 110 ? (rawBody.substring(0, 110) + '...') : rawBody;
        card.appendChild(p);

        var actRow = document.createElement('div');
        actRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;';
        var toggleThreadBtn = document.createElement('button');
        toggleThreadBtn.type = 'button';
        toggleThreadBtn.className = 'btn sm cnm-btn-toggle-student-thread';
        toggleThreadBtn.setAttribute('data-doubt-id', String(dId));
        toggleThreadBtn.textContent = 'View Thread (' + dReplies.length + ')';
        var openInDrawerBtn = document.createElement('button');
        openInDrawerBtn.type = 'button';
        openInDrawerBtn.className = 'btn sm cnm-btn-open-doubt-in-drawer';
        openInDrawerBtn.setAttribute('data-doubt-id', String(dId));
        openInDrawerBtn.textContent = 'Open in Drawer';
        actRow.appendChild(toggleThreadBtn);
        actRow.appendChild(openInDrawerBtn);
        card.appendChild(actRow);

        var threadBox = document.createElement('div');
        threadBox.id = 'student-thread-' + dId;
        threadBox.className = 'cnm-student-thread-box';
        threadBox.style.cssText = 'display: none; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;';
        var fullQ = document.createElement('div');
        fullQ.className = 'mini';
        fullQ.style.cssText = 'color: #F4F7FC; margin-bottom: 8px; white-space: pre-wrap;';
        fullQ.textContent = rawBody;
        threadBox.appendChild(fullQ);

        var repWrap = document.createElement('div');
        repWrap.className = 'cnm-student-thread-replies';
        repWrap.style.cssText = 'display: flex; flex-direction: column; gap: 8px; margin-bottom: 10px;';
        if (!dReplies.length) {
            var emptyRep = document.createElement('div');
            emptyRep.className = 'mini';
            emptyRep.style.color = '#9FB0C7';
            emptyRep.textContent = 'Submitted · Awaiting faculty reply.';
            repWrap.appendChild(emptyRep);
        } else {
            dReplies.forEach(function(rep) {
                var isInstr = Boolean(rep.is_instructor_reply && String(rep.is_instructor_reply) !== '0');
                var rDiv = document.createElement('div');
                rDiv.style.cssText = 'background: ' + (isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B') + '; border: 1px solid ' + (isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52') + '; border-radius: 6px; padding: 8px 10px;';
                var rWho = document.createElement('div');
                rWho.className = 'mini';
                rWho.style.cssText = 'font-weight: 700; color: ' + (isInstr ? '#F2B84B' : '#BBC7D8') + '; margin-bottom: 2px;';
                rWho.textContent = isInstr ? 'Faculty / Support Reply' : 'Your Follow-up';
                var rTxt = document.createElement('div');
                rTxt.className = 'mini';
                rTxt.style.cssText = 'color: #F4F7FC; white-space: pre-wrap;';
                rTxt.textContent = rep.content || '';
                rDiv.appendChild(rWho);
                rDiv.appendChild(rTxt);
                repWrap.appendChild(rDiv);
            });
        }
        threadBox.appendChild(repWrap);

        if (dStatus !== 'resolved') {
            var resBtn = document.createElement('button');
            resBtn.type = 'button';
            resBtn.className = 'btn sm primary cnm-btn-student-resolve';
            resBtn.setAttribute('data-doubt-id', String(dId));
            resBtn.textContent = 'Mark Resolved';
            threadBox.appendChild(resBtn);
        }
        card.appendChild(threadBox);

        if (!existing) {
            list.prepend(card);
        }
        if (typeof window.cnmRenderMath === 'function') {
            window.cnmRenderMath(card);
        }
    }
    window.__cnmUpsertMainColumnDoubtCard = upsertMainColumnDoubtCard;

    function upsertDrawerDoubtCard(d) {
        if (!d || !d.id) return;
        var list = document.getElementById('cnm-drawer-doubts-list');
        if (!list) return;
        var dId = parseInt(d.id, 10);
        var dTs = parseInt(d.timestamp_seconds !== undefined ? d.timestamp_seconds : (d.video_timestamp_seconds || 0), 10) || 0;
        var dRefType = String(d.reference_type || 'video_moment');
        var dSourceId = String(d.source_id || ('t_' + dTs));
        var dSourceTitle = String(d.source_title || '');
        var dStatus = String(d.status || 'open').toLowerCase();
        var dReplies = Array.isArray(d.replies) ? d.replies : [];

        var statusBadgeText = 'Submitted · Awaiting reply';
        if (dStatus === 'answered') {
            statusBadgeText = 'Reply available';
        } else if (dStatus === 'resolved') {
            statusBadgeText = 'Resolved by student';
        }

        var sourceOpenLabel = '▶ ' + formatTime(dTs);
        if (dRefType === 'concept_visual') {
            sourceOpenLabel = 'Open Visual';
        } else if (dRefType === 'formula_resource') {
            sourceOpenLabel = 'Open Formula';
        } else if (dRefType === 'handbook_section') {
            sourceOpenLabel = 'Open Section';
        }

        var existing = list.querySelector('.cnm-drawer-doubt-card[data-doubt-id="' + dId + '"]');
        var card = existing || document.createElement('div');
        card.className = 'cnm-drawer-doubt-card';
        card.setAttribute('data-doubt-id', String(dId));
        card.setAttribute('data-status', dStatus);
        card.setAttribute('data-reference-type', dRefType);
        card.setAttribute('data-source-id', dSourceId);
        card.setAttribute('data-timestamp', String(dTs));
        card.style.cssText = 'background: #070E1B; border: 1px solid #2B3B52; border-radius: 8px; padding: 12px;';
        card.innerHTML = '';

        var topRow = document.createElement('div');
        topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 6px;';
        var stTag = document.createElement('span');
        stTag.className = 'tag cnm-drawer-doubt-status-tag' + (dStatus === 'answered' ? ' gold' : '');
        stTag.setAttribute('data-status', dStatus);
        stTag.textContent = statusBadgeText;

        var openSrcBtn = document.createElement('button');
        openSrcBtn.type = 'button';
        openSrcBtn.className = 'btn sm cnm-drawer-open-ref-btn cnm-drawer-seek-btn';
        openSrcBtn.setAttribute('data-reference-type', dRefType);
        openSrcBtn.setAttribute('data-source-id', dSourceId);
        openSrcBtn.setAttribute('data-timestamp', String(dTs));
        openSrcBtn.style.color = '#F2B84B';
        openSrcBtn.textContent = sourceOpenLabel;

        topRow.appendChild(stTag);
        topRow.appendChild(openSrcBtn);
        card.appendChild(topRow);

        var titleStrong = document.createElement('strong');
        titleStrong.style.cssText = 'display: block; color: #F4F7FC; font-size: 15px; margin-bottom: 4px;';
        titleStrong.textContent = d.title || '';
        card.appendChild(titleStrong);

        if (dSourceTitle) {
            var ctxDiv = document.createElement('div');
            ctxDiv.className = 'mini';
            ctxDiv.style.cssText = 'color: #9FB0C7; font-size: 12px; margin-bottom: 4px;';
            ctxDiv.textContent = 'Context: ' + dSourceTitle;
            card.appendChild(ctxDiv);
        }

        var bodyP = document.createElement('p');
        bodyP.className = 'mini';
        bodyP.style.cssText = 'margin: 0 0 8px 0; color: #BBC7D8; font-size: 14px; white-space: pre-wrap;';
        bodyP.textContent = d.content || '';
        card.appendChild(bodyP);

        var threadDiv = document.createElement('div');
        threadDiv.className = 'cnm-drawer-doubt-thread';
        threadDiv.setAttribute('data-doubt-id', String(dId));
        threadDiv.style.cssText = 'border-top: 1px solid #2B3B52; padding-top: 8px; margin-top: 8px; margin-bottom: 8px; display: flex; flex-direction: column; gap: 8px;';
        if (!dReplies.length) {
            var emptyRep = document.createElement('div');
            emptyRep.className = 'mini cnm-drawer-thread-empty';
            emptyRep.style.cssText = 'color: #9FB0C7; font-size: 13px;';
            emptyRep.textContent = 'No replies yet. Your question is in the faculty queue.';
            threadDiv.appendChild(emptyRep);
        } else {
            dReplies.forEach(function(rep) {
                var isInstr = Boolean(rep.is_instructor_reply && String(rep.is_instructor_reply) !== '0');
                var repCard = document.createElement('div');
                repCard.className = 'cnm-drawer-reply-item';
                repCard.setAttribute('data-is-instructor', isInstr ? '1' : '0');
                repCard.style.cssText = 'background: ' + (isInstr ? 'rgba(242, 184, 75, 0.08)' : '#111A2B') + '; border: 1px solid ' + (isInstr ? 'rgba(242, 184, 75, 0.35)' : '#2B3B52') + '; border-radius: 6px; padding: 8px 10px;';
                var whoDiv = document.createElement('div');
                whoDiv.className = 'mini';
                whoDiv.style.cssText = 'font-weight: 700; color: ' + (isInstr ? '#F2B84B' : '#BBC7D8') + '; font-size: 12px; margin-bottom: 2px;';
                whoDiv.textContent = isInstr ? 'Faculty / Academic Support Reply' : 'Your Follow-up';
                var txtDiv = document.createElement('div');
                txtDiv.className = 'mini';
                txtDiv.style.cssText = 'color: #F4F7FC; font-size: 14px; white-space: pre-wrap;';
                txtDiv.textContent = rep.content || '';
                repCard.appendChild(whoDiv);
                repCard.appendChild(txtDiv);
                threadDiv.appendChild(repCard);
            });
        }
        card.appendChild(threadDiv);

        var actionsRow = document.createElement('div');
        actionsRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 6px; flex-wrap: wrap;';
        var followBtn = document.createElement('button');
        followBtn.type = 'button';
        followBtn.className = 'btn sm cnm-drawer-toggle-followup-btn';
        followBtn.setAttribute('data-doubt-id', String(dId));
        followBtn.textContent = 'Ask follow-up';
        actionsRow.appendChild(followBtn);

        var rightCol = document.createElement('div');
        rightCol.style.cssText = 'display: flex; gap: 6px; flex-wrap: wrap;';
        if (dStatus !== 'resolved') {
            var resBtn = document.createElement('button');
            resBtn.type = 'button';
            resBtn.className = 'btn sm cnm-drawer-resolve-doubt-btn';
            resBtn.setAttribute('data-doubt-id', String(dId));
            resBtn.textContent = '✓ Mark resolved';
            rightCol.appendChild(resBtn);
        } else {
            var reopBtn = document.createElement('button');
            reopBtn.type = 'button';
            reopBtn.className = 'btn sm cnm-drawer-reopen-doubt-btn';
            reopBtn.setAttribute('data-doubt-id', String(dId));
            reopBtn.textContent = '↻ Reopen';
            rightCol.appendChild(reopBtn);
        }
        actionsRow.appendChild(rightCol);
        card.appendChild(actionsRow);

        var followBox = document.createElement('div');
        followBox.className = 'cnm-drawer-followup-box';
        followBox.setAttribute('data-doubt-id', String(dId));
        followBox.style.cssText = 'display: none; flex-direction: column; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px solid #2B3B52;';
        var fLbl = document.createElement('label');
        fLbl.className = 'mini';
        fLbl.style.cssText = 'color: #BBC7D8; font-size: 13px;';
        fLbl.textContent = 'Follow-up in this thread';
        var fInp = document.createElement('textarea');
        fInp.className = 'cnm-drawer-followup-input';
        fInp.rows = 2;
        fInp.placeholder = 'Add a follow-up question or clarification...';
        var fBtns = document.createElement('div');
        fBtns.style.cssText = 'display: flex; justify-content: flex-end; gap: 6px; flex-wrap: wrap;';
        var fCancel = document.createElement('button');
        fCancel.type = 'button';
        fCancel.className = 'btn sm cnm-drawer-cancel-followup-btn';
        fCancel.setAttribute('data-doubt-id', String(dId));
        fCancel.textContent = 'Cancel';
        var fSend = document.createElement('button');
        fSend.type = 'button';
        fSend.className = 'btn sm primary cnm-drawer-send-followup-btn';
        fSend.setAttribute('data-doubt-id', String(dId));
        fSend.textContent = 'Send follow-up';
        fBtns.appendChild(fCancel);
        fBtns.appendChild(fSend);
        followBox.appendChild(fLbl);
        followBox.appendChild(fInp);
        followBox.appendChild(fBtns);
        card.appendChild(followBox);

        if (!existing) {
            list.prepend(card);
        }
        syncSavedDoubtsCounts();
    }
    window.__cnmUpsertDrawerDoubtCard = upsertDrawerDoubtCard;

    function executeDrawerDoubtSubmission(submissionPayload) {
        if (isSubmittingDoubt) return Promise.resolve();
        isSubmittingDoubt = true;
        if (btnConfirmSubmitDoubt) {
            btnConfirmSubmitDoubt.disabled = true;
            btnConfirmSubmitDoubt.textContent = 'Submitting...';
        }
        var retryUncertainBtn = document.getElementById('cnm-btn-retry-uncertain-submission');
        if (retryUncertainBtn) retryUncertainBtn.disabled = true;

        // Preserve any existing unresolved uncertainSubmission unless this is the same operation
        // or no unresolved operation was pending.
        if (!uncertainSubmission || !uncertainSubmission.action_id || uncertainSubmission.action_id === submissionPayload.action_id) {
            uncertainSubmission = {
                action_id: submissionPayload.action_id,
                draft_uid: submissionPayload.draft_uid,
                reference_type: submissionPayload.reference_type,
                source_id: submissionPayload.source_id,
                source_title: submissionPayload.source_title,
                source_context: submissionPayload.source_context,
                timestamp_seconds: submissionPayload.timestamp_seconds,
                title: submissionPayload.title,
                context_note: submissionPayload.context_note,
                content: submissionPayload.content,
                reconcileState: 'in_flight',
                badgeText: 'In flight',
                hidden_banner: false,
                statusMessage: 'Submitting question...'
            };
            safeWriteRecoveryStorage('uncertain', uncertainSubmission);
        }

        return fetch('/wp-json/cnm-dashboard/v1/courses/doubts/submit', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
            body: JSON.stringify({
                action_id: submissionPayload.action_id,
                draft_uid: submissionPayload.draft_uid,
                student_id: studentId,
                course_id: parseInt(CFG.courseId || 0, 10),
                lesson_id: lessonId,
                reference_type: submissionPayload.reference_type,
                source_id: submissionPayload.source_id,
                source_title: submissionPayload.source_title,
                source_context: submissionPayload.source_context,
                video_timestamp_seconds: submissionPayload.timestamp_seconds,
                title: submissionPayload.title,
                content: submissionPayload.content,
                context_note: submissionPayload.context_note
            })
        })
        .then(function(res) {
            if (window.__cnmSimulateLostSubmissionResponse) {
                window.__cnmSimulateLostSubmissionResponse = false;
                throw new Error('Simulated lost submission response after server commit');
            }
            return res.text().then(function(rawText) {
                var parsed = {};
                var parseValid = false;
                try {
                    parsed = JSON.parse(rawText);
                    parseValid = Boolean(parsed && typeof parsed === 'object');
                } catch (e) {
                    parseValid = false;
                }
                return { ok: res.ok, status: res.status, parseValid: parseValid, data: parsed };
            });
        })
        .then(function(r) {
            isSubmittingDoubt = false;
            if (btnConfirmSubmitDoubt) {
                btnConfirmSubmitDoubt.disabled = false;
                btnConfirmSubmitDoubt.textContent = 'Submit question';
            }
            if (retryUncertainBtn) retryUncertainBtn.disabled = false;

            if (r.ok && r.parseValid && r.data && r.data.success) {
                if (uncertainSubmission && uncertainSubmission.action_id === submissionPayload.action_id) {
                    uncertainSubmission = null;
                    safeRemoveRecoveryStorage('uncertain');
                }
                renderUncertainSubmissionBox();

                if (submissionPayload.draft_uid) {
                    safeRemoveRecoveryStorage('draft_' + submissionPayload.draft_uid);
                    var drCard = document.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + submissionPayload.draft_uid.replace(/"/g, '\\"') + '"]');
                    if (drCard) drCard.remove();
                }

                var dbt = r.data.doubt || {
                    id: r.data.doubt_id || 0,
                    title: submissionPayload.title,
                    content: submissionPayload.content,
                    context_note: submissionPayload.context_note,
                    reference_type: submissionPayload.reference_type,
                    source_id: submissionPayload.source_id,
                    source_title: submissionPayload.source_title,
                    timestamp_seconds: submissionPayload.timestamp_seconds,
                    status: 'open',
                    replies: []
                };
                upsertDrawerDoubtCard(dbt);
                upsertMainColumnDoubtCard(dbt);

                // Only clear the composer if the user has not forked it into a new draft
                if (activeComposerDraft.draft_uid === submissionPayload.draft_uid) {
                    isComposerDirty = false;
                    closeDrawerDoubtComposer(true);
                }
                syncSavedDoubtsCounts();
                return r;
            }

            if (previewBox) previewBox.style.display = 'none';
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
            if (composerActionsWrap) composerActionsWrap.style.display = 'flex';

            var copyStr = submissionPayload.title + (submissionPayload.context_note ? ('\n\nContext: ' + submissionPayload.context_note) : '');
            if (r.status === 401) {
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = 'session_expired';
                    uncertainSubmission.badgeText = 'Session expired';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Session expired — Your question and operation ID are preserved below. Sign in again to verify or retry submission.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
                setComposerError('Your login session expired. Your question and operation ID remain preserved.');
                showDrawerRecoveryBanner(
                    'Session expired before confirmation',
                    'Your login session expired. Your question and pending operation ID are preserved below; copy your text before signing in again.',
                    true,
                    copyStr
                );
                return r;
            }
            if (r.status === 403 || r.status === 404) {
                var isUnpub = (r.status === 404 || (r.data && r.data.error === 'unpublished'));
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = isUnpub ? 'unpublished' : 'access_removed';
                    uncertainSubmission.badgeText = isUnpub ? 'Lesson unpublished' : 'Access removed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = ((r.data && r.data.message) || 'Course access or lesson publication status changed.') + ' Your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
                setComposerError((r.data && r.data.message) || 'Course access or lesson publication status changed. Your text and operation ID remain preserved.');
                showDrawerRecoveryBanner(
                    isUnpub ? 'Lesson unpublished' : 'Access removed',
                    (r.data && r.data.message) || 'This question could not be confirmed because access or publication status changed. Your text and operation ID remain preserved below.',
                    true,
                    copyStr
                );
                return r;
            }
            if (r.status === 409) {
                var conflictMsg = (r.data && (r.data.message || r.data.error)) || 'Submission conflict detected.';
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = 'conflict';
                    uncertainSubmission.badgeText = 'Conflict';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = conflictMsg + ' Your pending operation record remains preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
                setComposerError(conflictMsg);
                return r;
            }

            var errMsg = (r.parseValid && r.data && (r.data.message || r.data.error))
                ? String(r.data.message || r.data.error)
                : ('Unable to submit your question right now (HTTP ' + r.status + '). Your text is preserved.');
            setComposerError(errMsg);
            if (uncertainSubmission) {
                uncertainSubmission.reconcileState = 'server_error';
                uncertainSubmission.badgeText = 'Submission failed';
                uncertainSubmission.hidden_banner = false;
                uncertainSubmission.statusMessage = errMsg + ' Your original submission payload and operation ID remain preserved below.';
                safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                renderUncertainSubmissionBox();
            }
            return r;
        })
        .catch(function() {
            isSubmittingDoubt = false;
            if (btnConfirmSubmitDoubt) {
                btnConfirmSubmitDoubt.disabled = false;
                btnConfirmSubmitDoubt.textContent = 'Submit question';
            }
            if (retryUncertainBtn) retryUncertainBtn.disabled = false;

            if (uncertainSubmission) {
                uncertainSubmission.reconcileState = 'network_interrupted';
                uncertainSubmission.badgeText = 'Checking';
                uncertainSubmission.hidden_banner = false;
                uncertainSubmission.statusMessage = 'Connection closed before confirmation arrived. Your original submitted question and operation ID are preserved below.';
                safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                renderUncertainSubmissionBox();
            }
            if (previewBox) previewBox.style.display = 'none';
            if (composerFieldsWrap) composerFieldsWrap.style.display = 'block';
            if (composerActionsWrap) composerActionsWrap.style.display = 'flex';
        });
    }

    if (btnConfirmSubmitDoubt) {
        btnConfirmSubmitDoubt.addEventListener('click', function() {
            var qVal = composerTitleInput ? composerTitleInput.value.trim() : '';
            var nVal = composerNoteInput ? composerNoteInput.value.trim() : '';
            if (!qVal) return;

            if (!activeComposerDraft.action_id) {
                activeComposerDraft.action_id = 's3_dbt_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
            }
            if (!activeComposerDraft.draft_uid) {
                activeComposerDraft.draft_uid = 'dr_' + lessonId + '_' + studentId + '_' + Date.now();
            }
            var fullContent = nVal ? (qVal + '\n\nContext: ' + nVal) : qVal;

            executeDrawerDoubtSubmission({
                action_id: activeComposerDraft.action_id,
                draft_uid: activeComposerDraft.draft_uid,
                reference_type: activeComposerDraft.reference_type || 'video_moment',
                source_id: activeComposerDraft.source_id || ('t_' + (activeComposerDraft.timestamp_seconds || 0)),
                source_title: activeComposerDraft.source_title || '',
                source_context: activeComposerDraft.source_context || '',
                timestamp_seconds: activeComposerDraft.timestamp_seconds || 0,
                title: qVal,
                context_note: nVal,
                content: fullContent
            });
        });
    }

    var btnReconcileSub = document.getElementById('cnm-btn-reconcile-submission');
    var btnRetryUncertainSub = document.getElementById('cnm-btn-retry-uncertain-submission');
    var btnDismissUncertainSub = document.getElementById('cnm-btn-dismiss-uncertain-submission');
    var btnRestoreUncertainSub = document.getElementById('cnm-btn-restore-uncertain-submission');
    var btnAbandonUncertainSub = document.getElementById('cnm-btn-abandon-uncertain-submission');

    if (btnReconcileSub) {
        btnReconcileSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            btnReconcileSub.disabled = true;
            btnReconcileSub.textContent = 'Checking...';

            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/reconcile', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    action_id: uncertainSubmission.action_id,
                    draft_uid: uncertainSubmission.draft_uid || '',
                    lesson_id: lessonId
                })
            })
            .then(function(res) {
                return res.text().then(function(rawText) {
                    var parsed = null;
                    var parseValid = false;
                    try {
                        parsed = JSON.parse(rawText);
                        parseValid = Boolean(parsed && typeof parsed === 'object');
                    } catch (e) {
                        parseValid = false;
                    }
                    return {
                        ok: res.ok,
                        status: res.status,
                        parseValid: parseValid,
                        data: parsed
                    };
                });
            })
            .then(function(r) {
                btnReconcileSub.disabled = false;
                btnReconcileSub.textContent = 'Check submission status';
                if (!uncertainSubmission) return;

                var d = r.data;

                // 1. Invalid / malformed JSON on any status
                if (!r.parseValid || !d) {
                    uncertainSubmission.reconcileState = 'invalid_response';
                    uncertainSubmission.badgeText = 'Status check failed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Status check failed — The server returned an unreadable response. Your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 2. HTTP 200 committed
                if (r.status === 200 && d.success === true && d.reconciled && d.status === 'committed' && d.doubt) {
                    var committedOriginalUid = uncertainSubmission.draft_uid;
                    uncertainSubmission = null;
                    safeRemoveRecoveryStorage('uncertain');
                    renderUncertainSubmissionBox();

                    if (committedOriginalUid) {
                        safeRemoveRecoveryStorage('draft_' + committedOriginalUid);
                        var drCard = document.querySelector('.cnm-drawer-draft-card[data-draft-uid="' + committedOriginalUid.replace(/"/g, '\\"') + '"]');
                        if (drCard) drCard.remove();
                    }
                    upsertDrawerDoubtCard(d.doubt);
                    upsertMainColumnDoubtCard(d.doubt);
                    if (activeComposerDraft.draft_uid === committedOriginalUid) {
                        isComposerDirty = false;
                        closeDrawerDoubtComposer(true);
                    }
                    syncSavedDoubtsCounts();
                    return;
                }

                // 3. HTTP 200 authoritative not_found
                if (r.status === 200 && d.success === true && d.status === 'not_found') {
                    uncertainSubmission.reconcileState = 'not_found';
                    uncertainSubmission.badgeText = 'Not yet received';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Confirmed not yet received by server — Click "Retry original submission" to resend the preserved original payload with the same operation ID, or "Abandon & start new" to discard this retry.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 4. HTTP 401 Session expired
                if (r.status === 401) {
                    uncertainSubmission.reconcileState = 'session_expired';
                    uncertainSubmission.badgeText = 'Session expired';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Session expired — Please sign in again to verify whether your question was received. Your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 5. HTTP 403 Access removed or lesson unpublished
                if (r.status === 403) {
                    var isUnpub = (d.error === 'unpublished' || d.state === 'unpublished');
                    uncertainSubmission.reconcileState = isUnpub ? 'unpublished' : 'access_removed';
                    uncertainSubmission.badgeText = isUnpub ? 'Lesson unpublished' : 'Access removed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = (d.message || (isUnpub ? 'This lesson is no longer published.' : 'Course access is no longer active.')) + ' Could not verify submission status; your pending submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 6. HTTP 409 Conflict (e.g. lesson mismatch or operation mismatch)
                if (r.status === 409) {
                    uncertainSubmission.reconcileState = 'conflict';
                    uncertainSubmission.badgeText = 'Conflict';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = (d.message || d.error || 'Operation conflict detected during status check.') + ' Your pending submission record remains preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                    return;
                }

                // 7. HTTP 500+ or any other non-200 failure
                uncertainSubmission.reconcileState = 'server_error';
                uncertainSubmission.badgeText = 'Status check failed';
                uncertainSubmission.hidden_banner = false;
                uncertainSubmission.statusMessage = (d.message || 'Status check failed due to a server error.') + ' Could not verify whether the server received your question; your pending submission and operation ID remain preserved.';
                safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                renderUncertainSubmissionBox();
            })
            .catch(function() {
                btnReconcileSub.disabled = false;
                btnReconcileSub.textContent = 'Check submission status';
                if (uncertainSubmission) {
                    uncertainSubmission.reconcileState = 'network_error';
                    uncertainSubmission.badgeText = 'Status check failed';
                    uncertainSubmission.hidden_banner = false;
                    uncertainSubmission.statusMessage = 'Could not reach server to check status. Your original submission and operation ID remain preserved.';
                    safeWriteRecoveryStorage('uncertain', uncertainSubmission);
                    renderUncertainSubmissionBox();
                }
            });
        });
    }

    if (btnRetryUncertainSub) {
        btnRetryUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            // Always resend the immutable original payload and original action_id from uncertainSubmission,
            // never any later edits in the composer!
            executeDrawerDoubtSubmission({
                action_id: uncertainSubmission.action_id,
                draft_uid: uncertainSubmission.draft_uid,
                reference_type: uncertainSubmission.reference_type,
                source_id: uncertainSubmission.source_id,
                source_title: uncertainSubmission.source_title,
                source_context: uncertainSubmission.source_context,
                timestamp_seconds: uncertainSubmission.timestamp_seconds,
                title: uncertainSubmission.title,
                context_note: uncertainSubmission.context_note,
                content: uncertainSubmission.content
            });
        });
    }

    if (btnDismissUncertainSub) {
        btnDismissUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            // Hiding the notice preserves action_id and original payload in recovery storage,
            // shows the compact recovery bar, and restores the pending state on reload.
            uncertainSubmission.hidden_banner = true;
            safeWriteRecoveryStorage('uncertain', uncertainSubmission);
            renderUncertainSubmissionBox();
        });
    }

    if (btnRestoreUncertainSub) {
        btnRestoreUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission || !uncertainSubmission.action_id) return;
            uncertainSubmission.hidden_banner = false;
            safeWriteRecoveryStorage('uncertain', uncertainSubmission);
            renderUncertainSubmissionBox();
        });
    }

    if (btnAbandonUncertainSub) {
        btnAbandonUncertainSub.addEventListener('click', function() {
            if (!uncertainSubmission) return;
            var abandonedDraftUid = uncertainSubmission.draft_uid;
            uncertainSubmission = null;
            safeRemoveRecoveryStorage('uncertain');
            renderUncertainSubmissionBox();
            if (activeComposerDraft.draft_uid === abandonedDraftUid) {
                activeComposerDraft.action_id = 's3_dbt_' + lessonId + '_' + studentId + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
                activeComposerDraft.draft_uid = 'dr_' + lessonId + '_' + studentId + '_' + Date.now();
            }
        });
    }

    // Delegated actions for Formula cards, Saved Moments, Private Drafts, and Doubt Threads
    document.addEventListener('click', function(e) {
        // Formula card Save & Ask buttons
        var saveFBtn = e.target.closest('.cnm-btn-save-formula');
        if (saveFBtn) {
            var fId = saveFBtn.getAttribute('data-formula-id') || 'formula_0';
            var fName = saveFBtn.getAttribute('data-formula-name') || 'Formula';
            var fExpr = saveFBtn.getAttribute('data-formula-expr') || '';
            var tsF = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            saveLessonReference({
                reference_type: 'formula_resource',
                source_id: fId,
                source_title: fName,
                source_context: fExpr,
                title: 'Formula: ' + fName,
                timestamp_seconds: tsF
            }, saveFBtn, '✓ Formula saved', 'Save formula');
            return;
        }

        var askFBtn = e.target.closest('.cnm-btn-ask-formula');
        if (askFBtn) {
            var afId = askFBtn.getAttribute('data-formula-id') || 'formula_0';
            var afName = askFBtn.getAttribute('data-formula-name') || 'Formula';
            var afExpr = askFBtn.getAttribute('data-formula-expr') || '';
            var tsAF = video ? Math.floor(clampTimestampToDuration(video.currentTime || 0)) : 0;
            openDrawerDoubtComposer({
                reference_type: 'formula_resource',
                source_id: afId,
                source_title: 'Formula: ' + afName,
                source_context: afExpr,
                timestamp_seconds: tsAF,
                triggerEl: askFBtn
            });
            return;
        }

        // Open saved reference or doubt source target
        var openRefBtn = e.target.closest('.cnm-drawer-open-ref-btn, .cnm-drawer-seek-btn');
        if (openRefBtn) {
            if (openRefBtn.disabled || openRefBtn.getAttribute('aria-disabled') === 'true') return;
            var rType = openRefBtn.getAttribute('data-reference-type') || 'video_moment';
            var sId = openRefBtn.getAttribute('data-source-id') || '';
            var sTs = parseInt(openRefBtn.getAttribute('data-timestamp') || '0', 10) || 0;
            openSavedReferenceTarget(rType, sId, sTs);
            return;
        }

        // Ask doubt from a saved reference card inside Drawer
        var askRefBtn = e.target.closest('.cnm-drawer-ask-ref-btn');
        if (askRefBtn) {
            openDrawerDoubtComposer({
                reference_type: askRefBtn.getAttribute('data-reference-type') || 'video_moment',
                source_id: askRefBtn.getAttribute('data-source-id') || 't_0',
                source_title: askRefBtn.getAttribute('data-source-title') || '',
                source_context: askRefBtn.getAttribute('data-source-context') || '',
                timestamp_seconds: parseInt(askRefBtn.getAttribute('data-timestamp') || '0', 10) || 0,
                triggerEl: askRefBtn,
                forceLoadDraft: !isComposerDirty
            });
            return;
        }

        // Inline personal bookmark label edit / cancel / save
        var editLblBtn = e.target.closest('.cnm-drawer-edit-label-btn');
        if (editLblBtn) {
            var card = editLblBtn.closest('.cnm-drawer-moment-card');
            if (card) {
                var ed = card.querySelector('.cnm-drawer-label-editor');
                if (ed) {
                    var openNow = (ed.style.display !== 'flex');
                    ed.style.display = openNow ? 'flex' : 'none';
                    if (openNow) {
                        var inp = ed.querySelector('.cnm-drawer-label-input');
                        if (inp) inp.focus();
                    }
                }
            }
            return;
        }

        var cancelLblBtn = e.target.closest('.cnm-drawer-cancel-label-btn');
        if (cancelLblBtn) {
            var cCard = cancelLblBtn.closest('.cnm-drawer-moment-card');
            if (cCard) {
                var cEd = cCard.querySelector('.cnm-drawer-label-editor');
                if (cEd) cEd.style.display = 'none';
            }
            return;
        }

        var saveLblBtn = e.target.closest('.cnm-drawer-save-label-btn');
        if (saveLblBtn) {
            var bmId = parseInt(saveLblBtn.getAttribute('data-bookmark-id') || '0', 10);
            var mCard = saveLblBtn.closest('.cnm-drawer-moment-card');
            var inp2 = mCard ? mCard.querySelector('.cnm-drawer-label-input') : null;
            var newTitle = inp2 ? inp2.value.trim() : '';
            if (!bmId || !newTitle) return;
            saveLblBtn.disabled = true;
            saveLblBtn.textContent = 'Saving...';
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks/' + bmId, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ title: newTitle })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                saveLblBtn.disabled = false;
                saveLblBtn.textContent = 'Save label';
                if (d && d.success && d.bookmark) {
                    upsertDrawerMomentCard(d.bookmark);
                    var chipTitle = document.querySelector('.cnm-moment-chip[data-bookmark-id="' + bmId + '"] .cnm-moment-title');
                    if (chipTitle) chipTitle.textContent = d.bookmark.title;
                    showSavedStatusMessage('✓ Personal label updated.', false);
                }
            })
            .catch(function() {
                saveLblBtn.disabled = false;
                saveLblBtn.textContent = 'Save label';
                showSavedStatusMessage('Could not update label. Please retry.', true);
            });
            return;
        }

        // Request / cancel / confirm bookmark removal
        var reqDelBmBtn = e.target.closest('.cnm-drawer-request-delete-bm-btn');
        if (reqDelBmBtn) {
            var dCard0 = reqDelBmBtn.closest('.cnm-drawer-moment-card');
            if (dCard0) {
                var confBox = dCard0.querySelector('.cnm-drawer-delete-confirm');
                if (confBox) confBox.style.display = 'flex';
            }
            return;
        }

        var cancelDelBmBtn = e.target.closest('.cnm-drawer-cancel-delete-bm-btn');
        if (cancelDelBmBtn) {
            var dCard1 = cancelDelBmBtn.closest('.cnm-drawer-moment-card');
            if (dCard1) {
                var confBox1 = dCard1.querySelector('.cnm-drawer-delete-confirm');
                if (confBox1) confBox1.style.display = 'none';
            }
            return;
        }

        var confirmDelBmBtn = e.target.closest('.cnm-drawer-confirm-delete-bm-btn');
        if (confirmDelBmBtn) {
            var delBmId = parseInt(confirmDelBmBtn.getAttribute('data-bookmark-id') || '0', 10);
            var delCard = confirmDelBmBtn.closest('.cnm-drawer-moment-card');
            if (!delBmId) return;
            confirmDelBmBtn.disabled = true;
            confirmDelBmBtn.textContent = 'Removing...';
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/bookmarks/' + delBmId, {
                method: 'DELETE',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d && d.success) {
                    if (delCard) delCard.remove();
                    var chip = document.querySelector('.cnm-moment-chip[data-bookmark-id="' + delBmId + '"]');
                    if (chip) chip.remove();
                    syncSavedDoubtsCounts();
                    showSavedStatusMessage('✓ Saved reference removed.', false);
                } else {
                    confirmDelBmBtn.disabled = false;
                    confirmDelBmBtn.textContent = 'Confirm remove';
                    showSavedStatusMessage('Could not remove reference.', true);
                }
            })
            .catch(function() {
                confirmDelBmBtn.disabled = false;
                confirmDelBmBtn.textContent = 'Confirm remove';
                showSavedStatusMessage('Network error while removing reference.', true);
            });
            return;
        }

        // Resume or delete a saved private draft
        var resumeDraftBtn = e.target.closest('.cnm-btn-resume-draft');
        if (resumeDraftBtn) {
            var drCardEl = resumeDraftBtn.closest('.cnm-drawer-draft-card');
            if (!drCardEl) return;
            openDrawerDoubtComposer({
                draft_uid: drCardEl.getAttribute('data-draft-uid') || '',
                reference_type: drCardEl.getAttribute('data-reference-type') || 'video_moment',
                source_id: drCardEl.getAttribute('data-source-id') || 't_0',
                source_title: drCardEl.getAttribute('data-source-title') || '',
                source_context: drCardEl.getAttribute('data-source-context') || '',
                timestamp_seconds: parseInt(drCardEl.getAttribute('data-timestamp') || '0', 10) || 0,
                title: drCardEl.getAttribute('data-title') || '',
                context_note: drCardEl.getAttribute('data-context-note') || '',
                forceLoadDraft: true
            });
            return;
        }

        var delDraftBtn = e.target.closest('.cnm-btn-delete-draft');
        if (delDraftBtn) {
            var delUid = delDraftBtn.getAttribute('data-draft-uid') || '';
            var delDrCard = delDraftBtn.closest('.cnm-drawer-draft-card');
            if (!delUid) return;
            delDraftBtn.disabled = true;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/doubt-drafts/' + encodeURIComponent(delUid), {
                method: 'DELETE',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                if (d && d.success) {
                    safeRemoveRecoveryStorage('draft_' + delUid);
                    if (delDrCard) delDrCard.remove();
                    if (activeComposerDraft.draft_uid === delUid) {
                        closeDrawerDoubtComposer(true);
                    }
                    syncSavedDoubtsCounts();
                } else {
                    delDraftBtn.disabled = false;
                }
            })
            .catch(function() {
                delDraftBtn.disabled = false;
            });
            return;
        }

        // Main-column thread toggle & Open in Drawer
        var toggleMainThreadBtn = e.target.closest('.cnm-btn-toggle-student-thread');
        if (toggleMainThreadBtn) {
            var tDoubtId = toggleMainThreadBtn.getAttribute('data-doubt-id') || '';
            var tBox = document.getElementById('student-thread-' + tDoubtId);
            if (tBox) {
                tBox.style.display = (tBox.style.display === 'none' || !tBox.style.display) ? 'block' : 'none';
            }
            return;
        }

        var openDoubtInDrawerBtn = e.target.closest('.cnm-btn-open-doubt-in-drawer');
        if (openDoubtInDrawerBtn) {
            openReconnectDrawer('doubts', openDoubtInDrawerBtn);
            return;
        }

        // Follow-up in Drawer doubt thread
        var toggleFollowBtn = e.target.closest('.cnm-drawer-toggle-followup-btn');
        if (toggleFollowBtn) {
            var fCard = toggleFollowBtn.closest('.cnm-drawer-doubt-card');
            if (fCard) {
                var fBox = fCard.querySelector('.cnm-drawer-followup-box');
                if (fBox) {
                    var showF = (fBox.style.display !== 'flex');
                    fBox.style.display = showF ? 'flex' : 'none';
                    if (showF) {
                        var fInput = fBox.querySelector('.cnm-drawer-followup-input');
                        if (fInput) fInput.focus();
                    }
                }
            }
            return;
        }

        var cancelFollowBtn = e.target.closest('.cnm-drawer-cancel-followup-btn');
        if (cancelFollowBtn) {
            var fcCard = cancelFollowBtn.closest('.cnm-drawer-doubt-card');
            if (fcCard) {
                var fcBox = fcCard.querySelector('.cnm-drawer-followup-box');
                if (fcBox) fcBox.style.display = 'none';
            }
            return;
        }

        var sendFollowBtn = e.target.closest('.cnm-drawer-send-followup-btn');
        if (sendFollowBtn) {
            var fDoubtId = parseInt(sendFollowBtn.getAttribute('data-doubt-id') || '0', 10);
            var fsCard = sendFollowBtn.closest('.cnm-drawer-doubt-card');
            var fsInput = fsCard ? fsCard.querySelector('.cnm-drawer-followup-input') : null;
            var followText = fsInput ? fsInput.value.trim() : '';
            if (!fDoubtId || !followText) return;
            sendFollowBtn.disabled = true;
            sendFollowBtn.textContent = 'Sending...';
            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + fDoubtId + '/reply', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    content: followText,
                    action_id: 'rep_dbt_' + fDoubtId + '_' + studentId + '_' + Date.now()
                })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                sendFollowBtn.disabled = false;
                sendFollowBtn.textContent = 'Send follow-up';
                if (d && d.success && d.doubt) {
                    upsertDrawerDoubtCard(d.doubt);
                    upsertMainColumnDoubtCard(d.doubt);
                }
            })
            .catch(function() {
                sendFollowBtn.disabled = false;
                sendFollowBtn.textContent = 'Send follow-up';
            });
            return;
        }

        // Student-controlled doubt resolution (both Drawer and Main Column)
        var resolveBtn = e.target.closest('.cnm-drawer-resolve-doubt-btn, .cnm-btn-student-resolve');
        if (resolveBtn) {
            var dId = parseInt(resolveBtn.getAttribute('data-doubt-id') || '0', 10);
            if (!dId) return;
            resolveBtn.disabled = true;
            resolveBtn.textContent = 'Resolving...';
            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + dId + '/resolve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ action_id: 'res_dbt_' + dId + '_' + studentId + '_' + Date.now() })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                resolveBtn.disabled = false;
                if (d && d.success) {
                    if (d.doubt) {
                        upsertDrawerDoubtCard(d.doubt);
                        upsertMainColumnDoubtCard(d.doubt);
                    } else {
                        var mainCard = document.getElementById('student-doubt-' + dId);
                        if (mainCard) {
                            var mainPill = mainCard.querySelector('.cnm-doubt-status-pill');
                            if (mainPill) { mainPill.textContent = 'RESOLVED'; mainPill.classList.remove('gold'); }
                        }
                        var drCard2 = document.querySelector('.cnm-drawer-doubt-card[data-doubt-id="' + dId + '"]');
                        if (drCard2) {
                            var drTag = drCard2.querySelector('.cnm-drawer-doubt-status-tag');
                            if (drTag) { drTag.textContent = 'Resolved by student'; drTag.classList.remove('gold'); }
                        }
                    }
                } else {
                    resolveBtn.textContent = '✓ Mark resolved';
                }
            })
            .catch(function() {
                resolveBtn.disabled = false;
                resolveBtn.textContent = '✓ Mark resolved';
            });
            return;
        }

        var reopenBtn = e.target.closest('.cnm-drawer-reopen-doubt-btn');
        if (reopenBtn) {
            var rId = parseInt(reopenBtn.getAttribute('data-doubt-id') || '0', 10);
            if (!rId) return;
            reopenBtn.disabled = true;
            reopenBtn.textContent = 'Reopening...';
            fetch('/wp-json/cnm-dashboard/v1/courses/doubts/' + rId + '/reopen', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({ action_id: 'reop_dbt_' + rId + '_' + studentId + '_' + Date.now() })
            })
            .then(function(res) { return res.json(); })
            .then(function(d) {
                reopenBtn.disabled = false;
                if (d && d.success && d.doubt) {
                    upsertDrawerDoubtCard(d.doubt);
                    upsertMainColumnDoubtCard(d.doubt);
                } else {
                    reopenBtn.textContent = '↻ Reopen';
                }
            })
            .catch(function() {
                reopenBtn.disabled = false;
                reopenBtn.textContent = '↻ Reopen';
            });
            return;
        }
    });

    // Auto-open drawer if ?open_drawer=doubts or ?open_drawer=moments (or ?drawer=) is in URL
    try {
        var urlParams = new URLSearchParams(window.location.search);
        var drawerParam = urlParams.get('open_drawer') || urlParams.get('drawer');
        if (drawerParam === 'doubts' || drawerParam === 'moments') {
            openReconnectDrawer(drawerParam, btnOpenDrawer);
        }
        // Highlight and scroll to specific formula entry card if ?formula_id= is present
        var reqFormulaId = urlParams.get('formula_id');
        if (reqFormulaId && reqFormulaId !== 'formula_chart') {
            var frmTargetCard = document.getElementById('formula-card-' + reqFormulaId);
            if (frmTargetCard) {
                if (urlParams.get('tab') === 'formula-chart' && typeof switchLessonTab === 'function') {
                    switchLessonTab('formula-chart', false);
                }
                frmTargetCard.style.boxShadow = '0 0 0 2px rgba(242, 184, 75, 0.7)';
                setTimeout(function() {
                    try { frmTargetCard.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
                }, 80);
            }
        }
        // Highlight and scroll to recorded checkpoint question feedback if #checkpoint-q-{id} is present
        if (window.location.hash && /^#checkpoint-q-\d+$/.test(window.location.hash)) {
            var chkTargetCard = document.getElementById(window.location.hash.substring(1));
            if (chkTargetCard) {
                if (urlParams.get('tab') === 'checkpoint' && typeof switchLessonTab === 'function') {
                    switchLessonTab('checkpoint', false);
                }
                chkTargetCard.style.boxShadow = '0 0 0 2px rgba(242, 184, 75, 0.7)';
                setTimeout(function() {
                    try { chkTargetCard.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
                }, 80);
            }
        }
    } catch (e) {}

    // ------------------------------------------------------------------
    // RECONNECT v1 Slice 5B: Personal Concept Understanding Self-Report
    // ------------------------------------------------------------------
    (function initLessonUnderstandingControls() {
        var undCard = document.getElementById('cnm-lesson-understanding-card');
        if (!undCard) return;

        var badgeEl = document.getElementById('cnm-lesson-understanding-badge');
        var btnUnclear = document.getElementById('cnm-btn-mark-still-unclear');
        var btnClear = document.getElementById('cnm-btn-mark-clear-to-me');
        var feedbackEl = document.getElementById('cnm-lesson-understanding-feedback');
        var recoveryBox = document.getElementById('cnm-lesson-understanding-recovery');
        var errMsgEl = document.getElementById('cnm-lesson-understanding-error-msg');
        var btnRetryUnd = document.getElementById('cnm-btn-retry-understanding');
        var btnReconcileUnd = document.getElementById('cnm-btn-reconcile-understanding');

        var pendingUndStorageKey = 'cnm_pending_und_v1_' + String(studentId) + '_' + String(lessonId);
        var pendingUndOp = null;
        var inFlightUndOp = false;

        function applyConfirmedUnderstandingUI(confirmedState, statusNote) {
            var st = (confirmedState === 'still_unclear' || confirmedState === 'clear_to_me') ? confirmedState : '';
            undCard.setAttribute('data-understanding-state', st);
            if (badgeEl) {
                badgeEl.setAttribute('data-state', st);
                badgeEl.classList.toggle('gold', st === 'still_unclear');
                if (st === 'still_unclear') {
                    badgeEl.style.borderColor = '';
                    badgeEl.style.color = '';
                    badgeEl.textContent = 'Marked: Still unclear';
                } else if (st === 'clear_to_me') {
                    badgeEl.style.borderColor = 'rgba(16,185,129,0.5)';
                    badgeEl.style.color = '#34D399';
                    badgeEl.textContent = '✓ Marked: Clear to me';
                } else {
                    badgeEl.style.borderColor = '';
                    badgeEl.style.color = '';
                    badgeEl.textContent = 'Not marked yet';
                }
            }
            if (btnUnclear) {
                btnUnclear.classList.toggle('primary', st === 'still_unclear');
                btnUnclear.setAttribute('aria-pressed', st === 'still_unclear' ? 'true' : 'false');
            }
            if (btnClear) {
                btnClear.classList.toggle('primary', st === 'clear_to_me');
                btnClear.setAttribute('aria-pressed', st === 'clear_to_me' ? 'true' : 'false');
            }
            if (recoveryBox) recoveryBox.style.display = 'none';
            if (feedbackEl) {
                if (statusNote) {
                    feedbackEl.textContent = statusNote;
                    feedbackEl.style.display = 'block';
                } else {
                    feedbackEl.style.display = 'none';
                }
            }
        }

        function savePendingUnd(op) {
            pendingUndOp = op;
            try {
                if (op) {
                    localStorage.setItem(pendingUndStorageKey, JSON.stringify(op));
                } else {
                    localStorage.removeItem(pendingUndStorageKey);
                }
            } catch (e) {}
        }

        function showUndRecovery(msg) {
            if (errMsgEl) errMsgEl.textContent = msg;
            if (recoveryBox) recoveryBox.style.display = 'block';
            if (feedbackEl) feedbackEl.style.display = 'none';
        }

        function setUndButtonsBusy(busy) {
            if (btnUnclear) btnUnclear.disabled = busy;
            if (btnClear) btnClear.disabled = busy;
            if (btnRetryUnd) btnRetryUnd.disabled = busy;
            if (btnReconcileUnd) btnReconcileUnd.disabled = busy;
        }

        function submitUnderstandingUpdate(targetState, reusePending) {
            if (inFlightUndOp) return;
            var op = reusePending && pendingUndOp ? pendingUndOp : {
                action_id: 'und_' + String(studentId) + '_' + String(lessonId) + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7),
                state: targetState
            };
            savePendingUnd(op);
            inFlightUndOp = true;
            setUndButtonsBusy(true);
            if (feedbackEl) {
                feedbackEl.textContent = 'Saving personal understanding update...';
                feedbackEl.style.display = 'block';
            }

            var url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/understanding' + (isPreviewMode ? '?preview=1' : '');
            fetch(url, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': restNonce },
                body: JSON.stringify({
                    state: op.state,
                    action_id: op.action_id
                })
            })
            .then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(d) {
                    return { ok: res.ok, status: res.status, data: d };
                });
            })
            .then(function(r) {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                if (r.ok && r.data && r.data.success && r.data.understanding) {
                    savePendingUnd(null);
                    var st = r.data.understanding.state || op.state;
                    var wasSuperseded = !!(r.data.superseded || r.data.understanding.superseded || (r.data.idempotent_replay && st !== op.state));
                    var noteMsg = wasSuperseded
                        ? ('✓ Reconciled: your earlier update was superseded; current status is ' + (st === 'still_unclear' ? 'Still unclear.' : 'Clear to me.'))
                        : (st === 'still_unclear'
                            ? '✓ Added to My Revisit List under Still unclear.'
                            : '✓ Updated to Clear to me.');
                    applyConfirmedUnderstandingUI(st, noteMsg);
                } else {
                    var m = (r.data && r.data.message) ? r.data.message : 'Could not confirm understanding update. Retry or reconcile status.';
                    showUndRecovery(m);
                }
            })
            .catch(function() {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                showUndRecovery('Network interruption while updating understanding. Your original request is preserved — retry or reconcile status.');
            });
        }

        function reconcileUnderstandingStatus() {
            if (inFlightUndOp) return;
            inFlightUndOp = true;
            setUndButtonsBusy(true);
            var aid = pendingUndOp && pendingUndOp.action_id ? encodeURIComponent(pendingUndOp.action_id) : '';
            var url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/understanding?reconcile_action_id=' + aid + (isPreviewMode ? '&preview=1' : '') + '&_t=' + Date.now();
            fetch(url, {
                method: 'GET',
                headers: { 'X-WP-Nonce': restNonce }
            })
            .then(function(res) {
                return res.json().catch(function() { return {}; }).then(function(d) {
                    return { ok: res.ok, status: res.status, data: d };
                });
            })
            .then(function(r) {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                if (r.ok && r.data && r.data.success && r.data.understanding) {
                    var u = r.data.understanding;
                    var rec = u.reconciled_action;
                    if (rec && rec.reconciled) {
                        savePendingUnd(null);
                        var isSuperseded = !!(rec.superseded || rec.is_current === false || (pendingUndOp && u.state && u.state !== pendingUndOp.state));
                        var recMsg = isSuperseded
                            ? ('✓ Reconciled: your earlier update was superseded; current status is ' + (u.state === 'still_unclear' ? 'Still unclear.' : 'Clear to me.'))
                            : '✓ Reconciled: your understanding update was already saved.';
                        applyConfirmedUnderstandingUI(u.state || '', recMsg);
                    } else if (pendingUndOp && u.state === pendingUndOp.state) {
                        savePendingUnd(null);
                        applyConfirmedUnderstandingUI(u.state || '', '✓ Reconciled with server status.');
                    } else {
                        applyConfirmedUnderstandingUI(u.state || '', '');
                        if (pendingUndOp) {
                            showUndRecovery('Server status checked: your pending update has not been saved yet. Click Retry update to send it.');
                        }
                    }
                } else {
                    showUndRecovery('Could not verify server status right now. Your pending update is preserved.');
                }
            })
            .catch(function() {
                inFlightUndOp = false;
                setUndButtonsBusy(false);
                showUndRecovery('Network error while checking status. Your pending update is preserved.');
            });
        }

        try {
            var rawStored = localStorage.getItem(pendingUndStorageKey);
            if (rawStored) {
                var parsed = JSON.parse(rawStored);
                if (parsed && parsed.action_id && (parsed.state === 'still_unclear' || parsed.state === 'clear_to_me')) {
                    pendingUndOp = parsed;
                    showUndRecovery('An unconfirmed understanding update (' + (parsed.state === 'still_unclear' ? 'Still unclear' : 'Clear to me') + ') is pending recovery.');
                }
            }
        } catch (e) {}

        if (btnUnclear) {
            btnUnclear.addEventListener('click', function() {
                submitUnderstandingUpdate('still_unclear', false);
            });
        }
        if (btnClear) {
            btnClear.addEventListener('click', function() {
                submitUnderstandingUpdate('clear_to_me', false);
            });
        }
        if (btnRetryUnd) {
            btnRetryUnd.addEventListener('click', function() {
                if (pendingUndOp) {
                    submitUnderstandingUpdate(pendingUndOp.state, true);
                }
            });
        }
        if (btnReconcileUnd) {
            btnReconcileUnd.addEventListener('click', function() {
                reconcileUnderstandingStatus();
            });
        }
    })();
    });
})();
