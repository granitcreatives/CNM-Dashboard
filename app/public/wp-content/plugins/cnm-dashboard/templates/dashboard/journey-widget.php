<?php
/**
 * Component: Journey Widget
 * 
 * Displays the last 5 high/critical importance Journey events for the student dashboard homepage.
 * Loaded via AJAX from the REST API to avoid blocking page render.
 * 
 * Variables available:
 *  - $dto: DashboardDTO
 */
$studentId = $dto->studentId ?? 0;
$journeyApiUrl = esc_url(get_rest_url(null, 'cnm-dashboard/v2/journey/recent'));
$journeyNonce  = wp_create_nonce('wp_rest');
?>
<div class="cnm-card cnm-journey-widget" id="journeyWidget" aria-label="My Journey Timeline">
    <!-- Header -->
    <div class="cnm-card-header">
        <div style="display: flex; align-items: center; gap: 10px;">
            <span class="cnm-journey-icon-header">📍</span>
            <span class="cnm-title-section">My Journey</span>
        </div>
        <span class="cnm-label-small" id="journeyWidgetBadge" style="color: var(--primary-gold); opacity: 0; transition: opacity 0.3s;">Loading...</span>
    </div>

    <!-- Category Filter Pills -->
    <div class="cnm-journey-filter-pills" id="journeyFilterPills" role="tablist" aria-label="Filter journey by category">
        <button class="cnm-pill cnm-pill--active" data-category="all" role="tab" aria-selected="true">All</button>
        <button class="cnm-pill" data-category="academic" role="tab">📘 Academic</button>
        <button class="cnm-pill" data-category="routine" role="tab">⏰ Routine</button>
        <button class="cnm-pill" data-category="growth" role="tab">📈 Growth</button>
        <button class="cnm-pill" data-category="reflection" role="tab">✍️ Reflection</button>
        <button class="cnm-pill" data-category="warning" role="tab">⚠️ Warnings</button>
    </div>

    <!-- Events List -->
    <div class="cnm-journey-events" id="journeyEventsList" role="list" aria-live="polite">
        <!-- Skeleton loading state -->
        <div class="cnm-journey-skeleton" id="journeySkeletonLoader" aria-label="Loading journey events">
            <?php for ($i = 0; $i < 3; $i++): ?>
            <div class="cnm-journey-skeleton-item">
                <div class="cnm-journey-skeleton-icon"></div>
                <div class="cnm-journey-skeleton-text">
                    <div class="cnm-journey-skeleton-line cnm-journey-skeleton-line--wide"></div>
                    <div class="cnm-journey-skeleton-line cnm-journey-skeleton-line--short"></div>
                </div>
            </div>
            <?php endfor; ?>
        </div>

        <!-- Empty state (hidden by default) -->
        <div class="cnm-journey-empty" id="journeyEmptyState" style="display: none;" aria-hidden="true">
            <div class="cnm-journey-empty-icon">🗺️</div>
            <p class="cnm-journey-empty-title">Your Journey starts today</p>
            <p class="cnm-journey-empty-sub">Complete a study session or take a test to begin.</p>
            <div class="cnm-journey-empty-actions">
                <button class="cnm-btn cnm-btn--primary" onclick="cnmNavigateTo('refocus')" id="journeyStartSessionBtn">
                    Start Study Session
                </button>
                <button class="cnm-btn cnm-btn--secondary" onclick="cnmOpenJourneyPage()" id="journeyViewFullBtn">
                    View Full Journey
                </button>
            </div>
        </div>

        <!-- Error state (hidden by default) -->
        <div class="cnm-journey-error" id="journeyErrorState" style="display: none;" aria-hidden="true">
            <p class="cnm-text-body" style="color: var(--color-danger); text-align: center; padding: 20px;">
                ⚠️ Could not load Journey. <button class="cnm-link" id="journeyRetryBtn" onclick="cnmLoadJourneyWidget()">Retry</button>
            </p>
        </div>

        <!-- Events container (hidden until loaded) -->
        <div id="journeyEventsContainer" style="display: none;" aria-label="Journey events">
        </div>
    </div>

    <!-- Footer -->
    <div class="cnm-journey-footer" id="journeyWidgetFooter" style="display: none;">
        <button class="cnm-journey-view-all" onclick="cnmOpenJourneyPage()" id="journeyViewAllBtn">
            View Complete Journey →
        </button>
    </div>
</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   Journey Widget Styles
   Follows existing CNM dark-mode design language
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-journey-widget {
    grid-column: span 2;
    display: flex;
    flex-direction: column;
    gap: 0;
}

.cnm-journey-icon-header {
    font-size: 18px;
    line-height: 1;
}

/* Filter Pills */
.cnm-journey-filter-pills {
    display: flex;
    gap: 8px;
    padding: 16px 20px 0;
    overflow-x: auto;
    scrollbar-width: none;
    flex-wrap: nowrap;
    -webkit-overflow-scrolling: touch;
}
.cnm-journey-filter-pills::-webkit-scrollbar { display: none; }

.cnm-pill {
    padding: 5px 14px;
    border-radius: 20px;
    border: 1px solid var(--border-color);
    background: transparent;
    color: var(--text-secondary);
    font-size: 12px;
    font-weight: 500;
    cursor: pointer;
    white-space: nowrap;
    transition: all 0.2s ease;
    font-family: inherit;
    outline: none;
}
.cnm-pill:hover {
    border-color: var(--primary-gold);
    color: var(--primary-gold);
}
.cnm-pill--active {
    background: var(--primary-gold);
    border-color: var(--primary-gold);
    color: #000;
    font-weight: 700;
}

/* Events list */
.cnm-journey-events {
    padding: 16px 20px;
    flex: 1;
    min-height: 200px;
}

/* Skeleton loading */
.cnm-journey-skeleton {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.cnm-journey-skeleton-item {
    display: flex;
    align-items: center;
    gap: 12px;
}
.cnm-journey-skeleton-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    background: var(--sidebar-bg);
    animation: cnm-shimmer 1.5s infinite;
    flex-shrink: 0;
}
.cnm-journey-skeleton-text {
    flex: 1;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.cnm-journey-skeleton-line {
    height: 10px;
    border-radius: 5px;
    background: var(--sidebar-bg);
    animation: cnm-shimmer 1.5s infinite;
}
.cnm-journey-skeleton-line--wide  { width: 70%; }
.cnm-journey-skeleton-line--short { width: 40%; }

@keyframes cnm-shimmer {
    0%   { opacity: 0.4; }
    50%  { opacity: 0.8; }
    100% { opacity: 0.4; }
}

/* Individual event card */
.cnm-journey-event-card {
    display: flex;
    align-items: flex-start;
    gap: 14px;
    padding: 14px 0;
    border-bottom: 1px solid var(--border-color);
    cursor: default;
    transition: background 0.2s;
    border-radius: 6px;
    padding: 12px 10px;
    margin: 0 -10px;
}
.cnm-journey-event-card:last-child {
    border-bottom: none;
}
.cnm-journey-event-card:hover {
    background: rgba(255, 255, 255, 0.03);
}

.cnm-journey-event-icon-box {
    width: 42px;
    height: 42px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    flex-shrink: 0;
    background: var(--sidebar-bg);
    border: 1px solid var(--border-color);
    position: relative;
    transition: transform 0.2s;
}
.cnm-journey-event-card:hover .cnm-journey-event-icon-box {
    transform: scale(1.05);
}

.cnm-journey-event-body {
    flex: 1;
    min-width: 0;
}

.cnm-journey-event-title {
    font-size: 13px;
    font-weight: 600;
    color: var(--text-primary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    margin-bottom: 3px;
    line-height: 1.4;
}

.cnm-journey-event-subtitle {
    font-size: 11px;
    color: var(--text-secondary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    line-height: 1.4;
}

.cnm-journey-event-meta {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    gap: 4px;
    flex-shrink: 0;
}

.cnm-journey-event-time {
    font-size: 10px;
    color: var(--text-muted);
    white-space: nowrap;
}

.cnm-journey-event-badge {
    font-size: 9px;
    font-weight: 700;
    padding: 2px 8px;
    border-radius: 10px;
    white-space: nowrap;
    background: rgba(255, 255, 255, 0.07);
    color: var(--text-secondary);
    letter-spacing: 0.3px;
    text-transform: uppercase;
    position: relative;
    overflow: hidden;
}

/* Celebration Badge Shimmer */
.cnm-journey-event-badge[data-celebration="true"] {
    background: linear-gradient(135deg, rgba(245,158,11,0.2) 0%, rgba(16,185,129,0.2) 100%);
    color: var(--primary-gold);
    border: 1px solid rgba(245,158,11,0.4);
    box-shadow: 0 0 10px rgba(245,158,11,0.2);
}
.cnm-journey-event-badge[data-celebration="true"]::after {
    content: '';
    position: absolute;
    top: -50%;
    left: -50%;
    width: 200%;
    height: 200%;
    background: linear-gradient(60deg, transparent, rgba(255,255,255,0.4), transparent);
    transform: rotate(30deg);
    animation: cnm-badge-shimmer 3s infinite;
}

@keyframes cnm-badge-shimmer {
    0%   { transform: translateX(-100%) rotate(30deg); }
    30%, 100% { transform: translateX(100%) rotate(30deg); }
}

.cnm-journey-event-score {
    font-size: 11px;
    font-weight: 700;
    color: var(--primary-gold);
}

/* Category importance indicator dot */
.cnm-journey-importance-dot {
    position: absolute;
    top: -3px;
    right: -3px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    border: 1px solid var(--bg-primary, #0f0f0f);
}
.cnm-journey-importance-dot--high     { background: #EF4444; }
.cnm-journey-importance-dot--medium   { background: #F59E0B; }
.cnm-journey-importance-dot--low      { background: var(--text-muted); display: none; }
.cnm-journey-importance-dot--critical { background: #EF4444; animation: cnm-pulse 1s infinite; }

@keyframes cnm-pulse {
    0%, 100% { opacity: 1; }
    50%       { opacity: 0.4; }
}

/* Empty state */
.cnm-journey-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
    padding: 30px 20px;
    gap: 8px;
}
.cnm-journey-empty-icon { font-size: 40px; margin-bottom: 8px; }
.cnm-journey-empty-title {
    font-size: 14px;
    font-weight: 700;
    color: var(--text-primary);
    margin: 0;
}
.cnm-journey-empty-sub {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 0 0 12px;
    max-width: 240px;
    line-height: 1.5;
}
.cnm-journey-empty-actions {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    justify-content: center;
}

/* Footer */
.cnm-journey-footer {
    padding: 12px 20px;
    border-top: 1px solid var(--border-color);
    margin-top: auto;
}
.cnm-journey-view-all {
    background: none;
    border: none;
    color: var(--primary-gold);
    font-size: 12px;
    font-weight: 600;
    cursor: pointer;
    font-family: inherit;
    padding: 0;
    letter-spacing: 0.3px;
    transition: opacity 0.2s;
    outline: none;
}
.cnm-journey-view-all:hover { opacity: 0.7; }

/* XP chip */
.cnm-journey-xp-chip {
    font-size: 9px;
    font-weight: 700;
    color: #10B981;
    background: rgba(16, 185, 129, 0.1);
    padding: 2px 6px;
    border-radius: 8px;
}

/* Entry animation */
.cnm-journey-event-card {
    animation: cnm-slide-in 0.3s ease forwards;
    opacity: 0;
}
@keyframes cnm-slide-in {
    from { opacity: 0; transform: translateY(6px); }
    to   { opacity: 1; transform: translateY(0); }
}
/* Stagger animation delay via JS */
</style>

<script>
(function() {
    'use strict';

    // ─── State ───────────────────────────────────────────────────────────────
    var currentCategory = 'all';
    var currentPage     = 1;
    var isLoading       = false;
    var nonce           = <?php echo wp_json_encode($journeyNonce); ?>;
    var apiBase         = <?php echo wp_json_encode(get_rest_url(null, 'cnm-dashboard/v2')); ?>;

    // ─── DOM helpers ──────────────────────────────────────────────────────────
    function el(id) { return document.getElementById(id); }

    function showEl(id)  { var e = el(id); if (e) { e.style.display = ''; e.removeAttribute('aria-hidden'); } }
    function hideEl(id)  { var e = el(id); if (e) { e.style.display = 'none'; e.setAttribute('aria-hidden', 'true'); } }

    // ─── API fetch ────────────────────────────────────────────────────────────
    function cnmLoadJourneyWidget(category) {
        if (isLoading) return;
        isLoading = true;
        category  = category || currentCategory;

        // Show skeleton, hide others
        showEl('journeySkeletonLoader');
        hideEl('journeyEventsContainer');
        hideEl('journeyEmptyState');
        hideEl('journeyErrorState');
        hideEl('journeyWidgetFooter');

        var url = apiBase + '/journey/recent?limit=5&_wpnonce=' + nonce;
        if (category && category !== 'all') {
            url += '&category=' + encodeURIComponent(category);
        }

        fetch(url, {
            credentials: 'same-origin',
            headers: { 'X-WP-Nonce': nonce }
        })
        .then(function(res) { return res.json(); })
        .then(function(data) {
            isLoading = false;
            hideEl('journeySkeletonLoader');

            if (!data.success) {
                showEl('journeyErrorState');
                return;
            }

            var events = data.events || [];
            renderEvents(events);
        })
        .catch(function() {
            isLoading = false;
            hideEl('journeySkeletonLoader');
            showEl('journeyErrorState');
        });
    }

    // ─── Render ───────────────────────────────────────────────────────────────
    function renderEvents(events) {
        var container = el('journeyEventsContainer');
        if (!container) return;

        if (!events || events.length === 0) {
            showEl('journeyEmptyState');
            return;
        }

        container.innerHTML = '';

        events.forEach(function(event, index) {
            var card = buildEventCard(event, index);
            container.appendChild(card);
        });

        showEl('journeyEventsContainer');
        showEl('journeyWidgetFooter');

        // Update badge
        var badge = el('journeyWidgetBadge');
        if (badge) {
            badge.textContent = events.length + ' recent events';
            badge.style.opacity = '1';
        }
    }

    function buildEventCard(event, index) {
        var card = document.createElement('div');
        card.className = 'cnm-journey-event-card';
        card.setAttribute('role', 'listitem');
        card.style.animationDelay = (index * 60) + 'ms';

        // Importance dot color
        var dotClass = 'cnm-journey-importance-dot--' + (event.importance || 'low');

        // XP chip
        var xpHtml = event.xp_earned
            ? '<span class="cnm-journey-xp-chip">' + escHtml(event.xp_earned) + '</span>'
            : '';

        // Score
        var scoreHtml = event.formatted_score
            ? '<span class="cnm-journey-event-score">' + escHtml(event.formatted_score) + '</span>'
            : '';

        // Badge & Celebration FX
        var isCelebration = event.badge && (event.badge.indexOf('Personal Best') !== -1 || event.badge.indexOf('Legend') !== -1 || event.badge.indexOf('Mastery') !== -1 || event.badge.indexOf('Improving') !== -1);
        var badgeHtml = event.badge
            ? '<span class="cnm-journey-event-badge"' + (isCelebration ? ' data-celebration="true"' : '') + '>' + escHtml(event.badge) + '</span>'
            : '';

        // Action recommendation
        var nextHtml = event.action_recommendation
            ? '<div class="cnm-journey-action-block" style="margin-top: 6px; padding: 6px 10px; background: rgba(245, 158, 11, 0.08); border-left: 3px solid var(--primary-gold); border-radius: 4px; font-size: 11px; color: var(--text-primary); font-weight: 600;">💡 ' + escHtml(event.action_recommendation) + '</div>'
            : '';

        card.innerHTML =
            '<div class="cnm-journey-event-icon-box" style="border-color: ' + escAttr(event.color || '') + '33;">' +
                '<span role="img" aria-label="' + escAttr(event.category || '') + '">' + (event.icon || '📌') + '</span>' +
                '<span class="cnm-journey-importance-dot ' + dotClass + '"></span>' +
            '</div>' +
            '<div class="cnm-journey-event-body">' +
                '<div class="cnm-journey-event-title">' + escHtml(event.title || '') + '</div>' +
                '<div class="cnm-journey-event-subtitle">' + escHtml(event.subtitle || '') + '</div>' +
                nextHtml +
            '</div>' +
            '<div class="cnm-journey-event-meta">' +
                '<span class="cnm-journey-event-time">' + escHtml(event.formatted_date || '') + '</span>' +
                scoreHtml +
                badgeHtml +
                xpHtml +
            '</div>';

        return card;
    }

    // ─── Filter pills ─────────────────────────────────────────────────────────
    function initFilterPills() {
        var pills = document.querySelectorAll('#journeyFilterPills .cnm-pill');
        pills.forEach(function(pill) {
            pill.addEventListener('click', function() {
                pills.forEach(function(p) {
                    p.classList.remove('cnm-pill--active');
                    p.setAttribute('aria-selected', 'false');
                });
                this.classList.add('cnm-pill--active');
                this.setAttribute('aria-selected', 'true');
                currentCategory = this.getAttribute('data-category');
                cnmLoadJourneyWidget(currentCategory);
            });
        });
    }

    // ─── Utilities ────────────────────────────────────────────────────────────
    function escHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(String(str)));
        return div.innerHTML;
    }
    function escAttr(str) {
        return String(str).replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    // ─── Public API ───────────────────────────────────────────────────────────
    window.cnmLoadJourneyWidget = cnmLoadJourneyWidget;

    window.cnmOpenJourneyPage = function() {
        // Navigate to the Journey page
        cnmNavigateTo('journey');
    };

    // ─── Boot ─────────────────────────────────────────────────────────────────
    document.addEventListener('DOMContentLoaded', function() {
        initFilterPills();
        cnmLoadJourneyWidget('all');
    });

})();
</script>
