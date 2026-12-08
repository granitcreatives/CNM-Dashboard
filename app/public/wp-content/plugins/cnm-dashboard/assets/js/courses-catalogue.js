/**
 * CNM RECONNECT Catalogue Controller
 */
function cnmRefocusWidgetReady(fn) {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fn);
    } else {
        fn();
    }
}

/* --- Source: courses/catalogue.php --- */
(function () {
cnmRefocusWidgetReady(function () {
if (!document.getElementById('cnm-reconnect-tab-home') && !document.getElementById('cnm-reconnect-tab-library') && !document.getElementById('cnm-reconnect-tab-revisit') && !document.getElementById('cnm-reconnect-tab-doubts')) return;
    var panels = {
    home: document.getElementById('cnm-reconnect-tab-home'),
    library: document.getElementById('cnm-reconnect-tab-library'),
    revisit: document.getElementById('cnm-reconnect-tab-revisit'),
    doubts: document.getElementById('cnm-reconnect-tab-doubts')
};

function activateTab(tabKey) {
    Object.keys(panels).forEach(function(k) {
        if (panels[k]) {
            panels[k].style.display = (k === tabKey) ? 'block' : 'none';
        }
    });
}

// Auto-switch to view specified in URL query (e.g. ?view=library)
var urlParams = new URLSearchParams(window.location.search);
if (urlParams.has('view')) {
    var v = urlParams.get('view');
    if (panels[v]) {
        activateTab(v);
    }
}

var tabLinks = document.querySelectorAll('.cnm-reconnect-tab-btn');
tabLinks.forEach(function(link) {
    link.addEventListener('click', function(e) {
        var targetTab = this.getAttribute('data-tab');
        if (targetTab && panels[targetTab]) {
            e.preventDefault();
            activateTab(targetTab);
            window.history.pushState(null, '', '?view=' + targetTab);
        }
    });
});

var homeSearch = document.getElementById('cnm-home-concept-search');
var libSearch = document.getElementById('cnm-library-search-input');
var libSubj = document.getElementById('cnm-library-subject-filter');
var rows = document.querySelectorAll('.cnm-library-concept-row');
var noRes = document.getElementById('cnm-library-no-results');

function filterConceptLibrary() {
    var q = (libSearch ? libSearch.value : '').trim().toLowerCase();
    var s = libSubj ? libSubj.value : 'all';
    var visibleCount = 0;
    rows.forEach(function(r) {
        var rTitle = r.getAttribute('data-title') || '';
        var rSubj = r.getAttribute('data-subject') || '';
        var matchQ = !q || rTitle.indexOf(q) !== -1;
        var matchS = (s === 'all') || (rSubj === s);
        if (matchQ && matchS) {
            r.style.display = 'flex';
            visibleCount++;
        } else {
            r.style.display = 'none';
        }
    });
    if (noRes) {
        noRes.style.display = (visibleCount === 0) ? 'block' : 'none';
    }
}

var homeSearchStatus = document.getElementById('cnm-home-search-status');
var homeSearchCount = document.getElementById('cnm-home-search-count');
var homeSearchOpenLib = document.getElementById('cnm-home-search-open-lib');

function openLibraryWithHomeQuery() {
    var q = homeSearch ? homeSearch.value.trim() : '';
    activateTab('library');
    if (libSearch) {
        libSearch.value = q;
        libSearch.focus();
        filterConceptLibrary();
    }
}

function setDrawerState(drawer, open) {
    if (!drawer) return;
    drawer.classList.toggle('is-open', !!open);
    var btn = drawer.querySelector('.cnm-progressive-drawer__toggle');
    if (btn) {
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        var caret = btn.querySelector('.cnm-progressive-drawer__caret');
        if (caret) { caret.textContent = open ? 'Collapse \u25B4' : 'Expand \u25BE'; }
    }
}

document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function(btn) {
    btn.addEventListener('click', function() {
        var drawer = btn.closest('.cnm-progressive-drawer');
        if (!drawer) return;
        setDrawerState(drawer, !drawer.classList.contains('is-open'));
    });
});

function filterHomeInline() {
    if (!homeSearch) return;
    var q = homeSearch.value.trim().toLowerCase();
    var homePanel = document.getElementById('cnm-reconnect-tab-home');
    if (q) {
        setDrawerState(document.getElementById('cnmRcxExploreSubjectsDrawer'), true);
    }
    if (!homePanel) return;

    var totalMatches = 0;
    var items = homePanel.querySelectorAll('.cnm-rcx-constellation-node, .cnm-rcx-subject-card, .cnm-rcx-module-row');
    items.forEach(function(el) {
        var hay = (el.getAttribute('data-rcx-search') || el.textContent || '').toLowerCase();
        var match = !q || hay.indexOf(q) !== -1;
        el.style.display = match ? 'flex' : 'none';
        if (match && q) {
            totalMatches++;
        }
    });

    homePanel.querySelectorAll('.cnm-rcx-constellation-shell').forEach(function(shell) {
        var nodes = shell.querySelectorAll('.cnm-rcx-constellation-node');
        var visibleNodes = 0;
        nodes.forEach(function(node) {
            if (node.style.display !== 'none') visibleNodes++;
        });
        var emptyNotice = shell.querySelector('.cnm-rcx-constellation-empty');
        if (emptyNotice && nodes.length > 0) {
            emptyNotice.style.display = (visibleNodes === 0) ? 'block' : 'none';
        }
    });

    if (homeSearchStatus && homeSearchCount) {
        if (!q) {
            homeSearchStatus.style.display = 'none';
            homeSearchCount.textContent = '';
        } else {
            homeSearchCount.textContent = totalMatches + (totalMatches === 1 ? ' match on Home' : ' matches on Home');
            homeSearchStatus.style.display = 'flex';
        }
    }
}

if (homeSearch) {
    homeSearch.addEventListener('input', filterHomeInline);
    homeSearch.addEventListener('keydown', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
            openLibraryWithHomeQuery();
        }
    });
}
if (homeSearchOpenLib) {
    homeSearchOpenLib.addEventListener('click', openLibraryWithHomeQuery);
}

if (libSearch) libSearch.addEventListener('input', filterConceptLibrary);
if (libSubj) libSubj.addEventListener('change', filterConceptLibrary);

var clearBtn = document.getElementById('cnm-btn-clear-library-filters');
if (clearBtn) {
    clearBtn.addEventListener('click', function() {
        if (libSearch) libSearch.value = '';
        if (libSubj) libSubj.value = 'all';
        filterConceptLibrary();
    });
}
var editBtn = document.getElementById('cnm-btn-edit-library-search');
if (editBtn) {
    editBtn.addEventListener('click', function() {
        if (libSearch) libSearch.focus();
    });
}

// Interactive Subject Filter Pills for Concept Mastery Constellation & Subject Cards
document.addEventListener('click', function(e) {
    var pill = e.target.closest('.cnm-rcx-subject-pill');
    if (!pill) return;
    var filterVal = (pill.getAttribute('data-rcx-subj-filter') || 'all').toLowerCase();
    var homePanel = document.getElementById('cnm-reconnect-tab-home');
    if (!homePanel) return;

    homePanel.querySelectorAll('.cnm-rcx-subject-pill').forEach(function(btn) {
        var active = (btn.getAttribute('data-rcx-subj-filter') || 'all').toLowerCase() === filterVal;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-pressed', active ? 'true' : 'false');
    });

    homePanel.querySelectorAll('.cnm-rcx-constellation-shell').forEach(function(shell) {
        var nodes = shell.querySelectorAll('.cnm-rcx-constellation-node');
        var visibleNodes = 0;
        nodes.forEach(function(node) {
            var nSubj = (node.getAttribute('data-rcx-subj') || '').toLowerCase();
            var show = (filterVal === 'all' || nSubj === filterVal);
            node.style.display = show ? 'flex' : 'none';
            if (show) visibleNodes++;
        });
        var emptyNotice = shell.querySelector('.cnm-rcx-constellation-empty');
        if (emptyNotice && nodes.length > 0) {
            emptyNotice.style.display = (visibleNodes === 0) ? 'block' : 'none';
        }
    });

    homePanel.querySelectorAll('.cnm-rcx-subject-card, .cnm-fv-subject-card').forEach(function(card) {
        var cSubj = (card.getAttribute('data-rcx-subj') || '').toLowerCase();
        var show = (filterVal === 'all' || cSubj === filterVal);
        card.style.display = show ? 'flex' : 'none';
    });
});
});
})();
