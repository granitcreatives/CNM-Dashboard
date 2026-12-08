<?php
if (!defined('ABSPATH')) {
    exit;
}
?>
    <!-- Progressive Disclosure Drawer 2: All Published Sets & DPPs -->
    <div class="cnm-progressive-drawer" id="cnmReinforceAllSetsDrawer" data-drawer-id="cnmReinforceAllSetsDrawer">
        <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmReinforceAllSetsDrawer">
            <span class="cnm-progressive-drawer__toggle-label">📚 Browse All Published Practice Sets &amp; DPPs (<?php echo count($publishedSets); ?>)</span>
            <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
        </button>
        <div class="cnm-progressive-drawer__body">
            <!-- Published Practice Sets by Subject -->
            <section class="cnm-reinforce-section" id="cnm-reinforce-sets-section" aria-label="Published Practice Sets">
                <div class="cnm-section-header">
                    <div>
                        <h2 class="cnm-section-title">Published Practice Sets &amp; DPPs</h2>
                        <p class="cnm-section-sub">Systematic problem sets with stepwise strategy, hints, and mistake tracking.</p>
                    </div>
                    <div class="cnm-filter-tabs" role="group" aria-label="Subject Filter">
                        <button type="button" class="cnm-tab-btn active" data-subject-filter="all" id="cnm-tab-all">All</button>
                        <?php foreach ($setsBySubject as $sGroup): ?>
                            <button type="button" class="cnm-tab-btn" data-subject-filter="<?php echo esc_attr($sGroup['subject_key']); ?>" id="cnm-tab-<?php echo esc_attr($sGroup['subject_key']); ?>">
                                <?php echo esc_html($sGroup['subject_name']); ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <?php if (empty($publishedSets)): ?>
                    <div class="cnm-empty-state-card" id="cnm-reinforce-empty-state">
                        <div class="cnm-empty-icon" aria-hidden="true">📚</div>
                        <h3 class="cnm-empty-title">Curriculum Sets In Preparation</h3>
                        <p class="cnm-empty-desc">Published practice sets will appear here once authoring and problem validations are completed.</p>
                        <a href="<?php echo esc_url(site_url('/dashboard/courses')); ?>" class="cnm-btn cnm-btn-secondary" id="cnm-btn-empty-return-reconnect">
                            Study RECONNECT Concepts
                        </a>
                    </div>
                <?php else: ?>
                    <div class="cnm-practice-grid" id="cnm-published-sets-grid">
                        <?php foreach ($publishedSets as $set): ?>
                            <?php
                            $attempt = $set['attempt'];
                            $isCompleted = ($attempt['status'] === 'completed');
                            $isInProgress = ($attempt['status'] === 'in_progress');
                            $linkedConc = $set['linked_concept'];
                            ?>
                            <div class="cnm-practice-card" data-subject="<?php echo esc_attr($set['subject_key']); ?>" id="cnm-set-card-<?php echo (int) $set['id']; ?>">
                                <div class="cnm-card-top">
                                    <span class="cnm-card-subject"><?php echo esc_html($set['subject_name']); ?></span>
                                    <span class="cnm-card-skill-pill cnm-skill-<?php echo esc_attr($set['skill_tag']); ?>">
                                        <?php echo esc_html(strtoupper($set['skill_tag'])); ?>
                                    </span>
                                </div>

                                <h3 class="cnm-card-title"><?php echo esc_html($set['title']); ?></h3>
                                <div class="cnm-card-sub"><?php echo esc_html($set['chapter_name']); ?></div>

                                <!-- Concept Prerequisite Badge -->
                                <div class="cnm-card-prereq">
                                    <?php if (!empty($linkedConc['has_concept'])): ?>
                                        <?php if ($linkedConc['is_ready']): ?>
                                            <span class="cnm-prereq-badge cnm-prereq-ready" title="Concept lecture completed">
                                                ✓ Concept Ready
                                            </span>
                                        <?php else: ?>
                                            <a href="<?php echo esc_url($linkedConc['url']); ?>" class="cnm-prereq-badge cnm-prereq-needed" title="Recommended: Watch concept first">
                                                📖 Watch Concept First
                                            </a>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </div>

                                <div class="cnm-card-meta">
                                    <span>📝 <?php echo (int) $set['question_count']; ?> Questions</span>
                                    <span>⏱️ ~<?php echo (int) $set['duration_minutes']; ?> mins</span>
                                </div>

                                <div class="cnm-card-action">
                                    <?php if ($isParentView): ?>
                                        <?php if ($isCompleted): ?>
                                            <span class="cnm-card-completed-indicator">
                                                <span class="cnm-check-icon">✓</span> Solved (<?php echo (int) $attempt['score']; ?>/<?php echo (int) $attempt['total_questions']; ?>)
                                            </span>
                                            <span class="cnm-badge-observer">Solved (Observer)</span>
                                        <?php elseif ($isInProgress): ?>
                                            <span class="cnm-badge-observer">In Progress (Observer)</span>
                                        <?php else: ?>
                                            <span class="cnm-badge-observer">Unattempted (Observer)</span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($isCompleted): ?>
                                            <span class="cnm-card-completed-indicator">
                                                <span class="cnm-check-icon">✓</span> Solved (<?php echo (int) $attempt['score']; ?>/<?php echo (int) $attempt['total_questions']; ?>)
                                            </span>
                                            <a href="<?php echo esc_url($set['url']); ?>" class="cnm-btn cnm-btn-sm cnm-btn-outline" id="cnm-btn-review-<?php echo (int) $set['id']; ?>">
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
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </section>
        </div><!-- /.cnm-progressive-drawer__body -->
    </div><!-- /#cnmReinforceAllSetsDrawer -->
