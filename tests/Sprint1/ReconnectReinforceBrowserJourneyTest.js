const { spawn } = require('child_process');
const http = require('http');

async function main() {
    const args = process.argv.slice(2);
    let stage = '1';
    let adminCookie = '';
    let studentCookie = '';
    let parentCookie = '';
    let unlinkedParentCookie = '';
    let parentShareToken = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let courseId = '';
    let conceptLessonId = '';
    let practiceCourseId = '';
    let practiceLessonId = '';
    let port = '9231';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--stage') stage = args[++i];
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--unlinked-parent-cookie') unlinkedParentCookie = args[++i];
        if (args[i] === '--parent-share-token') parentShareToken = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--concept-lesson-id') conceptLessonId = args[++i];
        if (args[i] === '--practice-course-id') practiceCourseId = args[++i];
        if (args[i] === '--practice-lesson-id') practiceLessonId = args[++i];
        if (args[i] === '--port') port = args[++i];
    }

    console.log(JSON.stringify({
        step: 'init',
        stage,
        siteUrl,
        courseId,
        conceptLessonId,
        practiceCourseId,
        practiceLessonId,
        hasAdminCookie: !!adminCookie,
        hasStudentCookie: !!studentCookie,
        hasParentCookie: !!parentCookie
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${port}`,
        '--disable-gpu',
        '--no-sandbox',
        '--autoplay-policy=no-user-gesture-required',
        'about:blank'
    ]);

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try { chrome.kill(); } catch (e) {}
        }
    }
    process.on('exit', cleanup);
    process.on('SIGINT', cleanup);

    await new Promise(r => setTimeout(r, 1500));

    // Connect to Chrome CDP
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${port}/json/new`, { method: 'PUT' }, res => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve(JSON.parse(data)));
        });
        req.on('error', reject);
        req.end();
    });

    const wsUrl = targetData.webSocketDebuggerUrl;
    const ws = new WebSocket(wsUrl);

    let id = 1;
    const callbacks = new Map();
    const jsErrors = [];

    ws.onmessage = (event) => {
        const msg = JSON.parse(event.data);
        if (msg.id && callbacks.has(msg.id)) {
            const cb = callbacks.get(msg.id);
            callbacks.delete(msg.id);
            if (msg.error) cb.reject(msg.error);
            else cb.resolve(msg.result);
        }
        if (msg.method === 'Page.javascriptDialogOpening') {
            send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        }
        if (msg.method === 'Runtime.consoleAPICalled') {
            // console.log('BROWSER_CONSOLE:', msg.params.args.map(a => a.value || JSON.stringify(a)).join(' '));
        }
        if (msg.method === 'Runtime.exceptionThrown') {
            jsErrors.push(msg.params);
            console.error('Browser JS Exception:', JSON.stringify(msg.params.exceptionDetails));
        }
    };

    function send(method, params = {}) {
        return new Promise((resolve, reject) => {
            const msgId = id++;
            callbacks.set(msgId, { resolve, reject });
            ws.send(JSON.stringify({ id: msgId, method, params }));
        });
    }

    await new Promise(r => ws.onopen = r);

    await send('Runtime.enable');
    await send('Page.enable');
    await send('Network.enable');
    await send('DOM.enable');

    await send('Page.addScriptToEvaluateOnNewDocument', {
        source: 'window.confirm = function() { return true; }; window.alert = function() { return true; };'
    });

    async function setCookie(cookieHeader) {
        await send('Network.clearBrowserCookies');
        if (!cookieHeader) return;
        const [cName, cVal] = cookieHeader.split('=');
        await send('Network.setCookie', {
            name: cName.trim(),
            value: cVal.trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function evalScript(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error('Eval Error: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function navigateAndWait(url, waitMs = 2500) {
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, waitMs));
    }

    async function clickElement(selector, waitAfterMs = 1500) {
        await evalScript(`
            (function() {
                var el = document.querySelector('${selector}');
                if (!el) throw new Error('Element not found for click: ${selector}');
                el.click();
            })()
        `);
        if (waitAfterMs > 0) {
            await new Promise(r => setTimeout(r, waitAfterMs));
        }
    }

    // =========================================================================
    // STAGE 1: Admin Authoring & Student Playback / Checkpoint / Protected Practice
    // =========================================================================
    if (stage === '1') {
        console.log(JSON.stringify({ step: 'stage1_begin' }));

        // ---------------------------------------------------------------------
        // STEP 1: Admin in UI (/admin/courses)
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'admin_open_curriculum' }));
        await setCookie(adminCookie);
        await navigateAndWait(`${siteUrl}/admin/courses`, 3000);

        const pageTitle = await evalScript(`document.title`);
        console.log(JSON.stringify({ step: 'admin_page_loaded', pageTitle }));

        // Link Practice Lesson via Lesson Edit Form controls
        console.log(JSON.stringify({ step: 'admin_open_lesson_edit_modal' }));
        // Click edit button for the concept lesson
        await clickElement(`.cnm-btn-edit-lesson[data-lesson-id="${conceptLessonId}"]`, 1500);

        // Select the practice lesson from crosslink dropdown and save
        console.log(JSON.stringify({ step: 'admin_select_practice_crosslink' }));
        await evalScript(`
            (function() {
                var crosslinkSelect = document.getElementById('cnm-lesson-crosslink');
                if (!crosslinkSelect) throw new Error('Crosslink select element not found');
                crosslinkSelect.value = '${practiceLessonId}';
                // Trigger change event if needed
                crosslinkSelect.dispatchEvent(new Event('change'));
            })()
        `);

        // Submit lesson edit form to persist the crosslink
        console.log(JSON.stringify({ step: 'admin_save_lesson_form' }));
        await clickElement('#cnm-btn-save-lesson-submit', 2500);

        // Re-open curriculum manager to open Checkpoint Modal
        await navigateAndWait(`${siteUrl}/admin/courses`, 2500);

        // Open Checkpoint Modal on the concept lesson
        console.log(JSON.stringify({ step: 'admin_open_checkpoint_modal' }));
        await clickElement(`.cnm-btn-manage-checkpoint[data-lesson-id="${conceptLessonId}"]`, 1800);

        // Populate Checkpoint Title and Passing percentage
        console.log(JSON.stringify({ step: 'admin_fill_checkpoint_form' }));
        await evalScript(`
            (function() {
                document.getElementById('cnm-chk-title').value = "Newton's Laws Conceptual Diagnostic Checkpoint";
                document.getElementById('cnm-chk-passing-percentage').value = '80';
            })()
        `);

        // Configure Question 1
        console.log(JSON.stringify({ step: 'admin_configure_question_1' }));
        await evalScript(`
            (function() {
                var card1 = document.querySelectorAll('.cnm-chk-q-card')[0];
                if (!card1) throw new Error('Question 1 card missing in checkpoint modal');
                card1.querySelector('.cnm-q-prompt').value = 'What is the net force on an object moving with constant velocity in a straight line?';
                var choices = card1.querySelectorAll('.cnm-q-choice-text');
                choices[0].value = 'Zero net force';
                choices[1].value = 'Constant nonzero forward force';
                choices[2].value = 'Inversely proportional to mass';
                choices[3].value = '9.8 Newtons';
                var radios = card1.querySelectorAll('.cnm-q-correct-radio');
                for (var r of radios) {
                    if (r.value === 'A') r.checked = true;
                }
                card1.querySelector('.cnm-q-explanation').value = "By Newton's First Law (Law of Inertia), an object in uniform motion experiences zero net external force.";
            })()
        `);

        // Add Question 2 via "+ Add Another Question" button
        console.log(JSON.stringify({ step: 'admin_add_question_2' }));
        await clickElement('#cnm-btn-add-checkpoint-question', 1000);

        // Configure Question 2
        console.log(JSON.stringify({ step: 'admin_configure_question_2' }));
        await evalScript(`
            (function() {
                var cards = document.querySelectorAll('.cnm-chk-q-card');
                if (cards.length < 2) throw new Error('Second question card not rendered.');
                var card2 = cards[1];
                card2.querySelector('.cnm-q-prompt').value = "According to Newton's Third Law, what is the reaction force to the Earth's gravitational pull on a book resting on a table?";
                var choices = card2.querySelectorAll('.cnm-q-choice-text');
                choices[0].value = 'The normal upward force exerted by the table on the book';
                choices[1].value = "The gravitational pull of the book on the Earth";
                choices[2].value = 'The contact force of the book pushing down on the table';
                choices[3].value = 'Zero (the forces cancel out)';
                var radios = card2.querySelectorAll('.cnm-q-correct-radio');
                for (var r of radios) {
                    if (r.value === 'B') r.checked = true;
                }
                card2.querySelector('.cnm-q-explanation').value = "Newton's Third Law action-reaction pairs act on different bodies: Earth attracts book, so book attracts Earth.";
            })()
        `);

        // Save Checkpoint (Draft)
        console.log(JSON.stringify({ step: 'admin_save_checkpoint_draft' }));
        await clickElement('#cnm-btn-save-checkpoint-submit', 2000);

        // Publish Checkpoint
        console.log(JSON.stringify({ step: 'admin_publish_checkpoint' }));
        await clickElement('#cnm-btn-publish-checkpoint-submit', 2000);

        const chkStatus = await evalScript(`
            (function() {
                var badge = document.getElementById('cnm-chk-status-badge');
                return badge ? badge.textContent.trim() : '';
            })()
        `);
        console.log(JSON.stringify({ step: 'admin_checkpoint_published', chkStatus }));
        if (!chkStatus.includes('Published')) {
            throw new Error('Checkpoint status badge did not transition to Published. Found: ' + chkStatus);
        }

        // Close Checkpoint Modal
        await clickElement('#cnm-btn-close-checkpoint-modal', 1000);

        // ---------------------------------------------------------------------
        // STEP 2: Student Video Playback, Leave & Resume
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'student_open_concept_lesson' }));
        await setCookie(studentCookie);
        await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${conceptLessonId}`, 3000);

        // Verify lesson player page elements
        const initialPlayerCheck = await evalScript(`
            (function() {
                var title = document.querySelector('h1, h2, h3');
                var resourceCard = document.querySelector('.cnm-resource-card');
                var timeReadout = document.getElementById('cnm-time-readout');
                var completionBadge = document.getElementById('cnm-completion-badge');
                return {
                    hasResourceCard: !!resourceCard,
                    timeReadout: timeReadout ? timeReadout.textContent.trim() : '',
                    completionBadge: completionBadge ? completionBadge.textContent.trim() : ''
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_initial_player_check', initialPlayerCheck }));

        // Start playback: click play button
        console.log(JSON.stringify({ step: 'student_click_play' }));
        await clickElement('#cnm-btn-toggle-play', 1000);

        // Seek video to mid position (~40s, 50% of 87s fixture)
        console.log(JSON.stringify({ step: 'student_seek_to_mid_position' }));
        const seekPos = await evalScript(`
            (function() {
                var video = document.getElementById('cnm-lms-video-element');
                if (!video) throw new Error('Lecture video element not found');
                var mid = Math.round((video.duration || 87) * 0.5);
                video.currentTime = mid;
                // Dispatch seeked event to update time readout and trigger heartbeat
                video.dispatchEvent(new Event('seeked'));
                return mid;
            })()
        `);
        await new Promise(r => setTimeout(r, 2000));

        const midProgressCheck = await evalScript(`
            (function() {
                var timeReadout = document.getElementById('cnm-time-readout');
                var completionBadge = document.getElementById('cnm-completion-badge');
                return {
                    timeReadout: timeReadout ? timeReadout.textContent.trim() : '',
                    badgeText: completionBadge ? completionBadge.textContent.trim() : ''
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_mid_progress_check', midProgressCheck }));

        // Confirm completion UI describes playback-position progress accurately without claiming watch coverage or mastery
        if (midProgressCheck.badgeText.toLowerCase().includes('coverage') || midProgressCheck.badgeText.toLowerCase().includes('mastery')) {
            throw new Error('Completion UI incorrectly claimed watch coverage or mastery: ' + midProgressCheck.badgeText);
        }

        // Student leaves page (navigates to /dashboard)
        console.log(JSON.stringify({ step: 'student_leave_page_to_dashboard' }));
        await navigateAndWait(`${siteUrl}/dashboard`, 2500);

        // Student resumes video (navigates back to concept lesson)
        console.log(JSON.stringify({ step: 'student_resume_concept_lesson' }));
        await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${conceptLessonId}`, 3000);

        const resumedCheck = await evalScript(`
            (function() {
                var timeReadout = document.getElementById('cnm-time-readout');
                var video = document.getElementById('cnm-lms-video-element');
                return {
                    timeReadout: timeReadout ? timeReadout.textContent.trim() : '',
                    currentTime: video ? Math.round(video.currentTime) : 0
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_resume_position_verified', resumedCheck }));
        if (Math.abs(resumedCheck.currentTime - seekPos) > 4) {
            throw new Error('Playback resume position was not restored near ' + seekPos + ' seconds. Found: ' + JSON.stringify(resumedCheck));
        }

        // Resume past threshold: seek to 90% (>= 85% threshold)
        console.log(JSON.stringify({ step: 'student_seek_past_threshold' }));
        await evalScript(`
            (function() {
                var video = document.getElementById('cnm-lms-video-element');
                video.currentTime = Math.round((video.duration || 87) * 0.9);
                video.dispatchEvent(new Event('seeked'));
                video.dispatchEvent(new Event('timeupdate'));
            })()
        `);
        await new Promise(r => setTimeout(r, 1500));

        // Mark lesson completed via UI button
        console.log(JSON.stringify({ step: 'student_click_mark_completed' }));
        await clickElement('#cnm-btn-complete-lesson', 3000);

        // Verify completion badge
        const completedBadgeCheck = await evalScript(`
            (function() {
                var badge = document.getElementById('cnm-completion-badge');
                return badge ? badge.textContent.trim() : '';
            })()
        `);
        console.log(JSON.stringify({ step: 'student_video_completed', completedBadgeCheck }));
        if (!completedBadgeCheck.includes('Completed')) {
            throw new Error('Lesson did not mark Completed. Badge says: ' + completedBadgeCheck);
        }

        // ---------------------------------------------------------------------
        // STEP 3: Student Answers and Submits Checkpoint (Attempt #1 with mistake)
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'student_answer_checkpoint' }));
        // Select Choice 'A' for Q1 (Correct) and Choice 'C' for Q2 (Incorrect mistake)
        await evalScript(`
            (function() {
                var qCards = document.querySelectorAll('.cnm-quiz-question-box');
                if (qCards.length < 2) throw new Error('Checkpoint quiz question boxes missing in student UI');
                
                // Q1: Choice A (Correct)
                var q1RadioA = qCards[0].querySelector('input[value="A"]');
                if (q1RadioA) q1RadioA.checked = true;
                
                // Q2: Choice C (Incorrect - Key is B)
                var q2RadioC = qCards[1].querySelector('input[value="C"]');
                if (q2RadioC) q2RadioC.checked = true;
            })()
        `);

        // Click "Save Progress" button
        console.log(JSON.stringify({ step: 'student_save_checkpoint_progress' }));
        await clickElement('#cnm-btn-save-checkpoint-progress', 1800);

        const saveProgStatus = await evalScript(`
            (function() {
                var status = document.getElementById('cnm-checkpoint-save-status');
                return status ? status.textContent.trim() : '';
            })()
        `);
        console.log(JSON.stringify({ step: 'checkpoint_save_progress_status', saveProgStatus }));

        // Click "Submit Checkpoint" button
        console.log(JSON.stringify({ step: 'student_submit_checkpoint' }));
        await clickElement('#cnm-btn-submit-checkpoint', 1500);

        // Wait for evaluation fetch and page reload
        await new Promise(r => setTimeout(r, 4000));
        await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${conceptLessonId}`, 3000);

        // Verify Checkpoint Results Panel for Attempt #1 (50% with mistake on Q2)
        const chkResultsCheck = await evalScript(`
            (function() {
                var badge = document.getElementById('cnm-checkpoint-status-badge');
                var score = document.getElementById('cnm-result-score-percent');
                var correct = document.getElementById('cnm-result-correct-count');
                var explanations = document.querySelectorAll('.cnm-result-question-card');
                var addRevBtn = document.querySelector('.cnm-btn-add-to-revision');
                return {
                    badgeText: badge ? badge.textContent.trim() : '',
                    score: score ? score.textContent.trim() : '',
                    correctCount: correct ? correct.textContent.trim() : '',
                    explanationsCount: explanations.length,
                    hasAddRevisionBtn: !!addRevBtn
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_checkpoint_results_attempt1', chkResultsCheck }));
        if (chkResultsCheck.score !== '50' || !chkResultsCheck.hasAddRevisionBtn) {
            throw new Error('Attempt #1 evaluation did not produce expected 50% mistake or revision button. Found: ' + JSON.stringify(chkResultsCheck));
        }

        // Click "Add to Revision" on the missed question
        console.log(JSON.stringify({ step: 'student_click_add_to_revision' }));
        await clickElement('.cnm-btn-add-to-revision', 2000);

        const revBadgeCheck = await evalScript(`
            (function() {
                var badge = document.querySelector('.cnm-badge-in-revision');
                return {
                    hasBadge: !!badge,
                    badgeText: badge ? badge.textContent.trim() : ''
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_added_to_revision_verified', revBadgeCheck }));
        if (!revBadgeCheck.hasBadge || !revBadgeCheck.badgeText.includes('In Revision Queue')) {
            throw new Error('Revision badge not displayed after adding mistake. Found: ' + JSON.stringify(revBadgeCheck));
        }

        // Open Revision Queue in Refocus OS
        console.log(JSON.stringify({ step: 'student_open_refocus_review_queue' }));
        await navigateAndWait(`${siteUrl}/dashboard#refocus-power-planner`, 3500);

        const queueItemCheck = await evalScript(`
            (async function() {
                var container = document.getElementById('cnmRqItemsContainer');
                if (!container && typeof showPage === 'function') {
                    showPage('refocus-power-planner');
                }
                if (typeof window.cnmFetchReviewQueue === 'function') {
                    await window.cnmFetchReviewQueue();
                }
                
                // Allow async fetch & DOM render
                await new Promise(r => setTimeout(r, 1000));

                var items = document.querySelectorAll('#cnmRqItemsContainer .cnm-card[data-item-uid]');
                if (!items || items.length === 0) {
                    throw new Error('No review queue item cards found in #cnmRqItemsContainer');
                }

                // Locate the target review card for the physics checkpoint question
                var targetCard = null;
                for (var card of items) {
                    var text = card.textContent || '';
                    if (text.includes("Newton's Third Law") || text.includes("gravitational pull on a book")) {
                        targetCard = card;
                        break;
                    }
                }

                if (!targetCard) {
                    throw new Error("Revision queue card for Newton's Third Law question not found in queue items.");
                }

                var cardText = targetCard.textContent || '';
                var expectedPrompt = "According to Newton's Third Law, what is the reaction force to the Earth's gravitational pull on a book resting on a table?";
                var expectedSubject = "Physics";
                var expectedExplanationSnippet = "Newton's Third Law action-reaction pairs act on different bodies: Earth attracts book, so book attracts Earth.";

                if (!cardText.includes(expectedPrompt)) {
                    throw new Error('Missing or mismatched frozen question prompt in review queue card. Expected: ' + expectedPrompt + ' | Found: ' + cardText);
                }

                if (!cardText.includes(expectedSubject)) {
                    throw new Error('Missing or mismatched taxonomy (Physics) in review queue card. Found: ' + cardText);
                }

                // Click "⚡ Review" button to open the recall modal and verify frozen prompt, explanation and taxonomy
                var reviewBtn = targetCard.querySelector('.cnm-rq-action-review');
                if (reviewBtn) {
                    reviewBtn.click();
                } else {
                    var uid = targetCard.getAttribute('data-item-uid');
                    if (typeof window.openReviewRecallModalByUid === 'function') {
                        window.openReviewRecallModalByUid(uid);
                    }
                }

                await new Promise(r => setTimeout(r, 600));

                var promptEl = document.getElementById('recallModalPromptText');
                var noteEl = document.getElementById('recallModalSavedNoteText');
                var subjEl = document.getElementById('recallModalSubjectTag');

                var modalPrompt = promptEl ? promptEl.textContent.trim() : '';
                var modalNote = noteEl ? noteEl.textContent.trim() : '';
                var modalSubj = subjEl ? subjEl.textContent.trim() : '';

                if (modalPrompt !== expectedPrompt) {
                    throw new Error('Recall modal prompt mismatch! Expected: "' + expectedPrompt + '" | Found: "' + modalPrompt + '"');
                }

                if (!modalNote.includes(expectedExplanationSnippet)) {
                    throw new Error('Recall modal explanation mismatch! Expected to include: "' + expectedExplanationSnippet + '" | Found: "' + modalNote + '"');
                }

                if (modalSubj !== expectedSubject) {
                    throw new Error('Recall modal subject taxonomy mismatch! Expected: "' + expectedSubject + '" | Found: "' + modalSubj + '"');
                }

                // Close recall modal
                var closeBtn = document.getElementById('closeRecallModalBtn');
                if (closeBtn) closeBtn.click();

                return {
                    matchedPrompt: modalPrompt,
                    matchedSubject: modalSubj,
                    hasExplanation: true,
                    itemUid: targetCard.getAttribute('data-item-uid')
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_verified_queue_item_content', queueItemCheck }));

        // Return to Lesson Player for retake
        console.log(JSON.stringify({ step: 'student_return_to_lesson_player' }));
        await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${conceptLessonId}`, 3000);

        // Click "Retake Checkpoint"
        console.log(JSON.stringify({ step: 'student_click_retake_checkpoint' }));
        await clickElement('#cnm-btn-retake-checkpoint', 2500);

        // Answer Attempt #2 with 100% correct answers (Q1: A, Q2: B)
        console.log(JSON.stringify({ step: 'student_answer_attempt_2' }));
        await evalScript(`
            (function() {
                var qCards = document.querySelectorAll('.cnm-quiz-question-box');
                if (qCards.length < 2) throw new Error('Retake checkpoint question boxes missing');
                var q1RadioA = qCards[0].querySelector('input[value="A"]');
                if (q1RadioA) q1RadioA.checked = true;
                var q2RadioB = qCards[1].querySelector('input[value="B"]');
                if (q2RadioB) q2RadioB.checked = true;
            })()
        `);

        // Submit Attempt #2
        console.log(JSON.stringify({ step: 'student_submit_attempt_2' }));
        await clickElement('#cnm-btn-submit-checkpoint', 1500);
        await new Promise(r => setTimeout(r, 4000));
        await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${conceptLessonId}`, 3000);

        // Verify Attempt #2 Results: PASSED 100%
        const attempt2Results = await evalScript(`
            (function() {
                var badge = document.getElementById('cnm-checkpoint-status-badge');
                var score = document.getElementById('cnm-result-score-percent');
                var attemptSwitcher = document.getElementById('cnm-checkpoint-attempt-switcher');
                return {
                    badgeText: badge ? badge.textContent.trim() : '',
                    score: score ? score.textContent.trim() : '',
                    hasAttemptSwitcher: !!attemptSwitcher
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_attempt_2_results', attempt2Results }));
        if (attempt2Results.score !== '100' || !attempt2Results.badgeText.includes('PASSED') || !attempt2Results.hasAttemptSwitcher) {
            throw new Error('Attempt #2 did not evaluate to 100% PASSED with attempt switcher. Found: ' + JSON.stringify(attempt2Results));
        }

        // Switch to Attempt #1 using Attempt Switcher UI control and confirm original 50% results remain immutable
        console.log(JSON.stringify({ step: 'student_switch_to_attempt_1_via_ui_control' }));
        await clickElement('.cnm-attempt-switch-btn[data-attempt-number="1"]', 3000);

        const attempt1SwitchCheck = await evalScript(`
            (function() {
                var score = document.getElementById('cnm-result-score-percent');
                var viewingBadge = document.querySelector('.cnm-attempt-switch-btn[data-attempt-number="1"]');
                var hasRevisionBadge = !!document.querySelector('.cnm-badge-in-revision');
                return {
                    score: score ? score.textContent.trim() : '',
                    viewingText: viewingBadge ? viewingBadge.textContent.trim() : '',
                    hasRevisionBadge: hasRevisionBadge
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_attempt_1_immutable_confirmed', attempt1SwitchCheck }));
        if (attempt1SwitchCheck.score !== '50' || !attempt1SwitchCheck.hasRevisionBadge) {
            throw new Error('Attempt #1 results were not preserved immutably upon attempt switching! Found: ' + JSON.stringify(attempt1SwitchCheck));
        }

        // Switch back to Attempt #2 using Attempt Switcher UI control
        console.log(JSON.stringify({ step: 'student_switch_back_to_attempt_2_via_ui_control' }));
        await clickElement('.cnm-attempt-switch-btn[data-attempt-number="2"]', 3000);

        // ---------------------------------------------------------------------
        // STEP 4: Student Sees and Clicks Practice Recommendation (Unentitled)
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'student_inspect_recommendation_card' }));
        const recCard = await evalScript(`
            (function() {
                var card = document.getElementById('cnm-checkpoint-recommendation-card');
                var btn = document.getElementById('cnm-btn-go-to-practice');
                var msg = document.getElementById('cnm-recommendation-message');
                return {
                    hasCard: !!card,
                    hasBtn: !!btn,
                    actionUrl: btn ? btn.getAttribute('href') : '',
                    message: msg ? msg.textContent.trim() : ''
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'practice_recommendation_found', recCard }));
        if (!recCard.hasBtn) {
            throw new Error('Practice recommendation button not found on checkpoint results panel');
        }

        // Click Practice Recommendation link -> navigates to /dashboard/courses/lesson/{practiceLessonId}
        console.log(JSON.stringify({ step: 'student_click_practice_recommendation' }));
        await clickElement('#cnm-btn-go-to-practice', 3000);

        // Verify that without REINFORCE access, practice content is strictly protected (403 Access Denied)
        const unentitledPracticeCheck = await evalScript(`
            (function() {
                var bodyText = document.body.innerText;
                var isDenied = bodyText.includes('Access Denied') || bodyText.includes('lack active product entitlement') || bodyText.includes('403');
                var hasPlayer = !!document.querySelector('.cnm-lms-player-container');
                return {
                    isDenied: isDenied,
                    hasPlayer: hasPlayer,
                    bodySnippet: bodyText.substring(0, 150)
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'unentitled_practice_protected_check', unentitledPracticeCheck }));
        if (!unentitledPracticeCheck.isDenied || unentitledPracticeCheck.hasPlayer) {
            throw new Error('Practice content was not protected against unentitled student! Snippet: ' + unentitledPracticeCheck.bodySnippet);
        }

        console.log(JSON.stringify({ step: 'stage1_completed_successfully' }));
    }

    // =========================================================================
    // STAGE 2: Entitled Practice Lesson Open, Student Dashboard, Parent View
    // =========================================================================
    if (stage === '2') {
        console.log(JSON.stringify({ step: 'stage2_begin' }));

        // ---------------------------------------------------------------------
        // STEP 5: Student Opens Practice Lesson with Authorized Entitlement
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'student_open_entitled_practice_lesson' }));
        await setCookie(studentCookie);
        await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${practiceLessonId}`, 3000);

        const entitledPracticeCheck = await evalScript(`
            (function() {
                var player = document.querySelector('.cnm-lms-player-container');
                var title = document.querySelector('h1, h2, h3');
                var crosslink = document.querySelector('.cnm-crosslink-card');
                return {
                    hasPlayer: !!player,
                    lessonTitle: title ? title.textContent.trim() : '',
                    hasConceptCrosslink: !!crosslink
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'entitled_practice_opened_successfully', entitledPracticeCheck }));
        if (!entitledPracticeCheck.hasPlayer) {
            throw new Error('Entitled student failed to open practice lesson player after entitlement grant.');
        }

        // ---------------------------------------------------------------------
        // STEP 6: Student Dashboard Displays Resulting Academic Evidence
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'student_open_dashboard' }));
        await navigateAndWait(`${siteUrl}/dashboard`, 3000);

        const dashboardCheck = await evalScript(`
            (function() {
                var courseProgCard = document.getElementById('cnm-student-course-progress-card');
                var completedBadge = document.getElementById('cnm-student-completed-lectures-badge');
                var recentTitle = document.getElementById('cnm-student-recent-lesson-title');
                var resumeBtn = document.getElementById('cnm-btn-resume-recent-lesson');
                var journeyWidget = document.getElementById('journeyWidget');
                return {
                    hasCourseProgressCard: !!courseProgCard,
                    completedBadge: completedBadge ? completedBadge.textContent.trim() : '',
                    recentTitle: recentTitle ? recentTitle.textContent.trim() : '',
                    hasResumeBtn: !!resumeBtn,
                    hasJourneyWidget: !!journeyWidget
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'student_dashboard_academic_evidence', dashboardCheck }));
        if (!dashboardCheck.hasCourseProgressCard) {
            throw new Error('Student dashboard does not display the Academic Progress / Course Progress card.');
        }

        // ---------------------------------------------------------------------
        // STEP 7: Linked Parent Sees Permitted Academic Progress
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'parent_open_portal' }));
        await setCookie(parentCookie);
        await navigateAndWait(`${siteUrl}/parent?share_token=${parentShareToken}`, 3000);

        const parentViewCheck = await evalScript(`
            (function() {
                var bodyText = document.body.innerText;
                var hasAcademicCard = bodyText.includes('ACADEMIC PROGRESS') || !!document.querySelector('.cnm-parent-card');
                var hasCheckpointTitle = bodyText.includes("Newton's Laws Conceptual Diagnostic Checkpoint") || bodyText.includes("Mechanics Checkpoint") || bodyText.includes("Newton's Laws");
                var hasScore = bodyText.includes('100.0%') || bodyText.includes('100%');
                var hasTaxonomy = bodyText.includes('Physics') || bodyText.includes('Mechanics');
                var leaksReflection = bodyText.includes('Confidential student journal') || bodyText.includes('severe exam anxiety');
                return {
                    hasAcademicCard: hasAcademicCard,
                    hasCheckpointTitle: hasCheckpointTitle,
                    hasScore: hasScore,
                    hasTaxonomy: hasTaxonomy,
                    leaksReflection: leaksReflection
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'parent_portal_academic_progress_check', parentViewCheck }));
        if (!parentViewCheck.hasAcademicCard || !parentViewCheck.hasScore) {
            throw new Error('Parent portal failed to display permitted academic progress.');
        }
        if (parentViewCheck.leaksReflection) {
            throw new Error('CRITICAL PRIVACY VIOLATION: Parent portal leaked confidential student reflections!');
        }

        // ---------------------------------------------------------------------
        // STEP 8: Unlinked Parent Receives Denial
        // ---------------------------------------------------------------------
        console.log(JSON.stringify({ step: 'unlinked_parent_access_attempt' }));
        await setCookie(unlinkedParentCookie);
        await navigateAndWait(`${siteUrl}/parent?share_token=invalid_unlinked_token_999`, 2000);

        const denialCheck = await evalScript(`
            (function() {
                var bodyText = document.body.innerText;
                return {
                    isDenied: bodyText.includes('Access Denied') || bodyText.includes('Unauthorized') || bodyText.includes('403') || bodyText.includes('Invalid') || bodyText.includes('Forbidden') || bodyText.includes('No student associated')
                };
            })()
        `);
        console.log(JSON.stringify({ step: 'unlinked_parent_denial_check', denialCheck }));
        if (!denialCheck.isDenied) {
            throw new Error('Unlinked parent was not denied access to the parent portal.');
        }

        console.log(JSON.stringify({ step: 'stage2_completed_successfully' }));
    }

    console.log(JSON.stringify({ step: 'all_browser_journey_steps_passed' }));
    process.exit(0);
}

main().catch(err => {
    console.error('Browser Journey Test Fatal Error:', err.message);
    process.exit(1);
});
