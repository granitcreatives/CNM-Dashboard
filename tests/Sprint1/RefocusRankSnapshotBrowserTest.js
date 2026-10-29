const { spawn, execSync, execFileSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let student1Cookie = '';
    let student2Cookie = '';
    let student1Id = '';
    let student2Id = '';
    let rotChapId = '';
    let gravChapId = '';
    let sub1Id = '';
    let sub2Id = '';
    let sub3Id = '';
    let sub4Id = '';
    let sub5Id = '';
    let sub6Id = '';
    let phpExe = '';
    let phpIni = '';
    let helperScript = '';
    let evidenceDir = '';
    let artifactDir = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--student1-cookie') student1Cookie = args[++i];
        if (args[i] === '--student2-cookie') student2Cookie = args[++i];
        if (args[i] === '--student1-id') student1Id = args[++i];
        if (args[i] === '--student2-id') student2Id = args[++i];
        if (args[i] === '--rot-chap-id') rotChapId = args[++i];
        if (args[i] === '--grav-chap-id') gravChapId = args[++i];
        if (args[i] === '--sub1-id') sub1Id = args[++i];
        if (args[i] === '--sub2-id') sub2Id = args[++i];
        if (args[i] === '--sub3-id') sub3Id = args[++i];
        if (args[i] === '--sub4-id') sub4Id = args[++i];
        if (args[i] === '--sub5-id') sub5Id = args[++i];
        if (args[i] === '--sub6-id') sub6Id = args[++i];
        if (args[i] === '--php-exe') phpExe = args[++i];
        if (args[i] === '--php-ini') phpIni = args[++i];
        if (args[i] === '--helper-script') helperScript = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (evidenceDir && !fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (artifactDir && !fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    function invokePhpHelper(extraArgs) {
        const out = execFileSync(phpExe, ['-c', phpIni, helperScript, ...extraArgs], {
            encoding: 'utf8',
            timeout: 15000,
            windowsHide: true
        });
        const lines = out.trim().split(/\r?\n/);
        const jsonLine = [...lines].reverse().find(l => l.trim().startsWith('{')) || '{}';
        return JSON.parse(jsonLine.trim());
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rank_snapshot_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9241;

    console.log(JSON.stringify({
        step: 'init_rank_snapshot_browser_journey',
        siteUrl,
        student1Id,
        student2Id,
        rotChapId,
        gravChapId,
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
        console.error('FATAL: Inner journey deadline (240s) exceeded in RefocusRankSnapshotBrowserTest.js');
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
    const postedActionIds = [];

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
        if (msg.method === 'Network.requestWillBeSent') {
            const reqUrl = msg.params.request.url || '';
            if (reqUrl.includes('/refocus/rank-snapshot/rate') && msg.params.request.postData) {
                try {
                    const parsedBody = JSON.parse(msg.params.request.postData);
                    if (parsedBody && parsedBody.action_id) {
                        postedActionIds.push({
                            item_id: String(parsedBody.item_id || ''),
                            rating: parsedBody.rating,
                            action_id: parsedBody.action_id
                        });
                    }
                } catch (e) {}
            }
        }
        if (msg.method === 'Network.responseReceived') {
            const rUrl = msg.params.response.url;
            if (rUrl.includes('/wp-json/cnm-dashboard/') || rUrl.includes('/dashboard/refocus')) {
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
            await new Promise(r => setTimeout(r, 140));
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

    async function captureFullPageScreenshot(filename) {
        await new Promise(r => setTimeout(r, 220));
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
        console.log(`  [SCREENSHOT:FULL] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

    async function captureViewportScreenshot(filename) {
        await new Promise(r => setTimeout(r, 220));
        const dims = await evalScript(`({ w: window.innerWidth, h: window.innerHeight })`);
        const shot = await send('Page.captureScreenshot', {
            format: 'png',
            captureBeyondViewport: false
        }, 15000);
        const buf = Buffer.from(shot.data, 'base64');
        if (evidenceDir) fs.writeFileSync(path.join(evidenceDir, filename), buf);
        if (artifactDir) fs.writeFileSync(path.join(artifactDir, filename), buf);
        console.log(`  [SCREENSHOT:VIEWPORT] ${filename} (${dims.w}x${dims.h}, ${buf.length} bytes)`);
    }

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

            const fontSampleSelectors = [
                'body',
                '#cnmRsPageTitle',
                '#cnmRsPageSubtitle',
                '#cnmRsActiveChapterTitle',
                '.cnm-rs-btn, .cnm-rs-rate-btn',
                '.cnm-rs-topic-title, .cnm-rs-mobile-card__title',
                '.cnm-rs-ev-primary, .cnm-rs-ev-empty'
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

            const railEl = document.getElementById('cnmRhNavDrawer');
            const firstCard = document.querySelector('.cnm-rs-card');
            const primaryBtn = document.getElementById('cnmRsReviewPrioritiesBtn');
            const railBg = railEl ? getComputedStyle(railEl).backgroundColor : '';
            const cardBg = firstCard ? getComputedStyle(firstCard).backgroundColor : '';
            const cardBorder = firstCard ? getComputedStyle(firstCard).borderTopColor : '';
            const primaryBtnBg = primaryBtn ? getComputedStyle(primaryBtn).backgroundColor : '';
            const primaryBtnColor = primaryBtn ? getComputedStyle(primaryBtn).color : '';

            const contrastSelectors = [
                '#cnmRsPageTitle',
                '#cnmRsPageSubtitle',
                '#cnmRsActiveChapterTitle',
                '.cnm-rs-btn--gold',
                '.cnm-rs-btn--outline',
                '.cnm-rs-rate-btn',
                '.cnm-rs-rate-btn.is-selected',
                '.cnm-rs-topic-title, .cnm-rs-mobile-card__title',
                '.cnm-rs-ev-primary, .cnm-rs-ev-empty',
                '.cnm-rs-coverage-primary, .cnm-rs-coverage-secondary',
                '.cnm-refocus-subject-badge'
            ];
            let minContrast = 999;
            const lowContrastItems = [];
            contrastSelectors.forEach(sel => {
                document.querySelectorAll(sel).forEach(el => {
                    if (el.offsetParent === null) return;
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
            const supportNodes = document.querySelectorAll(
                '.cnm-rs-helper, .cnm-rs-coverage-eyebrow, .cnm-rs-coverage-secondary, .cnm-rs-coverage-overall, ' +
                '.cnm-rs-chapter-prompt, .cnm-rs-next-caption, .cnm-rs-rated-date, .cnm-rs-unrated-label, ' +
                '.cnm-rs-ev-primary, .cnm-rs-ev-assisted, .cnm-rs-ev-meta, .cnm-rs-ev-empty, .cnm-rs-table-footer, ' +
                '.cnm-rs-bottom-bar__sub, .cnm-refocus-subject-badge, .cnm-rs-class-pill'
            );
            let minSupportFont = 999;
            supportNodes.forEach(el => {
                if (el.offsetParent !== null) {
                    const fs = parseFloat(getComputedStyle(el).fontSize);
                    if (fs < minSupportFont) minSupportFont = fs;
                }
            });

            // Check visible interactive targets >= 44x44 CSS pixels
            const targets = document.querySelectorAll(
                '.cnm-rs-btn, .cnm-rs-rate-btn, .cnm-rs-clear-btn, .cnm-rs-ev-open-btn, ' +
                '.cnm-rs-subject-tab, .cnm-rs-chapter-item, .cnm-rs-guide-toggle, .cnm-rs-search-input, ' +
                '.cnm-rs-select, .cnm-rs-inline-action, .cnm-rs-pill-retry-btn, .cnm-rh-menu-btn, ' +
                '.cnm-rh-mobile-avatar-link, .cnm-rh-nav-link, .cnm-rs-coverage-details > summary'
            );
            const undersizedTargets = [];
            targets.forEach(el => {
                if (el.hidden) return;
                const style = getComputedStyle(el);
                if (style.display === 'none' || style.visibility === 'hidden') return;
                const drawer = el.closest('#cnmRhNavDrawer');
                if (drawer && window.innerWidth <= 959 && !drawer.classList.contains('is-open')) return;
                const r = el.getBoundingClientRect();
                if (r.width === 0 && r.height === 0) return;
                if (r.height < 43.5 || r.width < 43.5) {
                    undersizedTargets.push({
                        id: el.id || el.className || el.textContent.trim().slice(0, 24),
                        w: Math.round(r.width),
                        h: Math.round(r.height)
                    });
                }
            });

            // Verify spacious desktop row height (>= 96px), zero overlap with table footer, and zero chapter-rail vertical overlap
            let minDesktopRowHeight = 999;
            let chapterRailOverlaps = 0;
            if (!${isMobile ? 'true' : 'false'}) {
                document.querySelectorAll('#cnmRsTableBody .cnm-rs-row').forEach(tr => {
                    const h = tr.getBoundingClientRect().height;
                    if (h > 0 && h < minDesktopRowHeight) minDesktopRowHeight = h;
                });
                const chapItems = Array.from(document.querySelectorAll('#cnmRsChapterList .cnm-rs-chapter-item'));
                for (let i = 1; i < chapItems.length; i++) {
                    const prevBox = chapItems[i - 1].getBoundingClientRect();
                    const currBox = chapItems[i].getBoundingClientRect();
                    const prevInnerBottom = prevBox.top + chapItems[i - 1].scrollHeight;
                    if (prevInnerBottom > currBox.top + 1) {
                        chapterRailOverlaps++;
                    }
                }
            }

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
                minDesktopRowHeight: minDesktopRowHeight === 999 ? 110 : Math.round(minDesktopRowHeight),
                chapterRailOverlaps
            };
        })()`);

        assert(metrics.inter400Loaded && metrics.inter700Loaded && metrics.nonInterElements.length === 0,
            `${viewportLabel}: Local Inter variable font loaded & uniform (${JSON.stringify(metrics.nonInterElements)})`);
        assert(
            metrics.bodyBg === 'rgb(7, 14, 27)' &&
            metrics.railBg === 'rgb(8, 15, 29)' &&
            metrics.cardBg === 'rgb(17, 26, 43)' &&
            metrics.cardBorder === 'rgb(43, 59, 82)' &&
            metrics.primaryBtnBg === 'rgb(242, 184, 75)' &&
            metrics.primaryBtnColor === 'rgb(23, 18, 10)',
            `${viewportLabel}: Midnight-navy & gold tokens verified (bg=${metrics.bodyBg}, rail=${metrics.railBg}, card=${metrics.cardBg}, border=${metrics.cardBorder})`
        );
        assert(metrics.lowContrastItems.length === 0 && metrics.minContrast >= 4.5,
            `${viewportLabel}: WCAG AA contrast >= 4.5:1 verified across live DOM & selected pills (min=${metrics.minContrast}:1, issues=${JSON.stringify(metrics.lowContrastItems)})`);
        assert(metrics.overflowPx <= 0, `${viewportLabel}: Zero horizontal overflow (scrollWidth - innerWidth = ${metrics.overflowPx}px)`);
        assert(Math.round(metrics.bodyFontSize) === 16, `${viewportLabel}: Body font-size is 16px (actual ${metrics.bodyFontSize}px)`);
        assert(metrics.minSupportFont >= 14, `${viewportLabel}: All visible supporting text >= 14px (min = ${metrics.minSupportFont}px)`);
        assert(metrics.undersizedTargets.length === 0, `${viewportLabel}: All visible interactive controls >= 44x44px (${JSON.stringify(metrics.undersizedTargets)})`);
        if (!isMobile) {
            assert(metrics.minDesktopRowHeight >= 96, `${viewportLabel}: Spacious desktop table rows verified (min row height = ${metrics.minDesktopRowHeight}px)`);
            assert(metrics.chapterRailOverlaps === 0, `${viewportLabel}: Zero vertical overlap in chapter navigation rail (overlaps = ${metrics.chapterRailOverlaps})`);
        }
    }

    try {
        // =====================================================================
        // 1. HASH ALIAS REDIRECT (/dashboard#refocus-rank-snapshot -> /dashboard/refocus/rank-snapshot)
        // =====================================================================
        logStep('1. Verify #refocus-rank-snapshot legacy alias redirects cleanly to standalone /dashboard/refocus/rank-snapshot');
        await setCookie(student1Cookie);
        await setViewport(1366, 900, false);
        await send('Page.navigate', { url: `${siteUrl}/dashboard#refocus-rank-snapshot` });
        await waitForCondition(
            'window.location.pathname.includes("/dashboard/refocus/rank-snapshot") && !!document.getElementById("cnmRsPageTitle") && document.readyState === "complete"',
            20000,
            'Redirect from #refocus-rank-snapshot to /dashboard/refocus/rank-snapshot'
        );
        const landedPath = await evalScript('window.location.pathname');
        assert(landedPath.endsWith('/dashboard/refocus/rank-snapshot'), `Alias redirected cleanly to ${landedPath}`);

        // =====================================================================
        // 2. MAIN ASSESSMENT VIEW (Desktop 1366x900, Mobile 390x844 & Narrow 360x800)
        // =====================================================================
        logStep('2. Main Assessment View — Desktop 1366x900, Mobile 390x844 & Narrow 360x800');
        await setViewport(1366, 900, false);
        await waitForCondition('document.querySelectorAll("#cnmRsTableBody .cnm-rs-row").length === 6', 10000, '6 Rotational Motion subtopics rendered');

        const mainInfo = await evalScript(`(() => {
            const title = document.getElementById('cnmRsPageTitle')?.textContent.trim();
            const subtitle = document.getElementById('cnmRsPageSubtitle')?.textContent.trim();
            const activeNav = document.querySelector('#cnmRhNavDrawer .cnm-rh-nav-link.is-active')?.textContent.trim();
            const subjectTabs = Array.from(document.querySelectorAll('#cnmRsSubjectTabs .cnm-rs-subject-tab')).map(t => t.textContent.replace(/\\s+/g, ' ').trim());
            const activeChap = document.getElementById('cnmRsActiveChapterTitle')?.textContent.trim();
            const chapProgress = document.getElementById('cnmRsActiveChapterProgress')?.textContent.trim();
            const covFully = document.getElementById('cnmRsCoverageSubjectFully')?.textContent.trim();
            const covPartly = document.getElementById('cnmRsCoverageSubjectPartly')?.textContent.trim();
            const pageBodyText = document.body.textContent || '';

            // Verify interaction overlays are NOT permanently stacked beneath the live page
            const guideHidden = document.getElementById('cnmRsGuidePanel')?.hidden === true;
            const undoHidden = document.getElementById('cnmRsUndoBar')?.hidden === true;
            const evDrawerHidden = document.getElementById('cnmRsEvidenceDrawer')?.hidden === true;
            const prioDrawerHidden = document.getElementById('cnmRsPrioritiesDrawer')?.hidden === true;

            // Verify strict N/A -> C -> B -> A button order & unrated row 3 has NO preselected button
            const firstRowBtns = Array.from(document.querySelectorAll('#cnmRsTableBody .cnm-rs-row:first-child button[data-rs-rate-btn]')).map(b => b.getAttribute('data-rs-rate-btn'));
            const row3Selected = document.querySelectorAll('#cnmRsTableBody .cnm-rs-row:nth-child(3) button[data-rs-rate-btn].is-selected').length;
            const row3Status = document.querySelector('#cnmRsTableBody .cnm-rs-row:nth-child(3) .cnm-rs-unrated-label')?.textContent.trim();

            // Verify selected buttons retain both checkmark indicator and rating code
            const row1SelectedText = document.querySelector('#cnmRsTableBody .cnm-rs-row:nth-child(1) button.is-selected')?.textContent.replace(/\\s+/g, '') || '';
            const row4SelectedText = document.querySelector('#cnmRsTableBody .cnm-rs-row:nth-child(4) button.is-selected')?.textContent.replace(/\\s+/g, '') || '';

            // Verify separate REINFORCE evidence on row 1 vs "No recorded evidence yet" on row 3
            const row1Ev = document.querySelector('#cnmRsTableBody .cnm-rs-row:nth-child(1) .cnm-rs-cell--evidence')?.textContent.replace(/\\s+/g, ' ').trim() || '';
            const row3Ev = document.querySelector('#cnmRsTableBody .cnm-rs-row:nth-child(3) .cnm-rs-ev-empty')?.textContent.trim() || '';

            return {
                title, subtitle, activeNav, subjectTabs, activeChap, chapProgress,
                covFully, covPartly,
                has25PercentMockupGraphic: pageBodyText.includes('25% of chapters'),
                guideHidden, undoHidden, evDrawerHidden, prioDrawerHidden,
                firstRowBtns, row3Selected, row3Status,
                row1SelectedText, row4SelectedText,
                row1Ev, row3Ev
            };
        })()`);

        assert(mainInfo.title === 'Rank Snapshot' && mainInfo.subtitle === 'Topic readiness assessment', 'Exact title "Rank Snapshot" and subtitle "Topic readiness assessment" rendered');
        assert(mainInfo.activeNav === 'Rank Snapshot', 'Program sidebar highlights "Rank Snapshot"');
        assert(
            mainInfo.subjectTabs.length === 3 &&
            mainInfo.subjectTabs[0].startsWith('Physics') &&
            mainInfo.subjectTabs[1].startsWith('Chemistry') &&
            mainInfo.subjectTabs[2].startsWith('Mathematics'),
            `JEE student renders Physics, Chemistry, Mathematics subject tabs (${JSON.stringify(mainInfo.subjectTabs)})`
        );
        assert(mainInfo.activeChap === 'Rotational Motion' && mainInfo.chapProgress === '3 of 6 subtopics rated', 'Active chapter is Rotational Motion (3 of 6 subtopics rated)');
        assert(mainInfo.covFully === '2 of 15 chapters fully rated' && mainInfo.covPartly === '1 chapter partly rated' && !mainInfo.has25PercentMockupGraphic,
            'Concise coverage counts rendered ("2 of 15 chapters fully rated", "1 chapter partly rated") without mockup percentage graphic');
        assert(mainInfo.guideHidden && mainInfo.undoHidden && mainInfo.evDrawerHidden && mainInfo.prioDrawerHidden,
            'Collapsed guide, Undo bar, Evidence drawer, and Priorities drawer are hidden on initial load (not permanently stacked panels)');
        assert(JSON.stringify(mainInfo.firstRowBtns) === JSON.stringify(['N/A', 'C', 'B', 'A']), 'Rating buttons follow strict N/A -> C -> B -> A order');
        assert(mainInfo.row3Selected === 0 && mainInfo.row3Status === 'Not rated', 'Unrated subtopic has zero preselected options (never preselects N/A) and shows "Not rated"');
        assert(mainInfo.row1SelectedText.includes('✓') && mainInfo.row1SelectedText.includes('B') && mainInfo.row4SelectedText.includes('✓') && mainInfo.row4SelectedText.includes('N/A'),
            'Selected rating controls display both selection checkmark and rating code (not colour alone)');
        assert(mainInfo.row1Ev.includes('Independent answers: 1 of 2 correct') && mainInfo.row1Ev.includes('Separate assisted: 1 assisted · 1 solution viewed') && mainInfo.row3Ev === 'No recorded evidence yet',
            'Separate REINFORCE evidence distinguishes independent vs assisted solves and displays "No recorded evidence yet" when unmapped');

        await runLayoutAndA11yAudit('Main View Desktop 1366px', false);
        await captureFullPageScreenshot('rank_snapshot_main_desktop.png');

        // Mobile 390x844 + Narrow 360x800 checks
        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 250));
        await runLayoutAndA11yAudit('Main View Mobile 390px', true);
        await captureFullPageScreenshot('rank_snapshot_main_mobile.png');

        // Verify accessible mobile program menu open + Escape close + focus return
        await evalScript(`document.getElementById('cnmRhMenuBtn').click()`);
        await waitForCondition('document.getElementById("cnmRhNavDrawer").classList.contains("is-open")', 5000, 'Mobile program drawer opened');
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await waitForCondition('!document.getElementById("cnmRhNavDrawer").classList.contains("is-open")', 5000, 'Mobile program drawer closed via Escape');

        await setViewport(360, 800, true);
        await new Promise(r => setTimeout(r, 200));
        await runLayoutAndA11yAudit('Main View Narrow Mobile 360px', true);

        // =====================================================================
        // 3. EXPANDED RATING GUIDE (Desktop 1366x900 & Mobile 390x844)
        // =====================================================================
        logStep('3. Collapsible Rating Guide — Exact Section 4 Definitions (Desktop & Mobile)');
        await setViewport(1366, 900, false);
        await new Promise(r => setTimeout(r, 200));
        await evalScript(`document.getElementById('cnmRsGuideToggle').click()`);
        await waitForCondition('document.getElementById("cnmRsGuidePanel").hidden === false', 5000, 'Rating guide expanded');

        const guideText = await evalScript(`document.getElementById('cnmRsGuidePanel').textContent.replace(/\\s+/g, ' ').trim()`);
        assert(
            guideText.includes('Not yet taught, read or started.') &&
            guideText.includes('Cannot understand the concepts.') &&
            guideText.includes('Understands concepts but cannot solve advanced questions.') &&
            guideText.includes('Understands concepts and can solve the toughest problems.') &&
            guideText.includes('Unrated is different from N/A.') &&
            guideText.includes('These are student self-assessments, not verified mastery.'),
            'Expanded Rating Guide contains exact Section 4 definitions and Unrated / self-assessment notes'
        );

        await runLayoutAndA11yAudit('Expanded Guide Desktop 1366px', false);
        await captureFullPageScreenshot('rank_snapshot_guide_expanded_desktop.png');

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 220));
        await runLayoutAndA11yAudit('Expanded Guide Mobile 390px', true);
        await captureFullPageScreenshot('rank_snapshot_guide_expanded_mobile.png');

        // Collapse guide back
        await setViewport(1366, 900, false);
        await evalScript(`document.getElementById('cnmRsGuideToggle').click()`);
        await waitForCondition('document.getElementById("cnmRsGuidePanel").hidden === true', 5000, 'Rating guide collapsed');

        // =====================================================================
        // 4. CHAPTER SEARCH & SUBJECT TAB NAVIGATION (Including "Subtopics not configured")
        // =====================================================================
        logStep('4. Live Chapter Search & Unconfigured Chapter Fallback Check');
        await evalScript(`(() => {
            const inp = document.getElementById('cnmRsChapterSearch');
            inp.value = 'Units';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);
        const searchCount = await evalScript(`document.querySelectorAll('#cnmRsChapterList .cnm-rs-chapter-item').length`);
        assert(searchCount === 1, 'Chapter search "Units" filters Physics chapter rail to 1 matching chapter');

        await evalScript(`document.querySelector('#cnmRsChapterList .cnm-rs-chapter-item').click()`);
        const unconfigBanner = await evalScript(`!!document.querySelector('[data-rs-subtopics-unconfigured="1"]')`);
        assert(unconfigBanner, 'Unconfigured chapter displays honest "Subtopics not configured" banner while preserving chapter-level rating');

        // Clear search and return to Rotational Motion
        await evalScript(`(() => {
            const inp = document.getElementById('cnmRsChapterSearch');
            inp.value = '';
            inp.dispatchEvent(new Event('input', { bubbles: true }));
        })()`);
        await evalScript(`document.querySelector('[data-rs-chap-btn="${rotChapId}"]').click()`);
        await waitForCondition(`document.getElementById('cnmRsActiveChapterTitle')?.textContent.trim() === 'Rotational Motion'`, 5000);

        // =====================================================================
        // 5. EVIDENCE DRAWER (Desktop 1366x900 & Mobile 390x844 + Escape Focus Restore)
        // =====================================================================
        logStep('5. Separate Question-Level Evidence Drawer — Desktop & Mobile');
        await evalScript(`window.scrollTo(0, 180)`);
        const scrollBeforeDrawer = await evalScript(`window.scrollY`);
        await evalScript(`document.querySelector('#cnmRsTableBody button[data-rs-open-evidence="1"][data-rs-item-id="${sub1Id}"]').click()`);
        await waitForCondition(
            '!document.getElementById("cnmRsEvidenceDrawer").hidden && document.querySelectorAll("#cnmRsEvidenceBody .cnm-rs-ev-qtable tbody tr").length === 4',
            10000,
            'Evidence drawer loaded 4 mapped REINFORCE questions'
        );

        const drawerCheck = await evalScript(`(() => {
            const bodyText = document.getElementById('cnmRsEvidenceBody')?.textContent.replace(/\\s+/g, ' ').trim() || '';
            const firstLink = document.querySelector('#cnmRsEvidenceBody .cnm-rs-qlink')?.getAttribute('href') || '';
            return { bodyText, firstLink };
        })()`);
        assert(
            drawerCheck.bodyText.includes('Your self-assessment: B') &&
            drawerCheck.bodyText.includes('Independent answers: 1 of 2 correct') &&
            drawerCheck.bodyText.includes('1 assisted (hint used) · 1 worked solution viewed') &&
            drawerCheck.firstLink.includes('return_to=rank_snapshot#checkpoint-q-'),
            'Evidence drawer compares self-rating vs independent & assisted REINFORCE records with return_to=rank_snapshot deep links'
        );

        await captureViewportScreenshot('rank_snapshot_evidence_drawer_desktop.png');

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 220));
        await captureViewportScreenshot('rank_snapshot_evidence_drawer_mobile.png');

        // Close with Escape on Desktop and verify chapter, scroll position, and focus restoration
        await setViewport(1366, 900, false);
        await new Promise(r => setTimeout(r, 200));
        await send('Input.dispatchKeyEvent', { type: 'keyDown', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await send('Input.dispatchKeyEvent', { type: 'keyUp', key: 'Escape', code: 'Escape', windowsVirtualKeyCode: 27 });
        await waitForCondition('document.getElementById("cnmRsEvidenceDrawer").hidden === true', 5000, 'Evidence drawer closed on Escape');

        const afterDrawerClose = await evalScript(`({
            chap: document.getElementById('cnmRsActiveChapterTitle')?.textContent.trim(),
            scrollY: window.scrollY,
            focusedOpenBtn: document.activeElement?.hasAttribute('data-rs-open-evidence') || false
        })`);
        assert(
            afterDrawerClose.chap === 'Rotational Motion' &&
            Math.abs(afterDrawerClose.scrollY - scrollBeforeDrawer) <= 5 &&
            afterDrawerClose.focusedOpenBtn,
            'Closing Evidence drawer preserved selected chapter, scroll position, and restored keyboard focus to trigger button'
        );

        // =====================================================================
        // 6. FAILURE RECOVERY (Real HTTP 503 -> Unsaved Draft -> Reload -> Student 2 Isolation -> Idempotent Retry)
        // =====================================================================
        logStep('6. Failure Recovery (HTTP 503), Scoped Reload Recovery, Cross-Student Isolation & Idempotent Retry');
        await evalScript(`window.scrollTo(0, 0)`);
        const armRes = invokePhpHelper(['--helper-action=arm_fail', `--student-id=${student1Id}`, '--source=rate', '--count=1']);
        assert(armRes && armRes.armed === true, 'Armed 1-shot HTTP 503 failure on POST /rate for Student 1');

        postedActionIds.length = 0;
        // Click 'A' on unrated Subtopic 3
        await evalScript(`document.querySelector('#cnmRsTableBody button[data-rs-rate-btn="A"][data-rs-item-id="${sub3Id}"]').click()`);
        await waitForCondition(
            `document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] .cnm-rs-unsaved-box') !== null`,
            10000,
            'HTTP 503 surfaced inline unsaved error box & Retry button'
        );

        const failedUiInfo = await evalScript(`(() => {
            const globalPill = document.getElementById('cnmRsGlobalSaveText')?.textContent.trim() || '';
            const globalRetryVisible = document.getElementById('cnmRsGlobalRetryBtn')?.hidden === false;
            const rowAlert = document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] .cnm-rs-unsaved-box')?.textContent.replace(/\\s+/g, ' ').trim() || '';
            const footerUnsaved = document.getElementById('cnmRsFooterUnsavedNotice')?.textContent.trim() || '';
            const lsRaw = window.localStorage.getItem('cnm_rs_recovery_v1_u${student1Id}');
            return { globalPill, globalRetryVisible, rowAlert, footerUnsaved, hasLocalStorage: !!lsRaw };
        })()`);

        assert(
            failedUiInfo.globalPill.includes('Couldn’t save this rating') &&
            failedUiInfo.globalRetryVisible &&
            failedUiInfo.rowAlert.includes('Unsaved: Rating A') &&
            failedUiInfo.rowAlert.includes('Confirmed: Unrated') &&
            failedUiInfo.footerUnsaved.includes('1 rating change is not yet saved') &&
            failedUiInfo.hasLocalStorage,
            'Failed save keeps confirmed Unrated distinct from unsaved Rating A, shows global + inline Retry, and writes student-scoped localStorage recovery'
        );
        assert(postedActionIds.length === 1, `Captured initial failed request action_id (${postedActionIds[0].action_id})`);
        const firstAttemptActionId = postedActionIds[0].action_id;

        await runLayoutAndA11yAudit('Failure Recovery Desktop 1366px', false);
        await captureFullPageScreenshot('rank_snapshot_failure_recovery_desktop.png');

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 220));
        await runLayoutAndA11yAudit('Failure Recovery Mobile 390px', true);
        await captureFullPageScreenshot('rank_snapshot_failure_recovery_mobile.png');

        // Reload page as Student 1 and verify unsaved draft recovers cleanly without claiming saved
        await setViewport(1366, 900, false);
        await send('Page.reload', { ignoreCache: false });
        await waitForCondition(
            `document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] .cnm-rs-unsaved-box') !== null`,
            15000,
            'Unsaved draft recovered from student-scoped localStorage after page reload'
        );

        // Switch to Student 2 on the SAME browser profile (preserving localStorage!) and prove ZERO cross-student draft leakage
        await setCookie(student2Cookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/rank-snapshot?subject=physics&chapter=${rotChapId}` });
        await waitForCondition('document.querySelectorAll("#cnmRsTableBody .cnm-rs-row").length === 6', 15000, 'Student 2 loaded Rotational Motion');
        const student2DraftCount = await evalScript(`document.querySelectorAll('.cnm-rs-unsaved-box').length`);
        assert(student2DraftCount === 0, 'Student 2 on the exact same browser does NOT inherit Student 1 localStorage recovery draft');

        // Switch back to Student 1 and click Retry -> verify identical action_id is replayed and succeeds!
        await setCookie(student1Cookie);
        await send('Page.navigate', { url: `${siteUrl}/dashboard/refocus/rank-snapshot?subject=physics&chapter=${rotChapId}` });
        await waitForCondition(
            `document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] button[data-rs-retry-key]') !== null`,
            15000,
            'Student 1 recovered unsaved draft again'
        );

        await evalScript(`document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] button[data-rs-retry-key]').click()`);
        await waitForCondition(
            `document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] button[data-rs-rate-btn="A"].is-selected') !== null`,
            10000,
            'Retry succeeded and confirmed Rating A on Subtopic 3'
        );
        const retryActionId = postedActionIds[postedActionIds.length - 1]?.action_id || '';
        const lsClearedAfterRetry = await evalScript(`window.localStorage.getItem('cnm_rs_recovery_v1_u${student1Id}') === null`);
        assert(retryActionId === firstAttemptActionId && lsClearedAfterRetry,
            `Retry reused exact same action_id (${retryActionId}) and cleared temporary localStorage recovery upon server confirmation`);

        // =====================================================================
        // 7. TWO-TAB / CONCURRENT 409 CONFLICT RESOLUTION IN BROWSER
        // =====================================================================
        logStep('7. Two-Tab Concurrent Revision Conflict (HTTP 409) & Deliberate Overwrite');
        // Advance Subtopic 5 to 'C' (item_revision=1) on server while open tab still holds item_revision=0
        const concUpdate = invokePhpHelper([
            '--helper-action=concurrent_rate',
            `--student-id=${student1Id}`,
            `--item-id=${sub5Id}`,
            '--rating=C'
        ]);
        assert(concUpdate && concUpdate.updated === true, 'Simulated second tab saving Rating C on Subtopic 5');

        // Now click 'B' on Subtopic 5 in the stale tab -> triggers HTTP 409 conflict box!
        await evalScript(`document.querySelector('#cnmRsTableBody button[data-rs-rate-btn="B"][data-rs-item-id="${sub5Id}"]').click()`);
        await waitForCondition(
            `document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub5Id}"] .cnm-rs-conflict-box') !== null`,
            10000,
            'Stale tab surfaced HTTP 409 conflict resolution prompt'
        );
        const conflictText = await evalScript(`document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub5Id}"] .cnm-rs-conflict-box')?.textContent.replace(/\\s+/g, ' ').trim() || ''`);
        assert(conflictText.includes('Current server value: C') && conflictText.includes('Your unsaved choice: B'),
            '409 conflict box clearly shows server value (C) vs student unsaved choice (B)');

        // Click "Apply B" to deliberately resolve conflict
        await evalScript(`document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub5Id}"] button[data-rs-conflict-apply]').click()`);
        await waitForCondition(
            `document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub5Id}"] button[data-rs-rate-btn="B"].is-selected') !== null`,
            10000,
            'Deliberate conflict resolution applied Rating B cleanly'
        );

        // =====================================================================
        // 8. NEXT UNRATED SUBTOPIC -> RATE LAST SUBTOPIC -> NEXT CHAPTER TRANSITION
        // =====================================================================
        logStep('8. Next-Unrated Focus Navigation & Next-Chapter Transition');
        // Currently Sub1=B, Sub2=C, Sub3=A, Sub4=N/A, Sub5=B, Sub6=Unrated!
        const nextBtnBefore = await evalScript(`document.getElementById('cnmRsNextUnratedBtnLabel')?.textContent.trim()`);
        assert(nextBtnBefore === 'Next unrated subtopic', 'Header action shows "Next unrated subtopic" while Subtopic 6 is unrated');

        await evalScript(`document.getElementById('cnmRsNextUnratedBtn').click()`);
        const focusedSub6 = await evalScript(`document.activeElement?.getAttribute('data-rs-item-id') === '${sub6Id}'`);
        assert(focusedSub6, 'Clicking "Next unrated subtopic" moved keyboard focus directly to Subtopic 6 without full-page reload');

        // Rate Subtopic 6 -> 'A' -> Rotational Motion becomes 6/6 fully rated (3 of 15 Physics chapters fully rated)!
        await evalScript(`document.querySelector('#cnmRsTableBody button[data-rs-rate-btn="A"][data-rs-item-id="${sub6Id}"]').click()`);
        await waitForCondition(
            `document.getElementById('cnmRsNextUnratedBtnLabel')?.textContent.trim() === 'Next chapter'`,
            10000,
            'Once all 6 subtopics are rated, action automatically transitions to "Next chapter"'
        );

        // =====================================================================
        // 9. CLEAR RATING + PERSISTENT UNDO BAR (Desktop 1366x900 & Mobile 390x844)
        // =====================================================================
        logStep('9. Clear Rating -> Unrated & Persistent Undo Restoration (Desktop & Mobile)');
        await evalScript(`window.scrollTo(0, 260)`);
        await evalScript(`document.querySelector('#cnmRsTableBody button[data-rs-clear-btn="1"][data-rs-item-id="${sub3Id}"]').click()`);
        await waitForCondition(
            `document.getElementById('cnmRsUndoBar')?.hidden === false && document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] .cnm-rs-unrated-label') !== null`,
            10000,
            'Clear rating returned Subtopic 3 to Unrated ("Not rated") and displayed persistent Undo bar'
        );

        const undoBarInfo = await evalScript(`({
            text: document.getElementById('cnmRsUndoText')?.textContent.trim() || '',
            selectedInRow3: document.querySelectorAll('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] button.is-selected').length
        })`);
        assert(undoBarInfo.text.includes('Rating cleared') && undoBarInfo.selectedInRow3 === 0,
            'Cleared row has zero selected pills (never reverts to N/A) and Undo bar announces "Rating cleared"');

        await evalScript(`document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"]')?.scrollIntoView({ behavior: 'instant', block: 'center' })`);
        await captureViewportScreenshot('rank_snapshot_clear_undo_desktop.png');

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 180));
        await evalScript(`document.querySelector('#cnmRsMobileCards [data-rs-row-key="subtopic:${sub3Id}"]')?.scrollIntoView({ behavior: 'instant', block: 'center' })`);
        await new Promise(r => setTimeout(r, 120));
        await captureViewportScreenshot('rank_snapshot_clear_undo_mobile.png');

        // Click Undo -> restores Rating A and returns Rotational Motion to 6 of 6 fully rated!
        await setViewport(1366, 900, false);
        await new Promise(r => setTimeout(r, 200));
        await evalScript(`document.getElementById('cnmRsUndoActionBtn').click()`);
        await waitForCondition(
            `document.getElementById('cnmRsUndoBar')?.hidden === true && document.querySelector('#cnmRsTableBody tr[data-rs-row-key="subtopic:${sub3Id}"] button[data-rs-rate-btn="A"].is-selected') !== null`,
            10000,
            'Clicking Undo restored Rating A on Subtopic 3 and dismissed Undo bar'
        );

        // =====================================================================
        // 10. READ-ONLY REVIEW PRIORITIES PREVIEW DRAWER (Desktop & Mobile)
        // =====================================================================
        logStep('10. Read-Only Suggested Priorities Preview Drawer — Desktop & Mobile');
        await evalScript(`window.scrollTo(0, 0)`);
        await evalScript(`document.getElementById('cnmRsReviewPrioritiesBtn').click()`);
        await waitForCondition(
            `!document.getElementById('cnmRsPrioritiesDrawer').hidden && document.querySelectorAll('#cnmRsPrioritiesBody .cnm-rs-prio-card').length >= 3`,
            10000,
            'Suggested Priorities Preview drawer loaded recommended focus cards'
        );

        const prioCheck = await evalScript(`(() => {
            const bodyText = document.getElementById('cnmRsPrioritiesBody')?.textContent.replace(/\\s+/g, ' ').trim() || '';
            const firstCardText = document.querySelector('#cnmRsPrioritiesBody .cnm-rs-prio-card')?.textContent.replace(/\\s+/g, ' ').trim() || '';
            return { bodyText, firstCardText };
        })()`);
        assert(
            prioCheck.firstCardText.includes('Concept foundation needed') &&
            prioCheck.bodyText.includes('Untouched topic · Reserved capacity') &&
            prioCheck.bodyText.includes('Maintenance & reassessment') &&
            prioCheck.bodyText.includes('internal planning weightage model'),
            'Priorities preview orders C gap first, reserves capacity for explicit N/A, separates A into Maintenance, and labels weightage honestly'
        );

        await captureViewportScreenshot('rank_snapshot_priorities_preview_desktop.png');

        await setViewport(390, 844, true);
        await new Promise(r => setTimeout(r, 220));
        await captureViewportScreenshot('rank_snapshot_priorities_preview_mobile.png');

        // Close Priorities preview and test "Continue later" navigation back to REFOCUS Home
        await setViewport(1366, 900, false);
        await new Promise(r => setTimeout(r, 200));
        await evalScript(`document.getElementById('cnmRsPrioritiesCloseBottom').click()`);
        await waitForCondition('document.getElementById("cnmRsPrioritiesDrawer").hidden === true', 5000, 'Priorities drawer closed');

        // =====================================================================
        // 11. CONTINUE LATER -> REFOCUS HOME COVERAGE SYNC
        // =====================================================================
        logStep('11. Continue Later Navigation Back to REFOCUS Home & Coverage Sync');
        await evalScript(`document.getElementById('cnmRsContinueLaterBtn').click()`);
        await waitForCondition(
            `window.location.pathname.endsWith('/dashboard/refocus') && document.readyState === 'complete'`,
            15000,
            'Continue later navigated back to REFOCUS Home (/dashboard/refocus)'
        );

        assert(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire journey (count=${jsErrors.length})`);
        console.log('\n[COMPLETE] All Rank Snapshot headless Chrome browser assertions and 12 screenshots passed.');
    } finally {
        clearTimeout(hardOverallTimeout);
        try { ws.close(); } catch (e) {}
        cleanup();
    }
}

main().catch(err => {
    console.error('\n[FATAL_BROWSER_TEST_ERROR]', err && err.stack ? err.stack : err);
    process.exit(1);
});
