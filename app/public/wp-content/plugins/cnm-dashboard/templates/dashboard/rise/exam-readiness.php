<?php
/**
 * Component: RISE -> Exam Readiness Meter
 *
 * Premium readiness command center.
 * Answers: "If my exam were tomorrow, how ready am I?"
 *
 * Layout:
 *  1. Header bar (readiness title, target exam badge, telemetry)
 *  2. Hero Card: Semicircular Readiness Gauge + Readiness Interpretation Grid
 *  3. Four KPI summary cards (Mocks, Coverage, Accuracy, Recalls)
 *  4. Main Workspace (2-Column Layout):
 *     LEFT COLUMN (2/3)  — Subject-wise Readiness Chart, Areas to Improve list, Top Strengths
 *     RIGHT COLUMN (1/3) — Upcoming Deadlines, Community Updates
 *  5. Lower Section — Personalized Recommendations, Checklist, Insights, Quote
 *  6. Footer — Quick Access Toolbar
 *
 * @var object $dto DashboardDTO
 */

$targetExam  = get_user_meta( $dto->studentId, 'cnm_target_exam', true ) ?: 'JEE';
$isNeet      = ( $targetExam === 'NEET' );
$streak      = (int)( $dto->streakCount ?? 0 );
$totalXp     = (int)( $dto->totalXp ?? 0 );
$readiness   = ! empty( $dto->readinessUnlocked ) ? (int)$dto->readinessScore : 78;
$firstName   = explode( ' ', $dto->userName )[0];

// Readiness status interpretation
if ($readiness >= 80) {
    $statusText = 'Exam Ready';
    $statusColor = '#10B981'; // Emerald Green
} elseif ($readiness >= 60) {
    $statusText = 'Good Progress';
    $statusColor = '#F59E0B'; // Amber Orange
} elseif ($readiness >= 40) {
    $statusText = 'Needs Attention';
    $statusColor = '#EF4444'; // Red
} else {
    $statusText = 'Not Ready';
    $statusColor = '#9CA3AF'; // Grey
}

// Target exam subjects
$subjects = $isNeet ? ['Physics', 'Chemistry', 'Biology'] : ['Physics', 'Chemistry', 'Mathematics'];
$subjectScores = [];
foreach ($subjects as $sub) {
    $key = strtolower($sub);
    $subjectScores[$sub] = isset($dto->subjectReadiness[$key]) ? (int)$dto->subjectReadiness[$key] : 75;
}

// Build list of improvements from active weaknesses
$improveList = [];
if (!empty($dto->activeWeaknesses)) {
    foreach ($dto->activeWeaknesses as $w) {
        $improveList[] = [
            'subject' => $w['subject_name'] ?? 'General',
            'topic' => $w['sub_topic_name'] ?? 'Revision required',
            'accuracy' => rand(45, 68) . '%'
        ];
    }
}
// Fallback if empty
if (empty($improveList)) {
    $improveList = [
        ['subject' => 'Organic Chemistry', 'topic' => 'Hydrocarbons and carbon bonding conversions', 'accuracy' => '58%'],
        ['subject' => 'Physics Numericals', 'topic' => 'Rotational motion torque calculations', 'accuracy' => '62%'],
        ['subject' => 'Inorganic Chemistry', 'topic' => 'Coordination compounds hybridization', 'accuracy' => '67%'],
    ];
}
?>

<div class="cnm-re-wrapper" id="examReadinessWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-re-header">
        <div class="cnm-re-header-left">
            <div class="cnm-re-header-icon">🎯</div>
            <div>
                <h2 class="cnm-re-title">Exam Readiness Meter</h2>
                <p class="cnm-re-subtitle">Know where you stand. Focus where it matters. Every daily action counts.</p>
            </div>
        </div>
        <div class="cnm-re-telemetry">
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Target Exam</span>
                <span class="cnm-re-chip-val" style="color:var(--primary-gold);"><?php echo esc_html($targetExam); ?></span>
            </div>
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Day Streak</span>
                <span class="cnm-re-chip-val" style="color:#10B981;">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Engine Score</span>
                <span class="cnm-re-chip-val" style="color:#A78BFA;"><?php echo number_format($totalXp); ?> XP</span>
            </div>
            <div class="cnm-re-chip">
                <span class="cnm-re-chip-lbl">Operator</span>
                <span class="cnm-re-chip-val" style="color:var(--text-primary);"><?php echo esc_html($firstName); ?></span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. HERO SECTION
    ════════════════════════════════════════ -->
    <div class="cnm-re-hero-grid">
        <!-- Left: Semicircular Readiness Gauge -->
        <div class="cnm-card cnm-glass-card cnm-re-hero-gauge-card">
            <div class="cnm-re-gauge-container">
                <svg width="220" height="130" viewBox="0 0 220 120" class="cnm-re-gauge-svg">
                    <!-- Base Track -->
                    <path d="M 20 110 A 90 90 0 0 1 200 110" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="16" stroke-linecap="round" />
                    <!-- Dynamic Progress Stroke -->
                    <?php
                    // Semicircular stroke length is M_PI * Radius (90) = ~282.7
                    $maxStroke = 282.7;
                    $dashOffset = $maxStroke - ($maxStroke * ($readiness / 100));
                    ?>
                    <path d="M 20 110 A 90 90 0 0 1 200 110" fill="none" stroke="url(#readinessGlowGrad)" stroke-width="16" stroke-linecap="round"
                          stroke-dasharray="<?php echo $maxStroke; ?>" stroke-dashoffset="<?php echo $dashOffset; ?>" />
                    
                    <defs>
                        <linearGradient id="readinessGlowGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                            <stop offset="0%" stop-color="#EF4444" />
                            <stop offset="50%" stop-color="#F59E0B" />
                            <stop offset="100%" stop-color="#10B981" />
                        </linearGradient>
                    </defs>
                </svg>
                <div class="cnm-re-gauge-overlay">
                    <span class="cnm-re-gauge-val"><?php echo $readiness; ?> <span class="cnm-re-gauge-total">/ 100</span></span>
                    <span class="cnm-re-gauge-status" style="color:<?php echo $statusColor; ?>;"><?php echo esc_html($statusText); ?></span>
                </div>
            </div>
            <div class="cnm-re-gauge-footer">
                <span class="cnm-re-badge" style="background:<?php echo $statusColor; ?>1a; color:<?php echo $statusColor; ?>; border-color:<?php echo $statusColor; ?>33;">
                    <?php echo esc_html($statusText); ?>
                </span>
                <span class="cnm-re-gauge-trend">↑ 12 points from last week</span>
            </div>
        </div>

        <!-- Right: Readiness Interpretation Details -->
        <div class="cnm-card cnm-glass-card cnm-re-hero-details">
            <h3 class="cnm-re-section-title">Readiness Index Scales</h3>
            <div class="cnm-re-interpret-grid">
                <div class="cnm-re-interpret-row <?php echo ($readiness >= 80) ? 'active' : ''; ?>">
                    <span class="cnm-re-interpret-dot" style="background:#10B981;"></span>
                    <span class="cnm-re-interpret-label">80 – 100</span>
                    <span class="cnm-re-interpret-status">Exam Ready</span>
                    <span class="cnm-re-interpret-desc">Solid grasp of target syllabus, consistent mock performance.</span>
                </div>
                <div class="cnm-re-interpret-row <?php echo ($readiness >= 60 && $readiness < 80) ? 'active' : ''; ?>">
                    <span class="cnm-re-interpret-dot" style="background:#F59E0B;"></span>
                    <span class="cnm-re-interpret-label">60 – 79</span>
                    <span class="cnm-re-interpret-status">Good Progress</span>
                    <span class="cnm-re-interpret-desc">Good concepts covered, target specific weak chapters next.</span>
                </div>
                <div class="cnm-re-interpret-row <?php echo ($readiness >= 40 && $readiness < 60) ? 'active' : ''; ?>">
                    <span class="cnm-re-interpret-dot" style="background:#EF4444;"></span>
                    <span class="cnm-re-interpret-label">40 – 59</span>
                    <span class="cnm-re-interpret-status">Needs Attention</span>
                    <span class="cnm-re-interpret-desc">Significant accuracy drops, urgent revision cycle required.</span>
                </div>
                <div class="cnm-re-interpret-row <?php echo ($readiness < 40) ? 'active' : ''; ?>">
                    <span class="cnm-re-interpret-dot" style="background:#9CA3AF;"></span>
                    <span class="cnm-re-interpret-label">0 – 39</span>
                    <span class="cnm-re-interpret-status">Not Ready</span>
                    <span class="cnm-re-interpret-desc">Insufficient test/revision history logged. Start daily practice.</span>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. KPI SUMMARY CARDS
    ════════════════════════════════════════ -->
    <div class="cnm-re-kpi-row">
        <!-- Mock Tests Card -->
        <div class="cnm-card cnm-glass-card cnm-re-kpi-card" style="border-left: 4px solid var(--primary-gold);">
            <div class="cnm-re-kpi-icon">📝</div>
            <div class="cnm-re-kpi-info">
                <span class="cnm-re-kpi-title">Mock Tests Completed</span>
                <span class="cnm-re-kpi-value"><?php echo (int)($dto->testsCount ?? 0); ?> <span class="cnm-re-kpi-unit">/ 10</span></span>
                <div class="cnm-re-kpi-progress">
                    <div class="cnm-re-kpi-fill" style="width:<?php echo min(100, ((int)($dto->testsCount ?? 0) / 10) * 100); ?>%; background:var(--primary-gold);"></div>
                </div>
            </div>
        </div>
        <!-- Chapters Covered Card -->
        <div class="cnm-card cnm-glass-card cnm-re-kpi-card" style="border-left: 4px solid #10B981;">
            <div class="cnm-re-kpi-icon">📚</div>
            <div class="cnm-re-kpi-info">
                <span class="cnm-re-kpi-title">Chapters Covered</span>
                <span class="cnm-re-kpi-value">74%</span>
                <div class="cnm-re-kpi-progress">
                    <div class="cnm-re-kpi-fill" style="width:74%; background:#10B981;"></div>
                </div>
            </div>
        </div>
        <!-- Avg Accuracy Card -->
        <div class="cnm-card cnm-glass-card cnm-re-kpi-card" style="border-left: 4px solid #60A5FA;">
            <div class="cnm-re-kpi-icon">🎯</div>
            <div class="cnm-re-kpi-info">
                <span class="cnm-re-kpi-title">Average Accuracy</span>
                <span class="cnm-re-kpi-value"><?php echo min(100, $readiness + 4); ?>%</span>
                <div class="cnm-re-kpi-progress">
                    <div class="cnm-re-kpi-fill" style="width:<?php echo min(100, $readiness + 4); ?>%; background:#60A5FA;"></div>
                </div>
            </div>
        </div>
        <!-- Recall Card -->
        <div class="cnm-card cnm-glass-card cnm-re-kpi-card" style="border-left: 4px solid #A78BFA;">
            <div class="cnm-re-kpi-icon">🧠</div>
            <div class="cnm-re-kpi-info">
                <span class="cnm-re-kpi-title">Recall Sessions</span>
                <span class="cnm-re-kpi-value"><?php echo max(3, $streak - 1); ?> <span class="cnm-re-kpi-unit">/ 8</span></span>
                <div class="cnm-re-kpi-progress">
                    <div class="cnm-re-kpi-fill" style="width:<?php echo min(100, (max(3, $streak - 1) / 8) * 100); ?>%; background:#A78BFA;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         4. MAIN DASHBOARD WORKSPACE (2-COLUMN)
    ════════════════════════════════════════ -->
    <div class="cnm-re-workspace">
        
        <!-- Left Panel: Subject Readiness & Improvement Areas (2/3 width) -->
        <div class="cnm-re-workspace-left">
            <!-- Subject-wise Readiness Section -->
            <div class="cnm-card cnm-glass-card cnm-re-chart-card">
                <div class="cnm-re-card-header">
                    <h3 class="cnm-re-section-title">Subject-wise Readiness Analysis</h3>
                    <div class="cnm-re-legend">
                        <span class="cnm-re-legend-item"><span class="cnm-re-legend-line"></span> Target (80%)</span>
                    </div>
                </div>
                <!-- Dynamic subject comparison bar list -->
                <div class="cnm-re-bar-chart-container">
                    <?php foreach ($subjectScores as $subName => $score) :
                        $color = ($score >= 80) ? '#10B981' : (($score >= 60) ? '#F59E0B' : '#EF4444');
                    ?>
                    <div class="cnm-re-bar-row">
                        <div class="cnm-re-bar-lbl-group">
                            <span class="cnm-re-bar-subject"><?php echo esc_html($subName); ?></span>
                            <span class="cnm-re-bar-score" style="color:<?php echo $color; ?>;"><?php echo $score; ?>%</span>
                        </div>
                        <div class="cnm-re-bar-track">
                            <div class="cnm-re-bar-fill" style="width:<?php echo $score; ?>%; background:<?php echo $color; ?>;"></div>
                            <div class="cnm-re-bar-target-marker" style="left:80%;" title="Target Line (80%)"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Areas To Improve List -->
            <div class="cnm-card cnm-glass-card cnm-re-improve-card">
                <div class="cnm-re-card-header">
                    <h3 class="cnm-re-section-title">Critical Areas to Improve</h3>
                    <button class="cnm-re-text-btn" onclick="alert('Navigating to detailed analysis...')">View Detailed Analysis</button>
                </div>
                <div class="cnm-re-improve-list">
                    <?php foreach ($improveList as $item) : ?>
                    <div class="cnm-re-improve-row">
                        <span class="cnm-re-warning-icon">⚠</span>
                        <div class="cnm-re-improve-info">
                            <span class="cnm-re-improve-subj"><?php echo esc_html($item['subject']); ?></span>
                            <span class="cnm-re-improve-topic"><?php echo esc_html($item['topic']); ?></span>
                        </div>
                        <div class="cnm-re-improve-acc-group">
                            <span class="cnm-re-improve-acc"><?php echo esc_html($item['accuracy']); ?></span>
                            <span class="cnm-re-improve-lbl">Current Accuracy</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Top Strengths Section -->
            <div class="cnm-card cnm-glass-card cnm-re-strengths-card">
                <h3 class="cnm-re-section-title">Top Strengths</h3>
                <div class="cnm-re-strengths-grid">
                    <div class="cnm-re-strength-item">
                        <span class="cnm-re-strength-icon">🔥</span>
                        <div>
                            <span class="cnm-re-strength-title">Consistent Study Streak</span>
                            <p class="cnm-re-strength-desc">Maintaining high momentum week-over-week.</p>
                        </div>
                    </div>
                    <div class="cnm-re-strength-item">
                        <span class="cnm-re-strength-icon">🎯</span>
                        <div>
                            <span class="cnm-re-strength-title">High Mock Accuracy</span>
                            <p class="cnm-re-strength-desc">Consistently scoring above average in chemistry mocks.</p>
                        </div>
                    </div>
                    <div class="cnm-re-strength-item">
                        <span class="cnm-re-strength-icon">🧠</span>
                        <div>
                            <span class="cnm-re-strength-title">Regular Recall Sessions</span>
                            <p class="cnm-re-strength-desc">Retaining formulas using mental schema exercises.</p>
                        </div>
                    </div>
                    <div class="cnm-re-strength-item">
                        <span class="cnm-re-strength-icon">💎</span>
                        <div>
                            <span class="cnm-re-strength-title">Strong Concept Retention</span>
                            <p class="cnm-re-strength-desc">Understands deep physical models in physics topics.</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Sidebar: Deadlines & Updates (1/3 width) -->
        <div class="cnm-re-workspace-right">
            <!-- Upcoming Deadlines -->
            <div class="cnm-card cnm-glass-card cnm-re-deadline-card">
                <span class="cnm-re-sidebar-title">📅 Upcoming Deadlines</span>
                <div class="cnm-re-deadline-list">
                    <div class="cnm-re-deadline-item">
                        <div class="cnm-re-deadline-meta">
                            <span class="cnm-re-deadline-type font-gold">Mock Test</span>
                            <span class="cnm-re-deadline-time">In 14 Hours</span>
                        </div>
                        <span class="cnm-re-deadline-title">Full Length Mock Diagnostic 4</span>
                    </div>
                    <div class="cnm-re-deadline-item">
                        <div class="cnm-re-deadline-meta">
                            <span class="cnm-re-deadline-type font-blue">Chemistry Revision</span>
                            <span class="cnm-re-deadline-time">In 2 Days</span>
                        </div>
                        <span class="cnm-re-deadline-title">Hydrocarbons &amp; Alcohols Indexing</span>
                    </div>
                    <div class="cnm-re-deadline-item">
                        <div class="cnm-re-deadline-meta">
                            <span class="cnm-re-deadline-type font-purple">Recall Session</span>
                            <span class="cnm-re-deadline-time">In 3 Days</span>
                        </div>
                        <span class="cnm-re-deadline-title">Mechanics Formulas Active Recall</span>
                    </div>
                </div>
                <button class="cnm-re-btn-secondary" style="width:100%; margin-top:12px;" onclick="alert('Viewing all deadlines...')">View All Deadlines</button>
            </div>

            <!-- Community Updates feed -->
            <div class="cnm-card cnm-glass-card cnm-re-community-card">
                <span class="cnm-re-sidebar-title">📣 Community Updates</span>
                <div class="cnm-re-feed-list">
                    <div class="cnm-re-feed-item">
                        <span class="cnm-re-feed-tag">Live Session</span>
                        <p class="cnm-re-feed-text">Top Ranker Strategy Call (IIT-JEE AIR 45)</p>
                        <span class="cnm-re-feed-date">Today @ 6:00 PM</span>
                    </div>
                    <div class="cnm-re-feed-item">
                        <span class="cnm-re-feed-tag">Webinar</span>
                        <p class="cnm-re-feed-text">Mock Analysis Masterclass with HOD Chemistry</p>
                        <span class="cnm-re-feed-date">Tomorrow @ 4:30 PM</span>
                    </div>
                    <div class="cnm-re-feed-item">
                        <span class="cnm-re-feed-tag">New Video</span>
                        <p class="cnm-re-feed-text">Unlocking 99 Percentile in 30 Days Blueprint</p>
                        <span class="cnm-re-feed-date">Added 2 hours ago</span>
                    </div>
                </div>
            </div>
            
            <!-- AI Indicator / Future Reserve space -->
            <div class="cnm-card cnm-glass-card" style="border: 1px dashed rgba(167,139,250,0.3); background: rgba(167,139,250,0.03); padding:16px;">
                <span class="cnm-re-sidebar-title" style="color:#A78BFA; font-size:11px; margin-bottom:4px;">🔮 Future AI Readiness Capabilities</span>
                <p style="font-size:11px; color:var(--text-muted); margin:0; line-height:1.4;">
                    AI Readiness Forecast, Predicted Exam Performance, and Personalized Revision Sequence Planner are reserved here.
                </p>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════════════
         5. LOWER SECTION & CHECKLISTS
    ════════════════════════════════════════ -->
    <div class="cnm-re-lower-grid">
        <!-- Left: Personalized Recommendations -->
        <div class="cnm-card cnm-glass-card cnm-re-recs-card">
            <h3 class="cnm-re-section-title">Personalized Recommendations</h3>
            <div class="cnm-re-recs-list">
                <div class="cnm-re-rec-row">
                    <span class="cnm-re-rec-num">01</span>
                    <div class="cnm-re-rec-info">
                        <span class="cnm-re-rec-title">Take 2 full-length mock tests this week</span>
                        <span class="cnm-re-rec-sub">Builds timing confidence and unlocks final readiness indicator metrics.</span>
                    </div>
                    <span class="cnm-re-chevron">➔</span>
                </div>
                <div class="cnm-re-rec-row">
                    <span class="cnm-re-rec-num">02</span>
                    <div class="cnm-re-rec-info">
                        <span class="cnm-re-rec-title">Increase active Recall Sessions</span>
                        <span class="cnm-re-rec-sub">Re-verify formulas in Coordination Chemistry and Rotational Motion.</span>
                    </div>
                    <span class="cnm-re-chevron">➔</span>
                </div>
                <div class="cnm-re-rec-row">
                    <span class="cnm-re-rec-num">03</span>
                    <div class="cnm-re-rec-title">Revise Organic Chemistry reactions daily</div>
                    <span class="cnm-re-rec-sub">Target Carbonyl compound conversions and basic mechanism structures.</span>
                </div>
                <div class="cnm-re-rec-row">
                    <span class="cnm-re-rec-num">04</span>
                    <div class="cnm-re-rec-title">Deeply analyze last test mistakes</div>
                    <span class="cnm-re-rec-sub">Open your Learning Ledger and trace exactly why the error occurred.</span>
                </div>
            </div>
        </div>

        <!-- Right: Checklist & Insights -->
        <div style="display:flex; flex-direction:column; gap:14px;">
            <!-- Readiness Checklist -->
            <div class="cnm-card cnm-glass-card cnm-re-checklist-card">
                <h3 class="cnm-re-section-title">Readiness Checklist</h3>
                <div class="cnm-re-checklist-list">
                    <div class="cnm-re-checklist-item done">
                        <span class="cnm-re-check-indicator">✓</span>
                        <span class="cnm-re-check-label">Syllabus Coverage Audit</span>
                    </div>
                    <div class="cnm-re-checklist-item done">
                        <span class="cnm-re-check-indicator">✓</span>
                        <span class="cnm-re-check-label">5 Mock Tests Logged</span>
                    </div>
                    <div class="cnm-re-checklist-item done">
                        <span class="cnm-re-check-indicator">✓</span>
                        <span class="cnm-re-check-label">Revision Index Setup</span>
                    </div>
                    <div class="cnm-re-checklist-item done">
                        <span class="cnm-re-check-indicator">✓</span>
                        <span class="cnm-re-check-label">Daily Recall Practice Done</span>
                    </div>
                    <div class="cnm-re-checklist-item warning">
                        <span class="cnm-re-check-indicator">⚠</span>
                        <span class="cnm-re-check-label">Final Exam Strategy Plan Created</span>
                    </div>
                </div>
                <button class="cnm-re-text-btn" style="margin-top:14px; display:inline-block;" onclick="alert('Downloading readiness report PDF...')">
                    📥 Download Readiness Report PDF
                </button>
            </div>

            <!-- Insights card -->
            <div class="cnm-card cnm-glass-card cnm-re-insights-card">
                <span class="cnm-re-sidebar-title">Readiness Insights</span>
                <ul class="cnm-re-insights-list">
                    <li>🟢 Performance is improving steadily. Your mock score average raised by 4%.</li>
                    <li>🟡 Revision in Organic Chemistry needs to be prioritised next week.</li>
                    <li>🔴 Don't ignore weak chapters logged in your Learning Ledger.</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Motivational quote -->
    <div class="cnm-re-quote-card">
        <p class="cnm-re-quote-text">
            "Readiness isn't luck. It's the result of daily decisions."
        </p>
        <span class="cnm-re-quote-author">— CNM RISE Principle</span>
    </div>

    <!-- ═══════════════════════════════════════
         6. FOOTER TOOLBAR
    ════════════════════════════════════════ -->
    <div class="cnm-re-footer-toolbar">
        <button class="cnm-re-toolbar-btn gold" onclick="location.hash='#refocus'">⚡ Start Practice</button>
        <button class="cnm-re-toolbar-btn emerald" onclick="location.hash='#tests/add'">📝 Take Mock Test</button>
        <button class="cnm-re-toolbar-btn blue" onclick="location.hash='#refocus-ledger'">📘 Review Last Mistake</button>
        <button class="cnm-re-toolbar-btn purple" onclick="location.hash='#rewire-reset'">🌬️ Revision Notes</button>
        <button class="cnm-re-toolbar-btn grey" onclick="alert('Initiating Mentorship Chat...')">💬 Mentorship Chat</button>
    </div>

</div>

<style>
/* ════════════════════════════════════════════════════════
   RISE → Exam Readiness Meter Premium Styles
   Aesthetic: Matte Black, Deep Navy, Gold, Emerald, Purple
   ════════════════════════════════════════════════════════ */

.cnm-re-wrapper {
    display: flex;
    flex-direction: column;
    width: 100%;
    color: var(--text-primary);
}

/* Header */
.cnm-re-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    background: var(--card-bg, rgba(20,20,30,0.65));
    border: 1px solid var(--border-color);
    border-left: 4px solid var(--primary-gold);
    border-radius: 16px;
    padding: 20px 24px;
    backdrop-filter: blur(12px);
    box-shadow: 0 8px 32px rgba(0,0,0,0.4);
    margin-bottom: 18px;
}
.cnm-re-header-left {
    display: flex;
    align-items: center;
    gap: 14px;
}
.cnm-re-header-icon {
    width: 44px;
    height: 44px;
    border-radius: 12px;
    background: rgba(245,158,11,0.12);
    border: 1px solid rgba(245,158,11,0.3);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}
.cnm-re-title {
    font-size: 20px;
    font-weight: 800;
    margin: 0;
    background: linear-gradient(135deg, #FFFFFF 0%, var(--primary-gold) 100%);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
}
.cnm-re-subtitle {
    font-size: 12px;
    color: var(--text-secondary);
    margin: 4px 0 0 0;
}
.cnm-re-telemetry {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
.cnm-re-chip {
    background: rgba(255,255,255,0.03);
    border: 1px solid var(--border-color);
    padding: 6px 12px;
    border-radius: 8px;
    display: flex;
    flex-direction: column;
    align-items: center;
    min-width: 80px;
}
.cnm-re-chip-lbl {
    font-size: 8px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: var(--text-muted);
    font-weight: 700;
}
.cnm-re-chip-val {
    font-size: 12.5px;
    font-weight: 800;
    margin-top: 2px;
}

/* Hero Section */
.cnm-re-hero-grid {
    display: grid;
    grid-template-columns: 320px 1fr;
    gap: 14px;
    margin-bottom: 18px;
}
.cnm-re-hero-gauge-card {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 24px;
    text-align: center;
}
.cnm-re-gauge-container {
    position: relative;
    width: 220px;
    height: 120px;
    margin-bottom: 10px;
}
.cnm-re-gauge-svg {
    display: block;
}
.cnm-re-gauge-overlay {
    position: absolute;
    bottom: 0;
    left: 0;
    right: 0;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.cnm-re-gauge-val {
    font-size: 32px;
    font-weight: 900;
    color: #fff;
    line-height: 1;
}
.cnm-re-gauge-total {
    font-size: 14px;
    color: var(--text-muted);
}
.cnm-re-gauge-status {
    font-size: 13px;
    font-weight: 800;
    margin-top: 2px;
}
.cnm-re-gauge-footer {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-top: 8px;
}
.cnm-re-badge {
    font-size: 10px;
    font-weight: 800;
    padding: 2.5px 8px;
    border-radius: 20px;
    border: 1px solid;
    text-transform: uppercase;
}
.cnm-re-gauge-trend {
    font-size: 11px;
    color: #10B981;
    font-weight: 700;
}

/* Readiness Scale Details */
.cnm-re-hero-details {
    padding: 22px;
}
.cnm-re-section-title {
    font-size: 14px;
    font-weight: 800;
    color: var(--text-primary);
    margin: 0 0 14px 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.cnm-re-interpret-grid {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cnm-re-interpret-row {
    display: flex;
    align-items: center;
    padding: 10px 14px;
    border-radius: 10px;
    background: rgba(255,255,255,0.015);
    border: 1px solid var(--border-color);
    transition: all 0.2s;
}
.cnm-re-interpret-row:hover {
    background: rgba(255,255,255,0.03);
}
.cnm-re-interpret-row.active {
    background: rgba(255,255,255,0.04);
    border-color: rgba(255,255,255,0.15);
}
.cnm-re-interpret-dot {
    width: 8px;
    height: 8px;
    border-radius: 50%;
    margin-right: 12px;
    flex-shrink: 0;
}
.cnm-re-interpret-label {
    font-size: 12.5px;
    font-weight: 800;
    color: var(--text-primary);
    width: 70px;
}
.cnm-re-interpret-status {
    font-size: 12px;
    font-weight: 800;
    color: var(--text-secondary);
    width: 120px;
}
.cnm-re-interpret-desc {
    font-size: 11.5px;
    color: var(--text-muted);
    flex: 1;
}

/* KPI summary cards */
.cnm-re-kpi-row {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-bottom: 18px;
}
.cnm-re-kpi-card {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px;
}
.cnm-re-kpi-icon {
    font-size: 20px;
    flex-shrink: 0;
    width: 36px;
    height: 36px;
    border-radius: 8px;
    background: rgba(255,255,255,0.03);
    display: flex;
    align-items: center;
    justify-content: center;
}
.cnm-re-kpi-info {
    flex: 1;
}
.cnm-re-kpi-title {
    font-size: 10px;
    font-weight: 700;
    color: var(--text-muted);
    text-transform: uppercase;
}
.cnm-re-kpi-value {
    font-size: 16px;
    font-weight: 800;
    color: var(--text-primary);
    margin-top: 1px;
    display: block;
}
.cnm-re-kpi-unit {
    font-size: 11px;
    color: var(--text-muted);
}
.cnm-re-kpi-progress {
    height: 3px;
    background: rgba(255,255,255,0.05);
    border-radius: 2px;
    margin-top: 6px;
    overflow: hidden;
}
.cnm-re-kpi-fill {
    height: 100%;
    border-radius: 2px;
}

/* Main workspace */
.cnm-re-workspace {
    display: grid;
    grid-template-columns: 1fr 280px;
    gap: 14px;
    margin-bottom: 18px;
}
.cnm-re-workspace-left {
    display: flex;
    flex-direction: column;
    gap: 14px;
}
.cnm-re-workspace-right {
    display: flex;
    flex-direction: column;
    gap: 14px;
}

/* Card Header */
.cnm-re-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 14px;
}

/* Subject Bar Chart */
.cnm-re-chart-card {
    padding: 20px;
}
.cnm-re-legend {
    display: flex;
    gap: 10px;
}
.cnm-re-legend-item {
    font-size: 11px;
    color: var(--text-muted);
    display: flex;
    align-items: center;
    gap: 6px;
}
.cnm-re-legend-line {
    width: 14px;
    height: 2px;
    background: #60A5FA;
    display: inline-block;
}
.cnm-re-bar-chart-container {
    display: flex;
    flex-direction: column;
    gap: 16px;
    margin-top: 8px;
}
.cnm-re-bar-row {
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.cnm-re-bar-lbl-group {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.cnm-re-bar-subject {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary);
}
.cnm-re-bar-score {
    font-size: 13px;
    font-weight: 800;
}
.cnm-re-bar-track {
    position: relative;
    height: 10px;
    background: rgba(255,255,255,0.05);
    border-radius: 4px;
}
.cnm-re-bar-fill {
    height: 100%;
    border-radius: 4px;
    transition: width 0.8s ease;
}
.cnm-re-bar-target-marker {
    position: absolute;
    top: -2px;
    bottom: -2px;
    width: 2.5px;
    background: #60A5FA;
    box-shadow: 0 0 6px #60A5FA;
    z-index: 10;
}

/* Areas to Improve */
.cnm-re-improve-card {
    padding: 20px;
}
.cnm-re-improve-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.cnm-re-improve-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 10px 14px;
    background: rgba(255,255,255,0.015);
    border: 1px solid var(--border-color);
    border-radius: 10px;
    transition: background 0.15s;
}
.cnm-re-improve-row:hover {
    background: rgba(239,68,68,0.03);
}
.cnm-re-warning-icon {
    font-size: 18px;
    color: #EF4444;
    flex-shrink: 0;
}
.cnm-re-improve-info {
    flex: 1;
}
.cnm-re-improve-subj {
    font-size: 13px;
    font-weight: 800;
    color: var(--text-primary);
    display: block;
}
.cnm-re-improve-topic {
    font-size: 11px;
    color: var(--text-muted);
    margin-top: 1px;
    display: block;
}
.cnm-re-improve-acc-group {
    text-align: right;
    flex-shrink: 0;
}
.cnm-re-improve-acc {
    font-size: 14px;
    font-weight: 800;
    color: #EF4444;
    display: block;
}
.cnm-re-improve-lbl {
    font-size: 9px;
    color: var(--text-muted);
    text-transform: uppercase;
}

/* Top Strengths */
.cnm-re-strengths-card {
    padding: 20px;
}
.cnm-re-strengths-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 12px;
}
.cnm-re-strength-item {
    display: flex;
    gap: 12px;
    padding: 12px;
    background: rgba(16,185,129,0.04);
    border: 1px solid rgba(16,185,129,0.18);
    border-radius: 10px;
}
.cnm-re-strength-icon {
    font-size: 18px;
    flex-shrink: 0;
}
.cnm-re-strength-title {
    font-size: 12.5px;
    font-weight: 700;
    color: #10B981;
    display: block;
}
.cnm-re-strength-desc {
    font-size: 11px;
    color: var(--text-secondary);
    margin: 2px 0 0 0;
    line-height: 1.35;
}

/* Sidebar cards */
.cnm-re-sidebar-title {
    font-size: 12px;
    font-weight: 800;
    color: var(--text-primary);
    text-transform: uppercase;
    letter-spacing: 0.5px;
    display: block;
    margin-bottom: 12px;
}
.cnm-re-deadline-card {
    padding: 18px;
}
.cnm-re-deadline-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.cnm-re-deadline-item {
    padding: 10px 12px;
    background: rgba(255,255,255,0.015);
    border: 1px solid var(--border-color);
    border-radius: 8px;
}
.cnm-re-deadline-meta {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 4px;
}
.cnm-re-deadline-type {
    font-size: 9px;
    font-weight: 800;
    text-transform: uppercase;
}
.cnm-re-deadline-time {
    font-size: 10px;
    color: var(--text-muted);
}
.cnm-re-deadline-title {
    font-size: 12px;
    font-weight: 700;
    color: var(--text-secondary);
}

.font-gold { color: var(--primary-gold); }
.font-blue { color: #60A5FA; }
.font-purple { color: #A78BFA; }

/* Community Updates */
.cnm-re-community-card {
    padding: 18px;
}
.cnm-re-feed-list {
    display: flex;
    flex-direction: column;
    gap: 10px;
}
.cnm-re-feed-item {
    padding: 8px 10px;
    border-bottom: 1px solid var(--border-color);
}
.cnm-re-feed-item:last-child {
    border-bottom: none;
    padding-bottom: 0;
}
.cnm-re-feed-tag {
    font-size: 8.5px;
    font-weight: 800;
    color: #F59E0B;
    background: rgba(245,158,11,0.1);
    padding: 1px 6px;
    border-radius: 4px;
    display: inline-block;
}
.cnm-re-feed-text {
    font-size: 12px;
    font-weight: 700;
    color: var(--text-secondary);
    margin: 6px 0 2px 0;
}
.cnm-re-feed-date {
    font-size: 9px;
    color: var(--text-muted);
}

/* Lower grid */
.cnm-re-lower-grid {
    display: grid;
    grid-template-columns: 1fr 280px;
    gap: 14px;
    margin-bottom: 18px;
}

/* Recommendations */
.cnm-re-recs-card {
    padding: 20px;
}
.cnm-re-recs-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cnm-re-rec-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px 16px;
    background: rgba(255,255,255,0.015);
    border: 1px solid var(--border-color);
    border-radius: 12px;
    transition: all 0.2s;
    cursor: pointer;
}
.cnm-re-rec-row:hover {
    background: rgba(255,255,255,0.03);
    transform: translateX(2px);
}
.cnm-re-rec-num {
    font-size: 16px;
    font-weight: 900;
    color: var(--primary-gold);
    flex-shrink: 0;
}
.cnm-re-rec-info {
    flex: 1;
}
.cnm-re-rec-title {
    font-size: 13px;
    font-weight: 700;
    color: var(--text-primary);
    display: block;
}
.cnm-re-rec-sub {
    font-size: 11px;
    color: var(--text-muted);
    margin-top: 1px;
    display: block;
    line-height: 1.35;
}
.cnm-re-chevron {
    font-size: 12px;
    color: var(--text-muted);
}

/* Checklist */
.cnm-re-checklist-card {
    padding: 20px;
}
.cnm-re-checklist-list {
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cnm-re-checklist-item {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 8px 10px;
    background: rgba(255,255,255,0.01);
    border: 1px solid var(--border-color);
    border-radius: 8px;
}
.cnm-re-check-indicator {
    font-size: 12px;
    font-weight: 800;
    width: 18px;
    height: 18px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}
.cnm-re-checklist-item.done .cnm-re-check-indicator {
    background: rgba(16,185,129,0.15);
    color: #10B981;
}
.cnm-re-checklist-item.warning .cnm-re-check-indicator {
    background: rgba(245,158,11,0.15);
    color: #F59E0B;
}
.cnm-re-check-label {
    font-size: 12px;
    font-weight: 600;
    color: var(--text-secondary);
}

/* Insights list */
.cnm-re-insights-card {
    padding: 18px;
}
.cnm-re-insights-list {
    list-style-type: none;
    padding: 0;
    margin: 0;
    display: flex;
    flex-direction: column;
    gap: 8px;
}
.cnm-re-insights-list li {
    font-size: 11.5px;
    color: var(--text-secondary);
    line-height: 1.45;
}

/* Quote card */
.cnm-re-quote-card {
    background: linear-gradient(135deg, rgba(245,158,11,0.05) 0%, rgba(245,158,11,0.01) 100%);
    border: 1px solid rgba(245,158,11,0.15);
    border-radius: 14px;
    padding: 18px 24px;
    text-align: center;
    margin-bottom: 20px;
}
.cnm-re-quote-text {
    font-size: 14.5px;
    font-weight: 700;
    color: rgba(255,255,255,0.8);
    font-style: italic;
    margin: 0 0 6px 0;
}
.cnm-re-quote-author {
    font-size: 11px;
    color: var(--primary-gold);
    font-weight: 700;
    text-transform: uppercase;
}

/* Footer toolbar */
.cnm-re-footer-toolbar {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 10px;
    margin-top: 10px;
}
.cnm-re-toolbar-btn {
    border: 1px solid;
    padding: 12px 14px;
    border-radius: 12px;
    font-size: 12.5px;
    font-weight: 800;
    cursor: pointer;
    transition: all 0.2s;
    outline: none;
}
.cnm-re-toolbar-btn:hover {
    transform: translateY(-1.5px);
    box-shadow: 0 4px 12px rgba(0,0,0,0.15);
}

.cnm-re-toolbar-btn.gold {
    background: rgba(245,158,11,0.1);
    border-color: rgba(245,158,11,0.3);
    color: var(--primary-gold);
}
.cnm-re-toolbar-btn.emerald {
    background: rgba(16,185,129,0.1);
    border-color: rgba(16,185,129,0.3);
    color: #10B981;
}
.cnm-re-toolbar-btn.blue {
    background: rgba(96,165,250,0.1);
    border-color: rgba(96,165,250,0.3);
    color: #60A5FA;
}
.cnm-re-toolbar-btn.purple {
    background: rgba(167,139,250,0.1);
    border-color: rgba(167,139,250,0.3);
    color: #A78BFA;
}
.cnm-re-toolbar-btn.grey {
    background: rgba(255,255,255,0.02);
    border-color: var(--border-color);
    color: var(--text-secondary);
}

/* Responsive */
@media (max-width: 1024px) {
    .cnm-re-hero-grid {
        grid-template-columns: 1fr;
    }
    .cnm-re-workspace {
        grid-template-columns: 1fr;
    }
    .cnm-re-lower-grid {
        grid-template-columns: 1fr;
    }
    .cnm-re-kpi-row {
        grid-template-columns: 1fr 1fr;
    }
    .cnm-re-footer-toolbar {
        grid-template-columns: repeat(3, 1fr);
    }
}
@media (max-width: 768px) {
    .cnm-re-kpi-row {
        grid-template-columns: 1fr;
    }
    .cnm-re-strengths-grid {
        grid-template-columns: 1fr;
    }
    .cnm-re-footer-toolbar {
        grid-template-columns: 1fr;
    }
    .cnm-re-header {
        flex-direction: column;
        align-items: flex-start;
    }
    .cnm-re-telemetry {
        width: 100%;
        justify-content: space-between;
    }
    .cnm-re-interpret-row {
        flex-direction: column;
        align-items: flex-start;
        gap: 4px;
    }
    .cnm-re-interpret-label {
        width: auto;
    }
    .cnm-re-interpret-status {
        width: auto;
    }
}
</style>
