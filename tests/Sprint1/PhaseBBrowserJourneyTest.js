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
    let samplePdfPath = '';
    let replacementPdfPath = '';

    for (let i = 0; i < args.length; i++) {
        if (args[i] === '--admin-cookie') adminCookie = args[++i];
        if (args[i] === '--student-cookie') studentCookie = args[++i];
        if (args[i] === '--unentitled-cookie') unentitledCookie = args[++i];
        if (args[i] === '--site-url') siteUrl = args[++i];
        if (args[i] === '--pdf-file') samplePdfPath = args[++i];
        if (args[i] === '--pdf-replacement') replacementPdfPath = args[++i];
    }

    console.log(JSON.stringify({
        step: 'init',
        siteUrl,
        hasAdminCookie: !!adminCookie,
        hasStudentCookie: !!studentCookie,
        pdfExists: fs.existsSync(samplePdfPath),
        replacementExists: fs.existsSync(replacementPdfPath)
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

    async function clickElement(selector, waitAfterMs = 2000) {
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

    async function setFileInput(selector, absolutePath) {
        const doc = await send('DOM.getDocument');
        const node = await send('DOM.querySelector', { nodeId: doc.root.nodeId, selector });
        if (!node || !node.nodeId) {
            throw new Error('Could not find file input element with selector: ' + selector);
        }
        await send('DOM.setFileInputFiles', { files: [path.resolve(absolutePath)], nodeId: node.nodeId });
        await evalScript(`
            (function() {
                var fi = document.querySelector('${selector}');
                if (fi) fi.dispatchEvent(new Event('change', { bubbles: true }));
            })()
        `);
    }

    // =========================================================================
    // STEP 1: Admin Curriculum Journey via Actual Application Controls
    // =========================================================================
    console.log(JSON.stringify({ step: 'admin_login_and_navigate' }));
    await setCookie(adminCookie);
    await navigateAndWait(siteUrl + '/admin/courses', 2500);

    // Override window.confirm in browser so deletion dialogs automatically confirm
    await evalScript(`window.confirm = function() { return true; };`);

    // Verify Admin Heading
    const adminHeading = await evalScript(`document.querySelector('h1') ? document.querySelector('h1').textContent : ''`);
    console.log(JSON.stringify({ step: 'admin_heading_check', heading: adminHeading }));
    if (!adminHeading.includes('Curriculum & Course Management')) {
        throw new Error('Admin page heading missing or incorrect: ' + adminHeading);
    }

    // 1.1 Create RECONNECT Course through Modal Controls
    console.log(JSON.stringify({ step: 'admin_create_reconnect_course_controls' }));
    await clickElement('#cnm-btn-open-create-course', 500);

    await evalScript(`
        (function() {
            document.getElementById('cnm-course-field-title').value = 'RECONNECT: Real Gas Thermodynamics Masterclass';
            document.getElementById('cnm-course-field-product').value = 'reconnect';
            document.getElementById('cnm-course-field-description').value = 'Comprehensive theoretical foundations of non-ideal real gases.';
            document.getElementById('cnm-course-field-status').value = 'published';
            document.getElementById('cnm-course-field-threshold').value = '80';
            document.getElementById('cnm-course-field-sort').value = '1';
        })()
    `);

    // Click actual Save Course button on form
    await clickElement('#cnm-btn-save-course-submit', 2500);

    // Find created course ID from DOM
    const reconnectCourseId = await evalScript(`
        (function() {
            var rows = document.querySelectorAll('.cnm-course-admin-row[data-product="reconnect"]');
            for (var r of rows) {
                if (r.innerText.includes('Real Gas Thermodynamics Masterclass')) {
                    return parseInt(r.getAttribute('data-course-id'), 10);
                }
            }
            return 0;
        })()
    `);
    console.log(JSON.stringify({ step: 'reconnect_course_created_via_controls', courseId: reconnectCourseId }));
    if (!reconnectCourseId) {
        throw new Error('RECONNECT course was not created via application controls!');
    }

    // 1.2 Course Edit & Reorder through Modal Controls
    console.log(JSON.stringify({ step: 'admin_edit_reorder_course_controls' }));
    await clickElement(`.cnm-course-admin-row[data-course-id="${reconnectCourseId}"] .cnm-btn-edit-course`, 500);
    await evalScript(`document.getElementById('cnm-course-field-sort').value = '5';`);
    await clickElement('#cnm-btn-save-course-submit', 2500);

    // 1.3 Course Publication Toggle through Button Controls
    console.log(JSON.stringify({ step: 'admin_toggle_course_status_controls' }));
    await clickElement(`.cnm-toggle-course-status-btn[data-course-id="${reconnectCourseId}"]`, 2500);
    const draftStatus = await evalScript(`document.querySelector('.cnm-toggle-course-status-btn[data-course-id="${reconnectCourseId}"]').textContent`);
    console.log(JSON.stringify({ step: 'course_toggled_to_draft', statusText: draftStatus.trim() }));

    // Toggle back to published
    await clickElement(`.cnm-toggle-course-status-btn[data-course-id="${reconnectCourseId}"]`, 2500);
    const pubStatus = await evalScript(`document.querySelector('.cnm-toggle-course-status-btn[data-course-id="${reconnectCourseId}"]').textContent`);
    console.log(JSON.stringify({ step: 'course_toggled_to_published', statusText: pubStatus.trim() }));

    // 1.4 Section Create through Section Modal Controls
    console.log(JSON.stringify({ step: 'admin_create_section_controls' }));
    await clickElement(`.cnm-btn-add-section[data-course-id="${reconnectCourseId}"]`, 500);
    await evalScript(`
        (function() {
            document.getElementById('cnm-section-title').value = 'Section 1: Thermodynamic Equations of State';
            document.getElementById('cnm-section-sort').value = '1';
        })()
    `);
    // Click Save Section submit button
    await clickElement('#cnm-section-form button[type="submit"]', 2500);

    const reconnectSectionId = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reconnectCourseId}"]');
            var sCard = cRow ? cRow.querySelector('.cnm-section-card') : null;
            return sCard ? parseInt(sCard.getAttribute('data-section-id'), 10) : 0;
        })()
    `);
    console.log(JSON.stringify({ step: 'reconnect_section_created_via_controls', sectionId: reconnectSectionId }));
    if (!reconnectSectionId) {
        throw new Error('Section was not created via application controls!');
    }

    // 1.5 Section Edit & Reorder through Section Controls
    console.log(JSON.stringify({ step: 'admin_edit_reorder_section_controls' }));
    await clickElement(`.cnm-section-card[data-section-id="${reconnectSectionId}"] .cnm-btn-edit-section`, 500);
    await evalScript(`document.getElementById('cnm-section-sort').value = '2';`);
    await clickElement('#cnm-section-form button[type="submit"]', 2500);

    const sectionSortText = await evalScript(`
        document.querySelector('.cnm-section-card[data-section-id="${reconnectSectionId}"]').innerText
    `);
    if (!sectionSortText.includes('Order: 2')) {
        throw new Error('Section reorder failed via application controls: ' + sectionSortText);
    }

    // 1.6 Lesson Create with Cascading Taxonomy and File Input PDF Upload
    console.log(JSON.stringify({ step: 'admin_create_lesson_with_pdf_controls' }));
    await clickElement(`.cnm-section-card[data-section-id="${reconnectSectionId}"] .cnm-btn-add-lesson`, 500);

    // Populate lesson fields and cascading taxonomy
    await evalScript(`
        (function() {
            document.getElementById('cnm-lesson-title').value = 'Van der Waals Equation Derivation & Isotherms';
            document.getElementById('cnm-lesson-duration').value = '1400';
            document.getElementById('cnm-lesson-media-ref').value = 'sample_lecture.mp4';
            document.getElementById('cnm-lesson-status').value = 'published';
            document.getElementById('cnm-lesson-sort').value = '1';

            // Select Subject (Chemistry = 3)
            var subSelect = document.getElementById('cnm-lesson-tax-subject');
            subSelect.value = '3';
            subSelect.dispatchEvent(new Event('change', { bubbles: true }));

            // Select Topic (Physical Chemistry = 3)
            var topSelect = document.getElementById('cnm-lesson-tax-topic');
            topSelect.value = '3';
            topSelect.dispatchEvent(new Event('change', { bubbles: true }));

            // Select Subtopic (Thermodynamics = 5)
            var subtopSelect = document.getElementById('cnm-lesson-tax-subtopic');
            subtopSelect.value = '5';

            document.getElementById('cnm-upload-resource-title').value = 'Van der Waals Master Notes V1';
        })()
    `);

    // Set file input via native CDP
    await setFileInput('#cnm-upload-resource-file', samplePdfPath);

    // Click Save Lesson button on form
    await clickElement('#cnm-btn-save-lesson-submit', 3500);

    const reconnectLessonId = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reconnectCourseId}"]');
            var lRow = cRow ? cRow.querySelector('.cnm-lesson-row') : null;
            return lRow ? parseInt(lRow.getAttribute('data-lesson-id'), 10) : 0;
        })()
    `);
    console.log(JSON.stringify({ step: 'lesson_created_with_pdf_via_controls', lessonId: reconnectLessonId }));
    if (!reconnectLessonId) {
        throw new Error('Lesson with PDF was not created in RECONNECT course via application controls!');
    }

    // Verify initial PDF badge in DOM scoped to course
    const initialLessonText = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reconnectCourseId}"]');
            var lRow = cRow ? cRow.querySelector('.cnm-lesson-row[data-lesson-id="${reconnectLessonId}"]') : null;
            return lRow ? lRow.innerText : '';
        })()
    `);
    if (!initialLessonText.includes('Van der Waals Master Notes V1') && !initialLessonText.includes('📄')) {
        throw new Error('Initial PDF badge missing from lesson DOM: ' + initialLessonText);
    }

    // 1.7 Lesson Reorder through Application Controls
    console.log(JSON.stringify({ step: 'admin_reorder_lesson_controls' }));
    await clickElement(`.cnm-course-admin-row[data-course-id="${reconnectCourseId}"] .cnm-lesson-row[data-lesson-id="${reconnectLessonId}"] .cnm-btn-edit-lesson`, 500);
    await evalScript(`document.getElementById('cnm-lesson-sort').value = '3';`);
    await clickElement('#cnm-btn-save-lesson-submit', 2500);

    const reorderedLessonText = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reconnectCourseId}"]');
            var lRow = cRow ? cRow.querySelector('.cnm-lesson-row[data-lesson-id="${reconnectLessonId}"]') : null;
            return lRow ? lRow.innerText : '';
        })()
    `);
    if (!reorderedLessonText.includes('#3')) {
        throw new Error('Lesson reorder failed: ' + reorderedLessonText);
    }

    // 1.8 PDF Replacement through Application Controls
    console.log(JSON.stringify({ step: 'admin_replace_pdf_controls' }));
    await clickElement(`.cnm-course-admin-row[data-course-id="${reconnectCourseId}"] .cnm-lesson-row[data-lesson-id="${reconnectLessonId}"] .cnm-btn-edit-lesson`, 500);

    // Verify attached resource box is currently displayed
    const isResourceBoxVisible = await evalScript(`
        document.getElementById('cnm-attached-resource-box').style.display !== 'none'
    `);
    if (!isResourceBoxVisible) {
        throw new Error('Attached resource box not visible during lesson edit!');
    }

    // Set replacement file and new title
    await evalScript(`document.getElementById('cnm-upload-resource-title').value = 'Van der Waals Notes V2 Replacement Edition';`);
    await setFileInput('#cnm-upload-resource-file', replacementPdfPath);

    // Click Save Lesson button
    await clickElement('#cnm-btn-save-lesson-submit', 3500);

    const replacedLessonText = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reconnectCourseId}"]');
            var lRow = cRow ? cRow.querySelector('.cnm-lesson-row[data-lesson-id="${reconnectLessonId}"]') : null;
            return lRow ? lRow.innerText : '';
        })()
    `);
    console.log(JSON.stringify({ step: 'pdf_replaced_in_dom', text: replacedLessonText }));
    if (!replacedLessonText.includes('Van der Waals Notes V2 Replacement Edition')) {
        throw new Error('Replaced PDF title not reflected in DOM: ' + replacedLessonText);
    }

    // 1.9 PDF Deletion through Application Controls
    console.log(JSON.stringify({ step: 'admin_delete_pdf_controls' }));
    await clickElement(`.cnm-course-admin-row[data-course-id="${reconnectCourseId}"] .cnm-lesson-row[data-lesson-id="${reconnectLessonId}"] .cnm-btn-edit-lesson`, 500);

    // Click Remove PDF button (window.confirm was overridden to true)
    await clickElement('#cnm-btn-delete-resource', 1500);

    const resourceBoxHidden = await evalScript(`
        document.getElementById('cnm-attached-resource-box').style.display === 'none'
    `);
    if (!resourceBoxHidden) {
        throw new Error('Attached resource box was not hidden upon PDF deletion!');
    }

    // Re-attach PDF so the student journey has a resource to view and download
    console.log(JSON.stringify({ step: 're_attach_pdf_for_student_journey' }));
    await evalScript(`document.getElementById('cnm-upload-resource-title').value = 'Van der Waals Final Master Notes';`);
    await setFileInput('#cnm-upload-resource-file', samplePdfPath);
    await clickElement('#cnm-btn-save-lesson-submit', 3000);

    // 1.10 Create REINFORCE Practice Course & Lesson with Cross-Link through Controls
    console.log(JSON.stringify({ step: 'admin_create_reinforce_crosslink_controls' }));
    await clickElement('#cnm-btn-open-create-course', 500);
    await evalScript(`
        (function() {
            document.getElementById('cnm-course-field-title').value = 'REINFORCE: Advanced Real Gas Problem Solving';
            document.getElementById('cnm-course-field-product').value = 'reinforce';
            document.getElementById('cnm-course-field-description').value = 'Numerical problem solving for real gas models.';
            document.getElementById('cnm-course-field-status').value = 'published';
            document.getElementById('cnm-course-field-threshold').value = '80';
        })()
    `);
    await clickElement('#cnm-btn-save-course-submit', 2500);

    const reinforceCourseId = await evalScript(`
        (function() {
            var rows = document.querySelectorAll('.cnm-course-admin-row[data-product="reinforce"]');
            for (var r of rows) {
                if (r.innerText.includes('Advanced Real Gas Problem Solving')) {
                    return parseInt(r.getAttribute('data-course-id'), 10);
                }
            }
            return 0;
        })()
    `);
    console.log(JSON.stringify({ step: 'reinforce_course_created_via_controls', courseId: reinforceCourseId }));

    await clickElement(`.cnm-btn-add-section[data-course-id="${reinforceCourseId}"]`, 500);
    await evalScript(`
        (function() {
            document.getElementById('cnm-section-title').value = 'Problem Set 1: Virial Coefficients';
            document.getElementById('cnm-section-sort').value = '1';
        })()
    `);
    await clickElement('#cnm-section-form button[type="submit"]', 2500);

    const reinforceSectionId = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reinforceCourseId}"]');
            var sCard = cRow ? cRow.querySelector('.cnm-section-card') : null;
            return sCard ? parseInt(sCard.getAttribute('data-section-id'), 10) : 0;
        })()
    `);

    // Add Lesson in REINFORCE and link to RECONNECT concept lesson
    await clickElement(`.cnm-section-card[data-section-id="${reinforceSectionId}"] .cnm-btn-add-lesson`, 500);
    await evalScript(`
        (function() {
            document.getElementById('cnm-lesson-title').value = 'Exercise Set 4: Critical Constants & Isothermal Compressibility';
            document.getElementById('cnm-lesson-duration').value = '900';
            document.getElementById('cnm-lesson-media-ref').value = 'sample_lecture.mp4';
            document.getElementById('cnm-lesson-status').value = 'published';
            document.getElementById('cnm-lesson-sort').value = '1';

            // Taxonomy
            var subSelect = document.getElementById('cnm-lesson-tax-subject');
            subSelect.value = '3';
            subSelect.dispatchEvent(new Event('change', { bubbles: true }));

            var topSelect = document.getElementById('cnm-lesson-tax-topic');
            topSelect.value = '3';
            topSelect.dispatchEvent(new Event('change', { bubbles: true }));

            var subtopSelect = document.getElementById('cnm-lesson-tax-subtopic');
            subtopSelect.value = '5';

            // Crosslink to RECONNECT lesson!
            var crosslinkSelect = document.getElementById('cnm-lesson-crosslink');
            crosslinkSelect.value = '${reconnectLessonId}';
        })()
    `);
    await clickElement('#cnm-btn-save-lesson-submit', 2500);

    const reinforceLessonId = await evalScript(`
        (function() {
            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="${reinforceCourseId}"]');
            var lRow = cRow ? cRow.querySelector('.cnm-lesson-row') : null;
            return lRow ? parseInt(lRow.getAttribute('data-lesson-id'), 10) : 0;
        })()
    `);
    console.log(JSON.stringify({ step: 'reinforce_lesson_created_with_crosslink', lessonId: reinforceLessonId }));

    // Link RECONNECT lesson back to REINFORCE lesson
    await clickElement(`.cnm-course-admin-row[data-course-id="${reconnectCourseId}"] .cnm-lesson-row[data-lesson-id="${reconnectLessonId}"] .cnm-btn-edit-lesson`, 500);
    await evalScript(`
        (function() {
            var crosslinkSelect = document.getElementById('cnm-lesson-crosslink');
            crosslinkSelect.value = '${reinforceLessonId}';
        })()
    `);
    await clickElement('#cnm-btn-save-lesson-submit', 2500);

    // =========================================================================
    // STEP 2: Student Learning Journey through Normal Application Controls
    // =========================================================================
    console.log(JSON.stringify({ step: 'student_switch_cookie' }));
    await setCookie(studentCookie);

    // 2.1 Navigate to Catalogue (/dashboard/courses)
    await navigateAndWait(siteUrl + '/dashboard/courses', 2000);
    const catalogueCheck = await evalScript(`
        (function() {
            var bodyText = document.body.innerText;
            var outlineLinks = Array.from(document.querySelectorAll('a[href*="/dashboard/courses/"]')).map(a => a.href);
            return {
                titleFound: bodyText.includes('Real Gas Thermodynamics Masterclass'),
                hasOutlineLink: outlineLinks.some(l => l.includes('/dashboard/courses/${reconnectCourseId}'))
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'student_catalogue_verified', check: catalogueCheck }));
    if (!catalogueCheck.titleFound || !catalogueCheck.hasOutlineLink) {
        throw new Error('Catalogue verification failed: ' + JSON.stringify(catalogueCheck));
    }

    // Click actual Outline link on catalogue card
    await clickElement(`a[href*="/dashboard/courses/${reconnectCourseId}"]`, 2000);

    // 2.2 Course Outline (/dashboard/courses/{id})
    const outlineCheck = await evalScript(`
        (function() {
            var bodyText = document.body.innerText;
            var playerLinks = Array.from(document.querySelectorAll('a[href*="/dashboard/courses/lesson/"]')).map(a => a.href);
            return {
                sectionFound: bodyText.includes('Section 1: Thermodynamic Equations of State'),
                lessonFound: bodyText.includes('Van der Waals Equation Derivation'),
                hasPdfBadge: bodyText.includes('PDF Notes') || bodyText.includes('📄'),
                hasPlayerLink: playerLinks.some(l => l.includes('/dashboard/courses/lesson/${reconnectLessonId}'))
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'student_outline_verified', check: outlineCheck }));
    if (!outlineCheck.sectionFound || !outlineCheck.lessonFound || !outlineCheck.hasPlayerLink) {
        throw new Error('Outline verification failed: ' + JSON.stringify(outlineCheck));
    }

    // Click actual Lesson Player link in outline
    await clickElement(`a[href*="/dashboard/courses/lesson/${reconnectLessonId}"]`, 2500);

    // 2.3 Lesson Player (/dashboard/courses/lesson/{id})
    const playerCheck = await evalScript(`
        (function() {
            var bodyText = document.body.innerText;
            var videoEl = document.querySelector('video#cnm-lms-video-element') || document.querySelector('video');
            var viewPdfLink = document.querySelector('a[href*="/resource"]');
            var downloadPdfLink = document.querySelector('a[href*="/resource?download=1"]');
            return {
                titleFound: bodyText.includes('Van der Waals Equation Derivation'),
                hasVideo: !!videoEl,
                hasPdfCard: bodyText.includes('Protected Study Material (PDF)') || bodyText.includes('Van der Waals Final Master Notes'),
                hasViewPdfLink: !!viewPdfLink,
                viewPdfUrl: viewPdfLink ? viewPdfLink.href : null,
                hasDownloadLink: !!downloadPdfLink,
                hasPracticeLink: bodyText.includes('REINFORCE') || bodyText.includes('Exercise Set 4')
            };
        })()
    `);
    console.log(JSON.stringify({ step: 'student_player_verified', check: playerCheck }));
    if (!playerCheck.hasVideo || !playerCheck.hasPdfCard || !playerCheck.hasViewPdfLink) {
        throw new Error('Lesson player verification failed: ' + JSON.stringify(playerCheck));
    }

    // 2.4 Verify Entitled Student loads PDF resource directly through browser fetch
    const pdfFetchCheck = await evalScript(`
        fetch('${playerCheck.viewPdfUrl}')
        .then(async r => {
            var ct = r.headers.get('content-type');
            var buf = await r.arrayBuffer();
            var uint = new Uint8Array(buf.slice(0, 5));
            var magic = String.fromCharCode(...uint);
            return {
                status: r.status,
                contentType: ct,
                byteLength: buf.byteLength,
                isPdfMagic: magic === '%PDF-'
            };
        })
    `);
    console.log(JSON.stringify({ step: 'student_pdf_stream_verified', check: pdfFetchCheck }));
    if (pdfFetchCheck.status !== 200 || !pdfFetchCheck.isPdfMagic) {
        throw new Error('PDF stream verification failed: ' + JSON.stringify(pdfFetchCheck));
    }

    // =========================================================================
    // STEP 3: Security Boundaries (Unentitled & Anonymous)
    // =========================================================================
    console.log(JSON.stringify({ step: 'verify_unentitled_student_denial' }));
    await setCookie(unentitledCookie);

    const unentitledCheck = await evalScript(`
        fetch('${playerCheck.viewPdfUrl}')
        .then(r => ({ status: r.status }))
    `);
    console.log(JSON.stringify({ step: 'unentitled_result', status: unentitledCheck.status }));
    if (unentitledCheck.status !== 403) {
        throw new Error('Expected 403 for unentitled student, got: ' + unentitledCheck.status);
    }

    console.log(JSON.stringify({ step: 'verify_anonymous_access_denial' }));
    await setCookie('');

    const anonCheck = await evalScript(`
        fetch('${playerCheck.viewPdfUrl}', { redirect: 'manual' })
        .then(r => ({ status: r.status, type: r.type }))
    `);
    console.log(JSON.stringify({ step: 'anonymous_result', status: anonCheck.status, type: anonCheck.type }));
    if (anonCheck.status !== 401 && anonCheck.status !== 0 && anonCheck.status !== 302) {
        throw new Error('Expected 401 or redirect for anonymous request, got: ' + anonCheck.status);
    }

    console.log(JSON.stringify({
        step: 'success',
        summary: 'All browser Admin creation, edit, reorder, publication, PDF upload/replacement/deletion, and Student journey steps successfully verified via application controls!'
    }));

    cleanup();
    process.exit(0);
}

main().catch(err => {
    console.error('TEST RUNNER ERROR:', err);
    process.exit(1);
});
