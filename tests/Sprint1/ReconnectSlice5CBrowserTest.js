const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let unentitledCookie = '';
    let studentId = '';
    let recLesson1Id = '';
    let recLesson2Id = '';
    let reinfLesson1Id = '';
    let reinfChk1Id = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\founder_evidence\\reconnect_slice5c';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--unentitled-cookie') unentitledCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--rec-lesson1-id') recLesson1Id = args[++i];
        if (args[i] === '--rec-lesson2-id') recLesson2Id = args[++i];
        if (args[i] === '--reinf-lesson1-id') reinfLesson1Id = args[++i];
        if (args[i] === '--reinf-chk1-id') reinfChk1Id = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(condition, message) {
        if (!condition) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs5c_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9298;

    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        `--user-data-dir=${tempProfileDir}`,
        '--autoplay-policy=no-user-gesture-required',
        '--no-first-run',
        '--no-default-browser-check',
        '--disable-gpu',
        '--no-sandbox',
        'about:blank'
    ], { stdio: 'ignore', windowsHide: true });

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try {
                if (process.platform === 'win32' && chrome.pid) {
                    execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore', timeout: 5000 });
                } else {
                    chrome.kill('SIGKILL');
                }
            } catch (e) {}
            try {
                fs.rmSync(tempProfileDir, { recursive: true, force: true });
            } catch (e) {}
        }
    }

    const hardTimeout = setTimeout(() => {
        console.error('FATAL: Slice 5C Browser journey timed out after 165s');
        cleanup();
        process.exit(124);
    }, 165000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1200));

    async function createCdpTab(cookieToSet) {
        let targetData = null;
        const deadline = Date.now() + 10000;
        while (Date.now() < deadline && !targetData) {
            try {
                targetData = await new Promise((resolve, reject) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/new`, { method: 'PUT', timeout: 2000 }, res => {
                        let body = '';
                        res.on('data', chunk => body += chunk);
                        res.on('end', () => {
                            try { resolve(JSON.parse(body)); } catch (err) { reject(err); }
                        });
                    });
                    req.on('error', reject);
                    req.end();
                });
            } catch (e) {
                await new Promise(r => setTimeout(r, 200));
            }
        }
        if (!targetData || !targetData.webSocketDebuggerUrl) {
            throw new Error('Failed to create CDP tab on port ' + cdpPort);
        }

        const ws = new WebSocket(targetData.webSocketDebuggerUrl);
        let msgSeq = 1;
        const callbacks = new Map();

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) cb.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                else cb.resolve(msg.result);
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await send('Page.enable');
        await send('Runtime.enable');
        await send('DOM.enable');
        await send('Network.enable');

        if (cookieToSet) {
            const eqIdx = cookieToSet.indexOf('=');
            const cName = eqIdx > 0 ? cookieToSet.substring(0, eqIdx).trim() : cookieToSet;
            const cVal = eqIdx > 0 ? cookieToSet.substring(eqIdx + 1).trim() : '';
            await send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        return { ws, send, targetId: targetData.id };
    }

    async function closeCdpTab(t) {
        if (!t) return;
        try {
            if (t.targetId) {
                await new Promise((resolve) => {
                    const req = http.request(`http://127.0.0.1:${cdpPort}/json/close/${t.targetId}`, { method: 'GET', timeout: 2000 }, () => resolve());
                    req.on('error', () => resolve());
                    req.end();
                });
            }
        } catch (e) {}
        try { t.ws.close(); } catch (e) {}
    }

    async function setViewport(tab, width, height, mobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
    }

    async function navigateAndWait(tab, url) {
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 700));
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const res = await tab.send('Runtime.evaluate', {
                expression: 'document.readyState === "complete" && window.location.href !== "about:blank"',
                returnByValue: true
            });
            if (res?.result?.value === true) break;
            await new Promise(r => setTimeout(r, 120));
        }
        await new Promise(r => setTimeout(r, 350));
    }

    async function evaluate(tab, expression) {
        const res = await tab.send('Runtime.evaluate', {
            expression,
            awaitPromise: true,
            returnByValue: true
        });
        if (res.exceptionDetails) {
            throw new Error('Runtime.evaluate exception: ' + (res.exceptionDetails.exception?.description || res.exceptionDetails.text));
        }
        return res.result ? res.result.value : undefined;
    }

    async function scrollAndCapture(tab, selector, filename) {
        if (selector) {
            await evaluate(tab, `(() => {
                const el = document.querySelector(${JSON.stringify(selector)});
                if (el) {
                    el.scrollIntoView({ behavior: 'instant', block: 'center' });
                }
            })()`);
            await new Promise(r => setTimeout(r, 200));
        }
        const shot = await tab.send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        const p1 = path.join(evidenceDir, filename);
        fs.writeFileSync(p1, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes, scrolled to ${selector || 'top'})`);
    }

    try {
        // =====================================================================
        // 1. DESKTOP (1440x900): RECONNECT LESSON WITH LINKED PRACTICE
        // =====================================================================
        console.log('\n--- 1. Desktop (1440x900): RECONNECT Lesson With Linked REINFORCE Practice ---');
        const tab = await createCdpTab(studentCookie);
        await setViewport(tab, 1440, 900, false);

        // Open RECONNECT Lesson 1 with originating mission context
        const recLesson1Url = `${siteUrl}/dashboard/courses/lesson/${recLesson1Id}?return_to=daily_missions&return_date=2026-11-12&mission_id=m_5c_test_1&task_id=456&tab=checkpoint`;
        await navigateAndWait(tab, recLesson1Url);

        // Audit evidence summaries and handoff card
        const recAudit = await evaluate(tab, `(() => {
            const nextStepCard = document.getElementById('cnm-choose-next-step-card');
            const viewingRow = document.getElementById('cnm-next-step-viewing-row');
            const firstAttemptRow = document.getElementById('cnm-next-step-first-attempt-row');
            const laterPracticeRow = document.getElementById('cnm-next-step-later-practice-row');
            const handoffCard = document.getElementById('cnm-practice-handoff-card');
            const notPubCard = document.getElementById('cnm-practice-not-published-card');
            const attemptBtn = document.getElementById('cnm-btn-handoff-attempt-problem');
            const solutionBtn = document.getElementById('cnm-btn-handoff-solution-lesson');

            const attemptRect = attemptBtn ? attemptBtn.getBoundingClientRect() : null;
            const solutionRect = solutionBtn ? solutionBtn.getBoundingClientRect() : null;

            return {
                hasNextStepCard: !!nextStepCard,
                viewingState: viewingRow ? viewingRow.getAttribute('data-viewing-state') : '',
                viewingText: viewingRow ? viewingRow.querySelector('.cnm-evidence-text')?.textContent.trim() : '',
                firstAttemptState: firstAttemptRow ? firstAttemptRow.getAttribute('data-first-attempt-state') : '',
                firstAttemptText: firstAttemptRow ? firstAttemptRow.querySelector('.cnm-evidence-text')?.textContent.trim() : '',
                laterPracticeRetries: laterPracticeRow ? laterPracticeRow.getAttribute('data-later-practice-retries') : '',
                laterPracticeText: laterPracticeRow ? laterPracticeRow.querySelector('.cnm-evidence-text')?.textContent.trim() : '',
                hasHandoffCard: !!handoffCard,
                handoffStatus: handoffCard ? handoffCard.getAttribute('data-handoff-status') : '',
                hasNotPubCard: !!notPubCard,
                attemptHref: attemptBtn ? attemptBtn.getAttribute('href') : '',
                solutionHref: solutionBtn ? solutionBtn.getAttribute('href') : '',
                attemptH: attemptRect ? Math.round(attemptRect.height) : 0,
                solutionH: solutionRect ? Math.round(solutionRect.height) : 0
            };
        })()`);

        assertBrowser(recAudit.hasNextStepCard, 'Next Learning Action card (#cnm-choose-next-step-card) is rendered on RECONNECT lesson end');
        assertBrowser(
            recAudit.viewingState === 'in_progress' && recAudit.viewingText.includes('In progress') && recAudit.viewingText.includes('watched'),
            `Viewing summary row reflects server-validated progress: "${recAudit.viewingText}"`
        );
        assertBrowser(
            recAudit.firstAttemptState === 'needs_review' && recAudit.firstAttemptText.includes('1 of 2'),
            `First-attempt concept check summary preserves Attempt #1 immutable result: "${recAudit.firstAttemptText}"`
        );
        assertBrowser(
            recAudit.laterPracticeText.includes('1 of 1 solved independently'),
            `Later practice row reflects linked REINFORCE independent solve: "${recAudit.laterPracticeText}"`
        );
        assertBrowser(
            recAudit.hasHandoffCard && recAudit.handoffStatus === 'available',
            'REINFORCE Practice Handoff card (#cnm-practice-handoff-card) is rendered as available'
        );
        assertBrowser(!recAudit.hasNotPubCard, 'Practice-not-published card is not present when practice is available');
        assertBrowser(
            recAudit.attemptHref.includes('practice_entry=attempt') &&
            recAudit.attemptHref.includes('from_reconnect_lesson=' + recLesson1Id) &&
            recAudit.attemptHref.includes('return_to=daily_missions') &&
            recAudit.attemptHref.includes('mission_id=m_5c_test_1'),
            `Attempt-problem link preserves full return context and specifies practice_entry=attempt`
        );
        assertBrowser(
            recAudit.solutionHref.includes('practice_entry=solution') &&
            recAudit.solutionHref.includes('from_reconnect_lesson=' + recLesson1Id) &&
            recAudit.solutionHref.includes('return_to=daily_missions') &&
            recAudit.solutionHref.includes('mission_id=m_5c_test_1'),
            `View-solution link preserves full return context and specifies practice_entry=solution`
        );
        assertBrowser(
            recAudit.attemptH >= 44 && recAudit.solutionH >= 44,
            `Interactive handoff action buttons meet >=44px touch target minimum (attempt=${recAudit.attemptH}px, solution=${recAudit.solutionH}px)`
        );

        await scrollAndCapture(tab, '#cnm-choose-next-step-card', '01_reconnect_lesson_handoff_card_desktop.png');

        // =====================================================================
        // 2. ATTEMPT PROBLEM ACTION & ROUND-TRIP RETURN BACK TO RECONNECT
        // =====================================================================
        console.log('\n--- 2. Attempt Problem Click & Round-Trip Return Context ---');

        // Click Attempt Problem button
        await evaluate(tab, `document.getElementById('cnm-btn-handoff-attempt-problem').click()`);
        await new Promise(r => setTimeout(r, 1200));

        const reinforceAttemptAudit = await evaluate(tab, `(() => {
            const currentUrl = window.location.href;
            const returnBtn = document.getElementById('cnm-btn-return-to-reconnect-lesson') ||
                              document.getElementById('cnm-btn-return-to-reconnect-lesson-body');
            const banner = document.getElementById('cnm-reinforce-solution-entry-banner');
            const returnHref = returnBtn ? returnBtn.getAttribute('href') : '';
            return {
                currentUrl,
                hasReturnBtn: !!returnBtn,
                returnHref,
                hasSolutionBanner: !!banner && window.getComputedStyle(banner).display !== 'none'
            };
        })()`);

        assertBrowser(
            reinforceAttemptAudit.currentUrl.includes('/dashboard/courses/lesson/' + reinfLesson1Id) &&
            reinforceAttemptAudit.currentUrl.includes('practice_entry=attempt'),
            'Navigated to REINFORCE player with practice_entry=attempt'
        );
        assertBrowser(!reinforceAttemptAudit.hasSolutionBanner, 'Solution entry banner is NOT shown for practice_entry=attempt');
        assertBrowser(reinforceAttemptAudit.hasReturnBtn, 'Return to RECONNECT lesson button is visible in REINFORCE player');
        assertBrowser(
            reinforceAttemptAudit.returnHref.includes('/dashboard/courses/lesson/' + recLesson1Id) &&
            reinforceAttemptAudit.returnHref.includes('return_to=daily_missions') &&
            reinforceAttemptAudit.returnHref.includes('mission_id=m_5c_test_1') &&
            !reinforceAttemptAudit.returnHref.includes('from_reconnect_lesson') &&
            !reinforceAttemptAudit.returnHref.includes('practice_entry'),
            'Return button targets RECONNECT lesson restoring originating mission params while cleanly excluding handoff flags'
        );

        await scrollAndCapture(tab, '#cnm-lesson-workspace-main', '02_reinforce_practice_attempt_entry_desktop.png');

        // Click Return to RECONNECT Lesson button
        await evaluate(tab, `(() => {
            const btn = document.getElementById('cnm-btn-return-to-reconnect-lesson') ||
                        document.getElementById('cnm-btn-return-to-reconnect-lesson-body');
            if (btn) btn.click();
        })()`);
        await new Promise(r => setTimeout(r, 1200));

        const restoredReconnectAudit = await evaluate(tab, `(() => {
            return {
                currentUrl: window.location.href,
                hasMainWorkspace: !!document.getElementById('cnm-lesson-workspace-main')
            };
        })()`);

        assertBrowser(
            restoredReconnectAudit.currentUrl.includes('/dashboard/courses/lesson/' + recLesson1Id) &&
            restoredReconnectAudit.currentUrl.includes('return_to=daily_missions') &&
            restoredReconnectAudit.currentUrl.includes('mission_id=m_5c_test_1') &&
            !restoredReconnectAudit.currentUrl.includes('from_reconnect_lesson'),
            'Successfully returned to RECONNECT lesson with restored mission context'
        );

        await scrollAndCapture(tab, '#cnm-choose-next-step-card', '03_reconnect_lesson_restored_desktop.png');

        // =====================================================================
        // 3. SOLUTION VIEWING ACTION & PRESERVED ATTEMPT #1 EVIDENCE
        // =====================================================================
        console.log('\n--- 3. Solution Viewing Action & Preserved First-Attempt Evidence ---');

        // In RECONNECT Lesson 1, click View worked solution lesson
        await evaluate(tab, `document.getElementById('cnm-btn-handoff-solution-lesson').click()`);
        await new Promise(r => setTimeout(r, 1200));

        const solutionEntryAudit = await evaluate(tab, `(() => {
            const currentUrl = window.location.href;
            const banner = document.getElementById('cnm-reinforce-solution-entry-banner');
            const notice = document.getElementById('cnm-preserved-independent-attempt-notice');
            const revealBtn = document.getElementById('cnm-btn-solution-entry-reveal');
            const tryFirstBtn = document.getElementById('cnm-btn-solution-entry-try-first');

            return {
                currentUrl,
                hasBanner: !!banner,
                noticeText: notice ? notice.textContent.trim() : '',
                hasRevealBtn: !!revealBtn,
                hasTryFirstBtn: !!tryFirstBtn,
                revealH: revealBtn ? Math.round(revealBtn.getBoundingClientRect().height) : 0,
                tryFirstH: tryFirstBtn ? Math.round(tryFirstBtn.getBoundingClientRect().height) : 0
            };
        })()`);

        assertBrowser(
            solutionEntryAudit.currentUrl.includes('practice_entry=solution'),
            'Navigated to REINFORCE player with practice_entry=solution'
        );
        assertBrowser(solutionEntryAudit.hasBanner, 'Solution entry banner (#cnm-reinforce-solution-entry-banner) is displayed');
        assertBrowser(
            solutionEntryAudit.noticeText.includes('Your earlier first attempt') &&
            solutionEntryAudit.noticeText.includes('preserved as a separate record'),
            `Preserved first-attempt notice is rendered: "${solutionEntryAudit.noticeText}"`
        );
        assertBrowser(
            solutionEntryAudit.revealH >= 44 && solutionEntryAudit.tryFirstH >= 44,
            `Banner action buttons meet >=44px touch targets (reveal=${solutionEntryAudit.revealH}px, tryFirst=${solutionEntryAudit.tryFirstH}px)`
        );

        await scrollAndCapture(tab, '#cnm-reinforce-solution-entry-banner', '04_reinforce_solution_entry_banner_desktop.png');

        // Click Reveal worked solution button
        await evaluate(tab, `document.getElementById('cnm-btn-solution-entry-reveal').click()`);
        await new Promise(r => setTimeout(r, 1200));

        const revealedStateAudit = await evaluate(tab, `(() => {
            const banner = document.getElementById('cnm-reinforce-solution-entry-banner');
            const bannerText = banner ? banner.textContent : '';
            return {
                hasBanner: !!banner,
                bannerText
            };
        })()`);

        assertBrowser(
            revealedStateAudit.bannerText.includes('Solution viewed') &&
            revealedStateAudit.bannerText.includes('preserved as evidence'),
            'Reveal action succeeded with confirmation that independent Attempt #1 is preserved'
        );

        await scrollAndCapture(tab, '#cnm-reinforce-solution-entry-banner', '05_reinforce_solution_revealed_attempt1_preserved_desktop.png');

        // =====================================================================
        // 4. UNLINKED LESSON & HONEST PRACTICE NOT PUBLISHED CARD
        // =====================================================================
        console.log('\n--- 4. Unlinked Lesson & Honest Practice Not Published Card ---');

        await navigateAndWait(tab, `${siteUrl}/dashboard/courses/lesson/${recLesson2Id}?return_to=daily_missions`);

        const notPubAudit = await evaluate(tab, `(() => {
            const notPubCard = document.getElementById('cnm-practice-not-published-card');
            const handoffCard = document.getElementById('cnm-practice-handoff-card');
            const revisitBtn = document.getElementById('cnm-btn-unavailable-revisit-explanation');
            const returnChapBtn = document.getElementById('cnm-btn-unavailable-return-chapter');
            const returnOrigBtn = document.getElementById('cnm-btn-unavailable-return-origin');

            return {
                hasNotPubCard: !!notPubCard,
                handoffStatus: notPubCard ? notPubCard.getAttribute('data-handoff-status') : '',
                hasHandoffCard: !!handoffCard,
                hasRevisitBtn: !!revisitBtn,
                hasReturnChapBtn: !!returnChapBtn,
                hasReturnOrigBtn: !!returnOrigBtn,
                cardText: notPubCard ? notPubCard.textContent : '',
                revisitH: revisitBtn ? Math.round(revisitBtn.getBoundingClientRect().height) : 0,
                returnChapH: returnChapBtn ? Math.round(returnChapBtn.getBoundingClientRect().height) : 0
            };
        })()`);

        assertBrowser(
            notPubAudit.hasNotPubCard && notPubAudit.handoffStatus === 'not_published',
            'Practice Not Published card (#cnm-practice-not-published-card) is rendered for unlinked lesson'
        );
        assertBrowser(!notPubAudit.hasHandoffCard, 'Practice handoff card is not rendered when no practice is published');
        assertBrowser(
            notPubAudit.cardText.includes('Related practice is not published yet'),
            'Card truthfully states related practice is not published yet'
        );
        assertBrowser(
            notPubAudit.hasRevisitBtn && notPubAudit.hasReturnChapBtn && notPubAudit.hasReturnOrigBtn,
            'Provides actionable fallback options (revisit explanation, return to chapter, return to origin)'
        );
        assertBrowser(
            notPubAudit.revisitH >= 44 && notPubAudit.returnChapH >= 44,
            `Fallback action buttons meet >=44px touch targets (revisit=${notPubAudit.revisitH}px, returnChap=${notPubAudit.returnChapH}px)`
        );

        // Test clicking Revisit Explanation button switches active tab to video/explanation
        await evaluate(tab, `document.getElementById('cnm-btn-unavailable-revisit-explanation').click()`);
        await new Promise(r => setTimeout(r, 400));
        const activeTabAfterRevisit = await evaluate(tab, `document.querySelector('#cnm-lesson-tabs button.active')?.getAttribute('data-tab')`);
        assertBrowser(
            activeTabAfterRevisit === 'key-idea',
            'Clicking Revisit Explanation switches active tab to key-idea'
        );

        await scrollAndCapture(tab, '#cnm-practice-not-published-card', '06_reconnect_practice_not_published_desktop.png');

        // =====================================================================
        // 5. UNENTITLED STUDENT VIEW (LACKING REINFORCE ACCESS)
        // =====================================================================
        console.log('\n--- 5. Unentitled Student View (Lacking REINFORCE Access) ---');
        const unentitledTab = await createCdpTab(unentitledCookie);
        await setViewport(unentitledTab, 1440, 900, false);

        await navigateAndWait(unentitledTab, `${siteUrl}/dashboard/courses/lesson/${recLesson1Id}`);

        const unentitledAudit = await evaluate(unentitledTab, `(() => {
            const notPubCard = document.getElementById('cnm-practice-not-published-card');
            const handoffCard = document.getElementById('cnm-practice-handoff-card');
            const attemptBtn = document.getElementById('cnm-btn-handoff-attempt-problem');
            const solutionBtn = document.getElementById('cnm-btn-handoff-solution-lesson');

            return {
                hasNotPubCard: !!notPubCard,
                handoffStatus: notPubCard ? notPubCard.getAttribute('data-handoff-status') : '',
                hasHandoffCard: !!handoffCard,
                hasAttemptBtn: !!attemptBtn,
                hasSolutionBtn: !!solutionBtn,
                cardText: notPubCard ? notPubCard.textContent : ''
            };
        })()`);

        assertBrowser(
            unentitledAudit.hasNotPubCard && unentitledAudit.handoffStatus === 'unentitled',
            'Unentitled student receives #cnm-practice-not-published-card with data-handoff-status="unentitled"'
        );
        assertBrowser(
            unentitledAudit.cardText.includes('REINFORCE access required'),
            'Unentitled notice clearly states REINFORCE access required'
        );
        assertBrowser(
            !unentitledAudit.hasAttemptBtn && !unentitledAudit.hasSolutionBtn,
            'Actionable handoff buttons are never exposed to unentitled students'
        );

        await scrollAndCapture(unentitledTab, '#cnm-practice-not-published-card', '07_reconnect_unentitled_student_desktop.png');
        await closeCdpTab(unentitledTab);

        // =====================================================================
        // 6. MOBILE (390x844) VIEWPORT & TOUCH TARGETS
        // =====================================================================
        console.log('\n--- 6. Mobile (390x844) Viewport & Touch Targets ---');
        await setViewport(tab, 390, 844, true);

        // Re-apply studentCookie for Student A (since Step 5 used Student B unentitled cookie)
        if (studentCookie) {
            const eqIdx = studentCookie.indexOf('=');
            const cName = eqIdx > 0 ? studentCookie.substring(0, eqIdx).trim() : studentCookie;
            const cVal = eqIdx > 0 ? studentCookie.substring(eqIdx + 1).trim() : '';
            await tab.send('Network.setCookie', {
                name: cName,
                value: cVal,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        await navigateAndWait(tab, `${siteUrl}/dashboard/courses/lesson/${recLesson1Id}?tab=checkpoint`);

        const mobile390Audit = await evaluate(tab, `(() => {
            const scrollW = document.documentElement.scrollWidth;
            const clientW = document.documentElement.clientWidth;
            const attemptBtn = document.getElementById('cnm-btn-handoff-attempt-problem');
            const solutionBtn = document.getElementById('cnm-btn-handoff-solution-lesson');

            return {
                scrollW,
                clientW,
                noOverflow: scrollW <= clientW + 2,
                attemptH: attemptBtn ? Math.round(attemptBtn.getBoundingClientRect().height) : 0,
                solutionH: solutionBtn ? Math.round(solutionBtn.getBoundingClientRect().height) : 0
            };
        })()`);

        assertBrowser(
            mobile390Audit.noOverflow,
            `Mobile (390x844) RECONNECT lesson has zero horizontal scroll (scrollWidth=${mobile390Audit.scrollW}, clientWidth=${mobile390Audit.clientW})`
        );
        assertBrowser(
            mobile390Audit.attemptH >= 44 && mobile390Audit.solutionH >= 44,
            `Mobile (390x844) handoff buttons maintain >=44px touch targets (attempt=${mobile390Audit.attemptH}px, solution=${mobile390Audit.solutionH}px)`
        );

        await scrollAndCapture(tab, '#cnm-practice-handoff-card', '08_reconnect_lesson_mobile_390.png');

        // Check REINFORCE player with solution entry banner in mobile
        await navigateAndWait(tab, `${siteUrl}/dashboard/courses/lesson/${reinfLesson1Id}?practice_entry=solution&from_reconnect_lesson=${recLesson1Id}`);

        const mobileReinfAudit = await evaluate(tab, `(() => {
            const scrollW = document.documentElement.scrollWidth;
            const clientW = document.documentElement.clientWidth;
            const banner = document.getElementById('cnm-reinforce-solution-entry-banner');
            const revealBtn = document.getElementById('cnm-btn-solution-entry-reveal');
            const tryFirstBtn = document.getElementById('cnm-btn-solution-entry-try-first');
            const bannerRect = banner ? banner.getBoundingClientRect() : null;
            const revealRect = revealBtn ? revealBtn.getBoundingClientRect() : null;
            const revealStyle = revealBtn ? window.getComputedStyle(revealBtn) : null;

            return {
                scrollW,
                clientW,
                noOverflow: scrollW <= clientW + 2,
                hasBanner: !!banner,
                revealH: revealRect ? Math.round(revealRect.height) : 0,
                tryFirstH: tryFirstBtn ? Math.round(tryFirstBtn.getBoundingClientRect().height) : 0,
                revealWhiteNormal: revealStyle ? revealStyle.whiteSpace === 'normal' : false,
                revealNoBleed: (bannerRect && revealRect) ? revealRect.right <= bannerRect.right + 1 : false
            };
        })()`);

        assertBrowser(
            mobileReinfAudit.noOverflow,
            `Mobile (390x844) REINFORCE player has zero horizontal scroll (scrollWidth=${mobileReinfAudit.scrollW}, clientWidth=${mobileReinfAudit.clientW})`
        );
        assertBrowser(
            mobileReinfAudit.revealH >= 44 && mobileReinfAudit.tryFirstH >= 44,
            `Mobile (390x844) solution banner buttons maintain >=44px touch targets (reveal=${mobileReinfAudit.revealH}px, tryFirst=${mobileReinfAudit.tryFirstH}px)`
        );
        assertBrowser(
            mobileReinfAudit.revealWhiteNormal,
            'Reveal worked solution button whiteSpace is normal (wraps text multi-line without clipping)'
        );
        assertBrowser(
            mobileReinfAudit.revealNoBleed,
            'Reveal worked solution button does not bleed or overflow past banner boundary on 390px'
        );

        await scrollAndCapture(tab, '#cnm-reinforce-solution-entry-banner', '09_reinforce_solution_banner_mobile_390.png');

        // =====================================================================
        // 7. COMPACT MOBILE (320px) VIEWPORT
        // =====================================================================
        console.log('\n--- 7. Compact Mobile (320px) Viewport ---');
        await setViewport(tab, 320, 568, true);

        await navigateAndWait(tab, `${siteUrl}/dashboard/courses/lesson/${recLesson1Id}?tab=checkpoint`);

        const compact320Audit1 = await evaluate(tab, `(() => {
            const scrollW = document.documentElement.scrollWidth;
            const clientW = document.documentElement.clientWidth;
            return {
                scrollW,
                clientW,
                noOverflow: scrollW <= clientW + 2
            };
        })()`);

        assertBrowser(
            compact320Audit1.noOverflow,
            `Compact Mobile (320px) RECONNECT Lesson 1 has zero horizontal scroll (scrollWidth=${compact320Audit1.scrollW}, clientWidth=${compact320Audit1.clientW})`
        );

        await scrollAndCapture(tab, '#cnm-practice-handoff-card', '10_reconnect_compact_mobile_320.png');

        // Compact Mobile Lesson 2 (practice not published)
        await navigateAndWait(tab, `${siteUrl}/dashboard/courses/lesson/${recLesson2Id}`);

        const compact320Audit2 = await evaluate(tab, `(() => {
            const scrollW = document.documentElement.scrollWidth;
            const clientW = document.documentElement.clientWidth;
            return {
                scrollW,
                clientW,
                noOverflow: scrollW <= clientW + 2
            };
        })()`);

        assertBrowser(
            compact320Audit2.noOverflow,
            `Compact Mobile (320px) RECONNECT Lesson 2 has zero horizontal scroll (scrollWidth=${compact320Audit2.scrollW}, clientWidth=${compact320Audit2.clientW})`
        );

        await scrollAndCapture(tab, '#cnm-practice-not-published-card', '11_reconnect_unavailable_compact_mobile_320.png');

        await closeCdpTab(tab);

        console.log(`\n====================================================================`);
        console.log(`  ALL ${passCount} BROWSER ASSERTIONS PASSED SUCCESSFULLY!`);
        console.log(`====================================================================\n`);

    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('FATAL BROWSER ERROR:', err);
    process.exit(1);
});
