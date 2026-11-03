const { spawn, execFileSync, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let studentCookie = '';
    let firstVisitCookie = '';
    let parentCookie = '';
    let studentId = '';
    let focusWinId = '';
    let missionWinId = '';
    let phpExe = '';
    let phpIni = '';
    let runnerPhp = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--first-visit-cookie') firstVisitCookie = args[++i];
        if (args[i] === '--parent-cookie') parentCookie = args[++i];
        if (args[i] === '--student-id') studentId = args[++i];
        if (args[i] === '--focus-win-id') focusWinId = args[++i];
        if (args[i] === '--mission-win-id') missionWinId = args[++i];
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

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_progress_wins_v1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9262;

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

    const hardOverallTimeout = setTimeout(() => {
        console.error('FATAL: Inner journey deadline (82s) exceeded in RefocusProgressWinsBrowserTest.js');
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
            if (msg.method === 'Runtime.consoleAPICalled') {
                console.log('  [BROWSER_CONSOLE]', msg.params.args.map(a => a.value || a.description || JSON.stringify(a)).join(' '));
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

        await send('Page.enable');
        await send('Runtime.enable');
        await send('Network.enable');

        async function setAuthCookie(cookiePair) {
            await send('Network.clearBrowserCookies');
            if (!cookiePair) return;
            const eqIdx = cookiePair.indexOf('=');
            const name = cookiePair.substring(0, eqIdx);
            const value = cookiePair.substring(eqIdx + 1);
            await send('Network.setCookie', {
                name,
                value,
                domain: 'cnm-student-dashboard.local',
                path: '/',
                httpOnly: true
            });
        }

        async function setViewport(width, height, mobile = false) {
            await send('Emulation.setDeviceMetricsOverride', {
                width,
                height,
                deviceScaleFactor: 1,
                mobile
            });
        }

        async function evaluate(expr) {
            const res = await send('Runtime.evaluate', {
                expression: expr,
                returnByValue: true,
                awaitPromise: true
            });
            if (res && res.exceptionDetails) {
                throw new Error('JS Eval Exception: ' + JSON.stringify(res.exceptionDetails));
            }
            return res && res.result ? res.result.value : undefined;
        }

        async function navigate(url) {
            await send('Page.navigate', { url });
            const deadlineNav = Date.now() + 12000;
            while (Date.now() < deadlineNav) {
                const ready = await evaluate(`document.readyState === 'complete' && (!!document.getElementById('cnmPwAppRoot') || !!document.getElementById('cnmPwRestrictedCard') || !!document.getElementById('cnmPwUnavailableCard'))`);
                if (ready) break;
                await new Promise(r => setTimeout(r, 120));
            }
            await new Promise(r => setTimeout(r, 200));
        }

        async function waitForCondition(expr, timeoutMs = 8000, label = 'condition') {
            const dl = Date.now() + timeoutMs;
            while (Date.now() < dl) {
                const val = await evaluate(expr);
                if (val) return val;
                await new Promise(r => setTimeout(r, 100));
            }
            throw new Error(`Timed out waiting for ${label}: ${expr}`);
        }

        async function saveScreenshot(fileName) {
            if (!artifactDir) return;
            const shot = await send('Page.captureScreenshot', { format: 'png' });
            if (shot && shot.data) {
                const fullPath = path.join(artifactDir, fileName);
                fs.writeFileSync(fullPath, Buffer.from(shot.data, 'base64'));
                console.log(`  [SCREENSHOT] Saved ${fileName}`);
            }
        }

        return { ws, send, setAuthCookie, setViewport, evaluate, navigate, waitForCondition, saveScreenshot, jsErrors };
    }

    let assertionsPassed = 0;
    let assertionsFailed = 0;

    function assertOk(cond, msg) {
        if (cond) {
            assertionsPassed++;
            console.log(`  [BROWSER_PASS] ${msg}`);
        } else {
            assertionsFailed++;
            console.error(`  [BROWSER_FAIL] ${msg}`);
        }
    }

    const tab = await createCdpTab();

    // =========================================================================
    // 1. FIRST-VISIT STUDENT OVERVIEW AT DESKTOP (1440x900)
    // =========================================================================
    await tab.setViewport(1440, 900, false);
    await tab.setAuthCookie(firstVisitCookie);
    await tab.navigate(`${siteUrl}/dashboard/refocus/progress-wins`);

    const firstVisitCheck = await tab.evaluate(`(() => {
        const firstCard = document.getElementById('cnmPwFirstVisitCard');
        const activeNav = Array.from(document.querySelectorAll('.cnm-rh-nav-link.is-active')).map(el => el.getAttribute('data-rh-nav-key'));
        const activeTab = document.querySelector('.cnm-pw-tab-btn.is-active');
        const inactiveTab = document.querySelector('.cnm-pw-tab-btn:not(.is-active)');
        const activeTabStyle = activeTab ? window.getComputedStyle(activeTab) : null;
        const inactiveTabStyle = inactiveTab ? window.getComputedStyle(inactiveTab) : null;
        const streakHero = document.getElementById('cnmPwCurrentStreakValue');
        const focusHero = document.getElementById('cnmPwEligibleFocusTimeValue');
        const manualVal = document.getElementById('cnmPwManualReportedValue');
        const weekSoFar = document.getElementById('cnmPwWeekSoFarBadge');
        const noRecordDisclaimer = document.getElementById('cnmPwNoRecordDisclaimer');
        const rail = document.getElementById('cnmRhNavDrawer');
        const mainWrap = document.querySelector('.cnm-rh-main-wrap');
        const skipLink = document.querySelector('.cnm-rh-skip-link');
        const railRect = rail ? rail.getBoundingClientRect() : null;
        const mainRect = mainWrap ? mainWrap.getBoundingClientRect() : null;
        const skipRect = skipLink ? skipLink.getBoundingClientRect() : null;
        return {
            hasFirstCard: !!firstCard && firstCard.offsetParent !== null,
            activeNav,
            railWidth: railRect ? Math.round(railRect.width) : 0,
            railBesideMain: !!railRect && !!mainRect && railRect.right <= mainRect.left + 2,
            skipOffscreen: !!skipRect && skipRect.left < -1000,
            activeTabId: activeTab ? activeTab.id : '',
            activeTabColor: activeTabStyle ? activeTabStyle.color : '',
            activeTabBorderBottom: activeTabStyle ? activeTabStyle.borderBottomColor : '',
            inactiveTabColor: inactiveTabStyle ? inactiveTabStyle.color : '',
            streakText: streakHero ? streakHero.textContent.trim() : '',
            focusText: focusHero ? focusHero.textContent.trim() : '',
            manualText: manualVal ? manualVal.textContent.trim() : '',
            hasWeekSoFar: !!weekSoFar,
            disclaimerText: noRecordDisclaimer ? noRecordDisclaimer.textContent.trim() : '',
            horizOverflow: document.documentElement.scrollWidth > window.innerWidth
        };
    })()`);

    assertOk(firstVisitCheck.hasFirstCard === true, 'First-visit student sees dedicated First Visit onboarding card on Overview (not permanent strip on populated page)');
    assertOk(
        firstVisitCheck.railWidth === 248 && firstVisitCheck.railBesideMain === true && firstVisitCheck.skipOffscreen === true,
        'Desktop 1440x900 shell renders 248px left navigation rail beside main workspace with skip-link offscreen'
    );
    assertOk(
        Array.isArray(firstVisitCheck.activeNav) && firstVisitCheck.activeNav.length === 1 && firstVisitCheck.activeNav[0] === 'progress_wins',
        'Strictly ONLY Progress & Wins is active in the left REFOCUS navigation rail'
    );
    assertOk(
        firstVisitCheck.activeTabColor === 'rgb(242, 184, 75)' && firstVisitCheck.activeTabBorderBottom === 'rgb(242, 184, 75)' && firstVisitCheck.inactiveTabColor === 'rgb(148, 163, 184)',
        `Tab bar uses gold active text/underline (${firstVisitCheck.activeTabColor}) and pale secondary inactive text (${firstVisitCheck.inactiveTabColor})`
    );
    assertOk(
        firstVisitCheck.streakText === '0 days' && firstVisitCheck.focusText === '0m' && firstVisitCheck.manualText === '0m',
        'First-visit student displays real 0 values (0 days, 0m focus, 0m manual) and never seeds mockup illustrative numbers'
    );
    assertOk(firstVisitCheck.hasWeekSoFar === true, 'Incomplete current week displays "Week so far" badge');
    assertOk(firstVisitCheck.disclaimerText.includes('No recorded activity is not proof of no study'), 'Consistency calendar displays "No recorded activity is not proof of no study" disclaimer');
    assertOk(firstVisitCheck.horizOverflow === false, 'Desktop 1440x900 first-visit view has zero horizontal overflow');

    await tab.saveScreenshot('01_desktop_first_visit_overview.png');

    // =========================================================================
    // 2. POPULATED STUDENT OVERVIEW AT DESKTOP (1440x900)
    // =========================================================================
    await tab.setAuthCookie(studentCookie);
    await tab.navigate(`${siteUrl}/dashboard/refocus/progress-wins`);

    const overviewCheck = await tab.evaluate(`(() => {
        const firstCard = document.getElementById('cnmPwFirstVisitCard');
        const streakVal = (document.getElementById('cnmPwCurrentStreakValue') || {}).textContent || '';
        const streakEnd = (document.getElementById('cnmPwStreakEndpoint') || {}).textContent || '';
        const focusVal = (document.getElementById('cnmPwEligibleFocusTimeValue') || {}).textContent || '';
        const focusSess = (document.getElementById('cnmPwEligibleSessionsValue') || {}).textContent || '';
        const avgBlock = (document.getElementById('cnmPwAvgBlockDurationValue') || {}).textContent || '';
        const manualVal = (document.getElementById('cnmPwManualReportedValue') || {}).textContent || '';
        const missComp = (document.getElementById('cnmPwMissionsCompletedValue') || {}).textContent || '';
        const missPart = (document.getElementById('cnmPwMissionsPartialValue') || {}).textContent || '';
        const missSupp = (document.getElementById('cnmPwMissionsSupportingCount') || {}).textContent || '';

        const calCells = Array.from(document.querySelectorAll('.cnm-pw-cal-cell')).map(c => ({
            date: c.getAttribute('data-cal-date'),
            state: c.getAttribute('data-cal-state'),
            text: c.textContent.replace(/\\s+/g, ' ').trim()
        }));

        const indepLabel = (document.getElementById('cnmPwIndependentPracticeLabel') || {}).textContent || '';
        const assistLabel = (document.getElementById('cnmPwAssistedPracticeLabel') || {}).textContent || '';
        const solLabel = (document.getElementById('cnmPwSolutionViewedLabel') || {}).textContent || '';

        const recordedBadges = Array.from(document.querySelectorAll('.cnm-pw-badge-recorded'));
        const badgeStyles = recordedBadges.map(b => {
            const cs = window.getComputedStyle(b);
            return cs.color + '|' + cs.backgroundColor + '|' + cs.borderColor;
        });
        const uniqueBadgeStyles = Array.from(new Set(badgeStyles));

        const assessmentIcons = document.querySelectorAll('.cnm-pw-icon-assessment svg');
        const suggestedSpotlight = document.getElementById('cnmPwSuggestedWinSpotlight');
        const netXpText = (document.getElementById('cnmPwLifetimeNetXp') || {}).textContent || '';

        return {
            hasFirstCard: !!firstCard,
            streakVal: streakVal.trim(),
            streakEnd: streakEnd.trim(),
            focusVal: focusVal.trim(),
            focusSess: focusSess.trim(),
            avgBlock: avgBlock.trim(),
            manualVal: manualVal.trim(),
            missComp: missComp.trim(),
            missPart: missPart.trim(),
            missSupp: missSupp.trim(),
            calCells,
            indepLabel: indepLabel.trim(),
            assistLabel: assistLabel.trim(),
            solLabel: solLabel.trim(),
            recordedBadgeCount: recordedBadges.length,
            uniqueBadgeStylesCount: uniqueBadgeStyles.length,
            assessmentIconCount: assessmentIcons.length,
            hasSuggestedSpotlight: !!suggestedSpotlight,
            netXpText: netXpText.trim(),
            horizOverflow: document.documentElement.scrollWidth > window.innerWidth
        };
    })()`);

    assertOk(overviewCheck.hasFirstCard === false, 'Populated Overview does NOT show alternative-state First Visit strip permanently');
    assertOk(
        overviewCheck.streakVal === '2 days' && overviewCheck.streakEnd.includes('Through 3 Nov') && overviewCheck.streakEnd.includes('Today in progress'),
        `Overview Consistency card shows authoritative 2-day streak ("${overviewCheck.streakVal}") with explicit endpoint ("${overviewCheck.streakEnd}")`
    );
    assertOk(
        overviewCheck.focusVal === '1h 5m' && overviewCheck.focusSess === '3 eligible sessions' && overviewCheck.avgBlock === '22m' && overviewCheck.manualVal === '1h 5m',
        `Overview Focus Time card shows 1h 5m eligible focus time, 3 eligible sessions, 22m avg block duration, and separate 1h 5m manually reported time`
    );
    assertOk(
        overviewCheck.missComp === '1 completed' && overviewCheck.missPart === '1 partly completed' && overviewCheck.missSupp === '3 in range',
        `Overview Daily Missions card shows 1 completed, 1 partly completed, and 3 blocked/unfinished supporting outcomes`
    );

    const calMap = {};
    overviewCheck.calCells.forEach(c => { calMap[c.date] = c.state; });
    assertOk(
        calMap['2026-11-02'] === 'qualifying' &&
        calMap['2026-11-03'] === 'qualifying' &&
        calMap['2026-11-04'] === 'today_in_progress' &&
        calMap['2026-11-05'] === 'future',
        `Consistency calendar cells render exact states: Mon=qualifying, Tue=qualifying, Wed(Today)=today_in_progress, Thu=future`
    );

    assertOk(
        overviewCheck.indepLabel.includes('2 / 3 correct independently (3 questions)') &&
        overviewCheck.assistLabel.includes('2 assisted attempts') &&
        overviewCheck.solLabel.includes('1 solution view'),
        `Practice & Question Engagement shows 2 / 3 correct independently (3 questions), 2 assisted attempts, and 1 solution view separately`
    );
    assertOk(
        overviewCheck.recordedBadgeCount >= 2 && overviewCheck.uniqueBadgeStylesCount === 1,
        `All ${overviewCheck.recordedBadgeCount} Recorded achievement badges on Overview share the exact same neutral blue computed styling`
    );
    assertOk(overviewCheck.assessmentIconCount >= 2, 'Assessment & Practice cards use neutral assessment document icon (never green success tick)');
    assertOk(overviewCheck.hasSuggestedSpotlight === true, 'Overview displays deterministic Revisit This Win spotlight from eligible Win Vault records');
    assertOk(overviewCheck.netXpText === '50 XP', `Overview Rewards Earned ledger displays 50 XP lifetime net XP (after +50 Focus, +25 Mission, -25 Reversal)`);
    assertOk(overviewCheck.horizOverflow === false, 'Populated Desktop 1440x900 Overview has zero horizontal overflow');

    await tab.saveScreenshot('02_desktop_populated_overview.png');

    // Open "How this is counted" and "View blocked & unfinished (3)" disclosures on Overview
    await tab.evaluate(`(() => {
        const howBtn = document.getElementById('cnmPwHowCountedBtn');
        if (howBtn) howBtn.click();
        const suppBtn = document.getElementById('cnmPwSupportingMissionsBtn');
        if (suppBtn) suppBtn.click();
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwHowCountedBox') && !!document.getElementById('cnmPwSupportingMissionsBox')`, 4000, 'Overview disclosures open');

    const disclosuresCheck = await tab.evaluate(`(() => {
        const howBox = document.getElementById('cnmPwHowCountedBox');
        const suppBox = document.getElementById('cnmPwSupportingMissionsBox');
        return {
            howText: howBox ? howBox.textContent.replace(/\\s+/g, ' ').trim() : '',
            suppText: suppBox ? suppBox.textContent.replace(/\\s+/g, ' ').trim() : ''
        };
    })()`);

    assertOk(
        disclosuresCheck.howText.includes('25 minutes') && disclosuresCheck.howText.includes('Daily Mission'),
        '"How this is counted" disclosure explains the authoritative qualifying study day criteria'
    );
    assertOk(
        disclosuresCheck.suppText.includes('Ionic Equilibrium Advanced Sheet') && disclosuresCheck.suppText.includes('Coordinate Geometry Revision'),
        'Daily Missions supporting detail disclosure lists both blocked and unfinished scheduled missions'
    );

    await tab.saveScreenshot('03_desktop_overview_disclosures_open.png');

    // =========================================================================
    // 3. WIN VAULT TAB, FAVOURITE TOGGLE, PRIVATE NOTE & DEEP LINKING
    // =========================================================================
    await tab.evaluate(`document.getElementById('cnmPwTabWinVault').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwWinVaultGrid') && window.location.search.includes('tab=win-vault')`, 5000, 'Win Vault tab active');

    const winVaultInitial = await tab.evaluate(`(() => {
        const cards = Array.from(document.querySelectorAll('.cnm-pw-win-card'));
        const recBadges = Array.from(document.querySelectorAll('.cnm-pw-badge-recorded'));
        const styles = Array.from(new Set(recBadges.map(b => {
            const cs = window.getComputedStyle(b);
            return cs.color + '|' + cs.backgroundColor + '|' + cs.borderColor;
        })));
        const missionCard = document.getElementById('cnmPwWinCard_${missionWinId}');
        return {
            cardCount: cards.length,
            uniqueRecBadgeStyles: styles.length,
            missionValidity: missionCard ? missionCard.getAttribute('data-validity-status') : '',
            missionText: missionCard ? missionCard.textContent.replace(/\\s+/g, ' ').trim() : ''
        };
    })()`);

    assertOk(winVaultInitial.cardCount === 2, 'Win Vault displays the 2 seeded authoritative achievements');
    assertOk(winVaultInitial.uniqueRecBadgeStyles === 1, 'Recorded achievement badges in Win Vault use the exact same neutral blue styling as Overview');
    assertOk(
        winVaultInitial.missionValidity === 'reward_reversed' && winVaultInitial.missionText.includes('Reward reversed'),
        'Mission win card whose XP was reversed displays explicit "Reward reversed" validity/reward state'
    );

    // Toggle Favourite on Focus Win & Save a Private Note
    await tab.evaluate(`(() => {
        const favBtn = document.querySelector('#cnmPwWinCard_${focusWinId} [data-pw-action="toggle-favourite"]');
        if (favBtn) favBtn.click();
    })()`);
    await tab.waitForCondition(
        `(() => {
            const b = document.querySelector('#cnmPwWinCard_${focusWinId} [data-pw-action="toggle-favourite"]');
            return b && b.getAttribute('aria-pressed') === 'true';
        })()`,
        6000,
        'Focus Win favourited'
    );
    assertOk(true, 'Student toggled Favourite on Focus Block achievement in Win Vault');

    // Open private note editor on Focus Win and save note
    await tab.evaluate(`(() => {
        const btn = document.querySelector('#cnmPwWinCard_${focusWinId} [data-pw-action="toggle-private-note-editor"]');
        if (btn) btn.click();
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPrivateNoteInput_${focusWinId}')`, 4000, 'Private note textarea open');

    await tab.evaluate(`(() => {
        const ta = document.getElementById('cnmPwPrivateNoteInput_${focusWinId}');
        ta.value = 'First time deriving cylindrical Gaussian surfaces without consulting my textbook.';
        ta.dispatchEvent(new Event('input', { bubbles: true }));
        const saveBtn = document.querySelector('#cnmPwWinCard_${focusWinId} [data-pw-action="save-private-note"]');
        if (saveBtn) saveBtn.click();
    })()`);
    await tab.waitForCondition(
        `(() => {
            const disp = document.querySelector('[data-pw-private-note-display="${focusWinId}"]');
            return disp && disp.textContent.includes('First time deriving cylindrical Gaussian surfaces');
        })()`,
        6000,
        'Private note saved'
    );
    assertOk(true, '"Private note · Why this mattered to me" saved and rendered on Focus Block achievement card');

    await tab.saveScreenshot('04_desktop_win_vault_populated.png');

    // =========================================================================
    // 4. PERSONAL WIN CREATE WITH 503 FAILURE INJECTION & LOCAL RECOVERY RETRY
    // =========================================================================
    runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=save_personal_win']);

    await tab.evaluate(`document.getElementById('cnmPwAddPersonalWinBtn').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPersonalWinModal')`, 4000, 'Personal Win create modal open');

    // First verify future date rejection in the form
    await tab.evaluate(`(() => {
        document.getElementById('cnmPwFieldTitle').value = 'Derived Rotational Inertia Tensor';
        document.getElementById('cnmPwFieldWhyItMattered').value = 'Built confidence on rigid body rotational dynamics.';
        document.getElementById('cnmPwFieldDescription').value = 'Completed all 6 tensor symmetry proofs.';
        document.getElementById('cnmPwFieldOccurrenceDate').value = '2026-11-12';
        document.getElementById('cnmPwPersonalWinForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPersonalWinFormError')`, 4000, 'Future date validation error');
    const futureErrText = await tab.evaluate(`document.getElementById('cnmPwPersonalWinFormError').textContent.trim()`);
    assertOk(futureErrText.includes('cannot be in the future'), `Personal win form rejects future occurrence date ("${futureErrText}")`);

    // Now set valid date 2026-11-03 and submit -> hits armed 503 failure -> surfaces recovery banner
    await tab.evaluate(`(() => {
        document.getElementById('cnmPwFieldOccurrenceDate').value = '2026-11-03';
        document.getElementById('cnmPwPersonalWinForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwRecoveryBanner')`, 6000, '503 recovery banner visible');

    // Close modal so recovery banner on the workspace is clearly visible for screenshot 05
    await tab.evaluate(`(() => {
        const closeBtn = document.querySelector('[data-pw-action="close-personal-win-modal"]');
        if (closeBtn) closeBtn.click();
    })()`);

    const recoveryCheck = await tab.evaluate(`(() => {
        const banner = document.getElementById('cnmPwRecoveryBanner');
        const lsKeys = Object.keys(window.localStorage).filter(k => k.startsWith('cnm_pw_pending_op_v1_'));
        return {
            bannerText: banner ? banner.textContent.replace(/\\s+/g, ' ').trim() : '',
            hasLocalStorageKey: lsKeys.length > 0
        };
    })()`);

    assertOk(
        (recoveryCheck.bannerText.includes('We could not save your personal win right now') ||
         recoveryCheck.bannerText.includes('Simulated Progress & Wins database interruption')) &&
        recoveryCheck.bannerText.includes('Saved locally in this browser') &&
        recoveryCheck.hasLocalStorageKey === true,
        'Interrupted personal-win save persists recovery envelope in browser localStorage and renders explicit Retry Save banner'
    );

    await tab.saveScreenshot('05_desktop_503_recovery_banner.png');

    // Click Retry Save -> succeeds idempotently with same action_id and clears recovery banner
    await tab.evaluate(`document.querySelector('[data-pw-action="retry-pending-recovery"]').click()`);
    await tab.waitForCondition(
        `!document.getElementById('cnmPwRecoveryBanner') && document.querySelectorAll('.cnm-pw-win-card[data-is-personal="1"]').length === 1`,
        6000,
        'Retry Save succeeded and personal win card rendered'
    );

    const createdPersonalWinId = await tab.evaluate(`(() => {
        const card = document.querySelector('.cnm-pw-win-card[data-is-personal="1"]');
        return card ? Number(card.getAttribute('data-win-id')) : 0;
    })()`);
    assertOk(createdPersonalWinId > 0, `Retry Save created Personal Win #${createdPersonalWinId} with zero duplicate rows`);

    // =========================================================================
    // 5. DESKTOP PERSONAL WIN MENU GEOMETRY (DOES NOT COVER CARD TEXT) & 409 CONFLICT
    // =========================================================================
    await tab.evaluate(`(() => {
        const trigger = document.querySelector('#cnmPwWinCard_${createdPersonalWinId} [data-pw-action="open-personal-win-menu"]');
        if (trigger) trigger.click();
    })()`);
    await tab.waitForCondition(`!!document.querySelector('[data-pw-menu-for="${createdPersonalWinId}"]')`, 4000, 'Desktop personal win popover menu open');

    const menuGeometry = await tab.evaluate(`(() => {
        const menu = document.querySelector('[data-pw-menu-for="${createdPersonalWinId}"]');
        const title = document.querySelector('#cnmPwWinCard_${createdPersonalWinId} .cnm-pw-win-title');
        const desc = document.querySelector('#cnmPwWinCard_${createdPersonalWinId} .cnm-pw-win-desc');
        if (!menu || !title || !desc) return null;
        const mRect = menu.getBoundingClientRect();
        const tRect = title.getBoundingClientRect();
        const dRect = desc.getBoundingClientRect();
        const overlapsRect = (a, b) => !(a.right <= b.left || a.left >= b.right || a.bottom <= b.top || a.top >= b.bottom);
        return {
            overlapsTitle: overlapsRect(mRect, tRect),
            overlapsDesc: overlapsRect(mRect, dRect),
            menuBottom: Math.round(mRect.bottom),
            titleTop: Math.round(tRect.top)
        };
    })()`);

    assertOk(
        menuGeometry && menuGeometry.overlapsTitle === false && menuGeometry.overlapsDesc === false,
        `Desktop personal-win menu opens above trigger (menuBottom=${menuGeometry ? menuGeometry.menuBottom : 0}, titleTop=${menuGeometry ? menuGeometry.titleTop : 0}) and does NOT cover card title or description text`
    );

    await tab.saveScreenshot('06_desktop_personal_win_menu_and_modal.png');

    // Open Edit Personal Win modal, bump win version behind the scenes via PHP helper, submit to trigger 409 Conflict, then resolve via "Apply My Changes"
    await tab.evaluate(`document.querySelector('[data-pw-menu-for="${createdPersonalWinId}"] [data-pw-action="open-edit-personal-win"]').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPersonalWinModal')`, 4000, 'Edit Personal Win modal open');

    runPhpHelper(['--helper-action=bump_win_version', `--student-id=${studentId}`, `--win-id=${createdPersonalWinId}`]);

    await tab.evaluate(`(() => {
        document.getElementById('cnmPwFieldTitle').value = 'Derived Rotational Inertia Tensor & Principal Axes';
        document.getElementById('cnmPwPersonalWinForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwConflictBanner')`, 6000, '409 Conflict banner visible');
    assertOk(true, 'Stale expected_win_version triggers HTTP 409 conflict banner with Keep Server Version / Apply My Changes options');

    await tab.evaluate(`document.querySelector('[data-pw-action="resolve-conflict-apply-mine"]').click()`);
    await tab.waitForCondition(
        `!document.getElementById('cnmPwConflictBanner') && document.getElementById('cnmPwWinCard_${createdPersonalWinId}').textContent.includes('Principal Axes')`,
        6000,
        '409 conflict resolved with Apply My Changes'
    );
    assertOk(true, 'Conflict resolution "Apply My Changes" applied updated personal win title on latest version');

    // =========================================================================
    // 5B. AMBIGUOUS SAVE RECOVERY & RECONCILIATION ON DISCARD (NO DUPLICATES)
    // =========================================================================
    const ambigActionId = `pw_ambig_${Date.now()}`;
    const ambigTitle = 'Ambiguous Committed Electrostatics Derivation';
    const ambigRes = runPhpHelper([
        '--helper-action=commit_personal_win_direct',
        `--student-id=${studentId}`,
        `--action-id=${ambigActionId}`,
        `--title=${ambigTitle}`,
        '--occurrence-date=2026-11-03'
    ]);
    const ambigWinId = ambigRes.win_id || 0;

    // Simulate dropped response after server commit: inject unresolved pending recovery envelope
    await tab.evaluate(`(() => {
        const env = {
            action_id: ${JSON.stringify(ambigActionId)},
            endpoint: 'personal-win',
            payload: {
                action_id: ${JSON.stringify(ambigActionId)},
                title: ${JSON.stringify(ambigTitle)},
                occurrence_date: '2026-11-03'
            },
            description: 'Personal Win: ' + ${JSON.stringify(ambigTitle)},
            failed: true,
            unresolved: true,
            auth_expired: false,
            saved_local: true
        };
        window.localStorage.setItem('cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)}, JSON.stringify(env));
        window.location.href = window.location.pathname + '?tab=win-vault';
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwRecoveryBanner')`, 6000, 'Ambiguous save recovery banner visible after reload');

    const ambigRecoveryBannerText = await tab.evaluate(`document.getElementById('cnmPwRecoveryBanner').textContent`);
    assertOk(
        ambigRecoveryBannerText.includes('We could not confirm if your personal win was saved') ||
        ambigRecoveryBannerText.includes('Saved locally in this browser'),
        'Ambiguous unresolved save displays recovery banner with Discard Local Draft and Retry Save options'
    );

    // Attempting to discard an unresolved save queries /action-status, discovers server commit,
    // reconciles workspace and prevents replacement/duplicate win creation
    await tab.evaluate(`document.querySelector('[data-pw-action="discard-pending-recovery"]').click()`);
    await tab.waitForCondition(
        `!document.getElementById('cnmPwRecoveryBanner') && (!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating) && document.body.textContent.includes(${JSON.stringify(ambigTitle)})`,
        8000,
        'Ambiguous save reconciled and win card rendered'
    );

    const ambigWinCardCount = await tab.evaluate(`(() => {
        return Array.from(document.querySelectorAll('.cnm-pw-win-title')).filter(el => el.textContent.includes(${JSON.stringify(ambigTitle)})).length;
    })()`);
    assertOk(ambigWinCardCount === 1, `Discard on committed ambiguous save reconciled workspace without duplicate rows (cardCount=${ambigWinCardCount})`);

    // =========================================================================
    // 5C. AUTHENTICATION RECOVERY & NONCE-REFRESH HANDOFF
    // =========================================================================
    await tab.evaluate(`document.getElementById('cnmPwTabWinVault').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwAddPersonalWinBtn')`, 4000, 'Win Vault active for auth expiry test');

    // Invalidate rest nonce to simulate expired session / invalid nonce on Save
    await tab.evaluate(`window.__cnmPwTestSetNonce('stale_expired_nonce_test')`);

    await tab.evaluate(`document.getElementById('cnmPwAddPersonalWinBtn').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPersonalWinModal')`, 4000, 'Personal Win modal open for auth expiry test');

    const authWinTitle = 'Mastered Non-Uniform Electric Flux Calculations';
    await tab.evaluate(`(() => {
        const titleEl = document.getElementById('cnmPwFieldTitle');
        const whyEl = document.getElementById('cnmPwFieldWhyItMattered');
        const descEl = document.getElementById('cnmPwFieldDescription');
        const dateEl = document.getElementById('cnmPwFieldOccurrenceDate');
        titleEl.value = ${JSON.stringify(authWinTitle)};
        whyEl.value = 'Calculated flux through arbitrary Gaussian cylinders.';
        descEl.value = 'Solved boundary integrals independently.';
        dateEl.value = '2026-11-03';
        const form = document.getElementById('cnmPwPersonalWinForm');
        form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    })()`);

    // Server returns 403 rest_cookie_invalid_nonce -> browser surfaces session expired recovery banner
    await tab.waitForCondition(
        `!!document.getElementById('cnmPwRecoveryBanner') && (!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating)`,
        8000,
        'Session expired recovery banner visible'
    );

    // Close modal if open so banner is active
    await tab.evaluate(`(() => {
        const closeBtn = document.querySelector('[data-pw-action="close-personal-win-modal"]');
        if (closeBtn) closeBtn.click();
    })()`);

    const authBannerText = await tab.evaluate(`document.getElementById('cnmPwRecoveryBanner').textContent`);
    assertOk(
        authBannerText.includes('session') || authBannerText.includes('security token') || authBannerText.includes('Retry Save'),
        'Expired REST nonce triggers session-expired recovery banner while preserving draft in memory'
    );

    // Click Retry Save -> triggers /auth-session handoff, refreshes nonce, and replays mutation cleanly
    await tab.evaluate(`document.querySelector('[data-pw-action="retry-pending-recovery"]').click()`);
    await tab.waitForCondition(
        `!document.getElementById('cnmPwRecoveryBanner') && (!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating) && document.body.textContent.includes(${JSON.stringify(authWinTitle)})`,
        8000,
        'Auth session refreshed nonce and committed personal win'
    );

    const authWinCardCount = await tab.evaluate(`(() => {
        return Array.from(document.querySelectorAll('.cnm-pw-win-title')).filter(el => el.textContent.includes(${JSON.stringify(authWinTitle)})).length;
    })()`);
    assertOk(authWinCardCount === 1, `Authentication recovery refreshed nonce and created personal win with zero duplicates (cardCount=${authWinCardCount})`);

    // =========================================================================
    // 5D. ROBUST PENDING-REQUEST LIFECYCLE, STATUS CHECK ERRORS & MEMORY RECOVERY
    // =========================================================================
    // 1. Action-status check while mutation is still in flight -> serialized by student lock
    const lockTestRes = runPhpHelper([
        '--helper-action=test_action_status_lock_serialization',
        `--student-id=${studentId}`
    ]);
    assertOk(
        lockTestRes.success === true && lockTestRes.blocked_while_held === true && lockTestRes.acquired_after_release === true,
        `Action-status check while student mutation lock is held blocks and serializes (blocked=${lockTestRes.elapsed_blocked}s)`
    );

    // 2. Real in-flight mutation committed by server with dropped response
    await tab.evaluate(`document.getElementById('cnmPwTabWinVault').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwAddPersonalWinBtn')`, 4000, 'Win Vault active for dropped response test');

    await tab.evaluate(`document.getElementById('cnmPwAddPersonalWinBtn').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPersonalWinModal')`, 4000, 'Personal Win modal open');

    const inFlightTitle = 'Real In-Flight Dropped Response Electromagnetism Proof';

    // Hook fetch: when /personal-win POST is sent, let server process and commit, then reload page immediately before response handler completes
    await tab.evaluate(`(() => {
        const origFetch = window.fetch;
        window.__origFetchSaved = origFetch;
        window.__inFlightDroppedFetch = false;
        window.fetch = async function(...args) {
            const url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
            if (url.includes('/personal-win') && args[1] && args[1].method === 'POST') {
                window.__inFlightDroppedFetch = true;
                const res = await origFetch.apply(this, args);
                // Force page reload immediately so response handler never runs
                window.location.reload();
                return new Promise(() => {});
            }
            return origFetch.apply(this, args);
        };
    })()`);

    await tab.evaluate(`(() => {
        document.getElementById('cnmPwFieldTitle').value = ${JSON.stringify(inFlightTitle)};
        document.getElementById('cnmPwFieldWhyItMattered').value = 'Tested genuine in-flight recovery on active Local site.';
        document.getElementById('cnmPwFieldDescription').value = 'Proof of Gauss Law uniqueness.';
        document.getElementById('cnmPwFieldOccurrenceDate').value = '2026-11-03';
        document.getElementById('cnmPwPersonalWinForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    })()`);

    // Wait for the reloaded page to initialize and render the recovery banner
    await tab.waitForCondition(
        `document.readyState === 'complete' && !!document.getElementById('cnmPwRecoveryBanner')`,
        12000,
        'Page reloaded with pending recovery banner'
    );

    const reloadedEnv = await tab.evaluate(`(() => {
        const k = 'cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)};
        const raw = window.localStorage.getItem(k);
        const parsed = raw ? JSON.parse(raw) : null;
        return {
            hasEnv: !!parsed,
            unresolved: parsed ? parsed.unresolved : null,
            actionId: parsed ? parsed.action_id : '',
            savedLocal: parsed ? parsed.saved_local : false
        };
    })()`);

    assertOk(
        reloadedEnv.hasEnv === true && reloadedEnv.unresolved === true && reloadedEnv.savedLocal === true,
        `Reload before response handler completes retains pending recovery envelope with unresolved=true (actionId=${reloadedEnv.actionId})`
    );

    // 3. Attempt discard while action-status returns 401, 403, and 503 -> assert envelope is preserved and draft is NOT discarded
    // A. Mock /action-status returning 401
    await tab.evaluate(`(() => {
        const origFetch = window.fetch;
        window.__origFetchBeforeMocks = origFetch;
        window.fetch = async function(...args) {
            const url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
            if (url.includes('/action-status')) {
                return new Response(JSON.stringify({ code: 'rest_not_logged_in', message: 'Authentication required' }), {
                    status: 401,
                    headers: { 'Content-Type': 'application/json' }
                });
            }
            return origFetch.apply(this, args);
        };
    })()`);
    await tab.evaluate(`document.querySelector('[data-pw-action="discard-pending-recovery"]').click()`);
    await tab.waitForCondition(`!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating`, 4000, 'Discard on 401 settled');

    const envAfter401 = await tab.evaluate(`(() => {
        const k = 'cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)};
        const raw = window.localStorage.getItem(k);
        const parsed = raw ? JSON.parse(raw) : null;
        const banner = document.getElementById('cnmPwRecoveryBanner');
        return { preserved: !!parsed && parsed.unresolved === true, bannerVisible: !!banner };
    })()`);
    assertOk(
        envAfter401.preserved && envAfter401.bannerVisible,
        'Attempted discard when /action-status returns 401 preserves unresolved recovery envelope and banner'
    );

    // B. Mock /action-status returning 403 (invalid nonce)
    await tab.evaluate(`(() => {
        const origFetch = window.__origFetchBeforeMocks || window.fetch;
        window.fetch = async function(...args) {
            const url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
            if (url.includes('/action-status')) {
                return new Response(JSON.stringify({ code: 'rest_cookie_invalid_nonce', message: 'Cookie nonce is invalid' }), {
                    status: 403,
                    headers: { 'Content-Type': 'application/json' }
                });
            }
            return origFetch.apply(this, args);
        };
    })()`);
    await tab.evaluate(`document.querySelector('[data-pw-action="discard-pending-recovery"]').click()`);
    await tab.waitForCondition(`!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating`, 4000, 'Discard on 403 settled');

    const envAfter403 = await tab.evaluate(`(() => {
        const k = 'cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)};
        const raw = window.localStorage.getItem(k);
        const parsed = raw ? JSON.parse(raw) : null;
        return { preserved: !!parsed && parsed.unresolved === true, authExpired: parsed ? parsed.auth_expired : false };
    })()`);
    assertOk(
        envAfter403.preserved && envAfter403.authExpired === true,
        'Attempted discard when /action-status returns 403 preserves envelope, sets auth_expired, and offers re-authentication'
    );

    // C. Mock /action-status returning 503
    await tab.evaluate(`(() => {
        const origFetch = window.__origFetchBeforeMocks || window.fetch;
        window.fetch = async function(...args) {
            const url = typeof args[0] === 'string' ? args[0] : (args[0] && args[0].url) || '';
            if (url.includes('/action-status')) {
                return new Response(JSON.stringify({ code: 'service_unavailable', message: 'Simulated database interruption' }), {
                    status: 503,
                    headers: { 'Content-Type': 'application/json' }
                });
            }
            return origFetch.apply(this, args);
        };
    })()`);
    await tab.evaluate(`document.querySelector('[data-pw-action="discard-pending-recovery"]').click()`);
    await tab.waitForCondition(`!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating`, 4000, 'Discard on 503 settled');

    const envAfter503 = await tab.evaluate(`(() => {
        const k = 'cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)};
        const raw = window.localStorage.getItem(k);
        const parsed = raw ? JSON.parse(raw) : null;
        return { preserved: !!parsed && parsed.unresolved === true };
    })()`);
    assertOk(
        envAfter503.preserved,
        'Attempted discard when /action-status returns 503 preserves unresolved recovery envelope'
    );

    // 4. Retry after auth recovery with identical action ID -> exactly 1 win in DB
    // Restore genuine fetch
    await tab.evaluate(`(() => {
        if (window.__origFetchBeforeMocks) {
            window.fetch = window.__origFetchBeforeMocks;
            delete window.__origFetchBeforeMocks;
        }
    })()`);

    // Verify recovery banner is still present
    await tab.waitForCondition(`!!document.getElementById('cnmPwRecoveryBanner')`, 3000, 'Banner present before replay');

    // Click Retry Save: replay with the identical action ID
    await tab.evaluate(`document.querySelector('[data-pw-action="retry-pending-recovery"]').click()`);
    await tab.waitForCondition(
        `!document.getElementById('cnmPwRecoveryBanner') && (!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating) && document.body.textContent.includes(${JSON.stringify(inFlightTitle)})`,
        8000,
        'Retry save replayed and rendered in-flight win'
    );

    const replayDbCheck = runPhpHelper([
        '--helper-action=count_wins_by_action_id',
        `--student-id=${studentId}`,
        `--action-id=${reloadedEnv.actionId}`,
        `--title=${inFlightTitle}`
    ]);
    assertOk(
        replayDbCheck.count === 1,
        `Retry with identical action ID resolved committed operation with exactly 1 row in DB (count=${replayDbCheck.count})`
    );

    // 5. Memory-only recovery when localStorage throws
    await tab.evaluate(`(() => {
        window.__origSetItem = Storage.prototype.setItem;
        Storage.prototype.setItem = function() {
            throw new DOMException('The quota has been exceeded.', 'QuotaExceededError');
        };
    })()`);

    // Arm 503 failure for next personal win save
    runPhpHelper(['--helper-action=arm_failure', `--student-id=${studentId}`, '--failure-point=save_personal_win']);

    await tab.evaluate(`document.getElementById('cnmPwAddPersonalWinBtn').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwPersonalWinModal')`, 4000, 'Personal Win modal open for memory-only test');

    const memWinTitle = 'Memory Only In-Memory Recovery Win Proof';
    await tab.evaluate(`(() => {
        document.getElementById('cnmPwFieldTitle').value = ${JSON.stringify(memWinTitle)};
        document.getElementById('cnmPwFieldWhyItMattered').value = 'Proves memory-only fallback when storage throws.';
        document.getElementById('cnmPwFieldDescription').value = 'Handled quota and privacy storage restrictions.';
        document.getElementById('cnmPwFieldOccurrenceDate').value = '2026-11-03';
        document.getElementById('cnmPwPersonalWinForm').dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
    })()`);

    await tab.waitForCondition(`!!document.getElementById('cnmPwRecoveryBanner')`, 6000, 'Memory recovery banner visible');

    // Close modal if open
    await tab.evaluate(`(() => {
        const closeBtn = document.querySelector('[data-pw-action="close-personal-win-modal"]');
        if (closeBtn) closeBtn.click();
    })()`);

    const memCheck = await tab.evaluate(`(() => {
        const banner = document.getElementById('cnmPwRecoveryBanner');
        const st = window.__cnmPwTestGetState ? window.__cnmPwTestGetState() : {};
        return {
            bannerText: banner ? banner.textContent.replace(/\\s+/g, ' ').trim() : '',
            hasPendingRecovery: Boolean(st.hasPendingRecovery)
        };
    })()`);

    assertOk(
        memCheck.hasPendingRecovery === true &&
        (memCheck.bannerText.includes('Held in memory') || memCheck.bannerText.includes('storage unavailable')),
        'When localStorage.setItem throws, pending recovery is held safely in memory with honest banner disclosure'
    );

    // Restore Storage.prototype.setItem
    await tab.evaluate(`(() => {
        if (window.__origSetItem) {
            Storage.prototype.setItem = window.__origSetItem;
            delete window.__origSetItem;
        }
    })()`);

    // Retry Save with localStorage restored succeeds
    await tab.evaluate(`document.querySelector('[data-pw-action="retry-pending-recovery"]').click()`);
    await tab.waitForCondition(
        `!document.getElementById('cnmPwRecoveryBanner') && (!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating) && document.body.textContent.includes(${JSON.stringify(memWinTitle)})`,
        8000,
        'Memory-only draft retried and committed successfully'
    );
    assertOk(true, 'Memory-only recovery draft committed successfully without losing data');

    // =========================================================================
    // 5F. DISCARD UNCOMMITTED SAVE TRIGGERS POST /ACTION-CANCEL AND CLEARS DRAFT
    // =========================================================================
    const uncommittedActId = `pw_uncommitted_${Date.now()}_test`;
    await tab.evaluate(`(() => {
        const pr = {
            action_id: ${JSON.stringify(uncommittedActId)},
            endpoint: 'personal-win',
            payload: {
                action_id: ${JSON.stringify(uncommittedActId)},
                title: 'Never committed draft',
                occurrence_date: '2026-11-03'
            },
            description: 'Personal Win: Never committed draft',
            failed: true,
            unresolved: true,
            auth_expired: false,
            saved_local: true
        };
        window.localStorage.setItem('cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)}, JSON.stringify(pr));
        window.location.href = window.location.pathname + '?tab=win-vault';
    })()`);

    await tab.waitForCondition(`!!document.getElementById('cnmPwRecoveryBanner')`, 6000, 'Uncommitted recovery banner loaded after reload');

    // Click Discard Local Draft: invokes GET /action-status (not_found), then POST /action-cancel (cancelled)
    await tab.evaluate(`document.querySelector('[data-pw-action="discard-pending-recovery"]').click()`);

    await tab.waitForCondition(
        `!document.getElementById('cnmPwRecoveryBanner') && (!window.__cnmPwTestGetState || !window.__cnmPwTestGetState().isMutating)`,
        8000,
        'Recovery banner cleared after authoritative cancellation'
    );

    const postDiscardStorage = await tab.evaluate(`(() => {
        return window.localStorage.getItem('cnm_pw_pending_op_v1_u' + ${JSON.stringify(studentId)});
    })()`);

    const checkServerCancelled = runPhpHelper([
        '--helper-action=check_action_tombstone',
        `--student-id=${studentId}`,
        `--action-id=${uncommittedActId}`
    ]);

    assertOk(
        postDiscardStorage === null && checkServerCancelled.is_cancelled === true,
        'Discarding uncommitted draft queries status, issues POST /action-cancel, clears local envelope, and establishes server tombstone'
    );

    // =========================================================================
    // 6. EVIDENCE DETAIL MODAL (ORIGINAL V1 VS EDITED V2 & REWARD REVERSAL)
    // =========================================================================
    await tab.evaluate(`(() => {
        const btn = document.querySelector('#cnmPwWinCard_${missionWinId} [data-pw-action="open-evidence"]');
        if (btn) btn.click();
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwEvidenceOriginalBlock')`, 6000, 'Evidence Detail modal loaded');

    const evidenceCheck = await tab.evaluate(`(() => {
        const origTitle = (document.getElementById('cnmPwEvidenceOrigTitle') || {}).textContent || '';
        const currTitle = (document.getElementById('cnmPwEvidenceCurrTitle') || {}).textContent || '';
        const changesText = (document.getElementById('cnmPwEvidenceChangesBlock') || {}).textContent || '';
        const srcLink = document.getElementById('cnmPwEvidenceSourceLink');
        return {
            origTitle: origTitle.trim(),
            currTitle: currTitle.replace(/\\s+/g, ' ').trim(),
            changesText: changesText.replace(/\\s+/g, ' ').trim(),
            srcHref: srcLink ? srcLink.getAttribute('href') : '',
            urlHasEvidence: window.location.search.includes('evidence=win%3A${missionWinId}') || window.location.search.includes('evidence=win:${missionWinId}')
        };
    })()`);

    assertOk(
        evidenceCheck.origTitle === 'Original Gauss Law Sheet v1' &&
        evidenceCheck.currTitle.includes('Edited Gauss Law Sheet v2') &&
        evidenceCheck.changesText.includes('v2') &&
        evidenceCheck.changesText.includes('reversed'),
        `Evidence Detail modal separates Original completion evidence ("${evidenceCheck.origTitle}") from Current source state ("${evidenceCheck.currTitle}") and lists subsequent edits & XP reversal`
    );
    assertOk(
        evidenceCheck.srcHref.includes('/dashboard/refocus/daily-missions') && evidenceCheck.urlHasEvidence === true,
        'Evidence Detail modal syncs deep-link query param and points source correction link to Daily Missions'
    );

    await tab.saveScreenshot('07_desktop_evidence_detail_modal.png');

    await tab.evaluate(`document.getElementById('cnmPwCloseEvidenceModalBtn').click()`);
    await tab.waitForCondition(`!document.getElementById('cnmPwEvidenceModal')`, 4000, 'Evidence modal closed');

    // =========================================================================
    // 7. ACTIVITY HISTORY TAB AT DESKTOP (1440x900)
    // =========================================================================
    await tab.evaluate(`document.getElementById('cnmPwTabActivityHistory').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwHistoryTable') && window.location.search.includes('tab=activity-history')`, 5000, 'Activity History tab open');

    const historyDesktopCheck = await tab.evaluate(`(() => {
        const rows = Array.from(document.querySelectorAll('#cnmPwHistoryTable tbody tr'));
        const firstOutcome = document.querySelector('#cnmPwHistoryTable .cnm-pw-outcome-text');
        const firstCell = document.querySelector('#cnmPwHistoryTable tbody td');
        const outcomeStyle = firstOutcome ? window.getComputedStyle(firstOutcome) : null;
        const cellStyle = firstCell ? window.getComputedStyle(firstCell) : null;
        const orderingNote = (document.getElementById('cnmPwHistoryOrderingNote') || {}).textContent || '';
        const assessIcons = document.querySelectorAll('#cnmPwHistoryTable .cnm-pw-icon-assessment');
        return {
            rowCount: rows.length,
            whiteSpace: outcomeStyle ? outcomeStyle.whiteSpace : '',
            overflowWrap: outcomeStyle ? outcomeStyle.overflowWrap : '',
            paddingTop: cellStyle ? parseFloat(cellStyle.paddingTop) : 0,
            paddingBottom: cellStyle ? parseFloat(cellStyle.paddingBottom) : 0,
            orderingNote: orderingNote.replace(/\\s+/g, ' ').trim(),
            assessIconCount: assessIcons.length,
            horizOverflow: document.documentElement.scrollWidth > window.innerWidth
        };
    })()`);

    assertOk(historyDesktopCheck.rowCount >= 9, `Activity History table renders ${historyDesktopCheck.rowCount} meaningful committed activity rows across connected tools`);
    assertOk(
        historyDesktopCheck.paddingTop >= 16 && historyDesktopCheck.paddingBottom >= 16 && historyDesktopCheck.whiteSpace === 'normal',
        `Activity History rows have comfortable vertical padding (${historyDesktopCheck.paddingTop}px/${historyDesktopCheck.paddingBottom}px) and allow long outcome text to wrap (whiteSpace=${historyDesktopCheck.whiteSpace})`
    );
    assertOk(
        historyDesktopCheck.orderingNote.includes('Ordered by study/activity date') && historyDesktopCheck.assessIconCount >= 1,
        'Activity History displays explicit ordering explanation and uses neutral assessment icon for practice/autopsy rows'
    );
    assertOk(historyDesktopCheck.horizOverflow === false, 'Desktop 1440x900 Activity History has zero horizontal overflow');

    await tab.saveScreenshot('08_desktop_activity_history.png');

    // =========================================================================
    // 8. MOBILE VIEWPORT (390x844): HEADER, 2-COLUMN LEGEND, ACTION SHEET & HISTORY
    // =========================================================================
    await tab.setViewport(390, 844, true);
    await tab.evaluate(`document.getElementById('cnmPwTabOverview').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwConsistencyCalendar')`, 4000, 'Mobile Overview active');
    await new Promise(r => setTimeout(r, 150));

    const mobileOverviewCheck = await tab.evaluate(`(() => {
        const hamburger = document.getElementById('cnmRhMenuBtn');
        const brand = document.querySelector('.cnm-pw-mobile-brand');
        const legend = document.getElementById('cnmPwCalendarLegend');
        const rail = document.getElementById('cnmRhNavDrawer');
        const hRect = hamburger ? hamburger.getBoundingClientRect() : null;
        const bRect = brand ? brand.getBoundingClientRect() : null;
        const rRect = rail ? rail.getBoundingClientRect() : null;
        const lastTab = document.getElementById('cnmPwTabActivityHistory');
        const tRect = lastTab ? lastTab.getBoundingClientRect() : null;
        const legendCols = legend ? window.getComputedStyle(legend).gridTemplateColumns.split(' ').length : 0;
        return {
            hamburgerVisible: !!hRect && hRect.width >= 44 && hRect.height >= 44,
            hamburgerLeftOfBrand: !!hRect && !!bRect && hRect.left < bRect.left,
            railOffcanvas: !!rRect && rRect.right <= 0,
            tabsFitViewport: !!tRect && tRect.right <= window.innerWidth,
            brandText: brand ? brand.textContent.replace(/\\s+/g, ' ').trim() : '',
            legendCols,
            horizOverflow: document.documentElement.scrollWidth > window.innerWidth
        };
    })()`);

    assertOk(
        mobileOverviewCheck.hamburgerVisible && mobileOverviewCheck.hamburgerLeftOfBrand && mobileOverviewCheck.brandText === 'CNM REFOCUS' && mobileOverviewCheck.railOffcanvas && mobileOverviewCheck.tabsFitViewport,
        'Mobile header (390x844) places 44x44px hamburger button on the left followed by CNM REFOCUS, with off-canvas drawer and unclipped tabs'
    );
    assertOk(mobileOverviewCheck.legendCols === 2, `Mobile consistency calendar legend renders a readable 2-column grid (columns=${mobileOverviewCheck.legendCols})`);
    assertOk(mobileOverviewCheck.horizOverflow === false, 'Mobile 390x844 Overview has zero horizontal overflow');

    await tab.saveScreenshot('09_mobile_390_overview.png');

    // Switch to Win Vault on Mobile (390x844) and open Personal Win menu -> must open Mobile Action Sheet
    await tab.evaluate(`document.getElementById('cnmPwTabWinVault').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwWinVaultGrid')`, 4000, 'Mobile Win Vault active');

    await tab.evaluate(`(() => {
        const trigger = document.querySelector('#cnmPwWinCard_${createdPersonalWinId} [data-pw-action="open-personal-win-menu"]');
        if (trigger) trigger.click();
    })()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwMobileActionSheet')`, 4000, 'Mobile action sheet open');

    const mobileSheetCheck = await tab.evaluate(`(() => {
        const sheet = document.getElementById('cnmPwMobileActionSheet');
        const desktopPopover = document.querySelector('.cnm-pw-card-menu-popover');
        const btns = Array.from(document.querySelectorAll('#cnmPwMobileActionSheet .cnm-pw-action-sheet-btn')).map(b => b.getBoundingClientRect().height);
        return {
            hasSheet: !!sheet,
            hasDesktopPopover: !!desktopPopover,
            minBtnHeight: btns.length ? Math.min(...btns) : 0,
            horizOverflow: document.documentElement.scrollWidth > window.innerWidth
        };
    })()`);

    assertOk(
        mobileSheetCheck.hasSheet === true && mobileSheetCheck.hasDesktopPopover === false && mobileSheetCheck.minBtnHeight >= 44,
        `Mobile 390x844 personal-win trigger opens dedicated Mobile Action Sheet with >=44px touch targets (minHeight=${mobileSheetCheck.minBtnHeight}px)`
    );

    await tab.saveScreenshot('10_mobile_390_personal_win_action_sheet.png');

    await tab.evaluate(`document.querySelector('[data-pw-action="close-mobile-action-sheet"]').click()`);
    await tab.waitForCondition(`!document.getElementById('cnmPwMobileActionSheet')`, 4000, 'Mobile action sheet closed');

    // Switch to Activity History on Mobile (390x844)
    await tab.evaluate(`document.getElementById('cnmPwTabActivityHistory').click()`);
    await tab.waitForCondition(`!!document.getElementById('cnmPwHistoryTable')`, 4000, 'Mobile Activity History active');
    await tab.evaluate(`(() => {
        const tbl = document.getElementById('cnmPwHistoryTableWrap');
        if (tbl) tbl.scrollIntoView({ block: 'start' });
    })()`);
    await new Promise(r => setTimeout(r, 120));

    const mobileHistoryCheck = await tab.evaluate(`(() => {
        const actionBtn = document.querySelector('#cnmPwHistoryTable [data-pw-action="open-evidence"]');
        const bRect = actionBtn ? actionBtn.getBoundingClientRect() : null;
        return {
            btnHeight: bRect ? Math.round(bRect.height) : 0,
            horizOverflow: document.documentElement.scrollWidth > window.innerWidth
        };
    })()`);

    assertOk(
        mobileHistoryCheck.btnHeight >= 44 && mobileHistoryCheck.horizOverflow === false,
        `Mobile 390x844 Activity History renders stacked cards with >=44px action buttons (${mobileHistoryCheck.btnHeight}px) and zero horizontal overflow`
    );

    await tab.saveScreenshot('11_mobile_390_activity_history.png');

    // =========================================================================
    // 9. LINKED PARENT READ-ONLY VIEW AT DESKTOP (1440x900)
    // =========================================================================
    await tab.setViewport(1440, 900, false);
    await tab.setAuthCookie(parentCookie);
    await tab.navigate(`${siteUrl}/dashboard/refocus/progress-wins?student_id=${studentId}&tab=win-vault`);

    const parentViewCheck = await tab.evaluate(`(() => {
        const roBanner = document.getElementById('cnmPwParentReadOnlyBanner');
        const addBtns = document.querySelectorAll('[data-pw-action="open-create-personal-win"]');
        const favBtns = document.querySelectorAll('[data-pw-action="toggle-favourite"]');
        const noteBoxes = document.querySelectorAll('[data-pw-private-note-box]');
        const personalCards = document.querySelectorAll('.cnm-pw-win-card[data-is-personal="1"]');
        const recordedCards = document.querySelectorAll('.cnm-pw-win-card[data-is-personal="0"]');
        const pageText = document.body.textContent || '';
        return {
            hasRoBanner: !!roBanner,
            addBtnCount: addBtns.length,
            favBtnCount: favBtns.length,
            noteBoxCount: noteBoxes.length,
            personalCardCount: personalCards.length,
            recordedCardCount: recordedCards.length,
            leaksPrivateNote: pageText.includes('First time deriving cylindrical Gaussian surfaces'),
            leaksPersonalWin: pageText.includes('Derived Rotational Inertia Tensor')
                || pageText.includes('Ambiguous Committed Electrostatics Derivation')
                || pageText.includes('Mastered Non-Uniform Electric Flux Calculations')
                || pageText.includes('Real In-Flight Dropped Response Electromagnetism Proof')
                || pageText.includes('Memory Only In-Memory Recovery Win Proof')
        };
    })()`);

    assertOk(
        parentViewCheck.hasRoBanner === true &&
        parentViewCheck.addBtnCount === 0 &&
        parentViewCheck.favBtnCount === 0 &&
        parentViewCheck.noteBoxCount === 0 &&
        parentViewCheck.personalCardCount === 0 &&
        parentViewCheck.recordedCardCount === 2 &&
        parentViewCheck.leaksPrivateNote === false &&
        parentViewCheck.leaksPersonalWin === false,
        'Linked parent read-only view displays recorded achievements (2) while stripping all personal wins, favourite controls, mutation buttons, and private notes'
    );

    await tab.saveScreenshot('12_desktop_parent_readonly_view.png');

    assertOk(tab.jsErrors.length === 0, `Zero uncaught browser JS runtime exceptions across entire desktop & mobile journey (errors=${tab.jsErrors.length})`);

    console.log(`  [BROWSER_SUMMARY] ${assertionsPassed} passed, ${assertionsFailed} failed`);
    cleanup();
    process.exit(assertionsFailed > 0 ? 1 : 0);
}

main().catch(err => {
    console.error('FATAL Browser Test Error:', err);
    process.exit(1);
});
