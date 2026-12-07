const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let adminCookie = '';
    let studentCookie = '';
    let unentitledCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let courseId = '';
    let lessonId = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--unentitled-cookie') unentitledCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        courseId,
        lessonId,
        hasAdminCookie: !!adminCookie,
        hasStudentCookie: !!studentCookie,
        hasUnentitledCookie: !!unentitledCookie
    }));

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const chrome = spawn(chromePath, [
        '--headless=new',
        '--remote-debugging-port=9229',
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

    // Connect to CDP
    const targetData = await new Promise((resolve, reject) => {
        const req = http.request('http://127.0.0.1:9229/json/new', { method: 'PUT' }, res => {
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

    async function navigateAndWait(url, waitMs = 2000) {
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
    // STEP 1: Admin Curriculum & Checkpoint Creation / Publication
    // =========================================================================
    console.log(JSON.stringify({ step: 'admin_login_and_navigate' }));
    await setCookie(adminCookie);
    await navigateAndWait(siteUrl + '/admin/courses', 2500);

    const adminHeading = await evalScript(`document.querySelector('h1') ? document.querySelector('h1').textContent : ''`);
    console.log(JSON.stringify({ step: 'admin_heading_check', heading: adminHeading }));
    if (!adminHeading.includes('Curriculum & Course Management')) {
        throw new Error('Admin courses page failed to load correctly.');
    }

    // Expand section for our lesson if needed
    console.log(JSON.stringify({ step: 'open_checkpoint_modal_for_lesson', lessonId }));
    const modalOpened = await evalScript(`
        (function() {
            var btn = document.querySelector('.cnm-btn-manage-checkpoint[data-lesson-id="${lessonId}"]');
            if (!btn) return { success: false, error: 'Checkpoint button not found for lesson ' + ${lessonId} };
            btn.click();
            return { success: true };
        })()
    `);
    if (!modalOpened.success) {
        throw new Error('Could not click manage checkpoint button: ' + modalOpened.error);
    }

    await new Promise(r => setTimeout(r, 1800));

    // Verify modal is visible
    const modalVisible = await evalScript(`
        (function() {
            var modal = document.getElementById('cnm-checkpoint-modal');
            return modal && modal.style.display !== 'none';
        })()
    `);
    console.log(JSON.stringify({ step: 'verify_checkpoint_modal_open', modalVisible }));
    if (!modalVisible) {
        throw new Error('Checkpoint modal did not open.');
    }

    // Wait until at least 1 question card is rendered
    await evalScript(`
        (function() {
            var cards = document.querySelectorAll('.cnm-chk-q-card');
            if (cards.length === 0) throw new Error('No question card rendered in modal.');
        })()
    `);

    // Populate Checkpoint Title and Passing percentage
    console.log(JSON.stringify({ step: 'admin_fill_checkpoint_form' }));
    await evalScript(`
        (function() {
            document.getElementById('cnm-chk-title').value = 'Phase C Browser Checkpoint: Real Gas Principles';
            document.getElementById('cnm-chk-passing-percentage').value = '70';
        })()
    `);

    // Configure Question 1
    await evalScript(`
        (function() {
            var card1 = document.querySelectorAll('.cnm-chk-q-card')[0];
            card1.querySelector('.cnm-q-prompt').value = 'For a van der Waals real gas, what is the critical compressibility factor Z_c?';
            var choices = card1.querySelectorAll('.cnm-q-choice-text');
            choices[0].value = '0.250';
            choices[1].value = '0.375';
            choices[2].value = '0.500';
            choices[3].value = '1.000';
            var radios = card1.querySelectorAll('.cnm-q-correct-radio');
            for (var r of radios) {
                if (r.value === 'B') r.checked = true;
            }
            card1.querySelector('.cnm-q-explanation').value = 'Using critical constants a and b, Z_c = P_c V_c / (R T_c) = 3/8 = 0.375 exactly.';
        })()
    `);

    // Add Question 2 via "+ Add Another Question" button
    console.log(JSON.stringify({ step: 'admin_add_question_2_via_button' }));
    await clickElement('#cnm-btn-add-checkpoint-question', 800);

    // Configure Question 2
    await evalScript(`
        (function() {
            var cards = document.querySelectorAll('.cnm-chk-q-card');
            if (cards.length < 2) throw new Error('Second question card not added.');
            var card2 = cards[1];
            card2.querySelector('.cnm-q-prompt').value = 'At the Boyle temperature T_B, which virial coefficient vanishes to zero?';
            var choices = card2.querySelectorAll('.cnm-q-choice-text');
            choices[0].value = 'First virial coefficient B_1';
            choices[1].value = 'Second virial coefficient B_2';
            choices[2].value = 'Third virial coefficient B_3';
            choices[3].value = 'Joule-Thomson coefficient mu_JT';
            var radios = card2.querySelectorAll('.cnm-q-correct-radio');
            for (var r of radios) {
                if (r.value === 'B') r.checked = true;
            }
            card2.querySelector('.cnm-q-explanation').value = 'At T_B = a/(Rb), the second virial coefficient B_2(T) = b - a/(RT) becomes zero.';
        })()
    `);

    // Save checkpoint via form submit button
    console.log(JSON.stringify({ step: 'admin_click_save_checkpoint_button' }));
    await clickElement('#cnm-btn-save-checkpoint-submit', 2000);

    const saveAlert = await evalScript(`
        (function() {
            var alertSuccess = document.getElementById('cnm-chk-alert-success');
            var alertError = document.getElementById('cnm-chk-alert-error');
            return {
                successVisible: alertSuccess && alertSuccess.style.display !== 'none',
                successText: alertSuccess ? alertSuccess.textContent : '',
                errorVisible: alertError && alertError.style.display !== 'none',
                errorText: alertError ? alertError.textContent : ''
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'save_checkpoint_outcome', saveAlert }));
    if (saveAlert.errorVisible) {
        throw new Error('Save checkpoint failed: ' + saveAlert.errorText);
    }

    // Publish checkpoint via publish button
    console.log(JSON.stringify({ step: 'admin_click_publish_checkpoint_button' }));
    await clickElement('#cnm-btn-publish-checkpoint-submit', 2000);

    const publishStatus = await evalScript(`
        (function() {
            var badge = document.getElementById('cnm-chk-status-badge');
            return badge ? badge.textContent : '';
        })()
    `);
    console.log(JSON.stringify({ step: 'publish_checkpoint_outcome', publishStatus }));
    if (!publishStatus.toLowerCase().includes('published')) {
        throw new Error('Checkpoint status did not become published: ' + publishStatus);
    }

    // Close modal
    await clickElement('#cnm-btn-close-checkpoint-modal', 500);

    // =========================================================================
    // STEP 2: Entitled Student Save & Resume Journey
    // =========================================================================
    console.log(JSON.stringify({ step: 'student_login_and_navigate_to_lesson', lessonId }));
    await setCookie(studentCookie);
    await navigateAndWait(siteUrl + '/dashboard/courses/lesson/' + lessonId, 2500);

    // Verify Checkpoint Card on Player Page
    const chkCardData = await evalScript(`
        (function() {
            var card = document.getElementById('cnm-lesson-checkpoint-card');
            var title = document.getElementById('cnm-checkpoint-title');
            var badge = document.getElementById('cnm-checkpoint-status-badge');
            var qBoxes = document.querySelectorAll('.cnm-quiz-question-box');
            return {
                cardPresent: !!card,
                title: title ? title.textContent : '',
                statusBadge: badge ? badge.textContent : '',
                questionCount: qBoxes.length
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'student_checkpoint_card_check', chkCardData }));
    if (!chkCardData.cardPresent || chkCardData.questionCount !== 2) {
        throw new Error('Student checkpoint card missing or questions count mismatch: ' + JSON.stringify(chkCardData));
    }

    // Select Choice B on Question 1
    console.log(JSON.stringify({ step: 'student_select_q1_choice_B' }));
    await evalScript(`
        (function() {
            var qBoxes = document.querySelectorAll('.cnm-quiz-question-box');
            var q1Box = qBoxes[0];
            var radioB = q1Box.querySelector('.cnm-quiz-choice-input[value="B"]');
            if (!radioB) throw new Error('Choice B not found in Q1');
            radioB.click();
        })()
    `);

    // Click "Save Progress" button
    console.log(JSON.stringify({ step: 'student_click_save_progress_button' }));
    await clickElement('#cnm-btn-save-checkpoint-progress', 2000);

    const saveProgressStatus = await evalScript(`
        (function() {
            var statusEl = document.getElementById('cnm-checkpoint-save-status');
            return statusEl ? statusEl.textContent : '';
        })()
    `);
    console.log(JSON.stringify({ step: 'student_save_progress_status', saveProgressStatus }));
    if (!saveProgressStatus.includes('Progress saved')) {
        throw new Error('Save progress failed to display success: ' + saveProgressStatus);
    }

    // Reload page to verify resume
    console.log(JSON.stringify({ step: 'student_reload_page_to_verify_resume' }));
    await navigateAndWait(siteUrl + '/dashboard/courses/lesson/' + lessonId, 2500);

    const resumedState = await evalScript(`
        (function() {
            var qBoxes = document.querySelectorAll('.cnm-quiz-question-box');
            var q1Box = qBoxes[0];
            var radioB = q1Box.querySelector('.cnm-quiz-choice-input[value="B"]');
            var q2Box = qBoxes[1];
            var q2Checked = q2Box.querySelector('.cnm-quiz-choice-input:checked');
            return {
                q1BChecked: radioB ? radioB.checked : false,
                q2HasChecked: !!q2Checked
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'student_resumed_answers_verification', resumedState }));
    if (!resumedState.q1BChecked || resumedState.q2HasChecked) {
        throw new Error('Resume verification failed: ' + JSON.stringify(resumedState));
    }

    // =========================================================================
    // STEP 3: Student Submission, Server-Side Marking, & Review Panel
    // =========================================================================
    console.log(JSON.stringify({ step: 'student_answer_q2_and_submit' }));
    // Select Choice B on Question 2
    await evalScript(`
        (function() {
            var qBoxes = document.querySelectorAll('.cnm-quiz-question-box');
            var q2Box = qBoxes[1];
            var radioB = q2Box.querySelector('.cnm-quiz-choice-input[value="B"]');
            if (!radioB) throw new Error('Choice B not found in Q2');
            radioB.click();
        })()
    `);

    // Click "Submit Checkpoint" button
    console.log(JSON.stringify({ step: 'student_click_submit_checkpoint_button' }));
    await clickElement('#cnm-btn-submit-checkpoint', 1000);

    // Wait for server submission and page reload
    for (let attempts = 0; attempts < 20; attempts++) {
        await new Promise(r => setTimeout(r, 500));
        const check = await evalScript(`
            (function() {
                var p = document.getElementById('cnm-checkpoint-results-panel');
                return p && p.style.display !== 'none';
            })()
        `);
        if (check) break;
    }

    // Verify submission outcome & results panel
    const resultsData = await evalScript(`
        (function() {
            var resultsPanel = document.getElementById('cnm-checkpoint-results-panel');
            var isVisible = resultsPanel && resultsPanel.style.display !== 'none';
            var scoreEl = document.getElementById('cnm-result-score-percent');
            var corEl = document.getElementById('cnm-result-stat-correct');
            var incorEl = document.getElementById('cnm-result-stat-incorrect');
            var statusBadge = document.getElementById('cnm-checkpoint-status-badge');
            var detailedCards = document.querySelectorAll('.cnm-result-question-card');
            var hasRetakeBtn = !!document.getElementById('cnm-btn-retake-checkpoint');
            var errBox = document.getElementById('cnm-checkpoint-error-box');
            var submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
            return {
                resultsPanelVisible: isVisible,
                scorePercent: scoreEl ? scoreEl.textContent.trim() : '',
                correctCount: corEl ? corEl.textContent.trim() : '',
                incorrectCount: incorEl ? incorEl.textContent.trim() : '',
                statusBadge: statusBadge ? statusBadge.textContent.trim() : '',
                detailedCardCount: detailedCards.length,
                hasRetakeBtn: hasRetakeBtn,
                errorBoxVisible: errBox ? errBox.style.display !== 'none' : false,
                errorBoxText: errBox ? errBox.textContent : '',
                submitBtnText: submitBtn ? submitBtn.textContent : ''
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'student_submission_results_verification', resultsData }));

    if (!resultsData.resultsPanelVisible) {
        throw new Error('Results panel not visible after checkpoint submission.');
    }
    if (parseFloat(resultsData.scorePercent) !== 100) {
        throw new Error('Expected 100% score but got: ' + resultsData.scorePercent);
    }
    if (parseInt(resultsData.correctCount, 10) !== 2 || parseInt(resultsData.incorrectCount, 10) !== 0) {
        throw new Error('Correct/Incorrect counts mismatch: ' + JSON.stringify(resultsData));
    }
    if (!resultsData.statusBadge.includes('PASSED')) {
        throw new Error('Status badge did not report PASSED: ' + resultsData.statusBadge);
    }
    if (resultsData.detailedCardCount !== 2) {
        throw new Error('Expected 2 detailed review question cards, found: ' + resultsData.detailedCardCount);
    }
    if (!resultsData.hasRetakeBtn) {
        throw new Error('Retake button not present on results panel.');
    }

    // =========================================================================
    // STEP 4: Retake Flow Verification
    // =========================================================================
    console.log(JSON.stringify({ step: 'student_click_retake_button' }));
    await clickElement('#cnm-btn-retake-checkpoint', 1000);

    for (let attempts = 0; attempts < 20; attempts++) {
        await new Promise(r => setTimeout(r, 500));
        const check = await evalScript(`
            (function() {
                var p = document.getElementById('cnm-checkpoint-interactive-panel');
                return p && p.style.display !== 'none';
            })()
        `);
        if (check) break;
    }

    const retakeState = await evalScript(`
        (function() {
            var interactivePanel = document.getElementById('cnm-checkpoint-interactive-panel');
            var attemptNumEl = document.getElementById('cnm-chk-quiz-attempt-number');
            return {
                interactivePanelVisible: interactivePanel && interactivePanel.style.display !== 'none',
                attemptNumber: attemptNumEl ? parseInt(attemptNumEl.value, 10) : 0
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'retake_state_verification', retakeState }));
    if (!retakeState.interactivePanelVisible || retakeState.attemptNumber !== 2) {
        throw new Error('Retake failed to present interactive form under attempt_number = 2: ' + JSON.stringify(retakeState));
    }

    // =========================================================================
    // STEP 5: Security Boundaries
    // =========================================================================
    console.log(JSON.stringify({ step: 'security_boundary_unentitled_student' }));
    await setCookie(unentitledCookie);
    await navigateAndWait(siteUrl + '/dashboard/courses/lesson/' + lessonId, 2500);

    const unentPage = await evalScript(`
        (function() {
            return {
                url: window.location.href,
                bodyText: document.body ? document.body.innerText : '',
                hasCheckpointCard: !!document.getElementById('cnm-lesson-checkpoint-card')
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'unentitled_access_check', unentPageUrl: unentPage.url }));
    // Unentitled student must NOT see lesson checkpoint card, and should be redirected or given 403
    if (unentPage.hasCheckpointCard) {
        throw new Error('Security Breach: Unentitled student could view checkpoint card!');
    }

    // Anonymous check
    console.log(JSON.stringify({ step: 'security_boundary_anonymous' }));
    await setCookie('');
    await navigateAndWait(siteUrl + '/dashboard/courses/lesson/' + lessonId, 2500);
    const anonPage = await evalScript(`
        (function() {
            return {
                url: window.location.href,
                hasCheckpointCard: !!document.getElementById('cnm-lesson-checkpoint-card')
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'anonymous_access_check', anonUrl: anonPage.url }));
    if (anonPage.hasCheckpointCard) {
        throw new Error('Security Breach: Anonymous user could view checkpoint card!');
    }

    console.log(JSON.stringify({ step: 'phase_c_browser_journey_all_passed' }));
    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('FATAL Phase C Browser Journey Error:', err);
    process.exit(1);
});
