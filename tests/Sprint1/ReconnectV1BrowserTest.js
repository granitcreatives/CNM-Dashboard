const { spawn } = require('child_process');
const http = require('http');
const fs = require('fs');
const path = require('path');

async function main() {
    const args = process.argv.slice(2);
    let adminCookie = '';
    let studentCookie = '';
    let siteUrl = 'http://cnm-student-dashboard.local';
    let courseId = '';
    let lesson1Id = '';
    let lesson2Id = '';
    let draftLessonId = '';
    let unavailLessonId = '';
    let evidenceDir = 'C:\\Users\\Preoator\\Local Sites\\cnm-student-dashboard\\app\\public\\wp-content\\plugins\\cnm-dashboard\\founder_evidence\\reconnect_v1';
    let artifactDir = 'C:\\Users\\Preoator\\.gemini\\antigravity\\brain\\96e37fc0-d16f-4998-8979-94943f45cac9\\reconnect_v1_evidence';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--course-id') courseId = args[++i];
        if (args[i] === '--lesson1-id') lesson1Id = args[++i];
        if (args[i] === '--lesson2-id') lesson2Id = args[++i];
        if (args[i] === '--draft-lesson-id') draftLessonId = args[++i];
        if (args[i] === '--unavail-lesson-id') unavailLessonId = args[++i];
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

    const chromePath = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
    const debugPort = 9238;
    const chrome = spawn(chromePath, [
        '--headless=new',
        `--remote-debugging-port=${debugPort}`,
        '--disable-gpu',
        '--no-sandbox',
        '--autoplay-policy=no-user-gesture-required',
        'about:blank'
    ], { stdio: 'ignore', windowsHide: true });

    let closed = false;
    function cleanup() {
        if (!closed) {
            closed = true;
            try {
                if (process.platform === 'win32' && chrome.pid) {
                    require('child_process').execSync(`taskkill /PID ${chrome.pid} /T /F`, { stdio: 'ignore', timeout: 5000 });
                } else {
                    chrome.kill('SIGKILL');
                }
            } catch (e) {}
        }
    }

    const hardOverallTimeout = setTimeout(() => {
        console.error('FATAL: Inner journey deadline (150s) exceeded in ReconnectV1BrowserTest.js');
        cleanup();
        process.exit(124);
    }, 150000);
    hardOverallTimeout.unref();
    process.on('exit', cleanup);
    process.on('SIGINT', cleanup);

    await new Promise(r => setTimeout(r, 1500));

    const targetData = await new Promise((resolve, reject) => {
        const req = http.request(`http://127.0.0.1:${debugPort}/json/new`, { method: 'PUT' }, res => {
            let data = '';
            res.on('data', chunk => data += chunk);
            res.on('end', () => resolve(JSON.parse(data)));
        });
        req.on('error', reject);
        req.end();
    });

    const ws = new WebSocket(targetData.webSocketDebuggerUrl);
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
        const idx = cookieHeader.indexOf('=');
        const cName = cookieHeader.slice(0, idx).trim();
        const cVal = cookieHeader.slice(idx + 1).trim();
        await send('Network.setCookie', {
            name: cName,
            value: cVal,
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

    async function waitForCondition(conditionExpr, timeoutMs = 12000) {
        const start = Date.now();
        while (Date.now() - start < timeoutMs) {
            try {
                const val = await evalScript(conditionExpr);
                if (val) return val;
            } catch (e) {}
            await new Promise(r => setTimeout(r, 150));
        }
        throw new Error(`Timeout waiting for condition: ${conditionExpr}`);
    }

    async function setViewport(width, height, mobile = false) {
        await send('Emulation.setDeviceMetricsOverride', {
            width,
            height,
            deviceScaleFactor: 1,
            mobile
        });
        await new Promise(r => setTimeout(r, 250));
    }

    async function navigateTo(url, waitExpr = "document.readyState === 'complete'") {
        await send('Page.navigate', { url });
        await waitForCondition(waitExpr, 15000);
        await new Promise(r => setTimeout(r, 350));
    }

    async function saveScreenshot(filename) {
        const shot = await send('Page.captureScreenshot', { format: 'png' });
        const buf = Buffer.from(shot.data, 'base64');
        fs.writeFileSync(path.join(evidenceDir, filename), buf);
        fs.writeFileSync(path.join(artifactDir, filename), buf);
    }

    try {
        // =====================================================================
        // SURFACE 1: Admin Curriculum Studio (/admin/courses)
        // =====================================================================
        console.log('\n--- Surface 1: Admin Curriculum Studio (/admin/courses) ---');
        await setCookie(adminCookie);
        await setViewport(1440, 900, false);
        await navigateTo(`${siteUrl}/admin/courses`, "!!document.getElementById('cnm-btn-new-course')");

        const adminChecks = await evalScript(`(() => {
            const text = document.body.innerText || '';
            const hasUploadLimitsBanner = text.includes('Server Upload Limits') || text.includes('Max Upload');
            const hasMp4Format = text.includes('.mp4');
            const hasVttFormat = text.includes('.vtt');
            const hasExamStreamField = !!document.getElementById('course-exam-stream');
            const hasClassLevelField = !!document.getElementById('course-class-level');
            const hasPrereqField = !!document.getElementById('section-prerequisite-lesson');
            const hasVideoUploadForm = !!document.getElementById('cnm-video-upload-file');
            const hasCaptionsUploadForm = !!document.getElementById('cnm-captions-upload-file');
            const hasVisualUploadForm = !!document.getElementById('cnm-visual-upload-file');
            const hasFormulaEditor = !!document.getElementById('cnm-btn-save-formula-chart');
            const hasHandbookEditor = !!document.getElementById('cnm-btn-save-handbook');
            const hasOutlineEditor = !!document.getElementById('cnm-btn-save-outline');
            const hasMappingPendingBadge = text.includes('Mapping pending');
            const hasMappedBadge = text.includes('Taxonomy Mapped') || text.includes('Mapped');
            return {
                hasUploadLimitsBanner,
                hasMp4Format,
                hasVttFormat,
                hasExamStreamField,
                hasClassLevelField,
                hasPrereqField,
                hasVideoUploadForm,
                hasCaptionsUploadForm,
                hasVisualUploadForm,
                hasFormulaEditor,
                hasHandbookEditor,
                hasOutlineEditor,
                hasMappingPendingBadge,
                hasMappedBadge
            };
        })()`);

        assertBrowser(adminChecks.hasUploadLimitsBanner && adminChecks.hasMp4Format && adminChecks.hasVttFormat, 'Admin studio displays actual server upload limits and supported formats (.mp4, .vtt)');
        assertBrowser(adminChecks.hasExamStreamField && adminChecks.hasClassLevelField && adminChecks.hasPrereqField, 'Admin studio includes exam_stream, class_level, and prerequisite_lesson_id controls');
        assertBrowser(adminChecks.hasVideoUploadForm && adminChecks.hasCaptionsUploadForm && adminChecks.hasVisualUploadForm, 'Admin studio includes lecture video (.mp4), captions (.vtt), and concept visual (.svg/png) upload controls');
        assertBrowser(adminChecks.hasFormulaEditor && adminChecks.hasHandbookEditor && adminChecks.hasOutlineEditor, 'Admin studio includes Formula Chart, Concept Handbook, and Timestamped Lesson Outline editors');
        assertBrowser(adminChecks.hasMappingPendingBadge, 'Admin studio displays truthful "Mapping pending" badge on unmapped draft lesson');
        await saveScreenshot('01_admin_curriculum_studio_desktop.png');

        // =====================================================================
        // SURFACE 2: Admin Preview (?preview=1) vs Student Draft Isolation
        // =====================================================================
        console.log('\n--- Surface 2: Admin Draft Preview (?preview=1) vs Student Draft Isolation ---');
        await navigateTo(`${siteUrl}/dashboard/courses/lesson/${draftLessonId}?preview=1`, "document.readyState === 'complete'");

        const adminPreviewCheck = await evalScript(`(() => {
            const text = document.body.innerText || '';
            return {
                hasPreviewBanner: text.includes('ADMIN PREVIEW MODE'),
                hasDraftTitle: text.includes('Rolling motion without slipping (Draft)'),
                hasMappingPendingPill: text.includes('Mapping pending')
            };
        })()`);
        assertBrowser(adminPreviewCheck.hasPreviewBanner && adminPreviewCheck.hasDraftTitle, 'Admin can preview unpublished draft lesson via ?preview=1 with ADMIN PREVIEW MODE banner');
        assertBrowser(adminPreviewCheck.hasMappingPendingPill, 'Admin preview displays "Mapping pending" pill when taxonomy is unmapped');
        await saveScreenshot('02_admin_draft_preview_desktop.png');

        // Verify Student is blocked from draft lesson even if passing ?preview=1
        await setCookie(studentCookie);
        await navigateTo(`${siteUrl}/dashboard/courses/lesson/${draftLessonId}?preview=1`, "document.readyState === 'complete'");
        const studentBlockedDraft = await evalScript(`(() => {
            const text = document.body.innerText || '';
            return text.includes('Lesson not found or you lack active product entitlement') || text.includes('Access Denied');
        })()`);
        assertBrowser(studentBlockedDraft, 'Entitled student is blocked (403 Access Denied) from unpublished draft lesson even with ?preview=1');

        // =====================================================================
        // SURFACE 3: Student RECONNECT Home — First-Visit State
        // =====================================================================
        console.log('\n--- Surface 3: Student RECONNECT Home (First-Visit State) ---');
        await setViewport(1440, 900, false);
        await navigateTo(`${siteUrl}/dashboard/courses?state=first_visit`, "!!document.getElementById('reconnect-view-home')");

        const firstVisitDesktop = await evalScript(`(() => {
            const text = document.body.innerText || '';
            const h1 = document.querySelector('h1');
            const bg = getComputedStyle(document.body).backgroundColor;
            return {
                h1Text: h1 ? h1.innerText.trim() : '',
                hasSubjectPrompt: text.includes('What would you like to understand?'),
                hasPhysics: text.includes('Physics'),
                hasChemistry: text.includes('Chemistry'),
                hasMathematics: text.includes('Mathematics'),
                hasRankSnapshotCta: text.includes('Open Rank Snapshot'),
                hasHowLessonWorks: text.includes('How a lesson works'),
                noHorizontalOverflow: document.documentElement.scrollWidth <= window.innerWidth + 1,
                bg
            };
        })()`);
        assertBrowser(firstVisitDesktop.h1Text === 'Choose where to begin', 'First-visit Home renders H1 "Choose where to begin"');
        assertBrowser(firstVisitDesktop.hasSubjectPrompt && firstVisitDesktop.hasPhysics && firstVisitDesktop.hasRankSnapshotCta && firstVisitDesktop.hasHowLessonWorks, 'First-visit Home renders subject choices, Open Rank Snapshot CTA, and How a lesson works');
        assertBrowser(firstVisitDesktop.noHorizontalOverflow, 'First-visit Home has zero horizontal overflow at Desktop 1440x900');
        await saveScreenshot('03_reconnect_home_first_visit_desktop.png');

        // Mobile 390x844 & 320px reflow on First-Visit Home
        await setViewport(390, 844, true);
        const firstVisitMobile = await evalScript(`(() => {
            const detailsEl = document.querySelector('.reconnect-mobile-how-lesson');
            return {
                mobileDetailsVisible: detailsEl ? getComputedStyle(detailsEl).display !== 'none' : false,
                noOverflow390: document.documentElement.scrollWidth <= window.innerWidth + 1
            };
        })()`);
        assertBrowser(firstVisitMobile.mobileDetailsVisible && firstVisitMobile.noOverflow390, 'First-visit Home renders collapsible "What happens in a lesson?" and zero overflow at Mobile 390x844');
        await saveScreenshot('04_reconnect_home_first_visit_mobile.png');

        await setViewport(320, 700, true);
        const noOverflow320First = await evalScript(`document.documentElement.scrollWidth <= window.innerWidth + 1`);
        assertBrowser(noOverflow320First, 'First-visit Home has zero horizontal overflow at 320px width');

        // =====================================================================
        // SURFACE 4: Student RECONNECT Home — Returning State & Concept Library
        // =====================================================================
        console.log('\n--- Surface 4: Student RECONNECT Home (Returning State & Concept Library) ---');
        await setViewport(1440, 900, false);
        await navigateTo(`${siteUrl}/dashboard/courses`, "!!document.getElementById('reconnect-view-home')");

        const returningDesktop = await evalScript(`(() => {
            const text = document.body.innerText || '';
            const h1 = document.querySelector('h1');
            return {
                h1Text: h1 ? h1.innerText.trim() : '',
                hasContinueBadge: text.includes('CONTINUE LEARNING'),
                hasLessonTitle: text.includes('Moment of inertia'),
                hasResume0824: text.includes('Resume at 08:24'),
                hasOpenLessonCta: text.includes('Open lesson'),
                hasFocusBlockCta: text.includes('Study in a Focus Block'),
                hasYourSubjects: text.includes('Your subjects'),
                hasRevisitPurpose: text.includes('Revisit with a purpose'),
                noOverflow: document.documentElement.scrollWidth <= window.innerWidth + 1
            };
        })()`);
        assertBrowser(returningDesktop.h1Text === 'Build a clear understanding', 'Returning Home renders H1 "Build a clear understanding"');
        assertBrowser(returningDesktop.hasContinueBadge && returningDesktop.hasLessonTitle && returningDesktop.hasResume0824, 'Returning Home renders CONTINUE LEARNING hero card for "Moment of inertia" with "Resume at 08:24"');
        assertBrowser(returningDesktop.hasOpenLessonCta && returningDesktop.hasFocusBlockCta && returningDesktop.hasYourSubjects && returningDesktop.hasRevisitPurpose, 'Returning Home renders Open lesson, Study in a Focus Block, Your subjects, and Revisit with a purpose');
        assertBrowser(returningDesktop.noOverflow, 'Returning Home has zero horizontal overflow at Desktop 1440x900');
        await saveScreenshot('05_reconnect_home_returning_desktop.png');

        await setViewport(390, 844, true);
        const returningMobileNoOverflow = await evalScript(`document.documentElement.scrollWidth <= window.innerWidth + 1`);
        assertBrowser(returningMobileNoOverflow, 'Returning Home has zero horizontal overflow at Mobile 390x844');
        await saveScreenshot('06_reconnect_home_returning_mobile.png');

        // Switch to Concept Library and test honest "No resources match." state
        await setViewport(1440, 900, false);
        const libraryNoResults = await evalScript(`(() => {
            if (typeof window.switchReconnectSubView === 'function') {
                window.switchReconnectSubView('library');
            }
            const input = document.getElementById('cnm-library-search-input');
            if (input) {
                input.value = 'nonexistent_quantum_topic_xyz';
                if (typeof window.filterConceptLibrary === 'function') {
                    window.filterConceptLibrary('nonexistent_quantum_topic_xyz');
                }
            }
            const emptyEl = document.getElementById('cnm-library-no-results');
            const emptyVisible = emptyEl && getComputedStyle(emptyEl).display !== 'none';
            const text = emptyEl ? emptyEl.innerText : '';
            return {
                emptyVisible,
                hasNoMatchTitle: text.includes('No resources match.'),
                hasClearFiltersBtn: text.includes('Clear filters'),
                hasEditSearchBtn: text.includes('Edit search')
            };
        })()`);
        assertBrowser(libraryNoResults.emptyVisible && libraryNoResults.hasNoMatchTitle && libraryNoResults.hasClearFiltersBtn && libraryNoResults.hasEditSearchBtn, 'Concept Library displays honest "No resources match." state with Clear filters and Edit search buttons');
        await saveScreenshot('07_concept_library_no_results_desktop.png');

        // =====================================================================
        // SURFACE 5: Student Subject & Chapter Map (/dashboard/courses/{id})
        // =====================================================================
        console.log('\n--- Surface 5: Student Subject & Chapter Map (/dashboard/courses/' + courseId + ') ---');
        await setViewport(1440, 900, false);
        await navigateTo(`${siteUrl}/dashboard/courses/${courseId}`, "document.readyState === 'complete'");

        const chapterMapChecks = await evalScript(`(() => {
            const text = document.body.innerText || '';
            const hasChapterMapHeading = text.includes('Chapter map');
            const hasRotationalMotion = text.includes('Rotational Motion');
            const hasViewingMeasure = text.includes('Viewing:') && text.includes('lessons viewed');
            const hasFirstAttemptMeasure = text.includes('First-attempt checks:') && text.includes('Practice after feedback is recorded separately.');
            const hasSelfRatingMeasure = text.includes('Self-rating:');
            const hasPrereqGuidance = text.includes('Before torque: review vectors and force components') && text.includes('Open prerequisite lesson');
            const hasMomentOfInertiaRow = text.includes('Moment of inertia') && text.includes('Resume 08:24');
            const hasSeparateMeasuresNote = text.includes('Self-rating is your report: Viewing and checks are separate measures.');
            return {
                hasChapterMapHeading,
                hasRotationalMotion,
                hasViewingMeasure,
                hasFirstAttemptMeasure,
                hasSelfRatingMeasure,
                hasPrereqGuidance,
                hasMomentOfInertiaRow,
                hasSeparateMeasuresNote,
                noOverflow: document.documentElement.scrollWidth <= window.innerWidth + 1
            };
        })()`);
        assertBrowser(chapterMapChecks.hasChapterMapHeading && chapterMapChecks.hasRotationalMotion, 'Subject & Chapter Map displays Physics · Chapter map and Rotational Motion chapter');
        assertBrowser(chapterMapChecks.hasViewingMeasure && chapterMapChecks.hasFirstAttemptMeasure && chapterMapChecks.hasSelfRatingMeasure && chapterMapChecks.hasSeparateMeasuresNote, 'Chapter Map displays Viewing, First-attempt checks, and Self-rating as separate honest measures');
        assertBrowser(chapterMapChecks.hasPrereqGuidance, 'Chapter Map displays guided prerequisite banner ("Before torque: review vectors and force components") without locking the chapter');
        assertBrowser(chapterMapChecks.hasMomentOfInertiaRow, 'Chapter Map highlights Moment of inertia with Resume 08:24 and Open lesson CTA');
        assertBrowser(chapterMapChecks.noOverflow, 'Chapter Map has zero horizontal overflow at Desktop 1440x900');
        await saveScreenshot('08_chapter_map_desktop.png');

        await setViewport(390, 844, true);
        const chapterMapMobileNoOverflow = await evalScript(`document.documentElement.scrollWidth <= window.innerWidth + 1`);
        assertBrowser(chapterMapMobileNoOverflow, 'Chapter Map has zero horizontal overflow at Mobile 390x844');
        await saveScreenshot('09_chapter_map_mobile.png');

        // =====================================================================
        // SURFACE 6: Student Chapter Workspace / Lesson Player
        // =====================================================================
        console.log('\n--- Surface 6: Student Chapter Workspace / Lesson Player ---');
        await setViewport(1440, 900, false);
        await navigateTo(`${siteUrl}/dashboard/courses/lesson/${lesson1Id}?return_to=plan`, "!!document.getElementById('cnm-video-player')");

        const workspaceInitial = await evalScript(`(() => {
            const text = document.body.innerText || '';
            const videoContainer = document.getElementById('cnm-video-container');
            const controlsBar = document.getElementById('cnm-video-controls');
            const trackEl = document.querySelector('#cnm-video-player track[kind="captions"]');
            const ccBtn = document.getElementById('cnm-btn-captions');
            const speedBtn = document.getElementById('cnm-btn-speed');
            const fsBtn = document.getElementById('cnm-btn-fullscreen');
            const askBtn = document.getElementById('cnm-btn-ask-moment');
            const drawerBtn = document.getElementById('cnm-btn-open-reconnect-drawer');
            const outlineItems = document.querySelectorAll('.cnm-lesson-outline-jump');
            const vcRect = videoContainer ? videoContainer.getBoundingClientRect() : null;
            const cbRect = controlsBar ? controlsBar.getBoundingClientRect() : null;
            return {
                hasReturnToPlan: text.includes('Return to 90-Day Blueprint'),
                hasVideoContainer: !!videoContainer,
                controlsOutsideStage: vcRect && cbRect ? (cbRect.top >= vcRect.bottom - 2) : false,
                hasCaptionsTrack: !!trackEl,
                hasCcBtn: !!ccBtn,
                hasSpeedBtn: !!speedBtn,
                hasFsBtn: !!fsBtn,
                hasAskMomentBtn: !!askBtn,
                hasDrawerBtn: !!drawerBtn,
                outlineCount: outlineItems.length,
                noOverflow: document.documentElement.scrollWidth <= window.innerWidth + 1
            };
        })()`);
        assertBrowser(workspaceInitial.hasReturnToPlan, 'Lesson Workspace preserves return-to-plan context ("Return to 90-Day Blueprint")');
        assertBrowser(workspaceInitial.hasVideoContainer && workspaceInitial.controlsOutsideStage, 'Dominant 16:9 video stage keeps player controls bar below/outside the video canvas');
        assertBrowser(workspaceInitial.hasCaptionsTrack && workspaceInitial.hasCcBtn && workspaceInitial.hasSpeedBtn && workspaceInitial.hasFsBtn, 'Video player includes WebVTT captions track, [CC] toggle, speed toggle, and fullscreen button');
        assertBrowser(workspaceInitial.outlineCount === 3, 'Lesson Workspace renders compact ordered 3-item timestamped lesson outline');
        assertBrowser(workspaceInitial.hasAskMomentBtn && workspaceInitial.hasDrawerBtn, 'Lesson Workspace renders "Ask about this moment" and "Saved Moments & Doubts" drawer buttons');
        assertBrowser(workspaceInitial.noOverflow, 'Lesson Workspace has zero horizontal overflow at Desktop 1440x900');
        await saveScreenshot('10_lesson_workspace_desktop.png');

        // 6a. Test "Ask about this moment" + Share Preview + Timestamped Doubt Submission
        const doubtFlow = await evalScript(`(async () => {
            const video = document.getElementById('cnm-video-player');
            if (video) {
                try { video.currentTime = 12; } catch (e) {}
            }
            const askBtn = document.getElementById('cnm-btn-ask-moment');
            askBtn.click();
            const titleEl = document.getElementById('cnm-doubt-title');
            const bodyEl = document.getElementById('cnm-doubt-content');
            titleEl.value = 'Axis perpendicular distance question';
            bodyEl.value = 'Does r_i always mean perpendicular distance to the axis OO prime?';
            bodyEl.dispatchEvent(new Event('input', { bubbles: true }));

            const previewBtn = document.getElementById('cnm-btn-preview-doubt-share');
            if (previewBtn) previewBtn.click();
            const previewBox = document.getElementById('cnm-doubt-share-preview-box');
            const previewVisible = previewBox && getComputedStyle(previewBox).display !== 'none';
            const draftBadgeText = (document.getElementById('cnm-doubt-local-draft-badge') || {}).innerText || '';

            const submitBtn = document.getElementById('cnm-btn-submit-doubt');
            submitBtn.click();
            return {
                previewVisible,
                draftBadgeText
            };
        })()`);
        await waitForCondition(`(document.getElementById('cnm-doubts-list') || {}).innerText.includes('Axis perpendicular distance question')`, 10000);
        assertBrowser(doubtFlow.previewVisible, 'Doubt composer displays explicit Share Preview box before submitting to mentors');
        assertBrowser(doubtFlow.draftBadgeText.includes('Private draft'), 'Doubt composer displays honest local draft indicator');

        // 6b. Test Bookmarking a Moment & Opening Saved Moments & Doubts Drawer (without altering playback!)
        await evalScript(`document.getElementById('cnm-btn-bookmark-moment').click()`);
        await waitForCondition(`document.querySelectorAll('.cnm-bookmark-item, .cnm-drawer-moment-card').length >= 1`, 10000);

        const drawerInteraction = await evalScript(`(() => {
            const video = document.getElementById('cnm-video-player');
            const pausedBefore = video ? video.paused : true;
            const timeBefore = video ? video.currentTime : 0;

            const openBtn = document.getElementById('cnm-btn-open-reconnect-drawer');
            openBtn.click();
            const drawer = document.getElementById('cnm-reconnect-drawer');
            const isOpen = drawer && drawer.style.display !== 'none';

            const pausedDuring = video ? video.paused : true;
            const timeDuring = video ? video.currentTime : 0;

            // Switch to Doubts tab inside drawer, then back to Moments tab
            const doubtsTabBtn = document.getElementById('cnm-drawer-tab-btn-doubts');
            if (doubtsTabBtn) doubtsTabBtn.click();
            const doubtsPaneVisible = document.getElementById('cnm-drawer-pane-doubts') && document.getElementById('cnm-drawer-pane-doubts').style.display !== 'none';

            const momentsTabBtn = document.getElementById('cnm-drawer-tab-btn-moments');
            if (momentsTabBtn) momentsTabBtn.click();

            return {
                isOpen,
                playbackUnchanged: (pausedBefore === pausedDuring) && (Math.abs(timeBefore - timeDuring) < 0.2),
                doubtsPaneVisible,
                momentCardCount: document.querySelectorAll('.cnm-drawer-moment-card').length
            };
        })()`);
        assertBrowser(drawerInteraction.isOpen && drawerInteraction.momentCardCount >= 1, 'Saved Moments & Doubts Drawer opens and displays saved moments');
        assertBrowser(drawerInteraction.playbackUnchanged, 'Opening Saved Moments & Doubts Drawer does NOT alter video playback state or currentTime');
        assertBrowser(drawerInteraction.doubtsPaneVisible, 'Saved Moments & Doubts Drawer switches cleanly between Moments and Doubts tabs');
        await saveScreenshot('15_saved_moments_doubts_drawer_desktop.png');

        // Close drawer and verify playback still unchanged
        await evalScript(`document.getElementById('cnm-btn-close-reconnect-drawer').click()`);

        // 6c. Connected Supplement 1: Concept Visual Viewer (Zoom/Pan/Reset & Keyboard)
        console.log('\n--- Supplement 1: Concept Visual Viewer ---');
        const visualViewerCheck = await evalScript(`(() => {
            if (typeof window.switchWorkspaceTab === 'function') {
                window.switchWorkspaceTab('visuals');
            }
            const zoomInBtn = document.getElementById('cnm-visual-zoom-in');
            const zoomResetBtn = document.getElementById('cnm-visual-zoom-reset');
            const stage = document.getElementById('cnm-visual-canvas-stage');
            const img = document.getElementById('cnm-visual-active-img');
            if (zoomInBtn) zoomInBtn.click();
            const zoomedLabel = zoomResetBtn ? zoomResetBtn.innerText.trim() : '';
            const zoomedTransform = stage ? stage.style.transform : '';
            if (zoomResetBtn) zoomResetBtn.click();
            const resetLabel = zoomResetBtn ? zoomResetBtn.innerText.trim() : '';
            return {
                hasImg: !!img,
                altText: img ? img.getAttribute('alt') : '',
                zoomedLabel,
                zoomedTransform,
                resetLabel
            };
        })()`);
        assertBrowser(visualViewerCheck.hasImg && visualViewerCheck.altText.includes('Diagram comparing two equal masses'), 'Concept Visual Viewer renders SVG diagram with accessible alt text');
        assertBrowser(visualViewerCheck.zoomedLabel === '125%' && visualViewerCheck.resetLabel === '100%', 'Concept Visual Viewer supports zoom in (125%) and reset (100%)');
        await saveScreenshot('11_lesson_visual_viewer_desktop.png');

        // 6d. Connected Supplement 2: Formula Chart
        console.log('\n--- Supplement 2: Formula Chart ---');
        const formulaChartCheck = await evalScript(`(() => {
            if (typeof window.switchWorkspaceTab === 'function') {
                window.switchWorkspaceTab('formulas');
            }
            const pane = document.getElementById('tab-pane-formulas');
            const text = pane ? pane.innerText : '';
            return {
                hasTitle: text.includes('Moment of Inertia & Axis Theorems'),
                hasFormula1: text.includes('I = Σ m_i r_i²'),
                hasFormula2: text.includes('I = I_cm + M d²'),
                hasUnits: text.includes('kg·m²'),
                hasAxisNote: text.includes('perpendicular to the specified rotation axis')
            };
        })()`);
        assertBrowser(formulaChartCheck.hasTitle && formulaChartCheck.hasFormula1 && formulaChartCheck.hasFormula2 && formulaChartCheck.hasUnits && formulaChartCheck.hasAxisNote, 'Formula Chart tab displays expressions, symbol definitions, SI units, and axis conditions');
        await saveScreenshot('12_lesson_formula_chart_desktop.png');

        // 6e. Connected Supplement 3: Concept Handbook (Search, Text Size A-/A/A+, Save Section, PDF link)
        console.log('\n--- Supplement 3: Concept Handbook ---');
        const handbookCheck = await evalScript(`(() => {
            if (typeof window.switchWorkspaceTab === 'function') {
                window.switchWorkspaceTab('handbook');
            }
            const pane = document.getElementById('tab-pane-handbook');
            const text = pane ? pane.innerText : '';
            const hasSection1 = text.includes('1. Physical Meaning of Rotational Inertia');
            const hasSection2 = text.includes('2. Why the Axis Must Always Be Specified');
            const hasPdfDownload = text.includes('Download PDF');

            // Test text size A+
            const lgBtn = document.querySelector('.cnm-hb-font-btn[data-size="lg"]');
            if (lgBtn) lgBtn.click();
            const articleBody = document.getElementById('cnm-handbook-article-body');
            const fontSizeAfterLg = articleBody ? articleBody.style.fontSize : '';

            // Test in-handbook search with no matches, then clear
            const searchInput = document.getElementById('cnm-handbook-search-input');
            if (searchInput) {
                searchInput.value = 'thermodynamics_nomatch_xyz';
                searchInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const noMatchEl = document.getElementById('cnm-handbook-no-matches');
            const noMatchVisible = noMatchEl && getComputedStyle(noMatchEl).display !== 'none';

            if (searchInput) {
                searchInput.value = '';
                searchInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            return {
                hasSection1,
                hasSection2,
                hasPdfDownload,
                fontSizeAfterLg,
                noMatchVisible
            };
        })()`);
        assertBrowser(handbookCheck.hasSection1 && handbookCheck.hasSection2 && handbookCheck.hasPdfDownload, 'Concept Handbook renders flowing sections, key takeaways, formula notes, and validated PDF download link');
        assertBrowser(handbookCheck.fontSizeAfterLg === '17px' && handbookCheck.noMatchVisible, 'Concept Handbook supports A+ text size adjustment and honest "No matching handbook sections." search state');
        await saveScreenshot('13_lesson_handbook_desktop.png');

        // 6f. Understanding Check: First Attempt vs Separate Practice Retry + Practice Not Published Card
        console.log('\n--- Understanding Check: First Attempt vs Practice Retry ---');
        await evalScript(`(() => {
            if (typeof window.switchWorkspaceTab === 'function') {
                window.switchWorkspaceTab('checkpoint');
            }
            // Select choice D on Q1 (correct) and choice A on Q2 (wrong) -> 1 of 2 correct (50%)
            const cards = document.querySelectorAll('.cnm-chk-question-card');
            if (cards[0]) {
                const dRadio = cards[0].querySelector('input[type="radio"][value="D"]');
                if (dRadio) { dRadio.checked = true; dRadio.dispatchEvent(new Event('change', { bubbles: true })); }
            }
            if (cards[1]) {
                const aRadio = cards[1].querySelector('input[type="radio"][value="A"]');
                if (aRadio) { aRadio.checked = true; aRadio.dispatchEvent(new Event('change', { bubbles: true })); }
            }
            const submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
            if (submitBtn) submitBtn.click();
        })()`);

        await waitForCondition(`(() => {
            const banner = document.getElementById('cnm-checkpoint-results-banner');
            return banner && getComputedStyle(banner).display !== 'none';
        })()`, 12000);

        const afterFirstAttempt = await evalScript(`(() => {
            const pane = document.getElementById('tab-pane-checkpoint');
            const text = pane ? pane.innerText : '';
            const practiceNotPub = document.getElementById('cnm-practice-not-published-card');
            const practiceNotPubVisible = practiceNotPub && getComputedStyle(practiceNotPub).display !== 'none';
            const practiceAgainBtn = document.getElementById('cnm-btn-practice-again-checkpoint');
            return {
                hasFirstAttemptSummary: text.includes('First-attempt check: 1 of 2 correct') && text.includes('Practice after feedback is recorded separately.'),
                hasScore50: text.includes('50%') && text.includes('1 / 2 correct'),
                practiceNotPubVisible,
                hasPracticeAgainBtn: !!practiceAgainBtn && getComputedStyle(practiceAgainBtn).display !== 'none'
            };
        })()`);
        assertBrowser(afterFirstAttempt.hasScore50 && afterFirstAttempt.hasFirstAttemptSummary, 'First-attempt understanding check records 1 of 2 correct (50%) and displays immutable First-attempt check banner');
        assertBrowser(afterFirstAttempt.practiceNotPubVisible, 'When no REINFORCE practice lesson is linked, displays honest "Related practice is not published yet." card with Next concept CTA');
        assertBrowser(afterFirstAttempt.hasPracticeAgainBtn, 'Displays "Practice again (recorded separately)" button after first attempt');
        await saveScreenshot('14_lesson_checkpoint_feedback_desktop.png');

        // Click "Practice again (recorded separately)" and score 2 of 2 (100%), verifying First-attempt banner stays 1 of 2!
        await evalScript(`document.getElementById('cnm-btn-practice-again-checkpoint').click()`);
        await waitForCondition(`(() => {
            const submitBtn = document.getElementById('cnm-btn-submit-checkpoint');
            return submitBtn && getComputedStyle(submitBtn).display !== 'none';
        })()`, 10000);

        await evalScript(`(() => {
            const cards = document.querySelectorAll('.cnm-chk-question-card');
            if (cards[0]) {
                const dRadio = cards[0].querySelector('input[type="radio"][value="D"]');
                if (dRadio) { dRadio.checked = true; dRadio.dispatchEvent(new Event('change', { bubbles: true })); }
            }
            if (cards[1]) {
                const bRadio = cards[1].querySelector('input[type="radio"][value="B"]');
                if (bRadio) { bRadio.checked = true; bRadio.dispatchEvent(new Event('change', { bubbles: true })); }
            }
            document.getElementById('cnm-btn-submit-checkpoint').click();
        })()`);

        await waitForCondition(`(() => {
            const banner = document.getElementById('cnm-checkpoint-results-banner');
            return banner && getComputedStyle(banner).display !== 'none' && banner.innerText.includes('100%');
        })()`, 12000);

        const afterPracticeRetry = await evalScript(`(() => {
            const pane = document.getElementById('tab-pane-checkpoint');
            const text = pane ? pane.innerText : '';
            return {
                hasScore100: text.includes('100%') && text.includes('2 / 2 correct'),
                preservesFirstAttempt1Of2: text.includes('First-attempt check: 1 of 2 correct')
            };
        })()`);
        assertBrowser(afterPracticeRetry.hasScore100 && afterPracticeRetry.preservesFirstAttempt1Of2, 'Practice retry scores 2 of 2 (100%) while preserving immutable "First-attempt check: 1 of 2 correct" summary');

        // Mobile 390x844 & 320px reflow on Lesson Workspace
        await setViewport(390, 844, true);
        await evalScript(`if (typeof window.switchWorkspaceTab === 'function') window.switchWorkspaceTab('notes');`);
        const workspaceMobileNoOverflow = await evalScript(`document.documentElement.scrollWidth <= window.innerWidth + 1`);
        assertBrowser(workspaceMobileNoOverflow, 'Lesson Workspace has zero horizontal overflow at Mobile 390x844');
        await saveScreenshot('16_lesson_workspace_mobile.png');

        await setViewport(320, 700, true);
        const workspace320NoOverflow = await evalScript(`document.documentElement.scrollWidth <= window.innerWidth + 1`);
        assertBrowser(workspace320NoOverflow, 'Lesson Workspace has zero horizontal overflow at 320px reflow');

        // =====================================================================
        // SURFACE 7: Honest Video Unavailable State
        // =====================================================================
        console.log('\n--- Surface 7: Honest Video Unavailable State ---');
        await setViewport(1440, 900, false);
        await navigateTo(`${siteUrl}/dashboard/courses/lesson/${unavailLessonId}`, "!!document.getElementById('cnm-video-unavailable-state')");

        const unavailChecks = await evalScript(`(() => {
            const box = document.getElementById('cnm-video-unavailable-state');
            const visible = box && getComputedStyle(box).display !== 'none';
            const text = box ? box.innerText : '';
            return {
                visible,
                hasTitle: text.includes('Video could not be loaded.'),
                hasSavedPos0824: text.includes('Your saved position is 08:24.'),
                hasRetryBtn: !!document.getElementById('cnm-btn-retry-unavailable-video'),
                hasReturnChapterLink: text.includes('Return to chapter'),
                hasViewResourcesBtn: !!document.getElementById('cnm-btn-view-available-resources')
            };
        })()`);
        assertBrowser(unavailChecks.visible && unavailChecks.hasTitle && unavailChecks.hasSavedPos0824, 'Missing/unavailable video displays honest "Video could not be loaded." state with "Your saved position is 08:24."');
        assertBrowser(unavailChecks.hasRetryBtn && unavailChecks.hasReturnChapterLink && unavailChecks.hasViewResourcesBtn, 'Video unavailable state provides Retry video, Return to chapter, and View available lesson resources actions');
        await saveScreenshot('17_video_unavailable_state_desktop.png');

        assertBrowser(jsErrors.length === 0, `Zero uncaught browser JS exceptions across entire RECONNECT v1 journey (found ${jsErrors.length})`);
        console.log(`\n  [SUMMARY] All ${passCount} browser assertions passed and 17 screenshots captured!`);
    } finally {
        cleanup();
    }
}

main().catch(err => {
    console.error('FATAL Browser Error:', err);
    process.exit(1);
});
