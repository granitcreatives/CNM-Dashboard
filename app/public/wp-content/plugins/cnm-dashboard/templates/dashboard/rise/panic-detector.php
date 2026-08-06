<?php
/**
 * Component: RISE -> Panic Trigger Detector™
 *
 * Discover situations, thoughts, and exam moments that trigger panic.
 * Build rapid stress recovery protocols.
 *
 * @var object $dto DashboardDTO
 */

$studentName = esc_html($dto->userName ?? 'Student');
$firstName   = explode(' ', $studentName)[0];
?>

<div class="cnm-rise-wrapper" id="risePanicWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • STRESS MANAGEMENT</span>
            <h1 class="cnm-rise-title">Panic Trigger Detector™</h1>
            <p class="cnm-rise-subtitle">Discover situations, thoughts, and exam moments that trigger stress and impact performance.</p>
        </div>
        <div class="cnm-rise-header-right">
            <span class="cnm-rise-badge red">Trigger Intensity: 72/100</span>
            <span class="cnm-rise-badge green">Avg Recovery: 38m</span>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. HERO CORE METRICS ROW (4 Cards)
    ════════════════════════════════════════ -->
    <div class="cnm-rise-hero-stats">
        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🚨</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">TRIGGER INTENSITY</span>
                <div class="cnm-stat-val text-red">72 / 100</div>
                <span class="cnm-stat-sub text-red">High Impact Level</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">⏱️</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">DOMINANT CATEGORY</span>
                <div class="cnm-stat-val font-gold">Time Pressure</div>
                <span class="cnm-stat-sub text-gold">Exam Timer Stress</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">⌛</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">AVG RECOVERY TIME</span>
                <div class="cnm-stat-val text-purple">38 mins</div>
                <span class="cnm-stat-sub text-purple">To regain 100% focus</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🛡️</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">CONTROL SCORE</span>
                <div class="cnm-stat-val text-emerald">64%</div>
                <span class="cnm-stat-sub text-green">Moderate Control</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid">

        <!-- LEFT WORKSPACE COLUMN (70%) -->
        <div class="cnm-rise-col-left">

            <!-- 1. TOP PANIC TRIGGERS IDENTIFIED -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">TOP IDENTIFIED PANIC TRIGGERS</h3>
                        <p class="cnm-rise-card-sub">Ranked exam scenarios that trigger physiological and mental panic responses.</p>
                    </div>
                </div>

                <div class="cnm-trigger-list" style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num red">1</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Encountering 2 consecutive difficult questions</div>
                            <div class="cnm-trigger-sub">Triggers sudden urge to rush and heart rate spike.</div>
                        </div>
                        <span class="cnm-pill red">Frequency: 7/10 Mocks</span>
                    </div>

                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num gold">2</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Last 30 minutes countdown timer during mock tests</div>
                            <div class="cnm-trigger-sub">Causes calculation errors due to panic-driven rushing.</div>
                        </div>
                        <span class="cnm-pill gold">Frequency: 6/10 Mocks</span>
                    </div>

                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num gold">3</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Calculating physics numerical options not matching</div>
                            <div class="cnm-trigger-sub">Creates self-doubt and repetitive re-solving loops.</div>
                        </div>
                        <span class="cnm-pill gold">Frequency: 5/10 Mocks</span>
                    </div>

                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num purple">4</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Noticing peers turning exam pages rapidly</div>
                            <div class="cnm-trigger-sub">Creates social anxiety and comparison pressure.</div>
                        </div>
                        <span class="cnm-pill purple">Frequency: 4/10 Mocks</span>
                    </div>
                </div>
            </div>

            <!-- 2. RECOVERY INSIGHTS & PROTOCOLS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">PROVEN RECOVERY INSIGHTS</h3>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div class="cnm-calm-action-item">
                        <span class="cnm-calm-icon">🫁</span>
                        <div style="flex:1;">
                            <div class="cnm-calm-title">4-4-4 Box Breathing Technique</div>
                            <div class="cnm-calm-sub">You recover 78% faster when taking 3 deep box breaths immediately upon panic.</div>
                        </div>
                        <span class="text-green font-bold" style="font-size:12px;">78% Effective</span>
                    </div>
                    <div class="cnm-calm-action-item">
                        <span class="cnm-calm-icon">⏩</span>
                        <div style="flex:1;">
                            <div class="cnm-calm-title">Strict 90-Second Question Skip Protocol</div>
                            <div class="cnm-calm-sub">Skipping a stuck question within 90 seconds reduces stress spikes by 45%.</div>
                        </div>
                        <span class="text-green font-bold" style="font-size:12px;">45% Stress Reduction</span>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR COLUMN (30%) -->
        <div class="cnm-rise-col-right">

            <!-- 1. TRIGGER CATEGORIES -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">TRIGGER CATEGORIES</h3>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Time Pressure</span>
                            <span class="text-red">33% (8)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill red" style="width:33%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Self Doubt & Hesitation</span>
                            <span class="font-gold">29% (5)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill gold" style="width:29%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Exam Environment</span>
                            <span class="text-purple">22% (4)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill purple" style="width:22%;"></div></div>
                    </div>
                </div>
            </div>

            <!-- 2. MOST VULNERABLE MOMENTS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">VULNERABLE MOMENTS</h3>
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <div class="cnm-strength-item"><span class="text-red">🚨 During Mock Test Starts (72% Probability)</span></div>
                    <div class="cnm-strength-item"><span class="font-gold">⚠️ Final 30 Mins Countdown (68% Probability)</span></div>
                    <div class="cnm-strength-item"><span class="text-purple">⚡ Stuck on Calculation (65% Probability)</span></div>
                </div>
            </div>

            <!-- 3. AI PANIC COACH HIGHLIGHT CARD -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor">
                <div class="cnm-ai-mentor-badge">
                    <span>🤖 AI STRESS COACH</span>
                </div>
                <h4 class="cnm-ai-title">Recommended Protocol</h4>
                <p class="cnm-ai-text">
                    "Panic is a physiological response, not an indicator of your knowledge. Practice the 4-4-4 Box Breathing reset twice before your next mock test."
                </p>
                <button type="button" class="cnm-btn cnm-btn-primary" style="width:100%; margin-top:14px;">
                    Start Panic Reset Protocol →
                </button>
            </div>

        </div>

    </div>

</div>
