<?php
/**
 * Lesson Player Partial — Header, Return Context Breadcrumbs, Mobile Outline & REINFORCE Intro
 */
?>
    <?php if ($isAdminPreview): ?>
        <div class="card" id="cnm-admin-preview-banner" style="background: rgba(242,184,75,0.12); border: 1px solid rgba(242,184,75,0.45); padding: 12px 18px; margin-bottom: 18px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                <strong style="color: var(--gold, #F2B84B);">Admin Preview Mode (?preview=1)</strong>
                <span class="mini" style="color: var(--text, #F4F7FC);">Lesson status: <code><?php echo esc_html($lesson['status'] ?? 'draft'); ?></code> · Previewing exact student presentation before publication.</span>
            </div>
            <a href="<?php echo esc_url(site_url('/admin/curriculum')); ?>" class="btn">Return to Curriculum Studio</a>
        </div>
    <?php endif; ?>

    <!-- Top Header & Breadcrumb -->
    <div class="title-row cnm-lesson-title-row" style="margin: 0; align-items: flex-start; flex-wrap: wrap; gap: 12px;">
        <div class="cnm-lesson-title-text" style="min-width: 0; flex: 1 1 auto;">
            <div class="eyebrow" style="margin-bottom: 4px;"><?php echo esc_html($programBadgeLabel); ?><?php if ($subjectName !== ''): ?> / <?php echo esc_html($subjectName); ?><?php endif; ?></div>
            <h1><?php echo esc_html($lesson['title']); ?></h1>
            <p class="cnm-lesson-subtitle">
                <?php echo esc_html($courseTitle); ?><?php if (!empty($lesson['topic_name'])): ?> · <?php echo esc_html($lesson['topic_name']); ?><?php endif; ?>
            </p>
            <?php if (!empty($chapterWeightageInfo['weightage_available'])): ?>
                <div class="cnm-rcx-roi-row" id="cnm-header-chapter-weightage-row" style="margin-top: 6px;">
                    <span class="cnm-rcx-roi-badge" id="cnm-header-weightage-badge" title="<?php echo esc_attr($chapterWeightageInfo['source_citation'] ?? 'Exam weightage trend'); ?>">
                        <span>Exam Weightage: ~<?php echo esc_html($chapterWeightageInfo['weightage_label']); ?></span>
                    </span>
                    <?php if (!empty($chapterWeightageInfo['yield_short'])): ?>
                        <span class="cnm-rcx-roi-badge <?php echo ($chapterWeightageInfo['yield_tier'] ?? '') === 'HIGH_YIELD' ? 'is-emerald' : 'is-cyan'; ?>" id="cnm-header-yield-badge">
                            <span><?php echo esc_html($chapterWeightageInfo['yield_label'] ?: $chapterWeightageInfo['yield_short']); ?></span>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        <?php
        $conceptReturnUrl = !empty($returnContext['reconnect_lesson_return']['url'])
            ? $returnContext['reconnect_lesson_return']['url']
            : ($linkedConceptId > 0 ? (!empty($returnQueryArgs) ? add_query_arg($returnQueryArgs, site_url('/dashboard/courses/lesson/' . $linkedConceptId)) : site_url('/dashboard/courses/lesson/' . $linkedConceptId)) : '');
        $conceptReturnTitle = !empty($returnContext['reconnect_lesson_return']['title'])
            ? $returnContext['reconnect_lesson_return']['title']
            : ($linkedConceptTitle ?: 'RECONNECT Concept Lesson');
        $practiceEntry = $returnContext['practice_entry'] ?? ($_GET['practice_entry'] ?? '');
        ?>
        <div class="cnm-title-action" style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
            <?php if ($isReinforce && !empty($conceptReturnUrl)): ?>
                <a class="btn primary" id="cnm-btn-return-to-reconnect-lesson" href="<?php echo esc_url($conceptReturnUrl); ?>" style="display: inline-flex; align-items: center; gap: 6px; font-weight: 600; min-height: 44px; border-radius: 8px;" aria-label="Back to RECONNECT Concept Lesson">
                    &larr; Back to RECONNECT Concept Lesson
                </a>
            <?php endif; ?>
            <?php if ($primaryReturnKey === 'plan'): ?>
                <a class="btn" id="cnm-btn-return-to-plan" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Plan">
                    &larr; Return to Plan
                </a>
            <?php elseif ($primaryReturnKey === 'reconnect_home' || $primaryReturnKey === 'home'): ?>
                <a class="btn" id="cnm-btn-return-to-reconnect-home" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to RECONNECT Home">
                    &larr; Return to RECONNECT Home
                </a>
            <?php elseif ($primaryReturnKey === 'refocus_home'): ?>
                <a class="btn" id="cnm-btn-return-to-refocus" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to REFOCUS">
                    &larr; Return to REFOCUS
                </a>
            <?php elseif ($primaryReturnKey === 'rank_snapshot'): ?>
                <a class="btn" id="cnm-btn-return-to-rank-snapshot" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Rank Snapshot">
                    &larr; Return to Rank Snapshot
                </a>
            <?php elseif ($primaryReturnKey === 'blueprint'): ?>
                <a class="btn" id="cnm-btn-return-to-blueprint" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to 90-Day Blueprint">
                    &larr; Return to 90-Day Blueprint
                </a>
            <?php elseif ($primaryReturnKey === 'weekly_planner'): ?>
                <a class="btn" id="cnm-btn-return-to-weekly-planner" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Weekly Planner">
                    &larr; Return to Weekly Planner
                </a>
            <?php elseif ($primaryReturnKey === 'daily_missions' || $primaryReturnKey === 'mission'): ?>
                <a class="btn" id="cnm-btn-return-to-daily-missions" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Daily Missions">
                    &larr; Return to Daily Missions
                </a>
            <?php elseif ($primaryReturnKey === 'focus_blocks'): ?>
                <a class="btn" id="cnm-btn-return-to-focus-blocks" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Focus Block">
                    &larr; Return to Focus Block
                </a>
            <?php elseif ($primaryReturnKey === 'library'): ?>
                <a class="btn" id="cnm-btn-return-to-library" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to Concept Library">
                    &larr; Return to Concept Library
                </a>
            <?php elseif ($primaryReturnKey === 'revisit'): ?>
                <a class="btn" id="cnm-btn-return-to-revisit" href="<?php echo esc_url($primaryReturnUrl); ?>" style="border-color: var(--gold); color: var(--gold); display: inline-flex; align-items: center; gap: 6px; font-weight: 600;" aria-label="Return to My Revisit List">
                    &larr; Return to My Revisit List
                </a>
            <?php endif; ?>
            <a class="btn" id="cnm-btn-course-outline" href="<?php echo esc_url($chapterReturnUrl); ?>" style="display: inline-flex; align-items: center;">
                &larr; Return to chapter
            </a>
        </div>
    </div>

    <!-- Mobile Chapter Outline Drawer (Collapsible behind labelled control on <= 760px) -->
    <details class="cnm-chapter-outline-drawer">
        <summary>
            <span style="display: inline-flex; align-items: center; gap: 8px;">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                <span>In this chapter (<?php echo count($allCourseLessons); ?> lessons)</span>
            </span>
            <span class="cnm-outline-toggle-hint" style="color: var(--gold);">Toggle Outline ▾</span>
        </summary>
        <div style="padding: 6px 0;">
            <?php foreach ($allCourseLessons as $idx => $cLesson): 
                $cId = (int) $cLesson['id'];
                $isSelected = ($cId === (int) $lesson['id']);
                $isLessonDone = !empty($cLesson['is_completed']);
                $cDuration = (int) ($cLesson['duration_seconds'] ?? 0);
                $cLessonHref = !empty($returnQueryArgs)
                    ? add_query_arg($returnQueryArgs, site_url('/dashboard/courses/lesson/' . $cId))
                    : site_url('/dashboard/courses/lesson/' . $cId);
            ?>
                <a href="<?php echo esc_url($cLessonHref); ?>" class="cnm-mobile-outline-link <?php echo $isSelected ? 'selected' : ''; ?>" data-lesson-id="<?php echo esc_attr($cId); ?>" style="display: flex; justify-content: space-between; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--line); color: <?php echo $isSelected ? 'var(--gold)' : 'var(--text)'; ?>; background: <?php echo $isSelected ? 'rgba(242, 184, 75, 0.12)' : 'transparent'; ?>; text-decoration: none;">
                    <span>
                        <?php if ($isLessonDone): ?><span style="color: var(--green);">✓</span> <?php else: ?><?php echo esc_html($idx + 1); ?>. <?php endif; ?>
                        <?php echo esc_html($cLesson['title']); ?>
                    </span>
                    <?php if ($cDuration > 0): ?>
                        <small style="color: var(--muted);"><?php echo esc_html(gmdate('i:s', $cDuration)); ?></small>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </div>
    </details>

    <?php if ($isReinforce): ?>
        <!-- REINFORCE: how the practice loop works (the animated lecture below stays the primary teaching surface) -->
        <div class="card" id="cnm-reinforce-flow" style="margin-bottom: 16px; padding: 14px 18px;">
            <div class="eyebrow" style="margin-bottom: 6px;">Problem-solving loop</div>
            <ol style="margin: 0; padding-left: 18px; font-size: 13px; line-height: 1.7; color: var(--muted);">
                <li><strong style="color: var(--text);">Watch</strong> the animated problem-solving walkthrough.</li>
                <li><strong style="color: var(--text);">Try each question yourself first.</strong> Hints and the worked solution unlock after your attempt.</li>
                <li>A hint is recorded as <em>assisted</em>; a viewed solution is recorded separately and never counts as solving it yourself.</li>
                <li>Mistakes go to your Revision Queue and return later as a <strong style="color: var(--text);">reassessment</strong>.</li>
            </ol>
            <?php if (!empty($conceptReturnUrl)): ?>
                <div style="margin-top: 12px;">
                    <a href="<?php echo esc_url($conceptReturnUrl); ?>" id="cnm-btn-return-to-reconnect-lesson-body" class="btn" style="min-height: 44px; border-radius: 8px; display: inline-flex; align-items: center; gap: 6px; font-weight: 600;">
                        &larr; Back to RECONNECT Concept Lesson: <?php echo esc_html($conceptReturnTitle); ?>
                    </a>
                </div>
            <?php elseif ($linkedConceptId > 0): ?>
                <p class="mini" style="margin: 10px 0 0;">Need the idea first? <a href="<?php echo esc_url(site_url('/dashboard/courses/lesson/' . $linkedConceptId)); ?>" id="cnm-link-concept-lesson"><?php echo esc_html($linkedConceptTitle); ?> (RECONNECT) →</a></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
