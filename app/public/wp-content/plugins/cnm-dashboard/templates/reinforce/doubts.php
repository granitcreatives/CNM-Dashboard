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
    <header class="cnm-doubts-header" style="padding-bottom: 16px; margin-bottom: 20px; display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 16px;">
        <div style="max-width: 640px;">
            <span class="cnm-doubts-eyebrow" style="display: block; font-size: 11px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #10B981; margin-bottom: 6px;">REINFORCE · Problem Solving &amp; Drills</span>
            <h1 class="cnm-doubts-title" style="margin: 0 0 6px; font-size: 26px; font-weight: 800; color: #F4F7FC; line-height: 1.25;">Execution Doubts</h1>
            <p class="cnm-doubts-subtitle" style="margin: 0; font-size: 14px; color: #94A3B8; line-height: 1.5;">Questions on numerical calculations, formula execution, practice sets, and solving technique.</p>
        </div>
        <?php if ($hasAccess && !$isParent): ?>
        <div>
            <button type="button" class="cnm-btn-primary" id="cnmBtnOpenExecutionDoubt" style="min-height: 44px; padding: 10px 20px; font-size: 14px; font-weight: 700; background: #10B981; color: #062015; border: none; border-radius: 10px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 2px 8px rgba(16,185,129,0.25);">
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
    <section class="cnm-parent-doubts-card" style="background: #111A2B; border: 1px solid #223249; border-radius: 14px; padding: 24px; margin-bottom: 24px;">
        <h2 style="font-size: 18px; font-weight: 700; color: #F4F7FC; margin: 0 0 8px;">Execution Doubts Overview</h2>
        <p style="font-size: 14px; color: #94A3B8; margin: 0 0 20px;">Private practice queries are protected to preserve academic independence. Engagement and resolution summary below.</p>
        <div class="cnm-doubts-metrics-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px;">
            <div style="background: #0B111D; border: 1px solid #1E2D42; border-radius: 10px; padding: 16px;">
                <span style="display: block; font-size: 12px; color: #64748B; font-weight: 700; text-transform: uppercase;">Total Questions Asked</span>
                <strong style="font-size: 24px; color: #F4F7FC; display: block; margin-top: 4px;"><?php echo (int) $totalDoubtsCount; ?></strong>
            </div>
            <div style="background: #0B111D; border: 1px solid #1E2D42; border-radius: 10px; padding: 16px;">
                <span style="display: block; font-size: 12px; color: #F2B84B; font-weight: 700; text-transform: uppercase;">Awaiting Reply</span>
                <strong style="font-size: 24px; color: #F2B84B; display: block; margin-top: 4px;"><?php echo (int) $openDoubtsCount; ?></strong>
            </div>
            <div style="background: #0B111D; border: 1px solid #1E2D42; border-radius: 10px; padding: 16px;">
                <span style="display: block; font-size: 12px; color: #10B981; font-weight: 700; text-transform: uppercase;">Resolved</span>
                <strong style="font-size: 24px; color: #10B981; display: block; margin-top: 4px;"><?php echo (int) $resolvedDoubtsCount; ?></strong>
            </div>
        </div>
    </section>
    <?php else: ?>

    <!-- Student Metric Cards (3 Count Cards) -->
    <section class="cnm-doubts-metrics-grid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 14px; margin-bottom: 24px;">
        <div class="cnm-metric-card" style="background: #111A2B; border: 1px solid #223249; border-radius: 12px; padding: 18px;">
            <span style="display: block; font-size: 12px; color: #94A3B8; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Total Practice Doubts</span>
            <strong style="font-size: 26px; font-weight: 800; color: #F4F7FC; display: block; margin-top: 4px;"><?php echo (int) $totalDoubtsCount; ?></strong>
        </div>
        <div class="cnm-metric-card" style="background: #111A2B; border: 1px solid #223249; border-radius: 12px; padding: 18px;">
            <span style="display: block; font-size: 12px; color: #F2B84B; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Awaiting Guidance</span>
            <strong style="font-size: 26px; font-weight: 800; color: #F2B84B; display: block; margin-top: 4px;"><?php echo (int) $openDoubtsCount; ?></strong>
        </div>
        <div class="cnm-metric-card" style="background: #111A2B; border: 1px solid #223249; border-radius: 12px; padding: 18px;">
            <span style="display: block; font-size: 12px; color: #10B981; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em;">Resolved</span>
            <strong style="font-size: 26px; font-weight: 800; color: #10B981; display: block; margin-top: 4px;"><?php echo (int) $resolvedDoubtsCount; ?></strong>
        </div>
    </section>

    <!-- Filter Pills -->
    <div class="cnm-doubts-filters-bar" style="display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 20px; align-items: center;">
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
        <div class="cnm-doubts-empty-state" style="background: #111A2B; border: 1px dashed #223249; border-radius: 14px; padding: 48px 24px; text-align: center;">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="#64748B" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" style="margin: 0 auto 12px; display: block;" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><path d="m4.93 4.93 4.24 4.24"></path><path d="m14.83 9.17 4.24-4.24"></path><path d="m14.83 14.83 4.24 4.24"></path><path d="m9.17 14.83-4.24 4.24"></path><circle cx="12" cy="12" r="4"></circle></svg>
            <h3 style="font-size: 16px; font-weight: 700; color: #F4F7FC; margin: 0 0 6px;">No Execution Doubts Found</h3>
            <p style="font-size: 14px; color: #94A3B8; margin: 0 0 18px; max-width: 440px; margin-left: auto; margin-right: auto;">
                <?php echo $activeFilter === 'all' ? 'Stuck on a calculation step or numerical approach? Ask an execution question below to unlock your problem-solving flow.' : 'No doubts match the selected status filter.'; ?>
            </p>
            <button type="button" class="cnm-btn-primary" onclick="document.getElementById('cnmBtnOpenExecutionDoubt').click();" style="min-height: 44px; padding: 10px 20px; font-size: 14px; font-weight: 700; background: #10B981; color: #062015; border: none; border-radius: 10px; cursor: pointer;">
                + Ask First Execution Doubt
            </button>
        </div>
        <?php else: ?>
        <div style="display: flex; flex-direction: column; gap: 14px;">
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
                <div style="display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-start; gap: 10px; margin-bottom: 10px;">
                    <div>
                        <span style="font-size: 12px; font-weight: 700; color: #94A3B8;"><?php echo esc_html($cleanCourseTitle); ?> &middot; <?php echo esc_html($cleanLessonTitle); ?></span>
                        <h2 data-no-i18n="1" style="font-size: 17px; font-weight: 700; color: #F4F7FC; margin: 4px 0 0;"><?php echo esc_html((string) ($d['title'] ?? '')); ?></h2>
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

                <div class="cnm-doubt-body" data-no-i18n="1" style="font-size: 14px; color: #CBD5E1; line-height: 1.6; margin-bottom: 16px; white-space: pre-wrap;"><?php echo esc_html((string) ($d['content'] ?? '')); ?></div>

                <!-- Academic Action Bridge -->
                <div class="cnm-doubt-actions" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; border-top: 1px solid #1A2638; padding-top: 14px;">
                    <?php if ($lessonId > 0): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/reinforce/workspace/' . $lessonId)); ?>" class="cnm-doubt-link-btn" style="min-height: 44px; padding: 8px 14px; border-radius: 8px; background: #0B111D; color: #10B981; border: 1px solid #223249; text-decoration: none; font-size: 13px; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                        Open Practice Set &rarr;
                    </a>
                    <?php endif; ?>

                    <button type="button" class="cnm-doubt-toggle-thread-btn" data-thread-toggle="<?php echo (int) $dId; ?>" style="min-height: 44px; padding: 8px 14px; border-radius: 8px; background: transparent; color: #94A3B8; border: 1px solid #223249; font-size: 13px; font-weight: 700; cursor: pointer;">
                        Discussion (<?php echo count($replies); ?>)
                    </button>

                    <?php if ($isResolved): ?>
                    <button type="button" class="cnm-reopen-doubt-btn" data-doubt-id="<?php echo (int) $dId; ?>" style="min-height: 44px; padding: 8px 14px; border-radius: 8px; background: transparent; color: #94A3B8; border: 1px solid #223249; font-size: 13px; font-weight: 700; cursor: pointer; margin-left: auto;">
                        Reopen Question
                    </button>
                    <?php else: ?>
                    <button type="button" class="cnm-resolve-doubt-btn" data-doubt-id="<?php echo (int) $dId; ?>" style="min-height: 44px; padding: 8px 14px; border-radius: 8px; background: rgba(16,185,129,0.12); color: #10B981; border: 1px solid rgba(16,185,129,0.3); font-size: 13px; font-weight: 700; cursor: pointer; margin-left: auto;">
                        &check; Mark Resolved
                    </button>
                    <?php endif; ?>
                </div>

                <!-- Discussion & Reply Thread (Collapsible) -->
                <div class="cnm-doubt-thread-pane" id="cnm-thread-<?php echo (int) $dId; ?>" style="display: none; margin-top: 16px; padding-top: 16px; border-top: 1px solid #1A2638;">
                    <div class="cnm-thread-replies-list" id="cnm-replies-<?php echo (int) $dId; ?>" style="display: flex; flex-direction: column; gap: 10px; margin-bottom: 14px;">
                        <?php if (empty($replies)): ?>
                        <p style="font-size: 13px; color: #64748B; margin: 0;">No replies recorded yet. A faculty mentor will respond here.</p>
                        <?php else: ?>
                        <?php foreach ($replies as $r):
                            $rRole = (string) ($r['author_role'] ?? 'student');
                            $isInst = ($rRole !== 'student');
                        ?>
                        <div style="background: <?php echo $isInst ? '#0E1726' : '#0B111D'; ?>; border: 1px solid <?php echo $isInst ? '#1E3A5F' : '#1E2D42'; ?>; border-radius: 10px; padding: 12px 14px;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 6px;">
                                <strong style="font-size: 12px; color: <?php echo $isInst ? '#10B981' : '#94A3B8'; ?>;"><?php echo $isInst ? 'Faculty Mentor' : 'You'; ?></strong>
                                <span style="font-size: 11px; color: #64748B;"><?php echo esc_html((string) ($r['created_at'] ?? '')); ?></span>
                            </div>
                            <div data-no-i18n="1" style="font-size: 13px; color: #CBD5E1; line-height: 1.5; white-space: pre-wrap;"><?php echo esc_html((string) ($r['content'] ?? '')); ?></div>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <!-- Post Reply Form -->
                    <form class="cnm-doubt-reply-form" data-doubt-id="<?php echo (int) $dId; ?>" style="display: flex; flex-direction: column; gap: 8px;">
                        <textarea class="cnm-reply-input" name="reply_content" placeholder="Write a follow-up response on your calculation or steps..." rows="2" style="width: 100%; box-sizing: border-box; background: #0B111D; border: 1px solid #223249; border-radius: 8px; color: #F4F7FC; padding: 10px; font-family: inherit; font-size: 13px; resize: vertical;"></textarea>
                        <div style="display: flex; justify-content: flex-end;">
                            <button type="submit" style="min-height: 44px; padding: 8px 16px; border-radius: 8px; background: #10B981; color: #062015; border: none; font-size: 13px; font-weight: 700; cursor: pointer;">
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
    <div id="cnmExecutionDoubtModal" role="dialog" aria-modal="true" aria-labelledby="cnmExecModalTitle" hidden style="position: fixed; inset: 0; z-index: 9999; background: rgba(5,9,16,0.78); backdrop-filter: blur(4px); display: none; align-items: center; justify-content: center; padding: 16px;">
        <div style="background: #111A2B; border: 1px solid #2B3B52; border-radius: 16px; width: 100%; max-width: 580px; max-height: 90vh; overflow-y: auto; padding: 24px; box-shadow: 0 20px 40px rgba(0,0,0,0.5);">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 18px;">
                <h3 id="cnmExecModalTitle" style="margin: 0; font-size: 18px; font-weight: 800; color: #F4F7FC;">Ask an Execution Doubt</h3>
                <button type="button" id="cnmBtnCloseExecModal" aria-label="Close" style="min-height: 44px; min-width: 44px; background: transparent; border: none; color: #94A3B8; font-size: 22px; cursor: pointer; display: inline-flex; align-items: center; justify-content: center;">&times;</button>
            </div>

            <form id="cnmExecutionDoubtForm" style="display: flex; flex-direction: column; gap: 14px;">
                <div>
                    <label for="cnmExecLessonSelect" style="display: block; font-size: 13px; font-weight: 700; color: #94A3B8; margin-bottom: 6px;">Relevant Practice Set / Problem Topic</label>
                    <select id="cnmExecLessonSelect" required style="width: 100%; min-height: 44px; box-sizing: border-box; background: #0B111D; border: 1px solid #2B3B52; border-radius: 8px; color: #F4F7FC; padding: 8px 12px; font-size: 14px;">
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
                    <label for="cnmExecTitleInput" style="display: block; font-size: 13px; font-weight: 700; color: #94A3B8; margin-bottom: 6px;">Problem / Calculation Summary</label>
                    <input type="text" id="cnmExecTitleInput" required maxlength="255" value="<?php echo esc_attr($prefillTop ? ('Doubt on ' . $prefillTop) : ''); ?>" placeholder="e.g. Calculation error in Step 3 of friction numerical..." style="width: 100%; min-height: 44px; box-sizing: border-box; background: #0B111D; border: 1px solid #2B3B52; border-radius: 8px; color: #F4F7FC; padding: 10px 14px; font-size: 14px;">
                </div>

                <div>
                    <label for="cnmExecContentInput" style="display: block; font-size: 13px; font-weight: 700; color: #94A3B8; margin-bottom: 6px;">Execution Steps &amp; Working Attempt</label>
                    <textarea id="cnmExecContentInput" required rows="4" placeholder="Detail your equation setup, the numerical values plugged in, and where your answer diverges from expected..." style="width: 100%; box-sizing: border-box; background: #0B111D; border: 1px solid #2B3B52; border-radius: 8px; color: #F4F7FC; padding: 12px 14px; font-family: inherit; font-size: 14px; resize: vertical;"></textarea>
                </div>

                <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 8px;">
                    <button type="button" id="cnmBtnCancelExecModal" style="min-height: 44px; padding: 10px 18px; background: transparent; border: 1px solid #2B3B52; color: #94A3B8; border-radius: 8px; font-weight: 700; cursor: pointer;">Cancel</button>
                    <button type="submit" id="cnmBtnSubmitExecDoubt" style="min-height: 44px; padding: 10px 22px; background: #10B981; border: none; color: #062015; border-radius: 8px; font-weight: 700; cursor: pointer;">Submit Execution Doubt &rarr;</button>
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
