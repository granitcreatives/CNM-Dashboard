<?php
/**
 * Template: REINFORCE Topic & Practice Map
 *
 * Route: /dashboard/reinforce/map
 * Displays hierarchical exam/subject/chapter/skill filter map showing
 * honest prerequisite & RECONNECT concept status and launch actions.
 *
 * Conforms to:
 * - Shared Navy/Inter/Gold/Teal design system
 * - >= 44x44px touch targets on all interactive controls
 * - Responsive 1440x900, 390x844, and 320px with zero horizontal scroll
 */

if (!defined('ABSPATH')) {
    exit;
}

$hasAccess = !empty($has_access);
$student = $student ?? ['id' => 0, 'name' => 'Student', 'target_exam' => 'JEE'];
$subjects = $subjects ?? [];
$filterOptions = $filter_options ?? [];
$activeFilters = $active_filters ?? ['exam' => 'all', 'subject' => 'all', 'chapter' => 'all', 'skill' => 'all', 'status' => 'all', 'search' => ''];
$totalSets = (int) ($total_sets ?? 0);
$isParentView = !empty($is_parent_view);
$returnTo = $return_to ?? '';
$returnToUrl = $return_to_url ?? '';
$returnToLabel = $return_to_label ?? '';

$pulseSnapshot = null;
$pulseStudentId = (int) ($student['id'] ?? ($studentId ?? 0));
if ($hasAccess && $pulseStudentId > 0 && class_exists(\CNM\Dashboard\App\Services\Intelligence\StudentPulseService::class)) {
    try {
        $pulseSvc = function_exists('cnm_app')
            ? cnm_app(\CNM\Dashboard\App\Services\Intelligence\StudentPulseService::class)
            : new \CNM\Dashboard\App\Services\Intelligence\StudentPulseService();
        $pulseSnapshot = $pulseSvc->getPulseSnapshot($pulseStudentId);
    } catch (\Throwable $e) {
        $pulseSnapshot = null;
    }
}

// Build home URL with parent and return context
$homeUrlParams = [];
if (!empty($returnTo)) {
    $homeUrlParams['return_to'] = $returnTo;
}
if ($isParentView && !empty($student['id'])) {
    $homeUrlParams['student_id'] = (int) $student['id'];
}
$homeUrl = site_url('/dashboard/reinforce') . (!empty($homeUrlParams) ? '?' . http_build_query($homeUrlParams) : '');
?>

<div class="cnm-reinforce-container" id="cnmReinforceMap">
    <!-- Top Announcement / Parent Notice -->
    <?php if ($isParentView): ?>
        <div class="cnm-reinforce-banner cnm-parent-notice-banner" id="cnmParentNotice">
            <span class="cnm-banner-icon" aria-hidden="true">👁️</span>
            <div class="cnm-banner-text">
                <strong>Parent Observer Mode</strong>: You are viewing the curriculum topic map in read-only mode.
            </div>
        </div>
    <?php endif; ?>

    <?php if (!$isParentView && (!empty($is_trial_expired_readonly) || !empty($viewModel['is_trial_expired_readonly']) || !empty($payload['is_trial_expired_readonly'])) && function_exists('cnm_render_pro_upgrade_gate_html')): ?>
        <?php echo cnm_render_pro_upgrade_gate_html(['program' => 'reinforce', 'is_readonly_banner' => true]); ?>
    <?php endif; ?>

    <!-- Navigation Header -->
    <div class="cnm-map-top-bar">
        <div class="cnm-map-top-actions">
            <a href="<?php echo esc_url($homeUrl); ?>" class="cnm-btn cnm-btn-outline cnm-btn-back" id="cnm-btn-return-home">
                <span aria-hidden="true">←</span>
                <span>Back to Practice Home</span>
            </a>
            <?php if (!empty($returnToUrl)): ?>
                <a href="<?php echo esc_url($returnToUrl); ?>" class="cnm-btn cnm-btn-outline cnm-btn-back" id="cnm-btn-return-context">
                    <span aria-hidden="true">←</span>
                    <span>Back to <?php echo esc_html($returnToLabel ?: 'Previous Screen'); ?></span>
                </a>
            <?php endif; ?>
        </div>
        <div class="cnm-map-meta">
            <span class="cnm-meta-pill"><?php echo esc_html($student['target_exam'] ?? 'JEE'); ?> CURRICULUM</span>
            <span class="cnm-meta-count" id="cnm-total-sets-count"><?php echo (int) $totalSets; ?> Total Practice Sets</span>
        </div>
    </div>

    <?php if (!$hasAccess): ?>
        <!-- Unentitled State -->
        <div class="cnm-reinforce-unentitled-card" id="cnm-reinforce-unentitled-card">
            <div class="cnm-unentitled-badge">REINFORCE PROGRAMME</div>
            <div class="cnm-unentitled-actions" style="display:flex;gap:10px;flex-wrap:wrap;justify-content:center;margin-top:16px;">
                <?php $rfTrial = function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status(0) : []; if (!empty($rfTrial['can_start_trial'])): ?>
                    <button type="button" class="cnm-upg-btn-primary" data-cnm-start-trial="reinforce_gate">Start 7-Day Free Trial</button>
                <?php endif; ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=reinforce_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REINFORCE Pro &rarr;</a>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare All Plans</a>
            </div>
            <h1 class="cnm-unentitled-title">Topic &amp; Practice Map</h1>
            <p class="cnm-unentitled-desc">
                Access to the structured topic and skill practice map requires an active REINFORCE entitlement.
            </p>
            <div class="cnm-unentitled-notice">
                <span class="cnm-notice-icon">🔒</span>
                <span>Please contact your mentor or admissions advisor to activate problem-solving practice access.</span>
            </div>
            <div class="cnm-unentitled-actions">
                <a href="<?php echo esc_url($homeUrl); ?>" class="cnm-btn cnm-btn-primary" id="cnm-btn-return-home-unentitled">
                    Return to REINFORCE Home
                </a>
            </div>
        </div>
    <?php else: ?>

        <!-- Map Hero Header -->
        <div class="cnm-reinforce-hero cnm-map-hero">
            <div>
                <h1 class="cnm-hero-title">Topic &amp; Practice Map</h1>
                <p class="cnm-hero-subtitle">
                    Systematic exam syllabus mapping with honest prerequisite tracking and RECONNECT concept linkage.
                </p>
            </div>
        </div>



        <?php
        $activeSubjRaw = trim((string) ($activeFilters['subject'] ?? ($_GET['subject'] ?? 'all')));
        $activeSubjNorm = strtolower($activeSubjRaw !== '' ? $activeSubjRaw : 'all');
        if ($activeSubjNorm === 'math' || $activeSubjNorm === 'maths') {
            $activeSubjNorm = 'mathematics';
        } elseif ($activeSubjNorm === 'bio') {
            $activeSubjNorm = 'biology';
        }
        $subjectDisplayNames = [
            'physics'     => 'Physics',
            'chemistry'   => 'Chemistry',
            'mathematics' => 'Mathematics',
            'biology'     => 'Biology',
        ];
        $activeSubjLabel = $subjectDisplayNames[$activeSubjNorm] ?? ($activeSubjNorm !== 'all' ? ucwords($activeSubjNorm) : '');
        $mapResetUrl = site_url('/dashboard/reinforce/map') . (!empty($homeUrlParams) ? '?' . http_build_query($homeUrlParams) : '');

        // Spotlight #1 Highest-ROI Unmastered Chapter (#cnmMapNextBestCard)
        $chapterAccLookup = [];
        $chapterAvgSecLookup = [];
        if (is_array($pulseSnapshot) && !empty($pulseSnapshot['chapter_mastery'])) {
            foreach ((array) $pulseSnapshot['chapter_mastery'] as $cmNode) {
                $cmLid = (int) ($cmNode['lesson_id'] ?? 0);
                if ($cmLid > 0) {
                    $chapterAccLookup[$cmLid] = $cmNode['accuracy_pct'];
                    $chapterAvgSecLookup[$cmLid] = $cmNode['avg_seconds'] ?? null;
                }
            }
        }

        $nextBestCandidate = null;
        $nextBestRank = 999999.0;
        foreach ($subjects as $nbSubj) {
            foreach (($nbSubj['chapters'] ?? []) as $nbChap) {
                foreach (($nbChap['sets'] ?? []) as $nbSet) {
                    $nbLid = (int) ($nbSet['lesson_id'] ?? ($nbSet['id'] ?? 0));
                    $nbAttStatus = (string) ($nbSet['attempt']['status'] ?? 'not_started');
                    $nbCompleted = ($nbAttStatus === 'completed');
                    $nbAcc = $chapterAccLookup[$nbLid] ?? null;
                    if ($nbAcc === null && $nbCompleted) {
                        $nbQTotal = max(1, (int) ($nbSet['attempt']['total_questions'] ?? ($nbSet['question_count'] ?? 1)));
                        $nbAcc = round(((float) ($nbSet['attempt']['score'] ?? 0) / $nbQTotal) * 100, 1);
                    }
                    $nbIsMastered = ($nbCompleted && $nbAcc !== null && (float) $nbAcc >= 75.0);
                    $nbConceptReady = !empty($nbSet['linked_concept']['is_ready']);

                    if (!$nbIsMastered) {
                        if ($nbAttStatus === 'in_progress') {
                            $rank = 10.0;
                            $roiBadge = 'In Progress — Quick Win';
                            $roiReason = 'Resume your active attempt to lock in chapter mastery.';
                        } elseif ($nbCompleted && $nbAcc !== null) {
                            $rank = 20.0 + (float) $nbAcc;
                            $roiBadge = number_format((float) $nbAcc, 0) . '% Accuracy — Priority Fix';
                            $roiReason = 'Lowest accuracy chapter in this view — re-solve to recover marks fastest.';
                        } elseif ($nbConceptReady) {
                            $rank = 120.0 - min(20, (int) ($nbSet['question_count'] ?? 0));
                            $roiBadge = 'Concept Ready — High ROI';
                            $roiReason = 'Concept lecture finished — lock it into problem-solving muscle memory next.';
                        } else {
                            $rank = 220.0 - min(20, (int) ($nbSet['question_count'] ?? 0));
                            $roiBadge = 'Unmastered Chapter';
                            $roiReason = 'Untouched high-yield chapter ready for calibration.';
                        }
                    } else {
                        $rank = 1000.0 + (float) ($nbAcc ?? 75.0);
                        $roiBadge = 'Speed & Retention Polish';
                        $roiReason = 'Chapter mastered (' . number_format((float) $nbAcc, 0) . '%) — sharpen timed velocity.';
                    }

                    if ($rank < $nextBestRank) {
                        $nextBestRank = $rank;
                        $nextBestCandidate = [
                            'lesson_id'   => $nbLid,
                            'title'       => (string) ($nbSet['title'] ?? ''),
                            'subject'     => (string) ($nbSet['subject_name'] ?? ($nbSubj['name'] ?? '')),
                            'chapter'     => (string) ($nbSet['chapter_name'] ?? ($nbChap['name'] ?? '')),
                            'questions'   => (int) ($nbSet['question_count'] ?? 0),
                            'minutes'     => (int) ($nbSet['duration_minutes'] ?? 15),
                            'roi_badge'   => $roiBadge,
                            'roi_reason'  => $roiReason,
                            'cta_label'   => $nbAttStatus === 'in_progress' ? 'Resume Chapter Practice →' : ($nbCompleted ? 'Review High-ROI Set →' : 'Start High-ROI Practice →'),
                            'url'         => (string) ($nbSet['url'] ?? site_url('/dashboard/reinforce/workspace/' . $nbLid)),
                        ];
                    }
                }
            }
        }
        ?>

        <?php if ($nextBestCandidate !== null): ?>
            <section class="cnm-map-next-best-card" id="cnmMapNextBestCard" aria-label="Highest-ROI Recommended Chapter">
                <div class="cnm-nb-main">
                    <div class="cnm-nb-eyebrow-row">
                        <span class="cnm-nb-eyebrow">🎯 #1 HIGHEST-ROI CHAPTER</span>
                        <span class="cnm-nb-roi-badge"><?php echo esc_html($nextBestCandidate['roi_badge']); ?></span>
                    </div>
                    <h2 class="cnm-nb-title"><?php echo esc_html($nextBestCandidate['chapter']); ?> &mdash; <?php echo esc_html($nextBestCandidate['title']); ?></h2>
                    <p class="cnm-nb-desc"><?php echo esc_html($nextBestCandidate['roi_reason']); ?></p>
                    <div class="cnm-nb-meta">
                        <span>📚 <?php echo esc_html($nextBestCandidate['subject']); ?></span>
                        <span>📝 <?php echo (int) $nextBestCandidate['questions']; ?> Questions</span>
                        <span>⏱️ ~<?php echo (int) $nextBestCandidate['minutes']; ?> mins</span>
                    </div>
                </div>
                <div class="cnm-nb-action">
                    <?php if ($isParentView): ?>
                        <span class="cnm-badge-observer" id="cnmMapNextBestObserver">Observer Mode (Read-Only)</span>
                    <?php else: ?>
                        <a href="<?php echo esc_url($nextBestCandidate['url']); ?>" class="cnm-btn cnm-btn-primary" id="cnmMapNextBestBtn">
                            <?php echo esc_html($nextBestCandidate['cta_label']); ?>
                        </a>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- Filter Controls Bar -->
        <section class="cnm-map-filter-bar" aria-label="Topic Map Filters">
            <!-- Search Input -->
            <div class="cnm-filter-group cnm-search-group">
                <label for="cnm-map-search-input" class="cnm-filter-label">Search</label>
                <div class="cnm-search-wrap">
                    <span class="cnm-search-icon" aria-hidden="true">🔍</span>
                    <input type="text"
                           id="cnm-map-search-input"
                           class="cnm-input cnm-search-input"
                           placeholder="Filter by chapter, topic, or keyword..."
                           value="<?php echo esc_attr($activeFilters['search'] ?? ''); ?>">
                </div>
            </div>

            <!-- Exam Select -->
            <div class="cnm-filter-group">
                <label for="cnm-filter-exam" class="cnm-filter-label">Exam Track</label>
                <select id="cnm-filter-exam" class="cnm-select">
                    <?php foreach (($filterOptions['exams'] ?? []) as $eOpt): ?>
                        <option value="<?php echo esc_attr($eOpt['key']); ?>" <?php selected($activeFilters['exam'] ?? 'all', $eOpt['key']); ?>>
                            <?php echo esc_html($eOpt['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Subject Select -->
            <div class="cnm-filter-group">
                <label for="cnm-filter-subject" class="cnm-filter-label">Subject</label>
                <select id="cnm-filter-subject" class="cnm-select">
                    <?php foreach (($filterOptions['subjects'] ?? []) as $sOpt): ?>
                        <option value="<?php echo esc_attr($sOpt['key']); ?>" <?php selected($activeSubjNorm, strtolower((string) $sOpt['key'])); ?>>
                            <?php echo esc_html($sOpt['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Chapter Select -->
            <div class="cnm-filter-group">
                <label for="cnm-filter-chapter" class="cnm-filter-label">Chapter</label>
                <select id="cnm-filter-chapter" class="cnm-select">
                    <?php foreach (($filterOptions['chapters'] ?? []) as $cOpt): ?>
                        <option value="<?php echo esc_attr($cOpt['key']); ?>" <?php selected($activeFilters['chapter'] ?? 'all', $cOpt['key']); ?>>
                            <?php echo esc_html($cOpt['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Skill Tag Select -->
            <div class="cnm-filter-group">
                <label for="cnm-filter-skill" class="cnm-filter-label">Skill Level</label>
                <select id="cnm-filter-skill" class="cnm-select">
                    <?php foreach (($filterOptions['skills'] ?? []) as $skOpt): ?>
                        <option value="<?php echo esc_attr($skOpt['key']); ?>" <?php selected($activeFilters['skill'] ?? 'all', $skOpt['key']); ?>>
                            <?php echo esc_html($skOpt['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Select -->
            <div class="cnm-filter-group">
                <label for="cnm-filter-status" class="cnm-filter-label">Status</label>
                <select id="cnm-filter-status" class="cnm-select">
                    <?php foreach (($filterOptions['statuses'] ?? []) as $stOpt): ?>
                        <option value="<?php echo esc_attr($stOpt['key']); ?>" <?php selected($activeFilters['status'] ?? 'all', $stOpt['key']); ?>>
                            <?php echo esc_html($stOpt['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Reset Action -->
            <div class="cnm-filter-group cnm-reset-group">
                <button type="button" class="cnm-btn cnm-btn-secondary" id="cnm-btn-reset-filters">
                    Reset
                </button>
            </div>
        </section>

        <!-- Active Subject Deep-Link Filter Chip -->
        <div class="cnm-map-active-chip-bar <?php echo $activeSubjNorm === 'all' ? 'cnm-hidden' : ''; ?>"
             id="cnmMapActiveFilterChip"
             data-active-subject="<?php echo esc_attr($activeSubjNorm); ?>">
            <span class="cnm-map-chip-label" id="cnmMapActiveFilterText">
                Showing: <strong><?php echo esc_html($activeSubjLabel ?: 'All Subjects'); ?></strong>
            </span>
            <button type="button" class="cnm-map-chip-reset" id="cnmMapActiveFilterResetBtn">
                Reset All ✕
            </button>
        </div>

        <!-- Topic Map Tree -->
        <main class="cnm-map-tree" id="cnm-map-tree" aria-label="Curriculum Hierarchy">
            <!-- No-match / Empty State (Unconditionally rendered for client-side filter recovery) -->
            <div class="cnm-no-match-card" id="cnm-reinforce-no-match-card" style="display: <?php echo empty($subjects) ? '' : 'none'; ?>;">
                <div class="cnm-no-match-icon" aria-hidden="true">🎯</div>
                <h2 class="cnm-no-match-title">No Matching Practice Sets Found</h2>
                <p class="cnm-no-match-desc">
                    No published problem sets match your current filter selections. Try clearing your filters or changing search keywords.
                </p>
                <button type="button" class="cnm-btn cnm-btn-primary" id="cnm-btn-no-match-reset">
                    Reset Filters
                </button>
            </div>

            <?php if (!empty($subjects)): ?>
                <?php foreach ($subjects as $subj): ?>
                    <section class="cnm-subject-block" data-subject-key="<?php echo esc_attr($subj['key']); ?>" id="cnm-subject-block-<?php echo esc_attr($subj['key']); ?>">
                        <div class="cnm-subject-header">
                            <div class="cnm-subject-title-wrap">
                                <span class="cnm-subject-badge"><?php echo esc_html(strtoupper($subj['key'])); ?></span>
                                <h2 class="cnm-subject-title"><?php echo esc_html($subj['name']); ?></h2>
                            </div>
                            <span class="cnm-subject-stats">
                                <?php echo (int) $subj['completed_sets']; ?> / <?php echo (int) $subj['total_sets']; ?> Sets Solved
                            </span>
                        </div>

                        <div class="cnm-chapters-list">
                            <?php foreach ($subj['chapters'] as $chap): ?>
                                <div class="cnm-chapter-card" id="cnm-chapter-<?php echo esc_attr(sanitize_title($chap['name'])); ?>">
                                    <div class="cnm-chapter-header">
                                        <h3 class="cnm-chapter-title"><?php echo esc_html($chap['name']); ?></h3>
                                        <span class="cnm-chapter-badge">
                                            <?php echo (int) $chap['completed_sets']; ?> / <?php echo (int) $chap['total_sets']; ?> Completed
                                        </span>
                                    </div>

                                    <div class="cnm-sets-list">
                                        <?php foreach ($chap['sets'] as $set): ?>
                                            <?php
                                             $attempt = $set['attempt'];
                                             $isCompleted = ($attempt['status'] === 'completed');
                                             $isInProgress = ($attempt['status'] === 'in_progress');
                                             $linkedConc = $set['linked_concept'];
                                             $setChapterVal = $set['chapter_id'] ? (string) $set['chapter_id'] : $set['chapter_name'];
                                            ?>
                                            <div class="cnm-map-set-row"
                                                 data-exam="<?php echo esc_attr($set['exam_track'] ?? 'jee'); ?>"
                                                 data-subject="<?php echo esc_attr($set['subject_key']); ?>"
                                                 data-chapter="<?php echo esc_attr($setChapterVal); ?>"
                                                 data-skill="<?php echo esc_attr($set['skill_tag']); ?>"
                                                 data-status="<?php echo esc_attr($attempt['status']); ?>"
                                                 id="cnm-map-row-<?php echo (int) $set['id']; ?>">
                                                
                                                <div class="cnm-set-main">
                                                    <div class="cnm-set-title-wrap">
                                                        <span class="cnm-skill-pill cnm-skill-<?php echo esc_attr($set['skill_tag']); ?>">
                                                            <?php echo esc_html(strtoupper($set['skill_tag'])); ?>
                                                        </span>
                                                        <h4 class="cnm-set-title"><?php echo esc_html($set['title']); ?></h4>
                                                    </div>

                                                    <div class="cnm-set-meta-line">
                                                        <span class="cnm-meta-text">📝 <?php echo (int) $set['question_count']; ?> Questions</span>
                                                        <span class="cnm-meta-text">⏱️ ~<?php echo (int) $set['duration_minutes']; ?> mins</span>

                                                        <!-- Honest Prerequisite Status -->
                                                        <?php if (!empty($linkedConc['has_concept'])): ?>
                                                            <?php if ($linkedConc['is_ready']): ?>
                                                                <span class="cnm-prereq-badge cnm-prereq-ready" title="Concept lecture completed">
                                                                    ✓ Concept Completed
                                                                </span>
                                                            <?php else: ?>
                                                                <a href="<?php echo esc_url($linkedConc['url']); ?>" class="cnm-prereq-badge cnm-prereq-needed" title="Recommended: Watch concept lecture first">
                                                                    📖 Watch Concept First
                                                                </a>
                                                            <?php endif; ?>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>

                                                <div class="cnm-set-action-wrap">
                                                    <?php if ($isParentView): ?>
                                                        <?php if ($isCompleted): ?>
                                                            <span class="cnm-status-text cnm-status-completed">
                                                                ✓ Solved (<?php echo (int) $attempt['score']; ?>/<?php echo (int) $attempt['total_questions']; ?>)
                                                            </span>
                                                            <span class="cnm-badge-observer">Read-Only</span>
                                                        <?php elseif ($isInProgress): ?>
                                                            <span class="cnm-badge-observer">In Progress (Observer)</span>
                                                        <?php else: ?>
                                                            <span class="cnm-badge-observer">Unattempted (Observer)</span>
                                                        <?php endif; ?>
                                                    <?php else: ?>
                                                        <?php if ($isCompleted): ?>
                                                            <span class="cnm-status-text cnm-status-completed">
                                                                ✓ Solved (<?php echo (int) $attempt['score']; ?>/<?php echo (int) $attempt['total_questions']; ?>)
                                                            </span>
                                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-outline" id="cnm-btn-launch-<?php echo (int) $set['id']; ?>">
                                                                Review Set
                                                            </a>
                                                        <?php elseif ($isInProgress): ?>
                                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-primary" id="cnm-btn-launch-<?php echo (int) $set['id']; ?>">
                                                                Resume (Attempt #<?php echo (int) $attempt['attempt_number']; ?>) →
                                                            </a>
                                                        <?php else: ?>
                                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-primary" id="cnm-btn-launch-<?php echo (int) $set['id']; ?>">
                                                                Start Practice →
                                                            </a>
                                                        <?php endif; ?>
                                                        <button type="button" class="cnm-btn cnm-btn-sm cnm-btn-outline cnm-add-to-plan-btn"
                                                                data-task-title="<?php echo esc_attr('Practice: ' . ($set['title'] ?? 'Set')); ?>"
                                                                data-task-subject="<?php echo esc_attr(strtolower($subj['key'] ?? 'physics')); ?>"
                                                                data-task-duration="<?php echo (int) ($set['duration_minutes'] ?? 30); ?>"
                                                                data-source-id="<?php echo esc_attr('practice_set_' . (int) ($set['id'] ?? 0)); ?>"
                                                                data-source-url="<?php echo esc_url((string) ($set['url'] ?? '')); ?>"
                                                                data-completion-criterion="<?php echo esc_attr('Complete practice set: ' . ($set['title'] ?? 'Set')); ?>"
                                                                title="Add to Weekly Plan">
                                                            + Add to plan
                                                        </button>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </section>
                <?php endforeach; ?>
            <?php endif; ?>
        </main>

    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('cnm-map-search-input');
    const examSelect = document.getElementById('cnm-filter-exam');
    const subjectSelect = document.getElementById('cnm-filter-subject');
    const chapterSelect = document.getElementById('cnm-filter-chapter');
    const skillSelect = document.getElementById('cnm-filter-skill');
    const statusSelect = document.getElementById('cnm-filter-status');
    const resetBtn = document.getElementById('cnm-btn-reset-filters');
    const noMatchResetBtn = document.getElementById('cnm-btn-no-match-reset');
    const activeChipBar = document.getElementById('cnmMapActiveFilterChip');
    const activeChipText = document.getElementById('cnmMapActiveFilterText');
    const activeChipResetBtn = document.getElementById('cnmMapActiveFilterResetBtn');
    const mapResetBaseUrl = <?php echo wp_json_encode($mapResetUrl); ?>;
    const serverSubjectFilter = <?php echo wp_json_encode($activeSubjNorm); ?>;
    const subjectLabels = {
        physics: 'Physics',
        chemistry: 'Chemistry',
        mathematics: 'Mathematics',
        biology: 'Biology'
    };

    function syncActiveFilterChip(subjKey) {
        if (!activeChipBar) return;
        const clean = String(subjKey || 'all').toLowerCase().trim();
        if (!clean || clean === 'all') {
            activeChipBar.classList.add('cnm-hidden');
            activeChipBar.setAttribute('data-active-subject', 'all');
            return;
        }
        const label = subjectLabels[clean] || (clean.charAt(0).toUpperCase() + clean.slice(1));
        if (activeChipText) {
            activeChipText.innerHTML = '';
            activeChipText.appendChild(document.createTextNode('Showing: '));
            const strong = document.createElement('strong');
            strong.textContent = label;
            activeChipText.appendChild(strong);
        }
        activeChipBar.setAttribute('data-active-subject', clean);
        activeChipBar.classList.remove('cnm-hidden');
    }

    function navigateWithSubject(subjKey) {
        if (!mapResetBaseUrl) return;
        const sep = mapResetBaseUrl.indexOf('?') !== -1 ? '&' : '?';
        if (subjKey && subjKey !== 'all') {
            window.location.href = mapResetBaseUrl + sep + 'subject=' + encodeURIComponent(subjKey);
        } else {
            window.location.href = mapResetBaseUrl;
        }
    }

    function applyFilters() {
        const q = (searchInput ? searchInput.value : '').toLowerCase().trim();
        const exam = (examSelect ? examSelect.value : 'all').toLowerCase();
        const subj = (subjectSelect ? subjectSelect.value : 'all').toLowerCase();
        const chap = (chapterSelect ? chapterSelect.value : 'all').toLowerCase();
        const skill = (skillSelect ? skillSelect.value : 'all').toLowerCase();
        const status = (statusSelect ? statusSelect.value : 'all').toLowerCase();

        syncActiveFilterChip(subj);

        const rows = document.querySelectorAll('.cnm-map-set-row');
        let visibleCount = 0;

        rows.forEach(row => {
            const rowExam = (row.getAttribute('data-exam') || '').toLowerCase();
            const rowSubj = (row.getAttribute('data-subject') || '').toLowerCase();
            const rowChap = (row.getAttribute('data-chapter') || '').toLowerCase();
            const rowSkill = (row.getAttribute('data-skill') || '').toLowerCase();
            const rowStatus = (row.getAttribute('data-status') || '').toLowerCase();
            const rowText = row.textContent.toLowerCase();

            let match = true;
            if (q && !rowText.includes(q)) match = false;
            if (exam !== 'all' && rowExam !== exam) match = false;
            if (subj !== 'all' && rowSubj !== subj) match = false;
            if (chap !== 'all' && rowChap !== chap) match = false;
            if (skill !== 'all' && rowSkill !== skill) match = false;
            if (status !== 'all' && rowStatus !== status) match = false;

            if (match) {
                row.style.display = '';
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        // Toggle chapter and subject visibility
        document.querySelectorAll('.cnm-chapter-card').forEach(chapCard => {
            const visibleSets = chapCard.querySelectorAll('.cnm-map-set-row:not([style*="display: none"])');
            chapCard.style.display = visibleSets.length > 0 ? '' : 'none';
        });

        document.querySelectorAll('.cnm-subject-block').forEach(sBlock => {
            const visibleChaps = sBlock.querySelectorAll('.cnm-chapter-card:not([style*="display: none"])');
            sBlock.style.display = visibleChaps.length > 0 ? '' : 'none';
        });

        const noMatchCard = document.getElementById('cnm-reinforce-no-match-card');
        if (noMatchCard) {
            noMatchCard.style.display = visibleCount === 0 ? '' : 'none';
        }

        const totalCountEl = document.getElementById('cnm-total-sets-count');
        if (totalCountEl) {
            totalCountEl.textContent = visibleCount + ' Matching Practice Sets';
        }
    }

    if (searchInput) searchInput.addEventListener('input', applyFilters);
    if (examSelect) examSelect.addEventListener('change', applyFilters);
    if (subjectSelect) {
        subjectSelect.addEventListener('change', function() {
            const chosen = (subjectSelect.value || 'all').toLowerCase();
            if (serverSubjectFilter !== 'all' && chosen !== serverSubjectFilter) {
                navigateWithSubject(chosen);
                return;
            }
            applyFilters();
        });
    }
    if (chapterSelect) chapterSelect.addEventListener('change', applyFilters);
    if (skillSelect) skillSelect.addEventListener('change', applyFilters);
    if (statusSelect) statusSelect.addEventListener('change', applyFilters);

    function resetAll() {
        const params = new URLSearchParams(window.location.search || '');
        const hasServerFilters = serverSubjectFilter !== 'all'
            || (params.get('subject') && params.get('subject').toLowerCase() !== 'all')
            || (params.get('exam') && params.get('exam').toLowerCase() !== 'all')
            || (params.get('chapter') && params.get('chapter').toLowerCase() !== 'all')
            || (params.get('skill') && params.get('skill').toLowerCase() !== 'all')
            || (params.get('status') && params.get('status').toLowerCase() !== 'all')
            || !!params.get('q') || !!params.get('search');

        if (hasServerFilters && mapResetBaseUrl) {
            window.location.href = mapResetBaseUrl;
            return;
        }
        if (searchInput) searchInput.value = '';
        if (examSelect) examSelect.value = 'all';
        if (subjectSelect) subjectSelect.value = 'all';
        if (chapterSelect) chapterSelect.value = 'all';
        if (skillSelect) skillSelect.value = 'all';
        if (statusSelect) statusSelect.value = 'all';
        applyFilters();
    }

    if (resetBtn) resetBtn.addEventListener('click', resetAll);
    if (noMatchResetBtn) noMatchResetBtn.addEventListener('click', resetAll);
    if (activeChipResetBtn) activeChipResetBtn.addEventListener('click', resetAll);

    // Sync initial URL ?subject= case-insensitively on load
    const initUrlSubject = new URLSearchParams(window.location.search || '').get('subject');
    if (initUrlSubject && subjectSelect) {
        let normUrlSubj = initUrlSubject.trim().toLowerCase();
        if (normUrlSubj === 'math' || normUrlSubj === 'maths') normUrlSubj = 'mathematics';
        if (normUrlSubj === 'bio') normUrlSubj = 'biology';
        const hasOpt = Array.prototype.some.call(subjectSelect.options, o => o.value.toLowerCase() === normUrlSubj);
        if (hasOpt) {
            subjectSelect.value = normUrlSubj;
        }
        applyFilters();
    } else if (serverSubjectFilter !== 'all') {
        syncActiveFilterChip(serverSubjectFilter);
    }

    // Interactive Chapter Mastery Heatmap node -> locate & highlight map row
    const mapHmFocus = document.getElementById('cnmMapHeatmapFocus');
    const jumpTiles = document.querySelectorAll('#cnmChapterMasteryHeatmap [data-jump-lesson-id]');
    jumpTiles.forEach(tile => {
        tile.addEventListener('click', function() {
            const targetId = this.getAttribute('data-jump-lesson-id');
            const meta = this.getAttribute('data-ch-meta') || '';
            if (mapHmFocus && meta) {
                mapHmFocus.textContent = 'Focused: ' + meta;
            }
            if (!targetId) return;
            let row = document.getElementById('cnm-map-row-' + targetId);
            if (row && row.style.display === 'none') {
                resetAll();
                row = document.getElementById('cnm-map-row-' + targetId);
            }
            if (row) {
                document.querySelectorAll('.cnm-map-row-pulse').forEach(el => el.classList.remove('cnm-map-row-pulse'));
                row.classList.add('cnm-map-row-pulse');
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => row.classList.remove('cnm-map-row-pulse'), 2400);
            }
        });
    });

    // Add to Plan buttons (idempotent, retry-stable action_id, student-only)
    document.querySelectorAll('.cnm-add-to-plan-btn').forEach(btn => {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            if (btn.disabled || btn.dataset.added === '1') return;
            const title = btn.getAttribute('data-task-title') || 'Practice';
            const subject = btn.getAttribute('data-task-subject') || 'physics';
            const duration = Math.max(10, parseInt(btn.getAttribute('data-task-duration'), 10) || 30);
            const sourceId = btn.getAttribute('data-source-id') || '';
            const sourceUrl = btn.getAttribute('data-source-url') || '';
            const completionCriterion = btn.getAttribute('data-completion-criterion') || ('Complete ' + title);
            if (!btn.dataset.actionId) {
                btn.dataset.actionId = 'plan_practice_' + (sourceId || subject) + '_' + duration;
            }
            const actionId = btn.dataset.actionId;
            const originalText = btn.textContent;
            btn.disabled = true;
            btn.textContent = 'Adding...';

            const root = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root : '/wp-json/';
            const nonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

            try {
                const res = await fetch(root + 'cnm-dashboard/v1/plan/task/create', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': nonce
                    },
                    body: JSON.stringify({
                        title: title,
                        subject: subject,
                        duration: duration,
                        action_id: actionId,
                        source: 'practice',
                        source_id: sourceId,
                        source_url: sourceUrl,
                        completion_criterion: completionCriterion
                    })
                });
                if (res.ok) {
                    btn.dataset.added = '1';
                    btn.textContent = '✓ Added to Plan';
                    btn.classList.add('cnm-btn-success');
                    btn.disabled = true;
                } else {
                    btn.textContent = originalText;
                    btn.disabled = false;
                    window.location.href = '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
                }
            } catch (err) {
                btn.textContent = originalText;
                btn.disabled = false;
                window.location.href = '<?php echo esc_url(site_url("/dashboard/refocus/weekly-planner")); ?>?add_title=' + encodeURIComponent(title) + '&subject=' + encodeURIComponent(subject);
            }
        });
    });

    // Dismiss mobile drawer / menu on Escape
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const sidebar = document.querySelector('.cnm-sidebar');
            if (sidebar && (sidebar.classList.contains('sidebar-open') || sidebar.classList.contains('is-open'))) {
                sidebar.classList.remove('sidebar-open', 'is-open');
                document.body.classList.remove('menu-open');
                const backdrop = document.querySelector('.cnm-sidebar-backdrop');
                if (backdrop) backdrop.classList.remove('is-open');
            }
        }
    });
});
</script>
