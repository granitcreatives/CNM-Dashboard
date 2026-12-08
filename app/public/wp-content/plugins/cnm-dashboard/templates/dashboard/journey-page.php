<?php
/**
 * Component: REFOCUS -> Learning Ledger Intelligence Dashboard View Layout
 * 
 * Premium Intelligence Operating System for JEE/NEET Aspirants.
 * Integrates Concept Tracking, Revision Management, Notes Vault,
 * AI Learning Insights, and the complete Journey Activity Timeline.
 */
$journeyApiUrl = esc_url(get_rest_url(null, 'cnm-dashboard/v2/journey'));
$journeyNonce  = wp_create_nonce('wp_rest');

$weeklyActiveHrs = ($dto->weeklyActiveMinutes ?? 0) > 0 ? round($dto->weeklyActiveMinutes / 60, 1) : 0;
?>
<div class="cnm-ledger-page-wrapper" id="refocusLedgerWrapper">

    <!-- Return to Plan Navigation -->
    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; padding-bottom: 12px; border-bottom: 1px solid var(--line);">
        <a class="btn text" href="#plan" style="font-weight: 600; display: inline-flex; align-items: center; gap: 6px; font-size: 13px;">← Back to Plan & Revise</a>
        <span class="tag gold">LEARNING LEDGER</span>
    </div>

    <!-- 1. Top Header -->
    <div class="cnm-ledger-header-bar">
        <div class="cnm-ledger-title-block">
            <div style="display: flex; align-items: center; gap: 12px;">
                <div class="cnm-ledger-icon-badge">📖</div>
                <div>
                    <h2 class="cnm-ledger-main-title">Learning Ledger</h2>
                    <p class="cnm-ledger-sub-title">Track every concept. Master every revision. Improve retention every day.</p>
                </div>
            </div>
        </div>

        <!-- Header Telemetry Chips (Real Data) -->
        <div class="cnm-ledger-stat-chips">
            <div class="cnm-ledger-chip">
                <span class="cnm-ledger-chip-label">Study Streak</span>
                <span class="cnm-ledger-chip-val" style="color: var(--primary-gold);">🔥 <?php echo (int) ($dto->streakCount ?? 0); ?> Days</span>
            </div>
            <div class="cnm-ledger-chip">
                <span class="cnm-ledger-chip-label">Readiness</span>
                <span class="cnm-ledger-chip-val" style="color: var(--primary-emerald);">
                    <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessScore) . '%' : 'No Data Yet'; ?>
                </span>
            </div>
            <div class="cnm-ledger-chip">
                <span class="cnm-ledger-chip-label">Rank XP</span>
                <span class="cnm-ledger-chip-val" style="color: var(--primary-purple);">⚡ <?php echo number_format($dto->totalXp ?? 0); ?></span>
            </div>
            <div class="cnm-ledger-chip">
                <span class="cnm-ledger-chip-label">Rank Score</span>
                <span class="cnm-ledger-chip-val" style="color: var(--text-primary);">
                    <?php echo !empty($dto->readinessUnlocked) ? esc_html($dto->readinessTier) : 'Calibrating'; ?>
                </span>
            </div>
        </div>
    </div>

    <!-- 2. Dashboard Stat Cards Grid (Dynamic Metrics & Strict Placeholders) -->
    <div class="cnm-ledger-cards-grid">
        <div class="cnm-ledger-card">
            <div class="cnm-ledger-card-header">
                <span class="cnm-ledger-card-title">Concepts Learned</span>
                <span class="cnm-ledger-card-icon">🧠</span>
            </div>
            <div class="cnm-ledger-card-value" style="color: var(--text-muted);">--</div>
            <div class="cnm-ledger-card-sub">No Data Yet</div>
        </div>

        <div class="cnm-ledger-card">
            <div class="cnm-ledger-card-header">
                <span class="cnm-ledger-card-title">Concepts Mastered</span>
                <span class="cnm-ledger-card-icon" style="color: var(--primary-emerald);">🏆</span>
            </div>
            <div class="cnm-ledger-card-value" style="color: var(--text-muted);">--</div>
            <div class="cnm-ledger-card-sub">No Data Yet</div>
        </div>

        <div class="cnm-ledger-card">
            <div class="cnm-ledger-card-header">
                <span class="cnm-ledger-card-title">Concepts Revised</span>
                <span class="cnm-ledger-card-icon" style="color: var(--primary-purple);">🔄</span>
            </div>
            <div class="cnm-ledger-card-value" style="color: var(--text-muted);">--</div>
            <div class="cnm-ledger-card-sub">No Data Yet</div>
        </div>

        <div class="cnm-ledger-card">
            <div class="cnm-ledger-card-header">
                <span class="cnm-ledger-card-title">Retention Score</span>
                <span class="cnm-ledger-card-icon" style="color: var(--primary-gold);">📈</span>
            </div>
            <div class="cnm-ledger-card-value" style="color: var(--text-muted);">--</div>
            <div class="cnm-ledger-card-sub">No Data Yet</div>
        </div>

        <div class="cnm-ledger-card">
            <div class="cnm-ledger-card-header">
                <span class="cnm-ledger-card-title">Study Time</span>
                <span class="cnm-ledger-card-icon">⏱️</span>
            </div>
            <div class="cnm-ledger-card-value" style="<?php echo $weeklyActiveHrs > 0 ? 'color: var(--primary-emerald);' : 'color: var(--text-muted);'; ?>">
                <?php echo $weeklyActiveHrs > 0 ? $weeklyActiveHrs . ' hrs' : '--'; ?>
            </div>
            <div class="cnm-ledger-card-sub">
                <?php echo $weeklyActiveHrs > 0 ? 'Weekly Focus Engagement' : 'No Data Yet'; ?>
            </div>
        </div>
    </div>

    <!-- 3. Top Navigation & Quick Actions Bar -->
    <div class="cnm-ledger-nav-bar">
        <div class="cnm-ledger-tabs" id="ledgerTabsNav">
            <button class="cnm-ledger-tab cnm-ledger-tab--active" data-tab="concepts">📚 Concept Ledger</button>
            <button class="cnm-ledger-tab" data-tab="revisions">🔄 Revision Tracker</button>
            <button class="cnm-ledger-tab" data-tab="notes">📝 Notes Vault</button>
            <button class="cnm-ledger-tab" data-tab="activity">📍 Recent Activity</button>
        </div>

        <div class="cnm-ledger-actions">
            <button class="cnm-btn cnm-btn--small" onclick="cnmShowLedgerModal('concept')">+ Add Concept</button>
            <button class="cnm-btn cnm-btn--small cnm-btn--secondary" onclick="cnmShowLedgerModal('revision')">+ Log Revision</button>
            <button class="cnm-btn cnm-btn--small cnm-btn--secondary" onclick="cnmShowLedgerModal('note')">+ Quick Note</button>
        </div>
    </div>

    <!-- 4. Tab Panel 1: Concept Mastery & Dashboard Overview -->
    <div class="cnm-ledger-tab-panel" id="panel-concepts">
        <div class="cnm-ledger-grid-2col">
            
            <!-- Mastery Distribution Chart Card -->
            <div class="cnm-card cnm-glass-card">
                <div class="cnm-card-header">
                    <h3 class="cnm-title-section">Concept Mastery Distribution</h3>
                    <span class="cnm-label-small" style="color: var(--text-muted);">No Data Yet</span>
                </div>
                <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                    <div style="font-size: 32px; margin-bottom: 8px;">📊</div>
                    <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Concept Telemetry Recorded Yet</p>
                    <p style="margin: 4px 0 0 0; font-size: 12px;">Log diagnostic tests and focus sessions to map concept mastery levels.</p>
                </div>
            </div>

            <!-- Subject-wise Learning Time -->
            <div class="cnm-card cnm-glass-card">
                <div class="cnm-card-header">
                    <h3 class="cnm-title-section">Subject-wise Focus Distribution</h3>
                    <span class="cnm-label-small" style="color: var(--primary-gold);">
                        <?php echo $weeklyActiveHrs > 0 ? $weeklyActiveHrs . ' Total Hours' : 'No Data Yet'; ?>
                    </span>
                </div>
                <?php if (empty($dto->subjectReadiness) && empty($dto->subjectTestCounts)): ?>
                    <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                        <div style="font-size: 32px; margin-bottom: 8px;">⏱️</div>
                        <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Subject Telemetry Logged</p>
                        <p style="margin: 4px 0 0 0; font-size: 12px;">Complete a focus session to record subject breakdown.</p>
                    </div>
                <?php else: ?>
                    <div style="display: flex; flex-direction: column; gap: 14px; margin-top: 12px;">
                        <?php foreach (['Physics', 'Chemistry', 'Mathematics'] as $subj): ?>
                            <?php 
                                $key = strtolower($subj);
                                $score = $dto->subjectReadiness[$key] ?? null;
                                $count = $dto->subjectTestCounts[$key] ?? 0;
                            ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: rgba(255,255,255,0.02); border: 1px solid var(--border-color); border-radius: 8px;">
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <span style="font-weight: 700; color: var(--text-primary);"><?php echo esc_html((string) $subj); ?></span>
                                </div>
                                <span style="font-weight: 700; color: <?php echo $count > 0 ? 'var(--primary-gold)' : 'var(--text-muted)'; ?>;">
                                    <?php echo $count > 0 ? "{$count} Tests Logged" : 'No Data Yet'; ?>
                                </span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

        </div>

        <!-- Weak Concepts & AI Learning Insights Row -->
        <div class="cnm-ledger-grid-2col" style="margin-top: 20px;">
            
            <!-- Weak Concepts Card (Real Data from DTO) -->
            <div class="cnm-card cnm-glass-card">
                <div class="cnm-card-header">
                    <h3 class="cnm-title-section">Weak Concepts & Spaced Revisions</h3>
                    <span class="cnm-label-small" style="color: <?php echo !empty($dto->weaknesses) ? '#F43F5E' : 'var(--text-muted)'; ?>;">
                        <?php echo count($dto->weaknesses); ?> Priority Items
                    </span>
                </div>
                <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px;">
                    <?php if (empty($dto->weaknesses)): ?>
                        <div style="padding: 24px; text-align: center; color: var(--text-muted); font-size: 13px;">
                            <div style="font-size: 32px; margin-bottom: 8px;">🎯</div>
                            <p style="margin: 0; font-weight: 600; color: var(--text-secondary);">No Critical Weaknesses Identified</p>
                            <p style="margin: 4px 0 0 0; font-size: 12px;">Log diagnostic test results to generate automated weakness radar maps.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($dto->weaknesses as $weakness): ?>
                            <div style="display: flex; justify-content: space-between; align-items: center; padding: 12px; background: rgba(244, 63, 94, 0.05); border: 1px solid rgba(244, 63, 94, 0.2); border-radius: 8px;">
                                <div>
                                    <div style="font-size: 13.5px; font-weight: 700; color: var(--text-primary);"><?php echo esc_html($weakness['topic_name']); ?></div>
                                    <div style="font-size: 12px; color: var(--text-secondary);">Accuracy Score: <?php echo esc_html($weakness['score']); ?>%</div>
                                </div>
                                <button class="cnm-btn cnm-btn--small" style="background: #F43F5E; color: #fff;" onclick="cnmShowLedgerModal('revision')">Revise Now</button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- AI Learning Insights Card (Dynamic Output) -->
            <div class="cnm-card cnm-glass-card">
                <div class="cnm-card-header">
                    <h3 class="cnm-title-section">🤖 AI Learning Insights</h3>
                    <span class="cnm-label-small cnm-badge-purple">Rank Engine™ AI</span>
                </div>
                <div style="display: flex; flex-direction: column; gap: 12px; margin-top: 12px;" id="ledgerAiInsightsContainer">
                    <div style="padding: 12px; background: rgba(139, 92, 246, 0.08); border-left: 3px solid var(--primary-purple); border-radius: 6px; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                        <strong>Study Engagement:</strong> <?php echo $dto->weeklyActiveMinutes > 0 ? "{$dto->weeklyActiveMinutes} focus minutes recorded this week." : 'No focus sessions logged yet this week.'; ?>
                    </div>
                    <div style="padding: 12px; background: rgba(245, 158, 11, 0.08); border-left: 3px solid var(--primary-gold); border-radius: 6px; font-size: 13px; color: var(--text-primary); line-height: 1.5;">
                        <strong>Diagnostic Readiness:</strong> <?php echo $dto->readinessUnlocked ? "Current readiness score is {$dto->readinessScore}% ({$dto->readinessTier})." : 'Complete 5 tests and 5 focus sessions to unlock readiness score.'; ?>
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- 5. Tab Panel 2: Revision Tracker -->
    <div class="cnm-ledger-tab-panel" id="panel-revisions" style="display: none;">
        <div class="cnm-card cnm-glass-card">
            <div class="cnm-card-header">
                <h3 class="cnm-title-section">🔄 Spaced Repetition Revision Schedule</h3>
                <span class="cnm-label-small" style="color: var(--text-muted);">Coming Soon</span>
            </div>
            <div style="padding: 32px 24px; text-align: center; color: var(--text-muted);">
                <div style="font-size: 40px; margin-bottom: 12px;">⏰</div>
                <h4 style="margin: 0; font-size: 16px; font-weight: 700; color: var(--text-primary);">Spaced Repetition Scheduler</h4>
                <p style="margin: 6px 0 0 0; font-size: 13px; color: var(--text-secondary);">No Revision Schedules Created Yet • Coming Soon</p>
            </div>
        </div>
    </div>

    <!-- 6. Tab Panel 3: Notes Vault -->
    <div class="cnm-ledger-tab-panel" id="panel-notes" style="display: none;">
        <div class="cnm-card cnm-glass-card">
            <div class="cnm-card-header">
                <h3 class="cnm-title-section">📝 High-Yield Study Notes & Brain Dumps</h3>
                <span class="cnm-label-small" style="color: var(--text-muted);">Coming Soon</span>
            </div>
            <div style="padding: 32px 24px; text-align: center; color: var(--text-muted);">
                <div style="font-size: 40px; margin-bottom: 12px;">📁</div>
                <h4 style="margin: 0; font-size: 16px; font-weight: 700; color: var(--text-primary);">Encrypted Study Notes Vault</h4>
                <p style="margin: 6px 0 0 0; font-size: 13px; color: var(--text-secondary);">No Study Notes Uploaded Yet • Coming Soon</p>
            </div>
        </div>
    </div>

    <!-- 7. Tab Panel 4: Recent Learning Activity (Reuses Existing Journey Timeline Component) -->
    <div class="cnm-ledger-tab-panel" id="panel-activity" style="display: none;">
        
        <!-- Cohesive Search & Category Control Toolbar -->
        <div class="cnm-journey-toolbar">
            <div class="cnm-journey-search-group">
                <div class="cnm-journey-search-box">
                    <span class="cnm-journey-search-icon">🔍</span>
                    <input type="text" id="journeySearchInput" placeholder="Search milestones & topics..." class="cnm-input cnm-input--search">
                </div>
                <select id="journeyImportanceSelect" class="cnm-select cnm-journey-select">
                    <option value="">⚡ All Importance</option>
                    <option value="critical">🔴 Critical Only</option>
                    <option value="high">🟠 High & Above</option>
                    <option value="medium">🟡 Medium & Above</option>
                    <option value="low">🟢 All (Inc. Low)</option>
                </select>
            </div>

            <!-- Segmented Category Filter Pills -->
            <div class="cnm-journey-page-pills" id="journeyPageCategoryPills">
                <button class="cnm-pill cnm-pill--active" data-category="all">✨ All</button>
                <button class="cnm-pill" data-category="academic">📘 Academic</button>
                <button class="cnm-pill" data-category="routine">⏰ Routine</button>
                <button class="cnm-pill" data-category="growth">📈 Growth</button>
                <button class="cnm-pill" data-category="reflection">✍️ Reflection</button>
                <button class="cnm-pill" data-category="warning">⚠️ Warnings</button>
                <button class="cnm-pill" data-category="recommendation">💡 AI Coaching</button>
            </div>
        </div>

        <!-- Timeline Content Area -->
        <div class="cnm-journey-timeline-container" id="journeyTimelineContainer" style="margin-top: 20px;">
            <!-- Skeleton Loader -->
            <div class="cnm-journey-page-skeleton" id="journeyPageSkeleton">
                <?php for ($i = 0; $i < 4; $i++): ?>
                <div class="cnm-journey-page-skeleton-item">
                    <div class="cnm-journey-skeleton-node"></div>
                    <div class="cnm-journey-skeleton-card"></div>
                </div>
                <?php endfor; ?>
            </div>

            <!-- Empty State -->
            <div class="cnm-journey-page-empty" id="journeyPageEmpty" style="display: none;">
                <div class="cnm-journey-empty-icon">🧭</div>
                <h3 style="margin: 0 0 6px 0; font-size: 18px; font-weight: 700; color: var(--text-primary);">No Learning Milestones Found</h3>
                <p style="margin: 0 0 16px 0; font-size: 13px; color: var(--text-secondary); max-width: 420px;">Try adjusting your search criteria, or complete a focus session to record new events.</p>
                <div style="display: flex; gap: 10px; justify-content: center;">
                    <button type="button" class="cnm-btn cnm-btn--primary" onclick="if(window.cnmNavigateTo) window.cnmNavigateTo('refocus');">⚡ Start Focus Session</button>
                </div>
            </div>

            <!-- Grouped Timeline Stream -->
            <div class="cnm-journey-stream" id="journeyStream" style="display: none;"></div>

            <!-- Load More Button -->
            <div class="cnm-journey-load-more-wrapper" id="journeyLoadMoreWrapper" style="display: none;">
                <button class="cnm-btn cnm-btn--secondary" id="journeyLoadMoreBtn">Load More Events</button>
            </div>
        </div>

    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════════════════════════
   REFOCUS -> Learning Ledger Intelligence Dashboard Styles
   ═══════════════════════════════════════════════════════════════════════════ */

.cnm-ledger-page-wrapper {
    display: flex;
    flex-direction: column;
    gap: 20px;
    font-family: inherit;
}

/* Header & Stat Chips */
.cnm-ledger-header-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 14px;
    padding: 22px 26px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.35);
}

.cnm-ledger-icon-badge {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(245, 158, 11, 0.12);
    border: 1px solid rgba(245, 158, 11, 0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}

.cnm-ledger-main-title {
    font-size: 22px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, #E2E8F0 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}

.cnm-ledger-sub-title {
    font-size: 13px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}

.cnm-ledger-stat-chips {
    display: flex;
    gap: 12px;
    align-items: center;
}

.cnm-ledger-chip {
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color, rgba(255,255,255,0.12));
    padding: 8px 14px;
    border-radius: 10px;
    display: flex;
    flex-direction: column;
    gap: 2px;
    min-width: 90px;
    text-align: center;
}

.cnm-ledger-chip-label {
    font-size: 10px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}

.cnm-ledger-chip-val {
    font-size: 14px;
    font-weight: 800;
}

/* Stat Cards Grid */
.cnm-ledger-cards-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 16px;
}

.cnm-ledger-card {
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 12px;
    padding: 18px 20px;
    backdrop-filter: blur(10px);
    display: flex;
    flex-direction: column;
    gap: 6px;
    transition: transform 0.2s, border-color 0.2s;
}
.cnm-ledger-card:hover {
    transform: translateY(-2px);
    border-color: rgba(245, 158, 11, 0.3);
}

.cnm-ledger-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.cnm-ledger-card-title {
    font-size: 12px;
    color: var(--text-secondary);
    font-weight: 600;
}
.cnm-ledger-card-icon {
    font-size: 16px;
}
.cnm-ledger-card-value {
    font-size: 26px;
    font-weight: 800;
    color: var(--text-primary);
}
.cnm-ledger-card-sub {
    font-size: 11.5px;
    color: var(--text-muted);
}

/* Tabs & Toolbar */
.cnm-ledger-nav-bar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20, 20, 20, 0.45));
    border: 1px solid var(--border-color);
    border-radius: 12px;
    padding: 12px 18px;
}

.cnm-ledger-tabs {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

.cnm-ledger-tab {
    padding: 8px 16px;
    background: transparent;
    border: 1px solid transparent;
    color: var(--text-secondary);
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
}
.cnm-ledger-tab:hover {
    color: var(--text-primary);
    background: rgba(255, 255, 255, 0.05);
}
.cnm-ledger-tab--active {
    background: var(--primary-gold, #F59E0B) !important;
    color: #000 !important;
    font-weight: 700;
}

.cnm-ledger-actions {
    display: flex;
    gap: 8px;
}

.cnm-ledger-grid-2col {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(340px, 1fr));
    gap: 20px;
}

/* Reused Timeline Styles */
.cnm-journey-toolbar {
    display: flex;
    flex-direction: column;
    gap: 14px;
    background: var(--card-bg, rgba(20, 20, 20, 0.45));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.08));
    border-radius: 14px;
    padding: 16px 20px;
    backdrop-filter: blur(10px);
}
.cnm-journey-search-group {
    display: flex;
    gap: 12px;
    align-items: center;
    flex-wrap: wrap;
}
.cnm-journey-search-box {
    position: relative;
    display: flex;
    align-items: center;
    flex: 1;
    min-width: 240px;
}
.cnm-journey-search-icon {
    position: absolute;
    left: 14px;
    font-size: 13px;
    pointer-events: none;
    opacity: 0.6;
}
.cnm-input--search {
    padding-left: 38px !important;
    width: 100%;
    height: 40px;
    border-radius: 10px;
    font-size: 13px;
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    color: var(--text-primary);
    outline: none;
}
.cnm-journey-select {
    height: 40px;
    padding: 0 14px;
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    color: var(--text-primary);
    border-radius: 10px;
    font-size: 13px;
    outline: none;
}
.cnm-journey-page-pills {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.cnm-pill {
    padding: 8px 16px;
    background: rgba(255, 255, 255, 0.03);
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.1));
    color: var(--text-secondary);
    border-radius: 20px;
    font-size: 12.5px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
}
.cnm-pill--active {
    background: var(--primary-gold, #F59E0B) !important;
    color: #000000 !important;
    font-weight: 700;
}
.cnm-journey-timeline-container {
    position: relative;
    padding-left: 20px;
}
.cnm-journey-timeline-container::before {
    content: '';
    position: absolute;
    top: 0; bottom: 0; left: 36px;
    width: 2px;
    background: linear-gradient(180deg, var(--primary-gold, #F59E0B) 0%, var(--primary-purple, #8B5CF6) 50%, rgba(255,255,255,0.05) 100%);
    border-radius: 1px;
}
.cnm-journey-group { margin-bottom: 24px; }
.cnm-journey-group-title {
    display: inline-block;
    padding: 4px 12px;
    background: var(--sidebar-bg, #141414);
    border: 1px solid var(--border-color);
    border-radius: 12px;
    font-size: 11px;
    font-weight: 700;
    color: var(--primary-gold);
    text-transform: uppercase;
    margin-left: 52px;
    margin-bottom: 14px;
}
.cnm-journey-group-items { display: flex; flex-direction: column; gap: 14px; }
.cnm-journey-node-item { display: flex; align-items: flex-start; gap: 16px; position: relative; }
.cnm-journey-node-bullet {
    width: 34px; height: 34px; border-radius: 50%;
    background: var(--sidebar-bg, #141414);
    border: 2px solid var(--primary-gold);
    display: flex; align-items: center; justify-content: center;
    font-size: 15px; z-index: 2; flex-shrink: 0;
}
.cnm-journey-node-card {
    flex: 1; background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px solid var(--border-color, rgba(255, 255, 255, 0.12));
    border-radius: 12px; padding: 16px 20px;
    display: flex; justify-content: space-between; align-items: flex-start; gap: 16px;
    backdrop-filter: blur(10px);
}
.cnm-journey-node-main { display: flex; flex-direction: column; gap: 4px; }
.cnm-journey-node-title { font-size: 14.5px; font-weight: 700; color: var(--text-primary); }
.cnm-journey-node-sub { font-size: 13px; color: var(--text-secondary); }
.cnm-journey-action-block {
    margin-top: 8px; padding: 8px 12px;
    background: rgba(245, 158, 11, 0.08);
    border-left: 3px solid var(--primary-gold);
    border-radius: 6px; font-size: 12px; color: var(--text-primary); font-weight: 600;
}
.cnm-journey-node-meta { display: flex; flex-direction: column; align-items: flex-end; gap: 6px; flex-shrink: 0; }
.cnm-journey-node-time { font-size: 11px; color: var(--text-muted); }
.cnm-journey-event-badge {
    padding: 3px 8px; background: rgba(255, 255, 255, 0.06);
    border: 1px solid var(--border-color); border-radius: 6px;
    font-size: 11px; font-weight: 700; color: var(--primary-gold);
}
.cnm-journey-xp-chip {
    padding: 2px 6px; background: rgba(139, 92, 246, 0.2);
    border: 1px solid rgba(139, 92, 246, 0.4); border-radius: 4px;
    font-size: 10px; font-weight: 800; color: #A78BFA;
}
.cnm-journey-page-empty {
    text-align: center; padding: 48px 24px;
    background: var(--card-bg, rgba(20, 20, 20, 0.65));
    border: 1px dashed var(--border-color); border-radius: 14px; margin-left: 30px;
}
.cnm-journey-empty-icon { font-size: 42px; margin-bottom: 12px; }

/* Responsive adjustments */
@media (max-width: 768px) {
    .cnm-ledger-header-bar, .cnm-ledger-nav-bar { flex-direction: column; align-items: flex-start; }
    .cnm-ledger-stat-chips { width: 100%; justify-content: space-between; }
    .cnm-journey-node-card { flex-direction: column; }
    .cnm-journey-node-meta { align-items: flex-start; flex-direction: row; flex-wrap: wrap; width: 100%; }
}
</style>

<script>
(function() {
    'use strict';
    var apiUrl = <?php echo wp_json_encode($journeyApiUrl); ?>;
    var nonce  = <?php echo wp_json_encode($journeyNonce); ?>;

    var activeCategory = 'all';
    var activeImport   = '';
    var searchQuery    = '';
    var page           = 1;
    var isLoading      = false;
    var hasMore        = true;

    function el(id) { return document.getElementById(id); }

    window.cnmShowLedgerModal = function(type) {
        if (window.CNMUI) window.CNMUI.toast('Quick action (' + String(type || 'action') + ') is coming soon.', 'info');
    };

    function initLedgerTabs() {
        var tabs = document.querySelectorAll('#ledgerTabsNav .cnm-ledger-tab');
        tabs.forEach(function(tab) {
            tab.addEventListener('click', function() {
                tabs.forEach(function(t) { t.classList.remove('cnm-ledger-tab--active'); });
                this.classList.add('cnm-ledger-tab--active');
                
                var targetTab = this.getAttribute('data-tab');
                document.querySelectorAll('.cnm-ledger-tab-panel').forEach(function(panel) {
                    panel.style.display = 'none';
                });
                
                var targetPanel = el('panel-' + targetTab);
                if (targetPanel) {
                    targetPanel.style.display = 'block';
                }

                if (targetTab === 'activity' && page === 1) {
                    fetchTimeline(true);
                }
            });
        });
    }

    function fetchTimeline(reset) {
        if (isLoading) return;
        if (reset) {
            page    = 1;
            hasMore = true;
            el('journeyStream').innerHTML = '';
            el('journeyPageSkeleton').style.display = '';
            el('journeyPageEmpty').style.display    = 'none';
        }

        isLoading = true;

        var url = apiUrl + '?page=' + page + '&limit=15';
        if (activeCategory && activeCategory !== 'all') url += '&category=' + encodeURIComponent(activeCategory);
        if (activeImport)   url += '&importance=' + encodeURIComponent(activeImport);

        fetch(url, { headers: { 'X-WP-Nonce': nonce } })
        .then(function(r) { return r.json(); })
        .then(function(res) {
            isLoading = false;
            el('journeyPageSkeleton').style.display = 'none';

            if (!res.success || !res.events) {
                if (page === 1) el('journeyPageEmpty').style.display = '';
                return;
            }

            var events = res.events;
            if (events.length < 15) {
                hasMore = false;
            }

            if (searchQuery) {
                var q = searchQuery.toLowerCase();
                events = events.filter(function(e) {
                    return (e.title && e.title.toLowerCase().indexOf(q) !== -1) ||
                           (e.subtitle && e.subtitle.toLowerCase().indexOf(q) !== -1);
                });
            }

            if (events.length === 0 && page === 1) {
                el('journeyPageEmpty').style.display = '';
                el('journeyLoadMoreWrapper').style.display = 'none';
                return;
            }

            renderTimelineEvents(events, page > 1);

            el('journeyStream').style.display = '';
            el('journeyLoadMoreWrapper').style.display = hasMore ? '' : 'none';

            page++;
        })
        .catch(function() {
            isLoading = false;
            el('journeyPageSkeleton').style.display = 'none';
            el('journeyPageEmpty').style.display    = '';
        });
    }

    function groupEventsByDate(events) {
        var groups = {};
        events.forEach(function(e) {
            var dateLabel = e.formatted_date || 'Earlier';
            if (!groups[dateLabel]) groups[dateLabel] = [];
            groups[dateLabel].push(e);
        });
        return groups;
    }

    function renderTimelineEvents(events, isAppend) {
        var stream = el('journeyStream');
        var grouped = groupEventsByDate(events);

        Object.keys(grouped).forEach(function(dateLabel) {
            var groupEl = stream.querySelector('[data-date-group="' + escAttr(dateLabel) + '"]');
            if (!groupEl) {
                groupEl = document.createElement('div');
                groupEl.className = 'cnm-journey-group';
                groupEl.setAttribute('data-date-group', dateLabel);
                groupEl.innerHTML =
                    '<div class="cnm-journey-group-title">' + escHtml(dateLabel) + '</div>' +
                    '<div class="cnm-journey-group-items"></div>';
                stream.appendChild(groupEl);
            }

            var itemsContainer = groupEl.querySelector('.cnm-journey-group-items');
            grouped[dateLabel].forEach(function(ev) {
                itemsContainer.appendChild(buildNode(ev));
            });
        });
    }

    function buildNode(ev) {
        var node = document.createElement('div');
        node.className = 'cnm-journey-node-item';

        var badgeHtml = ev.badge ? '<span class="cnm-journey-event-badge">' + escHtml(ev.badge) + '</span>' : '';
        var scoreHtml = ev.formatted_score ? '<span class="cnm-journey-event-score">' + escHtml(ev.formatted_score) + '</span>' : '';
        var xpHtml    = ev.xp_earned ? '<span class="cnm-journey-xp-chip">+ ' + escHtml(ev.xp_earned) + ' XP</span>' : '';

        var nextHtml  = ev.action_recommendation ? '<div class="cnm-journey-action-block">💡 ' + escHtml(ev.action_recommendation) + '</div>' : '';

        node.innerHTML =
            '<div class="cnm-journey-node-bullet" style="border-color: ' + escAttr(ev.color || '#3B82F6') + ';">' + (ev.icon || '📌') + '</div>' +
            '<div class="cnm-journey-node-card">' +
                '<div class="cnm-journey-node-main">' +
                    '<div class="cnm-journey-node-title">' + escHtml(ev.title || '') + '</div>' +
                    '<div class="cnm-journey-node-sub">' + escHtml(ev.subtitle || '') + '</div>' +
                    nextHtml +
                '</div>' +
                '<div class="cnm-journey-node-meta">' +
                    '<span class="cnm-journey-node-time">' + escHtml(ev.occurred_at || '') + '</span>' +
                    scoreHtml +
                    badgeHtml +
                    xpHtml +
                '</div>' +
            '</div>';

        return node;
    }

    function escHtml(str) {
        var div = document.createElement('div');
        div.appendChild(document.createTextNode(String(str)));
        return div.innerHTML;
    }
    function escAttr(str) {
        return String(str).replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    }

    document.addEventListener('DOMContentLoaded', function() {
        initLedgerTabs();

        // Category Pills
        var pills = document.querySelectorAll('#journeyPageCategoryPills .cnm-pill');
        pills.forEach(function(pill) {
            pill.addEventListener('click', function() {
                pills.forEach(function(p) { p.classList.remove('cnm-pill--active'); });
                this.classList.add('cnm-pill--active');
                activeCategory = this.getAttribute('data-category');
                fetchTimeline(true);
            });
        });

        // Importance Filter
        var impSelect = el('journeyImportanceSelect');
        if (impSelect) {
            impSelect.addEventListener('change', function() {
                activeImport = this.value;
                fetchTimeline(true);
            });
        }

        // Search Input
        var searchInput = el('journeySearchInput');
        if (searchInput) {
            var timeout;
            searchInput.addEventListener('input', function() {
                clearTimeout(timeout);
                timeout = setTimeout(function() {
                    searchQuery = searchInput.value;
                    fetchTimeline(true);
                }, 300);
            });
        }

        // Load More
        var loadBtn = el('journeyLoadMoreBtn');
        if (loadBtn) {
            loadBtn.addEventListener('click', function() {
                fetchTimeline(false);
            });
        }

        // Initial Load for Timeline
        fetchTimeline(true);
    });
})();
</script>
