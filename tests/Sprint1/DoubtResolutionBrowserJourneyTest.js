const { spawn } = require('child_process');
const http = require('http');

async function main() {
    const args = process.argv.slice(2);
    let stage = 'all';
    let adminCookie = '';
    let studentCookie = '';
    let parentCookie = '';
    let unlinkedParentCookie = '';
    let parentShareToken = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let lessonId = '';
    let port = '9232';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--stage') stage = args[++i];
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--unlinked-parent-cookie') unlinkedParentCookie = args[++i];
        if (args[i] === '--parent-share-token') parentShareToken = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--port') port = args[++i];
    }

    console.log(JSON.stringify({
        step: 'init',
        stage,
        siteUrl,
        lessonId,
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
    process.on('SIGTERM', cleanup);

    // Wait for Chrome remote debugging
    await new Promise((resolve, reject) => {
        let attempts = 0;
        const check = () => {
            http.get(`http://127.0.0.1:${port}/json/version`, (res) => {
                if (res.statusCode === 200) resolve();
                else retry();
            }).on('error', retry);
        };
        const retry = () => {
            attempts++;
            if (attempts > 30) reject(new Error('Timed out waiting for Chrome'));
            else setTimeout(check, 250);
        };
        check();
    });

    // Connect to Chrome CDP via PUT /json/new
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

    async function navigateAndWait(url, waitMs = 2000) {
        await send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, waitMs));
    }

    async function evalScript(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Eval failed: ${res.exceptionDetails.text || res.exceptionDetails.exception.description}`);
        }
        return res.result.value;
    }

    async function clickElement(selector, waitAfter = 1000) {
        const found = await evalScript(`(function() {
            var el = document.querySelector('${selector}');
            if (el) {
                el.scrollIntoView();
                el.click();
                return true;
            }
            return false;
        })()`);
        if (!found) {
            throw new Error(`Element not found for selector: ${selector}`);
        }
        await new Promise(r => setTimeout(r, waitAfter));
    }

    try {
        console.log(JSON.stringify({ step: 'browser_journey_begin', stage }));

        if (stage === '1' || stage === 'all') {
            // ---------------------------------------------------------------------
            // STEP 1: Student navigates to Lesson Player and Submits Doubt
            // ---------------------------------------------------------------------
            console.log(JSON.stringify({ step: 'student_open_lesson_player' }));
            await setCookie(studentCookie);
            await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${lessonId}`, 3000);

            const studentPageTitle = await evalScript('document.title');
            console.log(JSON.stringify({ step: 'student_lesson_title', title: studentPageTitle }));

            console.log(JSON.stringify({ step: 'student_click_ask_doubt' }));
            await clickElement('#cnm-btn-toggle-ask-doubt', 800);

            // Fill form: Title, Content, Type
            await evalScript(`
                (function() {
                    var titleInput = document.getElementById('cnm-doubt-title-input');
                    var contentInput = document.getElementById('cnm-doubt-content-input');
                    if (titleInput) titleInput.value = 'Inquiry on Friction and Kinetic Energy';
                    if (contentInput) contentInput.value = 'Does friction always dissipate mechanical energy according to f_k = mu_k * N?';
                    var refSelect = document.getElementById('cnm-doubt-reference-type');
                    if (refSelect) {
                        refSelect.value = 'video_timestamp';
                        refSelect.dispatchEvent(new Event('change'));
                    }
                    var tsInput = document.getElementById('cnm-doubt-video-seconds');
                    if (tsInput) tsInput.value = '145';
                })()
            `);

            console.log(JSON.stringify({ step: 'student_submit_doubt' }));
            await clickElement('#cnm-btn-submit-doubt', 3000);

            const studentDoubtStatus = await evalScript(`
                (function() {
                    var card = document.querySelector('.cnm-student-doubt-card');
                    if (!card) return 'none';
                    var pill = card.querySelector('.cnm-doubt-status-pill');
                    return pill ? pill.textContent.trim().toLowerCase() : 'present';
                })()
            `);
            console.log(JSON.stringify({ step: 'student_doubt_submitted', status: studentDoubtStatus }));
            if (studentDoubtStatus !== 'open') {
                throw new Error(`Expected doubt status 'open', got '${studentDoubtStatus}'`);
            }

            // ---------------------------------------------------------------------
            // STEP 2: Authorized Staff Opens Doubt Inbox and Replies
            // ---------------------------------------------------------------------
            console.log(JSON.stringify({ step: 'staff_open_doubts_inbox' }));
            await setCookie(adminCookie);
            await navigateAndWait(`${siteUrl}/admin/doubts`, 3000);

            const staffInboxTitle = await evalScript('document.title');
            console.log(JSON.stringify({ step: 'staff_inbox_title', title: staffInboxTitle }));

            const staffRowInfo = await evalScript(`
                (function() {
                    var card = document.querySelector('.doubt-card');
                    if (!card) return null;
                    var id = card.id ? card.id.replace('doubt-card-', '') : '';
                    var badge = card.querySelector('.badge:not(.badge-ref)');
                    return {
                        doubtId: id,
                        status: badge ? badge.textContent.trim().toLowerCase() : ''
                    };
                })()
            `);

            if (!staffRowInfo) {
                throw new Error('Submitted doubt not found in Staff Doubt Inbox');
            }
            console.log(JSON.stringify({ step: 'staff_found_doubt', doubtId: staffRowInfo.doubtId }));
            const foundDoubtId = staffRowInfo.doubtId;

            // Fill tutor reply
            await evalScript(`
                (function() {
                    var textarea = document.getElementById('reply-text-${foundDoubtId}');
                    if (textarea) textarea.value = 'Microscopically, kinetic friction converts bulk kinetic energy into internal thermal energy.';
                })()
            `);

            console.log(JSON.stringify({ step: 'staff_send_reply' }));
            await clickElement(`#doubt-card-${foundDoubtId} button.btn-gold`, 3000);

            const staffRowStatusAfter = await evalScript(`
                (function() {
                    var card = document.getElementById('doubt-card-${foundDoubtId}');
                    if (!card) return 'missing';
                    var badge = card.querySelector('.badge:not(.badge-ref)');
                    return badge ? badge.textContent.trim().toLowerCase() : '';
                })()
            `);
            console.log(JSON.stringify({ step: 'staff_doubt_status_after_reply', status: staffRowStatusAfter }));
            if (staffRowStatusAfter !== 'answered') {
                throw new Error(`Expected doubt status 'answered' after tutor reply, got '${staffRowStatusAfter}'`);
            }

            // ---------------------------------------------------------------------
            // STEP 3: Student Views Reply and Resolves Doubt
            // ---------------------------------------------------------------------
            console.log(JSON.stringify({ step: 'student_reopen_lesson_player' }));
            await setCookie(studentCookie);
            await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${lessonId}`, 3000);

            const studentSeenStatus = await evalScript(`
                (function() {
                    var card = document.getElementById('student-doubt-${foundDoubtId}');
                    if (!card) return 'missing';
                    var pill = card.querySelector('.cnm-doubt-status-pill');
                    return pill ? pill.textContent.trim().toLowerCase() : '';
                })()
            `);
            console.log(JSON.stringify({ step: 'student_seen_doubt_status', status: studentSeenStatus }));
            if (studentSeenStatus !== 'answered') {
                throw new Error(`Expected student to see 'answered', got '${studentSeenStatus}'`);
            }

            console.log(JSON.stringify({ step: 'student_open_thread' }));
            await clickElement(`button.cnm-btn-toggle-student-thread[data-doubt-id="${foundDoubtId}"]`, 1500);

            const threadContent = await evalScript(`
                (function() {
                    var thread = document.getElementById('student-thread-${foundDoubtId}');
                    return thread ? thread.innerText : '';
                })()
            `);
            console.log(JSON.stringify({ step: 'student_thread_loaded', containsTutorReply: threadContent.indexOf('Microscopically') !== -1 }));
            if (threadContent.indexOf('Microscopically') === -1) {
                throw new Error('Tutor reply not found in student discussion thread');
            }

            // Student marks doubt as resolved
            console.log(JSON.stringify({ step: 'student_resolve_doubt' }));
            await clickElement(`button.cnm-btn-student-resolve[data-doubt-id="${foundDoubtId}"]`, 3000);

            // Verify status is resolved
            await navigateAndWait(`${siteUrl}/dashboard/courses/lesson/${lessonId}`, 3000);
            const resolvedStatus = await evalScript(`
                (function() {
                    var card = document.getElementById('student-doubt-${foundDoubtId}');
                    if (!card) return 'missing';
                    var pill = card.querySelector('.cnm-doubt-status-pill');
                    return pill ? pill.textContent.trim().toLowerCase() : '';
                })()
            `);
            console.log(JSON.stringify({ step: 'student_resolved_status', status: resolvedStatus }));
            if (resolvedStatus !== 'resolved') {
                throw new Error(`Expected resolved doubt status, got '${resolvedStatus}'`);
            }

            if (stage === '1') {
                console.log(JSON.stringify({ step: 'stage1_completed_successfully' }));
                cleanup();
                process.exit(0);
            }
        }

        if (stage === '2' || stage === 'all') {
            // ---------------------------------------------------------------------
            // STEP 4: Student Dashboard reflects academic doubt resolution in Learning Ledger
            // ---------------------------------------------------------------------
            console.log(JSON.stringify({ step: 'student_open_dashboard' }));
            await setCookie(studentCookie);
            await navigateAndWait(`${siteUrl}/dashboard`, 3000);

            const dashboardText = await evalScript('document.body.innerText');
            const foundDoubtCard = (dashboardText.indexOf('Doubt') !== -1 || dashboardText.indexOf('DOUBT') !== -1);
            const privateTextLeaked = (dashboardText.indexOf('f_k = mu_k * N') !== -1);
            console.log(JSON.stringify({
                step: 'student_dashboard_evidence',
                foundDoubtCard,
                privateTextLeaked
            }));
            if (!foundDoubtCard) {
                throw new Error('Doubt lifecycle event not reflected on student dashboard / ledger');
            }
            if (privateTextLeaked) {
                throw new Error('Private discussion text leaked into student dashboard overview!');
            }

            // ---------------------------------------------------------------------
            // STEP 5: Linked Parent View displays permitted academic progress (redacted)
            // ---------------------------------------------------------------------
            console.log(JSON.stringify({ step: 'parent_open_view' }));
            await setCookie(parentCookie);
            await navigateAndWait(`${siteUrl}/parent?share_token=${parentShareToken}`, 3000);

            const parentPageTitle = await evalScript('document.title');
            const parentPageText = await evalScript('document.body.innerText');
            console.log(JSON.stringify({ step: 'parent_page_info', title: parentPageTitle, snippet: parentPageText.substring(0, 300) }));
            const parentSawDoubtProgress = (parentPageText.indexOf('Doubt') !== -1);
            const parentSawPrivateText = (parentPageText.indexOf('f_k = mu_k * N') !== -1);

            console.log(JSON.stringify({
                step: 'parent_view_evidence',
                parentSawDoubtProgress,
                parentSawPrivateText
            }));
            if (!parentSawDoubtProgress) {
                throw new Error('Parent view did not display permitted academic progress');
            }
            if (parentSawPrivateText) {
                throw new Error('Parent view leaked sensitive private doubt description!');
            }

            // ---------------------------------------------------------------------
            // STEP 6: Unlinked Parent receives access denial (HTTP 403 / redirect)
            // ---------------------------------------------------------------------
            console.log(JSON.stringify({ step: 'unlinked_parent_check' }));
            await setCookie(unlinkedParentCookie);
            await navigateAndWait(`${siteUrl}/parent?share_token=invalid_forged_token_123`, 2000);

            const unlinkedText = await evalScript('document.body.innerText');
            const unlinkedDenied = (
                unlinkedText.includes('Access Denied') ||
                unlinkedText.includes('Unauthorized') ||
                unlinkedText.includes('403') ||
                unlinkedText.includes('Invalid') ||
                unlinkedText.includes('Forbidden') ||
                unlinkedText.includes('No student associated')
            );
            console.log(JSON.stringify({ step: 'unlinked_parent_denied', denied: unlinkedDenied, snippet: unlinkedText.substring(0, 120) }));
            if (!unlinkedDenied) {
                throw new Error('Unlinked parent was not denied access');
            }

            console.log(JSON.stringify({ step: 'browser_journey_complete', success: true }));
            cleanup();
            process.exit(0);
        }

    } catch (err) {
        console.error('Browser Journey Error:', err.message);
        cleanup();
        process.exit(1);
    }
}

main();
