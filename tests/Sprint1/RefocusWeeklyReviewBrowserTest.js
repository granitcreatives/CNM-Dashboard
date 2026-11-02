const { spawn, execFileSync, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let mentorCookie = '';
    let parentCookie = '';
    let studentId = '';
    let nextWeekDate = '';
    let secretDistraction = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--mentor-cookie') mentorCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--next-week-date') nextWeekDate = args[++i];
        if (args[i] === '--secret-distraction') secretDistraction = args[++i];
        if (args[i] === '--php-exe') phpExe = args[++i];
        if (args[i] === '--php-ini') phpIni = args[++i];
        if (args[i] === '--runner-php') runnerPhp = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (artifactDir && !fs.existsSync(artifactDir)) {
        fs.mkdirSync(artifactDir, { recursive: true });
    }

    function runPhpHelper(helperArgs) {
        const cli = [];
        if (phpIni) cli.push('-c', phpIni);
        cli.push(runnerPhp, ...helperArgs);
        const out = execFileSync(phpExe, cli, { encoding: 'utf8', timeout: 15000 });
        const lines = out.trim().split(/\r?\n/).map(s => s.trim()).filter(Boolean);
        const jsonLine = lines.reverse().find(s => s.startsWith('{') && s.endsWith('}')) || '{}';
        console.log('  [PHP_HELPER]', jsonLine);
        return JSON.parse(jsonLine);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_weekly_review_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9258;

    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${cdpPort}`,
        `--user-data-dir=${tempProfileDir}`,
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

    // Strict <= 90s inner browser journey deadline (82s inside JS, 88s in PHP runner, 120s outer watchdog)
    const hardOverallTimeout = setTimeout(() => {
        console.error('FATAL: Inner journey deadline (82s) exceeded in RefocusWeeklyReviewBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 82000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    async function createCdpTab() {
        let targetData = null;
        const deadline = Date.now() + 12000;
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
                    req.on('timeout', () => req.destroy(new Error('CDP connect timeout')));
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
        const jsErrors = [];

        ws.onmessage = (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id && callbacks.has(msg.id)) {
                const cb = callbacks.get(msg.id);
                callbacks.delete(msg.id);
                if (msg.error) cb.reject(new Error(JSON.stringify(msg.error)));
                else cb.resolve(msg.result);
            }
            if (msg.method === 'Page.javascriptDialogOpening') {
                send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
            }
            if (msg.method === 'Runtime.exceptionThrown') {
                jsErrors.push(msg.params.exceptionDetails);
                console.error('  [BROWSER_JS_EXCEPTION]', JSON.stringify(msg.params.exceptionDetails));
            }
        };

        function send(method, params = {}, timeoutMs = 15000) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                const timer = setTimeout(() => {
                    if (callbacks.has(id)) {
                        callbacks.delete(id);
                        reject(new Error(`CDP timeout (${timeoutMs}ms) on ${method}`));
                    }
                }, timeoutMs);
                callbacks.set(id, {
                    resolve: (val) => { clearTimeout(timer); resolve(val); },
                    reject: (err) => { clearTimeout(timer); reject(err); }
                });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        await new Promise((resolve, reject) => {
            ws.onopen = resolve;
            ws.onerror = reject;
        });

        await send('Runtime.enable');
        await send('Page.enable');
        await send('Network.enable');
        await send('DOM.enable');
        await send('Page.addScriptToEvaluateOnNewDocument', {
            source: 'window.confirm = function() { return true; }; window.alert = function() { return true; };'
        });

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

        async function waitForCondition(expr, timeoutMs = 12000, desc = '') {
            const start = Date.now();
            while (Date.now() - start < timeoutMs) {
                try {
                    const val = await evalScript(expr);
                    if (val) return val;
                } catch (e) {}
                await new Promise(r => setTimeout(r, 120));
            }
            let debugInfo = '';
            try {
                debugInfo = await evalScript('JSON.stringify({ href: window.location.href, title: document.title, text: (document.body ? document.body.innerText : "").slice(0, 500) })');
            } catch (e) {}
            throw new Error(`Timed out (${timeoutMs}ms) waiting for: ${desc} | Debug: ${debugInfo}`);
        }

        async function setViewport(width, height, mobile = false) {
            await send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile });
        }

        return { targetData, ws, send, evalScript, waitForCondition, setViewport, jsErrors };
    }

    const tab = await createCdpTab();
    let currentStep = 'startup';
    function logStep(label) {
        currentStep = label;
        console.log(`\n[${new Date().toISOString()}] [STEP] ${label}`);
    }
    function assert(cond, msg) {
        if (!cond) throw new Error(`ASSERTION FAILED (${currentStep}): ${msg}`);
        console.log(`  [PASS] ${msg}`);
    }

    async function setCookieOnTab(t, cookieStr) {
        await t.send('Page.navigate', { url: 'about:blank' });
        await t.waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank');
        await t.send('Network.clearBrowserCookies');
        if (!cookieStr) return;
        const eqIdx = cookieStr.indexOf('=');
        await t.send('Network.setCookie', {
            name: cookieStr.slice(0, eqIdx).trim(),
            value: cookieStr.slice(eqIdx + 1).trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function captureShot(t, filename) {
        await t.send('Page.bringToFront').catch(() => {});
        await new Promise(r => setTimeout(r, 180));
        const dims = await t.evalScript('({ w: window.innerWidth, h: window.innerHeight })');
        const shot = await t.send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false }, 20000);
        const buf = Buffer.from(shot.data, 'base64');
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    async function auditMobileFooterGeometry(t, stepLabel, footerSel, primarySel, secondarySel) {
        const g = await t.evalScript(`(() => {
            const footer = document.querySelector(${JSON.stringify(footerSel)});
            const primary = document.querySelector(${JSON.stringify(primarySel)});
            const secondary = document.querySelector(${JSON.stringify(secondarySel)});
            if (!footer || !primary || !secondary) return null;
            const fRect = footer.getBoundingClientRect();
            const pRect = primary.getBoundingClientRect();
            const sRect = secondary.getBoundingClientRect();
            const cs = getComputedStyle(footer);
            const bodyFs = parseFloat(getComputedStyle(document.body).fontSize) || 0;
            return {
                vw: window.innerWidth,
                sw: document.documentElement.scrollWidth,
                fHeight: Math.round(fRect.height),
                pHeight: Math.round(pRect.height),
                pWidth: Math.round(pRect.width),
                sHeight: Math.round(sRect.height),
                sWidth: Math.round(sRect.width),
                gapBetweenRows: Math.round(sRect.top - pRect.bottom),
                bg: cs.backgroundColor,
                borderTopWidth: parseFloat(cs.borderTopWidth) || 0,
                paddingTop: parseFloat(cs.paddingTop) || 0,
                paddingBottom: parseFloat(cs.paddingBottom) || 0,
                bodyFs
            };
        })()`);
        assert(!!g, `[${stepLabel}] Mobile footer elements found`);
        assert(g.sw <= g.vw, `[${stepLabel}] Zero horizontal overflow on 390px mobile (scrollWidth=${g.sw}, innerWidth=${g.vw})`);
        assert(g.pHeight >= 48, `[${stepLabel}] Primary button height >= 48px (actual=${g.pHeight}px)`);
        assert(g.sHeight >= 44, `[${stepLabel}] Secondary button touch target height >= 44px (actual=${g.sHeight}px)`);
        assert(g.gapBetweenRows >= 8, `[${stepLabel}] Secondary button on separate row with >= 8px gap (actual=${g.gapBetweenRows}px)`);
        assert(g.bg === 'rgb(17, 24, 39)', `[${stepLabel}] Opaque footer background #111827 (actual=${g.bg})`);
        assert(g.borderTopWidth >= 1, `[${stepLabel}] Clear top border on footer (borderTopWidth=${g.borderTopWidth}px)`);
        assert(g.paddingTop >= 12 && g.paddingBottom >= 12, `[${stepLabel}] Footer vertical padding >= 12px (top=${g.paddingTop}px, bottom=${g.paddingBottom}px)`);
        assert(g.bodyFs >= 16, `[${stepLabel}] Body font size >= 16px (actual=${g.bodyFs}px)`);
    }

    try {
        // =========================================================================
        // STEP 1: Review Your Week (Desktop 1440x900 & Mobile 390x844)
        // =========================================================================
        logStep('1. Step 1 (Review your week) -> Desktop 1440x900 & Mobile 390x844 navigation rail, plan notice & 3 summaries');
        await tab.setViewport(1440, 900, false);
        await setCookieOnTab(tab, studentCookie);

        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-review` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmWrThreeSummariesGrid')`,
            15000,
            'Weekly Review Step 1 loaded'
        );

        const step1Desktop = await tab.evalScript(`(() => {
            const activeNavs = Array.from(document.querySelectorAll('.cnm-rh-nav-link.is-active')).map(a => ({
                key: a.getAttribute('data-rh-nav-key'),
                ariaCurrent: a.getAttribute('aria-current')
            }));
            const headings = Array.from(document.querySelectorAll('.cnm-rh-nav-heading')).map(h => h.textContent.trim().toUpperCase());
            const noticeEl = document.getElementById('cnmWrPlanHistoryNotice');
            const noticeVisible = noticeEl && getComputedStyle(noticeEl).display !== 'none';
            return {
                activeNavs,
                headings,
                noticeVisible,
                noticeText: noticeEl ? noticeEl.textContent.trim() : '',
                reviewBadge: document.getElementById('cnmWrReviewStatusBadge')?.textContent.trim() || '',
                mentorBadge: document.getElementById('cnmWrMentorshipStatusBadge')?.textContent.trim() || '',
                weekSoFar: document.getElementById('cnmWrWeekSoFarBadge')?.textContent.trim() || '',
                tasksCompleted: document.getElementById('cnmWrTasksCompletedVal')?.textContent.trim() || '',
                tasksPartial: document.getElementById('cnmWrTasksPartialVal')?.textContent.trim() || '',
                tasksBlocked: document.getElementById('cnmWrTasksBlockedVal')?.textContent.trim() || '',
                tasksUnfin: document.getElementById('cnmWrTasksUnfinishedVal')?.textContent.trim() || '',
                timerVal: document.getElementById('cnmWrTimerMinutesVal')?.textContent.trim() || '',
                manualVal: document.getElementById('cnmWrManualMinutesVal')?.textContent.trim() || '',
                indepVal: document.getElementById('cnmWrIndependentVal')?.textContent.trim() || '',
                indepCovVal: document.getElementById('cnmWrIndependentCoverageVal')?.textContent.trim() || '',
                assistedVal: document.getElementById('cnmWrAssistedVal')?.textContent.trim() || '',
                solVal: document.getElementById('cnmWrSolutionViewsVal')?.textContent.trim() || '',
                overlapNote: document.getElementById('cnmWrLearningOverlapNote')?.textContent.trim() || ''
            };
        })()`);

        assert(
            step1Desktop.activeNavs.length === 1 &&
            step1Desktop.activeNavs[0].key === 'weekly_review' &&
            step1Desktop.activeNavs[0].ariaCurrent === 'page',
            'Program Navigation Rail has strictly ONLY Weekly Review active with aria-current="page"'
        );
        assert(
            step1Desktop.headings.includes('ASSESS & PLAN') &&
            step1Desktop.headings.includes('EXECUTE') &&
            step1Desktop.headings.includes('REVIEW & IMPROVE'),
            'Program Navigation Rail preserves Assess & Plan / Execute / Review & Improve groups'
        );
        assert(
            step1Desktop.noticeVisible &&
            step1Desktop.noticeText.includes('Based on the current saved plan; original commitment history unavailable.'),
            'Desktop shows visible plan history notice: "Based on the current saved plan; original commitment history unavailable."'
        );
        assert(step1Desktop.reviewBadge === 'Review: Not started', 'Initial review status is "Review: Not started"');
        assert(step1Desktop.mentorBadge === 'Mentorship: Not shared', 'Initial mentorship status is "Mentorship: Not shared"');
        assert(step1Desktop.weekSoFar === 'Week so far', 'Incomplete current week is labelled "Week so far"');
        assert(
            step1Desktop.tasksCompleted === '1 / 4' &&
            step1Desktop.tasksPartial === '1 / 4' &&
            step1Desktop.tasksBlocked === '1 / 4' &&
            step1Desktop.tasksUnfin === '1 / 4',
            'Task outcomes summary shows mutually exclusive categories with clear denominator (1/4 each)'
        );
        assert(
            step1Desktop.timerVal.includes('40') && (step1Desktop.manualVal.includes('1h 10') || step1Desktop.manualVal.includes('70')),
            `Study time shows timer-recorded (${step1Desktop.timerVal}) and manually reported (${step1Desktop.manualVal}) separately`
        );
        assert(
            step1Desktop.indepVal === '1 / 1' &&
            step1Desktop.indepCovVal === '1 / 3' &&
            step1Desktop.assistedVal === '1' &&
            step1Desktop.solVal === '1' &&
            step1Desktop.overlapNote.includes('may overlap'),
            'Learning results shows independent correctness (1 / 1 independent answers, excluding assisted/solution-viewed from denominator) and coverage (1 / 3) separately from assisted attempts and solution views'
        );

        await captureShot(tab, '01_desktop_step1_review_your_week.png');

        // Verify Step 1 on Mobile 390x844 (including visible plan history notice & footer geometry)
        await tab.setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 150));
        const step1MobileNotice = await tab.evalScript(`(() => {
            const el = document.getElementById('cnmWrPlanHistoryNotice');
            if (!el) return { visible: false, text: '' };
            const r = el.getBoundingClientRect();
            return {
                visible: getComputedStyle(el).display !== 'none' && r.width > 200 && r.height > 20,
                text: el.textContent.trim()
            };
        })()`);
        assert(
            step1MobileNotice.visible &&
            step1MobileNotice.text.includes('Based on the current saved plan; original commitment history unavailable.'),
            'Mobile 390x844 also shows visible plan history notice ("Based on the current saved plan; original commitment history unavailable.")'
        );
        await auditMobileFooterGeometry(
            tab,
            'Mobile Step 1 Save & Continue Footer',
            '#cnmWrStep1Footer',
            '#cnmWrStep1ContinueBtn',
            '#cnmWrStep1SkipToAdjustBtn'
        );
        await tab.evalScript(`document.getElementById('cnmWrPlanHistoryNotice')?.scrollIntoView({ block: 'center' })`);
        await captureShot(tab, '02_mobile_390_step1_visible_plan_notice.png');

        // Open Review Home & History panel briefly to verify View A/C
        await tab.evalScript(`document.getElementById('cnmWrToggleHistoryBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrHomeHistoryPanel')`, 5000, 'History panel open');
        await tab.evalScript(`document.getElementById('cnmWrToggleHistoryBtn').click()`);

        // =========================================================================
        // STEP 2: Reflect (Mobile 390x844 & Desktop 1440x900)
        // =========================================================================
        logStep('2. Step 2 (Reflect) -> Optional prompts, blockers, evidence attachment, verified device save & mobile Save & continue footer');
        await tab.evalScript(`document.getElementById('cnmWrStep1ContinueBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrReflectCard')`, 8000, 'Step 2 Reflect loaded');

        await auditMobileFooterGeometry(
            tab,
            'Mobile Step 2 Save & Continue Footer',
            '#cnmWrStep2Footer',
            '#cnmWrSaveReflectBtn',
            '#cnmWrSkipReflectBtn'
        );

        // Fill reflection inputs, select blocker, attach authorised evidence, and verify local draft badge
        const step2Result = await tab.evalScript(`(() => {
            const w1 = document.getElementById('cnmWrWhatWorked');
            const w2 = document.getElementById('cnmWrWhatGotInWay');
            const w3 = document.getElementById('cnmWrWhatWillChange');
            w1.value = 'Morning 40m Physics Focus Block stayed distraction-free.';
            w1.dispatchEvent(new Event('input', { bubbles: true }));
            w2.value = 'Instantaneous axis of rotation problems took longer than planned.';
            w2.dispatchEvent(new Event('input', { bubbles: true }));
            w3.value = 'Review Parallel Axis concept lesson before reattempting rolling problems.';
            w3.dispatchEvent(new Event('input', { bubbles: true }));

            const chipCb = document.querySelector('[data-blocker-key="concept_difficulty"] input[type="checkbox"]');
            if (chipCb && !chipCb.checked) {
                chipCb.click();
            }
            const attCb = document.querySelector('#cnmWrAttachmentsList input[type="checkbox"]');
            if (attCb && !attCb.checked) {
                attCb.click();
            }

            const badge = document.getElementById('cnmWrDeviceSaveStatus');
            return {
                deviceBadgeText: badge ? badge.textContent.trim() : '',
                deviceBadgeVisible: badge ? getComputedStyle(badge).display !== 'none' : false
            };
        })()`);

        assert(
            step2Result.deviceBadgeVisible && step2Result.deviceBadgeText === 'Saved on this device',
            'Verified localStorage write displays "Saved on this device" badge'
        );

        // Verify keyboard-focused textarea is not covered by mobile footer
        const focusScrollCheck = await tab.evalScript(`(() => {
            const w3 = document.getElementById('cnmWrWhatWillChange');
            w3.scrollIntoView({ block: 'center' });
            w3.focus();
            w3.dispatchEvent(new FocusEvent('focusin', { bubbles: true }));
            const footer = document.getElementById('cnmWrStep2Footer');
            const tRect = w3.getBoundingClientRect();
            const fRect = footer.getBoundingClientRect();
            return {
                notCovered: tRect.bottom <= fRect.top + 2,
                tBottom: Math.round(tRect.bottom),
                fTop: Math.round(fRect.top)
            };
        })()`);
        assert(
            focusScrollCheck.notCovered,
            `Focused reflection field is not covered by mobile footer (fieldBottom=${focusScrollCheck.tBottom}, footerTop=${focusScrollCheck.fTop})`
        );

        await captureShot(tab, '03_mobile_390_step2_reflect.png');

        // Click Save & continue to persist reflection to server and move to Step 3
        await tab.evalScript(`document.getElementById('cnmWrSaveReflectBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrStep3Container') && document.getElementById('cnmWrReviewStatusBadge')?.getAttribute('data-review-status') === 'draft'`,
            12000,
            'Reflection saved and transitioned to Step 3 (Adjust next week) with Draft status'
        );

        // =========================================================================
        // STEP 3: Adjust Next Week — Mobile 390x844 Stacking, Expandable Evidence & Footer
        // =========================================================================
        logStep('3. Step 3 (Adjust next week) -> Mobile 390x844 card stacking, expandable evidence, checkbox states & footer corrections');

        const mobileStep3Audit = await tab.evalScript(`(() => {
            const firstCard = document.querySelector('.cnm-wr-proposal-card');
            if (!firstCard) return null;
            const selRow = firstCard.querySelector('.cnm-wr-proposal-select-row');
            const subjRow = firstCard.querySelector('.cnm-wr-proposal-subject-row');
            const titleEl = firstCard.querySelector('.cnm-wr-proposal-title');
            const descEl = firstCard.querySelector('.cnm-wr-proposal-desc');
            const reasonEl = firstCard.querySelector('.cnm-wr-proposal-reason');
            const evBtn = firstCard.querySelector('.cnm-wr-evidence-toggle');
            const evPanelId = evBtn ? evBtn.getAttribute('aria-controls') : '';
            const evPanel = evPanelId ? document.getElementById(evPanelId) : null;

            const rSel = selRow.getBoundingClientRect();
            const rSubj = subjRow.getBoundingClientRect();
            const rTitle = titleEl.getBoundingClientRect();
            const rDesc = descEl.getBoundingClientRect();
            const rReason = reasonEl.getBoundingClientRect();

            const cbInputs = firstCard.querySelectorAll('.cnm-wr-proposal-select-row input[type="checkbox"]');
            const statusText = firstCard.querySelector('.cnm-wr-select-status-text')?.textContent.trim() || '';

            const allCards = Array.from(document.querySelectorAll('.cnm-wr-proposal-card'));
            const skippedCardsUnchecked = allCards
                .filter(c => c.getAttribute('data-proposal-status') === 'skipped')
                .every(c => {
                    const cb = c.querySelector('input[type="checkbox"]');
                    return cb && !cb.checked;
                });

            return {
                stackedInOrder: (
                    rSel.top < rSubj.top &&
                    rSubj.top < rTitle.top &&
                    rTitle.top < rDesc.top &&
                    rDesc.top < rReason.top
                ),
                checkboxCountInCardHeader: cbInputs.length,
                statusText,
                hasDuplicateTickInText: /[✓✔☑]/.test(statusText),
                evAriaExpandedBefore: evBtn ? evBtn.getAttribute('aria-expanded') : '',
                evHiddenBefore: evPanel ? evPanel.hidden : false,
                skippedCardsUnchecked,
                reviewBtnTextBefore: document.getElementById('cnmWrReviewChangesBtn')?.textContent.trim() || ''
            };
        })()`);

        assert(!!mobileStep3Audit, 'Step 3 proposal cards rendered');
        assert(
            mobileStep3Audit.stackedInOrder,
            'Mobile adjustment card stacks selection -> subject -> title -> description -> reason in strict vertical order'
        );
        assert(
            mobileStep3Audit.checkboxCountInCardHeader === 1 &&
            mobileStep3Audit.statusText === 'Selected' &&
            !mobileStep3Audit.hasDuplicateTickInText,
            'Proposal card has exactly one checkbox plus plain "Selected" text with no duplicate tick'
        );
        assert(
            mobileStep3Audit.evAriaExpandedBefore === 'false' && mobileStep3Audit.evHiddenBefore === true,
            'Supporting evidence starts collapsed behind accessible expandable control (aria-expanded="false")'
        );

        // Expand supporting evidence on the first card, verify unchecking a proposal marks it Skipped & unchecked,
        // and leave exactly 2 proposals selected so buttons read "Review 2 changes" / "Apply 2 changes"
        const afterToggleAndSelect2 = await tab.evalScript(`(() => {
            const firstEvBtn = document.querySelector('.cnm-wr-proposal-card .cnm-wr-evidence-toggle');
            if (firstEvBtn) firstEvBtn.click();

            // If fewer than 3 proposals exist, add a student-defined custom adjustment so we have >= 3 proposals
            if (document.querySelectorAll('[data-proposal-checkbox]').length < 3) {
                document.getElementById('cnmWrToggleCustomProposalBtn').click();
                const tIn = document.getElementById('cnmWrCustomTitleInput');
                tIn.value = 'Revise Rotational Dynamics Summary Sheet';
                tIn.dispatchEvent(new Event('input', { bubbles: true }));
                document.getElementById('cnmWrAddCustomSubmitBtn').click();
            }

            // Re-query live DOM on each iteration because renderApp() replaces nodes on change
            const totalProps = document.querySelectorAll('[data-proposal-checkbox]').length;
            for (let idx = 0; idx < totalProps; idx++) {
                const liveCb = document.querySelectorAll('[data-proposal-checkbox]')[idx];
                const wantChecked = idx < 2;
                if (liveCb && liveCb.checked !== wantChecked) {
                    liveCb.click();
                }
            }

            const firstCardAfter = document.querySelector('.cnm-wr-proposal-card');
            const evBtnAfter = firstCardAfter.querySelector('.cnm-wr-evidence-toggle');
            const evPanelAfter = document.getElementById(evBtnAfter.getAttribute('aria-controls'));
            const skippedCards = Array.from(document.querySelectorAll('.cnm-wr-proposal-card[data-proposal-status="skipped"]'));
            const skippedAllUnchecked = skippedCards.length > 0 && skippedCards.every(c => !c.querySelector('input[type="checkbox"]').checked);

            return {
                totalProps,
                skippedCount: skippedCards.length,
                evAriaExpandedAfter: evBtnAfter.getAttribute('aria-expanded'),
                evHiddenAfter: evPanelAfter.hidden,
                skippedAllUnchecked,
                reviewBtnText: document.getElementById('cnmWrReviewChangesBtn')?.textContent.trim() || ''
            };
        })()`);

        assert(
            afterToggleAndSelect2.evAriaExpandedAfter === 'true' && !afterToggleAndSelect2.evHiddenAfter,
            'Expandable supporting evidence control toggles to aria-expanded="true" and reveals evidence panel'
        );
        assert(
            afterToggleAndSelect2.skippedAllUnchecked,
            'Skipped proposals are unchecked'
        );
        assert(
            afterToggleAndSelect2.reviewBtnText === 'Review 2 changes',
            `Primary footer button shows actual count: "${afterToggleAndSelect2.reviewBtnText}"`
        );

        // Audit Mobile Step 3 Adjustment Footer geometry & scroll clearance
        await auditMobileFooterGeometry(
            tab,
            'Mobile Step 3 Adjust Next Week Footer',
            '#cnmWrStep3Footer',
            '#cnmWrReviewChangesBtn',
            '#cnmWrCompleteWithoutChangesBtn'
        );

        const scrollClearance = await tab.evalScript(`(() => {
            window.scrollTo(0, document.documentElement.scrollHeight);
            const footer = document.getElementById('cnmWrStep3Footer');
            const lastSection = document.getElementById('cnmWrCustomProposalSection');
            const fRect = footer.getBoundingClientRect();
            const lRect = lastSection.getBoundingClientRect();
            return {
                notCoveringLastContent: lRect.bottom <= fRect.top + 4,
                lBottom: Math.round(lRect.bottom),
                fTop: Math.round(fRect.top)
            };
        })()`);
        assert(
            scrollClearance.notCoveringLastContent,
            `Mobile footer does not cover the last scrollable section at bottom of page (lastBottom=${scrollClearance.lBottom}, footerTop=${scrollClearance.fTop})`
        );

        await tab.evalScript(`document.getElementById('cnmWrProposalsList')?.scrollIntoView({ block: 'start' })`);
        await captureShot(tab, '04_mobile_390_step3_adjustments_and_footer.png');

        // Also capture Desktop 1440x900 view of Step 3 Adjustments Dashboard
        await tab.setViewport(1440, 900, false);
        await new Promise(r => setTimeout(r, 150));
        await tab.evalScript(`document.getElementById('cnmWrAdjustHeaderCard')?.scrollIntoView({ block: 'start' })`);
        await captureShot(tab, '05_desktop_step3_adjustments_dashboard.png');

        // =========================================================================
        // STEP 4: Pre-Application Comparison Modal, Stale-Plan Conflict & Apply 2 Changes
        // =========================================================================
        logStep('4. Pre-application confirmation modal ("Apply 2 changes"), stale-plan 409 conflict & task link verification');
        await tab.evalScript(`document.getElementById('cnmWrReviewChangesBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrConfirmModal')`, 6000, 'Confirm Apply Modal open');

        const modalAudit = await tab.evalScript(`(() => {
            return {
                title: document.getElementById('cnmWrConfirmModalTitle')?.textContent.trim() || '',
                applyBtnText: document.getElementById('cnmWrApplyConfirmBtn')?.textContent.trim() || '',
                allocText: document.getElementById('cnmWrModalAllocatedBox')?.textContent.trim() || '',
                unschText: document.getElementById('cnmWrModalUnscheduledBox')?.textContent.trim() || '',
                availText: document.getElementById('cnmWrModalAvailabilityBox')?.textContent.trim() || '',
                beforeAfterText: document.getElementById('cnmWrModalBeforeAfterList')?.textContent.trim() || '',
                newTasksText: document.getElementById('cnmWrModalNewTasksList')?.textContent.trim() || ''
            };
        })()`);

        assert(modalAudit.applyBtnText === 'Apply 2 changes', `Confirm modal button shows actual count: "${modalAudit.applyBtnText}"`);
        assert(modalAudit.availText.includes('Availability not set'), 'Confirm modal shows "Availability not set" when capacity is unset');
        assert(modalAudit.allocText.includes('Time allocated (Before → After)'), 'Confirm modal shows Time allocated before/after');
        assert(modalAudit.unschText.includes('Unscheduled work (Before → After)'), 'Confirm modal shows Unscheduled work before/after');

        await captureShot(tab, '06_desktop_pre_apply_confirmation_modal.png');

        // Bump planner revision concurrently via PHP CLI helper to verify 409 stale-plan conflict handling in browser!
        runPhpHelper([
            '--helper-action=bump_planner_revision',
            `--student-id=${studentId}`,
            `--target-date=${nextWeekDate}`
        ]);

        await tab.evalScript(`document.getElementById('cnmWrApplyConfirmBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrStalePlanConflictNotice')`,
            10000,
            'Stale-plan 409 conflict notice displayed with refreshed comparison'
        );

        const conflictNoticeText = await tab.evalScript(`document.getElementById('cnmWrStalePlanConflictNotice')?.textContent.trim() || ''`);
        assert(
            conflictNoticeText.includes('refreshed against the latest plan revision'),
            'Stale-plan conflict banner explains refreshed before/after comparison and requests renewed confirmation'
        );

        // Confirm again with refreshed planner revision, but arm a simulated partial-application failure after Proposal 1 of 2!
        runPhpHelper([
            '--helper-action=arm_failure',
            `--student-id=${studentId}`,
            '--failure-point=after_first_planner_mutation'
        ]);
        await tab.evalScript(`document.getElementById('cnmWrApplyConfirmBtn').click()`);
        await tab.waitForCondition(
            `!!document.querySelector('.cnm-wr-banner-error')`,
            10000,
            'Partial application failure after Proposal 1 of 2 reported cleanly'
        );

        // Close confirm modal and reload workspace to verify durable partial-application state & edit Proposal 1
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-review` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmWrPendingOperationBanner')`,
            12000,
            'Reloaded workspace exposes #cnmWrPendingOperationBanner with Proposal 1 applied and Proposal 2 remaining'
        );

        // Edit already-applied Proposal 1's title and duration, then trigger apply to exercise reconciliation UI!
        await tab.evalScript(`(() => {
            const firstTitleIn = document.querySelector('[data-proposal-title]');
            if (firstTitleIn) {
                firstTitleIn.value = firstTitleIn.value + ' (Edited 35m)';
                firstTitleIn.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const firstDurIn = document.querySelector('[data-proposal-duration]');
            if (firstDurIn) {
                firstDurIn.value = '35';
                firstDurIn.dispatchEvent(new Event('change', { bubbles: true }));
            }
        })()`);

        await tab.evalScript(`document.getElementById('cnmWrReviewChangesBtn').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrConfirmModal')`, 6000, 'Confirm modal reopened after editing already-applied Proposal 1');
        await tab.evalScript(`document.getElementById('cnmWrApplyConfirmBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrReconcileBanner') && !!document.getElementById('cnmWrReconcileApplyEditsBtn') && !!document.getElementById('cnmWrReconcileKeepCommittedBtn') && !!document.getElementById('cnmWrReconcileKeepCancelRemainingBtn')`,
            10000,
            'Reconciliation banner displayed with Apply edited details and Keep committed details (finish / cancel remaining) buttons'
        );

        await tab.evalScript(`document.getElementById('cnmWrReconcileBanner')?.scrollIntoView({ block: 'start' })`);
        await captureShot(tab, '11_desktop_partial_apply_reconciliation_banner.png');

        // Click "Apply edited details" (#cnmWrReconcileApplyEditsBtn) -> updates Proposal 1 task in place (preserving task_id) and finishes Proposal 2!
        await tab.evalScript(`document.getElementById('cnmWrReconcileApplyEditsBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmWrReviewStatusBadge')?.getAttribute('data-review-status') === 'completed' && !!document.getElementById('cnmWrCompletedDetailCard')`,
            12000,
            'Explicit reconciliation (Apply edited details) updated Proposal 1 task in place, finished Proposal 2, and completed review'
        );

        const postApplyAudit = await tab.evalScript(`(() => {
            const links = Array.from(document.querySelectorAll('.cnm-wr-applied-task-link')).map(a => ({
                text: a.textContent.trim(),
                href: a.getAttribute('href') || ''
            }));
            const frozenBadge = document.getElementById('cnmWrFrozenSnapshotBadge')?.textContent.trim() || '';
            const detailText = (document.getElementById('cnmWrCompletedDetailCard')?.textContent || '') + ' ' +
                (document.getElementById('cnmWrProposalsList')?.textContent || '');
            return { links, frozenBadge, hasEditedTitle: detailText.includes('(Edited 35m)') };
        })()`);

        assert(
            postApplyAudit.links.length === 2 &&
            postApplyAudit.hasEditedTitle &&
            postApplyAudit.links.every(l => l.text.includes('View existing task in Planner') && (l.href.includes('highlight_task=') || l.href.includes('task_id='))),
            'Already applied proposals show authoritative links to the existing tasks in Planner (with Proposal 1 updated in place)'
        );
        assert(
            postApplyAudit.frozenBadge === 'Frozen historical snapshot',
            'Completed review displays Frozen historical snapshot badge'
        );

        // Add an explicit dated amendment to the completed review
        await tab.evalScript(`(() => {
            const amIn = document.getElementById('cnmWrAmendmentInput');
            amIn.value = 'Amended after completing the parallel-axis theorem derivation.';
            amIn.dispatchEvent(new Event('input', { bubbles: true }));
            document.getElementById('cnmWrSubmitAmendmentBtn').click();
        })()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrAmendmentsList') && document.getElementById('cnmWrAmendmentsList').textContent.includes('Amended after completing')`,
            10000,
            'Dated amendment saved and rendered on completed review'
        );

        // =========================================================================
        // STEP 5: Preview-Bound Mentor Sharing, Stale Preview Detection, Lost Response Retry & Stable Mentor Proposal Application
        // =========================================================================
        logStep('5. Preview-Bound Mentor Sharing -> Stale preview detection & lost post-commit retry -> Mentor Queue -> Stable Student Proposal Application');
        await tab.evalScript(`document.getElementById('cnmWrOpenShareModalBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrShareModal') && document.querySelectorAll('#cnmWrShareSnapshotPreview details').length >= 3 && !!document.getElementById('cnmWrSharePreviewHashBadge')`,
            8000,
            'Mentor Share Preview Modal open with all included sections and server snapshot hash badge'
        );

        const shareModalAudit = await tab.evalScript(`(() => {
            return {
                mentorName: document.getElementById('cnmWrAssignedMentorName')?.textContent.trim() || '',
                reflChecked: !!document.getElementById('cnmWrShareIncludeReflections')?.checked,
                distChecked: !!document.getElementById('cnmWrShareIncludeDistractions')?.checked,
                distLine: document.getElementById('cnmWrSharePreviewDistractionsLine')?.textContent.trim() || '',
                detailsCount: document.querySelectorAll('#cnmWrShareSnapshotPreview details').length,
                hashBadge: document.getElementById('cnmWrSharePreviewHashBadge')?.textContent.trim() || '',
                previewText: document.getElementById('cnmWrShareSnapshotPreview')?.textContent.trim() || ''
            };
        })()`);

        assert(
            shareModalAudit.mentorName === 'Dr. Meera Krishnan (Mentor)',
            `Share preview modal displays assigned mentor name: "${shareModalAudit.mentorName}"`
        );
        assert(
            shareModalAudit.distChecked === false &&
            shareModalAudit.distLine.includes('Excluded'),
            'Focus Block distraction notes are excluded by default unless deliberately included'
        );
        assert(
            shareModalAudit.detailsCount >= 3 && shareModalAudit.hashBadge.includes('Snapshot ID:'),
            `Share preview modal renders all expandable included sections (count=${shareModalAudit.detailsCount}) and snapshot hash binding (${shareModalAudit.hashBadge})`
        );

        await tab.evalScript(`(() => {
            const q = document.getElementById('cnmWrShareMentorQuestion');
            q.value = 'Should I prioritize Rotational Dynamics torque drills before Equilibrium?';
            q.dispatchEvent(new Event('input', { bubbles: true }));
            document.querySelectorAll('#cnmWrShareSnapshotPreview details').forEach(d => { d.open = true; });
        })()`);
        await new Promise(r => setTimeout(r, 350));
        await captureShot(tab, '07_desktop_mentor_share_preview_modal.png');

        // Bump review version concurrently while preview modal is open -> verify 409 share_preview_stale requires fresh preview!
        runPhpHelper([
            '--helper-action=bump_review_version',
            `--student-id=${studentId}`
        ]);
        await tab.evalScript(`document.getElementById('cnmWrConfirmShareBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrShareStaleBanner')`,
            8000,
            'Stale share preview rejected with 409 share_preview_stale and refreshed preview banner displayed'
        );

        // Now test lost post-commit share response (after_share_committed) followed by reload and retry with stable action_id!
        runPhpHelper([
            '--helper-action=arm_failure',
            `--student-id=${studentId}`,
            '--failure-point=after_share_committed'
        ]);
        await tab.evalScript(`document.getElementById('cnmWrConfirmShareBtn').click()`);
        await tab.waitForCondition(
            `!!document.querySelector('.cnm-wr-banner-error')`,
            8000,
            'Simulated post-commit response loss after share row creation'
        );

        // Reload page, reopen share modal (which restores stable pending share action_id), and confirm -> replays idempotently without duplicate share!
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-review` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmWrOpenShareModalBtn')`,
            12000,
            'Reloaded completed review workspace'
        );
        await tab.evalScript(`document.getElementById('cnmWrOpenShareModalBtn').click()`);
        await tab.waitForCondition(
            `!!document.getElementById('cnmWrShareModal') && !!document.getElementById('cnmWrConfirmShareBtn')`,
            8000,
            'Reopened share modal with preserved pending share action_id'
        );
        await tab.evalScript(`document.getElementById('cnmWrConfirmShareBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmWrMentorshipStatusBadge')?.getAttribute('data-mentorship-status') === 'awaiting_feedback'`,
            10000,
            'Identical retry confirmed original share and updated mentorship status to Awaiting feedback without duplicate share rows'
        );

        // Switch to Mentor session and open /admin/mentoring
        await setCookieOnTab(tab, mentorCookie);
        await tab.send('Page.navigate', { url: `${siteUrl}/admin/mentoring` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('shared-review-what-worked') && document.getElementById('shared-review-what-worked').textContent.includes('Morning 40m Physics')`,
            15000,
            'Mentor workspace loaded shared snapshot for assigned student'
        );

        const mentorConsoleAudit = await tab.evalScript(`(() => {
            const html = document.documentElement.innerHTML;
            const subAct = document.getElementById('mentor-subsequent-activity-box')?.textContent.trim() || '';
            return {
                leaksSecretDistraction: html.includes(${JSON.stringify(secretDistraction)}),
                subActText: subAct,
                questionText: document.getElementById('shared-review-question')?.textContent.trim() || ''
            };
        })()`);

        assert(!mentorConsoleAudit.leaksSecretDistraction, 'Mentor workspace never exposes excluded Focus Block distraction notes');
        assert(
            mentorConsoleAudit.subActText.includes('Submitted Snapshot vs Subsequent Activity'),
            'Mentor workspace distinguishes submitted snapshot from subsequent activity'
        );
        assert(
            mentorConsoleAudit.questionText.includes('Should I prioritize Rotational Dynamics'),
            'Mentor workspace displays student question from shared snapshot'
        );

        await captureShot(tab, '08_desktop_mentor_submission_queue_and_detail.png');

        // Submit Mentor Feedback + Concrete Suggested Action
        await tab.evalScript(`(() => {
            document.getElementById('mentor-fb-text').value = 'Great consistency on morning Focus Blocks. Tackle the torque drill next.';
            document.getElementById('mentor-fb-clarification').value = 'Did you draw free-body diagrams for each rolling question?';
            document.getElementById('mentor-action-title').value = 'Mentor Guided Torque Free-Body Diagram Drill';
            document.getElementById('mentor-action-subject').value = 'Physics';
            document.getElementById('mentor-action-type').value = 'Practice';
            document.getElementById('mentor-action-duration').value = '35';
            document.getElementById('mentor-action-date').value = ${JSON.stringify(nextWeekDate)};
            document.getElementById('mentor-action-criterion').value = 'Solve 5 torque problems with full free-body diagrams.';
            document.getElementById('btn-submit-mentor-feedback').click();
        })()`);

        await tab.waitForCondition(
            `document.getElementById('mentor-existing-feedback-list')?.textContent.includes('Mentor Guided Torque Free-Body Diagram Drill')`,
            12000,
            'Mentor feedback and concrete proposal saved'
        );

        // Switch back to Student session on /dashboard/refocus/weekly-review and test:
        // Accept -> accept with fresh action ID -> reload -> accept again -> Edit Applied Task (verify 1 linked task!)
        await setCookieOnTab(tab, studentCookie);
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-review` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && document.getElementById('cnmWrMentorshipStatusBadge')?.getAttribute('data-mentorship-status') === 'feedback_available' && !!document.querySelector('[data-mentor-action="accept"]')`,
            15000,
            'Student Weekly Review shows Mentorship: Feedback available and mentor proposal card'
        );

        // 1st Accept
        await tab.evalScript(`document.querySelector('[data-mentor-action="accept"]').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrMentorProposalModal')`, 6000, 'Mentor proposal plan comparison modal open');
        await tab.evalScript(`document.getElementById('cnmWrConfirmMentorProposalBtn').click()`);
        await tab.waitForCondition(
            `document.getElementById('cnmWrMentorFeedbackSection')?.textContent.includes('Decision: ACCEPTED')`,
            10000,
            'Mentor proposal accepted and scheduled into canonical planner'
        );

        // 2nd Accept (with fresh action_id)
        await tab.evalScript(`document.querySelector('[data-mentor-action="accept"]').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrMentorProposalModal')`, 6000, 'Mentor proposal modal open for repeated accept');
        await tab.evalScript(`document.getElementById('cnmWrConfirmMentorProposalBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmWrMentorProposalModal') && document.getElementById('cnmWrMentorFeedbackSection')?.textContent.includes('Decision: ACCEPTED')`,
            10000,
            'Repeated accept with fresh action_id replayed existing task without duplication'
        );

        // Reload page and 3rd Accept
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-review` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.querySelector('[data-mentor-action="accept"]')`,
            12000,
            'Reloaded page shows already-applied mentor proposal controls'
        );
        await tab.evalScript(`document.querySelector('[data-mentor-action="accept"]').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrMentorProposalModal')`, 6000, 'Mentor proposal modal open after reload');
        await tab.evalScript(`document.getElementById('cnmWrConfirmMentorProposalBtn').click()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmWrMentorProposalModal')`,
            10000,
            'Third accept after reload confirmed single existing task'
        );

        // Explicit Edit Applied Task -> updates existing task in place to 45m
        await tab.evalScript(`document.querySelector('[data-mentor-action="edit"]').click()`);
        await tab.waitForCondition(`!!document.getElementById('cnmWrMentorProposalModal')`, 6000, 'Mentor proposal edit modal open');
        await tab.evalScript(`(() => {
            const tIn = document.getElementById('cnmWrMentorPropEditTitle');
            if (tIn) {
                tIn.value = 'Mentor Guided Torque Free-Body Diagram Drill (Edited 45m)';
                tIn.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const dIn = document.getElementById('cnmWrMentorPropEditDuration');
            if (dIn) {
                dIn.value = '45';
                dIn.dispatchEvent(new Event('change', { bubbles: true }));
            }
            document.getElementById('cnmWrConfirmMentorProposalBtn').click();
        })()`);
        await tab.waitForCondition(
            `!document.getElementById('cnmWrMentorProposalModal') && document.getElementById('cnmWrMentorFeedbackSection')?.textContent.includes('Decision: EDITED')`,
            10000,
            'Explicit Edit Applied Task updated existing mentor task in place and recorded durable decision history'
        );

        const stateVerify = runPhpHelper([
            '--helper-action=verify_state',
            `--student-id=${studentId}`
        ]);
        assert(
            stateVerify.mentor_task_count === 1 &&
            stateVerify.mentor_tasks[0].duration === 45 &&
            stateVerify.mentor_tasks[0].title === 'Mentor Guided Torque Free-Body Diagram Drill (Edited 45m)' &&
            stateVerify.share_count === 1,
            `Verified exactly 1 linked mentor task in planner (duration=${stateVerify.mentor_tasks[0]?.duration}m) and 1 shared review row in DB (share_count=${stateVerify.share_count})`
        );

        await tab.evalScript(`document.getElementById('cnmWrMentorFeedbackSection')?.scrollIntoView({ block: 'start' })`);
        await captureShot(tab, '09_desktop_completed_review_and_mentor_feedback_accepted.png');

        // =========================================================================
        // STEP 6: Parent Read-Only Summary View (Zero Private Reflections / Mentor Thread)
        // =========================================================================
        logStep('6. Parent Read-Only Summary View -> Verifying strict privacy filtering in DOM');
        await setCookieOnTab(tab, parentCookie);
        await tab.send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/weekly-review?student_id=${studentId}` });
        await tab.waitForCondition(
            `document.readyState === 'complete' && !!document.getElementById('cnmWrParentReadOnlyBadge')`,
            15000,
            'Parent read-only Weekly Review loaded'
        );

        const parentAudit = await tab.evalScript(`(() => {
            const bodyText = document.body.textContent || '';
            return {
                hasReadOnlyBadge: !!document.getElementById('cnmWrParentReadOnlyBadge'),
                hasStep1Summaries: !!document.getElementById('cnmWrThreeSummariesGrid'),
                hasStepperBar: !!document.getElementById('cnmWrStepperBar'),
                hasMentorSection: !!document.getElementById('cnmWrMentorFeedbackSection'),
                leaksPrivateReflection: bodyText.includes('Morning 40m Physics Focus Block stayed distraction-free'),
                leaksMentorFeedback: bodyText.includes('Mentor Guided Torque Free-Body Diagram Drill'),
                leaksDistractionNote: bodyText.includes(${JSON.stringify(secretDistraction)})
            };
        })()`);

        assert(parentAudit.hasReadOnlyBadge && parentAudit.hasStep1Summaries, 'Parent sees read-only summary badge and Step 1 summary cards');
        assert(
            !parentAudit.hasStepperBar &&
            !parentAudit.hasMentorSection &&
            !parentAudit.leaksPrivateReflection &&
            !parentAudit.leaksMentorFeedback &&
            !parentAudit.leaksDistractionNote,
            'Parent DOM strictly excludes private reflections, blockers, distraction notes, and mentor conversations'
        );

        await captureShot(tab, '10_desktop_parent_readonly_summary.png');

        assert(tab.jsErrors.length === 0, `Zero uncaught browser JS exceptions throughout journey (count=${tab.jsErrors.length})`);
        console.log('\n[SUCCESS] All Weekly Review & Mentorship v1 browser E2E & layout assertions passed!');
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('\n[FATAL_BROWSER_TEST_ERROR]', err && err.stack ? err.stack : err);
    process.exit(1);
});
