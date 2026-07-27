<?php
/**
 * Component: REWIRE -> Operator Profile
 *
 * Premium identity dashboard. F1 Driver Profile / PlayStation Trophy Profile / Apple Fitness aesthetic.
 * Answers: "Who am I becoming as a student?"
 *
 * Sections:
 *  1. Header bar (greeting, telemetry chips)
 *  2. Five KPI summary cards
 *  3. Three-column main workspace
 *     LEFT  — Operator Code identity card
 *     CENTER — Strength Profile radar chart (SVG polygon)
 *     RIGHT  — Identity statement + operator quote
 *  4. Lower operator stats row (6 stat cards)
 *  5. Skill level progress bars
 *  6. Streaks + Achievements row
 *  7. Parent Insight card
 *  8. Footer motivational banner
 *
 * @var object $dto DashboardDTO
 */

$targetExam  = get_user_meta( $dto->studentId, 'cnm_target_exam', true ) ?: 'JEE';
$showBio     = ( $targetExam === 'NEET' );
$streak      = (int)( $dto->streakCount ?? 0 );
$totalXp     = (int)( $dto->totalXp ?? 0 );
$hasData     = ! empty( $dto->readinessUnlocked );
$readiness   = $hasData ? (int)$dto->readinessScore : 78;
$firstName   = explode( ' ', $dto->userName )[0];

/* Derive operator level from XP */
$level         = max( 1, (int)floor( $totalXp / 500 ) + 1 );
$xpIntoLevel   = $totalXp % 500;
$xpPct         = round( $xpIntoLevel / 500 * 100 );

/* Operator code — deterministic personality based on streak */
$codes = [
    'Relentless Executor',
    'Precision Thinker',
    'Calm Strategist',
    'Focused Builder',
    'Consistency Master',
];
$operatorCode  = $codes[ $streak % count($codes) ];
$traits        = ['Disciplined', 'Analytical', 'Consistent', 'Improver'];

/* Radar metrics (0–100). Use readiness as anchor, vary others slightly. */
$radarMetrics = [
    'Focus'              => min(100, $readiness + 6),
    'Consistency'        => min(100, $streak > 0 ? min(100, $streak * 3) : 62),
    'Problem Solving'    => min(100, $readiness - 4),
    'Discipline'         => min(100, $readiness + 2),
    'Learning Efficiency'=> min(100, $readiness - 8),
    'Resilience'         => min(100, $readiness + 10),
];
/* Compute radar SVG polygon points (hexagon, 150px radius canvas 160x160) */
$cx = 160; $cy = 160; $maxR = 120;
$radarKeys   = array_keys($radarMetrics);
$radarVals   = array_values($radarMetrics);
$n           = count($radarKeys);
$angleStep   = 2 * M_PI / $n;

/* SVG polygon points for student */
$studentPts = [];
$top10Pts   = [];
$gridPts80  = [];
$gridPts60  = [];
$gridPts40  = [];

for ( $i = 0; $i < $n; $i++ ) {
    $angle = $i * $angleStep - M_PI / 2;
    $r  = $radarVals[$i] / 100 * $maxR;
    $studentPts[] = round($cx + $r * cos($angle), 1) . ',' . round($cy + $r * sin($angle), 1);
    /* top-10% baseline: 92% of max */
    $r2 = 92 / 100 * $maxR;
    $top10Pts[] = round($cx + $r2 * cos($angle), 1) . ',' . round($cy + $r2 * sin($angle), 1);
    /* grid rings */
    foreach ( [80, 60, 40] as $pct ) {
        $rg = $pct / 100 * $maxR;
        ${'gridPts' . $pct}[] = round($cx + $rg * cos($angle), 1) . ',' . round($cy + $rg * sin($angle), 1);
    }
}
?>
<div class="cnm-op-wrapper" id="rewireOperatorWrapper">

    <!-- ═══════════════════════════════
         1. HEADER BAR
    ════════════════════════════════ -->
    <div class="cnm-op-header">
        <div class="cnm-op-header-left">
            <div class="cnm-op-avatar-ring">
                <span class="cnm-op-avatar-initial"><?php echo esc_html(strtoupper(substr($firstName, 0, 1))); ?></span>
            </div>
            <div>
                <p class="cnm-op-greeting-sub">Good Morning,</p>
                <h2 class="cnm-op-greeting"><?php echo esc_html($dto->userName); ?> 👋</h2>
                <p class="cnm-op-sub">Every operator has a unique code. Understand yours. Master yours.</p>
            </div>
        </div>
        <div class="cnm-op-telemetry">
            <div class="cnm-op-chip">
                <span class="cnm-op-chip-lbl">Day Streak</span>
                <span class="cnm-op-chip-val" style="color:var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-op-chip">
                <span class="cnm-op-chip-lbl">Total XP</span>
                <span class="cnm-op-chip-val" style="color:#A78BFA;"><?php echo number_format($totalXp); ?> XP</span>
            </div>
            <div class="cnm-op-chip">
                <span class="cnm-op-chip-lbl">Operator</span>
                <span class="cnm-op-chip-val" style="color:var(--primary-gold);"><?php echo esc_html($dto->userName); ?></span>
            </div>
            <div class="cnm-op-chip">
                <span class="cnm-op-chip-lbl">Program</span>
                <span class="cnm-op-chip-val" style="color:#60A5FA;"><?php echo esc_html($targetExam); ?> OS</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════
         2. FIVE KPI CARDS
    ════════════════════════════════ -->
    <div class="cnm-op-kpi-grid">

        <!-- Operator Level -->
        <div class="cnm-card cnm-glass-card cnm-op-kpi" style="border-left:4px solid var(--primary-gold);">
            <div class="cnm-op-kpi-icon" style="background:rgba(245,158,11,.14); color:var(--primary-gold);">⚡</div>
            <div>
                <span class="cnm-label-small">Operator Level</span>
                <div class="cnm-op-kpi-val" style="color:var(--primary-gold);">Level <?php echo $level; ?></div>
                <div class="cnm-op-xp-bar-wrap">
                    <div class="cnm-op-xp-bar-fill" style="width:<?php echo $xpPct; ?>%;"></div>
                </div>
                <span style="font-size:10px; color:var(--text-muted);"><?php echo $xpIntoLevel; ?> / 500 XP</span>
            </div>
        </div>

        <!-- Total XP -->
        <div class="cnm-card cnm-glass-card cnm-op-kpi" style="border-left:4px solid #A78BFA;">
            <div class="cnm-op-kpi-icon" style="background:rgba(167,139,250,.14); color:#A78BFA;">🏆</div>
            <div>
                <span class="cnm-label-small">Total XP Earned</span>
                <div class="cnm-op-kpi-val" style="color:#A78BFA;"><?php echo number_format($totalXp); ?></div>
                <span style="font-size:10px; color:var(--text-muted);">Lifetime XP Score</span>
            </div>
        </div>

        <!-- Missions Completed -->
        <div class="cnm-card cnm-glass-card cnm-op-kpi" style="border-left:4px solid #10B981;">
            <div class="cnm-op-kpi-icon" style="background:rgba(16,185,129,.14); color:#10B981;">🎯</div>
            <div>
                <span class="cnm-label-small">Missions Completed</span>
                <div class="cnm-op-kpi-val" style="color:#10B981;"><?php echo max(0, $streak * 2); ?></div>
                <span style="font-size:10px; color:var(--text-muted);">Monthly Total</span>
            </div>
        </div>

        <!-- Consistency Score -->
        <div class="cnm-card cnm-glass-card cnm-op-kpi" style="border-left:4px solid #3B82F6;">
            <div class="cnm-op-kpi-icon" style="background:rgba(59,130,246,.14); color:#3B82F6;">📊</div>
            <div>
                <span class="cnm-label-small">Consistency Score</span>
                <div class="cnm-op-kpi-val" style="color:#3B82F6;"><?php echo $readiness; ?>%</div>
                <span style="font-size:10px; color:var(--text-muted);">Elite Performer</span>
            </div>
        </div>

        <!-- Growth Rate -->
        <div class="cnm-card cnm-glass-card cnm-op-kpi" style="border-left:4px solid #F59E0B;">
            <div class="cnm-op-kpi-icon" style="background:rgba(245,158,11,.14); color:#F59E0B;">📈</div>
            <div>
                <span class="cnm-label-small">Growth Rate</span>
                <div class="cnm-op-kpi-val" style="color:#F59E0B;">+<?php echo max(4, ($streak % 12) + 4); ?>%</div>
                <span style="font-size:10px; color:var(--text-muted);">Monthly Improvement</span>
            </div>
        </div>

    </div>

    <!-- ═══════════════════════════════
         3. THREE-COLUMN MAIN WORKSPACE
    ════════════════════════════════ -->
    <div class="cnm-op-main-grid">

        <!-- ── LEFT: Operator Code identity card ── -->
        <div class="cnm-card cnm-op-identity-card">
            <!-- Glow -->
            <div class="cnm-op-id-glow"></div>
            <div style="position:relative; z-index:1;">
                <span class="cnm-op-badge">OPERATOR CODE</span>

                <!-- Emblem ring -->
                <div class="cnm-op-emblem">
                    <div class="cnm-op-emblem-ring cnm-op-emblem-outer"></div>
                    <div class="cnm-op-emblem-ring cnm-op-emblem-mid"></div>
                    <div class="cnm-op-emblem-core">
                        <span style="font-size:28px; line-height:1;">⚡</span>
                    </div>
                </div>

                <h3 class="cnm-op-code-name"><?php echo esc_html($operatorCode); ?></h3>

                <!-- Trait badges -->
                <div class="cnm-op-traits">
                    <?php foreach ($traits as $t) : ?>
                    <span class="cnm-op-trait-badge"><?php echo $t; ?></span>
                    <?php endforeach; ?>
                </div>

                <p class="cnm-op-id-desc">
                    <?php echo esc_html($firstName); ?> operates with systematic precision — converting study sessions into measurable performance gains while maintaining psychological resilience under high-pressure conditions.
                </p>

                <div class="cnm-op-id-quote">
                    "Show up. Do the work. Trust the system."
                </div>
            </div>
        </div>

        <!-- ── CENTER: Strength Profile radar chart ── -->
        <div class="cnm-card cnm-glass-card" style="padding:22px;">
            <div class="cnm-op-section-hdr">
                <span class="cnm-op-section-title">🎯 Strength Profile</span>
                <div style="display:flex; gap:12px; align-items:center;">
                    <div style="display:flex; align-items:center; gap:5px;"><span class="cnm-op-legend-dot" style="background:var(--primary-gold);"></span><span style="font-size:10.5px; color:var(--text-muted);">You</span></div>
                    <div style="display:flex; align-items:center; gap:5px;"><span class="cnm-op-legend-dot" style="background:#60A5FA;"></span><span style="font-size:10.5px; color:var(--text-muted);">Top 10%</span></div>
                </div>
            </div>

            <!-- SVG Radar Chart -->
            <div style="display:flex; justify-content:center; margin-top:10px;">
                <svg width="320" height="320" viewBox="0 0 320 320" style="overflow:visible;">
                    <!-- Grid rings -->
                    <polygon points="<?php echo implode(' ', $gridPts80); ?>" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1"/>
                    <polygon points="<?php echo implode(' ', $gridPts60); ?>" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1"/>
                    <polygon points="<?php echo implode(' ', $gridPts40); ?>" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1"/>
                    <!-- Axis lines -->
                    <?php for ($i = 0; $i < $n; $i++) :
                        $angle = $i * $angleStep - M_PI / 2;
                        $ex = round($cx + $maxR * cos($angle), 1);
                        $ey = round($cy + $maxR * sin($angle), 1);
                    ?>
                    <line x1="<?php echo $cx; ?>" y1="<?php echo $cy; ?>" x2="<?php echo $ex; ?>" y2="<?php echo $ey; ?>" stroke="rgba(255,255,255,0.06)" stroke-width="1"/>
                    <?php endfor; ?>

                    <!-- Top 10% polygon -->
                    <polygon points="<?php echo implode(' ', $top10Pts); ?>" fill="rgba(96,165,250,0.06)" stroke="#60A5FA" stroke-width="1.5" stroke-dasharray="4,3"/>

                    <!-- Student polygon -->
                    <polygon points="<?php echo implode(' ', $studentPts); ?>" fill="rgba(245,158,11,0.14)" stroke="var(--primary-gold)" stroke-width="2"/>

                    <!-- Vertex dots (student) -->
                    <?php foreach ($studentPts as $pt) :
                        [$px, $py] = explode(',', $pt);
                    ?>
                    <circle cx="<?php echo $px; ?>" cy="<?php echo $py; ?>" r="4" fill="var(--primary-gold)" stroke="#000" stroke-width="1.5"/>
                    <?php endforeach; ?>

                    <!-- Axis labels -->
                    <?php for ($i = 0; $i < $n; $i++) :
                        $angle  = $i * $angleStep - M_PI / 2;
                        $labelR = $maxR + 22;
                        $lx = round($cx + $labelR * cos($angle), 1);
                        $ly = round($cy + $labelR * sin($angle), 1);
                        $anchor = $lx < $cx - 5 ? 'end' : ($lx > $cx + 5 ? 'start' : 'middle');
                    ?>
                    <text x="<?php echo $lx; ?>" y="<?php echo $ly; ?>" text-anchor="<?php echo $anchor; ?>" dominant-baseline="middle"
                          fill="rgba(255,255,255,0.65)" font-size="11" font-weight="600" font-family="inherit">
                        <?php echo $radarKeys[$i]; ?>
                    </text>
                    <?php endfor; ?>
                </svg>
            </div>

            <!-- Metric value pills -->
            <div style="display:flex; flex-wrap:wrap; gap:8px; justify-content:center; margin-top:6px;">
                <?php foreach ($radarMetrics as $label => $val) :
                    $c = $val >= 80 ? '#10B981' : ($val >= 60 ? '#F59E0B' : '#EF4444');
                ?>
                <span style="font-size:11px; padding:3px 10px; border-radius:10px; background:<?php echo $c; ?>18; border:1px solid <?php echo $c; ?>44; color:<?php echo $c; ?>; font-weight:700;">
                    <?php echo $label; ?> <strong><?php echo $val; ?></strong>
                </span>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- ── RIGHT: Identity statement + quote ── -->
        <div style="display:flex; flex-direction:column; gap:16px;">

            <!-- Identity statement card -->
            <div class="cnm-card cnm-op-identity-stmt">
                <span class="cnm-label-small" style="color:#A78BFA;">IDENTITY STATEMENT</span>
                <blockquote class="cnm-op-stmt-quote">
                    "I am becoming the kind of student who stays calm, takes action and keeps improving every single day."
                </blockquote>
                <button class="cnm-btn cnm-btn--secondary cnm-btn--small" style="margin-top:12px;" onclick="alert('Editing identity statement...')">
                    ✏️ Edit Identity
                </button>
            </div>

            <!-- Operator Quote -->
            <div class="cnm-card cnm-glass-card" style="padding:20px; border-left:4px solid var(--primary-gold);">
                <span class="cnm-label-small" style="color:var(--primary-gold);">OPERATOR QUOTE</span>
                <p style="font-size:14px; font-weight:700; color:var(--text-primary); margin:8px 0 0; font-style:italic; line-height:1.5;">
                    "Small daily improvements create extraordinary results over time."
                </p>
            </div>

            <!-- Best Performance Window -->
            <div class="cnm-card cnm-glass-card" style="padding:20px; border-left:4px solid #10B981;">
                <span class="cnm-label-small" style="color:#10B981;">⏰ PEAK PERFORMANCE WINDOW</span>
                <div style="font-size:22px; font-weight:800; color:var(--text-primary); margin:8px 0 4px;">6:00 AM – 10:00 AM</div>
                <p style="font-size:11.5px; color:var(--text-muted); margin:0;">Your brain fires at peak capacity during this window. Schedule all high-gravity study sessions here.</p>
            </div>

            <!-- Future-Ready AI Slot -->
            <div class="cnm-card cnm-glass-card" style="padding:16px; border-left:4px solid #7C3AED; opacity:0.85;">
                <span class="cnm-label-small" style="color:#A78BFA;">🤖 AI PERSONALITY INSIGHTS</span>
                <p style="font-size:11.5px; color:var(--text-muted); margin:6px 0 0; line-height:1.5;">AI Coach will generate weekly behavioral trend analysis and identity evolution timeline.</p>
                <span class="cnm-label-small" style="color:#A78BFA; display:block; margin-top:4px;">COMING SOON</span>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════
         4. OPERATOR STATS ROW
    ════════════════════════════════ -->
    <div class="cnm-op-stats-grid" style="margin-top:20px;">
        <?php
        $stats = [
            ['⏱', 'Total Study Time',    max(0, $streak * 90) . ' min', '#3B82F6'],
            ['📅', 'Active Days',         $streak . ' Days',             '#10B981'],
            ['🎯', 'Missions Completed',  max(0, $streak * 2),           '#F59E0B'],
            ['🐛', 'Bugs Fixed',          12,                            '#EF4444'],
            ['0️⃣', 'Zero Days',          0,                             '#6B7280'],
            ['📊', 'Avg Daily XP',        max(0, (int)($totalXp / max(1,$streak))), '#A78BFA'],
        ];
        foreach ($stats as $s) :
        ?>
        <div class="cnm-card cnm-glass-card" style="padding:16px; text-align:center; border-top:3px solid <?php echo $s[3]; ?>;">
            <div style="font-size:22px; margin-bottom:6px;"><?php echo $s[0]; ?></div>
            <div style="font-size:18px; font-weight:800; color:<?php echo $s[3]; ?>;"><?php echo $s[2]; ?></div>
            <div style="font-size:10.5px; color:var(--text-muted); margin-top:2px;"><?php echo $s[1]; ?></div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ═══════════════════════════════
         5. SKILL LEVELS + STREAKS ROW
    ════════════════════════════════ -->
    <div style="display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:16px;">

        <!-- Skill Levels progress bars -->
        <div class="cnm-card cnm-glass-card" style="padding:22px;">
            <div class="cnm-op-section-hdr">
                <span class="cnm-op-section-title">📚 Skill Levels</span>
                <span class="cnm-badge-gold" style="font-size:9.5px; padding:2px 8px;">LIVE</span>
            </div>
            <?php
            if ($showBio) {
                $skills = [
                    ['Physics',   $readiness,       '#3B82F6', 'Mastered'],
                    ['Chemistry', $readiness - 6,   '#10B981', 'Proficient'],
                    ['Biology',   $readiness + 4,   '#A78BFA', 'Advanced'],
                    ['Botany',    $readiness - 12,  '#F59E0B', 'Developing'],
                    ['Zoology',   $readiness - 8,   '#EF4444', 'Building'],
                ];
            } else {
                $skills = [
                    ['Physics',     $readiness,      '#3B82F6', 'Mastered'],
                    ['Chemistry',   $readiness - 6,  '#10B981', 'Proficient'],
                    ['Mathematics', $readiness + 4,  '#A78BFA', 'Advanced'],
                    ['Organic',     $readiness - 14, '#F59E0B', 'Developing'],
                    ['Mechanics',   $readiness - 10, '#EF4444', 'Building'],
                ];
            }
            foreach ($skills as $sk) :
                $pct = max(5, min(100, $sk[1]));
            ?>
            <div style="margin-top:14px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:5px;">
                    <span style="font-size:12.5px; font-weight:700; color:var(--text-primary);"><?php echo $sk[0]; ?></span>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span style="font-size:10.5px; color:<?php echo $sk[2]; ?>; font-weight:700;"><?php echo $sk[3]; ?></span>
                        <span style="font-size:12px; font-weight:800; color:<?php echo $sk[2]; ?>;"><?php echo $pct; ?>%</span>
                    </div>
                </div>
                <div style="height:7px; background:rgba(255,255,255,0.06); border-radius:4px; overflow:hidden;">
                    <div style="height:100%; width:<?php echo $pct; ?>%; background:<?php echo $sk[2]; ?>; border-radius:4px; transition:width 0.8s ease;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Operator Streaks + Achievements -->
        <div style="display:flex; flex-direction:column; gap:16px;">

            <!-- Streak cards -->
            <div class="cnm-card cnm-glass-card" style="padding:18px;">
                <div class="cnm-op-section-hdr">
                    <span class="cnm-op-section-title">🔥 Operator Streaks</span>
                </div>
                <div style="display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-top:12px;">
                    <?php
                    $streakCards = [
                        ['Study',       $streak,                  '#F59E0B'],
                        ['Mission',     max(0, $streak - 2),      '#10B981'],
                        ['Consistency', min(100, $streak * 3) . '%', '#A78BFA'],
                    ];
                    foreach ($streakCards as $sc) :
                    ?>
                    <div style="background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:10px; padding:12px; text-align:center;">
                        <div style="font-size:16px; font-weight:800; color:<?php echo $sc[2]; ?>;"><?php echo $sc[1]; ?></div>
                        <div style="font-size:10px; color:var(--text-muted); margin-top:3px; font-weight:700;"><?php echo $sc[0]; ?> Streak</div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Achievement badges -->
            <div class="cnm-card cnm-glass-card" style="padding:18px;">
                <div class="cnm-op-section-hdr">
                    <span class="cnm-op-section-title">🏅 Achievements</span>
                    <span class="cnm-label-small" style="color:var(--primary-gold);">5 Earned</span>
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:8px; margin-top:12px;">
                    <?php
                    $achievements = [
                        ['🔥', '30-Day Streak',        '#F59E0B'],
                        ['🎯', '100 Missions',         '#10B981'],
                        ['🐛', 'Bug Crusher',          '#EF4444'],
                        ['⭐', 'Consistency Star',      '#A78BFA'],
                        ['📈', 'Growth Operator',      '#3B82F6'],
                    ];
                    foreach ($achievements as $ach) :
                    ?>
                    <div class="cnm-op-ach-badge" style="border-color:<?php echo $ach[2]; ?>44; background:<?php echo $ach[2]; ?>12;">
                        <span style="font-size:16px;"><?php echo $ach[0]; ?></span>
                        <span style="font-size:10px; font-weight:700; color:<?php echo $ach[2]; ?>;"><?php echo $ach[1]; ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div>

    </div>

    <!-- ═══════════════════════════════
         6. PARENT INSIGHT CARD
    ════════════════════════════════ -->
    <div class="cnm-card cnm-op-parent-card" style="margin-top:16px;">
        <div class="cnm-op-parent-glow"></div>
        <div style="position:relative; z-index:1;">
            <div style="display:flex; align-items:center; gap:10px; margin-bottom:10px;">
                <span style="font-size:20px;">💛</span>
                <span class="cnm-label-small" style="color:var(--primary-gold);">PARENT / MENTOR INSIGHT</span>
            </div>
            <p class="cnm-op-parent-quote">
                "<?php echo esc_html($firstName); ?> has developed a strong operator mindset. They are becoming more consistent, focused, and resilient — showing up every day and building the habits that create extraordinary results."
            </p>
            <div style="margin-top:14px; display:flex; gap:10px;">
                <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Sharing report with parent...')">📤 Share with Parent</button>
                <button class="cnm-btn cnm-btn--secondary cnm-btn--small" onclick="alert('Generating weekly report...')">📄 Weekly Report</button>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════
         7. FOOTER BANNER
    ════════════════════════════════ -->
    <div class="cnm-op-footer" style="margin-top:20px;">
        <div>
            <div class="cnm-op-footer-text">Know your code. Trust your process. Become unstoppable.</div>
            <div class="cnm-op-footer-sub">— CNM Student OS · Operator Profile</div>
        </div>
        <div class="cnm-op-status-pill">
            <span class="cnm-op-status-dot"></span>
            Operator Mode: ACTIVE
        </div>
    </div>

</div>

<style>
/* ═══════════════════════════════════════════════════════
   REWIRE → Operator Profile Styles
   F1 Driver / PlayStation Trophy / Apple Fitness aesthetic
   ═══════════════════════════════════════════════════════ */

.cnm-op-wrapper { display:flex; flex-direction:column; font-family:inherit; }

/* Header */
.cnm-op-header {
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:16px;
    background:var(--card-bg, rgba(20,20,20,0.65));
    border:1px solid var(--border-color);
    border-left:4px solid var(--primary-gold);
    border-radius:16px; padding:22px 26px;
    backdrop-filter:blur(14px);
    box-shadow:0 0 40px rgba(245,158,11,0.08), 0 8px 32px rgba(0,0,0,0.4);
    margin-bottom:20px;
}
.cnm-op-header-left { display:flex; align-items:center; gap:16px; }
.cnm-op-avatar-ring {
    width:56px; height:56px; border-radius:50%;
    background:linear-gradient(135deg,#1a1200,#3a2800);
    border:2px solid var(--primary-gold);
    box-shadow:0 0 16px rgba(245,158,11,0.3);
    display:flex; align-items:center; justify-content:center;
}
.cnm-op-avatar-initial { font-size:24px; font-weight:900; color:var(--primary-gold); }
.cnm-op-greeting-sub { font-size:11px; color:var(--text-muted); margin:0; text-transform:uppercase; letter-spacing:.5px; }
.cnm-op-greeting {
    font-size:22px; font-weight:800; margin:2px 0;
    background:linear-gradient(135deg,#FFFFFF 0%,#F5C842 100%);
    -webkit-background-clip:text; -webkit-text-fill-color:transparent;
}
.cnm-op-sub { font-size:12.5px; color:var(--text-secondary); margin:0; }
.cnm-op-telemetry { display:flex; gap:10px; flex-wrap:wrap; }
.cnm-op-chip {
    background:rgba(255,255,255,0.03); border:1px solid var(--border-color);
    padding:8px 14px; border-radius:10px;
    display:flex; flex-direction:column; gap:2px;
    min-width:90px; text-align:center;
}
.cnm-op-chip-lbl { font-size:9.5px; text-transform:uppercase; letter-spacing:.5px; color:var(--text-muted); font-weight:700; }
.cnm-op-chip-val { font-size:13px; font-weight:800; }

/* KPI grid */
.cnm-op-kpi-grid {
    display:grid; grid-template-columns:repeat(5,1fr); gap:12px;
    margin-bottom:20px;
}
.cnm-op-kpi { display:flex; align-items:center; gap:12px; padding:16px; }
.cnm-op-kpi-icon {
    width:38px; height:38px; border-radius:10px;
    display:flex; align-items:center; justify-content:center; font-size:18px; flex-shrink:0;
}
.cnm-op-kpi-val { font-size:20px; font-weight:800; margin-top:2px; }
.cnm-op-xp-bar-wrap {
    height:4px; background:rgba(255,255,255,0.07); border-radius:2px;
    margin-top:4px; overflow:hidden; width:100%;
}
.cnm-op-xp-bar-fill {
    height:100%; background:var(--primary-gold); border-radius:2px; transition:width .8s ease;
}

/* Main 3-column grid */
.cnm-op-main-grid {
    display:grid; grid-template-columns:260px 1fr 260px; gap:16px;
}

/* Identity card */
.cnm-op-identity-card {
    position:relative; overflow:hidden; padding:26px 22px;
    background:linear-gradient(160deg,rgba(30,20,0,0.85) 0%,rgba(12,10,0,0.9) 100%);
    border:1px solid rgba(245,158,11,0.35);
    border-radius:20px;
    backdrop-filter:blur(16px);
    box-shadow:0 0 50px rgba(245,158,11,0.12), 0 8px 40px rgba(0,0,0,0.5);
    text-align:center;
}
.cnm-op-id-glow {
    position:absolute; top:-80px; left:50%; transform:translateX(-50%);
    width:200px; height:200px; border-radius:50%;
    background:radial-gradient(circle, rgba(245,158,11,0.25) 0%, transparent 70%);
    pointer-events:none;
}
.cnm-op-badge {
    font-size:9.5px; font-weight:700; letter-spacing:.8px;
    text-transform:uppercase; color:var(--primary-gold);
    background:rgba(245,158,11,0.12); border:1px solid rgba(245,158,11,0.3);
    padding:3px 10px; border-radius:20px; display:inline-block;
}
/* Emblem */
.cnm-op-emblem { position:relative; width:100px; height:100px; margin:18px auto 14px; }
.cnm-op-emblem-ring {
    position:absolute; border-radius:50%; border-style:solid;
}
.cnm-op-emblem-outer {
    inset:0; border-width:2px; border-color:rgba(245,158,11,0.25);
    animation:cnmOpSpin 12s linear infinite;
}
.cnm-op-emblem-mid {
    inset:10px; border-width:1.5px; border-color:rgba(245,158,11,0.4);
    animation:cnmOpSpin 8s linear infinite reverse;
}
.cnm-op-emblem-core {
    position:absolute; inset:22px; border-radius:50%;
    background:radial-gradient(circle at center, rgba(245,158,11,0.2), transparent);
    border:2px solid var(--primary-gold);
    display:flex; align-items:center; justify-content:center;
    box-shadow:0 0 20px rgba(245,158,11,0.3);
}
@keyframes cnmOpSpin { to { transform:rotate(360deg); } }

.cnm-op-code-name {
    font-size:18px; font-weight:800; color:var(--text-primary); margin:4px 0 10px;
    background:linear-gradient(135deg,#FFFFFF 0%,#F5C842 100%);
    -webkit-background-clip:text; -webkit-text-fill-color:transparent;
}
.cnm-op-traits { display:flex; flex-wrap:wrap; gap:6px; justify-content:center; margin-bottom:14px; }
.cnm-op-trait-badge {
    font-size:10px; font-weight:700; padding:3px 9px;
    background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.3);
    border-radius:10px; color:var(--primary-gold);
}
.cnm-op-id-desc { font-size:12px; color:var(--text-secondary); line-height:1.55; margin:0 0 14px; }
.cnm-op-id-quote {
    font-size:12.5px; font-style:italic; font-weight:700;
    color:var(--primary-gold); padding:10px 14px;
    background:rgba(245,158,11,0.07); border:1px solid rgba(245,158,11,0.2);
    border-radius:10px;
}

/* Section headers */
.cnm-op-section-hdr { display:flex; justify-content:space-between; align-items:center; margin-bottom:2px; }
.cnm-op-section-title { font-size:14px; font-weight:800; color:var(--text-primary); }
.cnm-op-legend-dot { width:10px; height:10px; border-radius:50%; display:inline-block; }

/* Identity statement */
.cnm-op-identity-stmt {
    padding:22px;
    background:rgba(124,58,237,0.07);
    border:1px solid rgba(124,58,237,0.3);
    border-radius:16px;
    backdrop-filter:blur(10px);
}
.cnm-op-stmt-quote {
    font-size:15px; font-weight:700; font-style:italic;
    color:var(--text-primary); line-height:1.55; margin:10px 0 0;
}

/* Stats grid */
.cnm-op-stats-grid {
    display:grid; grid-template-columns:repeat(6,1fr); gap:12px;
}

/* Achievement badges */
.cnm-op-ach-badge {
    display:flex; flex-direction:column; align-items:center; gap:4px;
    padding:10px 10px; border-radius:12px; border:1px solid;
    cursor:default; transition:transform .2s;
}
.cnm-op-ach-badge:hover { transform:translateY(-2px); }

/* Parent card */
.cnm-op-parent-card {
    position:relative; overflow:hidden; padding:24px 26px;
    background:linear-gradient(135deg,rgba(20,15,0,0.7) 0%,rgba(10,8,0,0.85) 100%);
    border:1px solid rgba(245,158,11,0.25);
    border-radius:18px; backdrop-filter:blur(14px);
}
.cnm-op-parent-glow {
    position:absolute; bottom:-60px; right:-60px;
    width:200px; height:200px; border-radius:50%;
    background:radial-gradient(circle,rgba(245,158,11,0.15) 0%,transparent 70%);
    pointer-events:none;
}
.cnm-op-parent-quote {
    font-size:14px; font-style:italic; color:rgba(255,255,255,0.8);
    line-height:1.6; margin:0;
}

/* Footer */
.cnm-op-footer {
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:14px;
    padding:22px 26px;
    background:linear-gradient(135deg,rgba(245,158,11,0.12) 0%,rgba(245,158,11,0.04) 100%);
    border:1px solid rgba(245,158,11,0.25);
    border-radius:16px; backdrop-filter:blur(10px);
}
.cnm-op-footer-text { font-size:17px; font-weight:800; color:#fff; }
.cnm-op-footer-sub { font-size:11px; color:var(--text-muted); margin-top:3px; }
.cnm-op-status-pill {
    display:flex; align-items:center; gap:8px;
    padding:8px 18px; border-radius:20px;
    background:rgba(16,185,129,0.12); border:1px solid rgba(16,185,129,0.3);
    color:var(--primary-emerald); font-size:12px; font-weight:800;
}
.cnm-op-status-dot {
    width:8px; height:8px; border-radius:50%; background:var(--primary-emerald);
    box-shadow:0 0 8px var(--primary-emerald);
    animation:cnmOpPulse 1.8s ease-in-out infinite;
}
@keyframes cnmOpPulse { 0%,100% { opacity:1; } 50% { opacity:.4; } }

/* Responsive */
@media (max-width:1150px) {
    .cnm-op-main-grid { grid-template-columns:220px 1fr; }
    .cnm-op-main-grid > :last-child { grid-column:1/-1; display:grid; grid-template-columns:1fr 1fr; }
    .cnm-op-stats-grid { grid-template-columns:repeat(3,1fr); }
    .cnm-op-kpi-grid { grid-template-columns:repeat(3,1fr); }
}
@media (max-width:768px) {
    .cnm-op-main-grid { grid-template-columns:1fr; }
    .cnm-op-main-grid > :last-child { grid-template-columns:1fr; }
    .cnm-op-stats-grid { grid-template-columns:repeat(2,1fr); }
    .cnm-op-kpi-grid { grid-template-columns:repeat(2,1fr); }
    .cnm-op-telemetry { flex-wrap:wrap; gap:8px; }
}
</style>
