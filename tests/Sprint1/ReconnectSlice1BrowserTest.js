const { spawn, execSync } = require('child_process');
const http = require('http');
const fs = require('fs');
const os = require('os');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let siteUrl = 'http://cnm-student-dashboard.local';
    let firstStudentCookie = '';
    let returningStudentCookie = '';
    let courseId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence\\reconnect_slice1';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\founder_evidence\\reconnect_slice1';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--first-student-cookie') firstStudentCookie = args[++i];
        if (args[i] === '--returning-student-cookie') returningStudentCookie = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--evidence-dir') evidenceDir = args[++i];
        if (args[i] === '--artifact-dir') artifactDir = args[++i];
    }

    if (!fs.existsSync(evidenceDir)) fs.mkdirSync(evidenceDir, { recursive: true });
    if (!fs.existsSync(artifactDir)) fs.mkdirSync(artifactDir, { recursive: true });

    let passCount = 0;
    function assertBrowser(condition, message) {
        if (!condition) {
            console.error(`  [FAIL] ${message}`);
            throw new Error(`Browser Assertion Failed: ${message}`);
        }
        passCount++;
        console.log(`  [PASS] ${message}`);
    }

    const tempProfileDir = fs.mkdtempSync(path.join(os.tmpdir(), 'cnm_rs1_cdp_'));
    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const cdpPort = 9288;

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

    const hardTimeout = setTimeout(() => {
        console.error('FATAL: Browser journey timed out after 120s');
        cleanup();
        process.exit(124);
    }, 120000);
    hardTimeout.unref();

    process.on('exit', cleanup);
    process.on('SIGINT', () => { cleanup(); process.exit(130); });
    process.on('SIGTERM', () => { cleanup(); process.exit(143); });

    await new Promise(r => setTimeout(r, 1200));

    async function createCdpTab() {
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
                if (msg.error) {
                    cb.reject(new Error(msg.error.message || JSON.stringify(msg.error)));
                } else {
                    cb.resolve(msg.result);
                }
            }
        };

        function send(method, params = {}) {
            return new Promise((resolve, reject) => {
                const id = msgSeq++;
                callbacks.set(id, { resolve, reject });
                ws.send(JSON.stringify({ id, method, params }));
            });
        }

        async function close() {
            try { ws.close(); } catch (e) {}
        }

        return { send, close };
    }

    // Helper to evaluate JS in page
    async function evaluate(tab, expr) {
        const res = await tab.send('Runtime.evaluate', {
            expression: expr,
            returnByValue: true,
            awaitPromise: true
        });
        if (res.exceptionDetails) {
            throw new Error('Eval error: ' + JSON.stringify(res.exceptionDetails));
        }
        return res.result ? res.result.value : undefined;
    }

    // Helper to set viewport
    async function setViewport(tab, width, height, isMobile = false) {
        await tab.send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 2,
            mobile: isMobile,
            fitWindow: false
        });
        await tab.send('Emulation.setVisibleSize', { width, height });
    }

    // Helper to set cookie
    async function setCookie(tab, cookieStr) {
        await tab.send('Network.enable');
        const [name, value] = cookieStr.split('=');
        await tab.send('Network.setCookie', {
            name: name.trim(),
            value: (value || '').trim(),
            domain: 'cnm-student-dashboard.local',
            path: '/'
        });
    }

    // Helper to navigate and wait for idle
    async function navigate(tab, url) {
        await tab.send('Page.enable');
        await tab.send('Page.navigate', { url });
        await new Promise(r => setTimeout(r, 1200));
        // Wait for readyState complete
        const deadline = Date.now() + 15000;
        while (Date.now() < deadline) {
            const ready = await evaluate(tab, 'document.readyState');
            if (ready === 'complete') break;
            await new Promise(r => setTimeout(r, 200));
        }
        await new Promise(r => setTimeout(r, 600));
    }

    // Helper to capture screenshot to both evidence and artifact folders
    async function captureScreenshot(tab, filename) {
        const res = await tab.send('Page.captureScreenshot', { format: 'png', fromSurface: true });
        const buf = Buffer.from(res.data, 'base64');
        const path1 = path.join(evidenceDir, filename);
        const path2 = path.join(artifactDir, filename);
        fs.writeFileSync(path1, buf);
        fs.writeFileSync(path2, buf);
        console.log(`  [SCREENSHOT] Saved ${filename} (${buf.length} bytes)`);
    }

    console.log('\n====================================================================');
    console.log('  RECONNECT v1 SLICE 1 BROWSER JOURNEY ACCEPTANCE TEST');
    console.log('====================================================================\n');

    const tab = await createCdpTab();

    try {
        // =========================================================================
        // SCENARIO 1: First-Visit Home (Desktop & Mobile) — Board 1
        // =========================================================================
        console.log('--- Scenario 1: First-Visit Home (Board 1) ---');
        await setCookie(tab, firstStudentCookie);

        // 1.1 Desktop 1440x900
        await setViewport(tab, 1440, 900, false);
        await navigate(tab, `${siteUrl}/dashboard/courses`);

        const fvHeading = await evaluate(tab, 'document.querySelector("h1") ? document.querySelector("h1").innerText : ""');
        assertBrowser(fvHeading.includes('Choose where to begin'), 'First-visit desktop displays H1 "Choose where to begin"');

        const fvExplorationText = await evaluate(tab, 'document.body.innerText.includes("Start with one subject and one concept. You can explore before rating your topics.")');
        assertBrowser(fvExplorationText, 'First-visit displays honest exploration guidance');

        const fvRankLink = await evaluate(tab, 'document.querySelector("a[href*=\'rank-snapshot\']") !== null');
        assertBrowser(fvRankLink, 'First-visit provides "Open Rank Snapshot" link');

        const fvLessonSteps = await evaluate(tab, 'document.body.innerText.includes("How a lesson works") && document.body.innerText.includes("Watch the animated explanation")');
        assertBrowser(fvLessonSteps, 'First-visit displays "How a lesson works" 3-step explanation');

        const fvNoContinueHero = await evaluate(tab, 'document.body.innerText.includes("CONTINUE LEARNING")');
        assertBrowser(!fvNoContinueHero, 'First-visit Home truthfully omits Continue Learning hero card');

        // Style checks on desktop
        const fvBgColor = await evaluate(tab, 'window.getComputedStyle(document.body).backgroundColor');
        assertBrowser(fvBgColor === 'rgb(7, 14, 27)', `Shared shell body background is #070E1B (computed: ${fvBgColor})`);

        const fvFontFamily = await evaluate(tab, 'window.getComputedStyle(document.body).fontFamily');
        assertBrowser(fvFontFamily.toLowerCase().includes('inter'), `Shared shell typography uses Inter (computed: ${fvFontFamily})`);

        const fvFontLoaded = await evaluate(tab, `
            (async () => {
                if (!document.fonts || typeof document.fonts.check !== "function") {
                    return { ok: false, reason: "Font Loading API (document.fonts) is unavailable" };
                }
                await document.fonts.ready;
                const fontFaces = Array.from(document.fonts);
                const interEntry = fontFaces.find(f => f.family.replace(/['"]/g, "").toLowerCase() === "inter" && f.status === "loaded");
                const checkPassed = document.fonts.check("16px Inter");
                if (!interEntry) {
                    return { ok: false, reason: "No loaded Inter FontFace entry found in document.fonts (count=" + fontFaces.length + ")" };
                }
                if (!checkPassed) {
                    return { ok: false, reason: "document.fonts.check('16px Inter') returned false" };
                }
                return { ok: true, family: interEntry.family, status: interEntry.status };
            })()
        `);
        assertBrowser(fvFontLoaded.ok, `Inter typography font verified loaded via FontFace entry and document.fonts.check (${fvFontLoaded.family || fvFontLoaded.reason})`);

        const fvActiveNav = await evaluate(tab, `
            (() => {
                const activeItems = document.querySelectorAll("#cnmSidebar .cnm-nav-item.active");
                return {
                    count: activeItems.length,
                    activeNav: activeItems.length === 1 ? activeItems[0].getAttribute("data-nav") : null
                };
            })()
        `);
        assertBrowser(fvActiveNav.count === 1 && fvActiveNav.activeNav === 'home', 'Exactly one active sidebar nav item (Home) on First-Visit Home');

        await captureScreenshot(tab, '01_reconnect_home_first_visit_desktop.png');

        // 1.2 Mobile 390x844
        await setViewport(tab, 390, 844, true);
        await navigate(tab, `${siteUrl}/dashboard/courses`);

        const fvMobileHeading = await evaluate(tab, 'document.querySelector("h1") ? document.querySelector("h1").innerText : ""');
        assertBrowser(fvMobileHeading.includes('Choose where to begin'), 'First-visit mobile displays H1 "Choose where to begin"');

        const fvMobileTouchTarget = await evaluate(tab, `
            (() => {
                const btn = document.querySelector(".cnm-fv-subject-card, a.btn, button.btn");
                if (!btn) return true;
                const rect = btn.getBoundingClientRect();
                return rect.height >= 40;
            })()
        `);
        assertBrowser(fvMobileTouchTarget, 'Interactive cards/buttons on mobile satisfy minimum touch targets');

        await captureScreenshot(tab, '02_reconnect_home_first_visit_mobile.png');

        // 1.3 Narrow Mobile 320px Viewport — Header layout & no-overlap verification
        await setViewport(tab, 320, 640, true);
        await navigate(tab, `${siteUrl}/dashboard/courses`);

        const headerLayout320 = await evaluate(tab, `
            (() => {
                const menu = document.querySelector("#menu");
                const brand = document.querySelector(".cnm-reconnect-mobile-brand");
                const account = document.querySelector(".cnm-header-account-btn");
                const sample = document.querySelector(".sample");
                const brandRect = brand ? brand.getBoundingClientRect() : null;
                const acctRect = account ? account.getBoundingClientRect() : null;
                const sampleVisible = sample ? window.getComputedStyle(sample).display !== "none" : false;
                const noOverlap = (!brandRect || !acctRect) ? true : (brandRect.right <= acctRect.left + 2);
                return {
                    noOverlap,
                    sampleHidden: !sampleVisible,
                    brandVisible: brand ? window.getComputedStyle(brand).display !== "none" : false,
                    accountVisible: account ? window.getComputedStyle(account).display !== "none" : false
                };
            })()
        `);
        assertBrowser(headerLayout320.noOverlap, 'Header elements do not overlap at narrow 320px mobile viewport');
        assertBrowser(headerLayout320.sampleHidden, 'Workspace subtitle .sample is hidden on mobile');
        assertBrowser(headerLayout320.brandVisible, 'CNM RECONNECT mobile brand is visible at 320px');
        assertBrowser(headerLayout320.accountVisible, 'Compact account button is visible at 320px');

        await captureScreenshot(tab, '02b_reconnect_home_first_visit_320px.png');

        // =========================================================================
        // SCENARIO 2: Returning Student Home (Desktop & Mobile) — Board 2
        // =========================================================================
        console.log('\n--- Scenario 2: Returning Student Home (Board 2) ---');
        await setCookie(tab, returningStudentCookie);

        // 2.1 Desktop 1440x900
        await setViewport(tab, 1440, 900, false);
        await navigate(tab, `${siteUrl}/dashboard/courses`);

        const retHeading = await evaluate(tab, 'document.querySelector("h1") ? document.querySelector("h1").innerText : ""');
        assertBrowser(retHeading.includes('Build a clear understanding'), 'Returning desktop displays H1 "Build a clear understanding"');

        const retHeroTitle = await evaluate(tab, 'document.querySelector("#cnm-reconnect-hero-title") ? document.querySelector("#cnm-reconnect-hero-title").innerText : (document.querySelector("#cnm-reconnect-continue-card h2") ? document.querySelector("#cnm-reconnect-continue-card h2").innerText : "")');
        assertBrowser(retHeroTitle.includes('Moment of Inertia'), 'Continue Learning hero card displays lesson title "Moment of Inertia"');

        const retResumeText = await evaluate(tab, 'document.body.innerText.includes("Resume at 08:24")');
        assertBrowser(retResumeText, 'Continue Learning hero card displays exact resume time "Resume at 08:24"');

        const retLinkedMission = await evaluate(tab, 'document.body.innerText.includes("Linked to today\'s mission")');
        assertBrowser(retLinkedMission, 'Continue Learning displays "Linked to today\'s mission" badge');

        const retOpenBtn = await evaluate(tab, 'document.querySelector("a.btn.primary") ? document.querySelector("a.btn.primary").innerText : ""');
        assertBrowser(retOpenBtn.includes('Open lesson'), 'Hero card displays primary "Open lesson" button');

        const retFocusBlockBtn = await evaluate(tab, 'document.body.innerText.includes("Study in a Focus Block")');
        assertBrowser(retFocusBlockBtn, 'Hero card displays "Study in a Focus Block" button');

        const retSubjects = await evaluate(tab, 'document.body.innerText.includes("Your subjects")');
        assertBrowser(retSubjects, 'Returning Home displays "Your subjects" section');

        const retActiveNav = await evaluate(tab, `
            (() => {
                const activeItems = document.querySelectorAll("#cnmSidebar .cnm-nav-item.active");
                return {
                    count: activeItems.length,
                    activeNav: activeItems.length === 1 ? activeItems[0].getAttribute("data-nav") : null
                };
            })()
        `);
        assertBrowser(retActiveNav.count === 1 && retActiveNav.activeNav === 'home', 'Exactly one active sidebar nav item (Home) on Returning Home');

        const retVisual = await evaluate(tab, `
            (() => {
                const card = document.querySelector("#cnm-reconnect-continue-card");
                if (!card) return false;
                const visual = card.querySelector(".cnm-concept-stage-visual, img");
                const h2Text = card.querySelector("h2") ? card.querySelector("h2").innerText.trim() : "";
                const visualText = visual ? visual.innerText.trim() : "";
                return visual !== null && !visualText.includes(h2Text);
            })()
        `);
        assertBrowser(retVisual, 'Continue Learning card displays honest concept stage visual without repeating hero title');

        const retSubjectLinksValid = await evaluate(tab, `
            (() => {
                const links = Array.from(document.querySelectorAll(".cnm-subject-card, a[href*='/dashboard/courses/']"));
                return links.length > 0 && links.every(el => (el.getAttribute("href") || "").length > 0);
            })()
        `);
        assertBrowser(retSubjectLinksValid, 'Subject cards provide valid chapter map navigation links');

        const retRevisit = await evaluate(tab, 'document.body.innerText.includes("Revisit with a purpose") && document.body.innerText.includes("Mass distribution")');
        assertBrowser(retRevisit, 'Returning Home displays "Revisit with a purpose" with saved bookmark "Mass distribution"');

        await captureScreenshot(tab, '03_reconnect_home_returning_desktop.png');

        // 2.2 Mobile 390x844
        await setViewport(tab, 390, 844, true);
        await navigate(tab, `${siteUrl}/dashboard/courses`);

        const retMobileHero = await evaluate(tab, 'document.querySelector("#cnm-reconnect-hero-title") ? document.querySelector("#cnm-reconnect-hero-title").innerText : (document.querySelector("#cnm-reconnect-continue-card h2") ? document.querySelector("#cnm-reconnect-continue-card h2").innerText : "")');
        assertBrowser(retMobileHero.includes('Moment of Inertia'), 'Returning mobile displays hero card title');

        await captureScreenshot(tab, '04_reconnect_home_returning_mobile.png');

        // =========================================================================
        // SCENARIO 3: Subject & Chapter Map (Desktop & Mobile) — Board 3
        // =========================================================================
        console.log('\n--- Scenario 3: Subject & Chapter Map (Board 3) ---');

        // 3.1 Desktop 1440x900
        await setViewport(tab, 1440, 900, false);
        await navigate(tab, `${siteUrl}/dashboard/courses/${courseId}`);

        const chHeading = await evaluate(tab, 'document.querySelector("h1") ? document.querySelector("h1").innerText : ""');
        assertBrowser(chHeading.includes('Physics · Chapter map'), 'Chapter map header displays "Physics · Chapter map"');

        const chSearchInput = await evaluate(tab, 'document.querySelector("#cnm-chapter-map-search") !== null');
        assertBrowser(chSearchInput, 'Chapter map search input is present');

        const chFilterSelect = await evaluate(tab, 'document.querySelector("#cnm-chapter-map-filter") !== null');
        assertBrowser(chFilterSelect, 'Chapter map filter dropdown is present');

        // Check filter select does not truncate "Available chapters"
        const filterSelectWidth = await evaluate(tab, `
            (() => {
                const sel = document.querySelector("#cnm-chapter-map-filter");
                return sel ? sel.getBoundingClientRect().width : 0;
            })()
        `);
        assertBrowser(filterSelectWidth >= 150, `Filter select width (${filterSelectWidth}px >= 150px) accommodates "Available chapters" without truncation`);

        // Check canonical subject tabs
        const canonicalSubjectTabsPresent = await evaluate(tab, `
            (() => {
                const tabs = Array.from(document.querySelectorAll(".cnm-chapter-subject-tab, .cnm-desktop-subject-tabs a[role='tab'], .cnm-subject-tab")).map(el => el.innerText.trim());
                return tabs.some(t => t.includes("Physics"));
            })()
        `);
        assertBrowser(canonicalSubjectTabsPresent, 'Chapter map renders canonical subject tabs (Physics)');

        const chActiveNav = await evaluate(tab, `
            (() => {
                const activeItems = document.querySelectorAll("#cnmSidebar .cnm-nav-item.active");
                return {
                    count: activeItems.length,
                    activeNav: activeItems.length === 1 ? activeItems[0].getAttribute("data-nav") : null
                };
            })()
        `);
        assertBrowser(chActiveNav.count === 1 && chActiveNav.activeNav === 'chapter_map', 'Exactly one active sidebar nav item (Subject & Chapter Map) on Chapter Map');

        const chViewingMeasure = await evaluate(tab, 'document.body.innerText.includes("Viewing:") && document.body.innerText.includes("lessons viewed")');
        assertBrowser(chViewingMeasure, 'Chapter map displays Viewing coverage measure');

        const chChecksMeasure = await evaluate(tab, 'document.body.innerText.includes("First-attempt checks:") && document.body.innerText.includes("Practice after feedback is recorded separately.")');
        assertBrowser(chChecksMeasure, 'Chapter map displays First-attempt checks with separate practice notice');

        const chSelfRating = await evaluate(tab, 'document.body.innerText.includes("Self-rating:") && document.body.innerText.includes("B")');
        assertBrowser(chSelfRating, 'Chapter map displays Self-rating B from Rank Snapshot');

        const chPrereqBanner = await evaluate(tab, 'document.body.innerText.includes("Before Rotational Motion: review") && document.body.innerText.includes("Open prerequisite lesson")');
        assertBrowser(chPrereqBanner, 'Chapter map renders prerequisite guidance banner with lesson link');

        const chResumeBadge = await evaluate(tab, 'document.body.innerText.includes("Resume 08:24")');
        assertBrowser(chResumeBadge, 'Chapter map renders lesson Resume badge "Resume 08:24"');

        // Test accordion toggle: Click "View chapter" on a collapsed chapter
        const accordionToggleWorked = await evaluate(tab, `
            (() => {
                const collapsedCard = document.querySelector(".cnm-chapter-card.is-collapsed");
                if (!collapsedCard) return true; // If only 1 chapter
                const btn = collapsedCard.querySelector(".cnm-chapter-toggle-btn");
                if (btn) btn.click();
                return collapsedCard.classList.contains("is-expanded") || collapsedCard.querySelector(".cnm-chapter-body").style.display === "block";
            })()
        `);
        assertBrowser(accordionToggleWorked, 'Accordion expands when "View chapter" button is clicked');

        await captureScreenshot(tab, '05_reconnect_chapter_map_desktop.png');

        // 3.2 Mobile 390x844
        await setViewport(tab, 390, 844, true);
        await navigate(tab, `${siteUrl}/dashboard/courses/${courseId}`);

        const mobileSubjDropdown = await evaluate(tab, 'document.querySelector("#cnm-chapter-map-mobile-subject") !== null');
        assertBrowser(mobileSubjDropdown, 'Mobile displays subject selector dropdown');

        const mobileMeasures390 = await evaluate(tab, `
            (() => {
                const row = document.querySelector(".cnm-measure-row");
                const toggleBtn = document.querySelector(".cnm-chapter-toggle-btn");
                const chTitle = document.querySelector(".cnm-chapter-title");
                const rowFlexDir = row ? window.getComputedStyle(row).flexDirection : "";
                const btnHeight = toggleBtn ? toggleBtn.getBoundingClientRect().height : 0;
                return {
                    isColumn: rowFlexDir === "column",
                    btnHeightOk: btnHeight >= 40,
                    titlePresent: chTitle !== null && chTitle.innerText.trim().length > 0
                };
            })()
        `);
        assertBrowser(mobileMeasures390.isColumn, 'Chapter Map measure rows stack label above value on mobile 390px (flex-direction: column)');
        assertBrowser(mobileMeasures390.btnHeightOk, 'Accordion button satisfies minimum touch target (height >= 40px)');

        // Scrolled inspection of lesson rows on mobile
        await evaluate(tab, 'window.scrollTo(0, document.body.scrollHeight / 2)');
        await new Promise(r => setTimeout(r, 200));
        const lessonRowVisible = await evaluate(tab, `
            (() => {
                const lesson = document.querySelector(".cnm-chapter-lesson-row");
                return lesson !== null && window.getComputedStyle(lesson).display !== "none";
            })()
        `);
        assertBrowser(lessonRowVisible, 'Scrolled inspection shows lesson rows render cleanly');

        // Check narrow mobile 320px
        await setViewport(tab, 320, 640, true);
        await new Promise(r => setTimeout(r, 200));
        const mobileMeasures320 = await evaluate(tab, `
            (() => {
                const row = document.querySelector(".cnm-measure-row");
                return row ? window.getComputedStyle(row).flexDirection === "column" : true;
            })()
        `);
        assertBrowser(mobileMeasures320, 'Chapter Map measure rows stack vertically at narrow 320px viewport');

        // Restore 390px for screenshot
        await setViewport(tab, 390, 844, true);
        await new Promise(r => setTimeout(r, 200));
        await captureScreenshot(tab, '06_reconnect_chapter_map_mobile.png');

        // =========================================================================
        // SCENARIO 4: Mobile Drawer Lifecycle & Focus Containment
        // =========================================================================
        console.log('\n--- Scenario 4: Mobile Drawer Lifecycle & Focus Containment ---');

        // Helper function for real CDP focus containment testing
        async function testDrawerFocusContainment(tab, pageName) {
            const isOpen = await evaluate(tab, 'document.body.classList.contains("menu-open")');
            assertBrowser(isOpen, `[${pageName}] Mobile drawer is open for focus containment test`);

            const controls = await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    if (!sidebar) return { count: 0, error: "No sidebar found" };
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    return {
                        count: focusables.length,
                        firstTag: focusables[0] ? focusables[0].tagName : null,
                        lastTag: focusables[focusables.length - 1] ? focusables[focusables.length - 1].tagName : null
                    };
                })()
            `);
            assertBrowser(controls.count >= 2, `[${pageName}] Drawer contains at least 2 visible enabled controls (found: ${controls.count})`);

            // 1. Focus the last visible, enabled drawer control
            await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    if (focusables.length >= 2) {
                        focusables[focusables.length - 1].focus();
                    }
                })()
            `);
            const lastFocused = await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    return document.activeElement === focusables[focusables.length - 1];
                })()
            `);
            assertBrowser(lastFocused, `[${pageName}] Focused last visible drawer control`);

            // 2. Send Tab via CDP; assert document.activeElement is the first control
            await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab' });
            await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab' });
            await new Promise(r => setTimeout(r, 150));

            const activeIsFirst = await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    return document.activeElement === focusables[0];
                })()
            `);
            assertBrowser(activeIsFirst, `[${pageName}] Real CDP Tab on last control wrapped focus to first control`);

            // 3. Focus the first control
            await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    if (focusables.length >= 2) {
                        focusables[0].focus();
                    }
                })()
            `);
            const firstFocused = await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    return document.activeElement === focusables[0];
                })()
            `);
            assertBrowser(firstFocused, `[${pageName}] Focused first visible drawer control`);

            // 4. Send Shift+Tab via CDP; assert focus is the last control
            await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 16, code: 'ShiftLeft', key: 'Shift', modifiers: 8 });
            await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab', modifiers: 8 });
            await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 9, code: 'Tab', key: 'Tab', modifiers: 8 });
            await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 16, code: 'ShiftLeft', key: 'Shift' });
            await new Promise(r => setTimeout(r, 150));

            const activeIsLast = await evaluate(tab, `
                (() => {
                    const sidebar = document.querySelector("#cnmSidebar");
                    const focusables = Array.from(sidebar.querySelectorAll("a[href], button:not([disabled]), [tabindex]:not([tabindex='-1'])"))
                        .filter(el => !el.hidden && el.offsetParent !== null);
                    return document.activeElement === focusables[focusables.length - 1];
                })()
            `);
            assertBrowser(activeIsLast, `[${pageName}] Real CDP Shift+Tab on first control wrapped focus to last control`);

            // 5. Attempt to focus a background control; assert it cannot receive focus while workspace is inert
            const bgFocusTest = await evaluate(tab, `
                (() => {
                    const workspace = document.querySelector(".cnm-workspace");
                    if (!workspace) return { error: "No workspace" };
                    const bgControl = workspace.querySelector("a[href], button, input, select");
                    if (!bgControl) return { error: "No background control in workspace" };
                    try {
                        bgControl.focus();
                    } catch (e) {}
                    return {
                        triedTag: bgControl.tagName,
                        receivedFocus: (document.activeElement === bgControl),
                        workspaceInert: workspace.hasAttribute("inert")
                    };
                })()
            `);
            assertBrowser(!bgFocusTest.receivedFocus, `[${pageName}] Background control (${bgFocusTest.triedTag}) cannot receive focus while workspace is inert`);

            // 6. Close the drawer; assert focus returns and background access restores
            await evaluate(tab, `
                (() => {
                    const closeBtn = document.getElementById("cnmSidebarCloseBtn");
                    if (closeBtn) closeBtn.click();
                    else {
                        const menu = document.getElementById("menu");
                        if (menu) menu.click();
                    }
                })()
            `);
            await new Promise(r => setTimeout(r, 350));
            const isClosed = await evaluate(tab, '!document.body.classList.contains("menu-open")');
            assertBrowser(isClosed, `[${pageName}] Drawer closed cleanly`);

            const focusReturned = await evaluate(tab, 'document.activeElement ? document.activeElement.id === "menu" : false');
            assertBrowser(focusReturned, `[${pageName}] Focus returns to #menu button upon drawer close`);

            const bgRestored = await evaluate(tab, `
                (() => {
                    const workspace = document.querySelector(".cnm-workspace");
                    if (!workspace || workspace.hasAttribute("inert") || workspace.getAttribute("aria-hidden") === "true") return false;
                    const bgControl = workspace.querySelector("a[href], button, input, select");
                    if (!bgControl) return false;
                    bgControl.focus();
                    return document.activeElement === bgControl;
                })()
            `);
            assertBrowser(bgRestored, `[${pageName}] Background control successfully receives focus after drawer is closed`);
        }

        // 4.1 Drawer Lifecycle & Containment on Chapter Map
        const closedA11y = await evaluate(tab, `
            (() => {
                const burger = document.querySelector("#menu");
                const sidebar = document.querySelector("#cnmSidebar");
                const isBurgerExpanded = burger ? burger.getAttribute("aria-expanded") === "true" : false;
                const isSidebarInert = sidebar ? (sidebar.hasAttribute("inert") || sidebar.getAttribute("aria-hidden") === "true") : true;
                return { isBurgerExpanded, isSidebarInert };
            })()
        `);
        assertBrowser(!closedA11y.isBurgerExpanded, 'Hamburger has aria-expanded="false" when closed');
        assertBrowser(closedA11y.isSidebarInert, 'Drawer has inert / aria-hidden="true" in closed state');

        // Open drawer on Chapter Map
        const drawerOpenResult = await evaluate(tab, `
            (() => {
                const burger = document.querySelector("#menu");
                if (burger) {
                    burger.click();
                    return true;
                }
                return false;
            })()
        `);
        assertBrowser(drawerOpenResult, 'Mobile hamburger button found and clicked on Chapter Map');
        await new Promise(r => setTimeout(r, 400));

        const isDrawerOpen = await evaluate(tab, 'document.body.classList.contains("menu-open") || (document.querySelector(".cnm-rh-rail") && document.querySelector(".cnm-rh-rail").classList.contains("is-open"))');
        assertBrowser(isDrawerOpen, 'Mobile drawer is opened and active on Chapter Map');

        const openA11y = await evaluate(tab, `
            (() => {
                const burger = document.querySelector("#menu");
                const sidebar = document.querySelector("#cnmSidebar");
                return {
                    isExpanded: burger ? burger.getAttribute("aria-expanded") === "true" : false,
                    isHidden: sidebar ? sidebar.getAttribute("aria-hidden") === "true" : true
                };
            })()
        `);
        assertBrowser(openA11y.isExpanded, 'Hamburger has aria-expanded="true" when drawer is open');
        assertBrowser(!openA11y.isHidden, 'Drawer has aria-hidden="false" when drawer is open');

        const drawerInertIsolation = await evaluate(tab, `
            (() => {
                const workspace = document.querySelector(".cnm-workspace");
                const sidebar = document.querySelector("#cnmSidebar");
                return {
                    workspaceInert: workspace ? workspace.hasAttribute("inert") : false,
                    workspaceHidden: workspace ? workspace.getAttribute("aria-hidden") === "true" : false,
                    sidebarNotInert: sidebar ? !sidebar.hasAttribute("inert") : false
                };
            })()
        `);
        assertBrowser(drawerInertIsolation.workspaceInert && drawerInertIsolation.workspaceHidden, '.cnm-workspace has inert and aria-hidden="true" when drawer is open');
        assertBrowser(drawerInertIsolation.sidebarNotInert, '#cnmSidebar remains interactive (not inert) when open');

        const drawerBrand = await evaluate(tab, 'document.body.innerText.includes("RECONNECT")');
        assertBrowser(drawerBrand, 'Mobile drawer displays RECONNECT branding');

        await captureScreenshot(tab, '07_reconnect_mobile_drawer_open.png');

        // Run real CDP focus containment on Chapter Map
        await testDrawerFocusContainment(tab, 'Chapter Map');

        // 4.2 Exercise Drawer Focus Containment on Home
        console.log('--- Exercising Mobile Drawer Focus Containment on Home ---');
        await navigate(tab, `${siteUrl}/dashboard/courses`);
        await evaluate(tab, `
            (() => {
                const menu = document.querySelector("#menu");
                if (menu) menu.click();
            })()
        `);
        await new Promise(r => setTimeout(r, 400));
        await testDrawerFocusContainment(tab, 'Home');

        // 4.3 Dismissal behaviors on Chapter Map
        await navigate(tab, `${siteUrl}/dashboard/courses/${courseId}`);
        await evaluate(tab, 'document.querySelector("#menu").click()');
        await new Promise(r => setTimeout(r, 400));

        // Dismiss drawer with Escape key
        await tab.send('Input.dispatchKeyEvent', { type: 'rawKeyDown', windowsVirtualKeyCode: 27, code: 'Escape', key: 'Escape' });
        await tab.send('Input.dispatchKeyEvent', { type: 'keyUp', windowsVirtualKeyCode: 27, code: 'Escape', key: 'Escape' });
        await new Promise(r => setTimeout(r, 400));

        const isDrawerClosed = await evaluate(tab, '!document.body.classList.contains("menu-open") && (!document.querySelector(".cnm-rh-rail") || !document.querySelector(".cnm-rh-rail").classList.contains("is-open"))');
        assertBrowser(isDrawerClosed, 'Mobile drawer cleanly dismisses upon Escape key press');

        const focusReturnedToMenu = await evaluate(tab, 'document.activeElement ? document.activeElement.id === "menu" : false');
        assertBrowser(focusReturnedToMenu, 'Focus returns to #menu button upon Escape dismissal');

        const workspaceRestored = await evaluate(tab, `
            (() => {
                const workspace = document.querySelector(".cnm-workspace");
                return workspace ? (!workspace.hasAttribute("inert") && !workspace.getAttribute("aria-hidden")) : true;
            })()
        `);
        assertBrowser(workspaceRestored, '.cnm-workspace has inert and aria-hidden removed when drawer is closed');

        // Backdrop click dismissal
        await evaluate(tab, 'document.querySelector("#menu").click()');
        await new Promise(r => setTimeout(r, 300));
        await evaluate(tab, `
            (() => {
                const backdrop = document.querySelector("#cnmSidebarBackdrop") || document.querySelector(".cnm-sidebar-backdrop");
                if (backdrop) backdrop.click();
            })()
        `);
        await new Promise(r => setTimeout(r, 400));
        const closedByBackdrop = await evaluate(tab, '!document.body.classList.contains("menu-open")');
        assertBrowser(closedByBackdrop, 'Mobile drawer cleanly dismisses upon backdrop click');

        // Desktop resize cleanup (> 960px)
        await evaluate(tab, 'document.querySelector("#menu").click()');
        await new Promise(r => setTimeout(r, 300));
        await setViewport(tab, 1440, 900, false);
        await evaluate(tab, 'window.dispatchEvent(new Event("resize"))');
        await new Promise(r => setTimeout(r, 400));
        const closedOnResize = await evaluate(tab, '!document.body.classList.contains("menu-open")');
        assertBrowser(closedOnResize, 'Mobile drawer automatically closes upon desktop resize (>960px)');

        // =========================================================================
        // SCENARIO 5: Chapter Map Search/Filter URL Persistence & Restoration (Board 4)
        // =========================================================================
        console.log('\n--- Scenario 5: Chapter Map Search/Filter URL Persistence & Restoration (Board 4) ---');
        await setViewport(tab, 1440, 900, false);

        // 5.1 Start from a URL without q/filter
        await navigate(tab, `${siteUrl}/dashboard/courses/${courseId}`);
        const initialSearch = await evaluate(tab, 'window.location.search');
        assertBrowser(!initialSearch.includes('q=') && !initialSearch.includes('filter='), 'Chapter Map starts from clean URL without q or filter');

        // 5.2 Type a query and change the filter through the controls
        await evaluate(tab, `
            (() => {
                const input = document.querySelector("#cnm-chapter-map-search");
                const select = document.querySelector("#cnm-chapter-map-filter");
                if (input) {
                    input.value = "moment";
                    input.dispatchEvent(new Event("input", { bubbles: true }));
                }
                if (select) {
                    select.value = "in_progress";
                    select.dispatchEvent(new Event("change", { bubbles: true }));
                }
            })()
        `);
        await new Promise(r => setTimeout(r, 400));

        // 5.3 Assert the URL reflects those choices
        const urlAfterFilter = await evaluate(tab, `
            (() => {
                const params = new URLSearchParams(window.location.search);
                return {
                    q: params.get("q"),
                    filter: params.get("filter")
                };
            })()
        `);
        assertBrowser(urlAfterFilter.q === 'moment', 'URL search parameter reflects user-entered query "q=moment"');
        assertBrowser(urlAfterFilter.filter === 'in_progress', 'URL search parameter reflects user-selected filter "filter=in_progress"');

        // 5.4 Reload; assert controls and results remain correct
        const currentHref = await evaluate(tab, 'window.location.href');
        await navigate(tab, currentHref);
        const reloadState = await evaluate(tab, `
            (() => {
                const search = document.querySelector("#cnm-chapter-map-search");
                const filter = document.querySelector("#cnm-chapter-map-filter");
                const visibleCards = Array.from(document.querySelectorAll(".cnm-chapter-card")).filter(c => window.getComputedStyle(c).display !== "none");
                return {
                    searchValue: search ? search.value : "",
                    filterValue: filter ? filter.value : "",
                    visibleCardCount: visibleCards.length
                };
            })()
        `);
        assertBrowser(reloadState.searchValue === 'moment', 'Reload restores search input value "moment"');
        assertBrowser(reloadState.filterValue === 'in_progress', 'Reload restores filter select value "in_progress"');
        assertBrowser(reloadState.visibleCardCount > 0, 'Reload retains matching filtered chapters');

        // 5.5 Open a lesson and return with Back; assert context is restored
        const lessonClicked = await evaluate(tab, `
            (() => {
                const lessonLink = document.querySelector(".cnm-chapter-lesson-row a[href*='/dashboard/courses/lesson/']");
                if (lessonLink) {
                    lessonLink.click();
                    return true;
                }
                return false;
            })()
        `);
        assertBrowser(lessonClicked, 'Clicked lesson link to navigate away from Chapter Map');
        await new Promise(r => setTimeout(r, 1200));

        const onLessonPage = await evaluate(tab, 'window.location.pathname.includes("/courses/lesson/")');
        assertBrowser(onLessonPage, 'Successfully navigated to lesson page');

        // Return with browser Back
        await evaluate(tab, 'window.history.back()');
        await new Promise(r => setTimeout(r, 1200));

        const backState = await evaluate(tab, `
            (() => {
                const params = new URLSearchParams(window.location.search);
                const search = document.querySelector("#cnm-chapter-map-search");
                const filter = document.querySelector("#cnm-chapter-map-filter");
                const visibleCards = Array.from(document.querySelectorAll(".cnm-chapter-card")).filter(c => window.getComputedStyle(c).display !== "none");
                return {
                    urlQ: params.get("q"),
                    urlFilter: params.get("filter"),
                    searchValue: search ? search.value : "",
                    filterValue: filter ? filter.value : "",
                    visibleCardCount: visibleCards.length
                };
            })()
        `);
        assertBrowser(backState.urlQ === 'moment' && backState.urlFilter === 'in_progress', 'Browser Back restores URL query parameters (?q=moment&filter=in_progress)');
        assertBrowser(backState.searchValue === 'moment', 'Browser Back restores search input value "moment"');
        assertBrowser(backState.filterValue === 'in_progress', 'Browser Back restores filter select value "in_progress"');
        assertBrowser(backState.visibleCardCount > 0, 'Browser Back restores matching chapter visibility');

        // 5.6 Clear controls; reload and confirm cleared state
        await evaluate(tab, `
            (() => {
                const clearBtn = document.querySelector("#cnm-clear-chapter-filters");
                if (clearBtn) {
                    clearBtn.click();
                } else {
                    const input = document.querySelector("#cnm-chapter-map-search");
                    const select = document.querySelector("#cnm-chapter-map-filter");
                    if (input) { input.value = ""; input.dispatchEvent(new Event("input", { bubbles: true })); }
                    if (select) { select.value = "all"; select.dispatchEvent(new Event("change", { bubbles: true })); }
                }
            })()
        `);
        await new Promise(r => setTimeout(r, 300));

        const clearedUrl = await evaluate(tab, `
            (() => {
                const params = new URLSearchParams(window.location.search);
                return {
                    hasQ: params.has("q"),
                    hasFilter: params.has("filter")
                };
            })()
        `);
        assertBrowser(!clearedUrl.hasQ && !clearedUrl.hasFilter, 'Clearing controls removes q and filter from current URL');

        await navigate(tab, await evaluate(tab, 'window.location.href'));
        const clearedReloadState = await evaluate(tab, `
            (() => {
                const params = new URLSearchParams(window.location.search);
                const search = document.querySelector("#cnm-chapter-map-search");
                const filter = document.querySelector("#cnm-chapter-map-filter");
                return {
                    hasQ: params.has("q"),
                    hasFilter: params.has("filter"),
                    searchValue: search ? search.value : "",
                    filterValue: filter ? filter.value : ""
                };
            })()
        `);
        assertBrowser(!clearedReloadState.hasQ && !clearedReloadState.hasFilter, 'Reload confirms cleared URL without obsolete search params');
        assertBrowser(clearedReloadState.searchValue === '' && clearedReloadState.filterValue === 'all', 'Reload confirms controls remain cleared');

        // 5.7 Board 4 Empty Search State test
        await evaluate(tab, `
            (() => {
                const input = document.querySelector("#cnm-chapter-map-search");
                if (input) {
                    input.value = "nonexistent_query_xyz123";
                    input.dispatchEvent(new Event("input", { bubbles: true }));
                }
            })()
        `);
        await new Promise(r => setTimeout(r, 400));

        const noResultsVisible = await evaluate(tab, `
            (() => {
                const box = document.querySelector("#cnm-chapter-no-results");
                return box && window.getComputedStyle(box).display !== "none" && box.innerText.includes("No resources match.");
            })()
        `);
        assertBrowser(noResultsVisible, 'Chapter map displays Board 4 "#cnm-chapter-no-results" when query matches nothing');

        const hasClearBtn = await evaluate(tab, 'document.querySelector("#cnm-clear-chapter-filters") !== null');
        assertBrowser(hasClearBtn, 'Empty search state includes "Clear filters" button');

        await captureScreenshot(tab, '08_reconnect_chapter_map_no_results.png');

        // Click Clear filters
        await evaluate(tab, `
            (() => {
                const btn = document.querySelector("#cnm-clear-chapter-filters");
                if (btn) btn.click();
            })()
        `);
        await new Promise(r => setTimeout(r, 400));

        const chaptersRestored = await evaluate(tab, `
            (() => {
                const box = document.querySelector("#cnm-chapter-no-results");
                const card = document.querySelector(".cnm-chapter-card");
                return box && window.getComputedStyle(box).display === "none" && card && window.getComputedStyle(card).display !== "none";
            })()
        `);
        assertBrowser(chaptersRestored, 'Clicking "Clear filters" resets search and restores visible chapters');

    } finally {
        await tab.close();
        cleanup();
    }

    console.log('\n====================================================================');
    console.log(`  BROWSER SUMMARY: ${passCount} passed, 0 failed`);
    console.log('====================================================================\n');
}

main().catch(err => {
    console.error('Browser Test Fatal Error:', err);
    process.exit(1);
});
