<?php
/**
 * REWIRE Mindset Workspace Template
 * Renders Mindset Home, Inner Study Script, Self-Definition Statement, and MVD.
 *
 * @var array $payload
 * @var int $studentId
 */

$workspace   = $payload['workspace'] ?? [];
$prompts     = $payload['curriculum_prompts'] ?? [];
$mvd         = $workspace['mvd'] ?? [];
$innerScript = $workspace['inner_script'] ?? [];
$selfDef     = $workspace['self_definition'] ?? [];
$lang        = $innerScript['language'] ?? 'en';
$revision    = (int) ($workspace['revision'] ?? 1);

// Wave 2: Mental Armor Studio HUD inputs (computed only from this student's own SSR payload).
$rwTrialExpiredRo  = empty($payload['is_parent_view']) && (!empty($is_trial_expired_readonly) || !empty($payload['is_trial_expired_readonly']) || !empty($workspace['is_trial_expired_readonly']));
$rwReadOnly        = !empty($payload['is_parent_view']) || !empty($payload['read_only']) || $rwTrialExpiredRo;
$rwMvdComponents   = is_array($mvd['components'] ?? null) ? $mvd['components'] : [];
$rwMvdTotal        = count($rwMvdComponents);
$rwMvdDone         = count(array_filter($rwMvdComponents, static fn($c) => is_array($c) && !empty($c['completed'])));
$rwScriptKeys      = ['childhood_conditioning', 'inherited_beliefs', 'effort_value_judgments', 'test_session_energy', 'patterns_avoidances'];
$rwScriptDone      = count(array_filter($rwScriptKeys, static fn($k) => trim((string) ($innerScript[$k] ?? '')) !== ''));
$rwPillarsDone     = 0;
foreach (['pillar_1', 'pillar_2', 'pillar_3'] as $rwPk) {
    if (trim((string) ($selfDef[$rwPk]['trait'] ?? '')) !== '' && trim((string) ($selfDef[$rwPk]['proof'] ?? '')) !== '') {
        $rwPillarsDone++;
    }
}
$rwOldPattern      = trim((string) ($selfDef['old_script'] ?? ''));
$rwNewIdentity     = trim((string) ($selfDef['winner_mantra'] ?? $selfDef['mantra'] ?? ''));
if ($rwNewIdentity === '') {
    $rwNewIdentity = trim((string) ($selfDef['pillar_1']['trait'] ?? ''));
}
$rwMvdIsActive     = !empty($mvd['is_active_today']);
?>
<div class="cnm-rewire-container" id="cnm-rewire-workspace-root" data-revision="<?php echo esc_attr((string)$revision); ?>" data-student-id="<?php echo esc_attr((string)$studentId); ?>">
    <!-- Top Hero / Gentle Orientation -->
    <div class="cnm-rewire-hero">
<?php if (!empty($rwTrialExpiredRo) && function_exists('cnm_render_pro_upgrade_gate_html')) { echo cnm_render_pro_upgrade_gate_html(['program' => 'rewire', 'is_readonly_banner' => true]); } ?>
        <div class="cnm-rewire-hero-badge" data-cnm-lex="rewire.hero.badge"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.hero.badge', (int) $studentId, 'STUDY HABITS & CALM') : 'REWIRE · Mindset & Study Pattern'); ?></div>
        <h1 data-cnm-lex="rewire.hero.title"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.hero.title', (int) $studentId, 'Study Habits & Calm') : 'Mindset Workspace'); ?></h1>
        <p class="cnm-rewire-hero-lead" data-cnm-lex="rewire.hero.sub">
            <?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.hero.sub', (int) $studentId, 'Simple private tools to stay steady, handle study stress, and keep going even on tough days.') : 'Mindset and study-pattern workspace for competitive preparation.'); ?>
        </p>
        <div class="cnm-rewire-privacy-pill" role="status">
            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true" focusable="false">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <span><span class="cnm-rw-privacy-tag">[Private to student]</span> Your personal reflections and journal entries are strictly private.</span>
        </div>
    </div>

    <!-- Navigation Strip -->
    <div class="cnm-rewire-nav-strip" role="tablist" aria-label="Rewire sections">
        <button type="button" class="cnm-rewire-tab-btn active" role="tab" aria-selected="true" aria-controls="section-mvd" id="tab-mvd">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span data-cnm-lex="rewire.tab.mvd"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.tab.mvd', (int) $studentId, 'Light-Day Plan') : 'Minimum Viable Day (MVD)'); ?></span>
        </button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" aria-controls="section-script" id="tab-script">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/></svg>
            <span data-cnm-lex="rewire.tab.script"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.tab.script', (int) $studentId, 'Study Thoughts Check') : 'Inner Study Script'); ?></span>
        </button>
        <button type="button" class="cnm-rewire-tab-btn" role="tab" aria-selected="false" aria-controls="section-identity" id="tab-identity">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
            <span data-cnm-lex="rewire.tab.identity"><?php echo esc_html(function_exists('cnm_lex') ? cnm_lex('rewire.tab.identity', (int) $studentId, 'My Student Promise') : 'Self-Definition Statement'); ?></span>
        </button>
    </div>

    <?php
    $rwNextTitle = ($rwMvdIsActive || $rwMvdDone < $rwMvdTotal)
        ? "Complete Your Next Minimum Viable Day (MVD) Block ({$rwMvdDone}/{$rwMvdTotal} done)"
        : "Anchor 1 Proof in Your Self-Definition Statement";
    $rwNextCtaText = ($rwMvdIsActive || $rwMvdDone < $rwMvdTotal)
        ? "Go to Next MVD Block →"
        : "Open Self-Definition Statement →";
    ?>
    <!-- 1 Next Step Hero Card with Single Guidance -->
    <div class="cnm-rewire-card cnm-rw-next-step-card" id="cnmRwNextStepCard">
        <div class="cnm-rw-next-head">
            <span class="cnm-rw-next-badge">🎯 YOUR #1 MINDSET STEP RIGHT NOW</span>
            <span class="cnm-rw-privacy-tag" style="color: #6EE7B7; font-size: 11.5px; font-weight: 600;">[Private to student]</span>
        </div>
        <h2 class="cnm-rw-next-title" id="cnmRwNextStepTitle"><?php echo esc_html($rwNextTitle); ?></h2>
        <p class="cnm-rw-next-sub" id="cnmRwNextStepSub">
            One small, achievable action protects your learning rhythm and builds steady momentum.
        </p>

        <p class="cnm-next-step-guidance" id="cnmRwNextGuidance" style="font-size: 13.5px; color: #94A3B8; margin-top: 8px;">
            Keeping a daily 15–30 min subject touch protects consistency. Hitting your chosen floor counts as real progress.
        </p>

        <div style="margin-top: 16px;">
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-primary" id="cnmRwNextStepCta" style="min-height: 44px; min-width: 44px;">
                <span><?php echo esc_html($rwNextCtaText); ?></span>
            </button>
        </div>
    </div>

    <?php
    $rwMvdMaxSafe      = max(1, $rwMvdTotal);
    $rwMvdShieldPct    = (int) round(($rwMvdDone / $rwMvdMaxSafe) * 100);
    $rwArmorDoneCount  = $rwMvdDone + $rwScriptDone + $rwPillarsDone;
    $rwArmorTotalCount = $rwMvdMaxSafe + 5 + 3;
    $rwArmorPct        = (int) round(($rwArmorDoneCount / max(1, $rwArmorTotalCount)) * 100);

    $rwShieldBarChartData = [
        'value'    => $rwMvdDone,
        'max'      => $rwMvdMaxSafe,
        'segments' => 10,
        'label'    => 'Streak Shield Charge',
        'unit'     => 'of ' . $rwMvdMaxSafe . ' Blocks',
        'accent'   => 'emerald',
    ];

    $rwArmorDonutChartData = [
        'centerValue' => $rwArmorDoneCount . '/' . $rwArmorTotalCount,
        'centerLabel' => 'Armor Ready',
        'slices'      => [
            ['label' => 'MVD Blocks',        'value' => $rwMvdDone,     'color' => '#10B981'],
            ['label' => 'Mindset Re-Coding', 'value' => $rwScriptDone,  'color' => '#38BDF8'],
            ['label' => 'Identity Pillars',  'value' => $rwPillarsDone, 'color' => '#A855F7'],
        ],
    ];
    ?>
    <!-- Gamified Mode Only: Mental Armor Telemetry Strip -->
    <section class="cnm-gchart-grid cnm-gamified-only" id="cnmOperatorHqCharts" aria-label="Mental Armor Telemetry Strip" style="margin-bottom: 20px;">
        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">STREAK SHIELD ENERGY BAR</span>
                <span class="cnm-gchart-badge" id="cnmRwShieldBadge"><?php echo (int) $rwMvdDone; ?> / <?php echo (int) $rwMvdMaxSafe; ?> MVD (<?php echo (int) $rwMvdShieldPct; ?>%)</span>
            </div>
            <div class="cnm-gchart-mount"
                 id="cnmRwShieldChart"
                 data-cnm-chart="segmented-xp-bar"
                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($rwShieldBarChartData, JSON_UNESCAPED_SLASHES)); ?>">
            </div>
        </div>

        <div class="cnm-gchart-card">
            <div class="cnm-gchart-head">
                <span class="cnm-gchart-eyebrow">MENTAL ARMOR BALANCE</span>
                <span class="cnm-gchart-badge" id="cnmRwArmorBadge"><?php echo (int) $rwArmorPct; ?>% Equipped</span>
            </div>
            <div class="cnm-gchart-mount"
                 id="cnmRwArmorChart"
                 data-cnm-chart="donut-ring"
                 data-cnm-chart-data="<?php echo esc_attr((string) wp_json_encode($rwArmorDonutChartData, JSON_UNESCAPED_SLASHES)); ?>">
            </div>
        </div>
    </section>

    <!-- Wave 2: Mental Battery & Friction Check (self-reported, device-only, never sent to server) -->
    <section class="cnm-rw-cog-hud" id="cnmRwCognitiveHud" aria-labelledby="cnmRwCogHudTitle" data-student-id="<?php echo esc_attr((string) $studentId); ?>" data-read-only="<?php echo $rwReadOnly ? '1' : '0'; ?>">
        <div class="cnm-rw-cog-head">
            <div>
                <span class="cnm-rw-eyebrow">MENTAL ARMOR STUDIO · 10-SECOND CHECK-IN</span>
                <h2 id="cnmRwCogHudTitle" class="cnm-rw-cog-title">Mental Battery &amp; Friction Check</h2>
                <p class="cnm-rw-cog-sub">A quick self-check, not a test or a score. Your taps stay on this device only and reset each day.</p>
            </div>
        </div>
        <div class="cnm-rw-cog-grid">
            <!-- Tile 1: Battery -->
            <div class="cnm-rw-cog-tile">
                <div class="cnm-rw-cog-tile-label" id="cnmRwBatteryLabel">How charged do you feel right now?</div>
                <div class="cnm-rw-battery" role="radiogroup" aria-labelledby="cnmRwBatteryLabel">
                    <?php for ($rwLvl = 1; $rwLvl <= 5; $rwLvl++): ?>
                        <button type="button" class="cnm-rw-battery-seg" role="radio" aria-checked="false" data-battery-level="<?php echo (int) $rwLvl; ?>" aria-label="<?php echo esc_attr('Battery level ' . $rwLvl . ' of 5'); ?>" <?php disabled($rwReadOnly); ?>></button>
                    <?php endfor; ?>
                    <span class="cnm-rw-battery-cap" aria-hidden="true"></span>
                </div>
                <p class="cnm-rw-cog-readout" id="cnmRwBatteryReadout" aria-live="polite">Tap a bar to check in. Any level is okay.</p>
            </div>
            <!-- Tile 2: Start-friction gauge -->
            <div class="cnm-rw-cog-tile">
                <div class="cnm-rw-cog-tile-label" id="cnmRwFrictionLabel">How hard does starting feel?</div>
                <div class="cnm-rw-friction-wrap">
                    <svg class="cnm-rw-friction-gauge" viewBox="0 0 120 68" aria-hidden="true" focusable="false">
                        <defs>
                            <linearGradient id="cnmRwFrictionGrad" x1="0" y1="0" x2="1" y2="0">
                                <stop offset="0%" stop-color="#4ADE80"/>
                                <stop offset="55%" stop-color="#F2B84B"/>
                                <stop offset="100%" stop-color="#F87171"/>
                            </linearGradient>
                        </defs>
                        <path d="M10 60 A50 50 0 0 1 110 60" fill="none" stroke="#1E2C42" stroke-width="10" stroke-linecap="round"/>
                        <path d="M10 60 A50 50 0 0 1 110 60" fill="none" stroke="url(#cnmRwFrictionGrad)" stroke-width="10" stroke-linecap="round" opacity="0.9"/>
                        <g id="cnmRwFrictionNeedle" class="cnm-rw-friction-needle" style="transform: rotate(-90deg);">
                            <line x1="60" y1="60" x2="60" y2="18" stroke="#F4F7FC" stroke-width="3" stroke-linecap="round"/>
                        </g>
                        <circle cx="60" cy="60" r="6" fill="#F2B84B"/>
                    </svg>
                </div>
                <div class="cnm-rw-friction-chips" role="radiogroup" aria-labelledby="cnmRwFrictionLabel">
                    <button type="button" class="cnm-rw-chip" role="radio" aria-checked="false" data-friction="smooth" <?php disabled($rwReadOnly); ?>><span class="cnm-rw-dot cnm-rw-dot--smooth" aria-hidden="true"></span><span>Smooth</span></button>
                    <button type="button" class="cnm-rw-chip" role="radio" aria-checked="false" data-friction="sticky" <?php disabled($rwReadOnly); ?>><span class="cnm-rw-dot cnm-rw-dot--sticky" aria-hidden="true"></span><span>Sticky</span></button>
                    <button type="button" class="cnm-rw-chip" role="radio" aria-checked="false" data-friction="heavy" <?php disabled($rwReadOnly); ?>><span class="cnm-rw-dot cnm-rw-dot--heavy" aria-hidden="true"></span><span>Heavy</span></button>
                </div>
                <p class="cnm-rw-cog-readout" id="cnmRwFrictionReadout" aria-live="polite">Pick one. There is no wrong answer.</p>
                <button type="button" class="cnm-rw-link-btn" id="cnmRwFrictionMvdBtn" hidden>Open my Minimum Viable Day &rarr;</button>
            </div>
            <!-- Tile 3: Real workspace progress (own SSR data) -->
            <div class="cnm-rw-cog-tile">
                <div class="cnm-rw-cog-tile-label">My workspace so far</div>
                <ul class="cnm-rw-progress-list">
                    <li>
                        <span>MVD pieces done today</span>
                        <strong><?php echo (int) $rwMvdDone; ?>/<?php echo (int) max(0, $rwMvdTotal); ?></strong>
                        <span class="cnm-rw-mini-bar" aria-hidden="true"><span style="width: <?php echo esc_attr((string) ($rwMvdTotal > 0 ? (int) round(($rwMvdDone / $rwMvdTotal) * 100) : 0)); ?>%;"></span></span>
                    </li>
                    <li>
                        <span>Inner Study Script prompts reflected</span>
                        <strong><?php echo (int) $rwScriptDone; ?>/5</strong>
                        <span class="cnm-rw-mini-bar" aria-hidden="true"><span style="width: <?php echo esc_attr((string) ((int) round(($rwScriptDone / 5) * 100))); ?>%;"></span></span>
                    </li>
                    <li>
                        <span>Identity pillars with proof</span>
                        <strong><?php echo (int) $rwPillarsDone; ?>/3</strong>
                        <span class="cnm-rw-mini-bar" aria-hidden="true"><span style="width: <?php echo esc_attr((string) ((int) round(($rwPillarsDone / 3) * 100))); ?>%;"></span></span>
                    </li>
                </ul>
                <p class="cnm-rw-cog-readout"><?php echo $rwMvdIsActive ? 'Today is marked as an MVD day. Your floor is the whole goal.' : 'Fill these in at your own pace. Nothing here expires.'; ?></p>
            </div>
        </div>
    </section>

    <!-- Toast Notification -->
    <div id="cnm-rewire-toast" class="cnm-rewire-toast" role="alert" aria-live="polite">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#10B981" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
        <span id="cnm-rewire-toast-text">Changes saved successfully.</span>
    </div>

    <!-- Inline Conflict Banner -->
    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner" style="display: none; background: #2B1515; border: 1px solid #EF4444; border-radius: 8px; padding: 14px 18px; margin-bottom: 20px; color: #FCA5A5; font-size: 14px;" role="alert">
        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#EF4444" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span id="cnm-rewire-conflict-msg">Workspace was updated in another tab or session. Your local changes are preserved in draft.</span>
            </div>
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary" onclick="window.location.reload();" style="border-color: #EF4444; color: #FEE2E2; padding: 6px 14px; font-size: 13px;">
                Reload &amp; Reconcile
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- SECTION 1: MINIMUM VIABLE DAY (MVD) -->
    <!-- ================================================================= -->
    <div id="section-mvd" class="cnm-rewire-section" role="tabpanel" aria-labelledby="tab-mvd">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">Defining Your Minimum Viable Day (MVD)</h2>
                    <p class="cnm-rewire-card-sub">A flexible, self-compassionate baseline: Consistency without pressure. Choose your floor hours on low-energy or recovery days.</p>
                </div>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <label class="cnm-rewire-label" style="margin: 0; min-height: 44px; display: inline-flex; align-items: center; gap: 8px; cursor: pointer;">
                        <input type="checkbox" id="mvd-toggle-active" <?php echo !empty($mvd['is_active_today']) ? 'checked' : ''; ?> style="width: 22px; height: 22px; accent-color: #F2B84B; cursor: pointer;">
                        <span>Today is an MVD Day</span>
                    </label>
                </div>
            </div>

            <!-- Progressive Disclosure Drawer: Full vs Floor Hours & Identity Shift -->
            <div class="cnm-progressive-drawer" id="cnmRwMvdConfigDrawer" data-drawer-id="cnmRwMvdConfigDrawer" style="margin-top: 16px; margin-bottom: 20px;">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmRwMvdConfigDrawer">
                    <span class="cnm-progressive-drawer__toggle-label">⚙️ Customize Full vs. Floor Hours &amp; Identity Shift Preview</span>
                    <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
                </button>
                <div class="cnm-progressive-drawer__body">
                    <!-- Wave 2: Identity Shift Banner (private to student) -->
                    <section class="cnm-rw-identity-banner" id="cnmRwIdentityShift" aria-label="Identity shift" style="margin-bottom: 20px;">
                        <div class="cnm-rw-identity-col cnm-rw-identity-col--old">
                            <span class="cnm-rw-identity-tag">Old default pattern</span>
                            <p class="cnm-rw-identity-text"><?php echo esc_html($rwOldPattern !== '' ? $rwOldPattern : 'Not written yet. Name the old story in your Self-Definition Statement.'); ?></p>
                        </div>
                        <div class="cnm-rw-identity-arrow" aria-hidden="true">&rarr;</div>
                        <div class="cnm-rw-identity-col cnm-rw-identity-col--new">
                            <span class="cnm-rw-identity-tag">High-agency exam identity</span>
                            <p class="cnm-rw-identity-text"><?php echo esc_html($rwNewIdentity !== '' ? $rwNewIdentity : 'Write the identity you are practising, one small proof at a time.'); ?></p>
                        </div>
                        <button type="button" class="cnm-rw-link-btn" id="cnmRwIdentityEditBtn">Edit in Self-Definition &rarr;</button>
                    </section>

                    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                        <div style="background: #0D1624; border: 1px solid #203148; border-radius: 10px; padding: 16px;">
                            <span style="color: #60A5FA; font-size: 12px; font-weight: 700; text-transform: uppercase;">The Full Day (Ideal)</span>
                            <h3 style="color: #F4F7FC; margin: 6px 0 8px; font-size: 18px;">Full Capacity</h3>
                            <p style="font-size: 12.5px; color: #8E9CAE; margin: 0 0 12px;">Planned effort across subjects, problem-solving, and concept review.</p>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <input type="number" id="mvd-hero-hours" class="cnm-rewire-input" style="width: 100px; min-height: 44px;" min="4" max="16" step="0.5" value="<?php echo esc_attr((string)($mvd['hero_hours'] ?? 8.0)); ?>">
                                <span style="font-size: 13px; color: #BBC7D8;">hours</span>
                            </div>
                        </div>

                        <div style="background: #0D1624; border: 1px solid #F2B84B; border-radius: 10px; padding: 16px;">
                            <span style="color: #F2B84B; font-size: 12px; font-weight: 700; text-transform: uppercase;">The MVD (The Floor)</span>
                            <h3 style="color: #F4F7FC; margin: 6px 0 8px; font-size: 18px;">Student-Chosen Floor</h3>
                            <p style="font-size: 12.5px; color: #8E9CAE; margin: 0 0 12px;">Your student-chosen minimum to keep light touch with your subjects without guilt when tired or recovering.</p>
                            <div style="display: flex; align-items: center; gap: 8px;">
                                <input type="number" id="mvd-floor-hours" class="cnm-rewire-input" style="width: 100px; min-height: 44px;" min="1" max="6" step="0.5" value="<?php echo esc_attr((string)($mvd['mvd_hours'] ?? 2.5)); ?>">
                                <span style="font-size: 13px; color: #BBC7D8;">hours</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <h3 style="color: #F4F7FC; font-size: 16px; margin: 20px 0 12px;">The 4 MVD Components</h3>
            <div class="cnm-mvd-grid">
                <?php
                $components = $mvd['components'] ?? [];
                foreach ($components as $idx => $comp):
                    $isComp = !empty($comp['completed']);
                ?>
                <div class="cnm-mvd-item <?php echo $isComp ? 'completed' : ''; ?>" id="mvd-comp-card-<?php echo esc_attr((string)$idx); ?>">
                    <div>
                        <div class="cnm-mvd-item-header">
                            <h4 class="cnm-mvd-item-title"><?php echo esc_html($comp['title'] ?? ''); ?></h4>
                            <span class="cnm-mvd-duration-badge"><?php echo esc_html((string)($comp['duration_minutes'] ?? 30)); ?> min</span>
                        </div>
                        <p class="cnm-mvd-item-desc"><?php echo esc_html($comp['description'] ?? ''); ?></p>
                    </div>
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; cursor: pointer; color: #D3DFEE; min-height: 44px; padding: 4px 0;">
                        <input type="checkbox" class="mvd-comp-checkbox" data-index="<?php echo esc_attr((string)$idx); ?>" <?php echo $isComp ? 'checked' : ''; ?> <?php disabled($rwReadOnly); ?> style="width: 20px; height: 20px; accent-color: #10B981; cursor: pointer;">
                        <span>Mark completed today</span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="cnm-rewire-form-group" style="margin-top: 20px;">
                <label for="mvd-notes" class="cnm-rewire-label">MVD Reflections or Daily Notes (Private)</label>
                <textarea id="mvd-notes" class="cnm-rewire-textarea" <?php disabled($rwReadOnly); ?> placeholder="How did today feel? Remember: hitting your student-chosen MVD is a solid win. No guilt."><?php echo esc_textarea($mvd['notes'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-mvd-notes" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered from previous session</span>
            </div>

            <button type="button" id="btn-save-mvd" class="cnm-rewire-btn cnm-rewire-btn-primary" <?php disabled($rwReadOnly); ?>>
                Save MVD Settings
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- SECTION 2: INNER STUDY SCRIPT -->
    <!-- ================================================================= -->
    <div id="section-script" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-script">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">Uncovering Your Inner Study Script</h2>
                    <p class="cnm-rewire-card-sub">Reflect honestly on the background beliefs and attitudes that shape your day-to-day study sessions.</p>
                </div>
                <div style="display: flex; gap: 8px;">
                    <button type="button" class="cnm-rewire-btn <?php echo ($lang === 'en') ? 'cnm-rewire-btn-primary' : 'cnm-rewire-btn-secondary'; ?>" id="btn-script-lang-en">English</button>
                    <button type="button" class="cnm-rewire-btn <?php echo ($lang === 'hinglish') ? 'cnm-rewire-btn-primary' : 'cnm-rewire-btn-secondary'; ?>" id="btn-script-lang-hinglish">Hinglish</button>
                </div>
            </div>

            <!-- Category 1: Childhood Conditioning -->
            <div class="cnm-prompt-box">
                <div class="cnm-prompt-box-title" id="script-cat1-title">
                    <?php echo ($lang === 'hinglish') ? '🏡 Bachpan Ki Conditioning' : '🏡 Childhood Conditioning'; ?>
                </div>
                <ul class="cnm-prompt-list" id="script-cat1-prompts">
                    <?php
                    $qKey = ($lang === 'hinglish') ? 'inner_script_questions_hinglish' : 'inner_script_questions_en';
                    $cat1Questions = $prompts[$qKey]['childhood_conditioning']['questions'] ?? [];
                    foreach ($cat1Questions as $q):
                    ?>
                        <li><?php echo esc_html($q); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="cnm-rewire-form-group">
                <label for="script-childhood" class="cnm-rewire-label">My Childhood Reflection:</label>
                <textarea id="script-childhood" class="cnm-rewire-textarea" placeholder="Reflect on the atmosphere around studying while growing up..."><?php echo esc_textarea($innerScript['childhood_conditioning'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-script-childhood" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered from previous session</span>
            </div>

            <!-- Category 2: Inherited Beliefs -->
            <div class="cnm-prompt-box">
                <div class="cnm-prompt-box-title" id="script-cat2-title">
                    <?php echo ($lang === 'hinglish') ? '💖 Chhupe Hue Beliefs Aur Emotions' : '💖 Inherited Beliefs & Emotional Associations'; ?>
                </div>
                <ul class="cnm-prompt-list" id="script-cat2-prompts">
                    <?php
                    $cat2Questions = $prompts[$qKey]['inherited_beliefs']['questions'] ?? [];
                    foreach ($cat2Questions as $q):
                    ?>
                        <li><?php echo esc_html($q); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="cnm-rewire-form-group">
                <label for="script-inherited" class="cnm-rewire-label">My Subconscious Beliefs Reflection:</label>
                <textarea id="script-inherited" class="cnm-rewire-textarea" placeholder="Do you fear high scores or attach guilt to taking breaks?..."><?php echo esc_textarea($innerScript['inherited_beliefs'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-script-inherited" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered from previous session</span>
            </div>

            <!-- Category 3: Effort & Value Judgments -->
            <div class="cnm-prompt-box">
                <div class="cnm-prompt-box-title" id="script-cat3-title">
                    <?php echo ($lang === 'hinglish') ? '⏳ Effort Aur Value Ka Judgement' : '⏳ Effort & Value Judgments'; ?>
                </div>
                <ul class="cnm-prompt-list" id="script-cat3-prompts">
                    <?php
                    $cat3Questions = $prompts[$qKey]['effort_value_judgments']['questions'] ?? [];
                    foreach ($cat3Questions as $q):
                    ?>
                        <li><?php echo esc_html($q); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="cnm-rewire-form-group">
                <label for="script-effort" class="cnm-rewire-label">My Effort & Value Reflection:</label>
                <textarea id="script-effort" class="cnm-rewire-textarea" placeholder="Do you lower expectations because a chapter feels too difficult?..."><?php echo esc_textarea($innerScript['effort_value_judgments'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-script-effort" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered from previous session</span>
            </div>

            <!-- Category 4: Test/Session Energy -->
            <div class="cnm-prompt-box">
                <div class="cnm-prompt-box-title" id="script-cat4-title">
                    <?php echo ($lang === 'hinglish') ? '🎯 Test/Study Session Energy' : '🎯 Test / Study Session Energy'; ?>
                </div>
                <ul class="cnm-prompt-list" id="script-cat4-prompts">
                    <?php
                    $cat4Questions = $prompts[$qKey]['test_session_energy']['questions'] ?? [];
                    foreach ($cat4Questions as $q):
                    ?>
                        <li><?php echo esc_html($q); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="cnm-rewire-form-group">
                <label for="script-energy" class="cnm-rewire-label">My Energy & Reaction to Setbacks:</label>
                <textarea id="script-energy" class="cnm-rewire-textarea" placeholder="How do you feel before and after practice tests? Is a lower score personal or feedback?..."><?php echo esc_textarea($innerScript['test_session_energy'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-script-energy" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered from previous session</span>
            </div>

            <!-- Category 5: Patterns & Avoidance Tactics -->
            <div class="cnm-prompt-box">
                <div class="cnm-prompt-box-title" id="script-cat5-title">
                    <?php echo ($lang === 'hinglish') ? '⚡ Patterns Aur Avoidance Tactics' : '⚡ Patterns & Avoidance Tactics'; ?>
                </div>
                <ul class="cnm-prompt-list" id="script-cat5-prompts">
                    <?php
                    $cat5Questions = $prompts[$qKey]['patterns_avoidances']['questions'] ?? [];
                    foreach ($cat5Questions as $q):
                    ?>
                        <li><?php echo esc_html($q); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <div class="cnm-rewire-form-group">
                <label for="script-patterns" class="cnm-rewire-label">My Patterns & Avoidances Reflection:</label>
                <textarea id="script-patterns" class="cnm-rewire-textarea" placeholder="What avoidance tactics appear when resistance is high? (e.g. cleaning desk, switching to easy problems)..."><?php echo esc_textarea($innerScript['patterns_avoidances'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-script-patterns" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered from previous session</span>
            </div>

            <button type="button" id="btn-save-script" class="cnm-rewire-btn cnm-rewire-btn-primary">
                Save Inner Study Script
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- SECTION 3: SELF-DEFINITION STATEMENT -->
    <!-- ================================================================= -->
    <div id="section-identity" class="cnm-rewire-section" style="display: none;" role="tabpanel" aria-labelledby="tab-identity">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">The Self-Definition Statement: Building a Grounded Identity</h2>
                    <p class="cnm-rewire-card-sub">Action-based identity for sustained learning. Actions flow from how you define yourself and your effort.</p>
                </div>
            </div>

            <!-- Phase 1: Old Script -->
            <div style="background: #0D1624; border: 1px solid #28374D; border-radius: 10px; padding: 18px; margin-bottom: 20px;">
                <span style="color: #F87171; font-size: 12px; font-weight: 700; text-transform: uppercase;">Phase 1: The Old Script (The Limiting Belief)</span>
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-top: 10px;">
                    <div>
                        <label for="selfdef-old-script" class="cnm-rewire-label">What I used to believe about myself:</label>
                        <input type="text" id="selfdef-old-script" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['old_script'] ?? ''); ?>" placeholder="e.g. I am a slow student who panics under pressure.">
                        <span class="cnm-draft-indicator" id="draft-ind-selfdef-old-script" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>
                    <div>
                        <label for="selfdef-painful-result" class="cnm-rewire-label">The unhelpful result:</label>
                        <input type="text" id="selfdef-painful-result" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['painful_result'] ?? ''); ?>" placeholder="e.g. Avoiding hard problems, checking clock constantly.">
                        <span class="cnm-draft-indicator" id="draft-ind-selfdef-painful-result" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
                    </div>
                </div>
            </div>

            <!-- Phase 2: The Three Core Pillars -->
            <h3 style="color: #F4F7FC; font-size: 16px; margin: 20px 0 10px;">Phase 2: Defining Your Core Pillars (The New Truth)</h3>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px; margin-bottom: 20px;">
                <!-- Pillar 1 -->
                <div style="background: #0D1624; border: 1px solid #203148; border-radius: 10px; padding: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <strong style="color: #F2B84B; font-size: 14px;">Pillar 1: Discipline</strong>
                    </div>
                    <label class="cnm-rewire-label" style="font-size: 12px;">Action-Based Trait:</label>
                    <input type="text" id="selfdef-p1-trait" class="cnm-rewire-input" style="margin-bottom: 8px;" value="<?php echo esc_attr($selfDef['pillar_1']['trait'] ?? 'I am consistent and show up every day.'); ?>">
                    <label class="cnm-rewire-label" style="font-size: 12px;">Proof / Supporting Tool:</label>
                    <input type="text" id="selfdef-p1-proof" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['pillar_1']['proof'] ?? 'I execute my Minimum Viable Day (MVD) without pressure.'); ?>">
                </div>

                <!-- Pillar 2 -->
                <div style="background: #0D1624; border: 1px solid #203148; border-radius: 10px; padding: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <strong style="color: #60A5FA; font-size: 14px;">Pillar 2: Focus</strong>
                    </div>
                    <label class="cnm-rewire-label" style="font-size: 12px;">Action-Based Trait:</label>
                    <input type="text" id="selfdef-p2-trait" class="cnm-rewire-input" style="margin-bottom: 8px;" value="<?php echo esc_attr($selfDef['pillar_2']['trait'] ?? 'I am present and steady in my work.'); ?>">
                    <label class="cnm-rewire-label" style="font-size: 12px;">Proof / Supporting Tool:</label>
                    <input type="text" id="selfdef-p2-proof" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['pillar_2']['proof'] ?? 'I complete my focused study blocks without distractions.'); ?>">
                </div>

                <!-- Pillar 3 -->
                <div style="background: #0D1624; border: 1px solid #203148; border-radius: 10px; padding: 16px;">
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
                        <strong style="color: #34D399; font-size: 14px;">Pillar 3: Resilience</strong>
                    </div>
                    <label class="cnm-rewire-label" style="font-size: 12px;">Action-Based Trait:</label>
                    <input type="text" id="selfdef-p3-trait" class="cnm-rewire-input" style="margin-bottom: 8px;" value="<?php echo esc_attr($selfDef['pillar_3']['trait'] ?? 'I am a learner who adapts calmly to setbacks.'); ?>">
                    <label class="cnm-rewire-label" style="font-size: 12px;">Proof / Supporting Tool:</label>
                    <input type="text" id="selfdef-p3-proof" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['pillar_3']['proof'] ?? 'I use every mistake to update my Learning Ledger.'); ?>">
                </div>
            </div>

            <!-- Phase 3: The Mantra -->
            <div class="cnm-rewire-form-group">
                <label for="selfdef-mantra" class="cnm-rewire-label">Phase 3: The Identity Statement (Present Tense)</label>
                <textarea id="selfdef-mantra" class="cnm-rewire-textarea" style="font-size: 15px; font-weight: 500; color: #F4F7FC; border-color: #F2B84B;"><?php echo esc_textarea($selfDef['winner_mantra'] ?? 'I am a persistent, disciplined student who prioritizes effort over outcome. I learn calmly from every mistake and remain focused when challenged. I am running my own race.'); ?></textarea>
                <span class="cnm-draft-indicator" id="draft-ind-selfdef-mantra" style="display: none; font-size: 11.5px; color: #F2B84B; margin-top: 4px;">Draft recovered</span>
            </div>

            <button type="button" id="btn-save-selfdef" class="cnm-rewire-btn cnm-rewire-btn-primary">
                Save Self-Definition Statement
            </button>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';

    const root = document.getElementById('cnm-rewire-workspace-root');
    const studentId = root ? (root.getAttribute('data-student-id') || '0') : '0';
    let currentRevision = root ? parseInt(root.getAttribute('data-revision') || '1', 10) : 1;

    // Helper: Generate client action_id
    function generateActionId(prefix) {
        return (prefix || 'act_rw_') + Date.now() + '_' + Math.random().toString(36).substring(2, 9);
    }

    // Helper: LocalStorage draft keys
    function draftKey(fieldId) {
        return `cnm_rewire_draft_${studentId}_${fieldId}`;
    }

    function saveDraft(fieldId, val) {
        try {
            if (val && val.trim() !== '') {
                localStorage.setItem(draftKey(fieldId), val);
            } else {
                localStorage.removeItem(draftKey(fieldId));
            }
        } catch (e) {}
    }

    function clearDraft(fieldId) {
        try {
            localStorage.removeItem(draftKey(fieldId));
            const ind = document.getElementById('draft-ind-' + fieldId);
            if (ind) ind.style.display = 'none';
        } catch (e) {}
    }

    function restoreDraft(fieldId) {
        try {
            const saved = localStorage.getItem(draftKey(fieldId));
            const elem = document.getElementById(fieldId);
            if (saved && elem && saved !== elem.value) {
                elem.value = saved;
                const ind = document.getElementById('draft-ind-' + fieldId);
                if (ind) ind.style.display = 'block';
            }
        } catch (e) {}
    }

    // Stable pending action_id per form scope (reused across network retries until success)
    function getPendingActionId(scope) {
        const k = `cnm_rewire_pending_act_${studentId}_${scope}`;
        let act = localStorage.getItem(k);
        if (!act) {
            act = generateActionId('act_' + scope + '_');
            localStorage.setItem(k, act);
        }
        return act;
    }

    function clearPendingActionId(scope) {
        try {
            localStorage.removeItem(`cnm_rewire_pending_act_${studentId}_${scope}`);
        } catch (e) {}
    }

    // Inline conflict banner helper
    function showConflictBanner(msg) {
        const banner = document.getElementById('cnm-rewire-conflict-banner');
        const msgEl = document.getElementById('cnm-rewire-conflict-msg');
        if (msg && msgEl) {
            msgEl.textContent = msg;
        }
        if (banner) {
            banner.style.display = 'block';
            banner.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    // Bind auto-save drafts for text fields and clear pending action_id on input
    const fieldScopeMap = {
        'mvd-notes': 'mvd',
        'script-childhood': 'script',
        'script-inherited': 'script',
        'script-effort': 'script',
        'script-energy': 'script',
        'script-patterns': 'script',
        'selfdef-old-script': 'selfdef',
        'selfdef-painful-result': 'selfdef',
        'selfdef-mantra': 'selfdef'
    };

    const draftFieldIds = Object.keys(fieldScopeMap);

    draftFieldIds.forEach(id => {
        restoreDraft(id);
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => {
                saveDraft(id, el.value);
                clearPendingActionId(fieldScopeMap[id]);
            });
        }
    });

    // Also clear pending action ID on other inputs in MVD and SelfDef
    ['mvd-toggle-active', 'mvd-hero-hours', 'mvd-floor-hours'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('change', () => clearPendingActionId('mvd'));
            el.addEventListener('input', () => clearPendingActionId('mvd'));
        }
    });
    document.querySelectorAll('.mvd-comp-checkbox').forEach(cb => {
        cb.addEventListener('change', () => clearPendingActionId('mvd'));
    });
    ['selfdef-p1-trait', 'selfdef-p1-proof', 'selfdef-p2-trait', 'selfdef-p2-proof', 'selfdef-p3-trait', 'selfdef-p3-proof'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.addEventListener('input', () => clearPendingActionId('selfdef'));
        }
    });

    // Mobile Drawer Focus-Trap and Escape Key Handling
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const sidebar = document.getElementById('cnmSidebar');
            const menuBtn = document.getElementById('menu');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                sidebar.classList.remove('active', 'open');
                if (menuBtn) {
                    menuBtn.setAttribute('aria-expanded', 'false');
                    menuBtn.focus();
                }
            }
        } else if (e.key === 'Tab') {
            const sidebar = document.getElementById('cnmSidebar');
            if (sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('open'))) {
                const focusables = sidebar.querySelectorAll('a, button, input, [tabindex="0"]');
                if (focusables.length > 0) {
                    const first = focusables[0];
                    const last = focusables[focusables.length - 1];
                    if (e.shiftKey && document.activeElement === first) {
                        e.preventDefault();
                        last.focus();
                    } else if (!e.shiftKey && document.activeElement === last) {
                        e.preventDefault();
                        first.focus();
                    }
                }
            }
        }
    });

    // Section tab switcher
    const tabBtns = document.querySelectorAll('.cnm-rewire-tab-btn[role="tab"]');
    const sections = document.querySelectorAll('.cnm-rewire-section');

    tabBtns.forEach(btn => {
        btn.addEventListener('click', () => {
            tabBtns.forEach(b => {
                b.classList.remove('active');
                b.setAttribute('aria-selected', 'false');
            });
            sections.forEach(s => s.style.display = 'none');

            btn.classList.add('active');
            btn.setAttribute('aria-selected', 'true');
            const targetId = btn.getAttribute('aria-controls');
            const targetSection = document.getElementById(targetId);
            if (targetSection) {
                targetSection.style.display = 'block';
            }
        });
    });

    // Helper: show toast notification
    function showToast(msg) {
        const toast = document.getElementById('cnm-rewire-toast');
        const text = document.getElementById('cnm-rewire-toast-text');
        if (toast && text) {
            text.textContent = msg;
            toast.classList.add('show');
            setTimeout(() => toast.classList.remove('show'), 3500);
        }
    }

    const restRoot = (window.wpApiSettings && window.wpApiSettings.root) ? window.wpApiSettings.root.replace(/\/$/, '') : '/wp-json';
    const restNonce = (window.wpApiSettings && window.wpApiSettings.nonce) ? window.wpApiSettings.nonce : '';

    // Sync MVD toggle directly to window.CNM_PULSE_CONFIG and POST /pulse/vibe-mode
    const mvdToggleEl = document.getElementById('mvd-toggle-active');
    if (mvdToggleEl) {
        mvdToggleEl.addEventListener('change', async function() {
            const isChecked = mvdToggleEl.checked;
            const vibeMode = isChecked ? 'mvd' : 'flow';
            if (window.CNM_PULSE_CONFIG) {
                window.CNM_PULSE_CONFIG.active_vibe_mode = vibeMode;
            }
            try {
                await fetch(`${restRoot}/cnm-dashboard/v1/pulse/vibe-mode`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce
                    },
                    body: JSON.stringify({ vibe_mode: vibeMode })
                });
            } catch (err) {
                console.warn('Failed to sync pulse vibe mode:', err);
            }
        });
    }

    // Language switcher for Inner Study Script
    let currentLang = '<?php echo esc_js($lang); ?>';
    const promptsEn = <?php echo wp_json_encode($prompts['inner_script_questions_en'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const promptsHinglish = <?php echo wp_json_encode($prompts['inner_script_questions_hinglish'] ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

    function renderScriptPrompts(l) {
        const p = (l === 'hinglish') ? promptsHinglish : promptsEn;
        if (!p) return;

        function updateList(listElem, titleElem, data, defaultTitle) {
            if (!listElem) return;
            while (listElem.firstChild) {
                listElem.removeChild(listElem.firstChild);
            }
            if (data && Array.isArray(data.questions)) {
                data.questions.forEach(q => {
                    const li = document.createElement('li');
                    li.textContent = q;
                    listElem.appendChild(li);
                });
            }
            if (titleElem) {
                titleElem.textContent = (data && data.title) ? data.title : defaultTitle;
            }
        }

        updateList(document.getElementById('script-cat1-prompts'), document.getElementById('script-cat1-title'), p.childhood_conditioning, (l === 'hinglish') ? '🏡 Bachpan Ki Conditioning' : '🏡 Childhood Conditioning');
        updateList(document.getElementById('script-cat2-prompts'), document.getElementById('script-cat2-title'), p.inherited_beliefs, (l === 'hinglish') ? '💖 Chhupe Hue Beliefs Aur Emotions' : '💖 Inherited Beliefs & Emotional Associations');
        updateList(document.getElementById('script-cat3-prompts'), document.getElementById('script-cat3-title'), p.effort_value_judgments, (l === 'hinglish') ? '⏳ Effort Aur Value Ka Judgement' : '⏳ Effort & Value Judgments');
        updateList(document.getElementById('script-cat4-prompts'), document.getElementById('script-cat4-title'), p.test_session_energy, (l === 'hinglish') ? '🎯 Test/Study Session Energy' : '🎯 Test / Study Session Energy');
        updateList(document.getElementById('script-cat5-prompts'), document.getElementById('script-cat5-title'), p.patterns_avoidances, (l === 'hinglish') ? '⚡ Patterns Aur Avoidance Tactics' : '⚡ Patterns & Avoidance Tactics');
    }

    const btnEn = document.getElementById('btn-script-lang-en');
    const btnHinglish = document.getElementById('btn-script-lang-hinglish');

    if (btnEn && btnHinglish) {
        btnEn.addEventListener('click', () => {
            currentLang = 'en';
            btnEn.className = 'cnm-rewire-btn cnm-rewire-btn-primary';
            btnHinglish.className = 'cnm-rewire-btn cnm-rewire-btn-secondary';
            renderScriptPrompts('en');
        });
        btnHinglish.addEventListener('click', () => {
            currentLang = 'hinglish';
            btnHinglish.className = 'cnm-rewire-btn cnm-rewire-btn-primary';
            btnEn.className = 'cnm-rewire-btn cnm-rewire-btn-secondary';
            renderScriptPrompts('hinglish');
        });
    }

    // Save MVD
    const btnSaveMvd = document.getElementById('btn-save-mvd');
    if (btnSaveMvd) {
        btnSaveMvd.addEventListener('click', async () => {
            btnSaveMvd.disabled = true;
            btnSaveMvd.textContent = 'Saving...';

            const checkboxes = document.querySelectorAll('.mvd-comp-checkbox');
            const components = <?php echo wp_json_encode($components, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
            checkboxes.forEach(cb => {
                const idx = parseInt(cb.getAttribute('data-index'), 10);
                if (components[idx]) {
                    components[idx].completed = cb.checked;
                }
            });

            const actionId = getPendingActionId('mvd');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                is_active_today: document.getElementById('mvd-toggle-active').checked,
                hero_hours: parseFloat(document.getElementById('mvd-hero-hours').value) || 8.0,
                mvd_hours: parseFloat(document.getElementById('mvd-floor-hours').value) || 2.5,
                components: components,
                notes: document.getElementById('mvd-notes').value
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/mvd-settings`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('mvd');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload to reconcile.');
                } else if (data.success) {
                    clearPendingActionId('mvd');
                    clearDraft('mvd-notes');
                    if (data.data && data.data.revision) {
                        currentRevision = data.data.revision;
                    }
                    syncOperatorHqCharts();
                    showToast('Minimum Viable Day settings saved.');
                } else {
                    showToast('Error saving MVD: ' + (data.error || 'Unknown error'));
                }
            } catch (err) {
                showToast('Network error while saving MVD settings.');
            } finally {
                btnSaveMvd.disabled = false;
                btnSaveMvd.textContent = 'Save MVD Settings';
            }
        });
    }

    // Save Inner Study Script
    const btnSaveScript = document.getElementById('btn-save-script');
    if (btnSaveScript) {
        btnSaveScript.addEventListener('click', async () => {
            btnSaveScript.disabled = true;
            btnSaveScript.textContent = 'Saving...';

            const actionId = getPendingActionId('script');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                language: currentLang,
                childhood_conditioning: document.getElementById('script-childhood').value,
                inherited_beliefs: document.getElementById('script-inherited').value,
                effort_value_judgments: document.getElementById('script-effort').value,
                test_session_energy: document.getElementById('script-energy').value,
                patterns_avoidances: document.getElementById('script-patterns').value,
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/script-reflection`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('script');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload to reconcile.');
                } else if (data.success) {
                    clearPendingActionId('script');
                    ['script-childhood', 'script-inherited', 'script-effort', 'script-energy', 'script-patterns'].forEach(clearDraft);
                    if (data.data && data.data.revision) {
                        currentRevision = data.data.revision;
                    }
                    syncOperatorHqCharts();
                    showToast('Inner Study Script reflections saved.');
                } else {
                    showToast('Error: ' + (data.error || 'Failed to save reflections.'));
                }
            } catch (err) {
                showToast('Network error while saving Inner Study Script.');
            } finally {
                btnSaveScript.disabled = false;
                btnSaveScript.textContent = 'Save Inner Study Script';
            }
        });
    }

    // Save Self-Definition Statement
    const btnSaveSelfDef = document.getElementById('btn-save-selfdef');
    if (btnSaveSelfDef) {
        btnSaveSelfDef.addEventListener('click', async () => {
            btnSaveSelfDef.disabled = true;
            btnSaveSelfDef.textContent = 'Saving...';

            const actionId = getPendingActionId('selfdef');
            const payload = {
                action_id: actionId,
                expected_revision: currentRevision,
                old_script: document.getElementById('selfdef-old-script').value,
                painful_result: document.getElementById('selfdef-painful-result').value,
                pillar_1: {
                    name: 'Discipline',
                    trait: document.getElementById('selfdef-p1-trait').value,
                    proof: document.getElementById('selfdef-p1-proof').value,
                },
                pillar_2: {
                    name: 'Focus',
                    trait: document.getElementById('selfdef-p2-trait').value,
                    proof: document.getElementById('selfdef-p2-proof').value,
                },
                pillar_3: {
                    name: 'Resilience',
                    trait: document.getElementById('selfdef-p3-trait').value,
                    proof: document.getElementById('selfdef-p3-proof').value,
                },
                winner_mantra: document.getElementById('selfdef-mantra').value,
            };

            try {
                const res = await fetch(`${restRoot}/cnm-dashboard/v1/rewire/self-definition`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': restNonce,
                        'X-Action-ID': actionId,
                        'X-Expected-Revision': String(currentRevision)
                    },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (res.status === 409) {
                    clearPendingActionId('selfdef');
                    showConflictBanner('Conflict: Workspace was modified in another tab or session. Please reload to reconcile.');
                } else if (data.success) {
                    clearPendingActionId('selfdef');
                    ['selfdef-old-script', 'selfdef-painful-result', 'selfdef-mantra'].forEach(clearDraft);
                    if (data.data && data.data.revision) {
                        currentRevision = data.data.revision;
                    }
                    syncOperatorHqCharts();
                    showToast('Self-Definition Statement saved.');
                } else {
                    showToast('Error: ' + (data.error || 'Failed to save statement.'));
                }
            } catch (err) {
                showToast('Network error while saving Self-Definition.');
            } finally {
                btnSaveSelfDef.disabled = false;
                btnSaveSelfDef.textContent = 'Save Self-Definition Statement';
            }
        });
    }

    function syncOperatorHqCharts() {
        const strip = document.getElementById('cnmOperatorHqCharts');
        if (!strip) return;
        const mvdBoxes = document.querySelectorAll('.mvd-comp-checkbox');
        const mvdMax = Math.max(1, mvdBoxes.length);
        let mvdDone = 0;
        mvdBoxes.forEach(cb => { if (cb.checked) mvdDone++; });

        const scriptIds = ['script-childhood', 'script-inherited', 'script-effort', 'script-energy', 'script-patterns'];
        let scriptDone = 0;
        scriptIds.forEach(id => {
            const el = document.getElementById(id);
            if (el && (el.value || '').trim() !== '') scriptDone++;
        });

        const pillarPairs = [
            ['selfdef-p1-trait', 'selfdef-p1-proof'],
            ['selfdef-p2-trait', 'selfdef-p2-proof'],
            ['selfdef-p3-trait', 'selfdef-p3-proof']
        ];
        let pillarsDone = 0;
        pillarPairs.forEach(pair => {
            const tEl = document.getElementById(pair[0]);
            const pEl = document.getElementById(pair[1]);
            if (tEl && pEl && (tEl.value || '').trim() !== '' && (pEl.value || '').trim() !== '') {
                pillarsDone++;
            }
        });

        const mvdPct = Math.round((mvdDone / mvdMax) * 100);
        const armorDone = mvdDone + scriptDone + pillarsDone;
        const armorTotal = mvdMax + 5 + 3;
        const armorPct = Math.round((armorDone / Math.max(1, armorTotal)) * 100);

        const shieldBadge = document.getElementById('cnmRwShieldBadge');
        const armorBadge = document.getElementById('cnmRwArmorBadge');
        const shieldMount = document.getElementById('cnmRwShieldChart');
        const armorMount = document.getElementById('cnmRwArmorChart');

        if (shieldBadge) shieldBadge.textContent = `${mvdDone} / ${mvdMax} MVD (${mvdPct}%)`;
        if (armorBadge) armorBadge.textContent = `${armorPct}% Equipped`;

        if (shieldMount) {
            shieldMount.setAttribute('data-cnm-chart-data', JSON.stringify({
                value: mvdDone,
                max: mvdMax,
                segments: 10,
                label: 'Streak Shield Charge',
                unit: `of ${mvdMax} Blocks`,
                accent: 'emerald'
            }));
        }
        if (armorMount) {
            armorMount.setAttribute('data-cnm-chart-data', JSON.stringify({
                centerValue: `${armorDone}/${armorTotal}`,
                centerLabel: 'Armor Ready',
                slices: [
                    { label: 'MVD Blocks', value: mvdDone, color: '#10B981' },
                    { label: 'Mindset Re-Coding', value: scriptDone, color: '#38BDF8' },
                    { label: 'Identity Pillars', value: pillarsDone, color: '#A855F7' }
                ]
            }));
        }
        if (window.CNM_GAMIFIED_CHARTS && typeof window.CNM_GAMIFIED_CHARTS.mountAll === 'function') {
            window.CNM_GAMIFIED_CHARTS.mountAll(strip);
        }
    }
})();
</script>

<script>
/* Wave 2: Mental Battery & Friction Check + Identity Shift shortcuts (device-local only; zero server writes). */
(function () {
    'use strict';
    var hud = document.getElementById('cnmRwCognitiveHud');
    if (!hud) { return; }
    var readOnly = hud.getAttribute('data-read-only') === '1';
    var sid = hud.getAttribute('data-student-id') || '0';
    var d = new Date();
    var dayKey = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    var KEY = 'cnm_rw_checkin_' + sid + '_' + dayKey;

    var batteryCopy = {
        1: 'Running low. Your MVD floor counts as a full win today.',
        2: 'A bit low. Pick one small MVD piece and start there.',
        3: 'Steady. A normal planned session fits well.',
        4: 'Charged. A good window for a harder chapter.',
        5: 'Fully charged. Try a timed problem set while it lasts.'
    };
    var frictionCopy = {
        smooth: { deg: -55, text: 'Starting feels easy. Begin your planned block now.' },
        sticky: { deg: 0, text: 'Use a 2-minute start: open the book and solve just one question.' },
        heavy: { deg: 55, text: 'Make it smaller. Switch on MVD mode and pick one 15-minute piece.' }
    };

    function load() {
        try { return JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; }
    }
    function save(state) {
        try { localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) {}
    }

    var state = load();
    var segs = Array.prototype.slice.call(hud.querySelectorAll('[data-battery-level]'));
    var chips = Array.prototype.slice.call(hud.querySelectorAll('[data-friction]'));
    var batteryOut = document.getElementById('cnmRwBatteryReadout');
    var frictionOut = document.getElementById('cnmRwFrictionReadout');
    var needle = document.getElementById('cnmRwFrictionNeedle');
    var mvdBtn = document.getElementById('cnmRwFrictionMvdBtn');

    var nextTitleEl    = document.getElementById('cnmRwNextStepTitle');
    var nextGuidanceEl = document.getElementById('cnmRwNextGuidance');
    var nextCtaBtn     = document.getElementById('cnmRwNextStepCta');

    function updateNextStepForBattery(level) {
        if (!nextTitleEl) return;
        if (level === 1 || level === 2) {
            nextTitleEl.textContent = 'Protect Your Energy Floor — Do 1 Light-Day Block Only';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'On lower energy days, completing just one 15–30 min block prevents momentum drop without fatigue.';
            }
        } else if (level >= 3) {
            nextTitleEl.textContent = 'Complete Your Next Daily Goal Block (Floor Progress)';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Keeping a daily 15–30 min subject touch prevents multi-day momentum decay.';
            }
        }
    }

    function updateNextStepForFriction(fKey) {
        if (!nextTitleEl) return;
        if (fKey === 'heavy') {
            nextTitleEl.textContent = 'Lower the Friction: Start with 10 Minutes Only';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Starting resistance is highest before minute 3. Bounded short blocks break activation paralysis.';
            }
        } else if (fKey === 'sticky') {
            nextTitleEl.textContent = 'Paced Progression: Step into Your Next Focus Block';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Take one clear step forward with steady pacing.';
            }
        } else if (fKey === 'smooth') {
            nextTitleEl.textContent = 'Channel Your Momentum: Complete Your Core Goals';
            if (nextGuidanceEl) {
                nextGuidanceEl.textContent = 'Capitalize on calm focus for high-yield problem solving.';
            }
        }
    }

    function paintBattery(level) {
        segs.forEach(function (s) {
            var l = parseInt(s.getAttribute('data-battery-level'), 10);
            s.classList.toggle('is-on', level > 0 && l <= level);
            s.setAttribute('aria-checked', l === level ? 'true' : 'false');
        });
        hud.setAttribute('data-battery', String(level || 0));
        if (batteryOut) { batteryOut.textContent = level ? batteryCopy[level] : 'Tap a bar to check in. Any level is okay.'; }
        if (level > 0) { updateNextStepForBattery(level); }
    }
    function paintFriction(key) {
        chips.forEach(function (c) {
            var on = c.getAttribute('data-friction') === key;
            c.classList.toggle('is-active', on);
            c.setAttribute('aria-checked', on ? 'true' : 'false');
        });
        var f = frictionCopy[key];
        if (needle) { needle.style.transform = 'rotate(' + (f ? f.deg : -90) + 'deg)'; }
        if (frictionOut) { frictionOut.textContent = f ? f.text : 'Pick one. There is no wrong answer.'; }
        if (mvdBtn) { mvdBtn.hidden = key !== 'heavy'; }
        if (key) { updateNextStepForFriction(key); }
    }

    segs.forEach(function (s) {
        s.addEventListener('click', function () {
            if (readOnly) { return; }
            state.battery = parseInt(s.getAttribute('data-battery-level'), 10) || 0;
            save(state);
            paintBattery(state.battery);
        });
    });
    chips.forEach(function (c) {
        c.addEventListener('click', function () {
            if (readOnly) { return; }
            state.friction = c.getAttribute('data-friction');
            save(state);
            paintFriction(state.friction);
        });
    });

    function openTab(id) {
        var tab = document.getElementById(id);
        if (tab) {
            tab.click();
            var panel = document.getElementById(tab.getAttribute('aria-controls'));
            if (panel && panel.scrollIntoView) { panel.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        }
    }
    if (mvdBtn) { mvdBtn.addEventListener('click', function () { openTab('tab-mvd'); }); }
    var idBtn = document.getElementById('cnmRwIdentityEditBtn');
    if (idBtn) { idBtn.addEventListener('click', function () { openTab('tab-identity'); }); }

    if (nextCtaBtn) {
        nextCtaBtn.addEventListener('click', function() {
            var mvdTab = document.getElementById('tab-mvd');
            if (mvdTab) mvdTab.click();
            var uncheckedComp = document.querySelector('.mvd-comp-checkbox:not(:checked)');
            if (uncheckedComp) {
                var compCard = uncheckedComp.closest('.cnm-mvd-item') || uncheckedComp;
                if (compCard && compCard.scrollIntoView) {
                    compCard.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                uncheckedComp.focus();
            } else {
                var idTab = document.getElementById('tab-identity');
                if (idTab) idTab.click();
            }
        });
    }

    // Progressive Disclosure Drawers Toggle Handler
    document.querySelectorAll('.cnm-progressive-drawer__toggle').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var drawer = this.closest('.cnm-progressive-drawer');
            if (!drawer) return;
            var isOpen = drawer.classList.toggle('is-open');
            this.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            var icon = this.querySelector('.cnm-progressive-drawer__toggle-icon');
            if (icon) {
                icon.textContent = isOpen ? '▴' : '▾';
            }
        });
    });

    paintBattery(parseInt(state.battery, 10) || 0);
    paintFriction(state.friction || '');
})();
</script>
