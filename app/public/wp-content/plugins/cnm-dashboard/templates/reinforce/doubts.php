<?php
/**
 * REINFORCE — Execution Doubts (Student & Parent View)
 *
 * Dedicated space for questions on numerical problem-solving, formula applications,
 * calculation traps, speed bottlenecks, and DPP practice exercises.
 * Scoped strictly to REINFORCE problem-solving.
 *
 * @var int         $studentId
 * @var bool        $isParentViewer
 * @var bool        $isParentReadOnly
 * @var array       $doubts
 * @var array       $selectableLessons
 * @var int         $totalDoubtsCount
 * @var int         $openDoubtsCount
 * @var int         $answeredDoubtsCount
 * @var int         $resolvedDoubtsCount
 * @var string      $activeStatusFilter
 * @var int         $prefillLessonId
 * @var string      $prefillTopic
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

$hasAccess = !empty($has_access);
$isParent = !empty($isParentViewer) || !empty($isParentReadOnly);
$activeFilter = $activeStatusFilter ?? 'all';
$prefillLid = (int) ($prefillLessonId ?? 0);
$prefillTop = trim((string) ($prefillTopic ?? ''));
$nonce = wp_create_nonce('wp_rest');
?>
<div class="cnm-execution-doubts-page" id="cnmExecutionDoubtsPage" data-student-id="<?php echo (int) $studentId; ?>" data-is-parent="<?php echo $isParent ? '1' : '0'; ?>">

    <!-- Top Header -->
    <header class="cnm-doubts-header cnm-s-pb-16px cnm-u-mb-5 cnm-u-flex cnm-u-flex-wrap cnm-u-justify-between cnm-u-items-start cnm-u-gap-4">
        <div class="cnm-s-maxw-640px">
            <span class="cnm-doubts-eyebrow cnm-u-block cnm-s-fs-11px cnm-s-fw-800 cnm-s-ls-0p08em cnm-s-tt-uppercase cnm-u-color-emerald cnm-s-mb-6px">REINFORCE · Problem Solving &amp; Drills</span>
            <h1 class="cnm-doubts-title cnm-s-m-0-0-6px cnm-s-fs-26px cnm-s-fw-800 cnm-u-color-primary cnm-s-lh-1p25">Execution Doubts</h1>
            <p class="cnm-doubts-subtitle cnm-u-m-0 cnm-s-fs-14px cnm-u-color-muted cnm-s-lh-1p5">Questions on numerical calculations, formula execution, practice sets, and solving technique.</p>
        </div>
        <?php if ($hasAccess && !$isParent): ?>
        <div>
            <button type="button" class="cnm-btn-primary cnm-u-minh-44 cnm-s-p-10px-20px cnm-s-fs-14px cnm-u-font-bold cnm-s-bg-emerald cnm-s-c-gold-ink cnm-s-b-none cnm-s-rad-10px cnm-u-cursor-pointer cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-s-sh-0-2px-8px-rgba-16-185-129-0p25" id="cnmBtnOpenExecutionDoubt">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                Ask Execution Doubt
            </button>
        </div>
        <?php endif; ?>
    </header>

    <?php if (!$hasAccess): ?>
        <?php if (function_exists('cnm_render_pro_upgrade_gate_html')): ?>
            <?php echo cnm_render_pro_upgrade_gate_html([
                'program'            => 'reinforce',
                'feature'            => 'Execution Doubts',
                'summary'            => 'Get 1-on-1 faculty guidance on numerical calculations, formula traps, and DPP execution doubts with REINFORCE Pro.',
                'offer_slug'         => 'reinforce_full',
                'is_readonly_banner' => false,
            ]); ?>
        <?php else: ?>
            <div class="cnm-reinforce-unentitled-card" id="cnm-doubts-unentitled-card">
                <div class="cnm-unentitled-badge">REINFORCE PRO</div>
                <h2 class="cnm-unentitled-title">Execution Doubts</h2>
                <p class="cnm-unentitled-desc">Upgrade to REINFORCE Pro for 1-on-1 faculty execution doubt support.</p>
                <div class="cnm-unentitled-actions">
                    <a href="<?php echo esc_url(home_url('/checkout?offer=reinforce_full')); ?>" class="cnm-upg-btn-primary">Upgrade to REINFORCE Pro &rarr;</a>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary">Compare All Plans</a>
                </div>
            </div>
        <?php endif; ?>
    <?php elseif ($isParent): ?>
    <!-- Parent Safe Summary View -->
    <section class="cnm-parent-doubts-card cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border cnm-s-rad-14px cnm-s-p-24px cnm-u-mb-6">
        <h2 class="cnm-s-fs-18px cnm-u-font-bold cnm-u-color-primary cnm-s-m-0-0-8px">Execution Doubts Overview</h2>
        <p class="cnm-s-fs-14px cnm-u-color-muted cnm-s-m-0-0-20px">Private practice queries are protected to preserve academic independence. Engagement and resolution summary below.</p>
        <div class="cnm-doubts-metrics-grid cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-180px-1fr cnm-s-g-14px">
            <div class="cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border-subtle cnm-s-rad-10px cnm-s-p-16px">
                <span class="cnm-u-block cnm-s-fs-12px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase">Total Questions Asked</span>
                <strong class="cnm-s-fs-24px cnm-u-color-primary cnm-u-block cnm-u-mt-1"><?php echo (int) $totalDoubtsCount; ?></strong>
            </div>
            <div class="cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border-subtle cnm-s-rad-10px cnm-s-p-16px">
                <span class="cnm-u-block cnm-s-fs-12px cnm-u-text-gold cnm-u-font-bold cnm-s-tt-uppercase">Awaiting Reply</span>
                <strong class="cnm-s-fs-24px cnm-u-text-gold cnm-u-block cnm-u-mt-1"><?php echo (int) $openDoubtsCount; ?></strong>
            </div>
            <div class="cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border-subtle cnm-s-rad-10px cnm-s-p-16px">
                <span class="cnm-u-block cnm-s-fs-12px cnm-u-color-emerald cnm-u-font-bold cnm-s-tt-uppercase">Resolved</span>
                <strong class="cnm-s-fs-24px cnm-u-color-emerald cnm-u-block cnm-u-mt-1"><?php echo (int) $resolvedDoubtsCount; ?></strong>
            </div>
        </div>
    </section>
    <?php else: ?>

    <!-- Student Metric Cards (3 Count Cards) -->
    <section class="cnm-doubts-metrics-grid cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-200px-1fr cnm-s-g-14px cnm-u-mb-6">
        <div class="cnm-metric-card cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border cnm-s-rad-12px cnm-s-p-18px">
            <span class="cnm-u-block cnm-s-fs-12px cnm-u-color-muted cnm-u-font-bold cnm-s-tt-uppercase cnm-s-ls-0p04em">Total Practice Doubts</span>
            <strong class="cnm-s-fs-26px cnm-s-fw-800 cnm-u-color-primary cnm-u-block cnm-u-mt-1"><?php echo (int) $totalDoubtsCount; ?></strong>
        </div>
        <div class="cnm-metric-card cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border cnm-s-rad-12px cnm-s-p-18px">
            <span class="cnm-u-block cnm-s-fs-12px cnm-u-text-gold cnm-u-font-bold cnm-s-tt-uppercase cnm-s-ls-0p04em">Awaiting Guidance</span>
            <strong class="cnm-s-fs-26px cnm-s-fw-800 cnm-u-text-gold cnm-u-block cnm-u-mt-1"><?php echo (int) $openDoubtsCount; ?></strong>
        </div>
        <div class="cnm-metric-card cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border cnm-s-rad-12px cnm-s-p-18px">
            <span class="cnm-u-block cnm-s-fs-12px cnm-u-color-emerald cnm-u-font-bold cnm-s-tt-uppercase cnm-s-ls-0p04em">Resolved</span>
            <strong class="cnm-s-fs-26px cnm-s-fw-800 cnm-u-color-emerald cnm-u-block cnm-u-mt-1"><?php echo (int) $resolvedDoubtsCount; ?></strong>
        </div>
    </section>

    <!-- Filter Pills -->
    <div class="cnm-doubts-filters-bar cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-mb-5 cnm-u-items-center">
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'all' ? ' is-active' : ''; ?>" style="min-height: 44px; padding: 8px 16px; border-radius: 999px; text-decoration: none; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; <?php echo $activeFilter === 'all' ? 'background: #10B981; color: #062015;' : 'background: #111A2B; color: #94A3B8; border: 1px solid #223249;'; ?>">
            All (<?php echo (int) $totalDoubtsCount; ?>)
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts?status=open')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'open' ? ' is-active' : ''; ?>" style="min-height: 44px; padding: 8px 16px; border-radius: 999px; text-decoration: none; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; <?php echo $activeFilter === 'open' ? 'background: #10B981; color: #062015;' : 'background: #111A2B; color: #94A3B8; border: 1px solid #223249;'; ?>">
            Open (<?php echo (int) $openDoubtsCount; ?>)
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts?status=answered')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'answered' ? ' is-active' : ''; ?>" style="min-height: 44px; padding: 8px 16px; border-radius: 999px; text-decoration: none; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; <?php echo $activeFilter === 'answered' ? 'background: #10B981; color: #062015;' : 'background: #111A2B; color: #94A3B8; border: 1px solid #223249;'; ?>">
            Answered (<?php echo (int) $answeredDoubtsCount; ?>)
        </a>
        <a href="<?php echo esc_url(site_url('/dashboard/reinforce/doubts?status=resolved')); ?>" class="cnm-filter-pill<?php echo $activeFilter === 'resolved' ? ' is-active' : ''; ?>" style="min-height: 44px; padding: 8px 16px; border-radius: 999px; text-decoration: none; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; justify-content: center; <?php echo $activeFilter === 'resolved' ? 'background: #10B981; color: #062015;' : 'background: #111A2B; color: #94A3B8; border: 1px solid #223249;'; ?>">
            Resolved (<?php echo (int) $resolvedDoubtsCount; ?>)
        </a>
    </div>

    <!-- Doubts List -->
    <div class="cnm-doubts-list-container" id="cnmExecutionDoubtsList">
        <?php if (empty($doubts)): ?>
        <div class="cnm-doubts-empty-state cnm-s-bg-surface-card cnm-s-b-1px-dashed-surface-border cnm-s-rad-14px cnm-s-p-48px-24px cnm-u-text-center">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" class="cnm-s-m-0-auto-12px cnm-u-block"><circle cx="12" cy="12" r="10"></circle><path d="m4.93 4.93 4.24 4.24"></path><path d="m14.83 9.17 4.24-4.24"></path><path d="m14.83 14.83 4.24 4.24"></path><path d="m9.17 14.83-4.24 4.24"></path><circle cx="12" cy="12" r="4"></circle></svg>
            <h3 class="cnm-s-fs-16px cnm-u-font-bold cnm-u-color-primary cnm-s-m-0-0-6px">No Execution Doubts Found</h3>
            <p class="cnm-s-fs-14px cnm-u-color-muted cnm-s-m-0-0-18px cnm-s-maxw-440px cnm-u-ml-auto cnm-s-mr-auto">
                <?php echo $activeFilter === 'all' ? 'Stuck on a calculation step or numerical approach? Ask an execution question below to unlock your problem-solving flow.' : 'No doubts match the selected status filter.'; ?>
            </p>
            <button type="button" class="cnm-btn-primary cnm-u-minh-44 cnm-s-p-10px-20px cnm-s-fs-14px cnm-u-font-bold cnm-s-bg-emerald cnm-s-c-gold-ink cnm-s-b-none cnm-s-rad-10px cnm-u-cursor-pointer" onclick="document.getElementById('cnmBtnOpenExecutionDoubt').click();">
                + Ask First Execution Doubt
            </button>
        </div>
        <?php else: ?>
        <div class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
            <?php foreach ($doubts as $d):
                $dId = (int) ($d['id'] ?? 0);
                $dStatus = strtolower((string) ($d['status'] ?? 'open'));
                $isResolved = in_array($dStatus, ['resolved', 'closed'], true);
                $cleanCourseTitle = preg_replace('/\s*\[Founder Demo\]/i', '', (string) ($d['course_title'] ?? 'REINFORCE Practice'));
                $cleanLessonTitle = preg_replace('/\s*\[Founder Demo\]/i', '', (string) ($d['lesson_title'] ?? 'Practice Set'));
                $lessonId = (int) ($d['lesson_id'] ?? 0);
                $replies = is_array($d['replies'] ?? null) ? $d['replies'] : [];
            ?>
            <article class="cnm-doubt-card" id="cnm-exec-doubt-<?php echo (int) $dId; ?>" data-doubt-id="<?php echo (int) $dId; ?>" style="background: #111A2B; border: 1px solid <?php echo $isResolved ? '#1E3A2F' : '#223249'; ?>; border-radius: 14px; padding: 20px;">
                <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-justify-between cnm-u-items-start cnm-s-g-10px cnm-s-mb-10px">
                    <div>
                        <span class="cnm-s-fs-12px cnm-u-font-bold cnm-u-color-muted"><?php echo esc_html($cleanCourseTitle); ?> &middot; <?php echo esc_html($cleanLessonTitle); ?></span>
                        <h2 data-no-i18n="1" class="cnm-s-fs-17px cnm-u-font-bold cnm-u-color-primary cnm-s-m-4px-0-0"><?php echo esc_html((string) ($d['title'] ?? '')); ?></h2>
                    </div>
                    <span class="cnm-status-pill" style="font-size: 11px; font-weight: 800; text-transform: uppercase; padding: 4px 10px; border-radius: 6px; <?php
                        if ($isResolved) {
                            echo 'background: rgba(16,185,129,0.15); color: #10B981; border: 1px solid rgba(16,185,129,0.3);';
                        } elseif ($dStatus === 'answered') {
                            echo 'background: rgba(242,184,75,0.15); color: #F2B84B; border: 1px solid rgba(242,184,75,0.3);';
                        } else {
                            echo 'background: rgba(148,163,184,0.12); color: #94A3B8; border: 1px solid #223249;';
                        }
                    ?>">
                        <?php echo esc_html((string) ($d['display_status_label'] ?? ucfirst($dStatus))); ?>
                    </span>
                </div>

                <div class="cnm-doubt-body cnm-s-fs-14px cnm-u-color-secondary cnm-s-lh-1p6 cnm-u-mb-4 cnm-s-ws-pre-wrap" data-no-i18n="1"><?php echo esc_html((string) ($d['content'] ?? '')); ?></div>

                <!-- Academic Action Bridge -->
                <div class="cnm-doubt-actions cnm-u-flex cnm-u-flex-wrap cnm-s-g-10px cnm-u-items-center cnm-s-bt-1px-solid-surface-border-subtle cnm-s-pt-14px">
                    <?php if ($lessonId > 0): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/workspace/' . $lessonId)); ?>" class="cnm-doubt-link-btn cnm-u-minh-44 cnm-s-p-8px-14px cnm-s-rad-8px cnm-s-bg-surface-canvas cnm-u-color-emerald cnm-s-b-1px-solid-surface-border cnm-s-td-none cnm-s-fs-13px cnm-u-font-bold cnm-u-iflex cnm-u-items-center cnm-s-g-6px">
                        Open Practice Set &rarr;
                    </a>
                    <?php endif; ?>

                    <button type="button" class="cnm-doubt-toggle-thread-btn cnm-u-minh-44 cnm-s-p-8px-14px cnm-s-rad-8px cnm-s-bg-transparent cnm-u-color-muted cnm-s-b-1px-solid-surface-border cnm-s-fs-13px cnm-u-font-bold cnm-u-cursor-pointer" data-thread-toggle="<?php echo (int) $dId; ?>">
                        Discussion (<?php echo count($replies); ?>)
                    </button>

                    <?php if ($isResolved): ?>
                    <button type="button" class="cnm-reopen-doubt-btn cnm-u-minh-44 cnm-s-p-8px-14px cnm-s-rad-8px cnm-s-bg-transparent cnm-u-color-muted cnm-s-b-1px-solid-surface-border cnm-s-fs-13px cnm-u-font-bold cnm-u-cursor-pointer cnm-u-ml-auto" data-doubt-id="<?php echo (int) $dId; ?>">
                        Reopen Question
                    </button>
                    <?php else: ?>
                    <button type="button" class="cnm-resolve-doubt-btn cnm-u-minh-44 cnm-s-p-8px-14px cnm-s-rad-8px cnm-s-bg-rgba-16-185-129-0p12 cnm-u-color-emerald cnm-s-b-1px-solid-rgba-16-185-129-0p3 cnm-s-fs-13px cnm-u-font-bold cnm-u-cursor-pointer cnm-u-ml-auto" data-doubt-id="<?php echo (int) $dId; ?>">
                        &check; Mark Resolved
                    </button>
                    <?php endif; ?>
                </div>

                <!-- Discussion & Reply Thread (Collapsible) -->
                <div class="cnm-doubt-thread-pane cnm-u-hidden cnm-u-mt-4 cnm-s-pt-16px cnm-s-bt-1px-solid-surface-border-subtle" id="cnm-thread-<?php echo (int) $dId; ?>">
                    <div class="cnm-thread-replies-list cnm-u-flex cnm-u-flex-col cnm-s-g-10px cnm-s-mb-14px" id="cnm-replies-<?php echo (int) $dId; ?>">
                        <?php if (empty($replies)): ?>
                        <p class="cnm-s-fs-13px cnm-u-color-muted cnm-u-m-0">No replies recorded yet. A faculty mentor will respond here.</p>
                        <?php else: ?>
                        <?php foreach ($replies as $r):
                            $rRole = (string) ($r['author_role'] ?? 'student');
                            $isInst = ($rRole !== 'student');
                        ?>
                        <div style="background: <?php echo $isInst ? '#0E1726' : '#0B111D'; ?>; border: 1px solid <?php echo $isInst ? '#1E3A5F' : '#1E2D42'; ?>; border-radius: 10px; padding: 12px 14px;">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-s-mb-6px">
                                <strong style="font-size: 12px; color: <?php echo $isInst ? '#10B981' : '#94A3B8'; ?>;"><?php echo $isInst ? 'Faculty Mentor' : 'You'; ?></strong>
                                <span class="cnm-s-fs-11px cnm-u-color-muted"><?php echo esc_html((string) ($r['created_at'] ?? '')); ?></span>
                            </div>
                            <div data-no-i18n="1" class="cnm-s-fs-13px cnm-u-color-secondary cnm-s-lh-1p5 cnm-s-ws-pre-wrap"><?php echo esc_html((string) ($r['content'] ?? '')); ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Post Reply Form -->
                    <form class="cnm-doubt-reply-form cnm-u-flex cnm-u-flex-col cnm-u-gap-2" data-doubt-id="<?php echo (int) $dId; ?>">
                        <textarea class="cnm-reply-input cnm-u-w-full cnm-s-bs-border-box cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border cnm-s-rad-8px cnm-u-color-primary cnm-s-p-10px cnm-s-ff-inherit cnm-s-fs-13px cnm-s-resize-vertical" name="reply_content" placeholder="Write a follow-up response on your calculation or steps..." rows="2"></textarea>
                        <div class="cnm-u-flex cnm-u-justify-end">
                            <button type="submit" class="cnm-u-minh-44 cnm-s-p-8px-16px cnm-s-rad-8px cnm-s-bg-emerald cnm-s-c-gold-ink cnm-s-b-none cnm-s-fs-13px cnm-u-font-bold cnm-u-cursor-pointer">
                                Send Follow-up
                            </button>
                        </div>
                    </form>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Ask Execution Doubt Modal -->
    <?php if (!$isParent): ?>
    <div id="cnmExecutionDoubtModal" role="dialog" aria-modal="true" aria-labelledby="cnmExecModalTitle" hidden class="cnm-s-pos-fixed cnm-s-inset-0 cnm-s-z-9999 cnm-s-bg-rgba-5-9-16-0p78 cnm-s-bf-blur-4px cnm-u-hidden cnm-u-items-center cnm-u-justify-center cnm-s-p-16px">
        <div class="cnm-s-bg-surface-card cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-16px cnm-u-w-full cnm-s-maxw-580px cnm-s-maxh-90vh cnm-s-ovy-auto cnm-s-p-24px cnm-s-sh-0-20px-40px-rgba-0-0-0-0p5">
            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-s-mb-18px">
                <h3 id="cnmExecModalTitle" class="cnm-u-m-0 cnm-s-fs-18px cnm-s-fw-800 cnm-u-color-primary">Ask an Execution Doubt</h3>
                <button type="button" id="cnmBtnCloseExecModal" aria-label="Close" class="cnm-u-minh-44 cnm-s-minw-44px cnm-s-bg-transparent cnm-s-b-none cnm-u-color-muted cnm-s-fs-22px cnm-u-cursor-pointer cnm-u-iflex cnm-u-items-center cnm-u-justify-center">&times;</button>
            </div>

            <form id="cnmExecutionDoubtForm" class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px">
                <div>
                    <label for="cnmExecLessonSelect" class="cnm-u-block cnm-s-fs-13px cnm-u-font-bold cnm-u-color-muted cnm-s-mb-6px">Relevant Practice Set / Problem Topic</label>
                    <select id="cnmExecLessonSelect" required class="cnm-u-w-full cnm-u-minh-44 cnm-s-bs-border-box cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-u-color-primary cnm-s-p-8px-12px cnm-s-fs-14px">
                        <?php if (empty($selectableLessons)): ?>
                        <option value="1" data-course-id="1">General Problem-Solving Question</option>
                        <?php else: ?>
                        <?php foreach ($selectableLessons as $sl):
                            $isSelected = ($prefillLid > 0 && $sl['lesson_id'] === $prefillLid);
                        ?>
                        <option value="<?php echo (int) $sl['lesson_id']; ?>" data-course-id="<?php echo (int) $sl['course_id']; ?>"<?php echo $isSelected ? ' selected' : ''; ?>>
                            <?php echo esc_html($sl['course_title'] . ' · ' . $sl['lesson_title']); ?>
                        </option>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div>
                    <label for="cnmExecTitleInput" class="cnm-u-block cnm-s-fs-13px cnm-u-font-bold cnm-u-color-muted cnm-s-mb-6px">Problem / Calculation Summary</label>
                    <input type="text" id="cnmExecTitleInput" required maxlength="255" value="<?php echo esc_attr($prefillTop ? ('Doubt on ' . $prefillTop) : ''); ?>" placeholder="e.g. Calculation error in Step 3 of friction numerical..." class="cnm-u-w-full cnm-u-minh-44 cnm-s-bs-border-box cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-u-color-primary cnm-s-p-10px-14px cnm-s-fs-14px">
                </div>

                <div>
                    <label for="cnmExecContentInput" class="cnm-u-block cnm-s-fs-13px cnm-u-font-bold cnm-u-color-muted cnm-s-mb-6px">Execution Steps &amp; Working Attempt</label>
                    <textarea id="cnmExecContentInput" required rows="4" placeholder="Detail your equation setup, the numerical values plugged in, and where your answer diverges from expected..." class="cnm-u-w-full cnm-s-bs-border-box cnm-s-bg-surface-canvas cnm-s-b-1px-solid-surface-border-mid cnm-s-rad-8px cnm-u-color-primary cnm-s-p-12px-14px cnm-s-ff-inherit cnm-s-fs-14px cnm-s-resize-vertical"></textarea>
                </div>

                <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px cnm-u-mt-2">
                    <button type="button" id="cnmBtnCancelExecModal" class="cnm-u-minh-44 cnm-s-p-10px-18px cnm-s-bg-transparent cnm-s-b-1px-solid-surface-border-mid cnm-u-color-muted cnm-s-rad-8px cnm-u-font-bold cnm-u-cursor-pointer">Cancel</button>
                    <button type="submit" id="cnmBtnSubmitExecDoubt" class="cnm-u-minh-44 cnm-s-p-10px-22px cnm-s-bg-emerald cnm-s-b-none cnm-s-c-gold-ink cnm-s-rad-8px cnm-u-font-bold cnm-u-cursor-pointer">Submit Execution Doubt &rarr;</button>
                </div>
            </form>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
(function() {
    'use strict';

    var REST_NONCE = <?php echo wp_json_encode($nonce); ?>;
    var SITE_URL = <?php echo wp_json_encode(site_url()); ?>;
    var prefillLid = <?php echo (int) $prefillLid; ?>;

    // Thread Toggle
    document.addEventListener('click', function(e) {
        var toggleBtn = e.target.closest('[data-thread-toggle]');
        if (toggleBtn) {
            var doubtId = toggleBtn.getAttribute('data-thread-toggle');
            var pane = document.getElementById('cnm-thread-' + doubtId);
            if (pane) {
                var isHidden = (pane.style.display === 'none' || pane.style.display === '');
                pane.style.display = isHidden ? 'block' : 'none';
            }
        }
    });

    // Modal Handling
    var openBtn = document.getElementById('cnmBtnOpenExecutionDoubt');
    var modal = document.getElementById('cnmExecutionDoubtModal');
    var closeBtn = document.getElementById('cnmBtnCloseExecModal');
    var cancelBtn = document.getElementById('cnmBtnCancelExecModal');
    var form = document.getElementById('cnmExecutionDoubtForm');

    function openModal() {
        if (!modal) return;
        modal.hidden = false;
        modal.style.display = 'flex';
        var titleInp = document.getElementById('cnmExecTitleInput');
        if (titleInp) titleInp.focus();
    }

    function closeModal() {
        if (!modal) return;
        modal.hidden = true;
        modal.style.display = 'none';
    }

    if (openBtn) openBtn.addEventListener('click', openModal);
    if (closeBtn) closeBtn.addEventListener('click', closeModal);
    if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
    if (modal) {
        modal.addEventListener('click', function(e) {
            if (e.target === modal) closeModal();
        });
    }

    if (prefillLid > 0) {
        openModal();
    }

    // Submit Execution Doubt
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            var select = document.getElementById('cnmExecLessonSelect');
            var opt = select ? select.options[select.selectedIndex] : null;
            var lessonId = select ? parseInt(select.value, 10) : 1;
            var courseId = opt ? parseInt(opt.getAttribute('data-course-id') || '1', 10) : 1;
            var title = (document.getElementById('cnmExecTitleInput').value || '').trim();
            var content = (document.getElementById('cnmExecContentInput').value || '').trim();

            if (!title || !content) {
                if (window.CNMUI) window.CNMUI.toast('Please enter both a summary title and detailed question.', 'warning');
                return;
            }

            var subBtn = document.getElementById('cnmBtnSubmitExecDoubt');
            if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Submitting...'; }

            var actionId = 'act_exec_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            var payload = {
                course_id: courseId,
                lesson_id: lessonId,
                title: title,
                content: content,
                action_id: actionId,
                doubt_type: 'execution',
                programme: 'reinforce',
                reference_type: 'general'
            };

            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/reinforce/doubts', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': REST_NONCE
                },
                body: JSON.stringify(payload)
            })
            .then(function(res) { return res.json(); })
            .then(function(data) {
                if (data.status === 'ok' || data.success || data.doubt) {
                    if (typeof window.cnmCelebrateWin === 'function') {
                        window.cnmCelebrateWin({
                            title: 'Execution Doubt Logged ✓',
                            subtext: 'Your working steps were recorded for faculty feedback.',
                            tone: 'emerald'
                        });
                    }
                    closeModal();
                    window.location.reload();
                } else {
                    if (window.CNMUI) window.CNMUI.toast(data.error || data.message || 'Failed to submit execution doubt.', 'error');
                    if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Execution Doubt →'; }
                }
            })
            .catch(function(err) {
                if (window.CNMUI) window.CNMUI.toast('Network error submitting execution doubt.', 'error');
                if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Submit Execution Doubt →'; }
            });
        });
    }

    // Submit Reply Thread
    document.addEventListener('submit', function(e) {
        var replyForm = e.target.closest('.cnm-doubt-reply-form');
        if (!replyForm) return;
        e.preventDefault();

        var doubtId = replyForm.getAttribute('data-doubt-id');
        var textarea = replyForm.querySelector('.cnm-reply-input');
        var text = (textarea ? textarea.value : '').trim();
        if (!text) return;

        var subBtn = replyForm.querySelector('button[type="submit"]');
        if (subBtn) { subBtn.disabled = true; subBtn.textContent = 'Posting...'; }

        var actionId = 'rep_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);

        fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reply', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ content: text, action_id: actionId })
        })
        .then(function(r) { return r.json(); })
        .then(function(data) {
            if (data.success || data.reply) {
                var list = document.getElementById('cnm-replies-' + doubtId);
                if (list) {
                    var card = document.createElement('div');
                    card.style.background = '#0B111D';
                    card.style.border = '1px solid #1E2D42';
                    card.style.borderRadius = '10px';
                    card.style.padding = '12px 14px';

                    var header = document.createElement('div');
                    header.style.display = 'flex';
                    header.style.justifyContent = 'space-between';
                    header.style.marginBottom = '6px';

                    var author = document.createElement('strong');
                    author.style.fontSize = '12px';
                    author.style.color = '#94A3B8';
                    author.textContent = 'You';

                    var time = document.createElement('span');
                    time.style.fontSize = '11px';
                    time.style.color = '#64748B';
                    time.textContent = 'Just now';

                    header.appendChild(author);
                    header.appendChild(time);

                    var body = document.createElement('div');
                    body.style.fontSize = '13px';
                    body.style.color = '#CBD5E1';
                    body.style.lineHeight = '1.5';
                    body.style.whiteSpace = 'pre-wrap';
                    body.setAttribute('data-no-i18n', '1');
                    body.textContent = text;

                    card.appendChild(header);
                    card.appendChild(body);
                    list.appendChild(card);
                    if (typeof window.cnmRenderMath === 'function') {
                        window.cnmRenderMath(card);
                    }
                }
                if (textarea) textarea.value = '';
            } else {
                if (window.CNMUI) window.CNMUI.toast(data.error || 'Failed to post reply.', 'error');
            }
            if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
        })
        .catch(function() {
            if (window.CNMUI) window.CNMUI.toast('Network error.', 'error');
            if (subBtn) { subBtn.disabled = false; subBtn.textContent = 'Send Follow-up'; }
        });
    });

    // Resolve / Reopen
    document.addEventListener('click', function(e) {
        var resBtn = e.target.closest('.cnm-resolve-doubt-btn');
        if (resBtn) {
            var doubtId = resBtn.getAttribute('data-doubt-id');
            var actionId = 'res_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/resolve', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ action_id: actionId })
            }).then(function() { window.location.reload(); });
            return;
        }

        var reoBtn = e.target.closest('.cnm-reopen-doubt-btn');
        if (reoBtn) {
            var doubtId = reoBtn.getAttribute('data-doubt-id');
            var actionId = 'reo_' + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
            fetch(SITE_URL + '/wp-json/cnm-dashboard/v1/courses/doubts/' + doubtId + '/reopen', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ action_id: actionId })
            }).then(function() { window.location.reload(); });
        }
    });
})();
</script>
