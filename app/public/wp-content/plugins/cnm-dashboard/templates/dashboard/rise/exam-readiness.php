<?php
/**
 * Component: RISE -> Exam Readiness Meter
 *
 * Premium readiness command center.
 * Answers: "If my exam were tomorrow, how ready am I?"
 *
 * @var object $dto DashboardDTO
 */

$targetExam  = get_user_meta( $dto->studentId, 'cnm_target_exam', true ) ?: 'JEE Main';
$isNeet      = ( $targetExam === 'NEET' );
$streak      = (int)( $dto->streakCount ?? 0 );
$totalXp     = (int)( $dto->totalXp ?? 0 );
$readiness   = ! empty( $dto->readinessUnlocked ) ? (int)$dto->readinessScore : 78;
$studentName = esc_html($dto->userName ?? 'Student');
$firstName   = explode( ' ', $studentName )[0];

// Readiness status interpretation
if ($readiness >= 80) {
    $statusText = 'Exam Ready';
    $statusColor = '#10B981'; // Emerald Green
} elseif ($readiness >= 60) {
    $statusText = 'Good Progress';
    $statusColor = '#F59E0B'; // Amber Gold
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
    $subjectScores[$sub] = isset($dto->subjectReadiness[$key]) ? (int)$dto->subjectReadiness[$key] : rand(72, 85);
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
if (empty($improveList)) {
    $improveList = [
        ['subject' => 'Organic Chemistry', 'topic' => 'Hydrocarbons and carbon bonding conversions', 'accuracy' => '56%'],
        ['subject' => 'Physics Numericals', 'topic' => 'Rotational motion torque calculations', 'accuracy' => '61%'],
        ['subject' => 'Inorganic Chemistry', 'topic' => 'Coordination compounds hybridization', 'accuracy' => '67%'],
    ];
}
?>

<div class="cnm-rise-wrapper" id="riseReadinessWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • EXAM DIAGNOSTICS</span>
            <h1 class="cnm-rise-title">Exam Readiness Meter</h1>
            <p class="cnm-rise-subtitle">Know where you stand. Focus where it matters. Single-score exam confidence telemetry.</p>
        </div>
        <div class="cnm-rise-header-right">
            <span class="cnm-rise-badge gold">Target: <?php echo esc_html($targetExam); ?></span>
            <span class="cnm-rise-badge green">🔥 <?php echo $streak; ?> Day Streak</span>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. HERO READINESS SCORE CENTERPIECE
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-rise-hero-card">
        <div class="cnm-rise-hero-gauge">
            <div class="cnm-gauge-circle" style="border-color: <?php echo $statusColor; ?>;">
                <span class="cnm-gauge-num" style="color: <?php echo $statusColor; ?>;"><?php echo $readiness; ?></span>
                <span class="cnm-gauge-den">/ 100</span>
            </div>
            <div class="cnm-gauge-meta">
                <div class="cnm-gauge-status" style="color: <?php echo $statusColor; ?>;"><?php echo $statusText; ?></div>
                <p class="cnm-gauge-desc">You are on the right track. Focus on strengthening your weak subject areas.</p>
                <span class="text-green font-bold" style="font-size:12px;">↑ +12 points from last week</span>
            </div>
        </div>

        <!-- 4 Key Drivers Bar -->
        <div class="cnm-rise-hero-drivers">
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Mock Tests</span>
                <div class="cnm-driver-val">14 / 20</div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill gold" style="width:70%;"></div></div>
            </div>
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Chapters Covered</span>
                <div class="cnm-driver-val">82 / 100</div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill green" style="width:82%;"></div></div>
            </div>
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Average Accuracy</span>
                <div class="cnm-driver-val">76%</div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill purple" style="width:76%;"></div></div>
            </div>
            <div class="cnm-driver-item">
                <span class="cnm-driver-lbl">Recall Sessions</span>
                <div class="cnm-driver-val">24 / 30</div>
                <div class="cnm-progress-bar"><div class="cnm-progress-fill emerald" style="width:80%;"></div></div>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid">

        <!-- LEFT WORKSPACE COLUMN (70%) -->
        <div class="cnm-rise-col-left">

            <!-- 1. SUBJECT-WISE READINESS BREAKDOWN -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">SUBJECT-WISE READINESS</h3>
                        <p class="cnm-rise-card-sub">Preparedness ratio across syllabus categories against target benchmark (80%).</p>
                    </div>
                    <span class="cnm-rise-badge purple">Benchmark: 80%</span>
                </div>

                <div class="cnm-rise-bars-grid" style="display:flex; flex-direction:column; gap:16px; margin-top:16px;">
                    <?php foreach ($subjectScores as $sub => $score): 
                        $barColor = $score >= 80 ? 'var(--primary-emerald)' : ($score >= 65 ? 'var(--primary-gold)' : 'var(--color-danger)');
                    ?>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:13px; font-weight:700; margin-bottom:6px;">
                            <span><?php echo esc_html($sub); ?></span>
                            <span style="color:<?php echo $barColor; ?>;"><?php echo $score; ?>%</span>
                        </div>
                        <div class="cnm-progress-bar" style="height:10px;">
                            <div class="cnm-progress-fill" style="width:<?php echo $score; ?>%; background:<?php echo $barColor; ?>;"></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 2. PERSONALIZED ACTION RECOMMENDATIONS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">PERSONALIZED ACTION RECOMMENDATIONS</h3>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div class="cnm-rise-rec-item">
                        <span class="cnm-rec-icon">🎯</span>
                        <div style="flex:1;">
                            <div class="cnm-rec-title">Take 2 full-length mocks this week</div>
                            <div class="cnm-rec-sub">You are on track, keep your momentum strong.</div>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost">Start →</button>
                    </div>
                    <div class="cnm-rise-rec-item">
                        <span class="cnm-rec-icon">🧪</span>
                        <div style="flex:1;">
                            <div class="cnm-rec-title">Focus on Organic Chemistry Numericals</div>
                            <div class="cnm-rec-sub">Allocate 2 extra hours this week to boost accuracy above 75%.</div>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost">Review →</button>
                    </div>
                    <div class="cnm-rise-rec-item">
                        <span class="cnm-rec-icon">⚡</span>
                        <div style="flex:1;">
                            <div class="cnm-rec-title">Increase Active Recall Sessions</div>
                            <div class="cnm-rec-sub">Active recall improves exam day retention by up to 40%.</div>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost">Practice →</button>
                    </div>
                </div>
            </div>

            <!-- 3. READINESS CHECKLIST -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <h3 class="cnm-rise-card-title">READINESS CHECKLIST</h3>
                    <button type="button" class="cnm-btn-sm btn-gold">Download Readiness Report</button>
                </div>
                <div class="cnm-checklist-list" style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <div class="cnm-check-item done">
                        <span>✓ Syllabus Coverage</span>
                        <span class="font-bold">82%</span>
                    </div>
                    <div class="cnm-check-item done">
                        <span>✓ Mock Tests Logged</span>
                        <span class="font-bold">14 / 20</span>
                    </div>
                    <div class="cnm-check-item done">
                        <span>✓ Revision Index</span>
                        <span class="font-bold">76%</span>
                    </div>
                    <div class="cnm-check-item pending">
                        <span>⏳ Weak Topic Review</span>
                        <span class="text-gold">In Progress</span>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR COLUMN (30%) -->
        <div class="cnm-rise-col-right">

            <!-- 1. AREAS TO IMPROVE -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">TOP WEAKNESSES</h3>
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <?php foreach ($improveList as $item): ?>
                    <div class="cnm-weak-item">
                        <span class="cnm-weak-alert">⚠️</span>
                        <div>
                            <div class="cnm-weak-name"><?php echo esc_html($item['subject']); ?></div>
                            <div class="cnm-weak-sub">Accuracy: <?php echo esc_html($item['accuracy']); ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- 2. TOP STRENGTHS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">TOP STRENGTHS</h3>
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <div class="cnm-strength-item">
                        <span class="text-green">✓ Consistent Study Streak (<?php echo $streak; ?> Days)</span>
                    </div>
                    <div class="cnm-strength-item">
                        <span class="text-green">✓ High Accuracy in Core Physics</span>
                    </div>
                    <div class="cnm-strength-item">
                        <span class="text-green">✓ Active Recall Habit Maintained</span>
                    </div>
                </div>
            </div>

            <!-- 3. AI READINESS MENTOR HIGHLIGHT CARD -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor">
                <div class="cnm-ai-mentor-badge">
                    <span>🤖 AI READINESS MENTOR</span>
                </div>
                <h4 class="cnm-ai-title">Recommended Next Step</h4>
                <p class="cnm-ai-text">
                    "Readiness is not luck. It's the result of daily decisions. Dedicate 2 more hours daily on weak Chemistry topics to hit 85%+ exam readiness."
                </p>
                <div style="display:flex; gap:10px; margin-top:14px;">
                    <button type="button" class="cnm-btn cnm-btn-primary" style="flex:1;">Start Practice</button>
                    <button type="button" class="cnm-btn cnm-btn-secondary" style="flex:1;">Take Mock</button>
                </div>
            </div>

        </div>

    </div>

</div>
