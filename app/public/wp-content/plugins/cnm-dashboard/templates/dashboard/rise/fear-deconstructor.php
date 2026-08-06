<?php
/**
 * Component: RISE -> Fear Deconstructor™
 *
 * Identify psychological barriers, exam anxiety, and hidden fears.
 * Turn overthinking into calm, focused action.
 *
 * @var object $dto DashboardDTO
 */

$studentName = esc_html($dto->userName ?? 'Student');
$firstName   = explode(' ', $studentName)[0];
?>

<div class="cnm-rise-wrapper" id="riseFearWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • PSYCHOLOGICAL FORTITUDE</span>
            <h1 class="cnm-rise-title">Fear Deconstructor™</h1>
            <p class="cnm-rise-subtitle">Identify the hidden fears that silently affect focus, confidence, and exam performance.</p>
        </div>
        <div class="cnm-rise-header-right">
            <span class="cnm-rise-badge red">Fear Impact: 72/100</span>
            <span class="cnm-rise-badge gold">Status: Active Protocol</span>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. HERO CORE METRICS ROW (4 Cards)
    ════════════════════════════════════════ -->
    <div class="cnm-rise-hero-stats">
        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🛡️</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">PRIMARY FEAR TYPE</span>
                <div class="cnm-stat-val text-red">Fear of Failure</div>
                <span class="cnm-stat-sub text-muted">Dominant anxiety pattern</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">⚠️</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">FEAR IMPACT SCORE</span>
                <div class="cnm-stat-val font-gold">72 / 100</div>
                <span class="cnm-stat-sub text-gold">High Impact Level</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">⚡</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">TRIGGERING SITUATIONS</span>
                <div class="cnm-stat-val text-purple">7 Triggers</div>
                <span class="cnm-stat-sub text-purple">Mock & Exam Scenarios</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🧠</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">MENTAL ENERGY DRAIN</span>
                <div class="cnm-stat-val text-red">-35%</div>
                <span class="cnm-stat-sub text-red">Due to overthinking</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid">

        <!-- LEFT WORKSPACE COLUMN (70%) -->
        <div class="cnm-rise-col-left">

            <!-- 1. TOP FEAR TRIGGERS IDENTIFIED -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">TOP FEAR TRIGGERS</h3>
                        <p class="cnm-rise-card-sub">Specific exam situations that trigger emotional resistance and anxiety.</p>
                    </div>
                </div>

                <div class="cnm-trigger-list" style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num red">1</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Difficult or unfamiliar questions in mock tests</div>
                            <div class="cnm-trigger-sub">Triggers sudden loss of confidence and fear of failing the target rank.</div>
                        </div>
                        <span class="cnm-pill red">Very High Impact</span>
                    </div>

                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num gold">2</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Comparing performance with toppers and peers</div>
                            <div class="cnm-trigger-sub">Creates imposter syndrome and feelings of inadequacy.</div>
                        </div>
                        <span class="cnm-pill gold">High Impact</span>
                    </div>

                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num gold">3</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Fear of forgetting concepts during actual exam</div>
                            <div class="cnm-trigger-sub">Causes memory blankness and hesitation during solving.</div>
                        </div>
                        <span class="cnm-pill gold">High Impact</span>
                    </div>

                    <div class="cnm-trigger-item">
                        <span class="cnm-trigger-num purple">4</span>
                        <div style="flex:1;">
                            <div class="cnm-trigger-title">Low scores in practice mock tests</div>
                            <div class="cnm-trigger-sub">Creates negative anticipatory thoughts about future test results.</div>
                        </div>
                        <span class="cnm-pill purple">Medium Impact</span>
                    </div>
                </div>
            </div>

            <!-- 2. HIDDEN BELIEFS IDENTIFIED -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">HIDDEN BELIEFS IDENTIFIED</h3>
                <p class="cnm-rise-card-sub">Subconscious negative assumptions that drain focus during preparation.</p>
                <div style="display:grid; grid-template-columns:1fr 1fr; gap:12px; margin-top:14px;">
                    <div class="cnm-belief-card">
                        <span class="cnm-belief-icon">💭</span>
                        <div class="cnm-belief-text">"What if I forget everything under pressure?"</div>
                    </div>
                    <div class="cnm-belief-card">
                        <span class="cnm-belief-icon">💭</span>
                        <div class="cnm-belief-text">"Others are moving faster than me."</div>
                    </div>
                    <div class="cnm-belief-card">
                        <span class="cnm-belief-icon">💭</span>
                        <div class="cnm-belief-text">"If I fail this exam, everything is ruined."</div>
                    </div>
                    <div class="cnm-belief-card">
                        <span class="cnm-belief-icon">💭</span>
                        <div class="cnm-belief-text">"I am not naturally talented enough."</div>
                    </div>
                </div>
            </div>

            <!-- 3. IMMEDIATE CALM ACTIONS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">IMMEDIATE CALM PROTOCOLS</h3>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div class="cnm-calm-action-item">
                        <span class="cnm-calm-icon">🫁</span>
                        <div style="flex:1;">
                            <div class="cnm-calm-title">5-Minute Breathing Reset</div>
                            <div class="cnm-calm-sub">Calm your nervous system and lower cortisol immediately.</div>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost">Start Reset →</button>
                    </div>
                    <div class="cnm-calm-action-item">
                        <span class="cnm-calm-icon">📖</span>
                        <div style="flex:1;">
                            <div class="cnm-calm-title">Reality Check Journaling</div>
                            <div class="cnm-calm-sub">Challenge negative assumptions with factual preparation evidence.</div>
                        </div>
                        <button type="button" class="cnm-btn-sm btn-ghost">Write →</button>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR COLUMN (30%) -->
        <div class="cnm-rise-col-right">

            <!-- 1. FEAR IMPACT ON PERFORMANCE -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">FEAR IMPACT ANALYSIS</h3>
                <div style="display:flex; flex-direction:column; gap:14px; margin-top:14px;">
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Focus Impact</span>
                            <span class="text-red">75%</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill red" style="width:75%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Confidence Drain</span>
                            <span class="font-gold">70%</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill gold" style="width:70%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Decision Speed Impact</span>
                            <span class="text-purple">60%</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill purple" style="width:60%;"></div></div>
                    </div>
                </div>
            </div>

            <!-- 2. YOUR MENTAL STRENGTHS -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">MENTAL STRENGTHS</h3>
                <div style="display:flex; flex-direction:column; gap:10px; margin-top:12px;">
                    <div class="cnm-strength-item"><span class="text-green">✓ Consistent Daily Preparation Effort</span></div>
                    <div class="cnm-strength-item"><span class="text-green">✓ Strong Habit Execution & Resilience</span></div>
                    <div class="cnm-strength-item"><span class="text-green">✓ Willingness to Analyze Mistakes</span></div>
                </div>
            </div>

            <!-- 3. AI FEAR COACH HIGHLIGHT CARD -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor">
                <div class="cnm-ai-mentor-badge">
                    <span>🤖 AI MINDSET COACH</span>
                </div>
                <h4 class="cnm-ai-title">Recommended Protocol</h4>
                <p class="cnm-ai-text">
                    "You can't control what questions appear on the exam, but you can control your mental response. Start the RISE Protocol to reframe anxiety into sharp focus."
                </p>
                <button type="button" class="cnm-btn cnm-btn-primary" style="width:100%; margin-top:14px;">
                    Start RISE Protocol →
                </button>
            </div>

        </div>

    </div>

</div>
