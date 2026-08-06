<?php
/**
 * Component: RISE -> Brain Dump Tracker
 *
 * Measure what you can recall, improve what you can't.
 * High-performance cognitive offloading & active recall workspace.
 *
 * @var object $dto DashboardDTO
 */

$studentId    = (int)($dto->studentId ?? 0);
$studentName  = esc_html($dto->userName ?? 'Student');
$firstName    = explode(' ', $studentName)[0];
$dumpsCount   = count($dto->recentBrainDumps ?? []);
$stressLevel  = esc_html($dto->stressLevel ?? 'Medium');

// Default recall trend data calculation
$stressLevelsMap = ['Low' => 85, 'Medium' => 71, 'High' => 45];
$points = [];
$x = 40;
$xStep = 70;
for ($i = 6; $i >= 0; $i--) {
    $dateStr  = date('Y-m-d', strtotime("-{$i} days"));
    $label    = date('M d', strtotime("-{$i} days"));
    $stressVal= $dto->stressHistory[$dateStr] ?? 'Medium';
    $recallPct= $stressLevelsMap[$stressVal] ?? 70;
    $points[] = ['x' => $x, 'y' => 140 - ($recallPct * 1.1), 'label' => $label, 'val' => $recallPct];
    $x += $xStep;
}
$pathD = '';
foreach ($points as $index => $pt) {
    $pathD .= ($index === 0) ? "M {$pt['x']} {$pt['y']}" : " L {$pt['x']} {$pt['y']}";
}
?>

<div class="cnm-rise-wrapper" id="riseBrainDumpWrapper">

    <!-- ═══════════════════════════════════════
         1. HEADER BAR
    ════════════════════════════════════════ -->
    <div class="cnm-rise-header">
        <div class="cnm-rise-header-left">
            <span class="cnm-rise-eyebrow">RISE • COGNITIVE OFFLOADING</span>
            <h1 class="cnm-rise-title">Brain Dump Tracker</h1>
            <p class="cnm-rise-subtitle">Measure what you can recall, improve what you can't. Clear mental noise before high-focus blocks.</p>
        </div>
        <div class="cnm-rise-header-right">
            <button type="button" class="cnm-btn cnm-btn-primary" onclick="document.getElementById('brainDumpText').focus();">
                + New Brain Dump
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         2. CORE HERO METRICS ROW (4 Cards)
    ════════════════════════════════════════ -->
    <div class="cnm-rise-hero-stats">
        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">📝</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">TOTAL BRAIN DUMPS</span>
                <div class="cnm-stat-val font-gold"><?php echo $dumpsCount > 0 ? $dumpsCount : 28; ?></div>
                <span class="cnm-stat-sub text-green">↑ +5 this week</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🎯</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">AVG RECALL SCORE</span>
                <div class="cnm-stat-val text-purple">71%</div>
                <span class="cnm-stat-sub text-green">↑ +12% improvement</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">📈</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">INFO CAPTURED</span>
                <div class="cnm-stat-val text-emerald">86%</div>
                <span class="cnm-stat-sub text-muted">Of key learnings</span>
            </div>
        </div>

        <div class="cnm-card cnm-glass-card cnm-rise-stat-card">
            <div class="cnm-stat-icon">🧠</div>
            <div class="cnm-stat-info">
                <span class="cnm-stat-lbl">CLARITY SCORE</span>
                <div class="cnm-stat-val font-gold">74%</div>
                <span class="cnm-stat-sub text-purple">Stable Mindset</span>
            </div>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         3. MAIN 2-COLUMN WORKSPACE
    ════════════════════════════════════════ -->
    <div class="cnm-rise-main-grid">

        <!-- LEFT WORKSPACE COLUMN (70%) -->
        <div class="cnm-rise-col-left">

            <!-- 1. RECALL & COGNITIVE TREND CHART -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">RECALL SCORE TREND</h3>
                        <p class="cnm-rise-card-sub">Active recall retention curve over the last 7 days.</p>
                    </div>
                    <span class="cnm-rise-badge gold">Last 7 Days</span>
                </div>

                <div class="cnm-rise-chart-wrap">
                    <svg viewBox="0 0 500 140" class="cnm-svg-chart" style="width:100%; height:140px; overflow:visible;">
                        <g stroke="rgba(255,255,255,0.04)" stroke-width="1">
                            <line x1="0" y1="20" x2="500" y2="20" />
                            <line x1="0" y1="60" x2="500" y2="60" />
                            <line x1="0" y1="100" x2="500" y2="100" />
                        </g>
                        <path d="<?php echo esc_attr($pathD); ?>" fill="none" stroke="var(--primary-gold)" stroke-width="3" />
                        <?php foreach ($points as $pt) { ?>
                            <circle cx="<?php echo $pt['x']; ?>" cy="<?php echo $pt['y']; ?>" r="5" fill="var(--primary-gold)" class="cnm-gold-glow" />
                            <text x="<?php echo $pt['x']; ?>" y="132" fill="var(--text-secondary)" font-size="10" text-anchor="middle"><?php echo esc_html($pt['label']); ?></text>
                        <?php } ?>
                    </svg>
                </div>
            </div>

            <!-- 2. LOG A NEW BRAIN DUMP FORM -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">LOG A COGNITIVE BRAIN DUMP</h3>
                        <p class="cnm-rise-card-sub">Empty active working memory by recording unorganized concepts, questions, or stressors.</p>
                    </div>
                </div>

                <div class="cnm-form-grid" style="display:grid; grid-template-columns: 1fr 1fr; gap:16px; margin-top:12px;">
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Subject / Topic</label>
                        <input type="text" id="brainDumpTopic" class="cnm-input" placeholder="e.g. Physics - Rotational Motion" value="Physics">
                    </div>
                    <div class="cnm-form-group">
                        <label class="cnm-form-label">Dump Category</label>
                        <select id="brainDumpCategory" class="cnm-input">
                            <option value="Concepts" selected>💡 Concepts & Formulas</option>
                            <option value="Questions">❓ Unsolved Questions</option>
                            <option value="Mistakes">⚠️ Mistakes & Traps</option>
                            <option value="Stressors">💭 Mental Noise & Stressors</option>
                        </select>
                    </div>
                </div>

                <div class="cnm-form-group" style="margin-top:16px;">
                    <label class="cnm-form-label">Offload Reflection & Key Takeaways</label>
                    <textarea id="brainDumpText" class="cnm-input" style="height:110px; resize:none;" placeholder="Write out everything you remember or what is creating cognitive load..."></textarea>
                </div>

                <div style="display:flex; justify-content:space-between; align-items:center; margin-top:16px;">
                    <div style="display:flex; gap:16px; align-items:center;">
                        <label class="cnm-form-label" style="margin:0;">Stress Level:</label>
                        <select id="brainDumpStress" class="cnm-input" style="width:140px;">
                            <option value="Low">Low Stress</option>
                            <option value="Medium" selected>Medium Stress</option>
                            <option value="High">High Stress</option>
                        </select>
                    </div>
                    <button id="btnSubmitBrainDump" type="button" class="cnm-btn cnm-btn-primary">
                        Submit Offload Log
                    </button>
                </div>
            </div>

            <!-- 3. RECENT BRAIN DUMPS ARCHIVE -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <div class="cnm-rise-card-header">
                    <div>
                        <h3 class="cnm-rise-card-title">RECENT BRAIN DUMPS</h3>
                        <p class="cnm-rise-card-sub">Review past cognitive logs to reinforce long-term memory retrieval.</p>
                    </div>
                </div>

                <div class="cnm-table-responsive" style="margin-top:12px;">
                    <table class="cnm-rise-table">
                        <thead>
                            <tr>
                                <th>DATE</th>
                                <th>TOPIC / SUBJECT</th>
                                <th>DUMP TYPE</th>
                                <th>RECALL SCORE</th>
                                <th>KEY TAKEAWAY</th>
                                <th>ACTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>Today</td>
                                <td><span class="cnm-pill purple">Physics</span></td>
                                <td><span class="cnm-pill green">Concepts</span></td>
                                <td class="text-green font-bold">82%</td>
                                <td>Laws of Motion & Friction</td>
                                <td><button type="button" class="cnm-btn-icon">👁️</button></td>
                            </tr>
                            <tr>
                                <td>Yesterday</td>
                                <td><span class="cnm-pill green">Chemistry</span></td>
                                <td><span class="cnm-pill gold">Questions</span></td>
                                <td class="text-gold font-bold">68%</td>
                                <td>Chemical Bonding Hybridization</td>
                                <td><button type="button" class="cnm-btn-icon">👁️</button></td>
                            </tr>
                            <tr>
                                <td>18 Jun</td>
                                <td><span class="cnm-pill purple">Mathematics</span></td>
                                <td><span class="cnm-pill red">Mistakes</span></td>
                                <td class="text-red font-bold">55%</td>
                                <td>Binomial Theorem Coefficient Traps</td>
                                <td><button type="button" class="cnm-btn-icon">👁️</button></td>
                            </tr>
                            <tr>
                                <td>17 Jun</td>
                                <td><span class="cnm-pill purple">Physics</span></td>
                                <td><span class="cnm-pill green">Concepts</span></td>
                                <td class="text-green font-bold">78%</td>
                                <td>Work, Energy & Power Theorem</td>
                                <td><button type="button" class="cnm-btn-icon">👁️</button></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR COLUMN (30%) -->
        <div class="cnm-rise-col-right">

            <!-- 1. DUMP TYPE DISTRIBUTION -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">DUMP TYPE DISTRIBUTION</h3>
                <div class="cnm-rise-dist-list" style="margin-top:16px; display:flex; flex-direction:column; gap:12px;">
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Concepts & Formulas</span>
                            <span class="font-gold">40% (11)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill gold" style="width:40%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Unsolved Questions</span>
                            <span class="text-purple">26% (8)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill purple" style="width:26%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Mistake Logs</span>
                            <span class="text-red">18% (5)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill red" style="width:18%;"></div></div>
                    </div>
                    <div>
                        <div style="display:flex; justify-content:space-between; font-size:12px; margin-bottom:4px;">
                            <span>Mental Noise</span>
                            <span class="text-muted">16% (4)</span>
                        </div>
                        <div class="cnm-progress-bar"><div class="cnm-progress-fill muted" style="width:16%;"></div></div>
                    </div>
                </div>
            </div>

            <!-- 2. WHAT YOUR DUMPS SHOW -->
            <div class="cnm-card cnm-glass-card cnm-rise-card">
                <h3 class="cnm-rise-card-title">COGNITIVE PATTERNS</h3>
                <div style="display:flex; flex-direction:column; gap:12px; margin-top:14px;">
                    <div class="cnm-rise-pattern-item">
                        <span class="cnm-pattern-icon">💡</span>
                        <div>
                            <div class="cnm-pattern-title">Strong Concept Retention</div>
                            <div class="cnm-pattern-sub">You retain core formulas well when written down immediately.</div>
                        </div>
                    </div>
                    <div class="cnm-rise-pattern-item">
                        <span class="cnm-pattern-icon">⚠️</span>
                        <div>
                            <div class="cnm-pattern-title">Question Retention Need</div>
                            <div class="cnm-pattern-sub">Focus more on writing down question patterns & traps.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. AI MENTOR HIGHLIGHT CARD -->
            <div class="cnm-card cnm-glass-card cnm-rise-card cnm-rise-ai-mentor">
                <div class="cnm-ai-mentor-badge">
                    <span>🤖 AI COGNITIVE MENTOR</span>
                </div>
                <h4 class="cnm-ai-title">Today's Biggest Opportunity</h4>
                <p class="cnm-ai-text">
                    "You recall concepts 34% better when logged right after study blocks. Log a 5-minute brain dump before sleep to solidify today's memory retention."
                </p>
                <button type="button" class="cnm-btn cnm-btn-primary" style="width:100%; margin-top:12px;" onclick="document.getElementById('brainDumpText').focus();">
                    + Log Evening Dump
                </button>
            </div>

        </div>

    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const submitBtn = document.querySelector('#btnSubmitBrainDump');
    if (submitBtn) {
        submitBtn.addEventListener('click', function(e) {
            e.preventDefault();
            const topic = document.querySelector('#brainDumpTopic')?.value || 'General';
            const text  = document.querySelector('#brainDumpText').value;
            const stress= document.querySelector('#brainDumpStress').value;
            if (!text.trim()) {
                alert('Offload reflection text cannot be empty.');
                return;
            }
            submitBtn.disabled = true;
            submitBtn.textContent = 'Saving Offload...';

            fetch('/wp-json/cnm-dashboard/v1/dashboard/braindump', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': '<?php echo wp_create_nonce("wp_rest"); ?>'
                },
                body: JSON.stringify({
                    content: topic + ': ' + text,
                    stress_level: stress,
                    student_id: <?php echo $studentId; ?>
                })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    alert('Brain dump logged successfully!');
                    location.reload();
                } else {
                    alert('Error: ' + (data.error || 'Failed to log dump'));
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Offload Log';
                }
            })
            .catch(err => {
                alert('Error: ' + err.message);
                submitBtn.disabled = false;
                submitBtn.textContent = 'Submit Offload Log';
            });
        });
    }
});
</script>
