<?php
/**
 * REFOCUS Timer Partial — Focus Insights Tab & Edit Modal
 */
if (!defined('ABSPATH')) {
    return;
}
?>
                <!-- TAB CONTENT: FOCUS INSIGHTS -->
                <div id="refocus-insights-tab-content" class="cnm-u-hidden">
                    <!-- KPI Analytics Summaries -->
                    <div class="cnm-u-flex cnm-u-gap-5 cnm-u-flex-wrap cnm-u-mb-6 cnm-u-w-full">
                        <!-- Focus Grade Circle -->
                        <div class="cnm-u-text-center cnm-p-6 cnm-bg-inset cnm-radius-md cnm-border cnm-u-flex cnm-u-flex-col cnm-u-items-center cnm-u-justify-center cnm-min-w-sm cnm-flex-1">
                            <span class="cnm-u-text-10 cnm-uppercase cnm-text-muted cnm-fw-extrabold cnm-tracking-wide cnm-u-mb-3">Focus Grade</span>
                            <div class="cnm-w-avatar-lg cnm-h-avatar-lg cnm-radius-full cnm-border-gold cnm-bg-gold-tint cnm-u-flex cnm-u-items-center cnm-u-justify-center cnm-shadow-md">
                                <span class="cnm-fs-hero cnm-fw-black cnm-text-white cnm-leading-none"><?php echo esc_html($stats['focus_grade']); ?></span>
                            </div>
                            <span class="cnm-fs-xs cnm-text-secondary cnm-mt-2 cnm-u-font-semi">Overall Level</span>
                        </div>

                        <!-- Current/Longest Streak Card -->
                        <div class="cnm-p-6 cnm-bg-inset cnm-radius-md cnm-border cnm-flex-auto cnm-min-w-md cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-uppercase cnm-text-muted cnm-fw-extrabold cnm-tracking-wide cnm-u-mb-2">Focus Streak</span>
                            <span class="cnm-fs-3xl cnm-fw-black cnm-text-gold cnm-leading-none"><?php echo esc_html($stats['current_streak']); ?> <span class="cnm-fs-md cnm-text-muted cnm-fw-medium">Days Current</span></span>
                            <span class="cnm-fs-sm cnm-text-secondary cnm-u-mt-2 cnm-u-font-semi">Longest Streak: <?php echo esc_html($stats['longest_streak']); ?> days</span>
                        </div>

                        <!-- Deep Work Hours -->
                        <div class="cnm-p-6 cnm-bg-inset cnm-radius-md cnm-border cnm-flex-auto cnm-min-w-md cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-uppercase cnm-text-muted cnm-fw-extrabold cnm-tracking-wide cnm-u-mb-2">Deep Work Hours</span>
                            <span class="cnm-fs-3xl cnm-fw-black cnm-text-success cnm-leading-none"><?php echo esc_html($stats['deep_work_hours']); ?> <span class="cnm-fs-md cnm-text-muted cnm-fw-medium">Hours</span></span>
                            <span class="cnm-fs-sm cnm-text-secondary cnm-u-mt-2 cnm-u-font-semi">Quality focus &ge; 80%</span>
                        </div>

                        <!-- Most Distracting Subject -->
                        <div class="cnm-p-6 cnm-bg-inset cnm-radius-md cnm-border cnm-flex-auto cnm-min-w-md cnm-u-flex cnm-u-flex-col cnm-u-justify-center">
                            <span class="cnm-u-text-10 cnm-uppercase cnm-text-muted cnm-fw-extrabold cnm-tracking-wide cnm-u-mb-2">Most Distracting Subject</span>
                            <span class="cnm-fs-2xl cnm-fw-black cnm-text-rose cnm-leading-tight cnm-break-all"><?php echo esc_html($stats['most_distracting_subject']); ?></span>
                            <span class="cnm-fs-sm cnm-text-secondary cnm-u-mt-2 cnm-u-font-semi">Needs focus calibration</span>
                        </div>
                    </div>

                    <!-- Row 2: Parent Summary (Supportive and Explanatory) -->
                    <div class="cnm-u-mb-6">
                        <div class="cnm-bg-gold-soft cnm-border-warning cnm-radius-md cnm-p-6 cnm-u-flex cnm-u-items-start cnm-u-gap-4 cnm-border-l-gold">
                            <span class="cnm-fs-3xl cnm-leading-none">👨‍👩‍👦</span>
                            <div>
                                <h4 class="cnm-fs-base cnm-fw-extrabold cnm-text-gold cnm-mb-2 cnm-uppercase cnm-tracking-wide">Parent Summary Report</h4>
                                <p class="cnm-fs-md cnm-text-secondary cnm-u-m-0 cnm-leading-relaxed">
                                    <?php echo esc_html($stats['parent_summary']); ?>
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Trends & Readiness Integrations -->
                    <div class="cnm-u-grid cnm-grid-auto-xl cnm-u-gap-6 cnm-u-mb-6">
                        <!-- Weekly Focus Trend (7 vs 30 days) -->
                        <div class="cnm-card cnm-bg-inset cnm-border cnm-radius-md cnm-p-6">
                            <h3 class="cnm-fs-body cnm-fw-extrabold cnm-text-white cnm-mb-4 cnm-border-b cnm-pb-2">Weekly Focus Trend</h3>
                            <div class="cnm-u-grid cnm-grid-2 cnm-u-gap-4">
                                <div class="cnm-bg-inset cnm-border cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-u-text-10 cnm-uppercase cnm-text-muted cnm-u-font-bold cnm-u-block cnm-u-mb-2">Last 7 Days</span>
                                    <span class="cnm-fw-extrabold cnm-fs-xl cnm-text-white cnm-u-block"><?php echo esc_html($stats['trends']['last_7_days']['sessions']); ?> <span class="cnm-fs-xs cnm-text-muted cnm-fw-medium">sessions</span></span>
                                    <span class="cnm-u-font-bold cnm-fs-md cnm-text-gold cnm-u-block cnm-u-mt-1"><?php echo esc_html($stats['trends']['last_7_days']['study_hours']); ?>h <span class="cnm-fs-xs cnm-text-muted cnm-fw-medium">focused</span></span>
                                    <span class="cnm-fs-xs cnm-text-secondary cnm-u-block cnm-u-mt-1">Score: <?php echo esc_html($stats['trends']['last_7_days']['avg_score']); ?>%</span>
                                </div>
                                <div class="cnm-bg-inset cnm-border cnm-p-4 cnm-radius-ctrl">
                                    <span class="cnm-u-text-10 cnm-uppercase cnm-text-muted cnm-u-font-bold cnm-u-block cnm-u-mb-2">Last 30 Days</span>
                                    <span class="cnm-fw-extrabold cnm-fs-xl cnm-text-white cnm-u-block"><?php echo esc_html($stats['trends']['last_30_days']['sessions']); ?> <span class="cnm-fs-xs cnm-text-muted cnm-fw-medium">sessions</span></span>
                                    <span class="cnm-u-font-bold cnm-fs-md cnm-text-gold cnm-u-block cnm-u-mt-1"><?php echo esc_html($stats['trends']['last_30_days']['study_hours']); ?>h <span class="cnm-fs-xs cnm-text-muted cnm-fw-medium">focused</span></span>
                                    <span class="cnm-fs-xs cnm-text-secondary cnm-u-block cnm-u-mt-1">Score: <?php echo esc_html($stats['trends']['last_30_days']['avg_score']); ?>%</span>
                                </div>
                            </div>
                        </div>

                        <!-- Readiness Integration -->
                        <div class="cnm-card cnm-bg-inset cnm-border cnm-radius-md cnm-p-6 cnm-u-flex cnm-u-flex-col cnm-u-justify-between cnm-border-l-purple">
                            <div class="cnm-u-flex cnm-u-gap-3 cnm-u-items-start">
                                <span class="cnm-fs-2xl cnm-leading-none">⚙️</span>
                                <div>
                                    <h4 class="cnm-fs-base cnm-fw-extrabold cnm-text-purple cnm-mb-2 cnm-uppercase cnm-tracking-wide">Readiness Score Integration</h4>
                                    <p class="cnm-fs-sm cnm-text-secondary cnm-u-m-0 cnm-leading-normal">
                                        Your focus performance averages contribute to the <strong>Focus Component (15% Weight)</strong>. Keep your scores high to maximize readiness!
                                    </p>
                                    <p class="cnm-fs-xs cnm-text-muted cnm-u-mt-2 cnm-leading-normal">
                                        Readiness calculations automatically run upon completed sessions.
                                    </p>
                                </div>
                            </div>
                            <div class="cnm-u-mt-4 cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-bg-inset cnm-pad-card-sm cnm-radius-ctrl cnm-border">
                                <span class="cnm-fs-sm cnm-text-secondary cnm-u-font-semi">Focus Component Current</span>
                                <strong class="cnm-fs-xl cnm-text-purple"><?php echo $dto->readinessUnlocked ? esc_html($dto->readinessScore) . '%' : esc_html($stats['avg_focus_score']) . '%'; ?></strong>
                            </div>
                        </div>
                    </div>

                    <!-- Row 4: Subject Analytics rankings and milestones -->
                    <div class="cnm-u-grid cnm-grid-auto-xl cnm-u-gap-6 cnm-u-mb-6">
                        <!-- Subject rankings -->
                        <div class="cnm-card cnm-bg-inset cnm-border cnm-radius-md cnm-p-6">
                            <h3 class="cnm-fs-body cnm-fw-extrabold cnm-text-white cnm-mb-4 cnm-border-b cnm-pb-2">Subject Focus Strength</h3>
                            <?php if (empty($stats['subject_rankings'])) : ?>
                                <p class="cnm-fs-sm cnm-text-muted cnm-u-text-center cnm-py-6">No subject-specific focus data available.</p>
                            <?php else : ?>
                                <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                                    <?php foreach ($stats['subject_rankings'] as $idx => $sr) : ?>
                                        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-bg-subtle cnm-border cnm-radius-ctrl cnm-pad-card-sm">
                                            <div>
                                                <strong class="cnm-text-white cnm-fs-md"><?php echo esc_html($sr['name']); ?></strong>
                                                <span class="cnm-fs-xs cnm-text-muted cnm-u-block cnm-mt-1"><?php echo esc_html($sr['sessions']); ?> sessions • <?php echo esc_html($sr['hours']); ?>h study</span>
                                            </div>
                                            <div class="cnm-u-text-right">
                                                <strong class="cnm-text-gold cnm-fs-base"><?php echo esc_html($sr['avg_score']); ?>%</strong>
                                                <span class="cnm-u-text-10 cnm-text-muted cnm-u-block cnm-mt-1">Focus score</span>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Focus Milestones (Medals) -->
                        <div class="cnm-card cnm-bg-inset cnm-border cnm-radius-md cnm-p-6">
                            <h3 class="cnm-fs-body cnm-fw-extrabold cnm-text-white cnm-mb-4 cnm-border-b cnm-pb-2">Focus Milestones</h3>
                            <div class="cnm-u-flex cnm-u-flex-col cnm-u-gap-3">
                                <?php foreach ($stats['milestones'] as $m) : ?>
                                    <?php
                                    $badgeBg = $m['unlocked'] ? 'rgba(245, 158, 11, 0.08)' : 'rgba(255,255,255,0.02)';
                                    $badgeBorder = $m['unlocked'] ? '1px solid rgba(245, 158, 11, 0.3)' : '1px solid rgba(255,255,255,0.05)';
                                    $badgeColor = $m['unlocked'] ? 'var(--primary-gold)' : 'var(--text-muted)';
                                    $titleColor = $m['unlocked'] ? '#fff' : 'var(--text-muted)';
                                    ?>
                                    <div style="background: <?php echo esc_attr($badgeBg); ?>; border: <?php echo esc_attr($badgeBorder); ?>; border-radius: 8px; padding: 12px; display: flex; align-items: flex-start; gap: 12px;">
                                        <span style="font-size: 20px; color: <?php echo esc_attr($badgeColor); ?>; line-height: 1;"><?php echo $m['unlocked'] ? '🏆' : '🔒'; ?></span>
                                        <div>
                                            <h4 style="font-size: 12.5px; font-weight: 700; color: <?php echo esc_attr($titleColor); ?>; margin: 0;"><?php echo esc_html($m['title']); ?></h4>
                                            <p class="cnm-fs-xs cnm-text-muted cnm-u-mt-1 cnm-leading-tight"><?php echo esc_html($m['desc']); ?></p>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Detailed Focus Session Logs -->
                    <div class="cnm-card cnm-bg-inset cnm-border cnm-radius-md cnm-p-0 cnm-overflow-hidden cnm-u-mb-6">
                        <div class="cnm-p-5 cnm-border-b cnm-bg-subtle">
                            <h3 class="cnm-fs-body cnm-fw-extrabold cnm-text-white cnm-u-m-0">Session History Logs</h3>
                        </div>
                        <div id="focus-history-table-container"></div>
                        <div id="focus-history-pagination" class="cnm-u-hidden cnm-pad-btn-lg cnm-border-t cnm-bg-inset"></div>
                    </div>

                    <!-- Edit Focus Session Modal -->
                    <div id="editFocusModal" class="cnm-u-hidden cnm-fixed cnm-inset-0 cnm-bg-backdrop cnm-z-modal cnm-u-justify-center cnm-u-items-center cnm-p-4">
                        <div class="cnm-card cnm-u-w-full cnm-max-w-sm cnm-bg-track cnm-border cnm-radius-md cnm-p-6 cnm-box-border">
                            <h3 class="cnm-text-white cnm-fs-lg cnm-fw-extrabold cnm-mb-4">Edit Study Session</h3>
                            <input type="hidden" id="edit-session-id">

                            <div class="cnm-u-mb-4">
                                <label class="cnm-u-block cnm-fs-sm cnm-text-secondary cnm-mb-2 cnm-u-font-semi">Self Rating</label>
                                <div id="edit-stars-container" class="cnm-u-flex cnm-u-gap-2 cnm-fs-4xl cnm-leading-none">
                                    <span onclick="setEditRating(1)" class="cnm-u-cursor-pointer cnm-select-none">☆</span>
                                    <span onclick="setEditRating(2)" class="cnm-u-cursor-pointer cnm-select-none">☆</span>
                                    <span onclick="setEditRating(3)" class="cnm-u-cursor-pointer cnm-select-none">☆</span>
                                    <span onclick="setEditRating(4)" class="cnm-u-cursor-pointer cnm-select-none">☆</span>
                                    <span onclick="setEditRating(5)" class="cnm-u-cursor-pointer cnm-select-none">☆</span>
                                </div>
                            </div>

                            <div class="cnm-u-mb-5">
                                <label class="cnm-u-block cnm-fs-sm cnm-text-secondary cnm-mb-2 cnm-u-font-semi">Notes & Reflections</label>
                                <textarea id="edit-session-notes" rows="4" class="cnm-u-w-full cnm-bg-inset cnm-border cnm-radius-sm cnm-text-white cnm-p-2 cnm-fs-md cnm-resize-y cnm-box-border cnm-font-inherit cnm-outline-none"></textarea>
                            </div>

                            <div class="cnm-u-flex cnm-u-justify-end cnm-u-gap-3">
                                <button onclick="closeEditFocusModal()" class="cnm-bg-subtle cnm-text-white cnm-border cnm-pad-btn cnm-fs-md cnm-u-cursor-pointer cnm-radius-sm cnm-u-font-semi">Cancel</button>
                                <button onclick="submitEditFocus()" class="cnm-bg-gold cnm-text-gold-ink cnm-border-none cnm-pad-btn cnm-fs-md cnm-u-cursor-pointer cnm-radius-sm cnm-u-font-semi">Save Changes</button>
                            </div>
                        </div>
                    </div>
                </div>
