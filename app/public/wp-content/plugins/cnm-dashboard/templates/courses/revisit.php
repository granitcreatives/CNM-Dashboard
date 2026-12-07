<?php
/**
 * RECONNECT v1 Slice 5B — My Revisit List (Student View)
 *
 * Calm, trustworthy personal revisit list combining:
 * - Saved video moments, concept visuals, formula charts, and handbook sections (`wp_cnm_lesson_bookmarks`)
 * - Student self-reported Still unclear concepts (`wp_cnm_universal_tool_states`)
 * - Checks to revisit (`wp_cnm_checkpoint_attempts` + `wp_cnm_review_items` scheduling)
 */
declare(strict_types=1);

$revPayload = is_array($revisit ?? null) ? $revisit : [];
$revStatus = (string) ($revisit_status ?? 'ok');
$revState = ($revStatus === 'query_failure') ? 'query_failure' : (string) ($revPayload['state'] ?? 'empty_list');

$items = is_array($revPayload['items'] ?? null) ? $revPayload['items'] : [];
$allItems = is_array($revPayload['all_items'] ?? null) ? $revPayload['all_items'] : [];
$subjects = is_array($revPayload['subjects'] ?? null) ? $revPayload['subjects'] : [];
$categoryCounts = is_array($revPayload['category_counts'] ?? null)
    ? $revPayload['category_counts']
    : ['all' => 0, 'saved' => 0, 'unclear' => 0, 'checks' => 0];
$unfilteredCounts = is_array($revPayload['unfiltered_category_counts'] ?? null)
    ? $revPayload['unfiltered_category_counts']
    : $categoryCounts;

$totalUnfiltered = (int) ($revPayload['total_unfiltered'] ?? count($allItems));
$filteredCount = (int) ($revPayload['filtered_count'] ?? count($items));
$unavailableCount = (int) ($revPayload['unavailable_items_count'] ?? 0);
$granularityNote = isset($revPayload['curriculum_granularity_note']) && is_string($revPayload['curriculum_granularity_note'])
    ? trim($revPayload['curriculum_granularity_note'])
    : '';

$activeFilters = is_array($revPayload['active_filters'] ?? null) ? $revPayload['active_filters'] : [];
$activeCategory = strtolower(trim((string) ($activeFilters['category'] ?? 'all')));
if (!in_array($activeCategory, ['all', 'saved', 'unclear', 'checks'], true)) {
    $activeCategory = 'all';
}
$activeSubject = strtolower(trim((string) ($activeFilters['subject'] ?? 'all')));
if ($activeSubject === '') {
    $activeSubject = 'all';
}

$hasActiveFilters = ($activeCategory !== 'all' || $activeSubject !== 'all');
$restoredItem = trim((string) ($restored_item_key ?? ''));
$targetStudentId = (int) ($studentId ?? get_current_user_id());
$isParentReadOnly = !empty($isParentViewer) || !empty($revPayload['is_parent_viewer']);
$isPreviewMode = !empty($isAdminPreview);
$chapterMapHref = !empty($chapter_map_url) ? (string) $chapter_map_url : site_url('/dashboard/courses');

// Read-only batched lookup of published lesson formula relations & key derivations for Active-Recall Quick-Flip Mode
$lessonRecallHints = [];
$lessonIdsForRecall = [];
foreach (array_merge($allItems, $items) as $rItm) {
    $lid = (int) ($rItm['lesson_id'] ?? 0);
    if ($lid > 0) {
        $lessonIdsForRecall[$lid] = $lid;
    }
}
$lessonMetaById = [];
if (!empty($lessonIdsForRecall) && class_exists(\CNM\Dashboard\Database\EntityMetaRepository::class)) {
    $lessonMetaById = \CNM\Dashboard\Database\EntityMetaRepository::getMany('lesson', array_values($lessonIdsForRecall));
}
foreach ($lessonIdsForRecall as $lid) {
    $rawMeta = $lessonMetaById[$lid] ?? [];
    if (!is_array($rawMeta) || empty($rawMeta)) {
        continue;
    }
    $hintsForLesson = [];
    $fcEntries = $rawMeta['formula_chart']['entries'] ?? [];
    if (is_array($fcEntries)) {
        foreach (array_slice($fcEntries, 0, 2) as $fe) {
            $expr = trim((string) ($fe['expression'] ?? ''));
            if ($expr !== '') {
                $hintsForLesson[] = [
                    'kind'       => 'formula',
                    'name'       => trim((string) ($fe['name'] ?? '')),
                    'expression' => $expr,
                    'units'      => trim((string) ($fe['units'] ?? '')),
                ];
            }
        }
    }
    if (empty($hintsForLesson) && !empty($rawMeta['handbook']['sections']) && is_array($rawMeta['handbook']['sections'])) {
        foreach ($rawMeta['handbook']['sections'] as $hbSec) {
            $fNote = trim((string) ($hbSec['formula_note'] ?? $hbSec['key_takeaway'] ?? ''));
            if ($fNote !== '') {
                $hintsForLesson[] = [
                    'kind'       => 'derivation',
                    'name'       => trim((string) ($hbSec['title'] ?? 'Key Result')),
                    'expression' => $fNote,
                    'units'      => '',
                ];
                break;
            }
        }
    }
    if (!empty($hintsForLesson)) {
        $lessonRecallHints[(string) $lid] = $hintsForLesson;
    }
}
?>

<div id="cnm-revisit-list-root"
     data-student-id="<?php echo esc_attr((string) $targetStudentId); ?>"
     data-revisit-status="<?php echo esc_attr($revStatus); ?>"
     data-revisit-state="<?php echo esc_attr($revState); ?>"
     data-active-category="<?php echo esc_attr($activeCategory); ?>"
     data-active-subject="<?php echo esc_attr($activeSubject); ?>"
     data-restored-item="<?php echo esc_attr($restoredItem); ?>"
     data-total-unfiltered="<?php echo esc_attr((string) $totalUnfiltered); ?>"
     data-filtered-count="<?php echo esc_attr((string) $filteredCount); ?>"
     data-parent-viewer="<?php echo $isParentReadOnly ? '1' : '0'; ?>"
     data-preview="<?php echo $isPreviewMode ? '1' : '0'; ?>">

    <?php if ($isPreviewMode): ?>
        <div class="card" id="cnm-revisit-preview-banner" style="background: rgba(242,184,75,0.12); border: 1px solid rgba(242,184,75,0.45); padding: 12px 18px; margin-bottom: 16px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <strong style="color: #F2B84B;">Admin Preview Mode (?preview=1)</strong>
                <span class="mini" style="color: #F4F7FC;">Previewing My Revisit List across RECONNECT lessons.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/admin/curriculum')); ?>" class="btn">Return to Curriculum Studio</a>
        </div>
    <?php endif; ?>

    <?php if ($isParentReadOnly): ?>
        <div class="card" id="cnm-revisit-parent-readonly-banner" role="note" style="background: rgba(59,130,246,0.10); border: 1px solid rgba(96,165,250,0.45); padding: 12px 18px; margin-bottom: 16px; color: #F4F7FC;">
            <strong style="color: #93C5FD;">Parent Read-Only View:</strong>
            <span class="mini" style="color: #BBC7D8;">You are viewing this student’s revisit items in read-only mode. Private student notes and reflections are hidden, and item modifications are disabled.</span>
        </div>
    <?php endif; ?>

    <!-- Top Header Card -->
    <section class="cnm-revisit-header-card" aria-labelledby="cnm-revisit-page-title">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 14px; flex-wrap: wrap;">
            <div style="min-width: 0; flex: 1 1 280px;">
                <div class="eyebrow" style="color: #F2B84B; font-weight: 800; letter-spacing: 0.06em; font-size: 12px; margin-bottom: 6px;">
                    CNM RECONNECT · MY REVISIT LIST
                </div>
                <h1 id="cnm-revisit-page-title" style="margin: 0 0 6px 0; font-size: 24px; font-weight: 800; color: #F4F7FC; line-height: 1.25;">
                    My Revisit List
                </h1>
                <p style="margin: 0; color: #BBC7D8; font-size: 14px; line-height: 1.5; max-width: 72ch;">
                    Your calm personal study return list: saved video moments and references, concepts you explicitly marked Still unclear, and completed concept or chapter checks ready to revisit.
                </p>
            </div>
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <span id="cnm-revisit-total-summary-pill" class="tag gold" style="font-size: 12.5px; padding: 6px 12px;">
                    <?php echo esc_html((string) $totalUnfiltered); ?> <?php echo $totalUnfiltered === 1 ? 'revisit item' : 'revisit items'; ?>
                </span>
                <a href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>" class="btn" id="cnm-revisit-open-library-btn" style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
                    Concept Library
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="btn" id="cnm-revisit-back-home-btn" style="min-height: 44px; display: inline-flex; align-items: center; gap: 6px;">
                    &larr; RECONNECT Home
                </a>
            </div>
        </div>
    </section>

    <!-- Category & Subject Filter Controls Card -->
    <section class="cnm-revisit-controls-card" id="cnm-revisit-controls-card" aria-label="Filter My Revisit List">
        <form id="cnm-revisit-filter-form" method="get" action="<?php echo esc_url(site_url('/dashboard/courses/revisit')); ?>" novalidate>
            <input type="hidden" id="cnm-revisit-category-input" name="category" value="<?php echo esc_attr($activeCategory); ?>">

            <div class="cnm-revisit-controls-row">
                <div class="cnm-revisit-category-pills" role="group" aria-label="Filter by revisit reason">
                    <button type="button"
                            id="cnm-revisit-pill-all"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'all' ? 'active' : ''; ?>"
                            data-category="all"
                            aria-pressed="<?php echo $activeCategory === 'all' ? 'true' : 'false'; ?>">
                        <span>All</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-all"><?php echo esc_html((string) ($categoryCounts['all'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            id="cnm-revisit-pill-saved"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'saved' ? 'active' : ''; ?>"
                            data-category="saved"
                            aria-pressed="<?php echo $activeCategory === 'saved' ? 'true' : 'false'; ?>">
                        <span>Saved</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-saved"><?php echo esc_html((string) ($categoryCounts['saved'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            id="cnm-revisit-pill-unclear"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'unclear' ? 'active' : ''; ?>"
                            data-category="unclear"
                            aria-pressed="<?php echo $activeCategory === 'unclear' ? 'true' : 'false'; ?>">
                        <span>Still unclear</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-unclear"><?php echo esc_html((string) ($categoryCounts['unclear'] ?? 0)); ?></span>
                    </button>
                    <button type="button"
                            id="cnm-revisit-pill-checks"
                            class="cnm-revisit-category-pill <?php echo $activeCategory === 'checks' ? 'active' : ''; ?>"
                            data-category="checks"
                            aria-pressed="<?php echo $activeCategory === 'checks' ? 'true' : 'false'; ?>">
                        <span>Checks to revisit</span>
                        <span class="cnm-revisit-pill-count" id="cnm-revisit-count-checks"><?php echo esc_html((string) ($categoryCounts['checks'] ?? 0)); ?></span>
                    </button>
                </div>

                <div class="cnm-revisit-subject-actions">
                    <div class="cnm-revisit-subject-field">
                        <label for="cnm-revisit-subject-filter">Subject</label>
                        <select id="cnm-revisit-subject-filter" name="subject" class="cnm-revisit-select" aria-label="Filter by subject">
                            <option value="all" <?php selected($activeSubject, 'all'); ?>>All Subjects</option>
                            <?php foreach ($subjects as $subj):
                                $sKey = strtolower((string) ($subj['key'] ?? ''));
                                $sName = (string) ($subj['name'] ?? '');
                                $sCount = (int) ($subj['count'] ?? 0);
                            ?>
                                <option value="<?php echo esc_attr($sKey); ?>" <?php selected($activeSubject, $sKey); ?>>
                                    <?php echo esc_html($sName . ' (' . $sCount . ')'); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button type="button"
                            id="cnm-btn-revisit-reset-filters"
                            class="btn"
                            style="min-height: 44px; white-space: nowrap; display: <?php echo $hasActiveFilters ? 'inline-flex' : 'none'; ?>; align-items: center;">
                        Reset filters
                    </button>
                </div>
            </div>
        </form>
    </section>

    <!-- Active-Recall Formula Quick-Flip Occlusion Bar -->
    <section id="cnm-revisit-occlusion-bar" class="cnm-rcx-occlusion-bar" aria-label="Self-Test Active-Recall Occlusion Mode">
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap; min-width: 0;">
            <button type="button"
                    id="cnm-revisit-btn-toggle-occlusion"
                    class="cnm-rcx-occlusion-toggle-btn"
                    role="switch"
                    aria-checked="false">
                <span>🧠 Self-Test Occlusion Mode</span>
                <span id="cnm-revisit-occlusion-state-pill" class="cnm-rcx-roi-badge is-cyan">OFF</span>
            </button>
            <span class="mini" style="color: #9FB0C7; font-size: 12.5px;">
                Turn your revisit queue into active flashcards — occludes formula RHS &amp; key takeaways for instant self-testing.
            </span>
        </div>
        <div class="cnm-rcx-occlusion-counters">
            <span class="cnm-rcx-counter-pill is-got-it">Got It ✓: <strong id="cnm-revisit-got-it-count">0</strong></span>
            <span class="cnm-rcx-counter-pill is-review-again">Review Again ↻: <strong id="cnm-revisit-review-again-count">0</strong></span>
            <button type="button" id="cnm-revisit-btn-reset-occlusion" class="btn" style="min-height: 44px; padding: 6px 12px; font-size: 12px;">Reset Deck</button>
        </div>
    </section>

    <!-- Restored Return Context Banner -->
    <div id="cnm-revisit-restored-banner"
         role="status"
         aria-live="polite"
         style="display: <?php echo $restoredItem !== '' ? 'flex' : 'none'; ?>; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; background: rgba(242,184,75,0.10); border: 1px solid rgba(242,184,75,0.40); border-radius: 10px; padding: 10px 14px; margin-bottom: 14px;">
        <span class="mini" style="color: #F4F7FC;">
            <strong style="color: #F2B84B;">Returned to My Revisit List:</strong> Your active filter selection and list position have been restored.
        </span>
        <button type="button" id="cnm-btn-dismiss-restored-revisit" class="btn sm" style="min-height: 44px; min-width: 44px;">Dismiss</button>
    </div>

    <!-- Global Status Feedback Toast / Notice -->
    <div id="cnm-revisit-global-feedback"
         role="status"
         aria-live="polite"
         style="display: none; background: rgba(16,185,129,0.12); border: 1px solid rgba(52,211,153,0.45); border-radius: 10px; padding: 10px 14px; margin-bottom: 14px; color: #34D399; font-size: 13.5px; font-weight: 600;"></div>

    <!-- Orphaned Pending Recovery Section (when a pending mutation item is not in the currently rendered filter view) -->
    <div id="cnm-revisit-orphan-recovery-list" style="display: none; flex-direction: column; gap: 10px; margin-bottom: 14px;"></div>

    <!-- Curriculum Granularity Note (when Still unclear items are tracked at lesson granularity) -->
    <div id="cnm-revisit-granularity-note"
         role="note"
         style="display: <?php echo ($granularityNote !== '' && $revStatus === 'ok') ? 'block' : 'none'; ?>; background: #070E1B; border: 1px dashed #2B3B52; border-radius: 10px; padding: 10px 14px; margin-bottom: 14px; color: #9FB0C7; font-size: 12.5px;">
        <strong style="color: #BBC7D8;">Curriculum granularity note:</strong>
        <span id="cnm-revisit-granularity-note-text"><?php echo esc_html($granularityNote); ?></span>
    </div>

    <!-- Result Count Summary Bar -->
    <div id="cnm-revisit-results-bar"
         style="display: <?php echo ($revStatus === 'ok' && $filteredCount > 0) ? 'flex' : 'none'; ?>; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; padding: 0 2px;">
        <div id="cnm-revisit-results-summary" class="mini" style="color: #BBC7D8; font-size: 13.5px;">
            Showing <strong style="color: #F4F7FC;"><?php echo esc_html((string) $filteredCount); ?></strong>
            <?php echo $filteredCount === 1 ? 'item' : 'items'; ?>
            <?php if ($hasActiveFilters): ?>
                matching your active filters (out of <?php echo esc_html((string) $totalUnfiltered); ?> total)
            <?php endif; ?>
        </div>
        <div class="mini" style="color: #9FB0C7; font-size: 12.5px;">
            Personal revisit actions never alter check scores or topic ratings
        </div>
    </div>

    <!-- Loading State -->
    <div id="cnm-revisit-loading-state"
         role="status"
         aria-live="polite"
         style="display: none; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 32px 20px; text-align: center; margin-bottom: 16px;">
        <strong style="display: block; color: #F4F7FC; font-size: 16px; margin-bottom: 6px;">Loading My Revisit List…</strong>
        <span class="mini" style="color: #BBC7D8;">Fetching your saved references, understanding self-reports, and recorded checks.</span>
    </div>

    <!-- State 1: Failed Read (`query_failure`) -->
    <div id="cnm-revisit-error-state"
         role="alert"
         style="display: <?php echo $revStatus === 'query_failure' ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid rgba(248,113,113,0.45); border-radius: 14px; padding: 28px 20px; text-align: center; margin-bottom: 16px;">
        <strong style="display: block; color: #FCA5A5; font-size: 17px; margin-bottom: 8px;">My Revisit List could not be loaded right now</strong>
        <p id="cnm-revisit-error-message" style="margin: 0 auto 16px; max-width: 56ch; color: #BBC7D8; font-size: 14px; line-height: 1.55;">
            A temporary server or connection error prevented your revisit items from loading. Your active filter selection is preserved.
        </p>
        <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
            <button type="button" id="cnm-btn-revisit-retry-query" class="btn primary" style="min-height: 44px; font-weight: 700;">
                Retry loading revisit list
            </button>
        </div>
    </div>

    <!-- State 2: Empty List (`total_unfiltered === 0`) -->
    <div id="cnm-revisit-empty-list-state"
         style="display: <?php echo ($revStatus === 'ok' && $totalUnfiltered === 0) ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 32px 22px; text-align: center; margin-bottom: 16px;">
        <div class="eyebrow" style="color: #F2B84B; margin-bottom: 6px;">NOTHING QUEUED RIGHT NOW</div>
        <h2 style="margin: 0 0 10px 0; font-size: 19px; color: #F4F7FC;">Your Revisit List is currently empty</h2>
        <p style="margin: 0 auto 18px; max-width: 60ch; color: #BBC7D8; font-size: 14px; line-height: 1.6;">
            Items appear here automatically when you <strong style="color: #F4F7FC;">save a video moment, visual, formula, or handbook section</strong>, explicitly mark a concept <strong style="color: #F4F7FC;">Still unclear</strong>, or complete a <strong style="color: #F4F7FC;">concept or chapter check</strong> with questions to revisit.
        </p>
        <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
            <a href="<?php echo esc_url($chapterMapHref); ?>" class="btn primary" id="cnm-empty-revisit-go-chapters" style="min-height: 44px; display: inline-flex; align-items: center;">
                Explore Chapter Map &rarr;
            </a>
            <a href="<?php echo esc_url(site_url('/dashboard/courses/library')); ?>" class="btn" id="cnm-empty-revisit-go-library" style="min-height: 44px; display: inline-flex; align-items: center;">
                Browse Concept Library
            </a>
        </div>
    </div>

    <!-- State 3: No Filter Matches (`total_unfiltered > 0 && filtered_count === 0`) -->
    <div id="cnm-revisit-no-matches-state"
         style="display: <?php echo ($revStatus === 'ok' && $totalUnfiltered > 0 && $filteredCount === 0) ? 'block' : 'none'; ?>; background: #111A2B; border: 1px solid #2B3B52; border-radius: 14px; padding: 30px 22px; text-align: center; margin-bottom: 16px;">
        <div class="eyebrow" style="color: #F2B84B; margin-bottom: 6px;">NO FILTER MATCHES</div>
        <h2 style="margin: 0 0 8px 0; font-size: 18px; color: #F4F7FC;">No revisit items match your selected filters</h2>
        <p id="cnm-revisit-no-matches-detail" style="margin: 0 auto 16px; max-width: 56ch; color: #BBC7D8; font-size: 14px; line-height: 1.55;">
            You have <?php echo esc_html((string) $totalUnfiltered); ?> <?php echo $totalUnfiltered === 1 ? 'item' : 'items'; ?> in My Revisit List overall, none matching the current category and subject filter combination.
        </p>
        <div style="display: flex; justify-content: center; gap: 10px; flex-wrap: wrap;">
            <button type="button" id="cnm-btn-revisit-clear-filters" class="btn primary" style="min-height: 44px; font-weight: 700;">
                Clear filters
            </button>
        </div>
    </div>

    <!-- Revisit Cards List -->
    <div id="cnm-revisit-items-container"
         class="cnm-revisit-items-list"
         style="display: <?php echo ($revStatus === 'ok' && $filteredCount > 0) ? 'flex' : 'none'; ?>;">
        <!-- Hydrated and maintained by authoritative client/SSR renderer below -->
    </div>
</div>

<script id="cnm-revisit-initial-payload" type="application/json"><?php echo wp_json_encode([
    'status'        => $revStatus,
    'revisit'       => $revPayload,
    'recall_hints'  => $lessonRecallHints,
    'restored_item' => $restoredItem,
    'rest_nonce'    => wp_create_nonce('wp_rest'),
    'student_id'    => $targetStudentId,
    'is_parent'     => $isParentReadOnly,
    'is_preview'    => $isPreviewMode,
]); ?></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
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
            resultsSummary.innerHTML = 'Showing <strong style="color: #F4F7FC;">' + String(filteredCount) + '</strong> '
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
</script>
