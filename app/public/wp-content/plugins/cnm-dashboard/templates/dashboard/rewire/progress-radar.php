<?php
/**
 * Component: REWIRE -> Progress Radar
 *
 * Personal growth intelligence dashboard.
 * Answers: "Am I becoming better than I was yesterday?"
 *
 * Layout:
 *  1. Header bar (greeting, telemetry chips)
 *  2. Four KPI summary cards
 *  3. Three-column main workspace
 *     LEFT   — Progress Radar Summary list
 *     CENTER — Octagonal radar chart + time filter tabs
 *     RIGHT  — Progress Over Time line chart + AI Insights + Weekly Plan
 *  4. Subject-wise Trend table (lower section)
 *  5. Footer motivational banner
 *
 * @var object $dto DashboardDTO
 */

$targetExam  = get_user_meta( $dto->studentId, 'cnm_target_exam', true ) ?: 'JEE';
$isNeet      = ( $targetExam === 'NEET' );
$streak      = (int)( $dto->streakCount ?? 0 );
$totalXp     = (int)( $dto->totalXp ?? 0 );
$readiness   = ! empty( $dto->readinessUnlocked ) ? (int)$dto->readinessScore : 74;
$firstName   = explode( ' ', $dto->userName )[0];

/* ─── Build subject/skill metrics ─── */
if ( $isNeet ) {
    $subjectMetrics = [
        'Physics'            => min(100, $readiness + 5),
        'Inorganic Chem'     => min(100, $readiness - 8),
        'Organic Chem'       => min(100, $readiness - 14),
        'Physical Chem'      => min(100, $readiness - 2),
        'Biology'            => min(100, $readiness + 10),
        'Revision Consist.'  => min(100, $streak > 0 ? min(100, $streak * 3) : 58),
        'Learning Ledger'    => min(100, $readiness - 6),
        'Mock Performance'   => min(100, $readiness + 2),
    ];
} else {
    $subjectMetrics = [
        'Physics'            => min(100, $readiness + 5),
        'Inorganic Chem'     => min(100, $readiness - 8),
        'Organic Chem'       => min(100, $readiness - 14),
        'Physical Chem'      => min(100, $readiness - 2),
        'Mathematics'        => min(100, $readiness + 8),
        'Revision Consist.'  => min(100, $streak > 0 ? min(100, $streak * 3) : 58),
        'Learning Ledger'    => min(100, $readiness - 6),
        'Mock Performance'   => min(100, $readiness + 2),
    ];
}

$subjectKeys = array_keys($subjectMetrics);
$subjectVals = array_values($subjectMetrics);
$n = count($subjectKeys);

/* Weekly growth values (simulated ± based on position) */
$weeklyGrowth = [];
$growthSeeds  = [3, -1, 2, 4, -2, 5, 1, 3];
foreach ( $subjectKeys as $i => $k ) {
    $weeklyGrowth[$k] = $growthSeeds[$i % count($growthSeeds)];
}

/* Best / worst */
arsort($subjectMetrics);
$strongestKey = array_key_first($subjectMetrics);
$strongestVal = $subjectMetrics[$strongestKey];
arsort($subjectMetrics); // already sorted
$focusKey = array_key_last($subjectMetrics);
$focusVal = $subjectMetrics[$focusKey];

/* Overall = average */
$overall = (int)round( array_sum($subjectVals) / $n );

/* Consistency label */
$consistencyLabel = $streak >= 14 ? 'Excellent' : ($streak >= 7 ? 'Improving' : 'Needs Attention');
$consistencyColor = $streak >= 14 ? '#10B981' : ($streak >= 7 ? '#F59E0B' : '#EF4444');

/* ─── SVG radar chart (octagon) ─── */
$cx = 160; $cy = 160; $maxR = 120;
$angleStep = 2 * M_PI / $n;

$studentPts = []; $targetPts = []; $grid80 = []; $grid60 = []; $grid40 = [];

foreach ($subjectVals as $i => $val) {
    $angle = $i * $angleStep - M_PI / 2;
    $r     = $val / 100 * $maxR;
    $studentPts[] = round($cx + $r * cos($angle), 1) . ',' . round($cy + $r * sin($angle), 1);
    /* Target = 90% of max */
    $rt = 0.9 * $maxR;
    $targetPts[]  = round($cx + $rt * cos($angle), 1) . ',' . round($cy + $rt * sin($angle), 1);
    foreach ([80, 60, 40] as $pct) {
        $rg = $pct / 100 * $maxR;
        ${'grid' . $pct}[] = round($cx + $rg * cos($angle), 1) . ',' . round($cy + $rg * sin($angle), 1);
    }
}

/* ─── SVG line chart (progress over time, 12 weeks) ─── */
$lineW = 340; $lineH = 120;
$linePoints = [];
for ($w = 0; $w < 12; $w++) {
    $v = max(20, min(100, $overall - 15 + $w * 1.8 + (sin($w * 0.8) * 4)));
    $x = round($w / 11 * ($lineW - 20) + 10, 1);
    $y = round($lineH - ($v / 100 * ($lineH - 20)) - 10, 1);
    $linePoints[] = "$x,$y";
}
$linePolyline = implode(' ', $linePoints);
/* Fill path (close below) */
$lineFill = 'M' . str_replace(',', ' ', $linePoints[0]);
foreach (array_slice($linePoints, 1) as $pt) {
    $lineFill .= ' L' . str_replace(',', ', ', $pt);
}
$lineFill .= " L{$lineW},{$lineH} L0,{$lineH} Z";

/* Sparkline helper (per subject, 6 pts) */
function cnm_sparkline(int $base, int $trend): string {
    $pts = [];
    for ($i = 0; $i < 6; $i++) {
        $y = 18 - max(2, min(18, ($base + $trend * $i / 5) / 100 * 16 + sin($i * 0.9) * 2));
        $x = $i * 14;
        $pts[] = "$x,$y";
    }
    return implode(' ', $pts);
}
?>
<div class="cnm-pr-wrapper" id="rewireRadarWrapper">

    <!-- ══════════════════════════════════════
         1. HEADER
    ═══════════════════════════════════════ -->
    <div class="cnm-pr-header">
        <div class="cnm-pr-header-left">
            <div class="cnm-pr-icon-badge">📡</div>
            <div>
                <p class="cnm-pr-greeting-micro">Good Morning,</p>
                <h2 class="cnm-pr-greeting"><?php echo esc_html($dto->userName); ?> 👋</h2>
                <p class="cnm-pr-sub">Track what's improving. Strengthen what matters. Every small improvement counts.</p>
            </div>
        </div>
        <div class="cnm-pr-telemetry">
            <div class="cnm-pr-chip">
                <span class="cnm-pr-chip-lbl">Day Streak</span>
                <span class="cnm-pr-chip-val" style="color:var(--primary-gold);">🔥 <?php echo $streak; ?> Days</span>
            </div>
            <div class="cnm-pr-chip">
                <span class="cnm-pr-chip-lbl">Total XP</span>
                <span class="cnm-pr-chip-val" style="color:#A78BFA;"><?php echo number_format($totalXp); ?> XP</span>
            </div>
            <div class="cnm-pr-chip">
                <span class="cnm-pr-chip-lbl">Student</span>
                <span class="cnm-pr-chip-val" style="color:var(--text-primary);"><?php echo esc_html($firstName); ?></span>
            </div>
            <div class="cnm-pr-chip">
                <span class="cnm-pr-chip-lbl">Program</span>
                <span class="cnm-pr-chip-val" style="color:#60A5FA;"><?php echo esc_html($targetExam); ?> OS</span>
            </div>
        </div>
    </div>

    <!-- ══════════════════════════════════════
         2. FOUR KPI CARDS
    ═══════════════════════════════════════ -->
    <div class="cnm-pr-kpi-grid">

        <!-- Overall Progress circular -->
        <div class="cnm-card cnm-glass-card cnm-pr-kpi" style="border-left:4px solid var(--primary-gold);">
            <div style="position:relative; width:64px; height:64px; flex-shrink:0;">
                <svg width="64" height="64" viewBox="0 0 64 64">
                    <circle cx="32" cy="32" r="26" fill="none" stroke="rgba(255,255,255,0.06)" stroke-width="6"/>
                    <circle cx="32" cy="32" r="26" fill="none" stroke="var(--primary-gold)" stroke-width="6"
                            stroke-dasharray="<?php echo round(163 * $overall / 100, 1); ?> 163"
                            stroke-dashoffset="0" stroke-linecap="round"
                            style="transform:rotate(-90deg);transform-origin:center;"/>
                </svg>
                <span style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:800;color:var(--primary-gold);"><?php echo $overall; ?>%</span>
            </div>
            <div>
                <span class="cnm-label-small">Overall Progress</span>
                <div style="font-size:18px; font-weight:800; color:var(--primary-gold); margin-top:2px;"><?php echo $overall; ?>%</div>
                <span style="font-size:10px; color:var(--text-muted);">+<?php echo max(1,($streak%5)+1); ?>% this week</span>
            </div>
        </div>

        <!-- Strongest Area -->
        <div class="cnm-card cnm-glass-card cnm-pr-kpi" style="border-left:4px solid #10B981;">
            <div class="cnm-pr-kpi-icon" style="background:rgba(16,185,129,.15); color:#10B981;">⭐</div>
            <div>
                <span class="cnm-label-small">Strongest Area</span>
                <div style="font-size:15px; font-weight:800; color:#10B981; margin-top:2px;"><?php echo esc_html($strongestKey); ?></div>
                <span style="font-size:12px; font-weight:700; color:#10B981;"><?php echo $strongestVal; ?>%</span>
            </div>
        </div>

        <!-- Focus Area -->
        <div class="cnm-card cnm-glass-card cnm-pr-kpi" style="border-left:4px solid #EF4444;">
            <div class="cnm-pr-kpi-icon" style="background:rgba(239,68,68,.12); color:#EF4444;">🎯</div>
            <div>
                <span class="cnm-label-small">Focus Area</span>
                <div style="font-size:15px; font-weight:800; color:#EF4444; margin-top:2px;"><?php echo esc_html($focusKey); ?></div>
                <span style="font-size:12px; font-weight:700; color:#EF4444;"><?php echo $focusVal; ?>%</span>
            </div>
        </div>

        <!-- Consistency Score -->
        <div class="cnm-card cnm-glass-card cnm-pr-kpi" style="border-left:4px solid <?php echo $consistencyColor; ?>;">
            <div class="cnm-pr-kpi-icon" style="background:<?php echo $consistencyColor; ?>18; color:<?php echo $consistencyColor; ?>;">📊</div>
            <div>
                <span class="cnm-label-small">Consistency Score</span>
                <div style="font-size:18px; font-weight:800; color:<?php echo $consistencyColor; ?>; margin-top:2px;"><?php echo min(100, $streak * 3); ?>%</div>
                <span style="font-size:10px; font-weight:700; color:<?php echo $consistencyColor; ?>;"><?php echo $consistencyLabel; ?></span>
            </div>
        </div>

    </div>

    <!-- ══════════════════════════════════════
         3. THREE-COLUMN MAIN WORKSPACE
    ═══════════════════════════════════════ -->
    <div class="cnm-pr-main-grid">

        <!-- ── LEFT: Progress Radar Summary list ── -->
        <div class="cnm-card cnm-glass-card" style="padding:20px;">
            <div class="cnm-pr-panel-hdr">
                <span class="cnm-pr-panel-title">📋 Radar Summary</span>
                <span class="cnm-badge-gold" style="font-size:9.5px; padding:2px 8px;">LIVE</span>
            </div>
            <!-- Legend -->
            <div style="display:flex; gap:14px; margin:10px 0 14px;">
                <div style="display:flex; align-items:center; gap:5px;"><span class="cnm-pr-legend-dot" style="background:var(--primary-gold);"></span><span style="font-size:10.5px; color:var(--text-muted);">Current</span></div>
                <div style="display:flex; align-items:center; gap:5px;"><span class="cnm-pr-legend-dot" style="background:#3B82F6;"></span><span style="font-size:10.5px; color:var(--text-muted);">Target (90%)</span></div>
            </div>
            <!-- Rows -->
            <?php
            // reset sort for display
            $displayMetrics = $subjectMetrics;
            arsort($displayMetrics);
            foreach ($displayMetrics as $label => $val) :
                $g   = $weeklyGrowth[$label];
                $pct = max(4, $val);
                $bar = $val > 80 ? 'var(--primary-gold)' : ($val > 65 ? '#10B981' : ($val > 50 ? '#3B82F6' : '#EF4444'));
            ?>
            <div class="cnm-pr-row">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                    <span style="font-size:12px; font-weight:700; color:var(--text-primary);"><?php echo esc_html($label); ?></span>
                    <div style="display:flex; align-items:center; gap:8px;">
                        <span style="font-size:11px; font-weight:700; color:<?php echo $g >= 0 ? '#10B981' : '#EF4444'; ?>;">
                            <?php echo $g >= 0 ? '+' : ''; ?><?php echo $g; ?>%
                        </span>
                        <span style="font-size:13px; font-weight:800; color:<?php echo $bar; ?>;"><?php echo $val; ?>%</span>
                    </div>
                </div>
                <div style="height:5px; background:rgba(255,255,255,0.05); border-radius:3px; overflow:hidden;">
                    <div style="height:100%; width:<?php echo $pct; ?>%; background:<?php echo $bar; ?>; border-radius:3px; transition:width .8s ease;"></div>
                </div>
                <!-- 90% target marker -->
                <div style="position:relative; height:4px; margin-top:-4px;">
                    <div style="position:absolute; left:90%; top:0; width:2px; height:100%; background:#3B82F6; opacity:.7;"></div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- ── CENTER: Radar chart ── -->
        <div class="cnm-card cnm-glass-card" style="padding:20px;">
            <div class="cnm-pr-panel-hdr">
                <span class="cnm-pr-panel-title">🎯 Progress Radar Chart</span>
                <!-- Time filter tabs -->
                <div class="cnm-pr-tabs" id="radarTabs">
                    <button class="cnm-pr-tab active" data-tab="week">This Week</button>
                    <button class="cnm-pr-tab" data-tab="month">This Month</button>
                    <button class="cnm-pr-tab" data-tab="quarter">Last 3 Months</button>
                </div>
            </div>

            <!-- Legend -->
            <div style="display:flex; gap:14px; margin:8px 0 0;">
                <div style="display:flex; align-items:center; gap:5px;"><span class="cnm-pr-legend-dot" style="background:var(--primary-gold);"></span><span style="font-size:10.5px; color:var(--text-muted);">Current Performance</span></div>
                <div style="display:flex; align-items:center; gap:5px;"><span class="cnm-pr-legend-dot" style="background:#3B82F6; border-radius:0; width:14px; height:2px;"></span><span style="font-size:10.5px; color:var(--text-muted);">Target Performance</span></div>
            </div>

            <!-- SVG Radar -->
            <div style="display:flex; justify-content:center; margin-top:8px;">
                <svg width="320" height="320" viewBox="0 0 320 320" style="overflow:visible;">
                    <!-- Grid rings -->
                    <polygon points="<?php echo implode(' ',$grid80); ?>" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1"/>
                    <polygon points="<?php echo implode(' ',$grid60); ?>" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1"/>
                    <polygon points="<?php echo implode(' ',$grid40); ?>" fill="none" stroke="rgba(255,255,255,0.05)" stroke-width="1"/>
                    <!-- Ring labels -->
                    <text x="<?php echo $cx+4; ?>" y="<?php echo $cy - 0.8*$maxR - 4; ?>" fill="rgba(255,255,255,0.25)" font-size="9">80%</text>
                    <text x="<?php echo $cx+4; ?>" y="<?php echo $cy - 0.6*$maxR - 4; ?>" fill="rgba(255,255,255,0.25)" font-size="9">60%</text>
                    <text x="<?php echo $cx+4; ?>" y="<?php echo $cy - 0.4*$maxR - 4; ?>" fill="rgba(255,255,255,0.25)" font-size="9">40%</text>
                    <!-- Axis lines -->
                    <?php for ($i = 0; $i < $n; $i++) :
                        $a = $i * $angleStep - M_PI / 2;
                        $ex = round($cx + $maxR * cos($a), 1);
                        $ey = round($cy + $maxR * sin($a), 1);
                    ?>
                    <line x1="<?php echo $cx; ?>" y1="<?php echo $cy; ?>" x2="<?php echo $ex; ?>" y2="<?php echo $ey; ?>" stroke="rgba(255,255,255,0.07)" stroke-width="1"/>
                    <?php endfor; ?>
                    <!-- Target polygon (90%) -->
                    <polygon points="<?php echo implode(' ',$targetPts); ?>" fill="rgba(59,130,246,0.06)" stroke="#3B82F6" stroke-width="1.5" stroke-dasharray="5,4"/>
                    <!-- Student polygon -->
                    <polygon points="<?php echo implode(' ',$studentPts); ?>" fill="rgba(245,158,11,0.14)" stroke="var(--primary-gold)" stroke-width="2"/>
                    <!-- Vertex dots -->
                    <?php foreach ($studentPts as $sp) :
                        [$px,$py] = explode(',',$sp);
                    ?>
                    <circle cx="<?php echo $px; ?>" cy="<?php echo $py; ?>" r="4.5" fill="var(--primary-gold)" stroke="#050505" stroke-width="1.5"/>
                    <?php endforeach; ?>
                    <!-- Axis labels -->
                    <?php for ($i = 0; $i < $n; $i++) :
                        $a  = $i * $angleStep - M_PI / 2;
                        $lr = $maxR + 24;
                        $lx = round($cx + $lr * cos($a), 1);
                        $ly = round($cy + $lr * sin($a), 1);
                        $ta = $lx < $cx - 5 ? 'end' : ($lx > $cx + 5 ? 'start' : 'middle');
                    ?>
                    <text x="<?php echo $lx; ?>" y="<?php echo $ly; ?>" text-anchor="<?php echo $ta; ?>" dominant-baseline="middle"
                          fill="rgba(255,255,255,0.6)" font-size="10.5" font-weight="600" font-family="inherit">
                        <?php echo $subjectKeys[$i]; ?>
                    </text>
                    <?php endfor; ?>
                </svg>
            </div>
        </div>

        <!-- ── RIGHT: Line chart + AI Insights + Weekly Plan ── -->
        <div style="display:flex; flex-direction:column; gap:14px;">

            <!-- Progress Over Time -->
            <div class="cnm-card cnm-glass-card" style="padding:18px;">
                <div class="cnm-pr-panel-hdr">
                    <span class="cnm-pr-panel-title">📈 Progress Over Time</span>
                    <span style="font-size:10px; color:#10B981; font-weight:700;">+<?php echo max(1,($streak%5)+1); ?>% ↑</span>
                </div>
                <!-- SVG Line Chart -->
                <div style="margin-top:12px; overflow:hidden; border-radius:8px;">
                    <svg width="100%" viewBox="0 0 <?php echo $lineW; ?> <?php echo $lineH; ?>" preserveAspectRatio="none" style="display:block;">
                        <defs>
                            <linearGradient id="prLineGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="rgba(245,158,11,0.35)"/>
                                <stop offset="100%" stop-color="rgba(245,158,11,0)"/>
                            </linearGradient>
                        </defs>
                        <!-- Grid lines -->
                        <?php foreach ([0.25, 0.5, 0.75] as $fy) : $gridY = round($lineH * $fy); ?>
                        <line x1="0" y1="<?php echo $gridY; ?>" x2="<?php echo $lineW; ?>" y2="<?php echo $gridY; ?>" stroke="rgba(255,255,255,0.04)" stroke-width="1"/>
                        <?php endforeach; ?>
                        <!-- Fill -->
                        <path d="<?php echo $lineFill; ?>" fill="url(#prLineGrad)"/>
                        <!-- Line -->
                        <polyline points="<?php echo $linePolyline; ?>" fill="none" stroke="var(--primary-gold)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <!-- Latest dot -->
                        <?php $lastPt = end($linePoints); [$ldx,$ldy] = explode(',',$lastPt); ?>
                        <circle cx="<?php echo $ldx; ?>" cy="<?php echo $ldy; ?>" r="4" fill="var(--primary-gold)" stroke="#000" stroke-width="1.5"/>
                    </svg>
                </div>
                <!-- Week labels -->
                <div style="display:flex; justify-content:space-between; margin-top:4px;">
                    <?php foreach (['W1','','W3','','W5','','W7','','W9','','W11','Now'] as $wl) : ?>
                    <span style="font-size:9px; color:var(--text-muted);"><?php echo $wl; ?></span>
                    <?php endforeach; ?>
                </div>
                <p style="font-size:12px; color:#10B981; font-weight:700; margin:10px 0 0;">
                    You're improving consistently. Keep going! 💪
                </p>
            </div>

            <!-- AI Insights -->
            <div class="cnm-card cnm-glass-card" style="padding:16px;">
                <div class="cnm-pr-panel-hdr">
                    <span class="cnm-pr-panel-title">🤖 AI Insights</span>
                    <span class="cnm-label-small" style="color:#A78BFA;">LIVE</span>
                </div>
                <div style="display:flex; flex-direction:column; gap:8px; margin-top:10px;">
                    <?php
                    $insights = [
                        ['🟢', "#10B981", "{$strongestKey} and " . ($isNeet ? 'Biology' : 'Mathematics') . " are your superpowers."],
                        ['🟡', "#F59E0B", "{$focusKey} needs more deliberate practice sessions."],
                        ['🔵', "#60A5FA", "Your consistency is becoming your biggest competitive advantage."],
                    ];
                    foreach ($insights as $ins) :
                    ?>
                    <div style="display:flex; gap:9px; align-items:flex-start; padding:9px 12px; background:<?php echo $ins[1]; ?>0e; border:1px solid <?php echo $ins[1]; ?>33; border-radius:8px;">
                        <span style="font-size:14px; flex-shrink:0; margin-top:1px;"><?php echo $ins[0]; ?></span>
                        <span style="font-size:12px; color:var(--text-secondary); line-height:1.45;"><?php echo esc_html($ins[2]); ?></span>
                    </div>
                    <?php endforeach; ?>
                    <!-- Future AI slot -->
                    <div style="padding:9px 12px; background:rgba(124,58,237,0.06); border:1px dashed rgba(124,58,237,0.3); border-radius:8px; text-align:center; opacity:.8;">
                        <span style="font-size:11px; color:#A78BFA; font-weight:700;">🔮 AI Progress Forecast — Coming Soon</span>
                    </div>
                </div>
            </div>

            <!-- Weekly Improvement Plan -->
            <div class="cnm-card cnm-glass-card" style="padding:16px;">
                <div class="cnm-pr-panel-hdr">
                    <span class="cnm-pr-panel-title">📋 Weekly Plan</span>
                </div>
                <div style="display:flex; flex-direction:column; gap:7px; margin-top:10px;">
                    <?php
                    $plans = [
                        ["Solve 30–40 {$focusKey} questions",         'High',   '#EF4444'],
                        ['Revise core formulas daily (30 min)',        'High',   '#EF4444'],
                        ['Attempt 2 additional mock tests this week',  'Medium', '#F59E0B'],
                        ["Strengthen {$strongestKey} with advanced Qs", 'Low',  '#10B981'],
                    ];
                    foreach ($plans as $pl) :
                    ?>
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:10px; padding:9px 12px; background:rgba(255,255,255,0.02); border:1px solid var(--border-color); border-radius:8px;">
                        <div style="display:flex; gap:8px; align-items:flex-start;">
                            <span style="font-size:13px; flex-shrink:0; margin-top:1px;">→</span>
                            <span style="font-size:12px; color:var(--text-secondary); line-height:1.4;"><?php echo esc_html($pl[0]); ?></span>
                        </div>
                        <div style="display:flex; flex-direction:column; gap:3px; align-items:flex-end; flex-shrink:0;">
                            <span style="font-size:9.5px; font-weight:700; padding:2px 7px; border-radius:8px; background:<?php echo $pl[2]; ?>1a; color:<?php echo $pl[2]; ?>;"><?php echo $pl[1]; ?></span>
                            <span style="font-size:9px; color:var(--text-muted);">Impact</span>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>

        </div>

    </div>

    <!-- ══════════════════════════════════════
         4. SUBJECT-WISE TREND TABLE
    ═══════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" style="padding:22px; margin-top:16px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
            <span class="cnm-pr-panel-title">📊 Subject-wise Trend</span>
            <div style="display:flex; gap:8px;">
                <span class="cnm-pr-tab active" style="cursor:default;">All Subjects</span>
            </div>
        </div>
        <!-- Table header -->
        <div class="cnm-pr-table-hdr">
            <span style="flex:2;">Subject / Skill</span>
            <span style="flex:1; text-align:center;">Trend (6W)</span>
            <span style="flex:1; text-align:center;">Current</span>
            <span style="flex:1; text-align:center;">Weekly Δ</span>
            <span style="flex:1; text-align:center;">Status</span>
        </div>
        <!-- Table rows -->
        <?php
        $statusMap = fn($v) => $v >= 80 ? ['Elite','#10B981'] : ($v >= 65 ? ['On Track','#F59E0B'] : ($v >= 50 ? ['Building','#3B82F6'] : ['Focus Now','#EF4444']));
        foreach ($displayMetrics as $label => $val) :
            $g     = $weeklyGrowth[$label];
            $gc    = $g >= 0 ? '#10B981' : '#EF4444';
            $spark = cnm_sparkline($val, $g);
            [$stLabel, $stColor] = $statusMap($val);
            $barW   = max(4, $val);
        ?>
        <div class="cnm-pr-table-row">
            <div style="flex:2; display:flex; align-items:center; gap:10px;">
                <div style="width:32px; height:32px; border-radius:8px; background:rgba(245,158,11,0.1); border:1px solid rgba(245,158,11,0.25); display:flex; align-items:center; justify-content:center; font-size:14px; flex-shrink:0;">📚</div>
                <div>
                    <div style="font-size:12.5px; font-weight:700; color:var(--text-primary);"><?php echo esc_html($label); ?></div>
                    <div style="height:4px; width:80px; background:rgba(255,255,255,0.05); border-radius:2px; margin-top:4px; overflow:hidden;">
                        <div style="height:100%; width:<?php echo $barW; ?>%; background:var(--primary-gold); border-radius:2px;"></div>
                    </div>
                </div>
            </div>
            <!-- Sparkline -->
            <div style="flex:1; display:flex; justify-content:center; align-items:center;">
                <svg width="70" height="22" viewBox="0 0 70 22" style="overflow:visible;">
                    <polyline points="<?php echo $spark; ?>" fill="none" stroke="var(--primary-gold)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/>
                    <?php $spPts = explode(' ',$spark); $lsp = end($spPts); [$spx,$spy] = explode(',',$lsp); ?>
                    <circle cx="<?php echo $spx; ?>" cy="<?php echo $spy; ?>" r="2.5" fill="var(--primary-gold)"/>
                </svg>
            </div>
            <div style="flex:1; text-align:center; font-size:14px; font-weight:800; color:var(--text-primary);"><?php echo $val; ?>%</div>
            <div style="flex:1; text-align:center; font-size:13px; font-weight:800; color:<?php echo $gc; ?>;"><?php echo ($g >= 0 ? '+' : '') . $g; ?>%</div>
            <div style="flex:1; text-align:center;">
                <span style="font-size:10.5px; font-weight:700; padding:3px 10px; border-radius:10px; background:<?php echo $stColor; ?>1a; color:<?php echo $stColor; ?>;"><?php echo $stLabel; ?></span>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <!-- ══════════════════════════════════════
         5. FOOTER BANNER
    ═══════════════════════════════════════ -->
    <div class="cnm-pr-footer" style="margin-top:20px;">
        <div>
            <div class="cnm-pr-footer-text">Track progress. Identify gaps. Strengthen consistency.</div>
            <div class="cnm-pr-footer-sub">Small improvements. Big results.</div>
        </div>
        <div class="cnm-pr-cta-pill">
            🚀 Stay On Radar, Stay On Track
        </div>
    </div>

</div>

<style>
/* ════════════════════════════════════════════════════════
   REWIRE → Progress Radar Styles
   GitHub Insights / Apple Fitness Trends / Strava aesthetic
   ════════════════════════════════════════════════════════ */

.cnm-pr-wrapper { display:flex; flex-direction:column; font-family:inherit; }

/* Header */
.cnm-pr-header {
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:16px;
    background:var(--card-bg, rgba(20,20,20,0.65));
    border:1px solid var(--border-color);
    border-left:4px solid #3B82F6;
    border-radius:16px; padding:22px 26px;
    backdrop-filter:blur(14px);
    box-shadow:0 0 40px rgba(59,130,246,0.07), 0 8px 32px rgba(0,0,0,0.4);
    margin-bottom:18px;
}
.cnm-pr-header-left { display:flex; align-items:center; gap:14px; }
.cnm-pr-icon-badge {
    width:48px; height:48px; border-radius:14px;
    background:rgba(59,130,246,0.12); border:1px solid rgba(59,130,246,0.3);
    display:flex; align-items:center; justify-content:center; font-size:22px;
}
.cnm-pr-greeting-micro { font-size:11px; color:var(--text-muted); margin:0; text-transform:uppercase; letter-spacing:.5px; }
.cnm-pr-greeting {
    font-size:22px; font-weight:800; margin:2px 0;
    background:linear-gradient(135deg,#FFFFFF 0%,#60A5FA 100%);
    -webkit-background-clip:text; -webkit-text-fill-color:transparent;
}
.cnm-pr-sub { font-size:12.5px; color:var(--text-secondary); margin:0; max-width:460px; line-height:1.4; }
.cnm-pr-telemetry { display:flex; gap:10px; flex-wrap:wrap; }
.cnm-pr-chip {
    background:rgba(255,255,255,0.03); border:1px solid var(--border-color);
    padding:8px 14px; border-radius:10px;
    display:flex; flex-direction:column; gap:2px;
    min-width:88px; text-align:center;
}
.cnm-pr-chip-lbl { font-size:9.5px; text-transform:uppercase; letter-spacing:.5px; color:var(--text-muted); font-weight:700; }
.cnm-pr-chip-val { font-size:13px; font-weight:800; }

/* KPI grid — 4 cols */
.cnm-pr-kpi-grid {
    display:grid; grid-template-columns:repeat(4,1fr); gap:12px;
    margin-bottom:18px;
}
.cnm-pr-kpi {
    display:flex; align-items:center; gap:12px;
    padding:16px;
}
.cnm-pr-kpi-icon {
    width:40px; height:40px; border-radius:10px; flex-shrink:0;
    display:flex; align-items:center; justify-content:center; font-size:18px;
}

/* Main 3-col */
.cnm-pr-main-grid {
    display:grid; grid-template-columns:260px 1fr 280px; gap:14px;
}

/* Panel headers */
.cnm-pr-panel-hdr { display:flex; justify-content:space-between; align-items:center; margin-bottom:4px; }
.cnm-pr-panel-title { font-size:13.5px; font-weight:800; color:var(--text-primary); }
.cnm-pr-legend-dot { width:10px; height:10px; border-radius:50%; display:inline-block; }

/* Summary list rows */
.cnm-pr-row { margin-bottom:12px; }
.cnm-pr-row:last-child { margin-bottom:0; }

/* Time filter tabs */
.cnm-pr-tabs { display:flex; gap:4px; }
.cnm-pr-tab {
    background:transparent; border:1px solid var(--border-color);
    color:var(--text-muted); padding:4px 10px; border-radius:6px;
    font-size:10.5px; font-weight:700; cursor:pointer; transition:all .2s;
}
.cnm-pr-tab.active { border-color:#3B82F6; color:#60A5FA; background:rgba(59,130,246,0.1); }
.cnm-pr-tab:hover:not(.active) { border-color:var(--primary-gold); color:var(--primary-gold); }

/* Trend table */
.cnm-pr-table-hdr {
    display:flex; padding:8px 12px;
    background:rgba(255,255,255,0.025);
    border:1px solid var(--border-color);
    border-radius:8px 8px 0 0;
    font-size:10.5px; font-weight:700; text-transform:uppercase;
    letter-spacing:.4px; color:var(--text-muted);
}
.cnm-pr-table-row {
    display:flex; align-items:center; padding:12px;
    border:1px solid var(--border-color); border-top:none;
    transition:background .15s;
}
.cnm-pr-table-row:last-child { border-radius:0 0 8px 8px; }
.cnm-pr-table-row:hover { background:rgba(59,130,246,0.04); }

/* Footer */
.cnm-pr-footer {
    display:flex; justify-content:space-between; align-items:center;
    flex-wrap:wrap; gap:14px;
    padding:22px 26px;
    background:linear-gradient(135deg,rgba(59,130,246,0.12) 0%,rgba(59,130,246,0.04) 100%);
    border:1px solid rgba(59,130,246,0.25);
    border-radius:16px; backdrop-filter:blur(10px);
}
.cnm-pr-footer-text { font-size:17px; font-weight:800; color:#fff; }
.cnm-pr-footer-sub { font-size:11px; color:var(--text-muted); margin-top:3px; }
.cnm-pr-cta-pill {
    padding:10px 20px; border-radius:20px;
    background:linear-gradient(135deg,rgba(245,158,11,0.2),rgba(245,158,11,0.08));
    border:1px solid rgba(245,158,11,0.35);
    color:var(--primary-gold); font-size:13px; font-weight:800;
    white-space:nowrap;
}

/* Responsive */
@media (max-width:1150px) {
    .cnm-pr-main-grid { grid-template-columns:220px 1fr; }
    .cnm-pr-main-grid > :last-child { grid-column:1/-1; display:grid; grid-template-columns:1fr 1fr; }
    .cnm-pr-kpi-grid { grid-template-columns:repeat(2,1fr); }
}
@media (max-width:768px) {
    .cnm-pr-main-grid { grid-template-columns:1fr; }
    .cnm-pr-main-grid > :last-child { grid-template-columns:1fr; }
    .cnm-pr-kpi-grid { grid-template-columns:repeat(2,1fr); }
    .cnm-pr-telemetry { flex-wrap:wrap; gap:8px; }
    .cnm-pr-tabs { flex-wrap:wrap; }
    .cnm-pr-table-hdr,
    .cnm-pr-table-row { flex-wrap:wrap; gap:6px; }
}
</style>

<script>
/* ── Radar time-filter tab switcher (visual only) ── */
(function(){
    'use strict';
    var tabs = document.querySelectorAll('#radarTabs .cnm-pr-tab');
    tabs.forEach(function(t){
        t.addEventListener('click', function(){
            tabs.forEach(function(x){ x.classList.remove('active'); });
            t.classList.add('active');
        });
    });
})();
</script>
