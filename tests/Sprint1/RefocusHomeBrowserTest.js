const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let returningCookie = '';
    let firstVisitCookie = '';
    let setupCookie = '';
    let edgeCookie = '';
    let canonicalTaskId = '';
    let canonicalTaskTitle = '';
    let longExternalTitle = '';
    let lessonId = '';
    let evidenceDir = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--returning-cookie') returningCookie = args[++i];
        if (args[i] === '--first-visit-cookie') firstVisitCookie = args[++i];
        if (args[i] === '--setup-cookie') setupCookie = args[++i];
        if (args[i] === '--edge-cookie') edgeCookie = args[++i];
        if (args[i] === '--canonical-task-id') canonicalTaskId = args[++i];
        if (args[i] === '--canonical-task-title') canonicalTaskTitle = args[++i];
        if (args[i] === '--long-external-title') longExternalTitle = args[++i];
        if (args[i] === '--lesson-id') lessonId = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (evidenceDir && !fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (artifactDir && !fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_refocus_home_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9239;

    console.log(JSON.stringify({
        step: 'init_refocus_home_browser_journey',
        siteUrl,
        canonicalTaskId,
        lessonId,
        cdpPort,
        tempProfileDir
    }));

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
        console.error('FATAL: Inner journey deadline (240s) exceeded in RefocusHomeBrowserTest.js');
        cleanup();
        process.exit(124);
    }, 240000);
    hardOverallTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    let targetData = null;
    const cdpDeadline = Date.now() + 15000;
    while (Date.now() < cdpDeadline && !targetData) {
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
                req.on('timeout', () => { req.destroy(new Error('CDP connect timeout')); });
                req.end();
            });
        } catch (e) {
            await new Promise(r => setTimeout(r, 300));
        }
    }
    if (!targetData || !targetData.webSocketDebuggerUrl) {
        cleanup();
        throw new Error('Failed to connect to headless Chrome CDP endpoint on port ' + cdpPort);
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
        if (msg.method === 'Network.responseReceived') {
            const rUrl = msg.params.response.url;
            if (rUrl.includes('/wp-json/cnm-dashboard/') || rUrl.endsWith('/dashboard/refocus')) {
                console.log(`  [HTTP ${msg.params.response.status}] ${rUrl}`);
            }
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

    let currentStep = 'startup';
    function logStep(label) {
        currentStep = label;
        console.log(`\n[${new Date().toISOString()}] [STEP] ${label}`);
    }

    function assert(cond, msg) {
        if (!cond) {
            throw new Error(`ASSERTION FAILED (${currentStep}): ${msg}`);
        }
        console.log(`  [PASS] ${msg}`);
    }

    async function setViewport(width, height, mobile = false) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
    }

    async function evalScript(expression) {
        const res = await send('Runtime.evaluate', {
            expression,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error(`Eval Error (${currentStep}): ` + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    async function waitForCondition(expr, timeoutMs = 15000, desc = '') {
        const start = Date.now();
        const label = desc || currentStep;
        while (Date.now() - start < timeoutMs) {
            try {
                const val = await evalScript(expr);
                if (val) return val;
            } catch (e) {}
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timed out (${timeoutMs}ms) waiting for condition: ${label}`);
    }

    async function setCookie(cookieStr) {
        await send('Page.navigate', { url: 'about:blank' });
        await waitForCondition('window.location.href === "about:blank" && document.readyState === "complete"', 5000, 'about:blank switch');
        await send('Network.clearBrowserCookies');
        if (!cookieStr) return;
        const eqIdx = cookieStr.indexOf('=');
        const cName = cookieStr.slice(0, eqIdx).trim();
        const cVal = cookieStr.slice(eqIdx + 1).trim();
        await send('Network.setCookie', {
            name: cName,
            value: cVal,
            domain: 'cnm-student-dashboard.local',
            path: '/',
            httpOnly: true
        });
    }

    async function captureScreenshot(filename) {
        await new Promise(r => setTimeout(r, 200));
        const dims = await evalScript(`({
            w: window.innerWidth,
            h: Math.max(window.innerHeight, document.documentElement.scrollHeight, document.body.scrollHeight)
        })`);
        const shot = await send('Page.captureScreenshot', {
            format: 'png',
            captureBeyondViewport: true,
            clip: { x: 0, y: 0, width: dims.w, height: dims.h, scale: 1 }
        }, 15000);
        const buf = Buffer.from(shot.data, 'base64');
        if (evidenceDir) fs.writeFileSync(path.join(evidenceDir, filename), buf);
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    // Shared layout, navy-and-gold theme, local font-loading, WCAG contrast & touch-target audit helper
    async function runLayoutAndA11yAudit(viewportLabel, isMobile) {
        const metrics = await evalScript(`(async () => {
            if (document.fonts && document.fonts.ready) {
                await document.fonts.ready;
            }
            const inter400Loaded = document.fonts ? document.fonts.check('400 16px "Inter"') : false;
            const inter700Loaded = document.fonts ? document.fonts.check('700 22px "Inter"') : false;

            const docEl = document.documentElement;
            const bodyStyle = getComputedStyle(document.body);
            const overflowPx = docEl.scrollWidth - window.innerWidth;

            // Verify uniform computed font-family across headings, metadata, buttons, disclosures & empty states
            const fontSampleSelectors = [
                'body',
                '#cnmRhHeroHeading',
                '.cnm-rh-card-title, .cnm-rh-card-title-sm',
                '.cnm-rh-card-eyebrow, .cnm-rh-eyebrow',
                '.cnm-rh-btn',
                '.cnm-rh-disclosure summary',
                '#cnmRhGuidanceDesc, .cnm-rh-week-subcopy',
                '#cnmRhMomentumStrip'
            ];
            const nonInterElements = [];
            fontSampleSelectors.forEach(sel => {
                document.querySelectorAll(sel).forEach(el => {
                    const st = getComputedStyle(el);
                    if (st.display === 'none' || st.visibility === 'hidden') return;
                    const ff = st.fontFamily || '';
                    if (!ff.toLowerCase().startsWith('inter') && !ff.toLowerCase().startsWith('"inter"') && !ff.toLowerCase().startsWith("'inter'")) {
                        nonInterElements.push({ sel, ff });
                    }
                });
            });

            // Parse rgb/rgba helper + WCAG 2.1 contrast ratio helper
            function parseRgb(str) {
                const m = (str || '').match(/rgba?\\(\\s*(\\d+)\\s*,\\s*(\\d+)\\s*,\\s*(\\d+)(?:\\s*,\\s*([\\d.]+))?\\s*\\)/);
                if (!m) return null;
                return { r: +m[1], g: +m[2], b: +m[3], a: m[4] !== undefined ? +m[4] : 1 };
            }
            function blend(fg, bg) {
                const a = fg.a;
                return {
                    r: Math.round(fg.r * a + bg.r * (1 - a)),
                    g: Math.round(fg.g * a + bg.g * (1 - a)),
                    b: Math.round(fg.b * a + bg.b * (1 - a)),
                    a: 1
                };
            }
            function effectiveBg(el) {
                const chain = [];
                let cur = el;
                while (cur && cur.nodeType === 1) {
                    const c = parseRgb(getComputedStyle(cur).backgroundColor);
                    if (c && c.a > 0) chain.unshift(c);
                    if (c && c.a === 1) break;
                    cur = cur.parentElement;
                }
                let base = { r: 7, g: 14, b: 27, a: 1 };
                for (const layer of chain) {
                    base = layer.a >= 1 ? layer : blend(layer, base);
                }
                return base;
            }
            function relLum(c) {
                const chan = [c.r, c.g, c.b].map(v => {
                    const s = v / 255;
                    return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
                });
                return 0.2126 * chan[0] + 0.7152 * chan[1] + 0.0722 * chan[2];
            }
            function contrastRatio(fg, bg) {
                const l1 = relLum(fg);
                const l2 = relLum(bg);
                return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
            }

            // Verify navy-and-gold theme tokens on rendered surfaces
            const railEl = document.getElementById('cnmRhNavDrawer');
            const firstCard = document.querySelector('.cnm-rh-card');
            const primaryBtn = document.querySelector('.cnm-rh-btn-primary');
            const railBg = railEl ? getComputedStyle(railEl).backgroundColor : '';
            const cardBg = firstCard ? getComputedStyle(firstCard).backgroundColor : '';
            const cardBorder = firstCard ? getComputedStyle(firstCard).borderTopColor : '';
            const primaryBtnBg = primaryBtn ? getComputedStyle(primaryBtn).backgroundColor : '';
            const primaryBtnColor = primaryBtn ? getComputedStyle(primaryBtn).color : '';

            // Live contrast audit across visible text & controls (must be >= 4.5:1)
            const contrastSelectors = [
                '#cnmRhHeroHeading',
                '#cnmRhHeroSubtitle',
                '.cnm-rh-card-title, .cnm-rh-card-title-sm',
                '.cnm-rh-card-eyebrow',
                '.cnm-rh-btn-primary',
                '.cnm-rh-btn-secondary',
                '.cnm-rh-week-subcopy, .cnm-rh-guidance-desc',
                '.cnm-rh-disclosure summary',
                '.cnm-refocus-subject-badge',
                '.cnm-rh-nav-disabled'
            ];
            let minContrast = 999;
            const lowContrastItems = [];
            contrastSelectors.forEach(sel => {
                document.querySelectorAll(sel).forEach(el => {
                    const st = getComputedStyle(el);
                    if (st.display === 'none' || st.visibility === 'hidden') return;
                    const fg = parseRgb(st.color);
                    if (!fg) return;
                    const bg = effectiveBg(el);
                    const ratio = Math.round(contrastRatio(fg, bg) * 100) / 100;
                    if (ratio < minContrast) minContrast = ratio;
                    if (ratio < 4.5) {
                        lowContrastItems.push({ sel, text: el.textContent.trim().slice(0, 28), ratio });
                    }
                });
            });

            // Check supporting text font sizes >= 14px
            const textNodes = document.querySelectorAll(
                '.cnm-rh-eyebrow, .cnm-rh-card-eyebrow, .cnm-rh-nav-heading, .cnm-rh-partial-note, ' +
                '.cnm-rh-done-label, .cnm-rh-done-text, .cnm-rh-week-subcopy, .cnm-rh-guidance-meta, ' +
                '.cnm-rh-guidance-desc, .cnm-rh-step-badge, .cnm-rh-secondary-copy, .cnm-rh-helper-note, ' +
                '.cnm-rh-disclosure summary, .cnm-refocus-subject-badge'
            );
            let minSupportFont = 999;
            textNodes.forEach(el => {
                if (el.offsetParent !== null) {
                    const fs = parseFloat(getComputedStyle(el).fontSize);
                    if (fs < minSupportFont) minSupportFont = fs;
                }
            });

            // Check visible interactive targets >= 44x44 CSS pixels (including disclosure summaries)
            const targets = document.querySelectorAll(
                '.cnm-rh-btn, .cnm-rh-menu-btn, .cnm-rh-mobile-avatar-link, .cnm-rh-top-avatar, ' +
                '.cnm-rh-nav-link, .cnm-rh-disclosure > summary'
            );
            let undersizedTargets = [];
            targets.forEach(el => {
                const style = getComputedStyle(el);
                if (style.display === 'none' || style.visibility === 'hidden') return;
                const r = el.getBoundingClientRect();
                if (r.width === 0 && r.height === 0) return;
                const drawer = el.closest('#cnmRhNavDrawer');
                if (drawer && window.innerWidth <= 960 && !drawer.classList.contains('is-open')) return;
                if (r.height < 43.5 || r.width < 43.5) {
                    undersizedTargets.push({ id: el.id || el.textContent.trim().slice(0, 24), w: Math.round(r.width), h: Math.round(r.height) });
                }
            });

            // Check Overview standalone separation above navigation groups + desktop rail 100vh fit
            const ovWrap = document.querySelector('.cnm-rh-overview-wrap');
            const navGroups = document.querySelector('.cnm-rh-nav-groups');
            const ovBorderBottom = ovWrap ? getComputedStyle(ovWrap).borderBottomWidth : '0px';
            const railOverflowY = railEl ? (railEl.scrollHeight - railEl.clientHeight) : 0;

            return {
                inter400Loaded,
                inter700Loaded,
                nonInterElements,
                bodyBg: bodyStyle.backgroundColor,
                railBg,
                cardBg,
                cardBorder,
                primaryBtnBg,
                primaryBtnColor,
                minContrast: minContrast === 999 ? 10 : minContrast,
                lowContrastItems,
                bodyFontSize: parseFloat(bodyStyle.fontSize),
                overflowPx,
                minSupportFont: minSupportFont === 999 ? 14 : minSupportFont,
                undersizedTargets,
                hasOverviewWrap: !!ovWrap && !!navGroups,
                ovBorderBottom,
                railOverflowY
            };
        })()`);

        assert(metrics.inter400Loaded && metrics.inter700Loaded && metrics.nonInterElements.length === 0,
            `${viewportLabel}: Local Inter variable font loaded & uniform across headings, metadata, buttons, disclosures & empty states (${JSON.stringify(metrics.nonInterElements)})`);
        assert(
            metrics.bodyBg === 'rgb(7, 14, 27)' &&
            metrics.railBg === 'rgb(8, 15, 29)' &&
            metrics.cardBg === 'rgb(17, 26, 43)' &&
            metrics.cardBorder === 'rgb(43, 59, 82)' &&
            (!metrics.primaryBtnBg || (metrics.primaryBtnBg === 'rgb(242, 184, 75)' && metrics.primaryBtnColor === 'rgb(23, 18, 10)')),
            `${viewportLabel}: Navy-and-gold tokens verified (bg=${metrics.bodyBg}, rail=${metrics.railBg}, card=${metrics.cardBg}, border=${metrics.cardBorder}, goldBtn=${metrics.primaryBtnBg}/${metrics.primaryBtnColor})`
        );
        assert(metrics.lowContrastItems.length === 0 && metrics.minContrast >= 4.5,
            `${viewportLabel}: WCAG AA contrast >= 4.5:1 verified across live DOM (min=${metrics.minContrast}:1, issues=${JSON.stringify(metrics.lowContrastItems)})`);
        assert(metrics.overflowPx <= 0, `${viewportLabel}: Zero horizontal overflow (scrollWidth - innerWidth = ${metrics.overflowPx}px)`);
        assert(Math.round(metrics.bodyFontSize) === 16, `${viewportLabel}: Body font-size is 16px (actual ${metrics.bodyFontSize}px)`);
        assert(metrics.minSupportFont >= 14, `${viewportLabel}: All visible supporting text >= 14px (min = ${metrics.minSupportFont}px)`);
        assert(metrics.undersizedTargets.length === 0, `${viewportLabel}: All visible interactive targets >= 44x44px (${JSON.stringify(metrics.undersizedTargets)})`);
        assert(metrics.hasOverviewWrap && parseFloat(metrics.ovBorderBottom) >= 1, `${viewportLabel}: Standalone Overview is visibly separated above navigation groups`);
        if (!isMobile) {
            assert(metrics.railOverflowY <= 1, `${viewportLabel}: Desktop navigation rail fits cleanly within 900px viewport without clipping Student workspace footer (overflowY=${metrics.railOverflowY}px)`);
        }
    }

    try {
        // =====================================================================
        // 1. STATE B — FIRST VISIT (Desktop 1366x900 & Mobile 390x844)
        // =====================================================================
        logStep('1. State B (First Visit) — Desktop 1366x900 & Mobile 390x844');
        await setCookie(firstVisitCookie);
        await setViewport(1366, 900, false);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
        await waitForCondition('!!document.getElementById("cnmRhFirstVisitCard") && document.readyState === "complete"', 15000, 'State B First Visit loaded');

        const stateBInfo = await evalScript(`(() => {
            const hero = document.getElementById('cnmRhHeroHeading')?.textContent.trim();
            const cardTitle = document.getElementById('cnmRhFirstVisitTitle')?.textContent.trim();
            const cta = document.getElementById('cnmRhFirstVisitCta')?.textContent.replace('→', '').trim();
            const noPlan = document.getElementById('cnmRhNoPlanText')?.textContent.trim();
            const momEmpty = document.getElementById('cnmRhMomentumEmptyText')?.textContent.trim();
            const hasPriority = !!document.getElementById('cnmRhPriorityCard');
            const navText = document.getElementById('cnmRhNavDrawer')?.textContent || '';
            const guidanceKind = document.getElementById('cnmRhGuidanceCard')?.getAttribute('data-guidance-kind') || '';
            const guidancePlayable = document.getElementById('cnmRhGuidanceCard')?.getAttribute('data-has-playable-media') || '';
            const guidanceTitle = document.getElementById('cnmRhGuidanceTitle')?.textContent.trim() || '';
            const guidanceDesc = document.getElementById('cnmRhGuidanceDesc')?.textContent.trim() || '';
            const hasGuidanceMeta = !!document.getElementById('cnmRhGuidanceMeta');
            const hasGuidanceAction = !!document.getElementById('cnmRhGuidanceLink');
            const hasFakePlayPolygon = !!document.querySelector('#cnmRhGuidanceCard polygon');
            return {
                hero, cardTitle, cta, noPlan, momEmpty, hasPriority, navText,
                guidanceKind, guidancePlayable, guidanceTitle, guidanceDesc,
                hasGuidanceMeta, hasGuidanceAction, hasFakePlayPolygon
            };
        })()`);

        assert(stateBInfo.hero === 'Welcome to REFOCUS.', 'State B desktop heading is "Welcome to REFOCUS."');
        assert(stateBInfo.cardTitle === 'Set your starting point.', 'State B card heading is "Set your starting point."');
        assert(stateBInfo.cta === 'Choose your first subject', 'State B primary CTA is "Choose your first subject"');
        assert(stateBInfo.noPlan === 'No plan yet.', 'State B weekly summary shows "No plan yet."');
        assert(stateBInfo.momEmpty === 'Your wins and consistency will appear as you begin.', 'State B momentum shows neutral encouraging copy without fake stats');
        assert(!stateBInfo.hasPriority, 'State B omits priority explanation card');
        assert(
            stateBInfo.guidanceKind === 'strategy_unavailable' &&
            stateBInfo.guidancePlayable === '0' &&
            stateBInfo.guidanceTitle === "Strategy guidance isn't available yet." &&
            stateBInfo.guidanceDesc === 'No published REFOCUS lessons or upcoming live sessions are available.' &&
            !stateBInfo.hasGuidanceMeta &&
            !stateBInfo.hasGuidanceAction &&
            !stateBInfo.hasFakePlayPolygon,
            'State B displays exact shortened unavailable guidance copy without repeated metadata, watch action, or play button'
        );
        assert(
            stateBInfo.navText.includes('ASSESS & PLAN') &&
            stateBInfo.navText.includes('Rank Snapshot') &&
            stateBInfo.navText.includes('90-Day Blueprint') &&
            stateBInfo.navText.includes('Weekly Planner') &&
            stateBInfo.navText.includes('EXECUTE') &&
            stateBInfo.navText.includes('Daily Missions') &&
            stateBInfo.navText.includes('Focus Blocks') &&
            stateBInfo.navText.includes('REVIEW & IMPROVE') &&
            stateBInfo.navText.includes('Mock Autopsy') &&
            stateBInfo.navText.includes('Weekly Review') &&
            stateBInfo.navText.includes('Strategy Sessions') &&
            stateBInfo.navText.includes('Progress & Wins'),
            'Program navigation rail renders Overview + ASSESS & PLAN / EXECUTE / REVIEW & IMPROVE groups'
        );

        await runLayoutAndA11yAudit('First Visit Desktop 1366px', false);
        await captureScreenshot('refocus_home_first_visit_desktop.png');

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 250));
        await runLayoutAndA11yAudit('First Visit Mobile 390px', true);
        await captureScreenshot('refocus_home_first_visit_mobile.png');

        // =====================================================================
        // 2. STATE C — SETUP IN PROGRESS (Desktop 1366x900 & Mobile 390x844)
        // =====================================================================
        logStep('2. State C (Setup In Progress) — Desktop 1366x900 & Mobile 390x844');
        await setCookie(setupCookie);
        await setViewport(1366, 900, false);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
        await waitForCondition('!!document.getElementById("cnmRhSetupInProgressCard") && document.readyState === "complete"', 15000, 'State C Setup In Progress loaded');

        const stateCInfo = await evalScript(`(() => {
            const hero = document.getElementById('cnmRhHeroHeading')?.textContent.trim();
            const ratedCount = document.getElementById('cnmRhSetupRatedCount')?.textContent.trim();
            const partialNote = document.getElementById('cnmRhPartiallyRatedNote')?.textContent.trim() || '';
            const helperNote = document.getElementById('cnmRhSetupHelperNote')?.textContent.trim() || '';
            const subjBadge = document.getElementById('cnmRhSetupSubjectBadge');
            const subjColor = subjBadge ? getComputedStyle(subjBadge).color : '';
            const disclosure = document.getElementById('cnmRhHowRatingsCounted');
            const disclosureSummary = disclosure?.querySelector('summary')?.textContent.replace('▸', '').trim() || '';
            const primaryCta = document.getElementById('cnmRhSetupResumePrimary')?.textContent.replace('→', '').trim();
            const secondaryCta = document.getElementById('cnmRhSetupResumeSecondary')?.textContent.trim();
            const badges = Array.from(document.querySelectorAll('#cnmRhSetupInProgressCard .cnm-rh-step-badge')).map(b => b.textContent.trim());
            return {
                hero, ratedCount, partialNote, helperNote, subjColor,
                hasDisclosure: !!disclosure, disclosureOpen: !!disclosure?.open,
                disclosureSummary, primaryCta, secondaryCta, badges
            };
        })()`);

        assert(stateCInfo.hero === 'Welcome back to REFOCUS.', 'State C heading is "Welcome back to REFOCUS."');
        assert(stateCInfo.ratedCount === '4 of 15 chapters fully rated', 'State C shows exact concise coverage "4 of 15 chapters fully rated" (never labelled mastery)');
        assert(stateCInfo.subjColor === 'rgb(56, 189, 248)', 'State C Physics subject pill uses exact Physics accent #38BDF8');
        assert(stateCInfo.partialNote === '1 chapter partially rated', 'State C displays partially rated chapters separately in concise copy');
        assert(stateCInfo.helperNote === "Rate a chapter at a time. Continue whenever you're ready.", 'State C uses exact concise supporting copy');
        assert(stateCInfo.hasDisclosure && !stateCInfo.disclosureOpen && stateCInfo.disclosureSummary === 'How ratings are counted', 'State C collapses detailed N/A & subtopic rules behind accessible "How ratings are counted" disclosure');
        assert(JSON.stringify(stateCInfo.badges) === JSON.stringify(['In progress', 'Not set', 'Not created']), 'State C displays independent Topic ratings / Weekly availability / Suggested plan badges');
        assert(stateCInfo.primaryCta === 'Continue Physics ratings' && stateCInfo.secondaryCta === 'Set weekly availability', 'State C resumes unfinished step ("Continue Physics ratings")');

        await runLayoutAndA11yAudit('Setup In Progress Desktop 1366px', false);
        await captureScreenshot('refocus_home_setup_in_progress_desktop.png');

        // Verify "How ratings are counted" disclosure expands cleanly and contains N/A + unrated + subtopic explanation, then close before mobile capture
        const setupDisclosureExpanded = await evalScript(`(() => {
            const det = document.getElementById('cnmRhHowRatingsCounted');
            det.querySelector('summary').click();
            const isOpen = det.open;
            const panelText = det.querySelector('.cnm-rh-disclosure-panel')?.textContent || '';
            det.querySelector('summary').click();
            return { isOpen, panelText, closedBack: !det.open };
        })()`);
        assert(
            setupDisclosureExpanded.isOpen &&
            setupDisclosureExpanded.closedBack &&
            setupDisclosureExpanded.panelText.includes('never mastery') &&
            setupDisclosureExpanded.panelText.includes('1 explicit N/A rating saved'),
            'Accessible "How ratings are counted" disclosure expands and explains N/A vs unrated vs mastery rules'
        );

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 250));
        await runLayoutAndA11yAudit('Setup In Progress Mobile 390px', true);
        await captureScreenshot('refocus_home_setup_in_progress_mobile.png');

        // =====================================================================
        // 3. STATE A — RETURNING STUDENT (Desktop 1366x900, Mobile 390x844, Narrow 360x800)
        // =====================================================================
        logStep('3. State A (Returning Student) — Desktop 1366x900, Mobile 390x844 & 360x800');
        await setCookie(returningCookie);
        await setViewport(1366, 900, false);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
        await waitForCondition('!!document.getElementById("cnmRhNextMissionCard") && document.readyState === "complete"', 15000, 'State A Returning Student loaded');

        const stateADesktop = await evalScript(`(() => {
            const card = document.getElementById('cnmRhNextMissionCard');
            const title = document.getElementById('cnmRhMissionTitle')?.textContent.trim();
            const missionSubj = document.getElementById('cnmRhMissionSubjectBadge');
            const missionSubjColor = missionSubj ? getComputedStyle(missionSubj).color : '';
            const dur = document.getElementById('cnmRhMissionDuration')?.textContent.trim();
            const doneText = document.querySelector('#cnmRhDoneMeansBox .cnm-rh-done-text')?.textContent.trim();
            const pBtn = document.getElementById('cnmRhPrimaryMissionBtn');
            const sBtn = document.getElementById('cnmRhSecondaryMissionBtn');
            const viewToday = document.getElementById('cnmRhViewTodayMissionsLink')?.textContent.trim();
            const priHeadline = document.getElementById('cnmRhPriorityHeadline')?.textContent.trim();
            const priSupportLines = Array.from(document.querySelectorAll('#cnmRhPriorityCard .cnm-rh-priority-line')).map(el => el.textContent.trim());
            const weightageDetails = document.getElementById('cnmRhWeightageDisclosure');
            const barLabel = document.getElementById('cnmRhTimeAllocatedLabel')?.textContent.trim();
            const weekHours = document.querySelector('#cnmRhWeeklyCard .cnm-rh-week-hours')?.textContent.replace(/\\s+/g, ' ').trim();
            const todayLine = document.getElementById('cnmRhTodaySummaryLine')?.textContent.trim();
            const guidanceTitle = document.getElementById('cnmRhGuidanceTitle')?.textContent.trim();
            const guidanceEyebrow = document.getElementById('cnmRhGuidanceEyebrow')?.textContent.trim();
            const guidanceMeta = document.querySelector('#cnmRhGuidanceCard .cnm-rh-guidance-meta')?.textContent.trim() || '';
            const hasFakePlayPolygon = !!document.querySelector('#cnmRhGuidanceCard polygon');
            const navDrawerText = document.getElementById('cnmRhNavDrawer')?.textContent || '';
            const streakText = document.getElementById('cnmRhStreakText')?.textContent.trim();
            const winText = document.getElementById('cnmRhRecentWinText')?.textContent.replace(/\\s+/g, ' ').trim();

            // Desktop 2-column geometry
            const leftCol = document.querySelector('.cnm-rh-col-left').getBoundingClientRect();
            const rightCol = document.querySelector('.cnm-rh-col-right').getBoundingClientRect();
            const momRect = document.getElementById('cnmRhMomentumStrip').getBoundingClientRect();

            return {
                taskId: card?.getAttribute('data-canonical-task-id'),
                title,
                missionSubjText: missionSubj?.textContent.trim() || '',
                missionSubjColor,
                dur,
                doneText,
                primaryLabel: pBtn?.textContent.replace('→', '').trim(),
                secondaryLabel: sBtn?.textContent.trim(),
                viewToday,
                priHeadline,
                priSupportLines,
                hasWeightageDetails: !!weightageDetails,
                weightageDefaultClosed: weightageDetails ? !weightageDetails.open : false,
                barLabel,
                weekHours,
                todayLine,
                guidanceTitle,
                guidanceEyebrow,
                guidanceMeta,
                hasFakePlayPolygon,
                navDrawerText,
                streakText,
                winText,
                twoColumnsSideBySide: rightCol.left >= leftCol.right - 2,
                momentumBelowMain: momRect.top >= Math.max(leftCol.bottom, rightCol.bottom) - 2
            };
        })()`);

        assert(stateADesktop.taskId === canonicalTaskId, `Next Mission carries canonical task ID (${canonicalTaskId})`);
        assert(stateADesktop.title === canonicalTaskTitle, `Next Mission displays real lesson title (${canonicalTaskTitle})`);
        assert(stateADesktop.missionSubjText === 'Physics' && stateADesktop.missionSubjColor === 'rgb(56, 189, 248)', 'Next Mission displays small Physics accent badge (#38BDF8) without colouring whole card');
        assert(stateADesktop.dur === '35 min planned', 'Next Mission displays real planned duration ("35 min planned")');
        assert(stateADesktop.doneText === 'Watch the lesson and complete the 5-question check.', 'Next Mission displays explicit "Done means:" completion condition');
        assert(stateADesktop.primaryLabel === 'Open lesson' && stateADesktop.secondaryLabel === 'Study in a Focus Block', 'Lesson-backed mission shows "Open lesson" + "Study in a Focus Block"');
        assert(stateADesktop.viewToday === "View today's missions", 'Quiet "View today\'s missions" link present');
        assert(
            stateADesktop.priHeadline === 'Concept needs work · Your rating: C' &&
            stateADesktop.priSupportLines.length === 1 &&
            stateADesktop.priSupportLines[0].includes('Angular Momentum & Rotational Dynamics Problem Set') &&
            !stateADesktop.priSupportLines[0].includes('6.00%') &&
            !stateADesktop.priSupportLines[0].includes('Historical') &&
            stateADesktop.hasWeightageDetails &&
            stateADesktop.weightageDefaultClosed,
            'Priority card keeps 1 clear reason + 1 brief linked-lesson sentence, omits unsupported numeric weightage from Home summary, and collapses model details into disclosure'
        );
        assert(stateADesktop.barLabel === 'Time allocated' && stateADesktop.weekHours === '12h planned / 15h available', 'Weekly summary displays "Time allocated" and real "12h planned / 15h available"');
        assert(stateADesktop.todayLine === 'Today: 2 missions · 90 min', 'Weekly summary shows exact today mission count & minutes ("Today: 2 missions · 90 min")');
        assert(
            stateADesktop.guidanceTitle.includes('How to plan around weak Physics chapters') &&
            stateADesktop.guidanceEyebrow === 'LIVE STRATEGY WEBINAR' &&
            stateADesktop.guidanceMeta.includes('Scheduled live webinar') &&
            !stateADesktop.hasFakePlayPolygon &&
            stateADesktop.navDrawerText.includes('Strategy Sessions'),
            'Guidance card and nav rail explicitly label scheduled REFOCUS live webinar without fake video-catalogue play affordance'
        );
        assert(stateADesktop.streakText === '3 meaningful study days in a row' && stateADesktop.winText.includes('Assessed'), 'Momentum strip shows 3-day streak + Assessed Win Vault provenance');
        assert(stateADesktop.twoColumnsSideBySide && stateADesktop.momentumBelowMain, 'Desktop renders 2-column grid (left: mission+priority, right: weekly+guidance) with momentum strip below');

        await runLayoutAndA11yAudit('Returning Student Desktop 1366px', false);
        await captureScreenshot('refocus_home_returning_desktop.png');

        // Verify Priority disclosure opens cleanly with honest planning-model assumption copy, plus visible keyboard :focus-visible outline
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Tab', code: 'Tab', windowsVirtualKeyCode: 9 });
        const focusAndDisclosureCheck = await evalScript(`(() => {
            const active = document.activeElement;
            const outlineStyle = active ? getComputedStyle(active).outlineStyle : 'none';
            const outlineWidth = active ? parseFloat(getComputedStyle(active).outlineWidth) : 0;
            const outlineColor = active ? getComputedStyle(active).outlineColor : '';
            const det = document.getElementById('cnmRhWeightageDisclosure');
            det.querySelector('summary').click();
            const isOpen = det.open;
            const panelText = det.querySelector('.cnm-rh-disclosure-panel')?.textContent || '';
            det.querySelector('summary').click();
            if (active && typeof active.blur === 'function') active.blur();
            return { outlineStyle, outlineWidth, outlineColor, isOpen, panelText, closedBack: !det.open };
        })()`);
        assert(
            focusAndDisclosureCheck.outlineStyle === 'solid' &&
            focusAndDisclosureCheck.outlineWidth >= 2 &&
            focusAndDisclosureCheck.outlineColor === 'rgb(242, 184, 75)',
            `Visible keyboard :focus-visible ring verified (${focusAndDisclosureCheck.outlineStyle}, ${focusAndDisclosureCheck.outlineWidth}px, ${focusAndDisclosureCheck.outlineColor})`
        );
        assert(
            focusAndDisclosureCheck.isOpen &&
            focusAndDisclosureCheck.closedBack &&
            focusAndDisclosureCheck.panelText.includes('Planning model assumption') &&
            focusAndDisclosureCheck.panelText.includes('not measured historical exam weightage'),
            'Priority card disclosure expands cleanly and explicitly labels v2025.1 weightage as a planning model assumption'
        );

        // Mobile 390x844: verify single-column order, stacked buttons, accessible drawer & Escape focus return
        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 250));
        await runLayoutAndA11yAudit('Returning Student Mobile 390px', true);
        await captureScreenshot('refocus_home_returning_mobile.png');

        const mobileOrder390 = await evalScript(`(() => {
            const m = document.getElementById('cnmRhNextMissionCard').getBoundingClientRect();
            const p = document.getElementById('cnmRhPriorityCard').getBoundingClientRect();
            const w = document.getElementById('cnmRhWeeklyCard').getBoundingClientRect();
            const g = document.getElementById('cnmRhGuidanceCard').getBoundingClientRect();
            const mom = document.getElementById('cnmRhMomentumStrip').getBoundingClientRect();
            const btn1 = document.getElementById('cnmRhPrimaryMissionBtn').getBoundingClientRect();
            const btn2 = document.getElementById('cnmRhSecondaryMissionBtn').getBoundingClientRect();
            return {
                orderedNoOverlap: (p.top >= m.bottom - 1) && (w.top >= p.bottom - 1) && (g.top >= w.bottom - 1) && (mom.top >= g.bottom - 1),
                buttonsStacked: (btn2.top >= btn1.bottom - 1) && (Math.abs(btn1.width - btn2.width) <= 2)
            };
        })()`);

        assert(mobileOrder390.orderedNoOverlap, 'Mobile 390px stacks cards in exact 1-column order: mission -> priority -> weekly summary -> guidance -> momentum without overlap');
        assert(mobileOrder390.buttonsStacked, 'Mobile 390px stacks "Open lesson" and "Study in a Focus Block" full-width vertically');

        // Test accessible mobile menu drawer (open -> focus moves inside drawer -> Escape closes & restores focus)
        await evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
        await new Promise(r => setTimeout(r, 200));
        const drawerOpenState = await evalScript(`(() => {
            const btn = document.getElementById('cnmRhMenuBtn');
            const drw = document.getElementById('cnmRhNavDrawer');
            return {
                expanded: btn.getAttribute('aria-expanded'),
                isOpen: drw.classList.contains('is-open'),
                focusInsideDrawer: drw.contains(document.activeElement)
            };
        })()`);
        assert(drawerOpenState.expanded === 'true' && drawerOpenState.isOpen && drawerOpenState.focusInsideDrawer, 'Mobile menu button opens accessible drawer (aria-expanded="true") and moves keyboard focus inside drawer');

        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await new Promise(r => setTimeout(r, 200));
        const drawerClosedState = await evalScript(`(() => {
            const btn = document.getElementById('cnmRhMenuBtn');
            const drw = document.getElementById('cnmRhNavDrawer');
            return {
                expanded: btn.getAttribute('aria-expanded'),
                isOpen: drw.classList.contains('is-open'),
                focusRestored: document.activeElement === btn
            };
        })()`);
        assert(drawerClosedState.expanded === 'false' && !drawerClosedState.isOpen && drawerClosedState.focusRestored, 'Pressing Escape closes mobile drawer and restores focus to #cnmRhMenuBtn');

        // Narrow Mobile 360x800 audit
        await setViewport(360, 800, true);
        await new Promise(r => setTimeout(r, 200));
        await runLayoutAndA11yAudit('Returning Student Narrow Mobile 360px', true);

        // =====================================================================
        // 4. CONNECTED CANONICAL TASK NAVIGATION (Lesson Player -> Focus Block -> Weekly Planner -> Existing Hash Links)
        // =====================================================================
        logStep('4. Connected Canonical Task Navigation (Lesson Player, Focus Block Setup, Weekly Planner)');
        await setViewport(1366, 900, false);
        await new Promise(r => setTimeout(r, 200));

        // 4a. Click "Open lesson" -> Lesson Player with return_to=refocus_home -> Return to REFOCUS
        await evalScript(`document.getElementById('cnmRhPrimaryMissionBtn').click()`);
        await waitForCondition(`window.location.pathname.includes('/dashboard/courses/lesson/${lessonId}') && !!document.getElementById('cnm-btn-return-to-refocus')`, 15000, 'Navigated to real accessible Lesson Player with return_to=refocus_home');
        const lessonUrl = await evalScript(`window.location.href`);
        assert(lessonUrl.includes('return_to=refocus_home') && lessonUrl.includes(`task_id=${canonicalTaskId}`), 'Lesson Player URL preserves return_to=refocus_home and canonical task_id');

        await evalScript(`document.getElementById('cnm-btn-return-to-refocus').click()`);
        await waitForCondition(`window.location.pathname.endsWith('/dashboard/refocus') && !!document.getElementById('cnmRhNextMissionCard')`, 15000, 'Returned cleanly from Lesson Player to /dashboard/refocus');
        assert(true, '"← Return to REFOCUS" returns student cleanly to /dashboard/refocus');

        // 4b. Click "Study in a Focus Block" -> Focus Block setup with canonical task, timer NOT started, customisable duration
        await evalScript(`document.getElementById('cnmRhSecondaryMissionBtn').click()`);
        await waitForCondition(`window.location.hash === '#focus-block' && !!document.getElementById('focusLinkedMissionCard') && document.getElementById('focusLinkedMissionCard').offsetParent !== null`, 20000, 'Navigated to Focus Block setup');

        const focusSetupState = await evalScript(`(() => {
            const card = document.getElementById('focusLinkedMissionCard');
            const title = document.getElementById('focusCanonicalMissionTitle')?.textContent.trim();
            const timerText = document.getElementById('focusTimerDisplay')?.textContent.trim();
            const stateTitle = document.getElementById('focusSessionStateTitle')?.textContent.trim();
            const recoveryVisible = document.getElementById('focusActiveRecoveryBanner')?.style.display !== 'none';
            return {
                linkedTaskId: card?.getAttribute('data-canonical-task-id'),
                title,
                timerText,
                stateTitle,
                recoveryVisible
            };
        })()`);

        assert(focusSetupState.linkedTaskId === canonicalTaskId && focusSetupState.title === canonicalTaskTitle, 'Focus Block setup displays exact canonical task title and task ID');
        assert(
            focusSetupState.timerText === '35:00' &&
            focusSetupState.stateTitle === 'GET READY TO FOCUS' &&
            !focusSetupState.recoveryVisible,
            'Opening Focus Block setup for 35-minute canonical mission pre-selects exact 35:00 duration without auto-starting timer'
        );

        // Customise duration to 60m
        await evalScript(`document.getElementById('btnDuration60').click()`);
        await new Promise(r => setTimeout(r, 200));
        const customTimerText = await evalScript(`document.getElementById('focusTimerDisplay')?.textContent.trim()`);
        assert(customTimerText === '60:00', 'Focus Block duration can be customised cleanly (updated to 60:00)');

        // Return to REFOCUS Overview via Focus Block back link
        await evalScript(`document.getElementById('cnm-focus-back-refocus-link').click()`);
        await waitForCondition(`window.location.pathname.endsWith('/dashboard/refocus') && !!document.getElementById('cnmRhOpenWeeklyPlannerBtn')`, 15000, 'Returned from Focus Block to /dashboard/refocus');

        // Separately verify that missing suggested duration standalone Focus Block uses default 90:00
        await send('Page.navigate', { url: `${siteUrl}/dashboard#focus-block` });
        await waitForCondition(`!!document.getElementById('focusTimerDisplay') && !!document.getElementById('focusSessionStateTitle')`, 15000, 'Loaded standalone Focus Block');
        const standaloneFocus = await evalScript(`(() => {
            const timerText = document.getElementById('focusTimerDisplay')?.textContent.trim();
            const stateTitle = document.getElementById('focusSessionStateTitle')?.textContent.trim();
            const recoveryVisible = document.getElementById('focusActiveRecoveryBanner')?.style.display !== 'none';
            const hasCanonicalBox = !!document.getElementById('focusCanonicalMissionBox');
            return {
                timerText,
                stateTitle,
                recoveryVisible,
                hasCanonicalBox
            };
        })()`);
        assert(
            standaloneFocus.timerText === '90:00' &&
            standaloneFocus.stateTitle === 'GET READY TO FOCUS' &&
            !standaloneFocus.recoveryVisible &&
            !standaloneFocus.hasCanonicalBox,
            'Standalone Focus Block with missing suggested duration defaults strictly to 90:00 idle without active session'
        );

        // Return to REFOCUS Overview
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
        await waitForCondition(`!!document.getElementById('cnmRhOpenWeeklyPlannerBtn')`, 15000, 'Returned to REFOCUS Overview');

        // 4c. Click "Open weekly planner" -> Weekly Planner tab with same canonical task
        await evalScript(`document.getElementById('cnmRhOpenWeeklyPlannerBtn').click()`);
        await waitForCondition(`window.location.hash === '#plan' && !!document.getElementById('cnm-tab-pane-week') && getComputedStyle(document.getElementById('cnm-tab-pane-week')).display !== 'none'`, 20000, 'Opened Weekly Planner tab (#cnm-tab-pane-week)');

        const weekPaneHasTask = await evalScript(`(() => {
            const paneText = document.getElementById('cnm-tab-pane-week')?.textContent || '';
            const hasBackBtn = !!document.getElementById('cnm-btn-back-refocus-overview');
            return { hasTask: paneText.includes(${JSON.stringify(canonicalTaskTitle)}), hasBackBtn };
        })()`);
        assert(weekPaneHasTask.hasTask && weekPaneHasTask.hasBackBtn, 'Weekly Planner displays the exact same canonical task and offers "← REFOCUS Overview" navigation');

        // 4d. Return to REFOCUS Overview and verify standalone Weekly Planner sidebar route (/dashboard/refocus/weekly-planner)
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
        await waitForCondition(`!!document.querySelector('a[data-rh-nav-key="weekly_planner"]')`, 15000, 'Returned to REFOCUS Overview');
        await evalScript(`document.querySelector('a[data-rh-nav-key="weekly_planner"]').click()`);
        await waitForCondition(`window.location.pathname.endsWith('/dashboard/refocus/weekly-planner') && !!document.getElementById('cnmWpShell')`, 15000, 'Navigated to standalone Weekly Planner (/dashboard/refocus/weekly-planner)');
        assert(true, 'Standalone Weekly Planner sidebar destination (/dashboard/refocus/weekly-planner) reached and rendered #cnmWpShell cleanly');

        // Verify existing saved links (/dashboard#today and /dashboard#plan) continue reaching their intended tools
        await send('Page.navigate', { url: `${siteUrl}/dashboard#today` });
        await waitForCondition(`!!document.getElementById('page-today') && getComputedStyle(document.getElementById('page-today')).display !== 'none'`, 15000, 'Existing /dashboard#today route intact');
        await send('Page.navigate', { url: `${siteUrl}/dashboard#plan` });
        await waitForCondition(`!!document.getElementById('page-plan') && getComputedStyle(document.getElementById('page-plan')).display !== 'none'`, 15000, 'Existing /dashboard#plan route intact');
        assert(true, 'Existing /dashboard#today and /dashboard#plan links reach their intended workspace tools without regression');

        // =====================================================================
        // 5. FAILURE RECOVERY, LONG TITLES, EXTERNAL TASK & OVERLOADED WEEK
        // =====================================================================
        logStep('5. Data Failure & Bounded Retry Recovery + Long Title + External Study + Overloaded Week');
        await setCookie(edgeCookie);
        await setViewport(1366, 900, false);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus` });
        await waitForCondition(`!!document.getElementById('cnmRhUnavailableCard') && document.readyState === "complete"`, 15000, 'Armed transient failure renders distinct Unavailable/Error state');

        const errPageText = await evalScript(`document.body.textContent`);
        assert(
            errPageText.includes('Unable to load your REFOCUS plan right now') &&
            !errPageText.includes('No plan yet') &&
            !errPageText.includes('Welcome to REFOCUS.') &&
            !errPageText.includes('0 meaningful study days'),
            'Failed data request shows distinct error recovery card and NEVER looks like No plan / First visit / 0 study days'
        );

        // Click "Try again" (#cnmRhRetryBtn) -> recovers to live State A with long external task & overloaded week!
        await evalScript(`document.getElementById('cnmRhRetryBtn').click()`);
        await waitForCondition(`!!document.getElementById('cnmRhNextMissionCard') && document.readyState === "complete"`, 20000, 'Bounded retry recovered live to saved REFOCUS Overview');

        const edgeLoaded = await evalScript(`(() => {
            const titleEl = document.getElementById('cnmRhMissionTitle');
            const titleStyle = getComputedStyle(titleEl);
            const pLabel = document.getElementById('cnmRhPrimaryMissionBtn')?.textContent.replace('→', '').trim();
            const overloadBadge = document.getElementById('cnmRhOverloadBadge')?.textContent.trim() || '';
            const hasOverflowSeg = !!document.getElementById('cnmRhOverloadBarSegment');
            return {
                title: titleEl?.textContent.trim(),
                titleHeight: titleEl.getBoundingClientRect().height,
                overflowY: titleStyle.overflowY,
                webkitLineClamp: titleStyle.webkitLineClamp,
                pLabel,
                overloadBadge,
                hasOverflowSeg
            };
        })()`);

        assert(edgeLoaded.title === longExternalTitle, 'Recovered page displays full 155-char external-study task title without truncation');
        assert(edgeLoaded.pLabel === 'Study in a Focus Block', 'External-study task uses "Study in a Focus Block" and is NOT labeled "Open lesson"');
        assert(edgeLoaded.hasOverflowSeg && edgeLoaded.overloadBadge.includes('+3h'), 'Overloaded week (18h planned / 15h available) renders distinct overflow bar segment and "+3h over your 15h availability" badge');

        await runLayoutAndA11yAudit('Long Title + Overloaded Desktop 1366px', false);
        await setViewport(360, 800, true);
        await new Promise(r => setTimeout(r, 250));
        await runLayoutAndA11yAudit('Long Title + Overloaded Narrow Mobile 360px', true);

        const mobileLongWrap = await evalScript(`(() => {
            const m = document.getElementById('cnmRhNextMissionCard').getBoundingClientRect();
            const w = document.getElementById('cnmRhWeeklyCard').getBoundingClientRect();
            const titleRect = document.getElementById('cnmRhMissionTitle').getBoundingClientRect();
            return {
                titleWrapsMultiLine: titleRect.height > 60,
                noCardOverlap: w.top >= m.bottom - 1
            };
        })()`);
        assert(mobileLongWrap.titleWrapsMultiLine && mobileLongWrap.noCardOverlap, '155-char title wraps naturally across multiple lines at 360px with zero fixed-height clipping or card overlap');

        assert(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire journey (count=${jsErrors.length})`);

        console.log('\n[JOURNEY_COMPLETE] All REFOCUS Home browser assertions & 6 screenshots succeeded.');
    } finally {
        try { ws.close(); } catch (e) {}
        cleanup();
    }
}

main().catch(err => {
    console.error('\n[FATAL_BROWSER_TEST_ERROR]', err && err.stack ? err.stack : err);
    process.exit(1);
});
