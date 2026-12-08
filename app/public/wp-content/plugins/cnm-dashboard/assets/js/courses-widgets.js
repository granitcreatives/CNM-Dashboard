/**
 * CNM RECONNECT Concept Library & Revisit List Controllers
 */
function cnmRefocusWidgetReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

/* --- Source: courses/library.php --- */
(function () {
cnmRefocusWidgetReady(function () {
var rootEl = document.getElementById('cnm-concept-library-root');
if (!rootEl) return;

var studentId = parseInt(rootEl.getAttribute('data-student-id') || '0', 10);
var restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';
var apiBase = '/wp-json/cnm-dashboard/v1';

var formEl = document.getElementById('cnm-library-filter-form');
var searchInput = document.getElementById('cnm-library-search-input');
var btnSearch = document.getElementById('cnm-btn-library-search');
var btnClearSearch = document.getElementById('cnm-btn-library-clear-search');
var subjectSelect = document.getElementById('cnm-library-subject-filter');
var chapterSelect = document.getElementById('cnm-library-chapter-filter');
var typeInput = document.getElementById('cnm-library-type-input');
var typePills = Array.prototype.slice.call(document.querySelectorAll('.cnm-library-type-pill'));
var btnResetFiltersBar = document.getElementById('cnm-btn-library-reset-filters-bar');

var loadingStateEl = document.getElementById('cnm-library-loading-state');
var errorStateEl = document.getElementById('cnm-library-error-state');
var btnRetryQuery = document.getElementById('cnm-btn-library-retry-query');
var emptyStateEl = document.getElementById('cnm-library-empty-state');
var emptyHeadingEl = document.getElementById('cnm-library-empty-heading');
var emptyDescEl = document.getElementById('cnm-library-empty-desc');
var btnEditSearch = document.getElementById('cnm-btn-library-edit-search');
var btnClearFilters = document.getElementById('cnm-btn-library-clear-filters');
var resultsGridEl = document.getElementById('cnm-library-results-grid');
var resultsSummaryEl = document.getElementById('cnm-library-results-summary-text');
var unavailableSectionEl = document.getElementById('cnm-library-unavailable-section');
var unavailableListEl = document.getElementById('cnm-library-unavailable-list');
var unavailableCountEl = document.getElementById('cnm-library-unavailable-count');
var restoredBannerEl = document.getElementById('cnm-library-restored-banner');
var btnDismissRestored = document.getElementById('cnm-btn-dismiss-restored-banner');

var RETURN_STORAGE_KEY = 'cnm-library-return-state:' + studentId;

// Authoritative query sequence counter so delayed older responses never overwrite newer queries
var libraryQuerySeq = 0;

// Monotonic causal epoch for bookmark confirmations so older Library query snapshots
// cannot overwrite newer confirmed bookmark outcomes, while subsequent fresh queries can.
var bookmarkConfirmationEpoch = 0;
var confirmedBookmarkOutcomes = {};
var inFlightBookmarkOps = {};

// Persistent pending bookmark action store scoped to (student_id, lesson_id, reference_type, source_id)
var pendingBookmarkActions = {};

function getBookmarkPendingStorageKey(lessonId, refType, sourceId) {
    return 'cnm-lib-bm-pending:u' + String(studentId)
        + ':' + String(parseInt(lessonId || 0, 10))
        + ':' + String(refType || '').toLowerCase()
        + ':' + String(sourceId || '').toLowerCase();
}

function recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, isSaved, bookmarkId) {
    var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
    var confirmedEpoch = ++bookmarkConfirmationEpoch;
    var cleanSaved = Boolean(isSaved);
    var cleanBmId = cleanSaved ? parseInt(bookmarkId || 0, 10) : 0;
    confirmedBookmarkOutcomes[storageKey] = {
        lesson_id: parseInt(lessonId || 0, 10),
        reference_type: String(refType || '').toLowerCase(),
        source_id: String(sourceId || '').toLowerCase(),
        is_saved: cleanSaved,
        bookmark_id: cleanBmId,
        bookmark_status: cleanSaved ? 'saved' : 'unsaved',
        confirmed_at_epoch: confirmedEpoch
    };
    return confirmedBookmarkOutcomes[storageKey];
}

function resolveResourceForLibraryRender(res, queryStartedAtBookmarkEpoch) {
    if (!res || typeof res !== 'object') return res;
    var lessonId = parseInt(res.lesson_id || 0, 10);
    var refType = String(res.reference_type || 'concept_visual').toLowerCase();
    var sourceId = String(res.source_id || '').toLowerCase();
    var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);

    if (inFlightBookmarkOps[storageKey] || readPendingBookmarkAction(lessonId, refType, sourceId)) {
        return res;
    }

    var confirmed = confirmedBookmarkOutcomes[storageKey];
    if (!confirmed) {
        return res;
    }

    if (typeof queryStartedAtBookmarkEpoch === 'number' && queryStartedAtBookmarkEpoch < confirmed.confirmed_at_epoch) {
        var copy = {};
        for (var k in res) {
            if (Object.prototype.hasOwnProperty.call(res, k)) {
                copy[k] = res[k];
            }
        }
        copy.is_saved = confirmed.is_saved;
        copy.bookmark_id = confirmed.bookmark_id;
        copy.bookmark_status = confirmed.bookmark_status;
        return copy;
    }

    if (typeof queryStartedAtBookmarkEpoch === 'number' && queryStartedAtBookmarkEpoch >= confirmed.confirmed_at_epoch) {
        var resStatus = String(res.bookmark_status || '');
        if (resStatus !== 'unknown' && res.is_saved !== null) {
            delete confirmedBookmarkOutcomes[storageKey];
        }
    }

    return res;
}

function readPendingBookmarkAction(lessonId, refType, sourceId) {
    var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
    if (pendingBookmarkActions[storageKey]) {
        return pendingBookmarkActions[storageKey];
    }
    var raw = null;
    try {
        raw = localStorage.getItem(storageKey);
    } catch (e) {}
    if (!raw) {
        try {
            raw = sessionStorage.getItem(storageKey);
        } catch (e2) {}
    }
    if (!raw) return null;
    try {
        var parsed = JSON.parse(raw);
        if (parsed && parseInt(parsed.student_id || 0, 10) === studentId) {
            pendingBookmarkActions[storageKey] = parsed;
            return parsed;
        }
    } catch (err) {}
    return null;
}

function writePendingBookmarkAction(record) {
    if (!record) return;
    var storageKey = getBookmarkPendingStorageKey(record.lesson_id, record.reference_type, record.source_id);
    pendingBookmarkActions[storageKey] = record;
    var jsonStr = JSON.stringify(record);
    try {
        localStorage.setItem(storageKey, jsonStr);
    } catch (e) {}
    try {
        sessionStorage.setItem(storageKey, jsonStr);
    } catch (e2) {}
}

function clearPendingBookmarkAction(lessonId, refType, sourceId) {
    var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
    delete pendingBookmarkActions[storageKey];
    try {
        localStorage.removeItem(storageKey);
    } catch (e) {}
    try {
        sessionStorage.removeItem(storageKey);
    } catch (e2) {}
}

function escapeHtml(str) {
    return String(str == null ? '' : str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function getCurrentFilters() {
    var qVal = searchInput ? searchInput.value.trim() : '';
    var subjVal = subjectSelect ? (subjectSelect.value || 'all') : 'all';
    var chapVal = chapterSelect ? (chapterSelect.value || 'all') : 'all';
    var typeVal = typeInput ? (typeInput.value || 'all') : 'all';
    return {
        q: qVal,
        subject: subjVal,
        chapter: chapVal,
        type: typeVal
    };
}

function syncUrlQueryState(filters, itemKeyOpt) {
    try {
        var url = new URL(window.location.href);
        url.searchParams.delete('view');
        if (filters.q) {
            url.searchParams.set('q', filters.q);
        } else {
            url.searchParams.delete('q');
        }
        if (filters.subject && filters.subject !== 'all') {
            url.searchParams.set('subject', filters.subject);
        } else {
            url.searchParams.delete('subject');
        }
        if (filters.chapter && filters.chapter !== 'all') {
            url.searchParams.set('chapter', filters.chapter);
        } else {
            url.searchParams.delete('chapter');
        }
        if (filters.type && filters.type !== 'all') {
            url.searchParams.set('type', filters.type);
        } else {
            url.searchParams.delete('type');
        }
        if (itemKeyOpt) {
            url.searchParams.set('item', itemKeyOpt);
        } else {
            url.searchParams.delete('item');
        }
        window.history.replaceState({}, '', url.toString());
    } catch (e) {}
}

function buildLessonOpenUrl(res, filters) {
    var lessonId = parseInt(res.lesson_id || 0, 10);
    var url = new URL(window.location.origin + '/dashboard/courses/lesson/' + lessonId);
    url.searchParams.set('tab', res.open_tab || 'visuals');
    if (res.open_param_key && res.open_param_val) {
        url.searchParams.set(res.open_param_key, res.open_param_val);
    }
    url.searchParams.set('return_to', 'library');
    if (filters.q) url.searchParams.set('lib_q', filters.q);
    if (filters.subject && filters.subject !== 'all') url.searchParams.set('lib_subject', filters.subject);
    if (filters.chapter && filters.chapter !== 'all') url.searchParams.set('lib_chapter', filters.chapter);
    if (filters.type && filters.type !== 'all') url.searchParams.set('lib_type', filters.type);
    if (res.item_key) url.searchParams.set('lib_item', res.item_key);
    return url.toString();
}

function refreshAllOpenLinks() {
    var filters = getCurrentFilters();
    var cards = document.querySelectorAll('.cnm-library-resource-card');
    cards.forEach(function(card) {
        var openLink = card.querySelector('.cnm-library-open-link');
        if (!openLink) return;
        var resObj = {
            lesson_id: card.getAttribute('data-lesson-id'),
            open_tab: card.getAttribute('data-open-tab'),
            open_param_key: card.getAttribute('data-open-param-key'),
            open_param_val: card.getAttribute('data-open-param-val'),
            item_key: card.getAttribute('data-item-key')
        };
        openLink.setAttribute('href', buildLessonOpenUrl(resObj, filters));
    });
}

function renderResourceCardHtml(res, filters, restoredKey) {
    var itemKey = String(res.item_key || '');
    var resType = String(res.type || 'visual');
    var resTypeLabel = String(res.type_label || 'Concept Visual');
    var refType = String(res.reference_type || 'concept_visual');
    var sourceId = String(res.source_id || '');
    var sourceTitle = String(res.source_title || res.title || '');
    var resTitle = String(res.title || '');
    var resSummary = String(res.summary || '');
    var lessonId = parseInt(res.lesson_id || 0, 10);
    var lessonTitle = String(res.lesson_title || '');
    var subjName = String(res.subject_name || 'Physics');
    var subjKey = String(res.subject_key || 'physics');
    var chapTitle = String(res.chapter_title || '');
    var chapKey = String(res.chapter_key || '');
    var openTab = String(res.open_tab || 'visuals');
    var openParamKey = String(res.open_param_key || '');
    var openParamVal = String(res.open_param_val || '');
    var openUrl = buildLessonOpenUrl(res, filters);
    var bmStatus = String(res.bookmark_status || (res.is_saved === null ? 'unknown' : (res.is_saved ? 'saved' : 'unsaved')));
    var isUnknown = (bmStatus === 'unknown' || res.is_saved === null);
    var isSaved = (!isUnknown && Boolean(res.is_saved));
    var bookmarkId = parseInt(res.bookmark_id || 0, 10);
    var isRestored = (restoredKey && restoredKey === itemKey);

    var typeBadgeStyle = 'color: #38bdf8; border-color: rgba(56, 189, 248, 0.4); background: rgba(56, 189, 248, 0.1);';
    if (resType === 'formula_chart') {
        typeBadgeStyle = 'color: #F2B84B; border-color: rgba(242, 184, 75, 0.45); background: rgba(242, 184, 75, 0.12);';
    } else if (resType === 'handbook') {
        typeBadgeStyle = 'color: #34d399; border-color: rgba(52, 211, 153, 0.45); background: rgba(52, 211, 153, 0.12);';
    }

    var previewInner = '';
    function splitFormulaExprJs(expr, fallbackName) {
        var trimmed = String(expr || '').trim();
        var m = trimmed.match(/^([^=≈≡∝→]+?)\s*([=≈≡∝→])\s*(.+)$/);
        if (m) {
            return { lhs: m[1].trim() + ' ' + m[2] + ' ', rhs: m[3].trim() };
        }
        var fName = String(fallbackName || '').trim();
        return { lhs: fName ? (fName + ': ') : '', rhs: trimmed };
    }

    if (resType === 'visual') {
        previewInner =
            '<div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-mb-2">' +
                '<span class="mini cnm-u-text-info cnm-u-font-bold cnm-fs-sm">' + escapeHtml(res.badge_label || 'Concept Diagram') + '</span>' +
                '<span class="mini cnm-text-muted cnm-fs-sm">Interactive SVG Zoom &amp; Pan</span>' +
            '</div>' +
            (resSummary ? (
                '<div class="cnm-rcx-recall-item" data-recall-key="' + escapeHtml(itemKey + '::sum') + '">' +
                    '<p class="mini cnm-rcx-occludable-rhs is-prose cnm-u-m-0">' + escapeHtml(resSummary) + '</p>' +
                    '<button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Formula / Takeaway</button>' +
                    '<div class="cnm-rcx-verdict-actions">' +
                        '<button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>' +
                        '<button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>' +
                    '</div>' +
                '</div>'
            ) : '');
    } else if (resType === 'formula_chart') {
        var pFormulas = Array.isArray(res.formulas_preview) ? res.formulas_preview : [];
        var fCount = parseInt(res.formula_count || pFormulas.length, 10);
        var fRows = '';
        pFormulas.forEach(function(pf, pfIdx) {
            var sp = splitFormulaExprJs(pf.expression || '', pf.name || '');
            fRows +=
                '<div class="cnm-rcx-recall-item" data-recall-key="' + escapeHtml(itemKey + '::f' + pfIdx) + '">' +
                    '<div class="cnm-rcx-recall-expr-line">' +
                        '<code class="cnm-fs-md">' +
                            (sp.lhs ? '<span class="cnm-rcx-formula-lhs">' + escapeHtml(sp.lhs) + '</span>' : '') +
                            '<span class="cnm-rcx-occludable-rhs">' + escapeHtml(sp.rhs) + '</span>' +
                        '</code>' +
                        (pf.units ? '<span class="mini cnm-text-muted cnm-fs-xs">SI: ' + escapeHtml(pf.units) + '</span>' : '') +
                    '</div>' +
                    '<button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Formula</button>' +
                    '<div class="cnm-rcx-verdict-actions">' +
                        '<button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>' +
                        '<button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>' +
                    '</div>' +
                '</div>';
        });
        previewInner =
            '<div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-u-mb-2">' +
                '<span class="mini cnm-u-text-gold cnm-u-font-bold cnm-fs-sm">' + fCount + ' ' + (fCount === 1 ? 'Formula Relation' : 'Formula Relations') + '</span>' +
            '</div>' +
            (fRows ? '<div class="cnm-u-flex cnm-u-flex-col cnm-gap-2 cnm-mb-2">' + fRows + '</div>' : '') +
            (resSummary ? '<p class="mini cnm-u-m-0 cnm-text-secondary cnm-fs-sm cnm-u-leading-14">' + escapeHtml(resSummary) + '</p>' : '');
    } else {
        previewInner =
            '<div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-gap-2 cnm-mb-2 cnm-u-flex-wrap">' +
                '<span class="mini cnm-u-text-success cnm-u-font-bold cnm-fs-sm">' + escapeHtml(res.badge_label || 'Handbook Section') + '</span>' +
                (res.has_pdf ? '<span class="mini cnm-u-text-gold cnm-fs-sm">PDF available</span>' : '') +
            '</div>' +
            (resSummary ? (
                '<div class="cnm-rcx-recall-item" data-recall-key="' + escapeHtml(itemKey + '::sum') + '">' +
                    '<p class="mini cnm-rcx-occludable-rhs is-prose cnm-u-m-0">' + escapeHtml(resSummary) + '</p>' +
                    '<button type="button" class="cnm-rcx-reveal-pill">✨ Tap to Reveal Derivation</button>' +
                    '<div class="cnm-rcx-verdict-actions">' +
                        '<button type="button" class="cnm-rcx-btn-got-it" data-verdict="got_it">Got It ✓</button>' +
                        '<button type="button" class="cnm-rcx-btn-review-again" data-verdict="review_again">Review Again ↻</button>' +
                    '</div>' +
                '</div>'
            ) : '');
    }

    var btnLabel = isUnknown ? 'Status unknown' : (isSaved ? '✓ Saved' : 'Save reference');
    var dataIsSavedAttr = isUnknown ? 'unknown' : (isSaved ? '1' : '0');

    return (
        '<article id="lib-card-' + escapeHtml(itemKey) + '" ' +
            'class="cnm-library-resource-card' + (isRestored ? ' is-restored-target' : '') + '" ' +
            'data-item-key="' + escapeHtml(itemKey) + '" ' +
            'data-resource-type="' + escapeHtml(resType) + '" ' +
            'data-reference-type="' + escapeHtml(refType) + '" ' +
            'data-source-id="' + escapeHtml(sourceId) + '" ' +
            'data-source-title="' + escapeHtml(sourceTitle) + '" ' +
            'data-resource-title="' + escapeHtml(resTitle) + '" ' +
            'data-lesson-id="' + lessonId + '" ' +
            'data-lesson-title="' + escapeHtml(lessonTitle) + '" ' +
            'data-subject-key="' + escapeHtml(subjKey) + '" ' +
            'data-subject-name="' + escapeHtml(subjName) + '" ' +
            'data-chapter-key="' + escapeHtml(chapKey) + '" ' +
            'data-chapter-title="' + escapeHtml(chapTitle) + '" ' +
            'data-open-tab="' + escapeHtml(openTab) + '" ' +
            'data-open-param-key="' + escapeHtml(openParamKey) + '" ' +
            'data-open-param-val="' + escapeHtml(openParamVal) + '" ' +
            'data-bookmark-status="' + escapeHtml(bmStatus) + '" ' +
            'data-is-saved="' + dataIsSavedAttr + '" ' +
            'data-bookmark-id="' + bookmarkId + '">' +
            '<div>' +
                '<div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-mb-2">' +
                    '<span class="tag cnm-library-type-badge" style="' + typeBadgeStyle + ' font-weight: 700; font-size: 12px;">' + escapeHtml(resTypeLabel) + '</span>' +
                    '<span class="mini cnm-text-muted cnm-fs-sm cnm-u-font-semi">' + escapeHtml(subjName + ' · ' + chapTitle) + '</span>' +
                '</div>' +
                '<h2 class="cnm-library-card-title cnm-mb-1 cnm-fs-lg cnm-u-font-bold cnm-u-color-primary cnm-leading-snug" data-no-i18n="1">' + escapeHtml(resTitle) + '</h2>' +
                '<div class="mini cnm-u-text-gold cnm-fs-sm cnm-mb-2 cnm-u-font-semi" data-no-i18n="1">Lesson: ' + escapeHtml(lessonTitle) + '</div>' +
                '<div class="cnm-library-card-preview" data-no-i18n="1">' + previewInner + '</div>' +
            '</div>' +
            '<div>' +
                '<div class="cnm-library-card-actions">' +
                    '<a href="' + escapeHtml(openUrl) + '" class="btn primary cnm-library-open-link" data-item-key="' + escapeHtml(itemKey) + '" aria-label="Open ' + escapeHtml(resTitle) + ' in lesson">Open in lesson &rarr;</a>' +
                    '<button type="button" class="btn cnm-library-bookmark-btn' + (isSaved ? ' is-saved' : '') + '" ' +
                        'data-item-key="' + escapeHtml(itemKey) + '" ' +
                        'data-lesson-id="' + lessonId + '" ' +
                        'data-reference-type="' + escapeHtml(refType) + '" ' +
                        'data-source-id="' + escapeHtml(sourceId) + '" ' +
                        'data-source-title="' + escapeHtml(sourceTitle) + '" ' +
                        'data-resource-title="' + escapeHtml(resTitle) + '" ' +
                        'data-bookmark-status="' + escapeHtml(bmStatus) + '" ' +
                        'data-is-saved="' + dataIsSavedAttr + '" ' +
                        'data-bookmark-id="' + bookmarkId + '" ' +
                        'aria-pressed="' + (isSaved ? 'true' : 'false') + '">' +
                        btnLabel +
                    '</button>' +
                '</div>' +
                '<div class="cnm-library-card-recovery" role="alert" style="display: ' + (isUnknown ? 'block' : 'none') + '; margin-top: 10px; background: rgba(242, 184, 75, 0.1); border: 1px solid rgba(242, 184, 75, 0.45); border-radius: 8px; padding: 10px 12px;">' +
                    '<div class="cnm-library-recovery-msg mini cnm-u-color-primary cnm-fs-sm cnm-u-mb-2">' + (isUnknown ? 'Saved status could not be verified. Reconcile status to check.' : '') + '</div>' +
                    '<div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">' +
                        '<button type="button" class="btn primary cnm-btn-library-retry-bookmark" style="min-height: 38px; padding: 6px 12px; font-size: 12.5px; font-weight: 700; display: ' + (isUnknown ? 'none' : 'inline-flex') + ';">Retry</button>' +
                        '<button type="button" class="btn cnm-btn-library-reconcile-bookmark cnm-min-h-touch cnm-pad-btn-sm cnm-fs-sm">Reconcile status</button>' +
                    '</div>' +
                '</div>' +
            '</div>' +
        '</article>'
    );
}

function updateChapterSelectOptions(chapters, selectedChapter) {
    if (!chapterSelect || !Array.isArray(chapters)) return;
    var html = '<option value="all">All Chapters</option>';
    var foundSelected = (selectedChapter === 'all');
    chapters.forEach(function(chap) {
        var cKey = String(chap.key || '').toLowerCase();
        var cTitle = String(chap.title || '');
        var cSubjKey = String(chap.subject_key || '').toLowerCase();
        var cCount = parseInt(chap.count || 0, 10);
        var isSel = (cKey === selectedChapter);
        if (isSel) foundSelected = true;
        html += '<option value="' + escapeHtml(cKey) + '" data-subject-key="' + escapeHtml(cSubjKey) + '"' + (isSel ? ' selected' : '') + '>' +
            escapeHtml(cTitle + ' (' + cCount + ')') +
        '</option>';
    });
    chapterSelect.innerHTML = html;
    if (!foundSelected) {
        chapterSelect.value = 'all';
    }
}

function applyLibraryPayloadToDom(library, queryStartedAtBookmarkEpoch) {
    var filters = library.active_filters || getCurrentFilters();
    var activeSubj = String(filters.subject || 'all').toLowerCase();
    var activeChap = String(filters.chapter || 'all').toLowerCase();
    var activeType = String(filters.type || 'all').toLowerCase();
    var activeQ = String(filters.q || '').trim();

    var hasFilters = (activeSubj !== 'all' || activeChap !== 'all' || activeType !== 'all');
    var hasQ = (activeQ !== '');

    rootEl.setAttribute('data-library-status', 'ok');
    rootEl.setAttribute('data-active-subject', activeSubj);
    rootEl.setAttribute('data-active-chapter', activeChap);
    rootEl.setAttribute('data-active-type', activeType);
    rootEl.setAttribute('data-active-query', activeQ);

    if (searchInput && searchInput.value !== activeQ) {
        searchInput.value = activeQ;
    }
    if (subjectSelect && subjectSelect.value !== activeSubj) {
        subjectSelect.value = activeSubj;
    }
    if (typeInput && typeInput.value !== activeType) {
        typeInput.value = activeType;
    }

    var totalPub = parseInt(library.total_published || 0, 10);
    var filtCount = parseInt(library.filtered_count || 0, 10);
    rootEl.setAttribute('data-total-published', String(totalPub));
    rootEl.setAttribute('data-filtered-count', String(filtCount));
    rootEl.setAttribute('data-bookmarks-status', String(library.bookmarks_status || 'ok'));

    var pubPillEl = document.getElementById('cnm-library-published-summary-pill');
    if (pubPillEl) {
        pubPillEl.textContent = String(totalPub) + ' published ' + (totalPub === 1 ? 'resource' : 'resources');
    }

    // Update chapter dropdown options scoped to active subject
    if (Array.isArray(library.chapters)) {
        updateChapterSelectOptions(library.chapters, activeChap);
    }
    if (chapterSelect && chapterSelect.value !== activeChap) {
        chapterSelect.value = activeChap;
    }

    syncUrlQueryState({
        q: activeQ,
        subject: activeSubj,
        chapter: activeChap,
        type: activeType
    }, '');

    // Update type pill counts and active state
    var tCounts = library.type_counts || {};
    var countAllEl = document.getElementById('cnm-library-count-all');
    var countVisEl = document.getElementById('cnm-library-count-visual');
    var countFormEl = document.getElementById('cnm-library-count-formula');
    var countHbEl = document.getElementById('cnm-library-count-handbook');
    if (countAllEl && tCounts.all != null) countAllEl.textContent = String(tCounts.all);
    if (countVisEl && tCounts.visual != null) countVisEl.textContent = String(tCounts.visual);
    if (countFormEl && tCounts.formula_chart != null) countFormEl.textContent = String(tCounts.formula_chart);
    if (countHbEl && tCounts.handbook != null) countHbEl.textContent = String(tCounts.handbook);

    typePills.forEach(function(pill) {
        var pType = pill.getAttribute('data-type') || 'all';
        var isMatch = (pType === activeType);
        pill.classList.toggle('active', isMatch);
        pill.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
    });

    if (btnClearSearch) {
        btnClearSearch.style.display = hasQ ? 'inline-flex' : 'none';
    }
    if (btnResetFiltersBar) {
        btnResetFiltersBar.style.display = hasFilters ? 'inline-flex' : 'none';
    }

    if (resultsSummaryEl) {
        var summaryHtml = 'Showing <strong id="cnm-library-visible-count" class="cnm-u-color-primary">' + filtCount + '</strong> of <strong id="cnm-library-total-count" class="cnm-u-color-primary">' + totalPub + '</strong> published resources';
        if (hasQ) {
            summaryHtml += ' matching <strong class="cnm-u-text-gold">"' + escapeHtml(activeQ) + '"</strong>';
        }
        resultsSummaryEl.innerHTML = summaryHtml;
    }

    if (loadingStateEl) loadingStateEl.style.display = 'none';
    if (errorStateEl) errorStateEl.style.display = 'none';

    var resources = Array.isArray(library.resources) ? library.resources : [];
    var restoredKey = rootEl.getAttribute('data-restored-item') || '';

    if (resources.length === 0) {
        if (resultsGridEl) {
            resultsGridEl.innerHTML = '';
            resultsGridEl.style.display = 'none';
        }
        if (emptyStateEl) {
            emptyStateEl.style.display = 'block';
            if (emptyHeadingEl) {
                if (totalPub === 0 && !hasQ && !hasFilters) {
                    emptyHeadingEl.textContent = 'No Concept Library resources are published for your entitled chapters yet.';
                } else if (hasQ) {
                    emptyHeadingEl.innerHTML = 'No Concept Library resources match "<span id="cnm-library-empty-query-text" class="cnm-u-text-gold">' + escapeHtml(activeQ) + '</span>".';
                } else {
                    emptyHeadingEl.textContent = 'No Concept Library resources match your selected filters.';
                }
            }
            if (emptyDescEl) {
                if (hasQ && !hasFilters) {
                    emptyDescEl.textContent = 'Your search term is kept in the search box above so you can edit or refine it directly.';
                } else if (hasQ && hasFilters) {
                    emptyDescEl.textContent = 'Try editing your search term or clearing the active Subject, Chapter, or Resource Type filters.';
                } else {
                    emptyDescEl.textContent = 'Try clearing your Subject, Chapter, or Resource Type filters to view all published references.';
                }
            }
            if (btnEditSearch) {
                btnEditSearch.style.display = (hasQ || !hasFilters) ? 'inline-flex' : 'none';
                btnEditSearch.classList.toggle('primary', !hasFilters);
            }
            if (btnClearFilters) {
                btnClearFilters.style.display = hasFilters ? 'inline-flex' : 'none';
                btnClearFilters.classList.toggle('primary', hasFilters);
            }
        }
    } else {
        if (emptyStateEl) emptyStateEl.style.display = 'none';
        if (resultsGridEl) {
            var cardsHtml = '';
            resources.forEach(function(res) {
                var resolvedRes = resolveResourceForLibraryRender(res, queryStartedAtBookmarkEpoch);
                cardsHtml += renderResourceCardHtml(resolvedRes, filters, restoredKey);
            });
            resultsGridEl.innerHTML = cardsHtml;
            resultsGridEl.style.display = 'grid';
            if (typeof window.cnmRenderMath === 'function') {
                window.cnmRenderMath(resultsGridEl);
            }
            restoreAllPendingCardRecoveries();
            if (typeof syncLibraryOcclusionDom === 'function') {
                syncLibraryOcclusionDom();
            }
        }
    }

    // Unavailable resources section
    var unavList = Array.isArray(library.unavailable_resources) ? library.unavailable_resources : [];
    if (unavailableSectionEl) {
        if (unavList.length > 0) {
            unavailableSectionEl.style.display = 'block';
            if (unavailableCountEl) unavailableCountEl.textContent = String(unavList.length);
            if (unavailableListEl) {
                var uHtml = '';
                unavList.forEach(function(u) {
                    var uLessonUrl = window.location.origin + '/dashboard/courses/lesson/' + parseInt(u.lesson_id || 0, 10) + '?tab=' + encodeURIComponent(u.open_tab || 'visuals') + '&return_to=library';
                    uHtml +=
                        '<div class="cnm-library-card-unavailable cnm-bg-page cnm-border cnm-radius-md cnm-pad-card-sm cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-gap-3 cnm-u-flex-wrap" data-item-key="' + escapeHtml(u.item_key || '') + '" data-resource-state="unavailable">' +
                            '<div class="cnm-min-w-0 cnm-flex-min-md">' +
                                '<div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap cnm-u-mb-1">' +
                                    '<span class="tag cnm-u-text-gold cnm-bc-gold">Unavailable · ' + escapeHtml(u.type_label || 'Resource') + '</span>' +
                                    '<span class="mini cnm-text-muted cnm-fs-sm">' + escapeHtml((u.subject_name || '') + ' · ' + (u.chapter_title || '') + ' · ' + (u.lesson_title || '')) + '</span>' +
                                '</div>' +
                                '<strong class="cnm-u-block cnm-u-color-primary cnm-fs-base cnm-mb-1">' + escapeHtml(u.title || 'Unavailable Resource') + '</strong>' +
                                '<span class="mini cnm-text-secondary cnm-fs-sm">' + escapeHtml(u.reason || 'Resource file is currently unavailable.') + '</span>' +
                            '</div>' +
                            '<a href="' + escapeHtml(uLessonUrl) + '" class="btn cnm-min-h-touch cnm-fs-md">Open lesson workspace &rarr;</a>' +
                        '</div>';
                });
                unavailableListEl.innerHTML = uHtml;
            }
        } else {
            unavailableSectionEl.style.display = 'none';
        }
    }
}

function executeLibraryQuery() {
    var reqSeq = ++libraryQuerySeq;
    var queryStartedAtBookmarkEpoch = bookmarkConfirmationEpoch;
    var filters = getCurrentFilters();
    syncUrlQueryState(filters, '');

    if (loadingStateEl) loadingStateEl.style.display = 'block';
    if (errorStateEl) errorStateEl.style.display = 'none';
    if (emptyStateEl) emptyStateEl.style.display = 'none';
    if (resultsGridEl) resultsGridEl.style.display = 'none';

    var queryUrl = new URL(window.location.origin + apiBase + '/courses/library');
    if (filters.q) queryUrl.searchParams.set('q', filters.q);
    if (filters.subject && filters.subject !== 'all') queryUrl.searchParams.set('subject', filters.subject);
    if (filters.chapter && filters.chapter !== 'all') queryUrl.searchParams.set('chapter', filters.chapter);
    if (filters.type && filters.type !== 'all') queryUrl.searchParams.set('type', filters.type);

    return fetch(queryUrl.toString(), {
        method: 'GET',
        headers: {
            'Accept': 'application/json',
            'X-WP-Nonce': restNonce
        }
    })
    .then(function(res) {
        return res.json().then(function(body) {
            return { status: res.status, ok: res.ok, body: body };
        });
    })
    .then(function(result) {
        if (reqSeq !== libraryQuerySeq) {
            return;
        }
        if (!result.ok || !result.body || !result.body.success || !result.body.library) {
            throw new Error((result.body && result.body.message) ? result.body.message : 'Query failed');
        }
        applyLibraryPayloadToDom(result.body.library, queryStartedAtBookmarkEpoch);
    })
    .catch(function() {
        if (reqSeq !== libraryQuerySeq) {
            return;
        }
        if (loadingStateEl) loadingStateEl.style.display = 'none';
        if (emptyStateEl) emptyStateEl.style.display = 'none';
        if (resultsGridEl) resultsGridEl.style.display = 'none';
        if (errorStateEl) errorStateEl.style.display = 'block';
        rootEl.setAttribute('data-library-status', 'query_failure');
        if (resultsSummaryEl) {
            resultsSummaryEl.innerHTML = '<span class="cnm-u-text-error">Query failed — your search and filter selections are preserved above.</span>';
        }
    });
}
window.__cnmExecuteLibraryQuery = executeLibraryQuery;

if (formEl) {
    formEl.addEventListener('submit', function(e) {
        e.preventDefault();
        executeLibraryQuery();
    });
}

if (subjectSelect) {
    subjectSelect.addEventListener('change', function() {
        if (chapterSelect) chapterSelect.value = 'all';
        executeLibraryQuery();
    });
}

if (chapterSelect) {
    chapterSelect.addEventListener('change', function() {
        executeLibraryQuery();
    });
}

typePills.forEach(function(pill) {
    pill.addEventListener('click', function() {
        var nextType = pill.getAttribute('data-type') || 'all';
        if (typeInput) typeInput.value = nextType;
        typePills.forEach(function(p) {
            var match = (p.getAttribute('data-type') === nextType);
            p.classList.toggle('active', match);
            p.setAttribute('aria-pressed', match ? 'true' : 'false');
        });
        executeLibraryQuery();
    });
});

if (btnClearSearch) {
    btnClearSearch.addEventListener('click', function() {
        if (searchInput) {
            searchInput.value = '';
            searchInput.focus();
        }
        executeLibraryQuery();
    });
}

// "Edit search" focuses and selects the search input WITHOUT wiping the student's query
if (btnEditSearch) {
    btnEditSearch.addEventListener('click', function() {
        if (searchInput) {
            searchInput.focus();
            if (typeof searchInput.select === 'function') {
                searchInput.select();
            }
        }
    });
}

function clearOnlyFilters() {
    if (subjectSelect) subjectSelect.value = 'all';
    if (chapterSelect) chapterSelect.value = 'all';
    if (typeInput) typeInput.value = 'all';
    typePills.forEach(function(p) {
        var isAll = (p.getAttribute('data-type') === 'all');
        p.classList.toggle('active', isAll);
        p.setAttribute('aria-pressed', isAll ? 'true' : 'false');
    });
    executeLibraryQuery();
}

if (btnClearFilters) {
    btnClearFilters.addEventListener('click', clearOnlyFilters);
}
if (btnResetFiltersBar) {
    btnResetFiltersBar.addEventListener('click', clearOnlyFilters);
}

if (btnRetryQuery) {
    btnRetryQuery.addEventListener('click', function() {
        executeLibraryQuery();
    });
}

if (btnDismissRestored && restoredBannerEl) {
    btnDismissRestored.addEventListener('click', function() {
        restoredBannerEl.style.display = 'none';
    });
}

// Save return scroll position & item key before navigating to lesson player
rootEl.addEventListener('click', function(e) {
    var openLink = e.target.closest('.cnm-library-open-link');
    if (openLink) {
        var itemKey = openLink.getAttribute('data-item-key') || '';
        var filters = getCurrentFilters();
        var card = openLink.closest('.cnm-library-resource-card');
        if (card) {
            var updatedHref = buildLessonOpenUrl({
                lesson_id: card.getAttribute('data-lesson-id'),
                open_tab: card.getAttribute('data-open-tab'),
                open_param_key: card.getAttribute('data-open-param-key'),
                open_param_val: card.getAttribute('data-open-param-val'),
                item_key: itemKey
            }, filters);
            openLink.setAttribute('href', updatedHref);
        }
        try {
            sessionStorage.setItem(RETURN_STORAGE_KEY, JSON.stringify({
                q: filters.q,
                subject: filters.subject,
                chapter: filters.chapter,
                type: filters.type,
                item_key: itemKey,
                scroll_y: window.scrollY || window.pageYOffset || 0,
                saved_at: Date.now()
            }));
        } catch (err) {}
    }
});

// Restore list position on return from lesson player
function restoreReturnContextOnLoad() {
    var restoredKey = rootEl.getAttribute('data-restored-item') || '';
    var storedState = null;
    try {
        var raw = sessionStorage.getItem(RETURN_STORAGE_KEY);
        if (raw) storedState = JSON.parse(raw);
    } catch (e) {}

    if (restoredKey) {
        var targetCard = document.getElementById('lib-card-' + restoredKey);
        if (targetCard) {
            targetCard.classList.add('is-restored-target');
            if (typeof targetCard.scrollIntoView === 'function') {
                targetCard.scrollIntoView({ behavior: 'auto', block: 'center' });
            }
        } else if (storedState && typeof storedState.scroll_y === 'number') {
            window.scrollTo(0, storedState.scroll_y);
        }
    }
}
restoreReturnContextOnLoad();

// ------------------------------------------------------------------
// Canonical Bookmark Save / Remove & Interrupted-Response Recovery
// ------------------------------------------------------------------
function findCardByResourceIdentity(lessonId, refType, sourceId) {
    var targetLessonId = parseInt(lessonId || 0, 10);
    var targetRefType = String(refType || '').toLowerCase();
    var targetSourceId = String(sourceId || '').toLowerCase();
    var cards = document.querySelectorAll('.cnm-library-resource-card');
    for (var i = 0; i < cards.length; i++) {
        var c = cards[i];
        var cLessonId = parseInt(c.getAttribute('data-lesson-id') || '0', 10);
        var cRefType = String(c.getAttribute('data-reference-type') || '').toLowerCase();
        var cSourceId = String(c.getAttribute('data-source-id') || '').toLowerCase();
        if (cLessonId === targetLessonId && cRefType === targetRefType && cSourceId === targetSourceId) {
            return c;
        }
    }
    return null;
}

function setCardRecoveryButtonsDisabled(card, isDisabled, reconcileText) {
    if (!card) return;
    var recoveryBox = card.querySelector('.cnm-library-card-recovery');
    if (!recoveryBox) return;
    var retryBtn = recoveryBox.querySelector('.cnm-btn-library-retry-bookmark');
    var reconcileBtn = recoveryBox.querySelector('.cnm-btn-library-reconcile-bookmark');
    if (retryBtn) {
        retryBtn.disabled = Boolean(isDisabled);
    }
    if (reconcileBtn) {
        reconcileBtn.disabled = Boolean(isDisabled);
        if (reconcileText) {
            reconcileBtn.textContent = reconcileText;
        }
    }
}

function applyCardBookmarkConfirmedState(card, isSaved, bookmarkId) {
    if (!card) return;
    var cleanBmId = isSaved ? parseInt(bookmarkId || 0, 10) : 0;
    card.removeAttribute('data-pending-op');
    card.setAttribute('data-bookmark-status', isSaved ? 'saved' : 'unsaved');
    card.setAttribute('data-is-saved', isSaved ? '1' : '0');
    card.setAttribute('data-bookmark-id', String(cleanBmId));

    var btn = card.querySelector('.cnm-library-bookmark-btn');
    if (btn) {
        btn.disabled = false;
        btn.setAttribute('data-bookmark-status', isSaved ? 'saved' : 'unsaved');
        btn.setAttribute('data-is-saved', isSaved ? '1' : '0');
        btn.setAttribute('data-bookmark-id', String(cleanBmId));
        btn.setAttribute('aria-pressed', isSaved ? 'true' : 'false');
        btn.classList.toggle('is-saved', isSaved);
        btn.textContent = isSaved ? '✓ Saved' : 'Save reference';
    }

    setCardRecoveryButtonsDisabled(card, false, 'Reconcile status');
    var recoveryBox = card.querySelector('.cnm-library-card-recovery');
    if (recoveryBox) {
        recoveryBox.style.display = 'none';
    }
}

function applyCardBookmarkUnknownState(card) {
    if (!card) return;
    card.removeAttribute('data-pending-op');
    card.setAttribute('data-bookmark-status', 'unknown');
    card.setAttribute('data-is-saved', 'unknown');
    card.setAttribute('data-bookmark-id', '0');

    var btn = card.querySelector('.cnm-library-bookmark-btn');
    if (btn) {
        btn.disabled = false;
        btn.setAttribute('data-bookmark-status', 'unknown');
        btn.setAttribute('data-is-saved', 'unknown');
        btn.setAttribute('data-bookmark-id', '0');
        btn.setAttribute('aria-pressed', 'false');
        btn.classList.remove('is-saved');
        btn.textContent = 'Status unknown';
    }

    setCardRecoveryButtonsDisabled(card, false, 'Reconcile status');
    var recoveryBox = card.querySelector('.cnm-library-card-recovery');
    if (recoveryBox) {
        var msgEl = recoveryBox.querySelector('.cnm-library-recovery-msg');
        var retryBtn = recoveryBox.querySelector('.cnm-btn-library-retry-bookmark');
        if (msgEl) msgEl.textContent = 'Saved status could not be verified. Reconcile status to check.';
        if (retryBtn) retryBtn.style.display = 'none';
        recoveryBox.style.display = 'block';
    }
}

function showCardBookmarkRecovery(card, message, retryLabel) {
    if (!card) return;
    var btn = card.querySelector('.cnm-library-bookmark-btn');
    if (btn) {
        btn.disabled = false;
        var savedAttr = card.getAttribute('data-is-saved') || '0';
        if (savedAttr === 'unknown') {
            btn.classList.remove('is-saved');
            btn.setAttribute('aria-pressed', 'false');
            btn.textContent = 'Status unknown';
        } else {
            var currentlySaved = (savedAttr === '1');
            btn.classList.toggle('is-saved', currentlySaved);
            btn.setAttribute('aria-pressed', currentlySaved ? 'true' : 'false');
            btn.textContent = currentlySaved ? '✓ Saved' : 'Save reference';
        }
    }
    setCardRecoveryButtonsDisabled(card, false, 'Reconcile status');
    var recoveryBox = card.querySelector('.cnm-library-card-recovery');
    if (recoveryBox) {
        var msgEl = recoveryBox.querySelector('.cnm-library-recovery-msg');
        var retryBtn = recoveryBox.querySelector('.cnm-btn-library-retry-bookmark');
        if (msgEl) msgEl.textContent = message;
        if (retryBtn) {
            retryBtn.disabled = false;
            if (retryLabel) {
                retryBtn.textContent = retryLabel;
                retryBtn.style.display = 'inline-flex';
            } else {
                retryBtn.style.display = 'none';
            }
        }
        recoveryBox.style.display = 'block';
    }
}

function restoreAllPendingCardRecoveries() {
    var cards = document.querySelectorAll('.cnm-library-resource-card');
    cards.forEach(function(card) {
        var lessonId = parseInt(card.getAttribute('data-lesson-id') || '0', 10);
        var refType = card.getAttribute('data-reference-type') || 'concept_visual';
        var sourceId = card.getAttribute('data-source-id') || '';
        var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
        var inFlight = inFlightBookmarkOps[storageKey] || null;
        var pending = readPendingBookmarkAction(lessonId, refType, sourceId);

        if (inFlight && inFlight.kind === 'mutation') {
            card.setAttribute('data-pending-op', inFlight.op);
            if (inFlight.action_id) {
                card.setAttribute('data-last-action-id', inFlight.action_id);
            }
            if (inFlight.op === 'remove' && inFlight.bookmark_id > 0) {
                card.setAttribute('data-is-saved', '1');
                card.setAttribute('data-bookmark-id', String(inFlight.bookmark_id));
            } else if (inFlight.op === 'save') {
                card.setAttribute('data-is-saved', '0');
            }
            var btnInFlight = card.querySelector('.cnm-library-bookmark-btn');
            if (btnInFlight) {
                btnInFlight.disabled = true;
                btnInFlight.textContent = (inFlight.op === 'remove') ? 'Removing…' : 'Saving…';
            }
            var recBoxInFlight = card.querySelector('.cnm-library-card-recovery');
            if (recBoxInFlight) {
                recBoxInFlight.style.display = 'none';
            }
            setCardRecoveryButtonsDisabled(card, true, 'Reconcile status');
            return;
        }

        if (pending && pending.op) {
            card.setAttribute('data-pending-op', pending.op);
            card.setAttribute('data-bookmark-status', 'pending_recovery');
            if (pending.action_id) {
                card.setAttribute('data-last-action-id', pending.action_id);
            }
            if (pending.op === 'save') {
                // Do not show confirmed Saved until recovery or reconciliation completes
                card.setAttribute('data-is-saved', '0');
                var btnSave = card.querySelector('.cnm-library-bookmark-btn');
                if (btnSave) {
                    btnSave.setAttribute('data-bookmark-status', 'pending_recovery');
                    btnSave.setAttribute('data-is-saved', '0');
                    btnSave.setAttribute('aria-pressed', 'false');
                    btnSave.classList.remove('is-saved');
                }
                showCardBookmarkRecovery(
                    card,
                    'Save could not be confirmed due to a network or server interruption. Retry with the same action ID or reconcile status.',
                    'Retry save'
                );
            } else {
                // Do not show confirmed Unsaved until recovery or reconciliation completes
                var remBmId = (pending.removal_target && pending.removal_target.bookmark_id)
                    ? parseInt(pending.removal_target.bookmark_id, 10)
                    : parseInt(pending.bookmark_id || card.getAttribute('data-bookmark-id') || '0', 10);
                card.setAttribute('data-is-saved', '1');
                if (remBmId > 0) {
                    card.setAttribute('data-bookmark-id', String(remBmId));
                }
                var btnRem = card.querySelector('.cnm-library-bookmark-btn');
                if (btnRem) {
                    btnRem.setAttribute('data-bookmark-status', 'pending_recovery');
                    btnRem.setAttribute('data-is-saved', '1');
                    if (remBmId > 0) {
                        btnRem.setAttribute('data-bookmark-id', String(remBmId));
                    }
                    btnRem.setAttribute('aria-pressed', 'true');
                    btnRem.classList.add('is-saved');
                }
                showCardBookmarkRecovery(
                    card,
                    'Removal could not be confirmed due to a network or server interruption. Retry removal or reconcile status.',
                    'Retry remove'
                );
            }
            if (inFlight && inFlight.kind === 'reconcile') {
                var btnRec = card.querySelector('.cnm-library-bookmark-btn');
                if (btnRec) btnRec.disabled = true;
                setCardRecoveryButtonsDisabled(card, true, 'Checking…');
            }
        } else if (card.getAttribute('data-bookmark-status') === 'unknown' || card.getAttribute('data-is-saved') === 'unknown') {
            applyCardBookmarkUnknownState(card);
            if (inFlight && inFlight.kind === 'reconcile') {
                var btnUnk = card.querySelector('.cnm-library-bookmark-btn');
                if (btnUnk) btnUnk.disabled = true;
                setCardRecoveryButtonsDisabled(card, true, 'Checking…');
            }
        }
    });
}
restoreAllPendingCardRecoveries();

function reconcileCardBookmarkStatus(card, allowInFlightBypass) {
    if (!card) return Promise.resolve();
    var lessonId = parseInt(card.getAttribute('data-lesson-id') || '0', 10);
    var refType = (card.getAttribute('data-reference-type') || 'concept_visual').toLowerCase();
    var sourceId = (card.getAttribute('data-source-id') || '').toLowerCase();
    var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
    if (!allowInFlightBypass && inFlightBookmarkOps[storageKey]) {
        return inFlightBookmarkOps[storageKey].promise;
    }
    var expectedResourceKey = refType + ':' + sourceId;

    var liveStartCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
    var startBtn = liveStartCard ? liveStartCard.querySelector('.cnm-library-bookmark-btn') : null;
    if (startBtn) {
        startBtn.disabled = true;
    }
    setCardRecoveryButtonsDisabled(liveStartCard, true, 'Checking…');

    var reconcilePromise = fetch(apiBase + '/courses/lessons/' + lessonId + '/bookmarks', {
        method: 'GET',
        headers: {
            'Accept': 'application/json',
            'X-WP-Nonce': restNonce
        }
    })
    .then(function(res) {
        return res.json().then(function(body) {
            return { ok: res.ok, status: res.status, body: body };
        });
    })
    .then(function(result) {
        delete inFlightBookmarkOps[storageKey];
        var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
        setCardRecoveryButtonsDisabled(targetCard, false, 'Reconcile status');
        var data = result.body;
        if (!result.ok || !data || !data.success || !Array.isArray(data.bookmarks)) {
            throw new Error('Reconcile lookup failed');
        }
        var matched = null;
        for (var i = 0; i < data.bookmarks.length; i++) {
            var bm = data.bookmarks[i];
            var bmLessonId = parseInt(bm.lesson_id || lessonId, 10);
            var bmRefType = String(bm.reference_type || '').toLowerCase();
            var bmSourceId = String(bm.source_id || '').toLowerCase();
            var bmKey = String(bm.resource_key || (bmRefType + ':' + bmSourceId)).toLowerCase();
            if (bmLessonId === lessonId && (bmKey === expectedResourceKey || (bmRefType === refType && bmSourceId === sourceId))) {
                matched = bm;
                break;
            }
        }
        clearPendingBookmarkAction(lessonId, refType, sourceId);
        if (matched) {
            recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, true, matched.id);
            applyCardBookmarkConfirmedState(targetCard, true, matched.id);
        } else {
            recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, false, 0);
            applyCardBookmarkConfirmedState(targetCard, false, 0);
        }
    })
    .catch(function() {
        delete inFlightBookmarkOps[storageKey];
        var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
        setCardRecoveryButtonsDisabled(targetCard, false, 'Reconcile status');
        var pending = readPendingBookmarkAction(lessonId, refType, sourceId);
        if (pending && pending.op) {
            if (targetCard) {
                targetCard.setAttribute('data-pending-op', pending.op);
                targetCard.setAttribute('data-bookmark-status', 'pending_recovery');
                if (pending.action_id) {
                    targetCard.setAttribute('data-last-action-id', pending.action_id);
                }
                if (pending.op === 'remove') {
                    var remBmId = (pending.removal_target && pending.removal_target.bookmark_id)
                        ? parseInt(pending.removal_target.bookmark_id, 10)
                        : parseInt(pending.bookmark_id || targetCard.getAttribute('data-bookmark-id') || '0', 10);
                    targetCard.setAttribute('data-is-saved', '1');
                    if (remBmId > 0) {
                        targetCard.setAttribute('data-bookmark-id', String(remBmId));
                    }
                } else {
                    targetCard.setAttribute('data-is-saved', '0');
                }
            }
            showCardBookmarkRecovery(
                targetCard,
                pending.op === 'remove'
                    ? 'Removal could not be confirmed due to a network or server interruption. Retry removal or reconcile status.'
                    : 'Save could not be confirmed due to a network or server interruption. Retry with the same action ID or reconcile status.',
                pending.op === 'remove' ? 'Retry remove' : 'Retry save'
            );
        } else {
            applyCardBookmarkUnknownState(targetCard);
        }
    });

    inFlightBookmarkOps[storageKey] = {
        kind: 'reconcile',
        op: 'reconcile',
        promise: reconcilePromise
    };
    return reconcilePromise;
}

function performCardBookmarkMutation(card, isRetry) {
    if (!card) return Promise.resolve();
    var itemKey = card.getAttribute('data-item-key') || '';
    var lessonId = parseInt(card.getAttribute('data-lesson-id') || '0', 10);
    var refType = card.getAttribute('data-reference-type') || 'concept_visual';
    var sourceId = card.getAttribute('data-source-id') || '';
    var storageKey = getBookmarkPendingStorageKey(lessonId, refType, sourceId);
    if (inFlightBookmarkOps[storageKey]) {
        return inFlightBookmarkOps[storageKey].promise;
    }
    var sourceTitle = card.getAttribute('data-source-title') || '';
    var resTitle = card.getAttribute('data-resource-title') || sourceTitle;
    var lessonTitle = card.getAttribute('data-lesson-title') || '';
    var savedAttr = card.getAttribute('data-is-saved') || '0';
    var currentlySaved = (savedAttr === '1');
    var bookmarkId = parseInt(card.getAttribute('data-bookmark-id') || '0', 10);

    var pending = readPendingBookmarkAction(lessonId, refType, sourceId);
    if (!isRetry && !pending && (savedAttr === 'unknown' || card.getAttribute('data-bookmark-status') === 'unknown')) {
        return reconcileCardBookmarkStatus(card);
    }

    var btn = card.querySelector('.cnm-library-bookmark-btn');
    var recoveryBox = card.querySelector('.cnm-library-card-recovery');
    if (recoveryBox) recoveryBox.style.display = 'none';
    setCardRecoveryButtonsDisabled(card, true, 'Reconcile status');

    var desiredOp = (pending && pending.op) ? pending.op : (currentlySaved ? 'remove' : 'save');
    var actionId = (pending && pending.action_id && pending.op === desiredOp)
        ? pending.action_id
        : ('lib_bm_' + desiredOp + '_' + studentId + '_' + lessonId + '_' + Date.now());

    var targetBmId = bookmarkId;
    if (desiredOp === 'remove' && pending && pending.removal_target && pending.removal_target.bookmark_id) {
        targetBmId = parseInt(pending.removal_target.bookmark_id, 10) || targetBmId;
    } else if (desiredOp === 'remove' && pending && pending.bookmark_id) {
        targetBmId = parseInt(pending.bookmark_id, 10) || targetBmId;
    }

    var payload = (desiredOp === 'save' && pending && pending.payload)
        ? pending.payload
        : {
            reference_type: refType,
            source_id: sourceId,
            source_title: sourceTitle,
            source_context: lessonTitle + ' · ' + resTitle,
            title: resTitle,
            timestamp_seconds: 0,
            action_id: actionId
        };
    payload.action_id = actionId;

    var removalTarget = {
        bookmark_id: targetBmId,
        lesson_id: lessonId,
        reference_type: refType,
        source_id: sourceId,
        resource_key: refType.toLowerCase() + ':' + sourceId.toLowerCase()
    };

    writePendingBookmarkAction({
        student_id: studentId,
        item_key: itemKey,
        lesson_id: lessonId,
        reference_type: refType,
        source_id: sourceId,
        resource_key: refType.toLowerCase() + ':' + sourceId.toLowerCase(),
        op: desiredOp,
        action_id: actionId,
        bookmark_id: targetBmId,
        payload: (desiredOp === 'save') ? payload : null,
        removal_target: (desiredOp === 'remove') ? removalTarget : null,
        pre_op_saved: (desiredOp === 'remove')
    });
    delete confirmedBookmarkOutcomes[storageKey];

    card.setAttribute('data-pending-op', desiredOp);
    card.setAttribute('data-last-action-id', actionId);

    if (btn) {
        btn.disabled = true;
        btn.textContent = (desiredOp === 'remove') ? 'Removing…' : 'Saving…';
    }

    var mutationPromise;
    if (desiredOp === 'save') {
        mutationPromise = fetch(apiBase + '/courses/lessons/' + lessonId + '/bookmarks', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            },
            body: JSON.stringify(payload)
        })
        .then(function(res) {
            return res.json().then(function(body) {
                return { ok: res.ok, status: res.status, body: body };
            });
        })
        .then(function(result) {
            delete inFlightBookmarkOps[storageKey];
            var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
            if (!result.ok || !result.body || !result.body.success || !result.body.bookmark) {
                throw new Error((result.body && result.body.message) ? result.body.message : 'Save failed');
            }
            clearPendingBookmarkAction(lessonId, refType, sourceId);
            recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, true, result.body.bookmark.id);
            applyCardBookmarkConfirmedState(targetCard, true, result.body.bookmark.id);
        })
        .catch(function() {
            delete inFlightBookmarkOps[storageKey];
            var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
            if (targetCard) {
                targetCard.setAttribute('data-pending-op', 'save');
                targetCard.setAttribute('data-last-action-id', actionId);
                targetCard.setAttribute('data-is-saved', '0');
                targetCard.setAttribute('data-bookmark-status', 'pending_recovery');
            }
            showCardBookmarkRecovery(
                targetCard,
                'Save could not be confirmed due to a network or server interruption. Retry with the same action ID or reconcile status.',
                'Retry save'
            );
        });
    } else {
        // Remove operation
        if (!targetBmId) {
            return reconcileCardBookmarkStatus(card);
        }
        var delUrl = apiBase + '/courses/lessons/' + lessonId + '/bookmarks/' + targetBmId;

        mutationPromise = fetch(delUrl, {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': restNonce
            }
        })
        .then(function(res) {
            return res.json().then(function(body) {
                return { ok: res.ok, status: res.status, body: body };
            });
        })
        .then(function(result) {
            // If 404 (e.g. already removed on a prior interrupted attempt), verify against canonical server state before confirming Unsaved
            if (result.status === 404) {
                var recCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
                return reconcileCardBookmarkStatus(recCard, true);
            }
            delete inFlightBookmarkOps[storageKey];
            var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
            if (!result.ok || !result.body || !result.body.success) {
                throw new Error((result.body && result.body.message) ? result.body.message : 'Remove failed');
            }
            clearPendingBookmarkAction(lessonId, refType, sourceId);
            recordConfirmedBookmarkOutcome(lessonId, refType, sourceId, false, 0);
            applyCardBookmarkConfirmedState(targetCard, false, 0);
        })
        .catch(function() {
            delete inFlightBookmarkOps[storageKey];
            var targetCard = findCardByResourceIdentity(lessonId, refType, sourceId) || card;
            if (targetCard) {
                targetCard.setAttribute('data-pending-op', 'remove');
                targetCard.setAttribute('data-last-action-id', actionId);
                targetCard.setAttribute('data-is-saved', '1');
                targetCard.setAttribute('data-bookmark-status', 'pending_recovery');
                if (targetBmId > 0) {
                    targetCard.setAttribute('data-bookmark-id', String(targetBmId));
                }
            }
            showCardBookmarkRecovery(
                targetCard,
                'Removal could not be confirmed due to a network or server interruption. Retry removal or reconcile status.',
                'Retry remove'
            );
        });
    }

    inFlightBookmarkOps[storageKey] = {
        kind: 'mutation',
        op: desiredOp,
        action_id: actionId,
        bookmark_id: targetBmId,
        promise: mutationPromise
    };
    return mutationPromise;
}
window.__cnmPerformCardBookmarkMutation = performCardBookmarkMutation;
window.__cnmReconcileCardBookmarkStatus = reconcileCardBookmarkStatus;

// ------------------------------------------------------------------
// Active-Recall Formula Quick-Flip Occlusion Mode (Client-Only, Zero DB Writes)
// ------------------------------------------------------------------
var occlusionStorageKey = 'cnm_lib_occlusion_v1_' + (rootEl.getAttribute('data-student-id') || '0');
var occlusionBarEl = document.getElementById('cnm-library-occlusion-bar');
var btnToggleOcclusion = document.getElementById('cnm-btn-toggle-occlusion');
var occlusionStatePill = document.getElementById('cnm-occlusion-state-pill');
var gotItCountEl = document.getElementById('cnm-occlusion-got-it-count');
var reviewAgainCountEl = document.getElementById('cnm-occlusion-review-again-count');
var btnResetOcclusion = document.getElementById('cnm-btn-reset-occlusion');

function loadOcclusionState() {
    try {
        var raw = window.sessionStorage.getItem(occlusionStorageKey);
        if (raw) {
            var parsed = JSON.parse(raw);
            if (parsed && typeof parsed === 'object') {
                return {
                    active: Boolean(parsed.active),
                    revealed: (parsed.revealed && typeof parsed.revealed === 'object') ? parsed.revealed : {},
                    verdicts: (parsed.verdicts && typeof parsed.verdicts === 'object') ? parsed.verdicts : {}
                };
            }
        }
    } catch (err) {}
    return { active: false, revealed: {}, verdicts: {} };
}

var occlusionState = loadOcclusionState();

function saveOcclusionState() {
    try {
        window.sessionStorage.setItem(occlusionStorageKey, JSON.stringify(occlusionState));
    } catch (err) {}
}

function syncLibraryOcclusionDom() {
    var active = Boolean(occlusionState.active);
    rootEl.classList.toggle('is-occlusion-active', active);
    if (occlusionBarEl) occlusionBarEl.classList.toggle('is-active', active);
    if (btnToggleOcclusion) {
        btnToggleOcclusion.classList.toggle('is-active', active);
        btnToggleOcclusion.setAttribute('aria-checked', active ? 'true' : 'false');
    }
    if (occlusionStatePill) {
        occlusionStatePill.textContent = active ? 'ACTIVE' : 'OFF';
        occlusionStatePill.className = 'cnm-rcx-roi-badge ' + (active ? 'is-emerald' : 'is-cyan');
    }

    var gotCount = 0;
    var revCount = 0;
    Object.keys(occlusionState.verdicts).forEach(function(k) {
        if (occlusionState.verdicts[k] === 'got_it') gotCount++;
        else if (occlusionState.verdicts[k] === 'review_again') revCount++;
    });
    if (gotItCountEl) gotItCountEl.textContent = String(gotCount);
    if (reviewAgainCountEl) reviewAgainCountEl.textContent = String(revCount);

    rootEl.querySelectorAll('.cnm-rcx-recall-item').forEach(function(itemEl) {
        var rKey = itemEl.getAttribute('data-recall-key') || '';
        var isRev = Boolean(rKey && occlusionState.revealed[rKey]);
        var v = rKey ? (occlusionState.verdicts[rKey] || '') : '';
        itemEl.classList.toggle('is-revealed', isRev);
        var gotBtn = itemEl.querySelector('.cnm-rcx-btn-got-it');
        var revBtn = itemEl.querySelector('.cnm-rcx-btn-review-again');
        if (gotBtn) gotBtn.classList.toggle('is-selected', v === 'got_it');
        if (revBtn) revBtn.classList.toggle('is-selected', v === 'review_again');
    });
}

if (btnToggleOcclusion) {
    btnToggleOcclusion.addEventListener('click', function() {
        occlusionState.active = !occlusionState.active;
        saveOcclusionState();
        syncLibraryOcclusionDom();
    });
}

if (btnResetOcclusion) {
    btnResetOcclusion.addEventListener('click', function() {
        occlusionState.revealed = {};
        occlusionState.verdicts = {};
        saveOcclusionState();
        syncLibraryOcclusionDom();
    });
}

syncLibraryOcclusionDom();

rootEl.addEventListener('click', function(e) {
    var revealBtn = e.target.closest('.cnm-rcx-reveal-pill');
    if (revealBtn) {
        var rItem = revealBtn.closest('.cnm-rcx-recall-item');
        if (rItem) {
            var rKey = rItem.getAttribute('data-recall-key') || '';
            if (rKey) {
                occlusionState.revealed[rKey] = true;
                saveOcclusionState();
            }
            rItem.classList.add('is-revealed');
        }
        return;
    }

    var gotBtn = e.target.closest('.cnm-rcx-btn-got-it');
    if (gotBtn) {
        var gItem = gotBtn.closest('.cnm-rcx-recall-item');
        if (gItem) {
            var gKey = gItem.getAttribute('data-recall-key') || '';
            if (gKey) {
                occlusionState.revealed[gKey] = true;
                occlusionState.verdicts[gKey] = 'got_it';
                saveOcclusionState();
                syncLibraryOcclusionDom();
            }
        }
        return;
    }

    var revAgainBtn = e.target.closest('.cnm-rcx-btn-review-again');
    if (revAgainBtn) {
        var aItem = revAgainBtn.closest('.cnm-rcx-recall-item');
        if (aItem) {
            var aKey = aItem.getAttribute('data-recall-key') || '';
            if (aKey) {
                delete occlusionState.revealed[aKey];
                occlusionState.verdicts[aKey] = 'review_again';
                saveOcclusionState();
                syncLibraryOcclusionDom();

                var isReadOnlyViewer = rootEl.getAttribute('data-read-only') === '1';
                if (isReadOnlyViewer) {
                    return;
                }
                if (revAgainBtn.disabled || aItem.dataset.rqInFlight === '1') {
                    return;
                }

                // Wire idempotent persistence to Review Queue
                var card = aItem.closest('.cnm-library-resource-card');
                var titleEl = card ? card.querySelector('.cnm-library-resource-card__title') : null;
                var subjectEl = card ? card.querySelector('.cnm-rcx-badge-subject, .badge') : null;
                var exprEl = aItem.querySelector('code, .cnm-rcx-occludable-rhs');
                var conceptTitle = (titleEl ? titleEl.textContent.trim() : 'Formula Recall') + ' — ' + (aKey.indexOf('::sum') !== -1 ? 'Summary Recall' : 'Formula Card');
                var recallPrompt = exprEl ? exprEl.textContent.trim() : (titleEl ? titleEl.textContent.trim() : 'Active recall');
                var subject = subjectEl ? subjectEl.textContent.trim() : 'General';
                var sourceKey = 'library_occlusion:' + String(studentId) + ':' + aKey;
                var actionId = 'rq_' + sourceKey.replace(/[^a-zA-Z0-9_-]/g, '_').slice(0, 64);

                aItem.dataset.rqInFlight = '1';
                revAgainBtn.disabled = true;
                var origBtnText = revAgainBtn.textContent;
                revAgainBtn.textContent = 'Queuing...';

                fetch(apiBase + '/review-queue/items', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify({
                        concept_title: conceptTitle,
                        subject: subject,
                        recall_prompt: recallPrompt,
                        short_note: 'Queued via Occlusion Self-Test (Review Again ↻)',
                        source_key: sourceKey,
                        action_id: actionId
                    })
                }).then(function(r) {
                    return r.json().catch(function() { return {}; }).then(function(d) {
                        return { ok: r.ok, status: r.status, data: d };
                    });
                }).then(function(res) {
                    delete aItem.dataset.rqInFlight;
                    revAgainBtn.disabled = false;
                    if (res.ok && res.data && res.data.status !== 'error' && res.data.success !== false) {
                        revAgainBtn.textContent = '✓ Queued for Review';
                    } else {
                        revAgainBtn.textContent = origBtnText || 'Review Again ↻';
                        var fb = aItem.querySelector('.cnm-rcx-rq-feedback');
                        if (!fb) {
                            fb = document.createElement('div');
                            fb.className = 'cnm-rcx-rq-feedback';
                            fb.setAttribute('role', 'status');
                            fb.style.cssText = 'font-size:12px;color:#fbbf24;margin-top:6px;';
                            aItem.appendChild(fb);
                        }
                        fb.textContent = (res.data && res.data.message) ? res.data.message : 'Review queue temporarily unavailable.';
                    }
                }).catch(function(err) {
                    delete aItem.dataset.rqInFlight;
                    revAgainBtn.disabled = false;
                    revAgainBtn.textContent = origBtnText || 'Review Again ↻';
                    var fb = aItem.querySelector('.cnm-rcx-rq-feedback');
                    if (!fb) {
                        fb = document.createElement('div');
                        fb.className = 'cnm-rcx-rq-feedback';
                        fb.setAttribute('role', 'status');
                        fb.style.cssText = 'font-size:12px;color:#fbbf24;margin-top:6px;';
                        aItem.appendChild(fb);
                    }
                    fb.textContent = 'Could not reach review queue. Click Review Again to retry.';
                    console.warn('[ReviewQueue Save Warning]', err);
                });
            }
        }
        return;
    }

    var bmBtn = e.target.closest('.cnm-library-bookmark-btn');
    if (bmBtn) {
        var card = bmBtn.closest('.cnm-library-resource-card');
        performCardBookmarkMutation(card, false);
        return;
    }

    var retryBmBtn = e.target.closest('.cnm-btn-library-retry-bookmark');
    if (retryBmBtn) {
        var rCard = retryBmBtn.closest('.cnm-library-resource-card');
        performCardBookmarkMutation(rCard, true);
        return;
    }

    var reconcileBmBtn = e.target.closest('.cnm-btn-library-reconcile-bookmark');
    if (reconcileBmBtn) {
        var cCard = reconcileBmBtn.closest('.cnm-library-resource-card');
        reconcileCardBookmarkStatus(cCard);
        return;
    }
});
});
})();



/* --- Source: courses/revisit.php --- */
(function () {
cnmRefocusWidgetReady(function () {
var rootEl = document.getElementById('cnm-revisit-list-root');
var payloadScript = document.getElementById('cnm-revisit-initial-payload');
if (!rootEl || !payloadScript) return;

var boot = {};
try {
    boot = JSON.parse(payloadScript.textContent || '{}') || {};
} catch (e) {
    boot = {};
}

var studentId = parseInt(boot.student_id || rootEl.getAttribute('data-student-id') || '0', 10);
var restNonce = String(boot.rest_nonce || '');
var isParentViewer = Boolean(boot.is_parent);
var recallHintsByLesson = (boot.recall_hints && typeof boot.recall_hints === 'object') ? boot.recall_hints : {};

var revOcclusionKey = 'cnm_rev_occlusion_v1_' + String(studentId || 0);
function loadRevOcclusionState() {
    try {
        var raw = window.sessionStorage.getItem(revOcclusionKey);
        if (raw) {
            var p = JSON.parse(raw);
            if (p && typeof p === 'object') {
                return {
                    active: Boolean(p.active),
                    revealed: (p.revealed && typeof p.revealed === 'object') ? p.revealed : {},
                    verdicts: (p.verdicts && typeof p.verdicts === 'object') ? p.verdicts : {}
                };
            }
        }
    } catch (err) {}
    return { active: false, revealed: {}, verdicts: {} };
}
var revOcclusionState = loadRevOcclusionState();
function saveRevOcclusionState() {
    try { window.sessionStorage.setItem(revOcclusionKey, JSON.stringify(revOcclusionState)); } catch (err) {}
}

function splitRevFormula(expr, fallbackLabel) {
    var trimmed = String(expr || '').trim();
    var m = trimmed.match(/^([^=≈≡∝→]+?)\s*([=≈≡∝→])\s*(.+)$/);
    if (m) {
        return { lhs: m[1].trim() + ' ' + m[2] + ' ', rhs: m[3].trim(), isFormula: true };
    }
    var lbl = String(fallbackLabel || '').trim();
    return { lhs: lbl ? (lbl + ': ') : '', rhs: trimmed, isFormula: false };
}

function buildRecallItemElement(recallKey, lhsText, rhsText, isProse, occlusionOnly) {
    var wrap = document.createElement('div');
    wrap.className = 'cnm-rcx-recall-item' + (occlusionOnly ? ' is-occlusion-only' : '');
    wrap.setAttribute('data-recall-key', recallKey);

    var exprLine = document.createElement('div');
    exprLine.className = 'cnm-rcx-recall-expr-line';

    var contentHolder = document.createElement(isProse ? 'div' : 'code');
    if (!isProse) contentHolder.style.fontSize = '13px';

    if (lhsText) {
        var lhsSpan = document.createElement('span');
        lhsSpan.className = 'cnm-rcx-formula-lhs';
        lhsSpan.textContent = lhsText;
        contentHolder.appendChild(lhsSpan);
    }

    var rhsSpan = document.createElement('span');
    rhsSpan.className = 'cnm-rcx-occludable-rhs' + (isProse ? ' is-prose' : '');
    rhsSpan.textContent = rhsText;
    contentHolder.appendChild(rhsSpan);
    exprLine.appendChild(contentHolder);
    wrap.appendChild(exprLine);

    var revBtn = document.createElement('button');
    revBtn.type = 'button';
    revBtn.className = 'cnm-rcx-reveal-pill';
    revBtn.textContent = isProse ? '✨ Tap to Reveal Key Takeaway' : '✨ Tap to Reveal Formula';
    wrap.appendChild(revBtn);

    var verdictRow = document.createElement('div');
    verdictRow.className = 'cnm-rcx-verdict-actions';

    var gotBtn = document.createElement('button');
    gotBtn.type = 'button';
    gotBtn.className = 'cnm-rcx-btn-got-it';
    gotBtn.textContent = 'Got It ✓';

    var againBtn = document.createElement('button');
    againBtn.type = 'button';
    againBtn.className = 'cnm-rcx-btn-review-again';
    againBtn.textContent = 'Review Again ↻';

    verdictRow.appendChild(gotBtn);
    verdictRow.appendChild(againBtn);
    wrap.appendChild(verdictRow);

    return wrap;
}
var isPreviewMode = Boolean(boot.is_preview);

var currentStatus = String(boot.status || 'ok');
var currentPayload = (boot.revisit && typeof boot.revisit === 'object') ? boot.revisit : {};
var activeCategory = String((currentPayload.active_filters && currentPayload.active_filters.category) || rootEl.getAttribute('data-active-category') || 'all');
var activeSubject = String((currentPayload.active_filters && currentPayload.active_filters.subject) || rootEl.getAttribute('data-active-subject') || 'all');
var restoredItemKey = String(boot.restored_item || rootEl.getAttribute('data-restored-item') || '');

var filterForm = document.getElementById('cnm-revisit-filter-form');
var catInput = document.getElementById('cnm-revisit-category-input');
var catPills = Array.prototype.slice.call(document.querySelectorAll('.cnm-revisit-category-pill'));
var subjSelect = document.getElementById('cnm-revisit-subject-filter');
var btnResetFilters = document.getElementById('cnm-btn-revisit-reset-filters');
var btnClearFiltersNoMatch = document.getElementById('cnm-btn-revisit-clear-filters');
var btnRetryQuery = document.getElementById('cnm-btn-revisit-retry-query');

var totalSummaryPill = document.getElementById('cnm-revisit-total-summary-pill');
var restoredBanner = document.getElementById('cnm-revisit-restored-banner');
var btnDismissRestored = document.getElementById('cnm-btn-dismiss-restored-revisit');
var globalFeedbackEl = document.getElementById('cnm-revisit-global-feedback');
var orphanRecoveryListEl = document.getElementById('cnm-revisit-orphan-recovery-list');
var granularityNoteBox = document.getElementById('cnm-revisit-granularity-note');
var granularityNoteText = document.getElementById('cnm-revisit-granularity-note-text');

var resultsBar = document.getElementById('cnm-revisit-results-bar');
var resultsSummary = document.getElementById('cnm-revisit-results-summary');
var loadingBox = document.getElementById('cnm-revisit-loading-state');
var errorBox = document.getElementById('cnm-revisit-error-state');
var emptyListBox = document.getElementById('cnm-revisit-empty-list-state');
var noMatchesBox = document.getElementById('cnm-revisit-no-matches-state');
var noMatchesDetail = document.getElementById('cnm-revisit-no-matches-detail');
var itemsContainer = document.getElementById('cnm-revisit-items-container');

// Monotonic sequence for query ordering: older delayed success/failure responses are ignored
var revisitQuerySeq = 0;

// Causal mutation clock & confirmed mutation outcomes keyed by canonical_key
// Preserves confirmed outcomes if an older pre-mutation Revisit List snapshot arrives later,
// while allowing fresh subsequent reads (fetchStartEpoch >= outcome.epoch) to reflect newer server changes.
var revisitMutationClock = 0;
var confirmedMutationOutcomes = {};

// Persistent pending recovery scoped to studentId + canonical_key
var PENDING_STORAGE_KEY = 'cnm_revisit_pending_v1_' + String(studentId);
var pendingOpsByCanonicalKey = {};
var inFlightOpsByCanonicalKey = {};
var openInlineEditorByCanonicalKey = {};
var openRemoveConfirmByCanonicalKey = {};

function loadPendingOpsFromStorage() {
    pendingOpsByCanonicalKey = {};
    try {
        var raw = localStorage.getItem(PENDING_STORAGE_KEY);
        if (!raw) return;
        var parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
            Object.keys(parsed).forEach(function(k) {
                var op = parsed[k];
                if (op && op.canonical_key && op.op_type) {
                    pendingOpsByCanonicalKey[op.canonical_key] = op;
                }
            });
        }
    } catch (e) {}
}

function persistPendingOpsToStorage() {
    try {
        var keys = Object.keys(pendingOpsByCanonicalKey);
        if (!keys.length) {
            localStorage.removeItem(PENDING_STORAGE_KEY);
        } else {
            localStorage.setItem(PENDING_STORAGE_KEY, JSON.stringify(pendingOpsByCanonicalKey));
        }
    } catch (e) {}
}

function setPendingOp(canonicalKey, op) {
    if (!canonicalKey) return;
    if (op) {
        pendingOpsByCanonicalKey[canonicalKey] = op;
    } else {
        delete pendingOpsByCanonicalKey[canonicalKey];
    }
    persistPendingOpsToStorage();
}

function showGlobalFeedback(msg) {
    if (!globalFeedbackEl) return;
    if (!msg) {
        globalFeedbackEl.style.display = 'none';
        globalFeedbackEl.textContent = '';
        return;
    }
    globalFeedbackEl.textContent = msg;
    globalFeedbackEl.style.display = 'block';
}

function buildReturnUrlForItem(item) {
    if (!item || !item.can_open || !item.open_url) return null;
    try {
        var u = new URL(item.open_url, window.location.origin);
        u.searchParams.set('return_to', 'revisit');
        if (activeCategory && activeCategory !== 'all') {
            u.searchParams.set('rev_category', activeCategory);
        } else {
            u.searchParams.delete('rev_category');
        }
        if (activeSubject && activeSubject !== 'all') {
            u.searchParams.set('rev_subject', activeSubject);
        } else {
            u.searchParams.delete('rev_subject');
        }
        if (item.item_key) {
            u.searchParams.set('rev_item', item.item_key);
        }
        if (isPreviewMode) {
            u.searchParams.set('preview', '1');
        }
        return u.toString();
    } catch (e) {
        return item.open_url;
    }
}

function syncUrlWithActiveFilters(cat, subj, keepItemKey) {
    try {
        var u = new URL(window.location.href);
        if (cat && cat !== 'all') {
            u.searchParams.set('category', cat);
        } else {
            u.searchParams.delete('category');
        }
        u.searchParams.delete('rev_category');

        if (subj && subj !== 'all') {
            u.searchParams.set('subject', subj);
        } else {
            u.searchParams.delete('subject');
        }
        u.searchParams.delete('rev_subject');

        if (keepItemKey) {
            u.searchParams.set('item', keepItemKey);
        } else {
            u.searchParams.delete('item');
            u.searchParams.delete('rev_item');
        }
        window.history.replaceState({}, '', u.toString());
    } catch (e) {}
}

function recomputePayloadFromAllItems(allItemsList, cat, subj, baseSubjects, baseGranularityNote) {
    var cleanAll = Array.isArray(allItemsList) ? allItemsList.slice() : [];
    var unfiltCounts = { all: cleanAll.length, saved: 0, unclear: 0, checks: 0 };
    var subjScopedCounts = { all: 0, saved: 0, unclear: 0, checks: 0 };
    var filtered = [];
    var unavailCount = 0;
    var subjCountMap = {};

    cleanAll.forEach(function(it) {
        var c = String(it.category || 'saved');
        if (unfiltCounts.hasOwnProperty(c)) unfiltCounts[c]++;
        if (it.is_source_unavailable) unavailCount++;
        var sk = String(it.subject_key || '');
        if (sk) subjCountMap[sk] = (subjCountMap[sk] || 0) + 1;

        var matchSubj = (subj === 'all' || sk === subj);
        if (matchSubj) {
            subjScopedCounts.all++;
            if (subjScopedCounts.hasOwnProperty(c)) subjScopedCounts[c]++;
            if (cat === 'all' || c === cat) {
                filtered.push(it);
            }
        }
    });

    var updatedSubjects = (Array.isArray(baseSubjects) ? baseSubjects : []).map(function(s) {
        var k = String(s.key || '').toLowerCase();
        return {
            key: k,
            name: s.name,
            count: subjCountMap.hasOwnProperty(k) ? subjCountMap[k] : 0
        };
    });

    var st = 'ready';
    if (cleanAll.length === 0) {
        st = 'empty_list';
    } else if (filtered.length === 0) {
        st = 'no_matches';
    }

    var hasUnclearWithoutSubtopic = cleanAll.some(function(it) {
        return it.category === 'unclear' && !it.has_subtopic_mapping;
    });

    return {
        state: st,
        items: filtered,
        all_items: cleanAll,
        subjects: updatedSubjects,
        category_counts: subjScopedCounts,
        unfiltered_category_counts: unfiltCounts,
        total_unfiltered: cleanAll.length,
        filtered_count: filtered.length,
        unavailable_items_count: unavailCount,
        active_filters: { category: cat, subject: subj },
        has_active_filters: (cat !== 'all' || subj !== 'all'),
        is_parent_viewer: isParentViewer,
        curriculum_granularity_note: hasUnclearWithoutSubtopic
            ? (baseGranularityNote || 'Some self-reported concepts are currently tracked at lesson granularity until subtopic curriculum IDs are populated.')
            : null
    };
}

function applyConfirmedOutcomesToSnapshot(incomingPayload, fetchStartEpoch) {
    if (!incomingPayload || typeof incomingPayload !== 'object') return incomingPayload;
    var rawAll = Array.isArray(incomingPayload.all_items) ? incomingPayload.all_items : [];
    var cat = (incomingPayload.active_filters && incomingPayload.active_filters.category) || activeCategory;
    var subj = (incomingPayload.active_filters && incomingPayload.active_filters.subject) || activeSubject;

    var needsPatch = false;
    Object.keys(confirmedMutationOutcomes).forEach(function(ck) {
        if (confirmedMutationOutcomes[ck].epoch > fetchStartEpoch) {
            needsPatch = true;
        }
    });
    if (!needsPatch) {
        return incomingPayload;
    }

    var patchedAll = [];
    rawAll.forEach(function(item) {
        var ck = String(item.canonical_key || '');
        var outcome = ck ? confirmedMutationOutcomes[ck] : null;
        if (!outcome || outcome.epoch <= fetchStartEpoch) {
            patchedAll.push(item);
            return;
        }
        if (outcome.kind === 'removed' || outcome.kind === 'marked_clear') {
            // Confirmed deleted/cleared after this older snapshot was read — omit stale entry
            return;
        }
        if (outcome.kind === 'label_updated') {
            var clone = Object.assign({}, item);
            clone.personal_label = outcome.title;
            clone.title = outcome.title || clone.source_title || clone.title;
            patchedAll.push(clone);
            return;
        }
        patchedAll.push(item);
    });

    return recomputePayloadFromAllItems(
        patchedAll,
        cat,
        subj,
        incomingPayload.subjects || [],
        incomingPayload.curriculum_granularity_note || null
    );
}

function applyConfirmedMutationLocally(canonicalKey, outcome) {
    revisitMutationClock++;
    outcome.epoch = revisitMutationClock;
    confirmedMutationOutcomes[canonicalKey] = outcome;

    var allList = Array.isArray(currentPayload.all_items) ? currentPayload.all_items.slice() : [];
    var nextAll = [];
    allList.forEach(function(it) {
        if (String(it.canonical_key || '') !== canonicalKey) {
            nextAll.push(it);
            return;
        }
        if (outcome.kind === 'removed' || outcome.kind === 'marked_clear') {
            return;
        }
        if (outcome.kind === 'label_updated') {
            var updatedIt = Object.assign({}, it);
            updatedIt.personal_label = outcome.title;
            updatedIt.title = outcome.title || updatedIt.source_title || updatedIt.title;
            nextAll.push(updatedIt);
            return;
        }
        nextAll.push(it);
    });

    currentPayload = recomputePayloadFromAllItems(
        nextAll,
        activeCategory,
        activeSubject,
        currentPayload.subjects || [],
        currentPayload.curriculum_granularity_note || null
    );
    renderRevisitView();
}

function renderFilterControlsUI() {
    if (catInput) catInput.value = activeCategory;
    catPills.forEach(function(btn) {
        var c = btn.getAttribute('data-category') || 'all';
        var isAct = (c === activeCategory);
        btn.classList.toggle('active', isAct);
        btn.setAttribute('aria-pressed', isAct ? 'true' : 'false');
    });

    var counts = currentPayload.category_counts || { all: 0, saved: 0, unclear: 0, checks: 0 };
    ['all', 'saved', 'unclear', 'checks'].forEach(function(cKey) {
        var cntEl = document.getElementById('cnm-revisit-count-' + cKey);
        if (cntEl) cntEl.textContent = String(counts[cKey] || 0);
    });

    if (subjSelect && Array.isArray(currentPayload.subjects)) {
        var prevVal = activeSubject || 'all';
        subjSelect.innerHTML = '';
        var allOpt = document.createElement('option');
        allOpt.value = 'all';
        allOpt.textContent = 'All Subjects';
        if (prevVal === 'all') allOpt.selected = true;
        subjSelect.appendChild(allOpt);

        var matchedSubj = (prevVal === 'all');
        currentPayload.subjects.forEach(function(s) {
            var sk = String(s.key || '').toLowerCase();
            var opt = document.createElement('option');
            opt.value = sk;
            opt.textContent = String(s.name || sk) + ' (' + String(s.count || 0) + ')';
            if (sk === prevVal) {
                opt.selected = true;
                matchedSubj = true;
            }
            subjSelect.appendChild(opt);
        });
        if (!matchedSubj && prevVal !== 'all') {
            var customOpt = document.createElement('option');
            customOpt.value = prevVal;
            customOpt.textContent = prevVal + ' (0)';
            customOpt.selected = true;
            subjSelect.appendChild(customOpt);
        }
    }

    if (btnResetFilters) {
        btnResetFilters.style.display = (activeCategory !== 'all' || activeSubject !== 'all') ? 'inline-flex' : 'none';
    }
}

function buildRecoveryBoxElement(canonicalKey, pendingOp) {
    var box = document.createElement('div');
    box.className = 'cnm-revisit-inline-box is-recovery cnm-revisit-card-recovery';
    box.setAttribute('data-canonical-key', canonicalKey);

    var msgDiv = document.createElement('div');
    msgDiv.className = 'mini cnm-revisit-recovery-message';
    msgDiv.style.cssText = 'color: #F2B84B; margin-bottom: 8px; line-height: 1.45; overflow-wrap: anywhere; word-break: break-word; min-width: 0; max-width: 100%;';
    msgDiv.textContent = pendingOp.error_message || 'Action could not be confirmed due to a connection or server error. Your original request is preserved.';
    box.appendChild(msgDiv);

    var btnRow = document.createElement('div');
    btnRow.style.cssText = 'display: flex; gap: 8px; flex-wrap: wrap;';

    var isBusy = Boolean(inFlightOpsByCanonicalKey[canonicalKey]);

    var retryBtn = document.createElement('button');
    retryBtn.type = 'button';
    retryBtn.className = 'btn sm primary cnm-revisit-btn-retry-op';
    retryBtn.style.minHeight = '44px';
    retryBtn.disabled = isBusy;
    retryBtn.textContent = pendingOp.op_type === 'remove_bookmark'
        ? 'Retry remove'
        : (pendingOp.op_type === 'edit_label' ? 'Retry save label' : 'Retry update');
    retryBtn.addEventListener('click', function() {
        executePendingOperation(canonicalKey);
    });

    var reconcileBtn = document.createElement('button');
    reconcileBtn.type = 'button';
    reconcileBtn.className = 'btn sm cnm-revisit-btn-reconcile-op';
    reconcileBtn.style.minHeight = '44px';
    reconcileBtn.disabled = isBusy;
    reconcileBtn.textContent = 'Reconcile status';
    reconcileBtn.addEventListener('click', function() {
        reconcilePendingOperation(canonicalKey);
    });

    btnRow.appendChild(retryBtn);
    btnRow.appendChild(reconcileBtn);

    if (pendingOp.op_type === 'edit_label') {
        var copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'btn sm cnm-revisit-btn-copy-draft';
        copyBtn.style.minHeight = '44px';
        copyBtn.textContent = 'Copy label text';
        copyBtn.addEventListener('click', function() {
            var textToCopy = String(pendingOp.title || pendingOp.draft_title || '');
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(textToCopy).catch(function() {});
            } else {
                var ta = document.createElement('textarea');
                ta.value = textToCopy;
                document.body.appendChild(ta);
                ta.select();
                try { document.execCommand('copy'); } catch (err) {}
                document.body.removeChild(ta);
            }
            var origLabel = copyBtn.textContent;
            copyBtn.textContent = 'Copied!';
            setTimeout(function() {
                copyBtn.textContent = origLabel;
            }, 1500);
        });
        btnRow.appendChild(copyBtn);
    }

    box.appendChild(btnRow);
    return box;
}

function restoreFocusTo(canonicalKey, selector) {
    var doFocus = function() {
        var card = document.querySelector('.cnm-revisit-item-card[data-canonical-key="' + canonicalKey + '"]');
        if (!card) return;
        var targetBtn = card.querySelector(selector);
        if (targetBtn && typeof targetBtn.focus === 'function') {
            targetBtn.focus();
        }
    };
    doFocus();
    setTimeout(doFocus, 20);
}

function shouldShowRecoveryBox(canonicalKey, pendingOp) {
    if (!pendingOp) return false;
    return Boolean(pendingOp.needs_recovery || !inFlightOpsByCanonicalKey[canonicalKey]);
}

function renderOrphanedPendingRecoveries(renderedCanonicalKeys) {
    if (!orphanRecoveryListEl) return;
    orphanRecoveryListEl.innerHTML = '';
    var orphanKeys = Object.keys(pendingOpsByCanonicalKey).filter(function(ck) {
        return !renderedCanonicalKeys[ck] && shouldShowRecoveryBox(ck, pendingOpsByCanonicalKey[ck]);
    });
    if (!orphanKeys.length) {
        orphanRecoveryListEl.style.display = 'none';
        return;
    }
    orphanKeys.forEach(function(ck) {
        var op = pendingOpsByCanonicalKey[ck];
        var wrap = document.createElement('div');
        wrap.className = 'cnm-revisit-item-card cnm-revisit-orphan-recovery-card';
        wrap.setAttribute('data-canonical-key', ck);

        var titleLine = document.createElement('div');
        titleLine.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;';
        var st = document.createElement('strong');
        st.style.color = '#F4F7FC';
        st.textContent = 'Pending recovery: ' + String(op.item_title || ck);
        titleLine.appendChild(st);
        wrap.appendChild(titleLine);

        wrap.appendChild(buildRecoveryBoxElement(ck, op));
        orphanRecoveryListEl.appendChild(wrap);
    });
    orphanRecoveryListEl.style.display = 'flex';
}

function buildRevisitCardElement(item) {
    var canonicalKey = String(item.canonical_key || item.item_key || '');
    var itemKey = String(item.item_key || '');
    var cat = String(item.category || 'saved');
    var isUnavail = Boolean(item.is_source_unavailable);
    var isBusy = Boolean(inFlightOpsByCanonicalKey[canonicalKey]);

    var card = document.createElement('article');
    card.className = 'cnm-revisit-item-card'
        + (restoredItemKey && restoredItemKey === itemKey ? ' is-restored-target' : '')
        + (isUnavail ? ' is-source-unavailable' : '');
    card.id = 'cnm-revisit-card-' + itemKey;
    card.setAttribute('data-item-key', itemKey);
    card.setAttribute('data-canonical-key', canonicalKey);
    card.setAttribute('data-category', cat);
    card.setAttribute('data-subject-key', String(item.subject_key || ''));
    card.setAttribute('data-lesson-id', String(item.lesson_id || 0));
    card.setAttribute('data-source-status', String(item.source_status || 'available'));

    // Top badges row
    var topRow = document.createElement('div');
    topRow.style.cssText = 'display: flex; justify-content: space-between; align-items: center; gap: 8px; flex-wrap: wrap;';

    var leftBadges = document.createElement('div');
    leftBadges.style.cssText = 'display: flex; align-items: center; gap: 8px; flex-wrap: wrap;';

    var reasonPill = document.createElement('span');
    reasonPill.className = 'cnm-revisit-reason-pill is-' + cat;
    reasonPill.textContent = String(item.reason_badge || 'Revisit item');
    leftBadges.appendChild(reasonPill);

    if (isUnavail) {
        var unavailTag = document.createElement('span');
        unavailTag.className = 'tag cnm-revisit-unavailable-badge';
        unavailTag.style.cssText = 'border-color: rgba(240,179,107,0.6); color: #F0B36B; background: rgba(240,179,107,0.12); font-weight: 700;';
        unavailTag.textContent = item.source_status === 'removed' ? 'Source removed' : 'Source unavailable';
        leftBadges.appendChild(unavailTag);
    } else if (item.source_status === 'revised') {
        var revTag = document.createElement('span');
        revTag.className = 'tag gold';
        revTag.textContent = 'Source updated';
        leftBadges.appendChild(revTag);
    }

    if (cat === 'checks' && item.revision_schedule) {
        var rs = item.revision_schedule;
        var schedTag = document.createElement('span');
        schedTag.className = 'tag cnm-revisit-schedule-badge' + ((rs.is_overdue || rs.is_today) ? ' gold' : '');
        if (rs.is_scheduled && rs.relative_label) {
            schedTag.textContent = 'Revision Queue · ' + rs.relative_label;
        } else {
            schedTag.textContent = 'Not yet in Revision Queue';
        }
        leftBadges.appendChild(schedTag);
    }

    topRow.appendChild(leftBadges);

    var contextSpan = document.createElement('span');
    contextSpan.className = 'mini';
    contextSpan.style.cssText = 'color: #9FB0C7; font-size: 12.5px; font-weight: 600;';
    var ctxParts = [];
    if (item.subject_name) ctxParts.push(item.subject_name);
    if (item.chapter_title) ctxParts.push(item.chapter_title);
    contextSpan.textContent = ctxParts.join(' · ');
    topRow.appendChild(contextSpan);

    card.appendChild(topRow);

    // Title & lesson context
    var bodyDiv = document.createElement('div');
    bodyDiv.style.cssText = 'display: flex; flex-direction: column; gap: 4px; min-width: 0;';

    var h3 = document.createElement('h3');
    h3.className = 'cnm-revisit-card-title';
    h3.style.cssText = 'margin: 0; font-size: 17px; font-weight: 700; color: #F4F7FC; line-height: 1.35; overflow-wrap: anywhere; word-break: break-word; min-width: 0; max-width: 100%;';
    h3.textContent = String(item.title || item.lesson_title || 'Revisit item');
    bodyDiv.appendChild(h3);

    var subLine = document.createElement('div');
    subLine.className = 'mini cnm-revisit-card-subline';
    subLine.style.cssText = 'color: #BBC7D8; font-size: 13px; overflow-wrap: anywhere; word-break: break-word; min-width: 0; max-width: 100%;';
    var subText = 'Lesson: ' + String(item.lesson_title || '');
    if (cat === 'saved' && item.personal_label && item.source_title && item.personal_label !== item.source_title) {
        subText += ' · Source: ' + String(item.source_title);
    }
    subLine.textContent = subText;
    bodyDiv.appendChild(subLine);

    var whyP = document.createElement('p');
    whyP.className = 'mini cnm-revisit-why-text';
    whyP.style.cssText = 'margin: 4px 0 0 0; color: #9FB0C7; font-size: 13px; line-height: 1.45; overflow-wrap: anywhere; word-break: break-word; min-width: 0; max-width: 100%;';
    whyP.textContent = String(item.reason_text || '');
    bodyDiv.appendChild(whyP);

    if (item.note) {
        var noteBox = document.createElement('div');
        noteBox.className = 'mini cnm-revisit-private-note';
        noteBox.style.cssText = 'margin-top: 6px; padding: 8px 10px; border-radius: 8px; background: #070E1B; border: 1px solid #2B3B52; color: #BBC7D8; overflow-wrap: anywhere; word-break: break-word; min-width: 0; max-width: 100%; box-sizing: border-box;';
        noteBox.textContent = 'Note: ' + String(item.note);
        bodyDiv.appendChild(noteBox);
    }

    card.appendChild(bodyDiv);

    // Active-Recall Formula / Key Derivation Quick-Flip Rows
    var lessonHints = recallHintsByLesson[String(item.lesson_id || 0)] || [];
    var recallContainer = document.createElement('div');
    recallContainer.style.cssText = 'display: flex; flex-direction: column; gap: 6px; margin-top: 2px;';
    if (lessonHints.length > 0) {
        lessonHints.forEach(function(h, hIdx) {
            var sp = splitRevFormula(h.expression || '', h.name || '');
            var el = buildRecallItemElement(
                canonicalKey + '::h' + hIdx,
                sp.lhs,
                sp.rhs + (h.units ? (' [' + h.units + ']') : ''),
                !sp.isFormula && h.kind !== 'formula',
                false
            );
            recallContainer.appendChild(el);
        });
        card.appendChild(recallContainer);
    } else {
        var fallbackTarget = String(item.source_title || item.reason_text || item.lesson_title || 'Recall core formula & derivation steps');
        var fallbackEl = buildRecallItemElement(
            canonicalKey + '::fb',
            'Recall Check: ',
            fallbackTarget,
            true,
            true
        );
        recallContainer.appendChild(fallbackEl);
        card.appendChild(recallContainer);
    }

    // Source unavailable / revised honest notice banner
    if (item.source_status && item.source_status !== 'available' && item.source_status_message) {
        var srcNotice = document.createElement('div');
        srcNotice.className = 'cnm-revisit-source-unavailable-banner mini';
        srcNotice.style.cssText = 'padding: 10px 12px; border-radius: 8px; background: rgba(240,179,107,0.09); border: 1px solid rgba(240,179,107,0.40); color: #F0B36B; line-height: 1.45; overflow-wrap: anywhere; word-break: break-word; min-width: 0; max-width: 100%; box-sizing: border-box;';
        srcNotice.textContent = String(item.source_status_message);
        card.appendChild(srcNotice);
    }

    // Checks to revisit: strictly separate First Attempt vs Practice After Feedback
    if (cat === 'checks' && item.first_attempt) {
        var fa = item.first_attempt;
        var metricsGrid = document.createElement('div');
        metricsGrid.className = 'cnm-revisit-check-metrics';

        var firstCol = document.createElement('div');
        var firstHdr = document.createElement('div');
        firstHdr.className = 'mini';
        firstHdr.style.cssText = 'color: #9FB0C7; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 3px;';
        firstHdr.textContent = 'First Attempt (Recorded)';
        var firstVal = document.createElement('div');
        firstVal.className = 'cnm-revisit-first-attempt-summary';
        firstVal.style.cssText = 'color: #F4F7FC; font-size: 13.5px; font-weight: 700;';
        firstVal.textContent = String(fa.correct_count || 0) + '/' + String(fa.total_questions || 0)
            + ' correct (' + String(fa.score_percentage || 0) + '%)'
            + (fa.is_independent_first_attempt ? ' · Independent' : '');
        firstCol.appendChild(firstHdr);
        firstCol.appendChild(firstVal);
        metricsGrid.appendChild(firstCol);

        var retryCol = document.createElement('div');
        var retryHdr = document.createElement('div');
        retryHdr.className = 'mini';
        retryHdr.style.cssText = 'color: #9FB0C7; font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; margin-bottom: 3px;';
        retryHdr.textContent = 'Practice After Feedback';
        var retryVal = document.createElement('div');
        retryVal.className = 'cnm-revisit-practice-retry-summary';
        retryVal.style.cssText = 'color: #BBC7D8; font-size: 13.5px; font-weight: 600;';
        if (item.practice_retries_count > 0 && item.latest_practice_retry) {
            var lr = item.latest_practice_retry;
            retryVal.textContent = String(item.practice_retries_count) + ' '
                + (item.practice_retries_count === 1 ? 'retry' : 'retries')
                + ' · Latest: ' + String(lr.correct_count || 0) + '/' + String(lr.total_questions || 0)
                + ' (' + String(lr.score_percentage || 0) + '%)';
        } else {
            retryVal.textContent = 'No practice retries recorded';
        }
        retryCol.appendChild(retryHdr);
        retryCol.appendChild(retryVal);
        metricsGrid.appendChild(retryCol);

        card.appendChild(metricsGrid);
    }

    // Inline Personal Label Editor (Saved bookmarks only)
    if (cat === 'saved' && !isParentViewer && openInlineEditorByCanonicalKey[canonicalKey]) {
        var editState = openInlineEditorByCanonicalKey[canonicalKey];
        var editBox = document.createElement('div');
        editBox.className = 'cnm-revisit-inline-box cnm-revisit-label-editor';

        var inputId = 'cnm-revisit-label-input-' + itemKey;
        var lblEl = document.createElement('label');
        lblEl.className = 'mini';
        lblEl.htmlFor = inputId;
        lblEl.setAttribute('for', inputId);
        lblEl.style.cssText = 'display: block; color: #BBC7D8; font-weight: 600; margin-bottom: 6px;';
        lblEl.textContent = 'Personal bookmark label';
        editBox.appendChild(lblEl);

        var inpEl = document.createElement('input');
        inpEl.id = inputId;
        inpEl.type = 'text';
        inpEl.className = 'cnm-revisit-label-input';
        inpEl.maxLength = 140;
        var initialLabel = (editState.initial_title !== undefined)
            ? editState.initial_title
            : String(item.personal_label || item.title || '');
        if (editState.initial_title === undefined) {
            editState.initial_title = initialLabel;
        }
        if (editState.draft_title === undefined) {
            editState.draft_title = initialLabel;
        }
        inpEl.value = editState.draft_title;
        inpEl.style.cssText = 'width: 100%; min-height: 44px; padding: 8px 12px; border-radius: 8px; border: 1px solid #2B3B52; background: #111A2B; color: #F4F7FC; margin-bottom: 8px; box-sizing: border-box; font-size: 14px;';
        inpEl.addEventListener('input', function() {
            editState.draft_title = inpEl.value;
            if (editState.has_error && inpEl.value.trim().length > 0) {
                editState.has_error = false;
                errEl.style.display = 'none';
            }
        });
        editBox.appendChild(inpEl);

        var errEl = document.createElement('div');
        errEl.className = 'cnm-revisit-label-error mini';
        errEl.setAttribute('role', 'alert');
        errEl.style.cssText = 'color: #FCA5A5; font-size: 12.5px; margin-bottom: 8px; display: ' + (editState.has_error ? 'block' : 'none') + ';';
        errEl.textContent = editState.error_message || 'Please enter a bookmark label before saving.';
        editBox.appendChild(errEl);

        var editBtns = document.createElement('div');
        editBtns.style.cssText = 'display: flex; gap: 8px; flex-wrap: wrap;';

        var saveLblBtn = document.createElement('button');
        saveLblBtn.type = 'button';
        saveLblBtn.className = 'btn sm primary cnm-revisit-btn-save-label';
        saveLblBtn.style.minHeight = '44px';
        saveLblBtn.disabled = isBusy;
        saveLblBtn.textContent = isBusy ? 'Saving…' : 'Save label';
        saveLblBtn.addEventListener('click', function() {
            var nextTitle = inpEl.value.trim();
            if (!nextTitle) {
                editState.has_error = true;
                editState.error_message = 'Please enter a bookmark label before saving.';
                errEl.textContent = editState.error_message;
                errEl.style.display = 'block';
                inpEl.focus();
                return;
            }
            startBookmarkLabelUpdate(item, nextTitle);
        });

        var cancelLblBtn = document.createElement('button');
        cancelLblBtn.type = 'button';
        cancelLblBtn.className = 'btn sm cnm-revisit-btn-cancel-label';
        cancelLblBtn.style.minHeight = '44px';
        cancelLblBtn.disabled = isBusy;
        cancelLblBtn.textContent = 'Cancel';
        cancelLblBtn.addEventListener('click', function() {
            var isModified = (inpEl.value.trim() !== (editState.initial_title || '').trim());
            if (isModified && !editState.confirm_discard) {
                editState.confirm_discard = true;
                renderRevisitView();
                return;
            }
            delete openInlineEditorByCanonicalKey[canonicalKey];
            renderRevisitView();
            restoreFocusTo(canonicalKey, '.cnm-revisit-btn-edit-label');
        });

        editBtns.appendChild(saveLblBtn);
        editBtns.appendChild(cancelLblBtn);
        editBox.appendChild(editBtns);

        if (editState.confirm_discard) {
            var discardBox = document.createElement('div');
            discardBox.className = 'cnm-revisit-discard-confirm';
            discardBox.style.cssText = 'margin-top: 10px; padding: 10px 12px; border-radius: 8px; background: rgba(239,68,68,0.08); border: 1px solid rgba(248,113,113,0.4); display: flex; flex-direction: column; gap: 8px;';

            var discardMsg = document.createElement('div');
            discardMsg.className = 'mini';
            discardMsg.style.cssText = 'color: #FCA5A5; font-weight: 600;';
            discardMsg.textContent = 'Discard unsaved changes to your bookmark label?';
            discardBox.appendChild(discardMsg);

            var discardBtns = document.createElement('div');
            discardBtns.style.cssText = 'display: flex; gap: 8px; flex-wrap: wrap;';

            var confirmDiscardBtn = document.createElement('button');
            confirmDiscardBtn.type = 'button';
            confirmDiscardBtn.className = 'btn sm primary cnm-revisit-btn-confirm-discard';
            confirmDiscardBtn.style.cssText = 'min-height: 44px; background: #EF4444; border-color: #EF4444; color: #FFFFFF; font-weight: 700;';
            confirmDiscardBtn.textContent = 'Discard changes';
            confirmDiscardBtn.addEventListener('click', function() {
                var afterAction = editState.pending_action_after_discard;
                delete openInlineEditorByCanonicalKey[canonicalKey];
                if (afterAction === 'remove') {
                    openRemoveConfirmByCanonicalKey[canonicalKey] = true;
                }
                renderRevisitView();
                if (afterAction !== 'remove') {
                    restoreFocusTo(canonicalKey, '.cnm-revisit-btn-edit-label');
                }
            });

            var keepEditingBtn = document.createElement('button');
            keepEditingBtn.type = 'button';
            keepEditingBtn.className = 'btn sm cnm-revisit-btn-keep-editing';
            keepEditingBtn.style.minHeight = '44px';
            keepEditingBtn.textContent = 'Keep editing';
            keepEditingBtn.addEventListener('click', function() {
                editState.confirm_discard = false;
                editState.pending_action_after_discard = null;
                renderRevisitView();
            });

            discardBtns.appendChild(confirmDiscardBtn);
            discardBtns.appendChild(keepEditingBtn);
            discardBox.appendChild(discardBtns);
            editBox.appendChild(discardBox);
        }

        card.appendChild(editBox);
    }

    // Inline Destructive Removal Confirmation (Saved bookmarks only)
    if (cat === 'saved' && !isParentViewer && openRemoveConfirmByCanonicalKey[canonicalKey]) {
        var confirmBox = document.createElement('div');
        confirmBox.className = 'cnm-revisit-inline-box is-confirm-danger cnm-revisit-remove-confirm';

        var confMsg = document.createElement('div');
        confMsg.className = 'mini';
        confMsg.style.cssText = 'color: #FCA5A5; font-weight: 600; margin-bottom: 8px; line-height: 1.45;';
        confMsg.textContent = 'Remove this saved reference from your canonical bookmarks and My Revisit List?';
        confirmBox.appendChild(confMsg);

        var confBtns = document.createElement('div');
        confBtns.style.cssText = 'display: flex; gap: 8px; flex-wrap: wrap;';

        var confirmRemoveBtn = document.createElement('button');
        confirmRemoveBtn.type = 'button';
        confirmRemoveBtn.className = 'btn sm primary cnm-revisit-btn-confirm-remove';
        confirmRemoveBtn.style.cssText = 'min-height: 44px; background: #EF4444; border-color: #EF4444; color: #FFFFFF; font-weight: 700;';
        confirmRemoveBtn.disabled = isBusy;
        confirmRemoveBtn.textContent = isBusy ? 'Removing…' : 'Confirm remove';
        confirmRemoveBtn.addEventListener('click', function() {
            startBookmarkRemoval(item);
        });

        var cancelRemoveBtn = document.createElement('button');
        cancelRemoveBtn.type = 'button';
        cancelRemoveBtn.className = 'btn sm cnm-revisit-btn-cancel-remove';
        cancelRemoveBtn.style.minHeight = '44px';
        cancelRemoveBtn.disabled = isBusy;
        cancelRemoveBtn.textContent = 'Cancel';
        cancelRemoveBtn.addEventListener('click', function() {
            delete openRemoveConfirmByCanonicalKey[canonicalKey];
            renderRevisitView();
            restoreFocusTo(canonicalKey, '.cnm-revisit-btn-remove-saved');
        });

        confBtns.appendChild(confirmRemoveBtn);
        confBtns.appendChild(cancelRemoveBtn);
        confirmBox.appendChild(confBtns);
        card.appendChild(confirmBox);
    }

    // Pending Recovery Box (shown after failure/lost response or when restored on reload)
    if (shouldShowRecoveryBox(canonicalKey, pendingOpsByCanonicalKey[canonicalKey])) {
        card.appendChild(buildRecoveryBoxElement(canonicalKey, pendingOpsByCanonicalKey[canonicalKey]));
    }

    // Card Footer Actions
    var actionsRow = document.createElement('div');
    actionsRow.className = 'cnm-revisit-card-actions';

    var leftAct = document.createElement('div');
    leftAct.style.cssText = 'display: flex; align-items: center; gap: 8px; flex-wrap: wrap;';

    var targetHref = buildReturnUrlForItem(item);
    if (targetHref) {
        var openLink = document.createElement('a');
        openLink.href = targetHref;
        openLink.className = 'btn primary cnm-revisit-open-btn';
        openLink.textContent = String(item.open_label || 'Open in lesson →');
        leftAct.appendChild(openLink);
    } else {
        var disabledBtn = document.createElement('button');
        disabledBtn.type = 'button';
        disabledBtn.className = 'btn cnm-revisit-unavailable-open-btn';
        disabledBtn.disabled = true;
        disabledBtn.style.opacity = '0.6';
        disabledBtn.textContent = 'Source unavailable';
        leftAct.appendChild(disabledBtn);

        if (item.lesson_fallback_url) {
            var fallbackLink = document.createElement('a');
            fallbackLink.href = String(item.lesson_fallback_url);
            fallbackLink.className = 'btn cnm-revisit-lesson-fallback-btn';
            fallbackLink.textContent = 'Open lesson workspace';
            leftAct.appendChild(fallbackLink);
        }
    }
    actionsRow.appendChild(leftAct);

    var rightAct = document.createElement('div');
    rightAct.style.cssText = 'display: flex; align-items: center; gap: 8px; flex-wrap: wrap;';

    if (!isParentViewer) {
        if (cat === 'saved') {
            if (item.can_edit_label !== false) {
                var editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'btn cnm-revisit-btn-edit-label';
                editBtn.disabled = isBusy;
                editBtn.textContent = 'Edit label';
                editBtn.addEventListener('click', function() {
                    delete openRemoveConfirmByCanonicalKey[canonicalKey];
                    var initialLbl = String(item.personal_label || item.title || '');
                    openInlineEditorByCanonicalKey[canonicalKey] = {
                        initial_title: initialLbl,
                        draft_title: initialLbl,
                        confirm_discard: false,
                        has_error: false
                    };
                    renderRevisitView();
                });
                rightAct.appendChild(editBtn);
            }
            if (item.can_remove !== false) {
                var remBtn = document.createElement('button');
                remBtn.type = 'button';
                remBtn.className = 'btn cnm-revisit-btn-remove-saved';
                remBtn.disabled = isBusy;
                remBtn.textContent = 'Remove';
                remBtn.addEventListener('click', function() {
                    var ed = openInlineEditorByCanonicalKey[canonicalKey];
                    if (ed) {
                        var isMod = (ed.draft_title !== undefined && ed.draft_title.trim() !== (ed.initial_title || '').trim());
                        if (isMod) {
                            ed.confirm_discard = true;
                            ed.pending_action_after_discard = 'remove';
                            renderRevisitView();
                            return;
                        }
                        delete openInlineEditorByCanonicalKey[canonicalKey];
                    }
                    openRemoveConfirmByCanonicalKey[canonicalKey] = true;
                    renderRevisitView();
                });
                rightAct.appendChild(remBtn);
            }
        } else if (cat === 'unclear' && item.can_update_understanding !== false) {
            var clearBtn = document.createElement('button');
            clearBtn.type = 'button';
            clearBtn.className = 'btn cnm-revisit-btn-mark-clear';
            clearBtn.disabled = isBusy;
            clearBtn.textContent = isBusy ? 'Updating…' : '✓ Mark Clear to me';
            clearBtn.addEventListener('click', function() {
                startMarkConceptClear(item);
            });
            rightAct.appendChild(clearBtn);
        }
    }

    actionsRow.appendChild(rightAct);
    card.appendChild(actionsRow);

    return card;
}

function renderRevisitView() {
    renderFilterControlsUI();

    var totalUnfiltered = parseInt(currentPayload.total_unfiltered || 0, 10);
    var filteredCount = parseInt(currentPayload.filtered_count || 0, 10);
    var items = Array.isArray(currentPayload.items) ? currentPayload.items : [];

    rootEl.setAttribute('data-revisit-status', currentStatus);
    rootEl.setAttribute('data-active-category', activeCategory);
    rootEl.setAttribute('data-active-subject', activeSubject);
    rootEl.setAttribute('data-total-unfiltered', String(totalUnfiltered));
    rootEl.setAttribute('data-filtered-count', String(filteredCount));

    if (totalSummaryPill) {
        totalSummaryPill.textContent = String(totalUnfiltered) + ' ' + (totalUnfiltered === 1 ? 'revisit item' : 'revisit items');
    }

    if (loadingBox) loadingBox.style.display = 'none';

    if (currentStatus === 'query_failure') {
        rootEl.setAttribute('data-revisit-state', 'query_failure');
        if (errorBox) errorBox.style.display = 'block';
        if (emptyListBox) emptyListBox.style.display = 'none';
        if (noMatchesBox) noMatchesBox.style.display = 'none';
        if (resultsBar) resultsBar.style.display = 'none';
        if (itemsContainer) itemsContainer.style.display = 'none';
        if (granularityNoteBox) granularityNoteBox.style.display = 'none';
        renderOrphanedPendingRecoveries({});
        return;
    }

    if (errorBox) errorBox.style.display = 'none';

    var gNote = currentPayload.curriculum_granularity_note || '';
    if (granularityNoteBox) {
        if (gNote) {
            if (granularityNoteText) granularityNoteText.textContent = gNote;
            granularityNoteBox.style.display = 'block';
        } else {
            granularityNoteBox.style.display = 'none';
        }
    }

    if (totalUnfiltered === 0) {
        rootEl.setAttribute('data-revisit-state', 'empty_list');
        if (emptyListBox) emptyListBox.style.display = 'block';
        if (noMatchesBox) noMatchesBox.style.display = 'none';
        if (resultsBar) resultsBar.style.display = 'none';
        if (itemsContainer) {
            itemsContainer.innerHTML = '';
            itemsContainer.style.display = 'none';
        }
        renderOrphanedPendingRecoveries({});
        return;
    }

    if (emptyListBox) emptyListBox.style.display = 'none';

    if (filteredCount === 0) {
        rootEl.setAttribute('data-revisit-state', 'no_matches');
        if (noMatchesDetail) {
            noMatchesDetail.textContent = 'You have ' + String(totalUnfiltered) + ' '
                + (totalUnfiltered === 1 ? 'item' : 'items')
                + ' in My Revisit List overall, none matching the current category and subject filter combination.';
        }
        if (noMatchesBox) noMatchesBox.style.display = 'block';
        if (resultsBar) resultsBar.style.display = 'none';
        if (itemsContainer) {
            itemsContainer.innerHTML = '';
            itemsContainer.style.display = 'none';
        }
        renderOrphanedPendingRecoveries({});
        return;
    }

    rootEl.setAttribute('data-revisit-state', 'ready');
    if (noMatchesBox) noMatchesBox.style.display = 'none';
    if (resultsBar) resultsBar.style.display = 'flex';
    if (resultsSummary) {
        var hasFilt = (activeCategory !== 'all' || activeSubject !== 'all');
        resultsSummary.innerHTML = 'Showing <strong class="cnm-u-color-primary">' + String(filteredCount) + '</strong> '
            + (filteredCount === 1 ? 'item' : 'items')
            + (hasFilt ? (' matching your active filters (out of ' + String(totalUnfiltered) + ' total)') : '');
    }

    var renderedCanonicalMap = {};
    if (itemsContainer) {
        itemsContainer.innerHTML = '';
        items.forEach(function(item) {
            var ck = String(item.canonical_key || item.item_key || '');
            renderedCanonicalMap[ck] = true;
            itemsContainer.appendChild(buildRevisitCardElement(item));
        });
        itemsContainer.style.display = 'flex';
    }

    renderOrphanedPendingRecoveries(renderedCanonicalMap);
    syncRevisitOcclusionDom();
}

function fetchRevisitList(nextCategory, nextSubject, preserveRestoredKey) {
    activeCategory = nextCategory || 'all';
    activeSubject = nextSubject || 'all';
    if (!preserveRestoredKey) {
        restoredItemKey = '';
        if (restoredBanner) restoredBanner.style.display = 'none';
    }

    renderFilterControlsUI();
    syncUrlWithActiveFilters(activeCategory, activeSubject, preserveRestoredKey ? restoredItemKey : '');

    var mySeq = ++revisitQuerySeq;
    var fetchStartEpoch = revisitMutationClock;

    if (loadingBox) loadingBox.style.display = 'block';
    if (errorBox) errorBox.style.display = 'none';

    var params = new URLSearchParams();
    params.set('category', activeCategory);
    params.set('subject', activeSubject);
    if (isPreviewMode) params.set('preview', '1');
    params.set('_t', String(Date.now()));

    return fetch('/wp-json/cnm-dashboard/v1/courses/revisit?' + params.toString(), {
        method: 'GET',
        headers: { 'X-WP-Nonce': restNonce }
    })
    .then(function(res) {
        return res.json().catch(function() { return {}; }).then(function(d) {
            return { ok: res.ok, status: res.status, data: d };
        });
    })
    .then(function(r) {
        if (mySeq !== revisitQuerySeq) {
            // Stale older response ignored — latest query stays authoritative
            return;
        }
        if (r.ok && r.data && r.data.success && r.data.revisit) {
            currentStatus = 'ok';
            currentPayload = applyConfirmedOutcomesToSnapshot(r.data.revisit, fetchStartEpoch);
            activeCategory = (currentPayload.active_filters && currentPayload.active_filters.category) || activeCategory;
            activeSubject = (currentPayload.active_filters && currentPayload.active_filters.subject) || activeSubject;
            renderRevisitView();
        } else {
            currentStatus = 'query_failure';
            renderRevisitView();
        }
    })
    .catch(function() {
        if (mySeq !== revisitQuerySeq) {
            return;
        }
        currentStatus = 'query_failure';
        renderRevisitView();
    });
}

// -------------------------------------------------------------------------
// Authoritative Mutations + Retry & Canonical Reconciliation
// -------------------------------------------------------------------------

function startBookmarkLabelUpdate(item, nextTitle) {
    var ck = String(item.canonical_key || '');
    if (!ck || inFlightOpsByCanonicalKey[ck]) return;

    delete openInlineEditorByCanonicalKey[ck];
    var op = {
        op_type: 'edit_label',
        canonical_key: ck,
        item_key: item.item_key,
        item_title: item.title,
        lesson_id: parseInt(item.lesson_id || 0, 10),
        bookmark_id: parseInt(item.bookmark_id || 0, 10),
        title: nextTitle,
        error_message: ''
    };
    setPendingOp(ck, op);
    executePendingOperation(ck);
}

function startBookmarkRemoval(item) {
    var ck = String(item.canonical_key || '');
    if (!ck || inFlightOpsByCanonicalKey[ck]) return;

    delete openRemoveConfirmByCanonicalKey[ck];
    var op = {
        op_type: 'remove_bookmark',
        canonical_key: ck,
        item_key: item.item_key,
        item_title: item.title,
        lesson_id: parseInt(item.lesson_id || 0, 10),
        bookmark_id: parseInt(item.bookmark_id || 0, 10),
        resource_key: item.resource_key || '',
        error_message: ''
    };
    setPendingOp(ck, op);
    executePendingOperation(ck);
}

function startMarkConceptClear(item) {
    var ck = String(item.canonical_key || '');
    if (!ck || inFlightOpsByCanonicalKey[ck]) return;

    var op = {
        op_type: 'mark_clear',
        canonical_key: ck,
        item_key: item.item_key,
        item_title: item.title,
        lesson_id: parseInt(item.lesson_id || 0, 10),
        action_id: 'rev_clear_' + String(studentId) + '_' + String(item.lesson_id || 0) + '_' + Date.now() + '_' + Math.random().toString(36).slice(2, 7),
        state: 'clear_to_me',
        error_message: ''
    };
    setPendingOp(ck, op);
    executePendingOperation(ck);
}

function executePendingOperation(canonicalKey) {
    var op = pendingOpsByCanonicalKey[canonicalKey];
    if (!op || inFlightOpsByCanonicalKey[canonicalKey]) return;

    inFlightOpsByCanonicalKey[canonicalKey] = true;
    renderRevisitView();

    var url = '';
    var fetchOpts = { headers: { 'X-WP-Nonce': restNonce } };

    if (op.op_type === 'edit_label') {
        url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + op.lesson_id + '/bookmarks/' + op.bookmark_id + (isPreviewMode ? '?preview=1' : '');
        fetchOpts.method = 'POST';
        fetchOpts.headers['Content-Type'] = 'application/json';
        fetchOpts.body = JSON.stringify({ title: op.title });
    } else if (op.op_type === 'remove_bookmark') {
        url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + op.lesson_id + '/bookmarks/' + op.bookmark_id + (isPreviewMode ? '?preview=1' : '');
        fetchOpts.method = 'DELETE';
    } else if (op.op_type === 'mark_clear') {
        url = '/wp-json/cnm-dashboard/v1/courses/lessons/' + op.lesson_id + '/understanding' + (isPreviewMode ? '?preview=1' : '');
        fetchOpts.method = 'POST';
        fetchOpts.headers['Content-Type'] = 'application/json';
        fetchOpts.body = JSON.stringify({ state: 'clear_to_me', action_id: op.action_id });
    }

    fetch(url, fetchOpts)
    .then(function(res) {
        return res.json().catch(function() { return {}; }).then(function(d) {
            return { ok: res.ok, status: res.status, data: d };
        });
    })
    .then(function(r) {
        delete inFlightOpsByCanonicalKey[canonicalKey];

        if (op.op_type === 'edit_label') {
            if (r.ok && r.data && r.data.success && r.data.bookmark) {
                delete openInlineEditorByCanonicalKey[canonicalKey];
                setPendingOp(canonicalKey, null);
                var confirmedTitle = String(r.data.bookmark.title || op.title);
                applyConfirmedMutationLocally(canonicalKey, {
                    kind: 'label_updated',
                    title: confirmedTitle
                });
                showGlobalFeedback('✓ Saved bookmark label updated to "' + confirmedTitle + '".');
                return;
            }
            op.needs_recovery = true;
            op.error_message = (r.data && r.data.message) ? r.data.message : 'Label update could not be confirmed. Retry or reconcile status.';
            setPendingOp(canonicalKey, op);
            renderRevisitView();
            return;
        }

        if (op.op_type === 'remove_bookmark') {
            if (r.ok && r.data && r.data.success) {
                delete openRemoveConfirmByCanonicalKey[canonicalKey];
                setPendingOp(canonicalKey, null);
                applyConfirmedMutationLocally(canonicalKey, { kind: 'removed' });
                showGlobalFeedback('✓ Saved reference removed from bookmarks and My Revisit List.');
                return;
            }
            op.needs_recovery = true;
            op.error_message = (r.data && r.data.message) ? r.data.message : 'Bookmark removal could not be confirmed. Retry or reconcile status.';
            setPendingOp(canonicalKey, op);
            renderRevisitView();
            return;
        }

        if (op.op_type === 'mark_clear') {
            if (r.ok && r.data && r.data.success && r.data.understanding) {
                var respUnd = r.data.understanding;
                var respRec = respUnd.reconciled_action;
                if (respUnd.state === 'clear_to_me') {
                    setPendingOp(canonicalKey, null);
                    applyConfirmedMutationLocally(canonicalKey, { kind: 'marked_clear' });
                    showGlobalFeedback('✓ Marked Clear to me and removed from Still unclear.');
                    return;
                }
                if (respUnd.state === 'still_unclear' && (r.data.idempotent_replay || respUnd.idempotent_replay || r.data.superseded || respUnd.superseded || (respRec && respRec.superseded))) {
                    setPendingOp(canonicalKey, null);
                    delete confirmedMutationOutcomes[canonicalKey];
                    renderRevisitView();
                    showGlobalFeedback('✓ Reconciled: your earlier Clear to me update was superseded by a newer Still unclear report.');
                    fetchRevisitList(activeCategory, activeSubject, false);
                    return;
                }
            }
            op.needs_recovery = true;
            op.error_message = (r.data && r.data.message) ? r.data.message : 'Understanding update could not be confirmed. Retry or reconcile status.';
            setPendingOp(canonicalKey, op);
            renderRevisitView();
        }
    })
    .catch(function() {
        delete inFlightOpsByCanonicalKey[canonicalKey];
        op.needs_recovery = true;
        op.error_message = 'Network interruption before confirmation. Your pending request is preserved — retry or reconcile status.';
        setPendingOp(canonicalKey, op);
        renderRevisitView();
    });
}

function reconcilePendingOperation(canonicalKey) {
    var op = pendingOpsByCanonicalKey[canonicalKey];
    if (!op || inFlightOpsByCanonicalKey[canonicalKey]) return;

    op.needs_recovery = true;
    inFlightOpsByCanonicalKey[canonicalKey] = true;
    renderRevisitView();

    if (op.op_type === 'mark_clear') {
        var undUrl = '/wp-json/cnm-dashboard/v1/courses/lessons/' + op.lesson_id + '/understanding?reconcile_action_id='
            + encodeURIComponent(op.action_id || '') + (isPreviewMode ? '&preview=1' : '') + '&_t=' + Date.now();
        fetch(undUrl, { method: 'GET', headers: { 'X-WP-Nonce': restNonce } })
        .then(function(res) {
            return res.json().catch(function() { return {}; }).then(function(d) {
                return { ok: res.ok, status: res.status, data: d };
            });
        })
        .then(function(r) {
            delete inFlightOpsByCanonicalKey[canonicalKey];
            if (!r.ok || !r.data || !r.data.success || !r.data.understanding) {
                op.error_message = 'Could not reconcile server status right now. Your pending update remains available.';
                setPendingOp(canonicalKey, op);
                renderRevisitView();
                return;
            }
            var u = r.data.understanding;
            var rec = u.reconciled_action;
            if (u.state === 'clear_to_me') {
                setPendingOp(canonicalKey, null);
                applyConfirmedMutationLocally(canonicalKey, { kind: 'marked_clear' });
                showGlobalFeedback('✓ Reconciled: concept was already marked Clear to me.');
            } else if (u.state === 'still_unclear' && rec && rec.reconciled && (rec.superseded || rec.is_current === false)) {
                setPendingOp(canonicalKey, null);
                delete confirmedMutationOutcomes[canonicalKey];
                renderRevisitView();
                showGlobalFeedback('✓ Reconciled: your earlier Clear to me update was superseded by a newer Still unclear report.');
                fetchRevisitList(activeCategory, activeSubject, false);
            } else {
                op.error_message = 'Server checked: concept is still marked Still unclear. Click Retry update to complete.';
                setPendingOp(canonicalKey, op);
                renderRevisitView();
            }
        })
        .catch(function() {
            delete inFlightOpsByCanonicalKey[canonicalKey];
            op.error_message = 'Network error while reconciling status. Your pending update remains available.';
            setPendingOp(canonicalKey, op);
            renderRevisitView();
        });
        return;
    }

    // Reconcile bookmark removal or label edit against authoritative GET /courses/revisit (works for both published & unpublished lessons!)
    var revUrl = '/wp-json/cnm-dashboard/v1/courses/revisit?category=' + encodeURIComponent(activeCategory)
        + '&subject=' + encodeURIComponent(activeSubject)
        + (isPreviewMode ? '&preview=1' : '')
        + '&_t=' + Date.now();

    fetch(revUrl, { method: 'GET', headers: { 'X-WP-Nonce': restNonce } })
    .then(function(res) {
        return res.json().catch(function() { return {}; }).then(function(d) {
            return { ok: res.ok, status: res.status, data: d };
        });
    })
    .then(function(r) {
        delete inFlightOpsByCanonicalKey[canonicalKey];
        if (!r.ok || !r.data || !r.data.success || !r.data.revisit) {
            op.error_message = 'Could not verify server bookmark status right now. Your pending recovery remains available.';
            setPendingOp(canonicalKey, op);
            renderRevisitView();
            return;
        }

        var serverAll = Array.isArray(r.data.revisit.all_items) ? r.data.revisit.all_items : [];
        var matched = null;
        for (var i = 0; i < serverAll.length; i++) {
            if (String(serverAll[i].canonical_key || '') === canonicalKey || parseInt(serverAll[i].bookmark_id || 0, 10) === op.bookmark_id) {
                matched = serverAll[i];
                break;
            }
        }

        if (op.op_type === 'remove_bookmark') {
            if (!matched) {
                delete openRemoveConfirmByCanonicalKey[canonicalKey];
                setPendingOp(canonicalKey, null);
                applyConfirmedMutationLocally(canonicalKey, { kind: 'removed' });
                showGlobalFeedback('✓ Reconciled: saved reference was already removed on the server.');
            } else {
                op.error_message = 'Server checked: saved reference is still present. Click Retry remove to delete it.';
                setPendingOp(canonicalKey, op);
                renderRevisitView();
            }
        } else if (op.op_type === 'edit_label') {
            if (matched && String(matched.personal_label || matched.title || '') === String(op.title || '')) {
                delete openInlineEditorByCanonicalKey[canonicalKey];
                setPendingOp(canonicalKey, null);
                applyConfirmedMutationLocally(canonicalKey, { kind: 'label_updated', title: op.title });
                showGlobalFeedback('✓ Reconciled: bookmark label was already saved.');
            } else {
                op.error_message = 'Server checked: new label has not been saved yet. Click Retry save label to apply it.';
                setPendingOp(canonicalKey, op);
                renderRevisitView();
            }
        }
    })
    .catch(function() {
        delete inFlightOpsByCanonicalKey[canonicalKey];
        op.error_message = 'Network error while reconciling bookmark status. Your pending recovery remains available.';
        setPendingOp(canonicalKey, op);
        renderRevisitView();
    });
}

// -------------------------------------------------------------------------
// Bind Filter & Recovery UI Events
// -------------------------------------------------------------------------
catPills.forEach(function(btn) {
    btn.addEventListener('click', function() {
        var nextCat = btn.getAttribute('data-category') || 'all';
        if (nextCat === activeCategory && currentStatus === 'ok') return;
        fetchRevisitList(nextCat, activeSubject, false);
    });
});

if (subjSelect) {
    subjSelect.addEventListener('change', function() {
        var nextSubj = subjSelect.value || 'all';
        fetchRevisitList(activeCategory, nextSubj, false);
    });
}

if (filterForm) {
    filterForm.addEventListener('submit', function(e) {
        e.preventDefault();
        fetchRevisitList(activeCategory, subjSelect ? (subjSelect.value || 'all') : activeSubject, false);
    });
}

if (btnResetFilters) {
    btnResetFilters.addEventListener('click', function() {
        fetchRevisitList('all', 'all', false);
    });
}

if (btnClearFiltersNoMatch) {
    btnClearFiltersNoMatch.addEventListener('click', function() {
        fetchRevisitList('all', 'all', false);
    });
}

if (btnRetryQuery) {
    btnRetryQuery.addEventListener('click', function() {
        fetchRevisitList(activeCategory, activeSubject, Boolean(restoredItemKey));
    });
}

if (btnDismissRestored) {
    btnDismissRestored.addEventListener('click', function() {
        restoredItemKey = '';
        if (restoredBanner) restoredBanner.style.display = 'none';
        syncUrlWithActiveFilters(activeCategory, activeSubject, '');
        renderRevisitView();
    });
}

// Keyboard navigation: Escape key dismissal for remove confirm and label editor with focus restoration
document.addEventListener('keydown', function(e) {
    if (e.key !== 'Escape' && e.code !== 'Escape') return;

    // 1. Check if any remove confirmation is open
    var removeKeys = Object.keys(openRemoveConfirmByCanonicalKey);
    for (var i = 0; i < removeKeys.length; i++) {
        var rck = removeKeys[i];
        if (openRemoveConfirmByCanonicalKey[rck]) {
            delete openRemoveConfirmByCanonicalKey[rck];
            renderRevisitView();
            restoreFocusTo(rck, '.cnm-revisit-btn-remove-saved');
            return;
        }
    }

    // 2. Check if any label editor is open
    var editorKeys = Object.keys(openInlineEditorByCanonicalKey);
    for (var j = 0; j < editorKeys.length; j++) {
        var eck = editorKeys[j];
        var ed = openInlineEditorByCanonicalKey[eck];
        if (ed) {
            var isModified = (ed.draft_title !== undefined && ed.draft_title.trim() !== (ed.initial_title || '').trim());
            if (ed.confirm_discard) {
                ed.confirm_discard = false;
                ed.pending_action_after_discard = null;
                renderRevisitView();
                return;
            }
            if (isModified) {
                ed.confirm_discard = true;
                renderRevisitView();
                return;
            }
            delete openInlineEditorByCanonicalKey[eck];
            renderRevisitView();
            restoreFocusTo(eck, '.cnm-revisit-btn-edit-label');
            return;
        }
    }
});

// Active-Recall Occlusion Toggle, Verdict Counters & Delegated Clicks
var revOcclusionBar = document.getElementById('cnm-revisit-occlusion-bar');
var revToggleOcclusionBtn = document.getElementById('cnm-revisit-btn-toggle-occlusion');
var revOcclusionStatePill = document.getElementById('cnm-revisit-occlusion-state-pill');
var revGotItCountEl = document.getElementById('cnm-revisit-got-it-count');
var revReviewAgainCountEl = document.getElementById('cnm-revisit-review-again-count');
var revResetOcclusionBtn = document.getElementById('cnm-revisit-btn-reset-occlusion');

function syncRevisitOcclusionDom() {
    var active = Boolean(revOcclusionState.active);
    rootEl.classList.toggle('is-occlusion-active', active);
    if (revOcclusionBar) revOcclusionBar.classList.toggle('is-active', active);
    if (revToggleOcclusionBtn) {
        revToggleOcclusionBtn.classList.toggle('is-active', active);
        revToggleOcclusionBtn.setAttribute('aria-checked', active ? 'true' : 'false');
    }
    if (revOcclusionStatePill) {
        revOcclusionStatePill.textContent = active ? 'ACTIVE' : 'OFF';
        revOcclusionStatePill.className = 'cnm-rcx-roi-badge ' + (active ? 'is-emerald' : 'is-cyan');
    }

    var gotC = 0;
    var revC = 0;
    Object.keys(revOcclusionState.verdicts).forEach(function(k) {
        if (revOcclusionState.verdicts[k] === 'got_it') gotC++;
        else if (revOcclusionState.verdicts[k] === 'review_again') revC++;
    });
    if (revGotItCountEl) revGotItCountEl.textContent = String(gotC);
    if (revReviewAgainCountEl) revReviewAgainCountEl.textContent = String(revC);

    rootEl.querySelectorAll('.cnm-rcx-recall-item').forEach(function(itemEl) {
        var rKey = itemEl.getAttribute('data-recall-key') || '';
        var isRev = Boolean(rKey && revOcclusionState.revealed[rKey]);
        var v = rKey ? (revOcclusionState.verdicts[rKey] || '') : '';
        itemEl.classList.toggle('is-revealed', isRev);
        var gBtn = itemEl.querySelector('.cnm-rcx-btn-got-it');
        var aBtn = itemEl.querySelector('.cnm-rcx-btn-review-again');
        if (gBtn) gBtn.classList.toggle('is-selected', v === 'got_it');
        if (aBtn) aBtn.classList.toggle('is-selected', v === 'review_again');
    });
}

if (revToggleOcclusionBtn) {
    revToggleOcclusionBtn.addEventListener('click', function() {
        revOcclusionState.active = !revOcclusionState.active;
        saveRevOcclusionState();
        syncRevisitOcclusionDom();
    });
}

if (revResetOcclusionBtn) {
    revResetOcclusionBtn.addEventListener('click', function() {
        revOcclusionState.revealed = {};
        revOcclusionState.verdicts = {};
        saveRevOcclusionState();
        syncRevisitOcclusionDom();
    });
}

rootEl.addEventListener('click', function(e) {
    var revealPill = e.target.closest('.cnm-rcx-reveal-pill');
    if (revealPill) {
        var rItem = revealPill.closest('.cnm-rcx-recall-item');
        if (rItem) {
            var rKey = rItem.getAttribute('data-recall-key') || '';
            if (rKey) {
                revOcclusionState.revealed[rKey] = true;
                saveRevOcclusionState();
            }
            rItem.classList.add('is-revealed');
        }
        return;
    }

    var gotBtn = e.target.closest('.cnm-rcx-btn-got-it');
    if (gotBtn) {
        var gItem = gotBtn.closest('.cnm-rcx-recall-item');
        if (gItem) {
            var gKey = gItem.getAttribute('data-recall-key') || '';
            if (gKey) {
                revOcclusionState.revealed[gKey] = true;
                revOcclusionState.verdicts[gKey] = 'got_it';
                saveRevOcclusionState();
                syncRevisitOcclusionDom();
            }
        }
        return;
    }

    var revAgainBtn = e.target.closest('.cnm-rcx-btn-review-again');
    if (revAgainBtn) {
        var aItem = revAgainBtn.closest('.cnm-rcx-recall-item');
        if (aItem) {
            var aKey = aItem.getAttribute('data-recall-key') || '';
            if (aKey) {
                delete revOcclusionState.revealed[aKey];
                revOcclusionState.verdicts[aKey] = 'review_again';
                saveRevOcclusionState();
                syncRevisitOcclusionDom();
            }
        }
        return;
    }
});

// Initial hydration
loadPendingOpsFromStorage();
renderRevisitView();
syncRevisitOcclusionDom();

if (restoredItemKey) {
    var restoredCardEl = document.getElementById('cnm-revisit-card-' + restoredItemKey);
    if (restoredCardEl) {
        setTimeout(function() {
            try { restoredCardEl.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch (e) {}
        }, 80);
    }
}
});
})();
