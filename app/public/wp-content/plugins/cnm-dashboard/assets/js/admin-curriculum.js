(function () {
    var boot = document.getElementById('cnm-curriculum-bootstrap');
    if (boot) {
        var nonce = boot.getAttribute('data-nonce') || '';
        window.cnm_rest = window.cnm_rest || { nonce: nonce };
        if (!window.cnm_rest.nonce && nonce) { window.cnm_rest.nonce = nonce; }
        try {
            window.cnm_curriculum = {
                taxonomy: JSON.parse(boot.getAttribute('data-taxonomy') || '{}'),
                publishedLessons: JSON.parse(boot.getAttribute('data-published-lessons') || '[]'),
                courses: JSON.parse(boot.getAttribute('data-courses') || '[]')
            };
        } catch (e) {
            window.cnm_curriculum = window.cnm_curriculum || { taxonomy: { subjects: [], topics: [], subtopics: [] }, publishedLessons: [], courses: [] };
        }
    }
})();
document.addEventListener('DOMContentLoaded', function() {
    var restHeaders = {
        'Content-Type': 'application/json',
        'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '')
    };

    function escapeHtml(val) {
        return String(val === null || val === undefined ? '' : val)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // Toast & Accessible Confirmation Modal Helpers
    var toastEl = document.getElementById('cnm-adm-toast');
    var toastTimer = null;
    function showAdminToast(message, isError) {
        if (!toastEl) return;
        toastEl.textContent = message;
        toastEl.classList.toggle('is-error', !!isError);
        toastEl.style.display = 'block';
        if (toastTimer) clearTimeout(toastTimer);
        toastTimer = setTimeout(function() { toastEl.style.display = 'none'; }, 3600);
    }

    var confirmModal = document.getElementById('cnm-confirm-modal');
    var confirmTitleEl = document.getElementById('cnm-confirm-modal-title');
    var confirmMsgEl = document.getElementById('cnm-confirm-modal-msg');
    var confirmOkBtn = document.getElementById('cnm-confirm-ok-btn');
    var confirmCancelBtn = document.getElementById('cnm-confirm-cancel-btn');
    var pendingConfirmFn = null;

    function closeConfirmModal() {
        if (confirmModal) confirmModal.style.display = 'none';
        pendingConfirmFn = null;
    }
    function openConfirmModal(title, message, okLabel, onConfirm) {
        if (!confirmModal) {
            if (onConfirm) onConfirm();
            return;
        }
        if (confirmTitleEl) confirmTitleEl.textContent = title || 'Confirm Action';
        if (confirmMsgEl) confirmMsgEl.textContent = message || '';
        if (confirmOkBtn) confirmOkBtn.textContent = okLabel || 'Delete';
        pendingConfirmFn = onConfirm || null;
        confirmModal.style.display = 'flex';
        if (confirmCancelBtn) confirmCancelBtn.focus();
    }
    if (confirmCancelBtn) confirmCancelBtn.addEventListener('click', closeConfirmModal);
    if (confirmOkBtn) {
        confirmOkBtn.addEventListener('click', function() {
            var fn = pendingConfirmFn;
            closeConfirmModal();
            if (typeof fn === 'function') fn();
        });
    }
    if (confirmModal) {
        confirmModal.addEventListener('click', function(e) {
            if (e.target === confirmModal) closeConfirmModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape') return;
        if (confirmModal && confirmModal.style.display === 'flex') {
            closeConfirmModal();
            return;
        }
        var modalPairs = [
            ['cnm-section-modal', 'cnm-btn-close-section-modal'],
            ['cnm-lesson-modal', 'cnm-btn-close-lesson-modal'],
            ['cnm-checkpoint-modal', 'cnm-btn-close-checkpoint-modal'],
            ['cnm-chapter-content-uploader-modal', 'cnm-btn-close-chapter-uploader'],
            ['cnm-bulk-import-modal', 'cnm-btn-close-bulk-import']
        ];
        for (var i = 0; i < modalPairs.length; i++) {
            var mEl = document.getElementById(modalPairs[i][0]);
            if (mEl && mEl.style.display !== 'none' && window.getComputedStyle(mEl).display !== 'none') {
                var closeBtn = document.getElementById(modalPairs[i][1]);
                if (closeBtn) closeBtn.click();
                else mEl.style.display = 'none';
                break;
            }
        }
    });

    // SessionStorage persistence for expanded courses (preserves visibility across reloads & browser tests)
    var OPEN_COURSES_KEY = 'cnm_admin_open_courses';
    function getStoredOpenCourses() {
        try {
            var raw = sessionStorage.getItem(OPEN_COURSES_KEY);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.map(String) : [];
        } catch (err) {
            return [];
        }
    }
    function rememberOpenCourse(courseId) {
        if (!courseId) return;
        try {
            var list = getStoredOpenCourses();
            var idStr = String(courseId);
            if (list.indexOf(idStr) === -1) {
                list.push(idStr);
                sessionStorage.setItem(OPEN_COURSES_KEY, JSON.stringify(list.slice(-25)));
            }
        } catch (err) {}
    }

    function setCourseExpanded(row, expanded) {
        if (!row) return;
        var body = row.querySelector('.cnm-course-body');
        var btn = row.querySelector('.cnm-course-accordion-btn');
        if (body) body.classList.toggle('is-collapsed', !expanded);
        if (btn) btn.setAttribute('aria-expanded', expanded ? 'true' : 'false');
    }

    // Lookup helpers from window.cnm_curriculum.courses
    function findCourseById(courseId) {
        var list = (window.cnm_curriculum && window.cnm_curriculum.courses) ? window.cnm_curriculum.courses : [];
        return list.find(function(item) { return String(item.id) === String(courseId); }) || null;
    }
    function findSectionById(courseId, sectionId) {
        var c = findCourseById(courseId);
        if (c && Array.isArray(c.sections)) {
            var found = c.sections.find(function(s) { return String(s.id) === String(sectionId); });
            if (found) return found;
        }
        var list = (window.cnm_curriculum && window.cnm_curriculum.courses) ? window.cnm_curriculum.courses : [];
        for (var i = 0; i < list.length; i++) {
            var secs = list[i].sections || [];
            for (var j = 0; j < secs.length; j++) {
                if (String(secs[j].id) === String(sectionId)) return secs[j];
            }
        }
        return null;
    }
    function findLessonById(courseId, lessonId) {
        var c = findCourseById(courseId);
        var pools = c ? [c] : ((window.cnm_curriculum && window.cnm_curriculum.courses) ? window.cnm_curriculum.courses : []);
        for (var i = 0; i < pools.length; i++) {
            var secs = pools[i].sections || [];
            for (var j = 0; j < secs.length; j++) {
                var lesArr = secs[j].lessons || [];
                for (var k = 0; k < lesArr.length; k++) {
                    if (String(lesArr[k].id) === String(lessonId)) return lesArr[k];
                }
            }
            var unsec = pools[i].unsectioned_lessons || [];
            for (var u = 0; u < unsec.length; u++) {
                if (String(unsec[u].id) === String(lessonId)) return unsec[u];
            }
        }
        return null;
    }

    // 1. Sticky Command Toolbar, Program Pills, Stream/Class Filters, Fixture Isolation & Accordions
    var filterBtns = document.querySelectorAll('.cnm-filter-pill');
    var courseRows = document.querySelectorAll('.cnm-course-admin-row');
    var searchInput = document.getElementById('cnm-curriculum-search');
    var streamSelect = document.getElementById('cnm-curriculum-stream-filter');
    var classSelect = document.getElementById('cnm-curriculum-class-filter');
    var subjectSelect = document.getElementById('cnm-curriculum-subject-filter');
    var readinessSelect = document.getElementById('cnm-curriculum-readiness-filter');
    var showFixturesCheckbox = document.getElementById('cnm-toggle-show-fixtures');
    var resultsCountEl = document.getElementById('cnm-curriculum-results-count');
    var attnChips = document.querySelectorAll('.cnm-adm-attn-chip');
    var activeProgramFilter = 'all';

    // Restore any previously interacted courses from sessionStorage
    var storedOpenIds = getStoredOpenCourses();
    if (storedOpenIds.length) {
        courseRows.forEach(function(row) {
            if (storedOpenIds.indexOf(String(row.getAttribute('data-course-id'))) !== -1) {
                setCourseExpanded(row, true);
            }
        });
    }

    document.querySelectorAll('.cnm-course-accordion-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var row = btn.closest('.cnm-course-admin-row');
            var isOpen = btn.getAttribute('aria-expanded') === 'true';
            setCourseExpanded(row, !isOpen);
            if (!isOpen && row) {
                rememberOpenCourse(row.getAttribute('data-course-id'));
            }
        });
    });

    var expandAllBtn = document.getElementById('cnm-btn-expand-all');
    var collapseAllBtn = document.getElementById('cnm-btn-collapse-all');
    if (expandAllBtn) {
        expandAllBtn.addEventListener('click', function() {
            courseRows.forEach(function(row) {
                if (row.style.display !== 'none') setCourseExpanded(row, true);
            });
        });
    }
    if (collapseAllBtn) {
        collapseAllBtn.addEventListener('click', function() {
            courseRows.forEach(function(row) { setCourseExpanded(row, false); });
        });
    }

    function updateProgramPillCounts(showFixtures) {
        filterBtns.forEach(function(b) {
            var lbl = b.getAttribute('data-label') || '';
            var cnt = showFixtures ? b.getAttribute('data-all-count') : b.getAttribute('data-real-count');
            if (lbl && cnt !== null) {
                b.textContent = lbl + ' (' + cnt + ')';
                b.classList.toggle('is-zero', parseInt(cnt, 10) === 0);
            }
        });
    }

    function applyCurriculumFilters() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var streamVal = streamSelect ? streamSelect.value : 'all';
        var classVal = classSelect ? classSelect.value : 'all';
        var subj = subjectSelect ? subjectSelect.value : 'all';
        var ready = readinessSelect ? readinessSelect.value : 'all';
        var showFixtures = showFixturesCheckbox ? showFixturesCheckbox.checked : false;
        var visibleCount = 0;
        var poolTotal = 0;

        courseRows.forEach(function(row) {
            var isFix = row.getAttribute('data-is-fixture') === '1';
            if (isFix && !showFixtures) {
                row.style.display = 'none';
                return;
            }
            poolTotal++;
            var matchProg = (activeProgramFilter === 'all' || row.getAttribute('data-product') === activeProgramFilter);

            var rowStream = row.getAttribute('data-stream') || 'shared';
            var matchStream = (streamVal === 'all')
                || (streamVal === 'shared' && rowStream === 'shared')
                || (streamVal === 'jee' && (rowStream === 'jee' || rowStream === 'shared'))
                || (streamVal === 'neet' && (rowStream === 'neet' || rowStream === 'shared'));

            var rowClass = row.getAttribute('data-class-level') || 'unset';
            var matchClass = (classVal === 'all')
                || (classVal === 'both' && rowClass === 'both')
                || (classVal === '11' && (rowClass === '11' || rowClass === 'both'))
                || (classVal === '12' && (rowClass === '12' || rowClass === 'both'));

            var rowSubj = row.getAttribute('data-subject') || 'mapping_pending';
            var matchSubj = (subj === 'all') || (subj === 'mapping_pending' ? row.getAttribute('data-tax-status') !== 'mapped' : rowSubj === subj);

            var matchReady = true;
            if (ready === 'published') matchReady = (row.getAttribute('data-status') === 'published');
            else if (ready === 'draft') matchReady = (row.getAttribute('data-status') !== 'published');
            else if (ready === 'live_degraded') matchReady = (row.getAttribute('data-live-degraded') === '1');
            else if (ready === 'video_pending') matchReady = (row.getAttribute('data-video-pending') === '1');
            else if (ready === 'mapping_pending') matchReady = (row.getAttribute('data-mapping-pending') === '1');
            else if (ready === 'unsectioned') matchReady = (row.getAttribute('data-unsectioned') === '1');

            var hay = row.getAttribute('data-search') || '';
            var matchSearch = !q || hay.indexOf(q) !== -1;

            if (matchProg && matchStream && matchClass && matchSubj && matchReady && matchSearch) {
                row.style.display = 'block';
                visibleCount++;
                if (q) setCourseExpanded(row, true);
            } else {
                row.style.display = 'none';
            }
        });

        if (resultsCountEl) {
            resultsCountEl.textContent = 'Showing ' + visibleCount + ' of ' + poolTotal + ' course' + (poolTotal === 1 ? '' : 's');
        }
        attnChips.forEach(function(chip) {
            chip.classList.toggle('is-active', chip.getAttribute('data-attn-filter') === ready);
        });
        document.querySelectorAll('.cnm-subject-stream-pill').forEach(function(sPill) {
            sPill.classList.toggle('active', (sPill.getAttribute('data-subject-pill') || 'all') === subj);
        });
    }

    function setActiveProgramPill(code) {
        activeProgramFilter = code || 'all';
        filterBtns.forEach(function(b) {
            b.classList.toggle('active', (b.getAttribute('data-filter') || 'all') === activeProgramFilter);
        });
    }

    filterBtns.forEach(function(btn) {
        btn.addEventListener('click', function() {
            setActiveProgramPill(btn.getAttribute('data-filter') || 'all');
            applyCurriculumFilters();
        });
    });

    // Quick Subject Stream Pills (Physics 26 / Chemistry 24 / Mathematics 28 / Biology 38)
    document.querySelectorAll('.cnm-subject-stream-pill').forEach(function(sPill) {
        sPill.addEventListener('click', function() {
            var targetSubj = sPill.getAttribute('data-subject-pill') || 'all';
            if (subjectSelect) {
                subjectSelect.value = targetSubj;
            }
            applyCurriculumFilters();
            if (targetSubj !== 'all') {
                courseRows.forEach(function(row) {
                    if (row.style.display !== 'none') {
                        setCourseExpanded(row, true);
                    }
                });
            }
        });
    });

    // 1-Click Sync 116 JEE/NEET Canonical Chapters Button
    var btnProvisionCanonical = document.getElementById('btnProvisionCanonicalChapters');
    if (btnProvisionCanonical) {
        btnProvisionCanonical.addEventListener('click', function() {
            var origLabel = btnProvisionCanonical.textContent;
            btnProvisionCanonical.disabled = true;
            btnProvisionCanonical.textContent = 'Syncing 116 Chapters...';

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/provision-canonical-chapters', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({})
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnProvisionCanonical.disabled = false;
                btnProvisionCanonical.textContent = origLabel;
                if (d && (d.success || d.status === 'ok')) {
                    var createdCount = parseInt(d.created_sections || d.sections_created || d.provisioned_sections || d.created_courses || 0, 10);
                    showAdminToast(d.message || '116 Canonical JEE/NEET Chapters synced and ready for direct upload.', false);
                    if (createdCount > 0 || d.reload) {
                        setTimeout(function() { window.location.reload(); }, 350);
                    }
                } else {
                    showAdminToast('Sync failed: ' + ((d && (d.message || d.error)) || 'Unable to provision canonical chapters.'), true);
                }
            })
            .catch(function(err) {
                btnProvisionCanonical.disabled = false;
                btnProvisionCanonical.textContent = origLabel;
                showAdminToast('Network error syncing chapters: ' + err.message, true);
            });
        });
    }

    if (searchInput) searchInput.addEventListener('input', applyCurriculumFilters);
    if (streamSelect) streamSelect.addEventListener('change', applyCurriculumFilters);
    if (classSelect) classSelect.addEventListener('change', applyCurriculumFilters);
    if (subjectSelect) subjectSelect.addEventListener('change', applyCurriculumFilters);
    if (readinessSelect) readinessSelect.addEventListener('change', applyCurriculumFilters);
    if (showFixturesCheckbox) {
        showFixturesCheckbox.addEventListener('change', function() {
            updateProgramPillCounts(showFixturesCheckbox.checked);
            applyCurriculumFilters();
        });
    }
    attnChips.forEach(function(chip) {
        chip.addEventListener('click', function() {
            var target = chip.getAttribute('data-attn-filter');
            if (readinessSelect) {
                readinessSelect.value = (readinessSelect.value === target) ? 'all' : target;
            }
            applyCurriculumFilters();
        });
    });

    // Hydrate deep-link query params (e.g. Ctrl+K Omnibar ?search=#1160)
    (function hydrateFiltersFromUrl() {
        var qs = new URLSearchParams(window.location.search || '');
        var hasUrlFilter = false;
        var qParam = (qs.get('search') || '').trim();
        var progParam = (qs.get('program') || '').trim().toLowerCase();
        var subjParam = (qs.get('subject') || '').trim().toLowerCase();
        var readyParam = (qs.get('readiness') || '').trim().toLowerCase();
        var streamParam = (qs.get('stream') || '').trim().toLowerCase();
        var classParam = (qs.get('class_level') || '').trim().toLowerCase();

        if (progParam) {
            filterBtns.forEach(function(b) {
                if ((b.getAttribute('data-filter') || '') === progParam) {
                    setActiveProgramPill(progParam);
                    hasUrlFilter = true;
                }
            });
        }
        if (streamParam && streamSelect) {
            streamSelect.value = streamParam;
            hasUrlFilter = true;
        }
        if (classParam && classSelect) {
            classSelect.value = classParam;
            hasUrlFilter = true;
        }
        if (subjParam && subjectSelect) {
            subjectSelect.value = subjParam;
            hasUrlFilter = true;
        }
        if (readyParam && readinessSelect) {
            readinessSelect.value = readyParam;
            hasUrlFilter = true;
        }
        if (qParam && searchInput) {
            searchInput.value = qParam;
            hasUrlFilter = true;
            var qLower = qParam.toLowerCase();
            var matchedReal = false;
            var matchedFix = false;
            courseRows.forEach(function(row) {
                var hay = row.getAttribute('data-search') || '';
                if (hay.indexOf(qLower) !== -1) {
                    if (row.getAttribute('data-is-fixture') === '1') matchedFix = true;
                    else matchedReal = true;
                }
            });
            if (!matchedReal && matchedFix && showFixturesCheckbox) {
                showFixturesCheckbox.checked = true;
                updateProgramPillCounts(true);
            }
        }
        if (hasUrlFilter) {
            applyCurriculumFilters();
            var firstMatch = Array.prototype.find.call(courseRows, function(r) { return r.style.display !== 'none'; });
            if (firstMatch) {
                setCourseExpanded(firstMatch, true);
                setTimeout(function() {
                    try { firstMatch.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) {}
                }, 80);
            }
        }
    })();

    // Live KPI & Attention Queue recalculator after status mutations
    function recalculateCurriculumKpis() {
        var list = (window.cnm_curriculum && Array.isArray(window.cnm_curriculum.courses)) ? window.cnm_curriculum.courses : [];
        var realCourses = 0;
        var pubCourses = 0;
        var draftCourses = 0;
        var chapters = 0;
        var lessonsTotal = 0;
        var lessonsPub = 0;
        var vidPend = 0;
        var mapPend = 0;
        var unsecPend = 0;
        var liveDegradedCourses = 0;

        list.forEach(function(c) {
            if (c.is_fixture_like) return;
            realCourses++;
            var cIsPub = (String(c.status || 'draft').toLowerCase() === 'published');
            if (cIsPub) pubCourses++; else draftCourses++;

            var secs = Array.isArray(c.sections) ? c.sections : [];
            var unsec = Array.isArray(c.unsectioned_lessons) ? c.unsectioned_lessons : [];
            chapters += secs.length;
            unsecPend += unsec.length;

            var cLesAll = [];
            secs.forEach(function(s) {
                (s.lessons || []).forEach(function(l) { cLesAll.push(l); });
            });
            unsec.forEach(function(u) { cLesAll.push(u); });

            var cPubLes = 0;
            var cDegLes = 0;
            cLesAll.forEach(function(l) {
                lessonsTotal++;
                var lIsPub = (String(l.status || 'draft').toLowerCase() === 'published');
                var hasMedia = !!(l.media_exists || l.media_available);
                var hasTax = ((l.taxonomy_status || '') === 'mapped') || !!l.subject_name;
                var durOk = parseInt(l.duration_seconds || 0, 10) > 0;
                var lDeg = lIsPub && (!hasMedia || !hasTax || !durOk);

                if (lIsPub) {
                    lessonsPub++;
                    cPubLes++;
                }
                if (!hasMedia) vidPend++;
                if (!hasTax) mapPend++;
                if (lDeg) cDegLes++;

                l.is_live_degraded = lDeg;
                var lRow = document.querySelector('.cnm-lesson-row[data-lesson-id="' + l.id + '"]');
                if (lRow) {
                    lRow.setAttribute('data-lesson-status', lIsPub ? 'published' : 'draft');
                    lRow.setAttribute('data-lesson-degraded', lDeg ? '1' : '0');
                    var lBtn = lRow.querySelector('.cnm-toggle-lesson-status-btn');
                    if (lBtn) {
                        lBtn.classList.remove('is-published', 'is-published-degraded', 'is-draft');
                        lBtn.classList.add(lIsPub ? (lDeg ? 'is-published-degraded' : 'is-published') : 'is-draft');
                    }
                }
            });

            var cDeg = cIsPub && (cPubLes === 0 || cDegLes > 0);
            c.is_live_degraded = cDeg;
            if (cDeg) liveDegradedCourses++;

            var cRow = document.querySelector('.cnm-course-admin-row[data-course-id="' + c.id + '"]');
            if (cRow) {
                cRow.setAttribute('data-status', cIsPub ? 'published' : 'draft');
                cRow.setAttribute('data-live-degraded', cDeg ? '1' : '0');
                var cBtn = cRow.querySelector('.cnm-toggle-course-status-btn');
                if (cBtn) {
                    cBtn.classList.remove('is-published', 'is-published-degraded', 'is-draft');
                    cBtn.classList.add(cIsPub ? (cDeg ? 'is-published-degraded' : 'is-published') : 'is-draft');
                }
            }
        });

        var kpiCoursesSub = document.getElementById('cnm-kpi-courses-sub');
        if (kpiCoursesSub) kpiCoursesSub.textContent = pubCourses + ' published Â· ' + draftCourses + ' draft Â· ' + chapters + ' chapters';

        var kpiLessonsVal = document.getElementById('cnm-kpi-lessons-val');
        if (kpiLessonsVal) kpiLessonsVal.innerHTML = lessonsPub + ' <span class="cnm-adm-health-val-unit">/ ' + lessonsTotal + '</span>';

        var kpiLessonsSub = document.getElementById('cnm-kpi-lessons-sub');
        var withVideo = Math.max(0, lessonsTotal - vidPend);
        if (kpiLessonsSub) kpiLessonsSub.textContent = lessonsPub + ' live for students Â· ' + withVideo + ' with lecture media';

        function syncAttnChip(id, label, count, dangerWhenPositive) {
            var el = document.getElementById(id);
            if (!el) return;
            el.textContent = (count === 0 ? 'âœ“ ' : '') + label + ': ' + count;
            el.classList.remove('is-danger', 'is-clear');
            if (count === 0) el.classList.add('is-clear');
            else if (dangerWhenPositive) el.classList.add('is-danger');
        }
        syncAttnChip('cnm-attn-chip-live-degraded', 'Live w/ Gaps', liveDegradedCourses, true);
        syncAttnChip('cnm-attn-chip-video', 'Video Pending', vidPend, true);
        syncAttnChip('cnm-attn-chip-mapping', 'Subtopic Pending', mapPend, false);
        syncAttnChip('cnm-attn-chip-unsectioned', 'Unsectioned', unsecPend, false);
    }

    // 2. Optimistic Non-Reloading Course Status Toggle
    document.querySelectorAll('.cnm-toggle-course-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';
            var origText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Updating...';

            fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({ status: newStatus })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                if (d.success) {
                    var isPub = (newStatus === 'published');
                    btn.setAttribute('data-current-status', newStatus);
                    btn.textContent = isPub ? 'â— Published' : 'â—‹ Draft';
                    var row = btn.closest('.cnm-course-admin-row');
                    if (row) row.setAttribute('data-status', newStatus);
                    var cObj = findCourseById(courseId);
                    if (cObj) cObj.status = newStatus;
                    recalculateCurriculumKpis();
                    showAdminToast('Course #' + courseId + ' set to ' + (isPub ? 'Published' : 'Draft') + '.', false);
                } else {
                    btn.textContent = origText;
                    showAdminToast('Failed: ' + (d.message || d.error || 'Could not update course.'), true);
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = origText;
                showAdminToast('Network error: ' + err.message, true);
            });
        });
    });

    // 3. Optimistic Non-Reloading Lesson Publish / Unpublish Toggle
    document.querySelectorAll('.cnm-toggle-lesson-status-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lessonId = btn.getAttribute('data-lesson-id');
            var currStatus = btn.getAttribute('data-current-status');
            var newStatus = currStatus === 'published' ? 'draft' : 'published';
            var endpoint = currStatus === 'published'
                ? ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/unpublish')
                : ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/publish');
            btn.disabled = true;
            var origText = btn.textContent;
            btn.textContent = '...';

            fetch(endpoint, {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({})
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btn.disabled = false;
                if (d.success) {
                    var isPub = (newStatus === 'published');
                    btn.setAttribute('data-current-status', newStatus);
                    btn.textContent = isPub ? 'â— Published' : 'â—‹ Draft';
                    var lRow = btn.closest('.cnm-lesson-row');
                    if (lRow) lRow.setAttribute('data-lesson-status', newStatus);
                    var lObj = findLessonById(null, lessonId);
                    if (lObj) lObj.status = newStatus;
                    recalculateCurriculumKpis();
                    showAdminToast('Lesson #' + lessonId + ' ' + (isPub ? 'published.' : 'reverted to draft.'), false);
                } else {
                    var msg = d.message || d.error || 'Publication check failed.';
                    if (d.missing_requirements && d.missing_requirements.length) {
                        msg += ' (' + d.missing_requirements.join('; ') + ')';
                    }
                    showAdminToast(msg, true);
                    btn.textContent = origText;
                }
            })
            .catch(function(err) {
                btn.disabled = false;
                btn.textContent = origText;
                showAdminToast('Network error: ' + err.message, true);
            });
        });
    });

    // 4. Create / Edit Course Modal
    var openCreateCourseBtn = document.getElementById('cnm-btn-open-create-course');
    var coursePanel = document.getElementById('cnm-create-course-panel');
    var closeCourseBtn = document.getElementById('cnm-btn-close-create-course');
    var cancelCourseBtn = document.getElementById('cnm-btn-cancel-create-course');
    var courseForm = document.getElementById('cnm-create-course-form');

    if (openCreateCourseBtn && coursePanel) {
        openCreateCourseBtn.addEventListener('click', function() {
            document.getElementById('cnm-course-form-title').textContent = 'Create New Course';
            document.getElementById('cnm-course-field-id').value = '';
            courseForm.reset();
            coursePanel.style.display = 'block';
            coursePanel.scrollIntoView({ behavior: 'smooth' });
        });
    }
    var hideCoursePanel = function() { if (coursePanel) coursePanel.style.display = 'none'; };
    if (closeCourseBtn) closeCourseBtn.addEventListener('click', hideCoursePanel);
    if (cancelCourseBtn) cancelCourseBtn.addEventListener('click', hideCoursePanel);

    document.querySelectorAll('.cnm-btn-edit-course').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var data = findCourseById(courseId) || (btn.getAttribute('data-course') ? JSON.parse(btn.getAttribute('data-course')) : null);
            if (!data) return;
            var meta = data.meta || data.course_meta || {};
            document.getElementById('cnm-course-form-title').textContent = 'Edit Course #' + data.id;
            document.getElementById('cnm-course-field-id').value = data.id;
            document.getElementById('cnm-course-field-title').value = data.title || '';
            document.getElementById('cnm-course-field-product').value = data.product_code || 'reconnect';
            document.getElementById('cnm-course-field-exam-stream').value = meta.exam_stream || data.exam_stream || 'JEE';
            document.getElementById('cnm-course-field-class-level').value = meta.class_level || data.class_level || '11 & 12';
            document.getElementById('cnm-course-field-subject').value = meta.subject_id || data.subject_id || '';
            document.getElementById('cnm-course-field-description').value = data.description || '';
            document.getElementById('cnm-course-field-threshold').value = data.completion_threshold_pct || 85;
            document.getElementById('cnm-course-field-status').value = data.status || 'draft';
            document.getElementById('cnm-course-field-sort').value = data.sort_order || 0;
            coursePanel.style.display = 'block';
            coursePanel.scrollIntoView({ behavior: 'smooth' });
        });
    });

    document.querySelectorAll('.cnm-btn-delete-course').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var courseTitle = btn.getAttribute('data-course-title') || ('Course #' + courseId);
            openConfirmModal(
                'Delete Course #' + courseId + '?',
                'Permanently delete "' + courseTitle + '"? All chapters and lessons inside will be permanently deleted.',
                'Delete Course',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/' + courseId, { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) window.location.reload();
                        else showAdminToast('Error: ' + (d.message || d.error), true);
                    });
                }
            );
        });
    });

    if (courseForm) {
        courseForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var courseId = document.getElementById('cnm-course-field-id').value;
            var subjVal = document.getElementById('cnm-course-field-subject').value;
            var payload = {
                title: document.getElementById('cnm-course-field-title').value,
                product_code: document.getElementById('cnm-course-field-product').value,
                exam_stream: document.getElementById('cnm-course-field-exam-stream').value,
                class_level: document.getElementById('cnm-course-field-class-level').value,
                subject_id: subjVal ? parseInt(subjVal, 10) : null,
                description: document.getElementById('cnm-course-field-description').value,
                completion_threshold_pct: parseInt(document.getElementById('cnm-course-field-threshold').value, 10),
                status: document.getElementById('cnm-course-field-status').value,
                sort_order: parseInt(document.getElementById('cnm-course-field-sort').value, 10)
            };

            var url = courseId ? ('/wp-json/cnm-dashboard/v1/courses/' + courseId) : '/wp-json/cnm-dashboard/v1/courses';
            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    var savedId = courseId || d.course_id || (d.course && d.course.id);
                    if (savedId) rememberOpenCourse(savedId);
                    window.location.reload();
                } else {
                    showAdminToast('Error: ' + (d.message || d.error), true);
                }
            })
            .catch(function(err) { showAdminToast('Request failed: ' + err.message, true); });
        });
    }

    // 5. Section / Chapter Modal
    var sectionModal = document.getElementById('cnm-section-modal');
    var sectionForm = document.getElementById('cnm-section-form');
    var closeSectionBtn = document.getElementById('cnm-btn-close-section-modal');
    var cancelSectionBtn = document.getElementById('cnm-btn-cancel-section');
    var secSubjSelect = document.getElementById('cnm-section-subject-id');
    var secTopicSelect = document.getElementById('cnm-section-topic-id');

    function populateSectionTopics(subjectId, selectedTopicId) {
        if (!secTopicSelect) return;
        secTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        if (!subjectId) return;
        var topics = window.cnm_curriculum.taxonomy.topics || [];
        topics.forEach(function(t) {
            if (parseInt(t.subject_id, 10) === parseInt(subjectId, 10)) {
                var opt = document.createElement('option');
                opt.value = t.topic_id;
                opt.textContent = t.topic_name + (t.chapter_key ? ' [' + t.chapter_key + ']' : '');
                if (selectedTopicId && parseInt(selectedTopicId, 10) === parseInt(t.topic_id, 10)) {
                    opt.selected = true;
                }
                secTopicSelect.appendChild(opt);
            }
        });
    }
    if (secSubjSelect) {
        secSubjSelect.addEventListener('change', function() {
            populateSectionTopics(this.value, null);
        });
    }

    var hideSectionModal = function() { if (sectionModal) sectionModal.style.display = 'none'; };
    if (closeSectionBtn) closeSectionBtn.addEventListener('click', hideSectionModal);
    if (cancelSectionBtn) cancelSectionBtn.addEventListener('click', hideSectionModal);

    function getNextSectionSortOrder(courseId) {
        var c = findCourseById(courseId);
        var secs = (c && Array.isArray(c.sections)) ? c.sections : [];
        var maxSort = 0;
        secs.forEach(function(s) {
            var sv = parseInt(s.sort_order || 0, 10);
            if (sv > maxSort) maxSort = sv;
        });
        return Math.max(1, maxSort + 1);
    }

    function getNextLessonSortOrder(courseId, sectionId) {
        var sec = findSectionById(courseId, sectionId);
        var lesArr = (sec && Array.isArray(sec.lessons)) ? sec.lessons : [];
        var maxSort = 0;
        lesArr.forEach(function(l) {
            var lv = parseInt(l.sort_order || 0, 10);
            if (lv > maxSort) maxSort = lv;
        });
        return Math.max(1, maxSort + 1);
    }

    document.querySelectorAll('.cnm-btn-add-section, .cnm-btn-empty-add-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var courseTitle = btn.getAttribute('data-course-title');
            document.getElementById('cnm-section-modal-title').textContent = 'Add Chapter (' + courseTitle + ')';
            document.getElementById('cnm-section-course-id').value = courseId;
            document.getElementById('cnm-section-id').value = '';
            sectionForm.reset();
            document.getElementById('cnm-section-sort').value = getNextSectionSortOrder(courseId);
            populateSectionTopics(null, null);
            sectionModal.style.display = 'flex';
        });
    });

    // 1-Click Chapter / Lesson Sibling Reorder (â†‘ / â†“)
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-adm-reorder-btn');
        if (!btn || btn.disabled) return;
        var rType = btn.getAttribute('data-reorder-type');
        var dir = btn.getAttribute('data-direction');
        var courseId = btn.getAttribute('data-course-id');
        var sectionId = btn.getAttribute('data-section-id');
        var lessonId = btn.getAttribute('data-lesson-id');
        var courseObj = findCourseById(courseId);
        if (!courseObj) return;

        var items = [];
        var endpointPrefix = '';
        var targetId = '';
        if (rType === 'section') {
            items = Array.isArray(courseObj.sections) ? courseObj.sections.slice() : [];
            endpointPrefix = '/wp-json/cnm-dashboard/v1/courses/sections/';
            targetId = sectionId;
        } else if (rType === 'lesson') {
            var secObj = findSectionById(courseId, sectionId);
            items = (secObj && Array.isArray(secObj.lessons)) ? secObj.lessons.slice() : [];
            endpointPrefix = '/wp-json/cnm-dashboard/v1/courses/lessons/';
            targetId = lessonId;
        }
        if (items.length < 2) return;

        var idx = items.findIndex(function(it) { return String(it.id) === String(targetId); });
        if (idx === -1) return;
        var swapIdx = dir === 'up' ? idx - 1 : idx + 1;
        if (swapIdx < 0 || swapIdx >= items.length) return;

        var tmp = items[idx];
        items[idx] = items[swapIdx];
        items[swapIdx] = tmp;

        var updates = [];
        items.forEach(function(it, orderIdx) {
            var nextSort = orderIdx + 1;
            if (parseInt(it.sort_order || 0, 10) !== nextSort) {
                updates.push(
                    fetch(endpointPrefix + it.id, {
                        method: 'POST',
                        headers: restHeaders,
                        body: JSON.stringify({ sort_order: nextSort })
                    }).then(function(r) { return r.json(); })
                );
            }
        });

        btn.disabled = true;
        Promise.all(updates)
            .then(function(results) {
                var failed = results.find(function(res) { return !res || !res.success; });
                if (failed) {
                    throw new Error(failed.message || failed.error || 'Reorder failed.');
                }
                rememberOpenCourse(courseId);
                window.location.reload();
            })
            .catch(function(err) {
                btn.disabled = false;
                showAdminToast('Reorder failed: ' + err.message, true);
            });
    });

    document.querySelectorAll('.cnm-btn-edit-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var sectionId = btn.getAttribute('data-section-id');
            var data = findSectionById(courseId, sectionId) || (btn.getAttribute('data-section') ? JSON.parse(btn.getAttribute('data-section')) : null);
            if (!data) return;
            var meta = data.meta || data.section_meta || {};
            document.getElementById('cnm-section-modal-title').textContent = 'Edit Chapter #' + data.id;
            document.getElementById('cnm-section-course-id').value = data.course_id || courseId;
            document.getElementById('cnm-section-id').value = data.id;
            document.getElementById('cnm-section-title').value = data.title || '';
            document.getElementById('cnm-section-sort').value = data.sort_order || 0;
            document.getElementById('cnm-section-exam-stream').value = meta.exam_stream || data.exam_stream || 'JEE';
            document.getElementById('cnm-section-class-level').value = meta.class_level || data.class_level || '11 & 12';
            var subjId = meta.subject_id || data.subject_id || '';
            var topId = meta.topic_id || data.topic_id || '';
            secSubjSelect.value = subjId;
            populateSectionTopics(subjId, topId);
            document.getElementById('cnm-section-prereq-lesson-id').value = meta.prerequisite_lesson_id || data.prerequisite_lesson_id || '';
            document.getElementById('cnm-section-prereq-note').value = meta.prerequisite_note || data.prerequisite_note || '';
            sectionModal.style.display = 'flex';
        });
    });

    document.querySelectorAll('.cnm-btn-delete-section').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var sectionId = btn.getAttribute('data-section-id');
            var secTitle = btn.getAttribute('data-section-title') || ('Chapter #' + sectionId);
            openConfirmModal(
                'Delete Chapter?',
                'Are you sure you want to delete "' + secTitle + '"?',
                'Delete Chapter',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/sections/' + sectionId, { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) window.location.reload();
                        else showAdminToast('Error: ' + (d.message || d.error), true);
                    });
                }
            );
        });
    });

    if (sectionForm) {
        sectionForm.addEventListener('submit', function(e) {
            e.preventDefault();
            var sectionId = document.getElementById('cnm-section-id').value;
            var courseId = document.getElementById('cnm-section-course-id').value;
            var sSubj = secSubjSelect ? secSubjSelect.value : '';
            var sTop = secTopicSelect ? secTopicSelect.value : '';
            var sPrereq = document.getElementById('cnm-section-prereq-lesson-id').value;
            var payload = {
                course_id: parseInt(courseId, 10),
                title: document.getElementById('cnm-section-title').value,
                sort_order: parseInt(document.getElementById('cnm-section-sort').value, 10),
                exam_stream: document.getElementById('cnm-section-exam-stream').value,
                class_level: document.getElementById('cnm-section-class-level').value,
                subject_id: sSubj ? parseInt(sSubj, 10) : null,
                topic_id: sTop ? parseInt(sTop, 10) : null,
                prerequisite_lesson_id: sPrereq ? parseInt(sPrereq, 10) : null,
                prerequisite_note: document.getElementById('cnm-section-prereq-note').value
            };

            var url = sectionId ? ('/wp-json/cnm-dashboard/v1/courses/sections/' + sectionId) : ('/wp-json/cnm-dashboard/v1/courses/' + courseId + '/sections');
            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    rememberOpenCourse(courseId);
                    window.location.reload();
                } else {
                    showAdminToast('Error: ' + (d.message || d.error), true);
                }
            });
        });
    }

    // 6. Comprehensive Lesson Modal with Supplements, Captions, Video XHR & Cascading Taxonomy
    var lessonModal = document.getElementById('cnm-lesson-modal');
    var lessonForm = document.getElementById('cnm-lesson-form');
    var closeLessonBtn = document.getElementById('cnm-btn-close-lesson-modal');
    var cancelLessonBtn = document.getElementById('cnm-btn-cancel-lesson');
    var taxSubjectSelect = document.getElementById('cnm-lesson-tax-subject');
    var taxTopicSelect = document.getElementById('cnm-lesson-tax-topic');
    var taxSubTopicSelect = document.getElementById('cnm-lesson-tax-subtopic');
    var taxStatusBadge = document.getElementById('cnm-lesson-tax-status-badge');
    var lessonPreviewLink = document.getElementById('cnm-lesson-preview-link');
    var lessonModalError = document.getElementById('cnm-lesson-modal-error');
    var lessonModalSuccess = document.getElementById('cnm-lesson-modal-success');

    var hideLessonModal = function() { if (lessonModal) lessonModal.style.display = 'none'; };
    if (closeLessonBtn) closeLessonBtn.addEventListener('click', hideLessonModal);
    if (cancelLessonBtn) cancelLessonBtn.addEventListener('click', hideLessonModal);

    function updateTaxonomyStatusBadge() {
        if (!taxStatusBadge) return;
        taxStatusBadge.classList.remove('cnm-badge-mapped', 'cnm-badge-pending');
        if (taxSubjectSelect.value && taxTopicSelect.value && taxSubTopicSelect.value) {
            taxStatusBadge.textContent = 'Taxonomy Mapped';
            taxStatusBadge.classList.add('cnm-badge-mapped');
        } else {
            taxStatusBadge.textContent = 'Mapping pending';
            taxStatusBadge.classList.add('cnm-badge-pending');
        }
    }

    function populateTaxonomyTopics(subjectId, selectedTopicId) {
        taxTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        taxSubTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        if (!subjectId) { updateTaxonomyStatusBadge(); return; }

        var topics = window.cnm_curriculum.taxonomy.topics || [];
        topics.forEach(function(t) {
            if (parseInt(t.subject_id, 10) === parseInt(subjectId, 10)) {
                var opt = document.createElement('option');
                opt.value = t.topic_id;
                opt.textContent = t.topic_name;
                if (selectedTopicId && parseInt(selectedTopicId, 10) === parseInt(t.topic_id, 10)) {
                    opt.selected = true;
                }
                taxTopicSelect.appendChild(opt);
            }
        });
        updateTaxonomyStatusBadge();
    }

    function populateTaxonomySubtopics(topicId, selectedSubTopicId) {
        taxSubTopicSelect.innerHTML = '<option value="">-- Mapping pending --</option>';
        if (!topicId) { updateTaxonomyStatusBadge(); return; }

        var subtopics = window.cnm_curriculum.taxonomy.subtopics || [];
        subtopics.forEach(function(s) {
            if (parseInt(s.topic_id, 10) === parseInt(topicId, 10)) {
                var opt = document.createElement('option');
                opt.value = s.sub_topic_id;
                opt.textContent = s.sub_topic_name + (s.weightage_label ? ' (~' + s.weightage_label + (s.yield_short ? ' Â· ' + s.yield_short : '') + ')' : '');
                if (selectedSubTopicId && parseInt(selectedSubTopicId, 10) === parseInt(s.sub_topic_id, 10)) {
                    opt.selected = true;
                }
                taxSubTopicSelect.appendChild(opt);
            }
        });
        updateTaxonomyStatusBadge();
    }

    if (taxSubjectSelect) {
        taxSubjectSelect.addEventListener('change', function() {
            populateTaxonomyTopics(this.value, null);
        });
    }
    if (taxTopicSelect) {
        taxTopicSelect.addEventListener('change', function() {
            populateTaxonomySubtopics(this.value, null);
        });
    }
    if (taxSubTopicSelect) {
        taxSubTopicSelect.addEventListener('change', updateTaxonomyStatusBadge);
    }

    function setupLessonSectionDropdown(courseId, selectedSectionId) {
        var sectionSelect = document.getElementById('cnm-lesson-section-id');
        sectionSelect.innerHTML = '';
        var courses = window.cnm_curriculum.courses || [];
        var c = courses.find(function(item) { return parseInt(item.id, 10) === parseInt(courseId, 10); });
        if (c && c.sections) {
            c.sections.forEach(function(s) {
                var opt = document.createElement('option');
                opt.value = s.id;
                opt.textContent = s.title;
                if (selectedSectionId && parseInt(selectedSectionId, 10) === parseInt(s.id, 10)) {
                    opt.selected = true;
                }
                sectionSelect.appendChild(opt);
            });
        }
    }

    function setupCrosslinkDropdown(courseProductCode, currentLinkedId) {
        var crosslinkSelect = document.getElementById('cnm-lesson-crosslink');
        var crosslinkLabel = document.getElementById('cnm-crosslink-label');
        crosslinkSelect.value = currentLinkedId || '';

        if (courseProductCode === 'reconnect') {
            crosslinkLabel.textContent = 'Link to REINFORCE (Problem-Solving / Worked Solution)';
        } else if (courseProductCode === 'reinforce') {
            crosslinkLabel.textContent = 'Link to RECONNECT (Core Theory / Concept Lecture)';
        } else {
            crosslinkLabel.textContent = 'Link to Related Practice / Concept Lecture';
        }
    }

    function formatOutlineLines(outlineArr) {
        if (!Array.isArray(outlineArr) || !outlineArr.length) return '';
        return outlineArr.map(function(item) {
            var secs = parseInt(item.timestamp_seconds || 0, 10);
            var mm = String(Math.floor(secs / 60)).padStart(2, '0');
            var ss = String(secs % 60).padStart(2, '0');
            return mm + ':' + ss + ' | ' + (item.title || '');
        }).join('\n');
    }

    function parseOutlineLines(text) {
        if (!text || !text.trim()) return [];
        var lines = text.split('\n');
        var out = [];
        lines.forEach(function(line) {
            var trimmed = line.trim();
            if (!trimmed) return;
            var parts = trimmed.split('|');
            if (parts.length >= 2) {
                var timeStr = parts[0].trim();
                var titleStr = parts.slice(1).join('|').trim();
                var timeParts = timeStr.split(':');
                var secs = 0;
                if (timeParts.length === 2) {
                    secs = (parseInt(timeParts[0], 10) || 0) * 60 + (parseInt(timeParts[1], 10) || 0);
                } else {
                    secs = parseInt(timeStr, 10) || 0;
                }
                if (titleStr) {
                    out.push({ timestamp_seconds: secs, title: titleStr });
                }
            } else {
                out.push({ timestamp_seconds: 0, title: trimmed });
            }
        });
        return out;
    }

    function renderAttachedVisualsList(lessonId, visuals) {
        var listEl = document.getElementById('cnm-attached-visuals-list');
        if (!listEl) return;
        listEl.textContent = '';
        if (!Array.isArray(visuals) || !visuals.length) {
            var emptyDiv = document.createElement('div');
            emptyDiv.style.cssText = 'font-size: 11.5px; color: var(--cnm-cur-muted); font-style: italic;';
            emptyDiv.textContent = 'No concept visuals attached yet.';
            listEl.appendChild(emptyDiv);
            return;
        }
        visuals.forEach(function(v) {
            var row = document.createElement('div');
            row.className = 'cnm-cur-subpanel';
            row.style.cssText = 'display: flex; justify-content: space-between; align-items: center; padding: 6px 10px; margin-bottom: 0; font-size: 12px; gap: 8px; flex-wrap: wrap;';

            var left = document.createElement('div');
            var labelEl = document.createElement('strong');
            labelEl.style.color = 'var(--cnm-cur-accent)';
            labelEl.textContent = (v.label || 'Visual') + ': ';
            var titleEl = document.createElement('span');
            titleEl.style.color = 'var(--cnm-cur-text)';
            titleEl.textContent = v.title || v.filename || '';
            var altEl = document.createElement('span');
            altEl.style.color = 'var(--cnm-cur-muted)';
            altEl.textContent = ' (Alt: ' + (v.alt_text || '') + ')';
            left.appendChild(labelEl);
            left.appendChild(titleEl);
            left.appendChild(altEl);

            var right = document.createElement('div');
            right.style.cssText = 'display: flex; gap: 6px; align-items: center;';
            var viewLink = document.createElement('a');
            viewLink.href = '/dashboard/courses/lesson/' + encodeURIComponent(String(lessonId)) + '/visual/' + encodeURIComponent(String(v.id)) + '?preview=1';
            viewLink.target = '_blank';
            viewLink.className = 'cnm-adm-btn-ghost cnm-cur-link-btn';
            viewLink.textContent = 'View';
            var delBtn = document.createElement('button');
            delBtn.type = 'button';
            delBtn.className = 'cnm-btn-del-visual cnm-adm-btn-danger-quiet';
            delBtn.setAttribute('data-visual-id', String(v.id));
            delBtn.style.cssText = 'width: auto; padding: 0 10px;';
            delBtn.textContent = 'Remove';
            right.appendChild(viewLink);
            right.appendChild(delBtn);

            row.appendChild(left);
            row.appendChild(right);
            listEl.appendChild(row);
        });
    }

    // Live mm:ss duration readout & 1-click sample video chip
    var durInput = document.getElementById('cnm-lesson-duration');
    var durReadout = document.getElementById('cnm-lesson-duration-readout');
    function updateDurationReadout() {
        if (!durInput || !durReadout) return;
        var secs = Math.max(0, parseInt(durInput.value || '0', 10) || 0);
        if (secs >= 3600) {
            durReadout.textContent = Math.floor(secs / 3600) + 'h ' + Math.floor((secs % 3600) / 60) + 'm';
        } else {
            durReadout.textContent = String(Math.floor(secs / 60)).padStart(2, '0') + ':' + String(secs % 60).padStart(2, '0');
        }
    }
    if (durInput) durInput.addEventListener('input', updateDurationReadout);

    var useSampleBtn = document.getElementById('cnm-btn-use-sample-video');
    if (useSampleBtn) {
        useSampleBtn.addEventListener('click', function() {
            var mediaField = document.getElementById('cnm-lesson-media-ref');
            if (mediaField) mediaField.value = 'sample_lecture.mp4';
        });
    }

    // Visual Row Builders for Formula Chart & Handbook Sections
    var formulaBuilderEl = document.getElementById('cnm-formula-visual-builder');
    var formulaJsonTextarea = document.getElementById('cnm-formula-chart-entries');
    var formulaJsonWrap = document.getElementById('cnm-formula-json-wrap');
    var addFormulaRowBtn = document.getElementById('cnm-btn-add-formula-row');
    var toggleFormulaJsonBtn = document.getElementById('cnm-btn-toggle-formula-json');

    function syncFormulaBuilderToJson() {
        if (!formulaBuilderEl || !formulaJsonTextarea) return;
        var rows = formulaBuilderEl.querySelectorAll('.cnm-vbuilder-row');
        var out = [];
        rows.forEach(function(r) {
            var name = (r.querySelector('[data-f="name"]').value || '').trim();
            var expr = (r.querySelector('[data-f="expression"]').value || '').trim();
            var units = (r.querySelector('[data-f="units"]').value || '').trim();
            var cond = (r.querySelector('[data-f="conditions"]').value || '').trim();
            if (name || expr || units || cond) {
                out.push({ name: name, expression: expr, units: units, conditions: cond });
            }
        });
        formulaJsonTextarea.value = out.length ? JSON.stringify(out, null, 2) : '';
    }
    function appendFormulaRow(item) {
        if (!formulaBuilderEl) return;
        item = item || {};
        var row = document.createElement('div');
        row.className = 'cnm-vbuilder-row';
        var fields = [
            { k: 'name', ph: 'Formula Name (e.g. Moment of Inertia)' },
            { k: 'expression', ph: 'Expression (e.g. I = Î£ m_i r_iÂ²)' },
            { k: 'units', ph: 'Units (e.g. kgÂ·mÂ²)' },
            { k: 'conditions', ph: 'Axis / Conditions' }
        ];
        fields.forEach(function(f) {
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.setAttribute('data-f', f.k);
            inp.placeholder = f.ph;
            inp.value = item[f.k] || '';
            inp.addEventListener('input', syncFormulaBuilderToJson);
            row.appendChild(inp);
        });
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'cnm-vbuilder-del-btn';
        del.textContent = 'Ã—';
        del.title = 'Remove row';
        del.addEventListener('click', function() { row.remove(); syncFormulaBuilderToJson(); });
        row.appendChild(del);
        formulaBuilderEl.appendChild(row);
    }
    function hydrateFormulaBuilderFromJson() {
        if (!formulaBuilderEl || !formulaJsonTextarea) return;
        formulaBuilderEl.innerHTML = '';
        var raw = formulaJsonTextarea.value.trim();
        if (!raw) return;
        try {
            var arr = JSON.parse(raw);
            if (Array.isArray(arr)) arr.forEach(appendFormulaRow);
        } catch (err) {}
    }
    if (addFormulaRowBtn) addFormulaRowBtn.addEventListener('click', function() { appendFormulaRow({}); });
    if (toggleFormulaJsonBtn && formulaJsonWrap) {
        toggleFormulaJsonBtn.addEventListener('click', function() {
            formulaJsonWrap.style.display = (formulaJsonWrap.style.display === 'none') ? 'block' : 'none';
        });
    }
    if (formulaJsonTextarea) formulaJsonTextarea.addEventListener('blur', hydrateFormulaBuilderFromJson);

    var handbookBuilderEl = document.getElementById('cnm-handbook-visual-builder');
    var handbookJsonTextarea = document.getElementById('cnm-handbook-sections');
    var handbookJsonWrap = document.getElementById('cnm-handbook-json-wrap');
    var addHandbookRowBtn = document.getElementById('cnm-btn-add-handbook-row');
    var toggleHandbookJsonBtn = document.getElementById('cnm-btn-toggle-handbook-json');

    function syncHandbookBuilderToJson() {
        if (!handbookBuilderEl || !handbookJsonTextarea) return;
        var rows = handbookBuilderEl.querySelectorAll('.cnm-vbuilder-row');
        var out = [];
        rows.forEach(function(r, idx) {
            var title = (r.querySelector('[data-h="title"]').value || '').trim();
            var content = (r.querySelector('[data-h="content"]').value || '').trim();
            var takeaway = (r.querySelector('[data-h="key_takeaway"]').value || '').trim();
            var fnote = (r.querySelector('[data-h="formula_note"]').value || '').trim();
            if (title || content || takeaway || fnote) {
                out.push({ id: 'sec-' + (idx + 1), title: title, content: content, key_takeaway: takeaway, formula_note: fnote });
            }
        });
        handbookJsonTextarea.value = out.length ? JSON.stringify(out, null, 2) : '';
    }
    function appendHandbookRow(item) {
        if (!handbookBuilderEl) return;
        item = item || {};
        var row = document.createElement('div');
        row.className = 'cnm-vbuilder-row';
        var fields = [
            { k: 'title', ph: 'Section Title' },
            { k: 'content', ph: 'Concept Explanation' },
            { k: 'key_takeaway', ph: 'Key Takeaway' },
            { k: 'formula_note', ph: 'Formula Note' }
        ];
        fields.forEach(function(f) {
            var inp = document.createElement('input');
            inp.type = 'text';
            inp.setAttribute('data-h', f.k);
            inp.placeholder = f.ph;
            inp.value = item[f.k] || '';
            inp.addEventListener('input', syncHandbookBuilderToJson);
            row.appendChild(inp);
        });
        var del = document.createElement('button');
        del.type = 'button';
        del.className = 'cnm-vbuilder-del-btn';
        del.textContent = 'Ã—';
        del.title = 'Remove section';
        del.addEventListener('click', function() { row.remove(); syncHandbookBuilderToJson(); });
        row.appendChild(del);
        handbookBuilderEl.appendChild(row);
    }
    function hydrateHandbookBuilderFromJson() {
        if (!handbookBuilderEl || !handbookJsonTextarea) return;
        handbookBuilderEl.innerHTML = '';
        var raw = handbookJsonTextarea.value.trim();
        if (!raw) return;
        try {
            var arr = JSON.parse(raw);
            if (Array.isArray(arr)) arr.forEach(appendHandbookRow);
        } catch (err) {}
    }
    if (addHandbookRowBtn) addHandbookRowBtn.addEventListener('click', function() { appendHandbookRow({}); });
    if (toggleHandbookJsonBtn && handbookJsonWrap) {
        toggleHandbookJsonBtn.addEventListener('click', function() {
            handbookJsonWrap.style.display = (handbookJsonWrap.style.display === 'none') ? 'block' : 'none';
        });
    }
    if (handbookJsonTextarea) handbookJsonTextarea.addEventListener('blur', hydrateHandbookBuilderFromJson);

    // Open Lesson Modal for New Lesson
    var lessonSectionSelectEl = document.getElementById('cnm-lesson-section-id');
    if (lessonSectionSelectEl) {
        lessonSectionSelectEl.addEventListener('change', function() {
            var isNewLesson = !document.getElementById('cnm-lesson-id').value;
            if (isNewLesson) {
                var cId = document.getElementById('cnm-lesson-course-id').value;
                document.getElementById('cnm-lesson-sort').value = getNextLessonSortOrder(cId, this.value);
            }
        });
    }

    document.querySelectorAll('.cnm-btn-add-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var sectionId = btn.getAttribute('data-section-id');
            var productCode = btn.getAttribute('data-product-code');

            document.getElementById('cnm-lesson-modal-title').textContent = 'Add Lesson';
            document.getElementById('cnm-lesson-course-id').value = courseId;
            document.getElementById('cnm-lesson-id').value = '';
            document.getElementById('cnm-attached-resource-box').style.display = 'none';
            document.getElementById('cnm-attached-captions-box').style.display = 'none';
            if (lessonPreviewLink) lessonPreviewLink.style.display = 'none';
            document.getElementById('cnm-supplements-save-hint').style.display = 'inline';
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            lessonForm.reset();
            setupLessonSectionDropdown(courseId, sectionId);
            setupCrosslinkDropdown(productCode, '');
            populateTaxonomyTopics(null, null);
            document.getElementById('cnm-lesson-sort').value = getNextLessonSortOrder(courseId, sectionId);
            document.getElementById('cnm-lesson-duration').value = 600;
            updateDurationReadout();
            document.getElementById('cnm-lesson-media-ref').value = '';
            document.getElementById('cnm-lesson-description').value = '';
            document.getElementById('cnm-lesson-outline-text').value = '';
            document.getElementById('cnm-formula-chart-title').value = '';
            document.getElementById('cnm-formula-chart-overview').value = '';
            document.getElementById('cnm-formula-chart-entries').value = '';
            hydrateFormulaBuilderFromJson();
            document.getElementById('cnm-handbook-title').value = '';
            document.getElementById('cnm-handbook-summary').value = '';
            document.getElementById('cnm-handbook-sections').value = '';
            hydrateHandbookBuilderFromJson();
            renderAttachedVisualsList('', []);
            lessonModal.style.display = 'flex';
        });
    });

    // Open Lesson Modal for Edit
    document.querySelectorAll('.cnm-btn-edit-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var courseId = btn.getAttribute('data-course-id');
            var lessonId = btn.getAttribute('data-lesson-id');
            var les = findLessonById(courseId, lessonId) || (btn.getAttribute('data-lesson') ? JSON.parse(btn.getAttribute('data-lesson')) : null);
            if (!les) return;
            var productCode = btn.getAttribute('data-product-code');

            document.getElementById('cnm-lesson-modal-title').textContent = 'Edit Lesson #' + les.id;
            document.getElementById('cnm-lesson-course-id').value = courseId;
            document.getElementById('cnm-lesson-id').value = les.id;
            document.getElementById('cnm-lesson-title').value = les.title || '';
            document.getElementById('cnm-lesson-duration').value = les.duration_seconds || 600;
            updateDurationReadout();
            document.getElementById('cnm-lesson-status').value = les.status || 'draft';
            document.getElementById('cnm-lesson-sort').value = les.sort_order || 0;
            document.getElementById('cnm-lesson-media-ref').value = les.media_reference || '';
            document.getElementById('cnm-lesson-description').value = les.description || '';
            document.getElementById('cnm-lesson-outline-text').value = formatOutlineLines(les.lesson_outline || []);
            document.getElementById('cnm-supplements-save-hint').style.display = 'none';
            if (lessonPreviewLink) {
                lessonPreviewLink.href = '/dashboard/courses/lesson/' + les.id + '?preview=1';
                lessonPreviewLink.style.display = 'inline-block';
            }
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            setupLessonSectionDropdown(courseId, les.section_id);

            // Setup crosslinks
            var linkedId = (productCode === 'reconnect') ? les.linked_practice_lesson_id : les.linked_concept_lesson_id;
            setupCrosslinkDropdown(productCode, linkedId);

            // Setup taxonomy
            if (les.subject_id) {
                taxSubjectSelect.value = les.subject_id;
                populateTaxonomyTopics(les.subject_id, les.topic_id);
                if (les.topic_id) {
                    populateTaxonomySubtopics(les.topic_id, les.sub_topic_id);
                }
            } else {
                taxSubjectSelect.value = '';
                populateTaxonomyTopics(null, null);
            }

            // Captions UI
            var capBox = document.getElementById('cnm-attached-captions-box');
            if (les.has_captions && les.captions) {
                capBox.style.display = 'flex';
                document.getElementById('cnm-attached-captions-label').textContent = 'CC: ' + (les.captions.label || les.captions.filename || 'Attached (.vtt)');
            } else {
                capBox.style.display = 'none';
            }

            // Visuals UI
            renderAttachedVisualsList(les.id, les.visuals || []);

            // Formula Chart UI
            var fc = les.formula_chart || null;
            document.getElementById('cnm-formula-chart-title').value = fc ? (fc.title || '') : '';
            document.getElementById('cnm-formula-chart-overview').value = fc ? (fc.overview || '') : '';
            document.getElementById('cnm-formula-chart-entries').value = (fc && fc.entries) ? JSON.stringify(fc.entries, null, 2) : '';
            hydrateFormulaBuilderFromJson();
            document.getElementById('cnm-btn-delete-formula-chart').style.display = fc ? 'inline-block' : 'none';

            // Handbook UI
            var hb = les.handbook || null;
            document.getElementById('cnm-handbook-title').value = hb ? (hb.title || '') : '';
            document.getElementById('cnm-handbook-summary').value = hb ? (hb.summary || '') : '';
            document.getElementById('cnm-handbook-sections').value = (hb && hb.sections) ? JSON.stringify(hb.sections, null, 2) : '';
            hydrateHandbookBuilderFromJson();
            document.getElementById('cnm-btn-delete-handbook').style.display = hb ? 'inline-block' : 'none';

            // Attached Resource UI
            var resBox = document.getElementById('cnm-attached-resource-box');
            if (les.resource_filename) {
                resBox.style.display = 'flex';
                document.getElementById('cnm-attached-resource-title').textContent = les.resource_title || les.resource_filename;
                document.getElementById('cnm-attached-resource-meta').textContent = Math.round((les.resource_filesize || 0) / 1024) + ' KB â€¢ Stored in Protected Storage';
                document.getElementById('cnm-attached-resource-view').href = '/dashboard/courses/lesson/' + les.id + '/resource';
            } else {
                resBox.style.display = 'none';
            }

            lessonModal.style.display = 'flex';
        });
    });

    // Video (.mp4) Upload with XHR Progress Bar
    var uploadVideoBtn = document.getElementById('cnm-btn-upload-video');
    if (uploadVideoBtn) {
        uploadVideoBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            var fileInput = document.getElementById('cnm-upload-video-file');
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before uploading a lecture video.';
                lessonModalError.style.display = 'block';
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                lessonModalError.textContent = 'Please select an .mp4 video file to upload.';
                lessonModalError.style.display = 'block';
                return;
            }
            var file = fileInput.files[0];
            var fd = new FormData();
            fd.append('video_file', file);

            var progWrap = document.getElementById('cnm-video-upload-progress-wrap');
            var progBar = document.getElementById('cnm-video-upload-progress-bar');
            var progText = document.getElementById('cnm-video-upload-status-text');
            progWrap.style.display = 'block';
            progBar.style.width = '5%';
            progText.textContent = 'Uploading ' + file.name + '...';
            uploadVideoBtn.disabled = true;

            var xhr = new XMLHttpRequest();
            xhr.open('POST', '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/media-upload', true);
            xhr.setRequestHeader('X-WP-Nonce', (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : ''));
            xhr.upload.onprogress = function(ev) {
                if (ev.lengthComputable) {
                    var pct = Math.round((ev.loaded / ev.total) * 100);
                    progBar.style.width = pct + '%';
                    progText.textContent = 'Uploading ' + file.name + ' (' + pct + '%)...';
                }
            };
            xhr.onload = function() {
                uploadVideoBtn.disabled = false;
                try {
                    var res = JSON.parse(xhr.responseText);
                    if (xhr.status >= 200 && xhr.status < 300 && res.success) {
                        progBar.style.width = '100%';
                        progText.textContent = 'Upload complete: ' + res.media_reference + ' (is_test_fixture = 0)';
                        document.getElementById('cnm-lesson-media-ref').value = res.media_reference;
                        lessonModalSuccess.textContent = res.message || 'Lecture video uploaded and verified.';
                        lessonModalSuccess.style.display = 'block';
                    } else {
                        progText.textContent = 'Upload failed.';
                        lessonModalError.textContent = res.message || res.error || 'Video upload failed.';
                        lessonModalError.style.display = 'block';
                    }
                } catch (err) {
                    lessonModalError.textContent = 'Video upload failed: invalid server response.';
                    lessonModalError.style.display = 'block';
                }
            };
            xhr.onerror = function() {
                uploadVideoBtn.disabled = false;
                progText.textContent = 'Network error during upload.';
                lessonModalError.textContent = 'Network error while uploading video. You can safely retry.';
                lessonModalError.style.display = 'block';
            };
            xhr.send(fd);
        });
    }

    // Captions (.vtt) Upload & Delete
    var uploadCaptionsBtn = document.getElementById('cnm-btn-upload-captions');
    if (uploadCaptionsBtn) {
        uploadCaptionsBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            var fileInput = document.getElementById('cnm-upload-captions-file');
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before uploading captions.';
                lessonModalError.style.display = 'block';
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                lessonModalError.textContent = 'Select a .vtt file to upload.';
                lessonModalError.style.display = 'block';
                return;
            }
            var fd = new FormData();
            fd.append('captions_file', fileInput.files[0]);
            fd.append('label', 'English');
            fd.append('srclang', 'en');
            uploadCaptionsBtn.disabled = true;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/captions', {
                method: 'POST',
                headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                uploadCaptionsBtn.disabled = false;
                if (d.success) {
                    document.getElementById('cnm-attached-captions-box').style.display = 'flex';
                    document.getElementById('cnm-attached-captions-label').textContent = 'CC: ' + (d.captions.filename || 'Attached (.vtt)');
                    lessonModalSuccess.textContent = 'WebVTT captions uploaded.';
                    lessonModalSuccess.style.display = 'block';
                } else {
                    lessonModalError.textContent = d.message || d.error || 'Failed to upload captions.';
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    var deleteCaptionsBtn = document.getElementById('cnm-btn-delete-captions');
    if (deleteCaptionsBtn) {
        deleteCaptionsBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/captions', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-attached-captions-box').style.display = 'none';
                    lessonModalSuccess.textContent = 'Captions removed.';
                    lessonModalSuccess.style.display = 'block';
                }
            });
        });
    }

    // Concept Visuals Upload & Delete
    var uploadVisualBtn = document.getElementById('cnm-btn-upload-visual');
    if (uploadVisualBtn) {
        uploadVisualBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            var fileInput = document.getElementById('cnm-upload-visual-file');
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before attaching visuals.';
                lessonModalError.style.display = 'block';
                return;
            }
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                lessonModalError.textContent = 'Select a visual file (.svg, .png, .jpg, .webp) to attach.';
                lessonModalError.style.display = 'block';
                return;
            }
            var fd = new FormData();
            fd.append('visual_file', fileInput.files[0]);
            fd.append('title', document.getElementById('cnm-visual-title').value);
            fd.append('label', document.getElementById('cnm-visual-label').value);
            fd.append('alt_text', document.getElementById('cnm-visual-alt').value || document.getElementById('cnm-visual-title').value);
            fd.append('caption', document.getElementById('cnm-visual-caption').value);

            uploadVisualBtn.disabled = true;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/visuals', {
                method: 'POST',
                headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                body: fd
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                uploadVisualBtn.disabled = false;
                if (d.success) {
                    lessonModalSuccess.textContent = 'Concept visual attached: ' + (d.visual.title || d.visual.filename);
                    lessonModalSuccess.style.display = 'block';
                    fileInput.value = '';
                    window.location.reload();
                } else {
                    lessonModalError.textContent = d.message || d.error || 'Visual upload failed.';
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    document.getElementById('cnm-attached-visuals-list').addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-del-visual');
        if (!btn) return;
        var lessonId = document.getElementById('cnm-lesson-id').value;
        var visualId = btn.getAttribute('data-visual-id');
        if (!lessonId || !visualId) return;
        fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/visuals/' + visualId, { method: 'DELETE', headers: restHeaders })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (d.success) window.location.reload();
        });
    });

    // Formula Chart Save & Delete
    var saveFormulaBtn = document.getElementById('cnm-btn-save-formula-chart');
    if (saveFormulaBtn) {
        saveFormulaBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before saving the formula chart.';
                lessonModalError.style.display = 'block';
                return;
            }
            var entriesRaw = document.getElementById('cnm-formula-chart-entries').value.trim();
            var entries = [];
            if (entriesRaw) {
                try { entries = JSON.parse(entriesRaw); } catch (err) {
                    lessonModalError.textContent = 'Formula entries must be valid JSON array.';
                    lessonModalError.style.display = 'block';
                    return;
                }
            }
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/formula-chart', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({
                    title: document.getElementById('cnm-formula-chart-title').value,
                    overview: document.getElementById('cnm-formula-chart-overview').value,
                    entries: entries
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    lessonModalSuccess.textContent = 'Formula chart saved.';
                    lessonModalSuccess.style.display = 'block';
                    document.getElementById('cnm-btn-delete-formula-chart').style.display = 'inline-block';
                } else {
                    lessonModalError.textContent = d.message || d.error;
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    var deleteFormulaBtn = document.getElementById('cnm-btn-delete-formula-chart');
    if (deleteFormulaBtn) {
        deleteFormulaBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/formula-chart', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-formula-chart-title').value = '';
                    document.getElementById('cnm-formula-chart-overview').value = '';
                    document.getElementById('cnm-formula-chart-entries').value = '';
                    deleteFormulaBtn.style.display = 'none';
                    lessonModalSuccess.textContent = 'Formula chart cleared.';
                    lessonModalSuccess.style.display = 'block';
                }
            });
        });
    }

    // Handbook Save & Delete
    var saveHandbookBtn = document.getElementById('cnm-btn-save-handbook');
    if (saveHandbookBtn) {
        saveHandbookBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) {
                lessonModalError.textContent = 'Save the lesson draft first before saving handbook sections.';
                lessonModalError.style.display = 'block';
                return;
            }
            var sectionsRaw = document.getElementById('cnm-handbook-sections').value.trim();
            var sections = [];
            if (sectionsRaw) {
                try { sections = JSON.parse(sectionsRaw); } catch (err) {
                    lessonModalError.textContent = 'Handbook sections must be valid JSON array.';
                    lessonModalError.style.display = 'block';
                    return;
                }
            }
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/handbook', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({
                    title: document.getElementById('cnm-handbook-title').value,
                    summary: document.getElementById('cnm-handbook-summary').value,
                    sections: sections
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    lessonModalSuccess.textContent = 'Handbook sections saved.';
                    lessonModalSuccess.style.display = 'block';
                    document.getElementById('cnm-btn-delete-handbook').style.display = 'inline-block';
                } else {
                    lessonModalError.textContent = d.message || d.error;
                    lessonModalError.style.display = 'block';
                }
            });
        });
    }
    var deleteHandbookBtn = document.getElementById('cnm-btn-delete-handbook');
    if (deleteHandbookBtn) {
        deleteHandbookBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/handbook', { method: 'DELETE', headers: restHeaders })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (d.success) {
                    document.getElementById('cnm-handbook-title').value = '';
                    document.getElementById('cnm-handbook-summary').value = '';
                    document.getElementById('cnm-handbook-sections').value = '';
                    deleteHandbookBtn.style.display = 'none';
                    lessonModalSuccess.textContent = 'Handbook cleared.';
                    lessonModalSuccess.style.display = 'block';
                }
            });
        });
    }

    // Delete Lesson
    document.querySelectorAll('.cnm-btn-delete-lesson').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var lessonId = btn.getAttribute('data-lesson-id');
            var lessonTitle = btn.getAttribute('data-lesson-title') || ('Lesson #' + lessonId);
            openConfirmModal(
                'Delete Lesson #' + lessonId + '?',
                'Are you sure you want to delete "' + lessonTitle + '"? Student progress and attached PDF will be permanently deleted.',
                'Delete Lesson',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId, { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) window.location.reload();
                        else showAdminToast('Error: ' + (d.message || d.error), true);
                    });
                }
            );
        });
    });

    // Delete Attached Resource
    var deleteResourceBtn = document.getElementById('cnm-btn-delete-resource');
    if (deleteResourceBtn) {
        deleteResourceBtn.addEventListener('click', function() {
            var lessonId = document.getElementById('cnm-lesson-id').value;
            if (!lessonId) return;
            openConfirmModal(
                'Remove Attached PDF?',
                'Remove the attached protected PDF resource from Lesson #' + lessonId + '?',
                'Remove PDF',
                function() {
                    fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/resource', { method: 'DELETE', headers: restHeaders })
                    .then(function(r) { return r.json(); })
                    .then(function(d) {
                        if (d.success) {
                            document.getElementById('cnm-attached-resource-box').style.display = 'none';
                            lessonModalSuccess.textContent = 'Protected PDF removed.';
                            lessonModalSuccess.style.display = 'block';
                        } else {
                            lessonModalError.textContent = d.message || d.error;
                            lessonModalError.style.display = 'block';
                        }
                    });
                }
            );
        });
    }

    // Save Lesson Form Submit
    if (lessonForm) {
        lessonForm.addEventListener('submit', function(e) {
            e.preventDefault();
            lessonModalError.style.display = 'none';
            lessonModalSuccess.style.display = 'none';

            var lessonId = document.getElementById('cnm-lesson-id').value;
            var courseId = document.getElementById('cnm-lesson-course-id').value;
            var submitBtn = document.getElementById('cnm-btn-save-lesson-submit');
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving...';

            var crosslinkVal = document.getElementById('cnm-lesson-crosslink').value;
            var courses = window.cnm_curriculum.courses || [];
            var c = courses.find(function(item) { return parseInt(item.id, 10) === parseInt(courseId, 10); });
            var pCode = c ? (c.product_code || '').toLowerCase() : '';
            var targetStatus = document.getElementById('cnm-lesson-status').value;

            var payload = {
                course_id: parseInt(courseId, 10),
                section_id: parseInt(document.getElementById('cnm-lesson-section-id').value, 10),
                title: document.getElementById('cnm-lesson-title').value,
                description: document.getElementById('cnm-lesson-description').value,
                duration_seconds: parseInt(document.getElementById('cnm-lesson-duration').value, 10),
                status: targetStatus,
                sort_order: parseInt(document.getElementById('cnm-lesson-sort').value, 10),
                media_reference: document.getElementById('cnm-lesson-media-ref').value,
                allow_empty_media_draft: targetStatus === 'draft',
                enforce_publication_requirements: targetStatus === 'published',
                subject_id: taxSubjectSelect.value ? parseInt(taxSubjectSelect.value, 10) : null,
                topic_id: taxTopicSelect.value ? parseInt(taxTopicSelect.value, 10) : null,
                sub_topic_id: taxSubTopicSelect.value ? parseInt(taxSubTopicSelect.value, 10) : null,
                lesson_outline: parseOutlineLines(document.getElementById('cnm-lesson-outline-text').value)
            };

            if (pCode === 'reconnect') {
                payload.linked_practice_lesson_id = crosslinkVal ? parseInt(crosslinkVal, 10) : null;
            } else if (pCode === 'reinforce') {
                payload.linked_concept_lesson_id = crosslinkVal ? parseInt(crosslinkVal, 10) : null;
            }

            var url = lessonId ? ('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId) : ('/wp-json/cnm-dashboard/v1/courses/' + courseId + '/lessons');

            fetch(url, { method: 'POST', headers: restHeaders, body: JSON.stringify(payload) })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to save lesson.');
                }
                var activeLessonId = lessonId || d.lesson_id;

                // Check if user also selected a PDF to upload
                var fileInput = document.getElementById('cnm-upload-resource-file');
                if (fileInput && fileInput.files && fileInput.files.length > 0) {
                    var pdfFile = fileInput.files[0];
                    var fd = new FormData();
                    fd.append('resource_file', pdfFile);
                    fd.append('resource_title', document.getElementById('cnm-upload-resource-title').value || pdfFile.name);

                    var uploadText = document.getElementById('cnm-upload-progress-text');
                    uploadText.style.display = 'block';

                    return fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + activeLessonId + '/resource', {
                        method: 'POST',
                        headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                        body: fd
                    })
                    .then(function(upRes) { return upRes.json(); })
                    .then(function(upData) {
                        if (!upData.success) {
                            throw new Error(upData.message || upData.error || 'Lesson saved, but PDF upload failed.');
                        }
                        rememberOpenCourse(courseId);
                        window.location.reload();
                    });
                } else {
                    rememberOpenCourse(courseId);
                    window.location.reload();
                }
            })
            .catch(function(err) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'Save Lesson';
                lessonModalError.textContent = err.message;
                lessonModalError.style.display = 'block';
            });
        });
    }

    // 7. Student Inspector (with live student filter)
    var toggleInspectorBtn = document.getElementById('cnm-btn-toggle-inspector');
    var inspectorCard = document.getElementById('cnm-student-inspector-card');
    var closeInspectorBtn = document.getElementById('cnm-btn-close-inspector');
    var studentSearchInput = document.getElementById('cnm-inspector-student-search');
    if (toggleInspectorBtn && inspectorCard) {
        toggleInspectorBtn.addEventListener('click', function() {
            inspectorCard.style.display = inspectorCard.style.display === 'none' ? 'block' : 'none';
        });
    }
    if (closeInspectorBtn && inspectorCard) {
        closeInspectorBtn.addEventListener('click', function() { inspectorCard.style.display = 'none'; });
    }

    var loadProgressBtn = document.getElementById('cnm-btn-load-student-progress');
    var studentSelect = document.getElementById('cnm-inspector-student-select');
    var resultsBox = document.getElementById('cnm-inspector-results');
    var studentRemoteTimer = null;
    if (studentSearchInput && studentSelect) {
        function filterStudentOptionsLocal(qLower) {
            var visibleOpts = 0;
            Array.prototype.forEach.call(studentSelect.options, function(opt, idx) {
                if (idx === 0) return;
                var hidden = !!(qLower && opt.textContent.toLowerCase().indexOf(qLower) === -1);
                opt.hidden = hidden;
                if (!hidden) visibleOpts++;
            });
            return visibleOpts;
        }
        studentSearchInput.addEventListener('input', function() {
            var rawQ = studentSearchInput.value.trim();
            var qLower = rawQ.toLowerCase();
            filterStudentOptionsLocal(qLower);
            if (studentRemoteTimer) clearTimeout(studentRemoteTimer);
            if (rawQ.length >= 2) {
                studentRemoteTimer = setTimeout(function() {
                    fetch('/wp-json/cnm-dashboard/v1/admin/omnibar?q=' + encodeURIComponent(rawQ), { headers: restHeaders })
                        .then(function(r) { return r.ok ? r.json() : null; })
                        .then(function(d) {
                            if (!d || !Array.isArray(d.students)) return;
                            d.students.forEach(function(st) {
                                var sid = String(st.id || '');
                                if (!sid) return;
                                var exists = Array.prototype.some.call(studentSelect.options, function(o) { return String(o.value) === sid; });
                                if (!exists) {
                                    var opt = document.createElement('option');
                                    opt.value = sid;
                                    opt.textContent = '#' + sid + ' - ' + (st.name || st.login || 'Student') + (st.email ? ' (' + st.email + ')' : '');
                                    studentSelect.appendChild(opt);
                                }
                            });
                            filterStudentOptionsLocal(studentSearchInput.value.trim().toLowerCase());
                        })
                        .catch(function() {});
                }, 250);
            }
        });
    }
    if (loadProgressBtn && studentSelect && resultsBox) {
        loadProgressBtn.addEventListener('click', function() {
            var studentId = studentSelect.value;
            if (!studentId) { showAdminToast('Please select a student first.', true); return; }
            loadProgressBtn.disabled = true;
            loadProgressBtn.textContent = 'Loading...';

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/student-progress/' + encodeURIComponent(studentId), {
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';
                if (d.success) {
                    resultsBox.style.display = 'block';
                    var sum = d.summary || {};
                    var courses = d.courses || [];
                    var html = '<div class="cnm-s-c-cur-text cnm-s-fs-14px cnm-u-mb-3"><strong>Student #' + escapeHtml(studentId) + ' Summary:</strong></div>';
                    html += '<div class="cnm-u-flex cnm-u-gap-3 cnm-u-mb-4 cnm-u-flex-wrap">';
                    html += '<div class="cnm-cur-subpanel cnm-u-mb-0 cnm-s-p-8px-14px"><span class="cnm-s-c-cur-muted cnm-s-fs-11px">Enrolled Courses:</span> <strong class="cnm-s-c-cur-accent">' + escapeHtml(sum.enrolled_courses_count || courses.length) + '</strong></div>';
                    html += '<div class="cnm-cur-subpanel cnm-u-mb-0 cnm-s-p-8px-14px"><span class="cnm-s-c-cur-muted cnm-s-fs-11px">Completed Lectures:</span> <strong class="cnm-s-c-cur-emerald-fg">' + escapeHtml(sum.completed_lectures_count || 0) + '</strong></div>';
                    html += '</div>';

                    if (courses.length === 0) {
                        html += '<p class="cnm-s-c-cur-muted cnm-s-fs-12p5px cnm-u-m-0">No active accessible courses for this student.</p>';
                    } else {
                        html += '<table class="cnm-u-w-full cnm-s-border-collapse-collapse cnm-s-fs-12p5px cnm-s-c-cur-text-2">';
                        html += '<tr class="cnm-s-bb-1px-solid-cur-border-strong cnm-s-ta-left"><th class="cnm-s-p-8px-6px">Course</th><th class="cnm-s-p-8px-6px">Program</th><th class="cnm-s-p-8px-6px">Lessons</th><th class="cnm-s-p-8px-6px">Progress</th></tr>';
                        courses.forEach(function(c) {
                            html += '<tr class="cnm-s-bb-1px-solid-cur-border-soft">';
                            html += '<td class="cnm-s-p-8px-6px cnm-s-c-cur-text cnm-u-font-semi">' + escapeHtml(c.title) + '</td>';
                            html += '<td class="cnm-s-p-8px-6px">' + escapeHtml((c.product_code || '').toUpperCase()) + '</td>';
                            html += '<td class="cnm-s-p-8px-6px">' + escapeHtml(c.completed_lessons) + ' / ' + escapeHtml(c.total_lessons) + '</td>';
                            html += '<td class="cnm-s-p-8px-6px cnm-s-c-cur-emerald-fg cnm-u-font-bold">' + escapeHtml(c.progress_percent) + '%</td>';
                            html += '</tr>';
                        });
                        html += '</table>';
                    }
                    resultsBox.innerHTML = html;
                } else {
                    showAdminToast('Failed: ' + (d.message || d.error || 'Unable to load progress.'), true);
                }
            })
            .catch(function(err) {
                loadProgressBtn.disabled = false;
                loadProgressBtn.textContent = 'Load Progress';
                showAdminToast('Network error: ' + err.message, true);
            });
        });
    }

    // =========================================================================
    // 8. Learning Checkpoint Management Logic
    // =========================================================================
    var checkpointModal = document.getElementById('cnm-checkpoint-modal');
    var chkLessonIdInput = document.getElementById('cnm-chk-lesson-id');
    var chkIdInput = document.getElementById('cnm-chk-id');
    var chkTitleInput = document.getElementById('cnm-chk-title');
    var chkPassingInput = document.getElementById('cnm-chk-passing-percentage');
    var chkStatusBadge = document.getElementById('cnm-chk-status-badge');
    var chkQuestionsList = document.getElementById('cnm-chk-questions-list');
    var chkAlertError = document.getElementById('cnm-chk-alert-error');
    var chkAlertSuccess = document.getElementById('cnm-chk-alert-success');
    var btnAddQuestion = document.getElementById('cnm-btn-add-checkpoint-question');
    var btnPublishCheckpoint = document.getElementById('cnm-btn-publish-checkpoint-submit');
    var btnUnpublishCheckpoint = document.getElementById('cnm-btn-unpublish-checkpoint-submit');
    var btnCloseChkModal = document.getElementById('cnm-btn-close-checkpoint-modal');
    var btnCancelChk = document.getElementById('cnm-btn-cancel-checkpoint');
    var checkpointForm = document.getElementById('cnm-checkpoint-form');

    function setCheckpointBadgeStatus(isPublished) {
        if (!chkStatusBadge) return;
        chkStatusBadge.textContent = isPublished ? 'â— Published' : 'â—‹ Draft';
        chkStatusBadge.classList.remove('is-published', 'is-draft');
        chkStatusBadge.classList.add(isPublished ? 'is-published' : 'is-draft');
    }

    function closeCheckpointModal() {
        if (checkpointModal) checkpointModal.style.display = 'none';
    }
    if (btnCloseChkModal) btnCloseChkModal.addEventListener('click', closeCheckpointModal);
    if (btnCancelChk) btnCancelChk.addEventListener('click', closeCheckpointModal);

    function createQuestionCardHtml(q, qIndex) {
        var num = qIndex + 1;
        var qId = q.id || '';
        var promptText = q.question_text || '';
        var choices = q.choices || [
            { id: 'A', text: '' },
            { id: 'B', text: '' },
            { id: 'C', text: '' },
            { id: 'D', text: '' }
        ];
        var correctChoice = q.correct_choice_id || 'A';
        var explanation = q.explanation || '';

        var html = '<div class="cnm-chk-q-card cnm-cur-chk-card" data-q-index="' + qIndex + '">';
        html += '<div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">';
        html += '<strong class="cnm-s-c-cur-accent cnm-s-fs-13p5px">Question #' + num + '</strong>';
        html += '<button type="button" class="cnm-btn-remove-q cnm-adm-btn-danger-quiet cnm-s-w-auto cnm-s-p-0-12px">Remove</button>';
        html += '</div>';

        html += '<input type="hidden" class="cnm-q-id" value="' + escapeHtml(qId) + '">';

        html += '<div class="cnm-u-mb-3">';
        html += '<label class="cnm-cur-label">Question Prompt Text *</label>';
        html += '<textarea class="cnm-q-prompt cnm-cur-textarea" required rows="2">' + escapeHtml(promptText) + '</textarea>';
        html += '</div>';

        html += '<div class="cnm-cur-grid-2 cnm-u-mb-3 cnm-s-g-10px">';
        ['A', 'B', 'C', 'D'].forEach(function(letter, idx) {
            var chVal = (choices[idx] && choices[idx].text) ? choices[idx].text : '';
            var isChecked = correctChoice === letter ? 'checked' : '';
            html += '<div class="cnm-cur-chk-choice">';
            html += '<input type="radio" name="chk_correct_choice_' + qIndex + '" value="' + letter + '" ' + isChecked + ' class="cnm-q-correct-radio" title="Mark as correct answer">';
            html += '<strong class="cnm-s-c-cur-accent cnm-s-fs-12px cnm-s-w-14px">' + letter + '</strong>';
            html += '<input type="text" class="cnm-q-choice-text cnm-s-fx-1 cnm-s-bg-transparent cnm-s-c-cur-text cnm-s-b-none cnm-s-fs-12p5px" data-choice-id="' + letter + '" value="' + escapeHtml(chVal) + '" placeholder="Choice ' + letter + '" required>';
            html += '</div>';
        });
        html += '</div>';

        html += '<div>';
        html += '<label class="cnm-cur-label">Explanation (Shown to students after submission) *</label>';
        html += '<textarea class="cnm-q-explanation cnm-cur-textarea" required rows="2" placeholder="Step-by-step conceptual solution and explanation...">' + escapeHtml(explanation) + '</textarea>';
        html += '</div>';

        html += '</div>';
        return html;
    }

    // Delegate Click to Open Checkpoint Modal
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-btn-manage-checkpoint');
        if (!btn) return;
        var lessonId = btn.getAttribute('data-lesson-id');
        var lessonTitle = btn.getAttribute('data-lesson-title');

        chkAlertError.style.display = 'none';
        chkAlertSuccess.style.display = 'none';
        chkLessonIdInput.value = lessonId;
        chkIdInput.value = '';
        chkTitleInput.value = 'Checkpoint: ' + lessonTitle;
        document.getElementById('cnm-chk-lesson-title-display').textContent = lessonTitle;
        chkQuestionsList.innerHTML = '<div class="cnm-s-c-cur-muted cnm-s-fs-13px">Loading checkpoint...</div>';
        checkpointModal.style.display = 'block';

        fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/checkpoint', { headers: restHeaders })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            chkQuestionsList.innerHTML = '';
            var chk = d.checkpoint;
            if (chk) {
                chkIdInput.value = chk.id;
                chkTitleInput.value = chk.title;
                chkPassingInput.value = chk.passing_percentage;
                var isChkPub = chk.status === 'published';
                setCheckpointBadgeStatus(isChkPub);
                if (isChkPub) {
                    btnPublishCheckpoint.style.display = 'none';
                    btnUnpublishCheckpoint.style.display = 'inline-flex';
                } else {
                    btnPublishCheckpoint.style.display = 'inline-flex';
                    btnUnpublishCheckpoint.style.display = 'none';
                }
                var questions = chk.questions || [];
                if (questions.length === 0) {
                    chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
                } else {
                    questions.forEach(function(q, idx) {
                        chkQuestionsList.insertAdjacentHTML('beforeend', createQuestionCardHtml(q, idx));
                    });
                }
            } else {
                chkTitleInput.value = 'Checkpoint: ' + lessonTitle;
                chkPassingInput.value = '70';
                setCheckpointBadgeStatus(false);
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'none';
                chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
            }
        })
        .catch(function(err) {
            chkQuestionsList.innerHTML = createQuestionCardHtml({}, 0);
        });
    });

    // Add Question Button Click
    if (btnAddQuestion) {
        btnAddQuestion.addEventListener('click', function() {
            var currentCount = chkQuestionsList.querySelectorAll('.cnm-chk-q-card').length;
            chkQuestionsList.insertAdjacentHTML('beforeend', createQuestionCardHtml({}, currentCount));
        });
    }

    // Remove Question Button Click (Event delegation)
    if (chkQuestionsList) {
        chkQuestionsList.addEventListener('click', function(e) {
            if (e.target.classList.contains('cnm-btn-remove-q')) {
                var card = e.target.closest('.cnm-chk-q-card');
                if (card) {
                    card.remove();
                    // Re-index remaining questions
                    var cards = chkQuestionsList.querySelectorAll('.cnm-chk-q-card');
                    cards.forEach(function(c, idx) {
                        c.setAttribute('data-q-index', idx);
                        var heading = c.querySelector('strong');
                        if (heading) heading.textContent = 'Question #' + (idx + 1);
                        var radios = c.querySelectorAll('.cnm-q-correct-radio');
                        radios.forEach(function(r) { r.name = 'chk_correct_choice_' + idx; });
                    });
                }
            }
        });
    }

    // Helper to gather checkpoint questions payload
    function getCheckpointPayload() {
        var lessonId = chkLessonIdInput.value;
        var title = chkTitleInput.value;
        var passingPercentage = parseFloat(chkPassingInput.value) || 70;
        var cards = chkQuestionsList.querySelectorAll('.cnm-chk-q-card');
        var questions = [];

        cards.forEach(function(card, idx) {
            var qId = card.querySelector('.cnm-q-id').value;
            var promptText = card.querySelector('.cnm-q-prompt').value;
            var explanation = card.querySelector('.cnm-q-explanation').value;
            var checkedRadio = card.querySelector('.cnm-q-correct-radio:checked');
            var correctChoice = checkedRadio ? checkedRadio.value : 'A';

            var choices = [];
            var choiceInputs = card.querySelectorAll('.cnm-q-choice-text');
            choiceInputs.forEach(function(ci) {
                choices.push({
                    id: ci.getAttribute('data-choice-id'),
                    text: ci.value
                });
            });

            questions.push({
                id: qId ? parseInt(qId, 10) : null,
                question_text: promptText,
                choices: choices,
                correct_choice_id: correctChoice,
                explanation: explanation,
                sort_order: idx + 1
            });
        });

        return {
            title: title,
            passing_percentage: passingPercentage,
            questions: questions
        };
    }

    // Save Checkpoint Submit
    if (checkpointForm) {
        checkpointForm.addEventListener('submit', function(e) {
            e.preventDefault();
            chkAlertError.style.display = 'none';
            chkAlertSuccess.style.display = 'none';

            var lessonId = chkLessonIdInput.value;
            var payload = getCheckpointPayload();
            var saveBtn = document.getElementById('cnm-btn-save-checkpoint-submit');
            saveBtn.disabled = true;
            saveBtn.textContent = 'Saving...';

            fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/checkpoint', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Checkpoint';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to save checkpoint.');
                }
                chkIdInput.value = d.checkpoint.id;
                chkAlertSuccess.textContent = 'Checkpoint saved successfully.';
                chkAlertSuccess.style.display = 'block';
                btnPublishCheckpoint.style.display = 'inline-flex';
            })
            .catch(function(err) {
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save Checkpoint';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // Publish Checkpoint Button Click
    if (btnPublishCheckpoint) {
        btnPublishCheckpoint.addEventListener('click', function() {
            var chkId = chkIdInput.value;
            if (!chkId) {
                // Trigger save first if not saved yet
                checkpointForm.dispatchEvent(new Event('submit', { cancelable: true }));
                return;
            }

            chkAlertError.style.display = 'none';
            chkAlertSuccess.style.display = 'none';
            btnPublishCheckpoint.disabled = true;
            btnPublishCheckpoint.textContent = 'Publishing...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/publish', {
                method: 'POST',
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnPublishCheckpoint.disabled = false;
                btnPublishCheckpoint.textContent = 'â— Publish Checkpoint';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to publish checkpoint.');
                }
                setCheckpointBadgeStatus(true);
                btnPublishCheckpoint.style.display = 'none';
                btnUnpublishCheckpoint.style.display = 'inline-flex';
                chkAlertSuccess.textContent = 'Checkpoint published! Now live for enrolled students.';
                chkAlertSuccess.style.display = 'block';
            })
            .catch(function(err) {
                btnPublishCheckpoint.disabled = false;
                btnPublishCheckpoint.textContent = 'â— Publish Checkpoint';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // Unpublish Checkpoint Button Click
    if (btnUnpublishCheckpoint) {
        btnUnpublishCheckpoint.addEventListener('click', function() {
            var chkId = chkIdInput.value;
            if (!chkId) return;

            btnUnpublishCheckpoint.disabled = true;
            btnUnpublishCheckpoint.textContent = 'Reverting...';

            fetch('/wp-json/cnm-dashboard/v1/courses/checkpoints/' + chkId + '/unpublish', {
                method: 'POST',
                headers: restHeaders
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                btnUnpublishCheckpoint.disabled = false;
                btnUnpublishCheckpoint.textContent = 'â—‹ Revert to Draft';
                if (!d.success) {
                    throw new Error(d.message || d.error || 'Failed to unpublish checkpoint.');
                }
                setCheckpointBadgeStatus(false);
                btnPublishCheckpoint.style.display = 'inline-flex';
                btnUnpublishCheckpoint.style.display = 'none';
                chkAlertSuccess.textContent = 'Checkpoint reverted to draft.';
                chkAlertSuccess.style.display = 'block';
            })
            .catch(function(err) {
                btnUnpublishCheckpoint.disabled = false;
                btnUnpublishCheckpoint.textContent = 'â—‹ Revert to Draft';
                chkAlertError.textContent = err.message;
                chkAlertError.style.display = 'block';
            });
        });
    }

    // =========================================================================
    // 9. Udemy-Style 4-Tab Direct Chapter Content Uploader Modal / Drawer
    // =========================================================================
    var ucModal = document.getElementById('cnm-chapter-content-uploader-modal');
    var ucForm = document.getElementById('cnm-chapter-uploader-form');
    var ucCloseBtn = document.getElementById('cnm-btn-close-chapter-uploader');
    var ucCancelBtn = document.getElementById('cnm-btn-cancel-chapter-uploader');
    var ucAlertError = document.getElementById('cnm-uc-alert-error');
    var ucAlertSuccess = document.getElementById('cnm-uc-alert-success');
    var ucTabBtns = document.querySelectorAll('.cnm-uc-tab-btn');
    var ucTabPanes = document.querySelectorAll('.cnm-uc-tab-pane');

    function resolveJsChapterWeightage(sec, course) {
        if (!sec) return { display: '~4.00% Â· Core', yieldClass: 'is-core-yield' };
        var inv = sec.chapter_inventory || {};
        if (inv.weightage_display) {
            return { display: inv.weightage_display, yieldClass: inv.yield_class || 'is-core-yield' };
        }
        var meta = sec.section_meta || sec.meta || {};
        var wLbl = meta.weightage_label || sec.weightage_label || '';
        var yShort = meta.yield_short || sec.yield_short || '';
        var yTier = (meta.yield_tier || sec.yield_tier || '').toUpperCase();
        if (!wLbl && window.cnm_curriculum && window.cnm_curriculum.taxonomy && Array.isArray(window.cnm_curriculum.taxonomy.subtopics)) {
            var subId = parseInt(sec.sub_topic_id || meta.sub_topic_id || 0, 10);
            var topId = parseInt(sec.topic_id || meta.topic_id || 0, 10);
            var normTitle = String(sec.title || '').replace(/^\s*\d+[\s\.\-\:]*/, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
            var subs = window.cnm_curriculum.taxonomy.subtopics;
            var match = subs.find(function(st) {
                if (subId > 0 && parseInt(st.sub_topic_id, 10) === subId) return true;
                var stNorm = String(st.sub_topic_name || '').replace(/^\s*\d+[\s\.\-\:]*/, '').toLowerCase().replace(/[^a-z0-9]+/g, ' ').trim();
                return normTitle && stNorm === normTitle;
            }) || (topId > 0 ? subs.find(function(st) { return parseInt(st.topic_id, 10) === topId; }) : null);
            if (match && match.weightage_label) {
                wLbl = match.weightage_label;
                yShort = match.yield_short || yShort;
                yTier = (match.yield_tier || yTier).toUpperCase();
            }
        }
        var yClass = yTier === 'HIGH_YIELD' ? 'is-high-yield' : (yTier === 'FOUNDATIONAL_YIELD' ? 'is-foundational-yield' : 'is-core-yield');
        if (!wLbl || wLbl === 'Weightage unavailable') {
            return { display: '~4.00% Â· Core', yieldClass: 'is-core-yield' };
        }
        var pref = wLbl.indexOf('~') === 0 ? wLbl : ('~' + wLbl);
        return { display: yShort ? (pref + ' Â· ' + yShort) : pref, yieldClass: yClass };
    }

    function activateUcTab(tabKey) {
        ucTabBtns.forEach(function(btn) {
            var isAct = btn.getAttribute('data-uc-tab') === tabKey;
            btn.classList.toggle('is-active', isAct);
            btn.setAttribute('aria-selected', isAct ? 'true' : 'false');
        });
        ucTabPanes.forEach(function(pane) {
            pane.style.display = (pane.id === 'cnm-uc-pane-' + tabKey) ? 'block' : 'none';
        });
    }

    ucTabBtns.forEach(function(btn, idx) {
        btn.addEventListener('click', function() {
            activateUcTab(btn.getAttribute('data-uc-tab') || 'video');
        });
        btn.addEventListener('keydown', function(e) {
            if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                e.preventDefault();
                var nextIdx = e.key === 'ArrowRight' ? (idx + 1) % ucTabBtns.length : (idx - 1 + ucTabBtns.length) % ucTabBtns.length;
                ucTabBtns[nextIdx].focus();
                activateUcTab(ucTabBtns[nextIdx].getAttribute('data-uc-tab') || 'video');
            }
        });
    });

    function closeChapterUploaderModal() {
        if (ucModal) ucModal.style.display = 'none';
    }
    if (ucCloseBtn) ucCloseBtn.addEventListener('click', closeChapterUploaderModal);
    if (ucCancelBtn) ucCancelBtn.addEventListener('click', closeChapterUploaderModal);
    if (ucModal) {
        ucModal.addEventListener('click', function(e) {
            if (e.target === ucModal) closeChapterUploaderModal();
        });
    }
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && ucModal && ucModal.style.display === 'flex') {
            closeChapterUploaderModal();
        }
    });

    var ucDurInput = document.getElementById('cnm-uc-duration-seconds');
    var ucDurReadout = document.getElementById('cnm-uc-duration-readout');
    function updateUcDurationReadout() {
        if (!ucDurInput || !ucDurReadout) return;
        var secs = Math.max(0, parseInt(ucDurInput.value || '0', 10) || 0);
        if (secs >= 3600) {
            ucDurReadout.textContent = Math.floor(secs / 3600) + 'h ' + Math.floor((secs % 3600) / 60) + 'm';
        } else {
            ucDurReadout.textContent = String(Math.floor(secs / 60)).padStart(2, '0') + ':' + String(secs % 60).padStart(2, '0');
        }
    }
    if (ucDurInput) ucDurInput.addEventListener('input', updateUcDurationReadout);

    document.querySelectorAll('.cnm-uc-duration-preset').forEach(function(pBtn) {
        pBtn.addEventListener('click', function() {
            var s = parseInt(pBtn.getAttribute('data-seconds') || '900', 10);
            if (ucDurInput) {
                ucDurInput.value = s;
                updateUcDurationReadout();
            }
        });
    });

    var ucSampleVideoBtn = document.getElementById('cnm-uc-btn-sample-video');
    if (ucSampleVideoBtn) {
        ucSampleVideoBtn.addEventListener('click', function() {
            var vInput = document.getElementById('cnm-uc-video-ref');
            if (vInput) vInput.value = 'sample_lecture.mp4';
        });
    }

    var ucSampleCaptionsBtn = document.getElementById('cnm-uc-btn-sample-captions');
    if (ucSampleCaptionsBtn) {
        ucSampleCaptionsBtn.addEventListener('click', function() {
            var cInput = document.getElementById('cnm-uc-captions-url');
            if (cInput) cInput.value = 'sample_captions.vtt';
        });
    }

    var ucFillSampleMcqBtn = document.getElementById('cnm-uc-btn-fill-sample-mcq');
    if (ucFillSampleMcqBtn) {
        ucFillSampleMcqBtn.addEventListener('click', function() {
            var chTitle = document.getElementById('cnm-uc-modal-title').textContent.replace(/^Upload Content:\s*/i, '').trim() || 'this chapter';
            document.getElementById('cnm-uc-mcq-prompt').value = 'Which of the following statements represents the primary invariant condition and conservation principle in ' + chTitle + '?';
            document.getElementById('cnm-uc-mcq-choice-a').value = 'Net external generalized force/torque about the reference axis is zero during the interaction';
            document.getElementById('cnm-uc-mcq-choice-b').value = 'Internal dissipative forces always double the system energy independently of frame choice';
            document.getElementById('cnm-uc-mcq-choice-c').value = 'The conservation relation holds only when velocity is strictly zero at all instants';
            document.getElementById('cnm-uc-mcq-choice-d').value = 'Boundary conditions can be ignored in non-inertial frames without correction terms';
            document.getElementById('cnm-uc-mcq-correct').value = 'A';
            document.getElementById('cnm-uc-mcq-explanation').value = 'Choice A is correct because conservation laws require the net external driving impulse or torque along the chosen coordinate/axis to vanish.';
        });
    }

    // Open Chapter Content Uploader Modal on `+ Upload Content` click
    document.addEventListener('click', function(e) {
        var btn = e.target.closest('.cnm-cur-btn-upload-chapter');
        if (!btn) return;
        var sectionId = btn.getAttribute('data-upload-section-id') || btn.getAttribute('data-section-id');
        var courseId = btn.getAttribute('data-course-id');
        var primaryLessonId = btn.getAttribute('data-primary-lesson-id') || '';

        var course = findCourseById(courseId);
        var sec = findSectionById(courseId, sectionId);
        if (!sec && course && Array.isArray(course.sections)) {
            sec = course.sections[0] || null;
        }
        var secMeta = (sec && (sec.section_meta || sec.meta)) ? (sec.section_meta || sec.meta) : {};
        var lessons = (sec && Array.isArray(sec.lessons)) ? sec.lessons : [];
        var primaryLesson = null;
        if (primaryLessonId) {
            primaryLesson = lessons.find(function(l) { return String(l.id) === String(primaryLessonId); }) || findLessonById(courseId, primaryLessonId);
        }
        if (!primaryLesson && lessons.length > 0) {
            primaryLesson = lessons[0];
        }
        var lesMeta = (primaryLesson && primaryLesson.meta) ? primaryLesson.meta : {};
        var inv = (sec && sec.chapter_inventory) ? sec.chapter_inventory : {};

        if (ucAlertError) ucAlertError.style.display = 'none';
        if (ucAlertSuccess) ucAlertSuccess.style.display = 'none';
        if (ucForm) ucForm.reset();

        document.getElementById('cnm-uc-course-id').value = courseId || (sec && sec.course_id) || '';
        document.getElementById('cnm-uc-section-id').value = sectionId || '';
        document.getElementById('cnm-uc-lesson-id').value = primaryLesson ? primaryLesson.id : (primaryLessonId || '');

        var secTitle = sec ? (sec.title || ('Chapter #' + sectionId)) : ('Chapter #' + sectionId);
        var courseTitle = course ? (course.title || ('Course #' + courseId)) : ('Course #' + courseId);
        var seqNum = parseInt((sec && sec.sort_order) || inv.seq_num || 1, 10) || 1;
        var seqPrefix = 'Ch ' + String(seqNum).padStart(2, '0');

        document.getElementById('cnm-uc-modal-title').textContent = 'Upload Content: ' + seqPrefix + ' â€” ' + secTitle;
        document.getElementById('cnm-uc-chapter-context').textContent = courseTitle + ' â€º ' + seqPrefix + ': ' + secTitle + ' (Direct Chapter Upload Studio â€” no manual lesson creation needed)';

        var wInfo = resolveJsChapterWeightage(sec, course);
        var wPill = document.getElementById('cnm-uc-weightage-pill');
        if (wPill) {
            wPill.textContent = wInfo.display;
            wPill.className = 'cnm-chapter-weightage-badge ' + wInfo.yieldClass;
        }
        var slotBadge = document.getElementById('cnm-uc-lesson-slot-badge');
        if (slotBadge) {
            slotBadge.textContent = primaryLesson ? ('Primary Slot: Lesson #' + primaryLesson.id) : 'Auto-Provisioned Chapter Slot';
        }

        // Hydrate Tab 1: Video & Captions
        document.getElementById('cnm-uc-video-ref').value = (primaryLesson && primaryLesson.media_reference) || lesMeta.video_url || secMeta.video_reference || inv.video_reference || '';
        document.getElementById('cnm-uc-duration-seconds').value = (primaryLesson && parseInt(primaryLesson.duration_seconds, 10) > 0) ? primaryLesson.duration_seconds : 900;
        updateUcDurationReadout();
        document.getElementById('cnm-uc-captions-url').value = (primaryLesson && primaryLesson.captions_filename) || lesMeta.captions_url || lesMeta.captions_filename || secMeta.captions_url || '';
        document.getElementById('cnm-uc-video-progress-wrap').style.display = 'none';
        document.getElementById('cnm-uc-captions-status').style.display = 'none';

        // Hydrate Tab 2: PDF, Notes & Formula Card
        document.getElementById('cnm-uc-pdf-title').value = (primaryLesson && primaryLesson.resource_title) || lesMeta.resource_title || secMeta.pdf_title || (secTitle + ' Study Notes & Formula Sheet');
        document.getElementById('cnm-uc-pdf-url').value = (primaryLesson && primaryLesson.resource_filename) || lesMeta.pdf_url || lesMeta.resource_filename || secMeta.pdf_url || '';
        document.getElementById('cnm-uc-pdf-status').style.display = 'none';

        var hbSummary = '';
        if (primaryLesson && primaryLesson.handbook && primaryLesson.handbook.summary) {
            hbSummary = primaryLesson.handbook.summary;
        } else if (primaryLesson && primaryLesson.description) {
            hbSummary = primaryLesson.description;
        } else if (secMeta.handbook_summary) {
            hbSummary = secMeta.handbook_summary;
        }
        document.getElementById('cnm-uc-handbook-summary').value = hbSummary;

        var fExpr = secMeta.formula_expression || '';
        var fCond = secMeta.formula_conditions || '';
        if (!fExpr && primaryLesson && primaryLesson.formula_chart && Array.isArray(primaryLesson.formula_chart.entries) && primaryLesson.formula_chart.entries.length > 0) {
            fExpr = primaryLesson.formula_chart.entries[0].expression || '';
            fCond = primaryLesson.formula_chart.entries[0].conditions || '';
        } else if (!fExpr && Array.isArray(lesMeta.formula_cards) && lesMeta.formula_cards.length > 0) {
            fExpr = lesMeta.formula_cards[0].expression || lesMeta.formula_cards[0].formula || '';
            fCond = lesMeta.formula_cards[0].conditions || '';
        }
        document.getElementById('cnm-uc-formula-expression').value = fExpr;
        document.getElementById('cnm-uc-formula-conditions').value = fCond;

        // Hydrate Tab 3: MCQ & Practice Exercise
        document.getElementById('cnm-uc-mcq-prompt').value = '';
        document.getElementById('cnm-uc-mcq-choice-a').value = '';
        document.getElementById('cnm-uc-mcq-choice-b').value = '';
        document.getElementById('cnm-uc-mcq-choice-c').value = '';
        document.getElementById('cnm-uc-mcq-choice-d').value = '';
        document.getElementById('cnm-uc-mcq-correct').value = 'A';
        document.getElementById('cnm-uc-mcq-explanation').value = '';

        var exercises = Array.isArray(lesMeta.chapter_exercises) ? lesMeta.chapter_exercises : (Array.isArray(secMeta.chapter_exercises) ? secMeta.chapter_exercises : []);
        var firstEx = exercises.length > 0 ? exercises[0] : {};
        document.getElementById('cnm-uc-exercise-title').value = firstEx.title || '';
        document.getElementById('cnm-uc-exercise-prompt').value = firstEx.prompt || firstEx.problem_statement || '';
        document.getElementById('cnm-uc-exercise-solution').value = firstEx.solution || firstEx.hint || '';

        // Hydrate Tab 4: Sequencing, Bookmarks & Doubts
        document.getElementById('cnm-uc-sort-order').value = seqNum;
        var allowBm = (inv.allow_bookmarks !== undefined) ? !!inv.allow_bookmarks : (secMeta.allow_bookmarks !== undefined ? !!secMeta.allow_bookmarks : true);
        var allowDb = (inv.allow_doubts !== undefined) ? !!inv.allow_doubts : (secMeta.allow_doubts !== undefined ? !!secMeta.allow_doubts : true);
        document.getElementById('cnm-uc-allow-bookmarks').checked = allowBm;
        document.getElementById('cnm-uc-allow-doubts').checked = allowDb;
        document.getElementById('cnm-uc-publish-status').value = (primaryLesson && primaryLesson.status === 'draft') ? 'draft' : 'published';

        activateUcTab('video');
        ucModal.style.display = 'flex';
    });

    // Helper: Ensure chapter has a primary lesson ID before direct binary upload (.mp4 / .vtt / .pdf)
    function ensureChapterPrimaryLessonId(callback) {
        var existingLessonId = document.getElementById('cnm-uc-lesson-id').value;
        if (existingLessonId && parseInt(existingLessonId, 10) > 0) {
            callback(null, parseInt(existingLessonId, 10));
            return;
        }
        var sectionId = document.getElementById('cnm-uc-section-id').value;
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/sections/' + encodeURIComponent(sectionId) + '/quick-content', {
            method: 'POST',
            headers: restHeaders,
            body: JSON.stringify({
                sort_order: parseInt(document.getElementById('cnm-uc-sort-order').value || '1', 10) || 1,
                allow_bookmarks: document.getElementById('cnm-uc-allow-bookmarks').checked,
                allow_doubts: document.getElementById('cnm-uc-allow-doubts').checked,
                status: document.getElementById('cnm-uc-publish-status').value || 'published'
            })
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            var newLid = (d && (d.lesson_id || (d.lesson && d.lesson.id) || (d.section && d.section.primary_lesson_id))) || 0;
            if (newLid > 0) {
                document.getElementById('cnm-uc-lesson-id').value = newLid;
                callback(null, parseInt(newLid, 10));
            } else {
                callback(new Error((d && (d.message || d.error)) || 'Could not resolve chapter primary lesson slot.'));
            }
        })
        .catch(function(err) { callback(err); });
    }

    // Direct .mp4 Upload in Tab 1
    var ucUploadVideoBtn = document.getElementById('cnm-uc-btn-upload-video');
    if (ucUploadVideoBtn) {
        ucUploadVideoBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('cnm-uc-video-file');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                ucAlertError.textContent = 'Please choose an .mp4 video file first, or click "Use sample_lecture.mp4".';
                ucAlertError.style.display = 'block';
                return;
            }
            ucAlertError.style.display = 'none';
            ucUploadVideoBtn.disabled = true;
            var file = fileInput.files[0];

            ensureChapterPrimaryLessonId(function(err, lessonId) {
                if (err || !lessonId) {
                    ucUploadVideoBtn.disabled = false;
                    ucAlertError.textContent = err ? err.message : 'Unable to resolve chapter lesson slot.';
                    ucAlertError.style.display = 'block';
                    return;
                }
                var fd = new FormData();
                fd.append('video_file', file);
                fd.append('duration_seconds', document.getElementById('cnm-uc-duration-seconds').value || '900');

                var progWrap = document.getElementById('cnm-uc-video-progress-wrap');
                var progBar = document.getElementById('cnm-uc-video-progress-bar');
                var progText = document.getElementById('cnm-uc-video-progress-text');
                progWrap.style.display = 'block';
                progBar.style.width = '10%';
                progText.textContent = 'Uploading ' + file.name + '...';

                var xhr = new XMLHttpRequest();
                xhr.open('POST', '/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/media-upload', true);
                xhr.setRequestHeader('X-WP-Nonce', (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : ''));
                xhr.upload.onprogress = function(ev) {
                    if (ev.lengthComputable) {
                        var pct = Math.round((ev.loaded / ev.total) * 100);
                        progBar.style.width = pct + '%';
                        progText.textContent = 'Uploading ' + file.name + ' (' + pct + '%)...';
                    }
                };
                xhr.onload = function() {
                    ucUploadVideoBtn.disabled = false;
                    try {
                        var res = JSON.parse(xhr.responseText);
                        if (xhr.status >= 200 && xhr.status < 300 && res.success) {
                            var ref = (res.video && res.video.media_reference) || res.media_reference || file.name;
                            progBar.style.width = '100%';
                            progText.textContent = 'Uploaded: ' + ref;
                            document.getElementById('cnm-uc-video-ref').value = ref;
                            ucAlertSuccess.textContent = 'Lecture video uploaded to chapter slot.';
                            ucAlertSuccess.style.display = 'block';
                        } else {
                            ucAlertError.textContent = (res && (res.message || res.error)) || 'Video upload failed.';
                            ucAlertError.style.display = 'block';
                        }
                    } catch (e) {
                        ucAlertError.textContent = 'Video upload failed: invalid response.';
                        ucAlertError.style.display = 'block';
                    }
                };
                xhr.onerror = function() {
                    ucUploadVideoBtn.disabled = false;
                    ucAlertError.textContent = 'Network error uploading video.';
                    ucAlertError.style.display = 'block';
                };
                xhr.send(fd);
            });
        });
    }

    // Direct .vtt Upload in Tab 1
    var ucUploadCaptionsBtn = document.getElementById('cnm-uc-btn-upload-captions');
    if (ucUploadCaptionsBtn) {
        ucUploadCaptionsBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('cnm-uc-captions-file');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                ucAlertError.textContent = 'Select a .vtt file to upload, or click "Use sample_captions.vtt".';
                ucAlertError.style.display = 'block';
                return;
            }
            ucAlertError.style.display = 'none';
            ucUploadCaptionsBtn.disabled = true;
            var file = fileInput.files[0];

            ensureChapterPrimaryLessonId(function(err, lessonId) {
                if (err || !lessonId) {
                    ucUploadCaptionsBtn.disabled = false;
                    ucAlertError.textContent = err ? err.message : 'Unable to resolve chapter lesson slot.';
                    ucAlertError.style.display = 'block';
                    return;
                }
                var fd = new FormData();
                fd.append('captions_file', file);
                fd.append('label', 'English');
                fd.append('srclang', 'en');

                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/captions', {
                    method: 'POST',
                    headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                    body: fd
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    ucUploadCaptionsBtn.disabled = false;
                    if (d && d.success) {
                        var capName = (d.captions && d.captions.filename) || file.name;
                        document.getElementById('cnm-uc-captions-url').value = capName;
                        var st = document.getElementById('cnm-uc-captions-status');
                        st.textContent = 'Captions attached: ' + capName;
                        st.style.display = 'block';
                    } else {
                        ucAlertError.textContent = (d && (d.message || d.error)) || 'Captions upload failed.';
                        ucAlertError.style.display = 'block';
                    }
                })
                .catch(function(e) {
                    ucUploadCaptionsBtn.disabled = false;
                    ucAlertError.textContent = 'Network error uploading captions: ' + e.message;
                    ucAlertError.style.display = 'block';
                });
            });
        });
    }

    // Direct .pdf Upload in Tab 2
    var ucUploadPdfBtn = document.getElementById('cnm-uc-btn-upload-pdf');
    if (ucUploadPdfBtn) {
        ucUploadPdfBtn.addEventListener('click', function() {
            var fileInput = document.getElementById('cnm-uc-pdf-file');
            if (!fileInput || !fileInput.files || !fileInput.files.length) {
                ucAlertError.textContent = 'Please select a .pdf file to upload.';
                ucAlertError.style.display = 'block';
                return;
            }
            ucAlertError.style.display = 'none';
            ucUploadPdfBtn.disabled = true;
            var file = fileInput.files[0];

            ensureChapterPrimaryLessonId(function(err, lessonId) {
                if (err || !lessonId) {
                    ucUploadPdfBtn.disabled = false;
                    ucAlertError.textContent = err ? err.message : 'Unable to resolve chapter lesson slot.';
                    ucAlertError.style.display = 'block';
                    return;
                }
                var fd = new FormData();
                fd.append('resource_file', file);
                fd.append('resource_title', document.getElementById('cnm-uc-pdf-title').value || file.name);

                fetch('/wp-json/cnm-dashboard/v1/courses/lessons/' + lessonId + '/resource', {
                    method: 'POST',
                    headers: { 'X-WP-Nonce': (typeof cnm_rest !== 'undefined' ? cnm_rest.nonce : '') },
                    body: fd
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    ucUploadPdfBtn.disabled = false;
                    if (d && d.success) {
                        var pdfFile = (d.resource && d.resource.filename) || file.name;
                        document.getElementById('cnm-uc-pdf-url').value = pdfFile;
                        if (!document.getElementById('cnm-uc-pdf-title').value && d.resource && d.resource.title) {
                            document.getElementById('cnm-uc-pdf-title').value = d.resource.title;
                        }
                        var st = document.getElementById('cnm-uc-pdf-status');
                        st.textContent = 'Protected PDF uploaded: ' + pdfFile;
                        st.style.display = 'block';
                    } else {
                        ucAlertError.textContent = (d && (d.message || d.error)) || 'PDF upload failed.';
                        ucAlertError.style.display = 'block';
                    }
                })
                .catch(function(e) {
                    ucUploadPdfBtn.disabled = false;
                    ucAlertError.textContent = 'Network error uploading PDF: ' + e.message;
                    ucAlertError.style.display = 'block';
                });
            });
        });
    }

    // Update Chapter Row Inventory Badges & In-Memory State In-Place
    function updateChapterRowInPlace(sectionId, courseId, responseData, submittedPayload) {
        var secBlock = document.querySelector('.cnm-cur-section-block[data-section-id="' + sectionId + '"]');
        var secObj = findSectionById(courseId, sectionId);
        var inv = (secObj && secObj.chapter_inventory) ? secObj.chapter_inventory : {};

        var respSec = (responseData && responseData.section) ? responseData.section : {};
        var respLes = (responseData && responseData.lesson) ? responseData.lesson : null;
        var respInv = (responseData && responseData.inventory) ? responseData.inventory : (respSec.chapter_inventory || {});

        var videoRef = respInv.video_reference !== undefined
            ? respInv.video_reference
            : ((respLes && respLes.media_reference) || submittedPayload.video_reference || inv.video_reference || '');
        var hasVideo = !!(respInv.has_video !== undefined ? respInv.has_video : videoRef);

        var pdfCount = respInv.pdf_notes_count !== undefined
            ? parseInt(respInv.pdf_notes_count, 10)
            : (parseInt(inv.pdf_notes_count || 0, 10)
                + ((submittedPayload.pdf_url || submittedPayload.handbook_summary || submittedPayload.formula_expression) ? 1 : 0));

        var mcqCount = respInv.mcq_count !== undefined
            ? parseInt(respInv.mcq_count, 10)
            : (parseInt(inv.mcq_count || 0, 10) + (submittedPayload.mcq_question ? 1 : 0));

        var exCount = respInv.exercise_count !== undefined
            ? parseInt(respInv.exercise_count, 10)
            : (parseInt(inv.exercise_count || 0, 10) + ((submittedPayload.exercise_title || submittedPayload.exercise_prompt) ? 1 : 0));

        var allowBm = submittedPayload.allow_bookmarks !== undefined ? !!submittedPayload.allow_bookmarks : true;
        var allowDb = submittedPayload.allow_doubts !== undefined ? !!submittedPayload.allow_doubts : true;
        var sortOrder = parseInt(submittedPayload.sort_order || (secObj && secObj.sort_order) || 1, 10) || 1;
        var seqLabel = 'Ch ' + String(sortOrder).padStart(2, '0');

        if (secObj) {
            secObj.sort_order = sortOrder;
            secObj.chapter_inventory = Object.assign({}, inv, {
                seq_num: sortOrder,
                seq_label: seqLabel,
                has_video: hasVideo,
                video_reference: videoRef,
                pdf_notes_count: pdfCount,
                mcq_count: mcqCount,
                exercise_count: exCount,
                allow_bookmarks: allowBm,
                allow_doubts: allowDb
            });
            if (respLes) {
                secObj.chapter_inventory.primary_lesson_id = respLes.id;
                if (!Array.isArray(secObj.lessons) || secObj.lessons.length === 0) {
                    secObj.lessons = [respLes];
                } else {
                    secObj.lessons[0] = Object.assign({}, secObj.lessons[0], respLes);
                }
            }
        }

        if (secBlock) {
            var seqPill = secBlock.querySelector('.cnm-chapter-seq-pill');
            if (seqPill) seqPill.textContent = seqLabel;
            var ordNum = secBlock.querySelector('.cnm-sec-order-num');
            if (ordNum) ordNum.textContent = String(sortOrder);

            var vBadge = secBlock.querySelector('[data-inv-badge="video"]');
            if (vBadge) {
                vBadge.className = 'cnm-inv-badge ' + (hasVideo ? 'is-emerald' : 'is-amber');
                vBadge.textContent = 'ðŸŽ¬ ' + (hasVideo ? ('Video' + (videoRef ? ' Â· ' + videoRef : '')) : 'Video pending');
            }
            var pBadge = secBlock.querySelector('[data-inv-badge="pdf"]');
            if (pBadge) {
                pBadge.className = 'cnm-inv-badge ' + (pdfCount > 0 ? 'is-emerald' : 'is-neutral');
                pBadge.textContent = 'ðŸ“„ PDF / Notes (' + pdfCount + ')';
            }
            var mBadge = secBlock.querySelector('[data-inv-badge="mcq"]');
            if (mBadge) {
                mBadge.className = 'cnm-inv-badge ' + (mcqCount > 0 ? 'is-emerald' : 'is-neutral');
                mBadge.textContent = 'ðŸ§ª Test / MCQ (' + mcqCount + ')';
            }
            var eBadge = secBlock.querySelector('[data-inv-badge="exercise"]');
            if (eBadge) {
                eBadge.className = 'cnm-inv-badge ' + (exCount > 0 ? 'is-emerald' : 'is-neutral');
                eBadge.textContent = 'ðŸ‹ï¸ Exercise (' + exCount + ')';
            }
            var bBadge = secBlock.querySelector('[data-inv-badge="bookmarks"]');
            if (bBadge) {
                bBadge.className = 'cnm-inv-badge ' + (allowBm ? 'is-sky' : 'is-neutral');
                bBadge.textContent = 'ðŸ”– ' + (allowBm ? 'Bookmarks On' : 'Bookmarks Off');
            }
            var dBadge = secBlock.querySelector('[data-inv-badge="doubts"]');
            if (dBadge) {
                dBadge.className = 'cnm-inv-badge ' + (allowDb ? 'is-purple' : 'is-neutral');
                dBadge.textContent = 'ðŸ’¬ ' + (allowDb ? 'Doubts Q&A On' : 'Doubts Q&A Off');
            }
        }
        recalculateCurriculumKpis();
    }

    // Submit 4-Tab Chapter Content Uploader Form -> POST /wp-json/cnm-dashboard/v1/courses/admin/sections/{sectionId}/quick-content
    if (ucForm) {
        ucForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (ucAlertError) ucAlertError.style.display = 'none';
            if (ucAlertSuccess) ucAlertSuccess.style.display = 'none';

            var sectionId = document.getElementById('cnm-uc-section-id').value;
            var courseId = document.getElementById('cnm-uc-course-id').value;
            var lessonId = document.getElementById('cnm-uc-lesson-id').value;
            var saveBtn = document.getElementById('cnm-btn-save-chapter-uploader');

            var mcqPrompt = (document.getElementById('cnm-uc-mcq-prompt').value || '').trim();
            var mcqQuestion = null;
            if (mcqPrompt !== '') {
                var cA = (document.getElementById('cnm-uc-mcq-choice-a').value || '').trim() || 'Choice A';
                var cB = (document.getElementById('cnm-uc-mcq-choice-b').value || '').trim() || 'Choice B';
                var cC = (document.getElementById('cnm-uc-mcq-choice-c').value || '').trim() || 'Choice C';
                var cD = (document.getElementById('cnm-uc-mcq-choice-d').value || '').trim() || 'Choice D';
                var corr = document.getElementById('cnm-uc-mcq-correct').value || 'A';
                var expl = (document.getElementById('cnm-uc-mcq-explanation').value || '').trim() || 'Verified conceptual solution.';
                mcqQuestion = {
                    question_text: mcqPrompt,
                    choices: [
                        { id: 'A', text: cA },
                        { id: 'B', text: cB },
                        { id: 'C', text: cC },
                        { id: 'D', text: cD }
                    ],
                    correct_choice: corr,
                    correct_choice_id: corr,
                    explanation: expl
                };
            }

            var payload = {
                section_id: parseInt(sectionId, 10),
                course_id: parseInt(courseId, 10) || null,
                lesson_id: lessonId ? parseInt(lessonId, 10) : null,
                video_reference: (document.getElementById('cnm-uc-video-ref').value || '').trim(),
                duration_seconds: parseInt(document.getElementById('cnm-uc-duration-seconds').value || '900', 10) || 900,
                captions_url: (document.getElementById('cnm-uc-captions-url').value || '').trim(),
                pdf_url: (document.getElementById('cnm-uc-pdf-url').value || '').trim(),
                pdf_title: (document.getElementById('cnm-uc-pdf-title').value || '').trim(),
                handbook_summary: (document.getElementById('cnm-uc-handbook-summary').value || '').trim(),
                formula_expression: (document.getElementById('cnm-uc-formula-expression').value || '').trim(),
                formula_conditions: (document.getElementById('cnm-uc-formula-conditions').value || '').trim(),
                mcq_question: mcqQuestion,
                exercise_title: (document.getElementById('cnm-uc-exercise-title').value || '').trim(),
                exercise_prompt: (document.getElementById('cnm-uc-exercise-prompt').value || '').trim(),
                exercise_solution: (document.getElementById('cnm-uc-exercise-solution').value || '').trim(),
                allow_bookmarks: document.getElementById('cnm-uc-allow-bookmarks').checked,
                allow_doubts: document.getElementById('cnm-uc-allow-doubts').checked,
                sort_order: parseInt(document.getElementById('cnm-uc-sort-order').value || '1', 10) || 1,
                status: document.getElementById('cnm-uc-publish-status').value || 'published'
            };

            if (saveBtn) {
                saveBtn.disabled = true;
                saveBtn.textContent = 'Saving to Chapter...';
            }

            fetch('/wp-json/cnm-dashboard/v1/courses/admin/sections/' + encodeURIComponent(sectionId) + '/quick-content', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(payload)
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save & Upload to Chapter';
                }
                if (d && (d.success || d.status === 'ok')) {
                    updateChapterRowInPlace(sectionId, courseId, d, payload);
                    ucAlertSuccess.textContent = d.message || 'Chapter content saved and updated in-place!';
                    ucAlertSuccess.style.display = 'block';
                    showAdminToast(d.message || 'Chapter content saved and published in-place.', false);
                    setTimeout(function() {
                        closeChapterUploaderModal();
                    }, 450);
                } else {
                    ucAlertError.textContent = (d && (d.message || d.error)) || 'Failed to save chapter content.';
                    ucAlertError.style.display = 'block';
                }
            })
            .catch(function(err) {
                if (saveBtn) {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save & Upload to Chapter';
                }
                if (ucAlertError) {
                    ucAlertError.textContent = 'Network error: ' + err.message;
                    ucAlertError.style.display = 'block';
                }
            });
        });
    }

    // ------------------------------------------------------------------
    // Bulk CSV/JSON MCQ & Multi-Lecture Importer Modal
    // ------------------------------------------------------------------
    var bulkModal       = document.getElementById('cnm-bulk-import-modal');
    var bulkOpenBtn     = document.getElementById('cnm-btn-open-bulk-import');
    var bulkCloseBtn    = document.getElementById('cnm-btn-close-bulk-import');
    var bulkForm        = document.getElementById('cnm-bulk-import-form');
    var bulkTypeEl      = document.getElementById('cnm-bulk-import-type');
    var bulkFormatEl    = document.getElementById('cnm-bulk-import-format');
    var bulkCourseEl    = document.getElementById('cnm-bulk-import-course-id');
    var bulkLessonEl    = document.getElementById('cnm-bulk-import-lesson-id');
    var bulkFileEl      = document.getElementById('cnm-bulk-import-file');
    var bulkPayloadEl   = document.getElementById('cnm-bulk-import-payload');
    var bulkSkipEl      = document.getElementById('cnm-bulk-import-skip-invalid');
    var bulkPreviewBtn  = document.getElementById('cnm-btn-bulk-preview');
    var bulkCommitBtn   = document.getElementById('cnm-btn-bulk-commit');
    var bulkAlertEl     = document.getElementById('cnm-bulk-import-alert');
    var bulkPanelEl     = document.getElementById('cnm-bulk-preview-panel');
    var bulkSummaryEl   = document.getElementById('cnm-bulk-preview-summary');
    var bulkTbodyEl     = document.getElementById('cnm-bulk-preview-tbody');
    var bulkDlCsvBtn    = document.getElementById('cnm-btn-dl-template-csv');
    var bulkDlJsonBtn   = document.getElementById('cnm-btn-dl-template-json');
    var seedStarterBtn  = document.getElementById('cnm-btn-seed-starter-pyq-pack');
    var bulkReleaseTrap = null;

    function notifyBulk(msg, type) {
        if (window.CNMUI && typeof window.CNMUI.toast === 'function') {
            window.CNMUI.toast(msg, type === 'error' ? 'error' : 'success');
        } else {
            showAdminToast(msg, type === 'error');
        }
    }

    function openBulkModal() {
        if (!bulkModal) return;
        bulkModal.style.display = 'flex';
        if (window.CNMUI && typeof window.CNMUI.trapFocus === 'function') {
            bulkReleaseTrap = window.CNMUI.trapFocus(bulkModal);
        } else if (bulkCloseBtn) {
            bulkCloseBtn.focus();
        }
    }

    function closeBulkModal() {
        if (!bulkModal) return;
        bulkModal.style.display = 'none';
        if (typeof bulkReleaseTrap === 'function') {
            bulkReleaseTrap();
            bulkReleaseTrap = null;
        }
        if (bulkOpenBtn) bulkOpenBtn.focus();
    }

    if (bulkOpenBtn) bulkOpenBtn.addEventListener('click', openBulkModal);
    if (bulkCloseBtn) bulkCloseBtn.addEventListener('click', closeBulkModal);
    if (bulkModal) {
        bulkModal.addEventListener('click', function(e) {
            if (e.target === bulkModal) closeBulkModal();
        });
    }

    if (bulkFileEl) {
        bulkFileEl.addEventListener('change', function() {
            var file = bulkFileEl.files && bulkFileEl.files[0];
            if (!file) return;
            var reader = new FileReader();
            reader.onload = function(ev) {
                if (bulkPayloadEl) bulkPayloadEl.value = String(ev.target.result || '');
                if (bulkFormatEl) {
                    if (/\.json$/i.test(file.name)) bulkFormatEl.value = 'json';
                    else if (/\.csv$/i.test(file.name)) bulkFormatEl.value = 'csv';
                }
                if (bulkCommitBtn) bulkCommitBtn.disabled = true;
            };
            reader.readAsText(file);
        });
    }

    function fetchSampleTemplate(fmt) {
        var importType = bulkTypeEl ? bulkTypeEl.value : 'mcq';
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/template?import_type=' + encodeURIComponent(importType) + '&format=' + encodeURIComponent(fmt), {
            method: 'GET',
            headers: restHeaders
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (!d || !d.success || !d.content) {
                notifyBulk((d && d.message) || 'Failed to fetch sample template.', 'error');
                return;
            }
            if (bulkPayloadEl) bulkPayloadEl.value = d.content;
            if (bulkFormatEl) bulkFormatEl.value = fmt;
            var blob = new Blob([d.content], { type: d.mime_type || 'text/plain' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = d.filename || ('cnm-bulk-' + importType + '.' + fmt);
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
            notifyBulk('Sample ' + fmt.toUpperCase() + ' template loaded & downloaded.', 'success');
        })
        .catch(function(err) {
            notifyBulk('Template error: ' + err.message, 'error');
        });
    }

    if (bulkDlCsvBtn) bulkDlCsvBtn.addEventListener('click', function() { fetchSampleTemplate('csv'); });
    if (bulkDlJsonBtn) bulkDlJsonBtn.addEventListener('click', function() { fetchSampleTemplate('json'); });

    if (seedStarterBtn) {
        seedStarterBtn.addEventListener('click', function() {
            var confirmPrompt = 'Load the vetted 64-Question High-Yield PYQ Starter Pack into the CBT question bank, JEE/NEET mock blueprints, and canonical RECONNECT chapter checkpoints? This action is idempotent and will not create duplicates.';
            var runSeed = function() {
                if (bulkAlertEl) bulkAlertEl.style.display = 'none';
                seedStarterBtn.disabled = true;
                seedStarterBtn.textContent = 'Seeding 64 PYQs...';
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/seed-starter-pyq-pack', {
                    method: 'POST',
                    headers: restHeaders,
                    body: JSON.stringify({})
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    seedStarterBtn.disabled = false;
                    seedStarterBtn.textContent = 'Load 64-Question High-Yield PYQ Starter Pack';
                    if (d && d.success) {
                        var okMsg = d.message || '64-Question High-Yield PYQ Starter Pack loaded.';
                        notifyBulk(okMsg, 'success');
                        if (bulkAlertEl) {
                            bulkAlertEl.className = 'cnm-cur-alert is-success';
                            bulkAlertEl.textContent = okMsg;
                            bulkAlertEl.style.display = 'block';
                        }
                    } else {
                        var errMsg = (d && (d.message || d.error)) || 'Failed to seed starter PYQ pack.';
                        notifyBulk(errMsg, 'error');
                        if (bulkAlertEl) {
                            bulkAlertEl.className = 'cnm-cur-alert is-error';
                            bulkAlertEl.textContent = errMsg;
                            bulkAlertEl.style.display = 'block';
                        }
                    }
                })
                .catch(function(err) {
                    seedStarterBtn.disabled = false;
                    seedStarterBtn.textContent = 'Load 64-Question High-Yield PYQ Starter Pack';
                    notifyBulk('Starter pack seed error: ' + err.message, 'error');
                });
            };

            if (window.CNMUI && typeof window.CNMUI.confirm === 'function') {
                window.CNMUI.confirm(confirmPrompt, {
                    title: 'Load 64-Question High-Yield PYQ Starter Pack',
                    confirmText: 'Load Starter Pack',
                    cancelText: 'Cancel'
                }).then(function(confirmed) {
                    if (confirmed) runSeed();
                });
            } else {
                runSeed();
            }
        });
    }

    function buildBulkRequestBody() {
        return {
            import_type: bulkTypeEl ? bulkTypeEl.value : 'mcq',
            format: bulkFormatEl ? bulkFormatEl.value : 'auto',
            course_id: bulkCourseEl && bulkCourseEl.value ? parseInt(bulkCourseEl.value, 10) : 0,
            lesson_id: bulkLessonEl && bulkLessonEl.value ? parseInt(bulkLessonEl.value, 10) : 0,
            skip_invalid: !!(bulkSkipEl && bulkSkipEl.checked),
            payload: bulkPayloadEl ? bulkPayloadEl.value : ''
        };
    }

    function renderBulkPreviewRows(report) {
        if (!bulkPanelEl || !bulkTbodyEl || !bulkSummaryEl) return;
        bulkPanelEl.style.display = 'block';
        bulkSummaryEl.textContent = (report.valid_rows || 0) + ' valid Â· ' + (report.invalid_rows || 0) + ' invalid Â· ' + (report.total_rows || 0) + ' total';
        bulkSummaryEl.style.color = (report.invalid_rows || 0) > 0 ? '#F2B84B' : '#34D399';
        while (bulkTbodyEl.firstChild) bulkTbodyEl.removeChild(bulkTbodyEl.firstChild);

        var rows = Array.isArray(report.rows) ? report.rows : [];
        rows.forEach(function(item) {
            var tr = document.createElement('tr');
            tr.style.borderBottom = '1px solid rgba(255,255,255,0.08)';

            var tdRow = document.createElement('td');
            tdRow.style.padding = '8px 10px';
            tdRow.textContent = '#' + String(item.row || '');

            var tdStatus = document.createElement('td');
            tdStatus.style.padding = '8px 10px';
            tdStatus.style.fontWeight = '700';
            tdStatus.style.color = item.valid ? '#34D399' : '#F87171';
            tdStatus.textContent = item.valid ? 'VALID' : 'ERROR';

            var tdSummary = document.createElement('td');
            tdSummary.style.padding = '8px 10px';
            var norm = item.normalized || {};
            var summaryTxt = norm.stem_en || norm.title || '(empty)';
            if (summaryTxt.length > 72) summaryTxt = summaryTxt.slice(0, 72) + '...';
            tdSummary.textContent = summaryTxt;

            var tdNotes = document.createElement('td');
            tdNotes.style.padding = '8px 10px';
            tdNotes.style.color = item.valid ? '#9FB0C7' : '#FCA5A5';
            tdNotes.textContent = (Array.isArray(item.errors) && item.errors.length > 0)
                ? item.errors.join(' | ')
                : 'Balanced LaTeX & schema OK';

            tr.appendChild(tdRow);
            tr.appendChild(tdStatus);
            tr.appendChild(tdSummary);
            tr.appendChild(tdNotes);
            bulkTbodyEl.appendChild(tr);
        });
    }

    if (bulkPreviewBtn) {
        bulkPreviewBtn.addEventListener('click', function() {
            if (bulkAlertEl) bulkAlertEl.style.display = 'none';
            bulkPreviewBtn.disabled = true;
            bulkPreviewBtn.textContent = 'Validating...';
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/preview', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(buildBulkRequestBody())
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                bulkPreviewBtn.disabled = false;
                bulkPreviewBtn.textContent = 'Run Dry-Run Preview';
                renderBulkPreviewRows(d || {});
                var canCommit = !!(d && d.valid_rows > 0 && (d.invalid_rows === 0 || (bulkSkipEl && bulkSkipEl.checked)));
                if (bulkCommitBtn) bulkCommitBtn.disabled = !canCommit;
                if (bulkAlertEl && d && d.errors && d.errors.length > 0 && d.total_rows === 0) {
                    bulkAlertEl.className = 'cnm-cur-alert is-error';
                    bulkAlertEl.textContent = d.errors[0].message || 'Unable to parse payload.';
                    bulkAlertEl.style.display = 'block';
                }
            })
            .catch(function(err) {
                bulkPreviewBtn.disabled = false;
                bulkPreviewBtn.textContent = 'Run Dry-Run Preview';
                notifyBulk('Preview failed: ' + err.message, 'error');
            });
        });
    }

    if (bulkSkipEl) {
        bulkSkipEl.addEventListener('change', function() {
            if (bulkPanelEl && bulkPanelEl.style.display === 'block' && bulkCommitBtn) {
                if (bulkSkipEl.checked) bulkCommitBtn.disabled = false;
            }
        });
    }

    if (bulkForm) {
        bulkForm.addEventListener('submit', function(e) {
            e.preventDefault();
            if (bulkAlertEl) bulkAlertEl.style.display = 'none';
            if (bulkCommitBtn) {
                bulkCommitBtn.disabled = true;
                bulkCommitBtn.textContent = 'Committing...';
            }
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/bulk-import/commit', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify(buildBulkRequestBody())
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                if (bulkCommitBtn) {
                    bulkCommitBtn.disabled = false;
                    bulkCommitBtn.textContent = 'Commit Validated Import';
                }
                if (d && d.committed) {
                    notifyBulk(d.message || 'Bulk curriculum import committed.', 'success');
                    if (bulkAlertEl) {
                        bulkAlertEl.className = 'cnm-cur-alert is-success';
                        bulkAlertEl.textContent = d.message || 'Import committed successfully.';
                        bulkAlertEl.style.display = 'block';
                    }
                } else {
                    var errMsg = (d && (d.message || d.error)) || 'Import blocked by validation errors.';
                    notifyBulk(errMsg, 'error');
                    if (bulkAlertEl) {
                        bulkAlertEl.className = 'cnm-cur-alert is-error';
                        bulkAlertEl.textContent = errMsg;
                        bulkAlertEl.style.display = 'block';
                    }
                }
            })
            .catch(function(err) {
                if (bulkCommitBtn) {
                    bulkCommitBtn.disabled = false;
                    bulkCommitBtn.textContent = 'Commit Validated Import';
                }
                notifyBulk('Commit error: ' + err.message, 'error');
            });
        });
    }

    // =========================================================================
    // Honest Pilot 35-Chapter Readiness Card & Direct Cloud HLS Trigger
    // =========================================================================
    var prProvisionBtn = document.getElementById('cnm-btn-provision-pilot-packs');
    var prRefreshBtn   = document.getElementById('cnm-btn-refresh-pilot-readiness');
    var prHlsBtn       = document.getElementById('cnm-btn-pilot-cloud-hls-upload');
    var prHlsSelect    = document.getElementById('cnm-pilot-hls-lesson-select');
    var prHlsStatusBox = document.getElementById('cnm-pilot-hls-status-box');

    function updatePilotReadinessUi(rep) {
        if (!rep || !rep.success) return;
        var total = rep.pilot_chapters || 35;
        var pcts  = rep.percentages || {};

        var setBar = function(valId, barId, noteId, num, pctVal, noteText) {
            var vEl = document.getElementById(valId);
            var bEl = document.getElementById(barId);
            var nEl = document.getElementById(noteId);
            if (vEl) vEl.textContent = num + ' / ' + total;
            if (bEl) {
                bEl.style.width = (pctVal || 0) + '%';
                if (bEl.parentElement) bEl.parentElement.setAttribute('aria-valuenow', String(pctVal || 0));
            }
            if (nEl && noteText) nEl.textContent = noteText;
        };

        var videos = rep.real_hd_videos || 0;
        var pdfs   = rep.study_pdfs_on_disk || 0;
        var forms  = rep.formula_sheets_ready || 0;
        var hbs    = rep.handbook_notes_ready || 0;
        var fhb    = Math.min(forms, hbs);
        var chks   = rep.checkpoint_mcqs_ready || 0;

        setBar(
            'cnm-pr-val-videos', 'cnm-pr-bar-videos', 'cnm-pr-note-videos',
            videos, pcts.real_hd_videos || 0,
            videos === 0
                ? 'Honest status: 0 real HD videos uploaded yet (sample_lecture.mp4 fixture excluded).'
                : videos + ' real non-fixture HD videos verified.'
        );
        setBar(
            'cnm-pr-val-pdfs', 'cnm-pr-bar-pdfs', 'cnm-pr-note-pdfs',
            pdfs, pcts.study_pdfs_on_disk || 0,
            'Verified %PDF-1.4 on disk (>1 KB) Â· ' + Number(rep.total_pdf_kb_on_disk || 0).toFixed(1) + ' KB total across pilot chapters.'
        );
        setBar(
            'cnm-pr-val-formulas', 'cnm-pr-bar-formulas', 'cnm-pr-note-formulas',
            fhb, pcts.formula_and_handbook || 0,
            forms + ' formula sheets Â· ' + hbs + ' structured handbooks ready for students.'
        );
        setBar(
            'cnm-pr-val-checkpoints', 'cnm-pr-bar-checkpoints', 'cnm-pr-note-checkpoints',
            chks, pcts.checkpoint_mcqs || 0,
            (rep.checkpoint_mcqs_total || 0) + ' published chapter checkpoint MCQs Â· ' + (rep.cbt_questions_ready || 0) + ' CBT bank questions live.'
        );

        var subEl = document.getElementById('cnm-pr-subtitle');
        if (subEl) {
            var cs = rep.cloud_hls_provider_status || {};
            subEl.textContent = total + ' High-Yield pilot chapters audited out of ' + (rep.total_canonical_chapters || 116)
                + ' canonical chapters Â· Cloud HLS Driver: ' + (cs.label || 'Local Fixture Fallback')
                + (cs.cloud_ready ? ' (Live)' : ' (Awaiting Cloud Keys)');
        }

        var stripEl = document.getElementById('cnm-pr-subject-strip');
        if (stripEl && Array.isArray(rep.by_subject)) {
            while (stripEl.firstChild) stripEl.removeChild(stripEl.firstChild);
            rep.by_subject.forEach(function(row) {
                var pill = document.createElement('span');
                pill.className = 'cnm-pr-subj-pill';
                pill.textContent = (row.subject || '') + ': PDF ' + (row.study_pdfs_on_disk || 0) + '/' + (row.pilot_chapters || 0)
                    + ' Â· HD ' + (row.real_hd_videos || 0) + '/' + (row.pilot_chapters || 0);
                stripEl.appendChild(pill);
            });
        }
    }

    function fetchPilotReadinessAudit(silent) {
        if (prRefreshBtn) {
            prRefreshBtn.disabled = true;
            prRefreshBtn.textContent = 'Auditing...';
        }
        fetch('/wp-json/cnm-dashboard/v1/courses/admin/pilot-readiness', {
            method: 'GET',
            headers: restHeaders
        })
        .then(function(r) { return r.json(); })
        .then(function(d) {
            if (prRefreshBtn) {
                prRefreshBtn.disabled = false;
                prRefreshBtn.textContent = 'Refresh Audit';
            }
            if (d && d.success) {
                updatePilotReadinessUi(d);
                if (!silent) notifyBulk('Pilot 35-chapter readiness audit refreshed.', 'success');
            } else if (!silent) {
                notifyBulk((d && d.message) || 'Failed to refresh pilot readiness.', 'error');
            }
        })
        .catch(function(err) {
            if (prRefreshBtn) {
                prRefreshBtn.disabled = false;
                prRefreshBtn.textContent = 'Refresh Audit';
            }
            if (!silent) notifyBulk('Readiness audit error: ' + err.message, 'error');
        });
    }

    if (prRefreshBtn) {
        prRefreshBtn.addEventListener('click', function() { fetchPilotReadinessAudit(false); });
    }

    if (prProvisionBtn) {
        prProvisionBtn.addEventListener('click', function() {
            var promptMsg = 'Generate and sync real downloadable Theory & Formula PDFs, structured Formula Cards, and Concept Handbook Sections across all 35 High-Yield pilot chapters? This is idempotent and will never overwrite or fabricate HD video lectures.';
            var runProvision = function() {
                prProvisionBtn.disabled = true;
                prProvisionBtn.textContent = 'Provisioning 35 Study Packs...';
                fetch('/wp-json/cnm-dashboard/v1/courses/admin/provision-pilot-study-packs', {
                    method: 'POST',
                    headers: restHeaders,
                    body: JSON.stringify({})
                })
                .then(function(r) { return r.json(); })
                .then(function(d) {
                    prProvisionBtn.disabled = false;
                    prProvisionBtn.textContent = 'Provision 35 Pilot Study PDFs & Formulas';
                    if (d && d.success) {
                        if (d.readiness) updatePilotReadinessUi(d.readiness);
                        notifyBulk(d.message || 'Provisioned 35 Pilot Study PDFs & Formulas.', 'success');
                    } else {
                        notifyBulk((d && (d.message || d.error)) || 'Failed to provision pilot study packs.', 'error');
                    }
                })
                .catch(function(err) {
                    prProvisionBtn.disabled = false;
                    prProvisionBtn.textContent = 'Provision 35 Pilot Study PDFs & Formulas';
                    notifyBulk('Provisioning error: ' + err.message, 'error');
                });
            };

            if (window.CNMUI && typeof window.CNMUI.confirm === 'function') {
                window.CNMUI.confirm(promptMsg, {
                    title: 'Provision 35 Pilot Study PDFs & Formulas',
                    confirmText: 'Provision Study Packs',
                    cancelText: 'Cancel'
                }).then(function(ok) { if (ok) runProvision(); });
            } else {
                runProvision();
            }
        });
    }

    if (prHlsBtn) {
        prHlsBtn.addEventListener('click', function() {
            var lessonId = prHlsSelect ? parseInt(prHlsSelect.value, 10) : 0;
            if (!lessonId || lessonId <= 0) {
                notifyBulk('Please select a pilot chapter first.', 'error');
                return;
            }
            prHlsBtn.disabled = true;
            prHlsBtn.textContent = 'Requesting Upload URL...';
            fetch('/wp-json/cnm-dashboard/v1/courses/admin/media/presigned-upload', {
                method: 'POST',
                headers: restHeaders,
                body: JSON.stringify({
                    lesson_id: lessonId,
                    filename: 'pilot-lesson-' + lessonId + '.mp4',
                    content_type: 'video/mp4'
                })
            })
            .then(function(r) { return r.json(); })
            .then(function(d) {
                prHlsBtn.disabled = false;
                prHlsBtn.textContent = 'Direct Cloud HLS Upload';
                if (d && d.success && d.target) {
                    var target = d.target;
                    var driverLabel = (d.status && d.status.label) || target.provider || 'Cloud HLS';
                    var summary = 'Lesson #' + lessonId + ' Â· Driver: ' + driverLabel
                        + ' Â· Mode: ' + (target.mode || (target.direct_upload_url ? 'direct_upload' : 'fallback'))
                        + (target.upload_url ? (' Â· Endpoint: ' + target.upload_url) : '')
                        + (target.note ? (' â€” ' + target.note) : '');
                    if (prHlsStatusBox) {
                        prHlsStatusBox.textContent = summary;
                        prHlsStatusBox.style.display = 'block';
                    }
                    notifyBulk('Cloud HLS upload target prepared for Lesson #' + lessonId + '.', 'success');
                } else {
                    var errText = (d && (d.message || d.error)) || 'Could not create Cloud HLS upload target.';
                    if (prHlsStatusBox) {
                        prHlsStatusBox.textContent = errText;
                        prHlsStatusBox.style.display = 'block';
                    }
                    notifyBulk(errText, 'error');
                }
            })
            .catch(function(err) {
                prHlsBtn.disabled = false;
                prHlsBtn.textContent = 'Direct Cloud HLS Upload';
                notifyBulk('Cloud HLS request error: ' + err.message, 'error');
            });
        });
    }
});
