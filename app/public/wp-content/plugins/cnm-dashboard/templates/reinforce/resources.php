<?php
/**
 * Template: REINFORCE Resources & Contextual Doubts
 *
 * Route: /dashboard/reinforce/resources
 * Displays entitled cheat sheets, concept diagrams, formulas, problem strategies,
 * canonical bookmarks, and contextual academic doubt submission.
 *
 * Conforms to:
 * - Shared Navy/Inter/Gold/Teal design system
 * - >= 44x44px touch targets on all interactive controls
 * - Responsive 1440x900, 390x844, and 320px with zero horizontal scroll
 * - Strict parent privacy redaction (private student doubts & drafts hidden from parent observers)
 */

if (!defined('ABSPATH')) {
    exit;
}

$isEntitled = !empty($is_entitled);
$isParentView = !empty($is_parent_view);
$studentId = (int) ($student_id ?? 0);
$returnTo = $return_to ?? '';
$filters = $filters ?? ['subject' => 'all', 'chapter' => 'all', 'type' => 'all', 'q' => ''];
$facets = $facets ?? ['subjects' => [], 'chapters' => [], 'types' => []];
$resources = $resources ?? [];
$doubts = $doubts ?? ['is_redacted_for_parent' => false, 'total_count' => 0, 'resolved_count' => 0, 'items' => [], 'drafts' => []];
$bookmarkedCount = (int) ($bookmarked_count ?? 0);

// CSS asset link
wp_enqueue_style(
    'cnm-reinforce-style',
    plugins_url('assets/css/reinforce.css', dirname(__DIR__)),
    [],
    '1.2.0'
);
?>

<div class="cnm-reinforce-container" id="cnmReinforceResources">
    <!-- Top Announcement / Parent Notice -->
    <?php if ($isParentView): ?>
        <div class="cnm-reinforce-banner cnm-parent-notice-banner" id="cnmParentNotice">
            <span class="cnm-banner-icon" aria-hidden="true">👁️</span>
            <div class="cnm-banner-text">
                <strong>Parent Observer Mode</strong>: You are viewing reference materials in read-only observer mode. Student personal doubts, questions, and drafts remain private.
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isParentView && (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')): ?>
        <?php echo cnm_render_pro_upgrade_gate_html(['program' => 'reinforce', 'is_readonly_banner' => true]); ?>
    <?php endif; ?>

    <!-- Return Context Navigation Bar -->
    <?php if (!empty($returnTo)): ?>
        <div class="cnm-return-context-bar" id="cnm-return-context-bar">
            <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-btn cnm-btn-outline cnm-btn-back" id="cnm-btn-return-context">
                <span aria-hidden="true">←</span>
                <span>Back to REINFORCE Home</span>
            </a>
        </div>
    <?php endif; ?>

    <?php if (!$isEntitled): ?>
        <!-- Unentitled State -->
        <div class="cnm-reinforce-unentitled-card" id="cnm-reinforce-unentitled-card">
            <div class="cnm-unentitled-badge">REINFORCE PROGRAMME</div>
            <div class="cnm-unentitled-actions cnm-u-flex cnm-gap-2 cnm-u-flex-wrap cnm-u-justify-center cnm-u-mt-4">
                <?php $rfTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTrial['can_start_trial'])): ?>
                    <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="reinforce_gate">Start 7-Day Free Trial</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=reinforce_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REINFORCE Pro &rarr;</a>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare All Plans</a>
            </div>
            <h1 class="cnm-unentitled-title">Reference Library &amp; Cheat Sheets</h1>
            <p class="cnm-unentitled-desc">
                Access curated exam-grade cheat sheets, high-resolution concept diagrams, formula summaries, and 1-on-1 contextual doubt assistance.
            </p>
            <div class="cnm-unentitled-notice">
                <span class="cnm-notice-icon">🔒</span>
                <span>Your account currently does not have an active REINFORCE entitlement. Please activate problem-solving practice access to view reference materials.</span>
            </div>
            <div class="cnm-unentitled-actions">
                <a href="<?php echo esc_url(site_url('/dashboard#programs')); ?>" class="cnm-btn cnm-btn-primary" id="cnm-btn-view-programs">
                    View Enrolled Programmes
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/reinforce')); ?>" class="cnm-btn cnm-btn-secondary" id="cnm-btn-return-home">
                    Return to REINFORCE Home
                </a>
            </div>
        </div>
    <?php else: ?>

        <!-- Hero Header -->
        <div class="cnm-reinforce-hero" id="cnm-resources-hero">
            <div class="cnm-hero-main">
                <div class="cnm-hero-tag">
                    <span class="cnm-tag-pill cnm-tag-teal">REINFORCE</span>
                    <span class="cnm-tag-exam">REFERENCE LIBRARY &amp; DOUBTS</span>
                </div>
                <h1 class="cnm-hero-title">Cheat Sheets &amp; Contextual Doubts</h1>
                <p class="cnm-hero-subtitle">
                    High-yield cheat sheets, concept diagrams, formula validity tables, and direct academic assistance.
                </p>
            </div>
            <div class="cnm-hero-stats">
                <div class="cnm-hero-stat-card">
                    <span class="cnm-hero-stat-val" id="cnm-stat-total-res"><?php echo count($resources); ?></span>
                    <span class="cnm-hero-stat-lbl">Resources</span>
                </div>
                <?php if (!$isParentView): ?>
                    <div class="cnm-hero-stat-card">
                        <span class="cnm-hero-stat-val" id="cnm-stat-bookmarks"><?php echo (int) $bookmarkedCount; ?></span>
                        <span class="cnm-hero-stat-lbl">Saved</span>
                    </div>
                <?php endif; ?>
                <div class="cnm-hero-stat-card">
                    <span class="cnm-hero-stat-val" id="cnm-stat-doubts"><?php echo (int) $doubts['total_count']; ?></span>
                    <span class="cnm-hero-stat-lbl">Doubts</span>
                </div>
            </div>
        </div>

        <!-- Filter, Subject Pills & Flash-Quiz Occlusion Controls -->
        <div class="cnm-resource-controls" id="cnmResourceControls">
            <div class="cnm-resource-search-wrap">
                <label for="cnm-resource-search" class="screen-reader-text">Search resources</label>
                <input type="search" id="cnm-resource-search" class="cnm-resource-search"
                       placeholder="Search cheat sheets, diagrams, formulas..."
                       value="<?php echo esc_attr($filters['q']); ?>">
            </div>

            <!-- Type Filter Tabs -->
            <div class="cnm-resource-type-tabs" role="tablist" aria-label="Resource type filters">
                <button type="button" class="cnm-type-tab <?php echo ($filters['type'] === 'all' || empty($filters['type'])) ? 'is-active' : ''; ?>" data-type="all">
                    All (<?php echo (int) ($facets['types']['all'] ?? count($resources)); ?>)
                </button>
                <button type="button" class="cnm-type-tab <?php echo $filters['type'] === 'cheat_sheet' ? 'is-active' : ''; ?>" data-type="cheat_sheet">
                    Cheat Sheets (<?php echo (int) ($facets['types']['cheat_sheet'] ?? 0); ?>)
                </button>
                <button type="button" class="cnm-type-tab <?php echo $filters['type'] === 'concept_diagram' ? 'is-active' : ''; ?>" data-type="concept_diagram">
                    Diagrams (<?php echo (int) ($facets['types']['concept_diagram'] ?? 0); ?>)
                </button>
                <button type="button" class="cnm-type-tab <?php echo $filters['type'] === 'formula_sheet' ? 'is-active' : ''; ?>" data-type="formula_sheet">
                    Formulas (<?php echo (int) ($facets['types']['formula_sheet'] ?? 0); ?>)
                </button>
                <button type="button" class="cnm-type-tab <?php echo $filters['type'] === 'problem_strategy' ? 'is-active' : ''; ?>" data-type="problem_strategy">
                    Strategies (<?php echo (int) ($facets['types']['problem_strategy'] ?? 0); ?>)
                </button>
            </div>

            <!-- Subject Quick Pills + Dropdowns -->
            <?php if (!empty($facets['subjects'])): ?>
                <div class="cnm-res-subject-pills" id="cnmResSubjectPills" role="group" aria-label="Quick subject filters">
                    <button type="button" class="cnm-res-subj-pill <?php echo ($filters['subject'] === 'all' || empty($filters['subject'])) ? 'is-active' : ''; ?>" data-subject="all">
                        All Subjects
                    </button>
                    <?php foreach ($facets['subjects'] as $sb): ?>
                        <button type="button" class="cnm-res-subj-pill <?php echo ($filters['subject'] === ($sb['key'] ?? '')) ? 'is-active' : ''; ?>" data-subject="<?php echo esc_attr((string) ($sb['key'] ?? '')); ?>">
                            <?php echo esc_html((string) ($sb['label'] ?? '')); ?> (<?php echo (int) ($sb['count'] ?? 0); ?>)
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div class="cnm-resource-dropdowns">
                <select id="cnm-filter-subject" class="cnm-select-filter" aria-label="Filter by subject">
                    <option value="all">All Subjects</option>
                    <?php foreach (($facets['subjects'] ?? []) as $sb): ?>
                        <option value="<?php echo esc_attr($sb['key']); ?>" <?php selected($filters['subject'], $sb['key']); ?>>
                            <?php echo esc_html($sb['label']); ?> (<?php echo (int) $sb['count']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>

                <select id="cnm-filter-chapter" class="cnm-select-filter" aria-label="Filter by chapter">
                    <option value="all">All Chapters</option>
                    <?php foreach (($facets['chapters'] ?? []) as $ch): ?>
                        <option value="<?php echo esc_attr($ch['title']); ?>" <?php selected($filters['chapter'], $ch['title']); ?>>
                            <?php echo esc_html($ch['title']); ?> (<?php echo (int) $ch['count']; ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Flash-Quiz Occlusion Vault Bar -->
            <div class="cnm-res-vault-bar" id="cnmResourceVaultBar">
                <div class="cnm-res-vault-left">
                    <span class="cnm-res-count-pill" id="cnmResVisibleCount">
                        Showing <?php echo count($resources); ?> / <?php echo count($resources); ?> cards
                    </span>
                    <span class="cnm-res-recall-counter cnm-hidden" id="cnmResRecallCounter" aria-live="polite">
                        0 recalled · Tap blurred previews to test recall
                    </span>
                </div>
                <button type="button"
                        class="cnm-btn cnm-btn-outline cnm-occlusion-toggle"
                        id="cnmResourceOcclusionToggle"
                        aria-pressed="false">
                    🧠 Flash-Quiz Occlusion: OFF
                </button>
            </div>
        </div>

        <!-- Resources Grid -->
        <div class="cnm-resources-grid" id="cnm-resources-grid">
            <div class="cnm-empty-state-card" id="cnm-empty-resources" style="<?php echo empty($resources) ? 'display:block;' : 'display:none;'; ?>">
                <p class="cnm-empty-msg">No reference resources found matching your current filter criteria.</p>
                <?php if (!empty($resources)): ?>
                    <button type="button" class="cnm-res-subj-pill" id="cnmResResetFilters">Reset Filters</button>
                <?php endif; ?>
            </div>
            <?php if (!empty($resources)): ?>
                <?php
                $yieldBadges = [
                    'formula_sheet'    => ['⚡ HIGH-YIELD FORMULAS', 'yield-gold'],
                    'cheat_sheet'      => ['💎 RAPID CHEAT SHEET', 'yield-teal'],
                    'concept_diagram'  => ['🗺️ VISUAL CONCEPT MAP', 'yield-cyan'],
                    'problem_strategy' => ['🎯 EXAM SOLVING METHOD', 'yield-purple'],
                ];
                ?>
                <?php foreach ($resources as $res): ?>
                    <?php
                    $rType = (string) ($res['resource_type'] ?? 'cheat_sheet');
                    [$yieldLabel, $yieldClass] = $yieldBadges[$rType] ?? ['⚡ EXAM RESOURCE', 'yield-teal'];
                    $searchBlob = strtolower(trim(
                        (string) ($res['title'] ?? '') . ' '
                        . (string) ($res['chapter_title'] ?? '') . ' '
                        . (string) ($res['subject_label'] ?? $res['subject_key'] ?? '') . ' '
                        . (string) ($res['summary'] ?? '') . ' '
                        . $yieldLabel
                    ));
                    ?>
                    <article class="cnm-resource-card" id="card-<?php echo esc_attr($res['resource_uid']); ?>"
                             data-resource-uid="<?php echo esc_attr($res['resource_uid']); ?>"
                             data-type="<?php echo esc_attr($res['resource_type']); ?>"
                             data-subject="<?php echo esc_attr($res['subject_key']); ?>"
                             data-chapter="<?php echo esc_attr($res['chapter_title']); ?>"
                             data-search-blob="<?php echo esc_attr($searchBlob); ?>">
                        <div class="cnm-resource-card-header">
                            <span class="cnm-resource-type-badge cnm-badge-<?php echo esc_attr($res['resource_type']); ?>">
                                <?php echo esc_html(str_replace('_', ' ', strtoupper($res['resource_type']))); ?>
                            </span>
                            <span class="cnm-resource-subject-tag"><?php echo esc_html($res['subject_label'] ?? ucfirst($res['subject_key'])); ?></span>
                        </div>

                        <div class="cnm-res-yield-row">
                            <span class="cnm-res-yield-badge <?php echo esc_attr($yieldClass); ?>"><?php echo esc_html($yieldLabel); ?></span>
                            <span class="cnm-res-exam-badge">JEE / NEET</span>
                        </div>

                        <h3 class="cnm-resource-card-title"><?php echo esc_html($res['title']); ?></h3>
                        <p class="cnm-resource-card-chapter"><?php echo esc_html($res['chapter_title']); ?></p>

                        <?php if (!empty($res['summary'])): ?>
                            <div class="cnm-res-occlusion-wrap">
                                <p class="cnm-resource-card-summary"><?php echo esc_html($res['summary']); ?></p>
                                <button type="button"
                                        class="cnm-res-reveal-pill"
                                        data-uid="<?php echo esc_attr($res['resource_uid']); ?>"
                                        aria-expanded="false">
                                    👁️ Tap to Reveal Recall
                                </button>
                            </div>
                        <?php endif; ?>

                        <!-- Card Actions -->
                        <div class="cnm-resource-card-actions">
                            <button type="button" class="cnm-btn cnm-btn-primary cnm-btn-view-resource"
                                    data-uid="<?php echo esc_attr($res['resource_uid']); ?>"
                                    data-title="<?php echo esc_attr($res['title']); ?>"
                                    data-type="<?php echo esc_attr($res['resource_type']); ?>"
                                    data-summary="<?php echo esc_attr($res['summary'] ?? ''); ?>">
                                View Resource
                            </button>

                            <?php if (!$isParentView): ?>
                                <button type="button" class="cnm-btn cnm-btn-bookmark <?php echo !empty($res['is_bookmarked']) ? 'is-bookmarked' : ''; ?>"
                                        data-uid="<?php echo esc_attr($res['resource_uid']); ?>"
                                        title="<?php echo !empty($res['is_bookmarked']) ? 'Remove bookmark' : 'Bookmark this resource'; ?>"
                                        aria-label="<?php echo !empty($res['is_bookmarked']) ? 'Remove bookmark' : 'Bookmark this resource'; ?>">
                                    <span class="cnm-bookmark-icon" aria-hidden="true"><?php echo !empty($res['is_bookmarked']) ? '★' : '☆'; ?></span>
                                    <span class="cnm-bookmark-text"><?php echo !empty($res['is_bookmarked']) ? 'Saved' : 'Save'; ?></span>
                                </button>

                                <button type="button" class="cnm-btn cnm-btn-outline cnm-btn-ask-doubt"
                                        data-uid="<?php echo esc_attr($res['resource_uid']); ?>"
                                        data-title="<?php echo esc_attr($res['title']); ?>"
                                        aria-label="Ask doubt about this resource">
                                    Ask Doubt
                                </button>
                            <?php endif; ?>
                        </div>
                        <?php
                        if (function_exists('cnm_enqueue_print_style')) {
                            cnm_enqueue_print_style('css/student-learning.css', 'cnm-student-learning');
                        }
                        if (function_exists('cnm_enqueue_print_script')) {
                            cnm_enqueue_print_script('js/cnm-offline-pwa.js', 'cnm-offline-pwa', [], true);
                        }
                        $resSnap = wp_json_encode([
                            'uid'     => (string) ($res['resource_uid'] ?? ''),
                            'title'   => (string) ($res['title'] ?? ''),
                            'chapter' => (string) ($res['chapter_title'] ?? ''),
                            'summary' => (string) ($res['summary'] ?? ''),
                        ]);
                        ?>
                        <div class="cnm-offline-pack-bar"
                             data-cnm-offline-pack="<?php echo esc_attr('resource_' . ($res['resource_uid'] ?? '')); ?>"
                             data-cnm-pack-urls="[]"
                             data-cnm-pack-snapshot="<?php echo esc_attr($resSnap ?: '{}'); ?>">
                            <span class="cnm-offline-badge" data-cnm-pack-badge>Online only</span>
                            <div class="cnm-learning-actions">
                                <button type="button" class="cnm-learning-btn" data-cnm-pack-save>Save Offline</button>
                                <button type="button" class="cnm-learning-btn cnm-learning-btn--danger is-hidden" data-cnm-pack-delete>Remove</button>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- Academic Doubts Overview Section -->
        <section class="cnm-doubts-section" id="cnmDoubtsSection">
            <div class="cnm-doubts-header">
                <h2 class="cnm-section-title">Academic Doubts &amp; Assistance</h2>
                <span class="cnm-tag-pill cnm-tag-teal">Direct Tutor Support</span>
            </div>

            <?php if ($isParentView): ?>
                <div class="cnm-parent-doubts-summary" id="cnmParentDoubtsSummary">
                    <div class="cnm-parent-doubts-card">
                        <span class="cnm-parent-doubts-icon">🔒</span>
                        <div class="cnm-parent-doubts-info">
                            <p class="cnm-parent-doubts-title">Private Academic Support</p>
                            <p class="cnm-parent-doubts-text">
                                The student has submitted <strong><?php echo (int) $doubts['total_count']; ?></strong> questions
                                (<strong><?php echo (int) $doubts['resolved_count']; ?></strong> resolved). Individual question details,
                                drafts, and personal notes are confidential to the student and faculty.
                            </p>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <div class="cnm-student-doubts-summary" id="cnmStudentDoubtsSummary">
                    <p class="cnm-doubts-intro">
                        Have questions about a formula or problem strategy? Ask your dedicated mentor directly from any resource card.
                    </p>
                    <div class="cnm-doubts-list" id="cnm-doubts-list">
                        <?php if (empty($doubts['items'])): ?>
                            <p class="cnm-no-doubts-yet">No active doubts. Use the "Ask Doubt" button on any resource card to ask a question.</p>
                        <?php else: ?>
                            <?php foreach ($doubts['items'] as $d): ?>
                                <div class="cnm-doubt-item-card" data-doubt-id="<?php echo (int) $d['id']; ?>">
                                    <div class="cnm-doubt-item-header">
                                        <span class="cnm-doubt-status-pill cnm-status-<?php echo esc_attr($d['status']); ?>">
                                            <?php echo esc_html(strtoupper($d['status'])); ?>
                                        </span>
                                        <span class="cnm-doubt-date"><?php echo esc_html(substr($d['created_at'], 0, 10)); ?></span>
                                    </div>
                                    <h4 class="cnm-doubt-item-title"><?php echo esc_html($d['title']); ?></h4>
                                    <?php if (!empty($d['source_title'])): ?>
                                        <span class="cnm-doubt-source">Ref: <?php echo esc_html($d['source_title']); ?></span>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </section>

    <?php endif; ?>

    <!-- Modal: View Resource Preview -->
    <div class="cnm-modal-backdrop cnm-u-hidden" id="cnmResourceModal" role="dialog" aria-modal="true" aria-hidden="true">
        <div class="cnm-modal-box">
            <div class="cnm-modal-header">
                <h2 class="cnm-modal-title" id="cnm-modal-title">Resource Detail</h2>
                <button type="button" class="cnm-modal-close" id="cnm-modal-close" aria-label="Close dialog">&times;</button>
            </div>
            <div class="cnm-modal-body" id="cnm-modal-body">
                <p id="cnm-modal-desc"></p>
                <div id="cnm-modal-content-area" class="cnm-modal-content-area"></div>
            </div>
            <div class="cnm-modal-footer">
                <button type="button" class="cnm-btn cnm-btn-secondary" id="cnm-modal-dismiss">Close</button>
            </div>
        </div>
    </div>

    <?php if (!$isParentView): ?>
        <!-- Drawer: Contextual Doubt Submission -->
        <div class="cnm-drawer-backdrop cnm-u-hidden" id="cnmDoubtDrawer" aria-hidden="true">
            <div class="cnm-drawer-box">
                <div class="cnm-drawer-header">
                    <h2 class="cnm-drawer-title">Ask a Doubt</h2>
                    <button type="button" class="cnm-drawer-close" id="cnm-drawer-close" aria-label="Close drawer">&times;</button>
                </div>
                <div class="cnm-drawer-body">
                    <div class="cnm-doubt-context-banner" id="cnm-doubt-context-banner">
                        <span class="cnm-context-label">Context:</span>
                        <strong id="cnm-doubt-target-title">Resource Title</strong>
                    </div>

                    <form id="cnmDoubtForm" onsubmit="return false;">
                        <input type="hidden" id="cnm-doubt-res-uid" value="">
                        
                        <div class="cnm-form-group">
                            <label for="cnm-doubt-title">Question Summary</label>
                            <input type="text" id="cnm-doubt-title" class="cnm-form-input" placeholder="e.g. How does step 3 apply in 3D coordinates?" required>
                        </div>

                        <div class="cnm-form-group">
                            <label for="cnm-doubt-content">Detailed Question</label>
                            <textarea id="cnm-doubt-content" class="cnm-form-textarea" rows="4" placeholder="Explain where you got stuck or what you tried..." required></textarea>
                        </div>

                        <div class="cnm-form-group">
                            <label for="cnm-doubt-note">Private Note / Working (Optional)</label>
                            <textarea id="cnm-doubt-note" class="cnm-form-textarea" rows="2" placeholder="Your current working or assumptions..."></textarea>
                        </div>

                        <div class="cnm-doubt-form-actions">
                            <button type="button" class="cnm-btn cnm-btn-secondary" id="cnm-btn-save-draft">Save Draft</button>
                            <button type="button" class="cnm-btn cnm-btn-primary" id="cnm-btn-submit-doubt">Submit Doubt</button>
                        </div>
                        <div id="cnm-doubt-status" class="cnm-form-status" aria-live="polite"></div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script type="application/json" id="cnmReinforceResourcesCfgJson"><?php echo wp_json_encode([
    'restBase'      => esc_url_raw(rest_url('cnm-dashboard/v1')),
    'nonce'         => wp_create_nonce('wp_rest'),
    'isParentView'  => !empty($isParentView),
    'filterType'    => (string) ($filters['type'] ?? 'all'),
    'filterSubject' => (string) ($filters['subject'] ?? 'all'),
    'filterChapter' => (string) ($filters['chapter'] ?? 'all'),
    'filterQ'       => (string) ($filters['q'] ?? ''),
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php cnm_enqueue_print_script('js/reinforce-widgets.js', 'cnm-reinforce-widgets-js', [], false, true); ?>
