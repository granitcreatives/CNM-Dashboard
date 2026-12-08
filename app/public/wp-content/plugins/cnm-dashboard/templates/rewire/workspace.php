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
            <span class="cnm-rw-privacy-tag cnm-u-color-emerald cnm-fs-xs cnm-u-font-semi">[Private to student]</span>
        </div>
        <h2 class="cnm-rw-next-title" id="cnmRwNextStepTitle"><?php echo esc_html($rwNextTitle); ?></h2>
        <p class="cnm-rw-next-sub" id="cnmRwNextStepSub">
            One small, achievable action protects your learning rhythm and builds steady momentum.
        </p>

        <p class="cnm-next-step-guidance cnm-fs-md cnm-u-color-muted cnm-u-mt-2" id="cnmRwNextGuidance">
            Keeping a daily 15–30 min subject touch protects consistency. Hitting your chosen floor counts as real progress.
        </p>

        <div class="cnm-u-mt-4">
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-primary cnm-u-minh-44 cnm-min-w-touch" id="cnmRwNextStepCta">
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
    <section class="cnm-gchart-grid cnm-gamified-only cnm-u-mb-5" id="cnmOperatorHqCharts" aria-label="Mental Armor Telemetry Strip">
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
                        <g id="cnmRwFrictionNeedle" class="cnm-rw-friction-needle cnm-u-rot-neg90">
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
    <div id="cnm-rewire-conflict-banner" class="cnm-rewire-conflict-banner cnm-u-hidden cnm-bg-error-soft cnm-border-error cnm-radius-ctrl cnm-pad-card-sm cnm-u-mb-5 cnm-text-error cnm-fs-base" role="alert">
        <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-flex-wrap cnm-gap-2">
            <div class="cnm-u-flex cnm-u-items-center cnm-gap-2">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#EF4444" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                <span id="cnm-rewire-conflict-msg">Workspace was updated in another tab or session. Your local changes are preserved in draft.</span>
            </div>
            <button type="button" class="cnm-rewire-btn cnm-rewire-btn-secondary cnm-bc-error cnm-text-error cnm-pad-btn-sm cnm-fs-md" onclick="window.location.reload();">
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
                <div class="cnm-u-flex cnm-gap-2 cnm-u-items-center">
                    <label class="cnm-rewire-label cnm-u-m-0 cnm-u-minh-44 cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-u-cursor-pointer">
                        <input type="checkbox" id="mvd-toggle-active" <?php echo !empty($mvd['is_active_today']) ? 'checked' : ''; ?> class="cnm-w-icon cnm-h-icon cnm-accent-gold cnm-u-cursor-pointer">
                        <span>Today is an MVD Day</span>
                    </label>
                </div>
            </div>

            <!-- Progressive Disclosure Drawer: Full vs Floor Hours & Identity Shift -->
            <div class="cnm-progressive-drawer cnm-u-mt-4 cnm-u-mb-5" id="cnmRwMvdConfigDrawer" data-drawer-id="cnmRwMvdConfigDrawer">
                <button type="button" class="cnm-progressive-drawer__toggle" aria-expanded="false" data-drawer-target="cnmRwMvdConfigDrawer">
                    <span class="cnm-progressive-drawer__toggle-label">⚙️ Customize Full vs. Floor Hours &amp; Identity Shift Preview</span>
                    <span class="cnm-progressive-drawer__toggle-icon" aria-hidden="true">▾</span>
                </button>
                <div class="cnm-progressive-drawer__body">
                    <!-- Wave 2: Identity Shift Banner (private to student) -->
                    <section class="cnm-rw-identity-banner cnm-u-mb-5" id="cnmRwIdentityShift" aria-label="Identity shift">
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

                    <div class="cnm-u-grid cnm-grid-auto-lg cnm-u-gap-4">
                        <div class="cnm-bg-input cnm-border cnm-radius-md cnm-p-4">
                            <span class="cnm-text-blue cnm-fs-sm cnm-u-font-bold cnm-uppercase">The Full Day (Ideal)</span>
                            <h3 class="cnm-u-color-primary cnm-mt-2 cnm-mb-2 cnm-fs-xl">Full Capacity</h3>
                            <p class="cnm-fs-sm cnm-u-color-muted cnm-mb-3">Planned effort across subjects, problem-solving, and concept review.</p>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <input type="number" id="mvd-hero-hours" class="cnm-rewire-input cnm-w-sm cnm-u-minh-44" aria-label="Full Capacity hours" min="4" max="16" step="0.5" value="<?php echo esc_attr((string)($mvd['hero_hours'] ?? 8.0)); ?>">
                                <span class="cnm-fs-md cnm-text-secondary">hours</span>
                            </div>
                        </div>

                        <div class="cnm-bg-input cnm-border-gold cnm-radius-md cnm-p-4">
                            <span class="cnm-u-text-gold cnm-fs-sm cnm-u-font-bold cnm-uppercase">The MVD (The Floor)</span>
                            <h3 class="cnm-u-color-primary cnm-mt-2 cnm-mb-2 cnm-fs-xl">Student-Chosen Floor</h3>
                            <p class="cnm-fs-sm cnm-u-color-muted cnm-mb-3">Your student-chosen minimum to keep light touch with your subjects without guilt when tired or recovering.</p>
                            <div class="cnm-u-flex cnm-u-items-center cnm-u-gap-2">
                                <input type="number" id="mvd-floor-hours" class="cnm-rewire-input cnm-w-sm cnm-u-minh-44" aria-label="Student-Chosen Floor hours" min="1" max="6" step="0.5" value="<?php echo esc_attr((string)($mvd['mvd_hours'] ?? 2.5)); ?>">
                                <span class="cnm-fs-md cnm-text-secondary">hours</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <h3 class="cnm-u-color-primary cnm-fs-lg cnm-mt-5 cnm-mb-3">The 4 MVD Components</h3>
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
                    <label class="cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-fs-md cnm-u-cursor-pointer cnm-u-color-secondary cnm-u-minh-44 cnm-py-1">
                        <input type="checkbox" class="mvd-comp-checkbox cnm-w-icon cnm-h-icon cnm-accent-success cnm-u-cursor-pointer" data-index="<?php echo esc_attr((string)$idx); ?>" <?php echo $isComp ? 'checked' : ''; ?> <?php disabled($rwReadOnly); ?>>
                        <span>Mark completed today</span>
                    </label>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="cnm-rewire-form-group cnm-u-mt-5">
                <label for="mvd-notes" class="cnm-rewire-label">MVD Reflections or Daily Notes (Private)</label>
                <textarea id="mvd-notes" class="cnm-rewire-textarea" <?php disabled($rwReadOnly); ?> placeholder="How did today feel? Remember: hitting your student-chosen MVD is a solid win. No guilt."><?php echo esc_textarea($mvd['notes'] ?? ''); ?></textarea>
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-mvd-notes">Draft recovered from previous session</span>
            </div>

            <button type="button" id="btn-save-mvd" class="cnm-rewire-btn cnm-rewire-btn-primary" <?php disabled($rwReadOnly); ?>>
                Save MVD Settings
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- SECTION 2: INNER STUDY SCRIPT -->
    <!-- ================================================================= -->
    <div id="section-script" class="cnm-rewire-section cnm-u-hidden" role="tabpanel" aria-labelledby="tab-script">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">Uncovering Your Inner Study Script</h2>
                    <p class="cnm-rewire-card-sub">Reflect honestly on the background beliefs and attitudes that shape your day-to-day study sessions.</p>
                </div>
                <div class="cnm-u-flex cnm-u-gap-2">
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
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-script-childhood">Draft recovered from previous session</span>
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
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-script-inherited">Draft recovered from previous session</span>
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
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-script-effort">Draft recovered from previous session</span>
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
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-script-energy">Draft recovered from previous session</span>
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
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-script-patterns">Draft recovered from previous session</span>
            </div>

            <button type="button" id="btn-save-script" class="cnm-rewire-btn cnm-rewire-btn-primary">
                Save Inner Study Script
            </button>
        </div>
    </div>

    <!-- ================================================================= -->
    <!-- SECTION 3: SELF-DEFINITION STATEMENT -->
    <!-- ================================================================= -->
    <div id="section-identity" class="cnm-rewire-section cnm-u-hidden" role="tabpanel" aria-labelledby="tab-identity">
        <div class="cnm-rewire-card">
            <div class="cnm-rewire-card-header">
                <div>
                    <h2 class="cnm-rewire-card-title">The Self-Definition Statement: Building a Grounded Identity</h2>
                    <p class="cnm-rewire-card-sub">Action-based identity for sustained learning. Actions flow from how you define yourself and your effort.</p>
                </div>
            </div>

            <!-- Phase 1: Old Script -->
            <div class="cnm-bg-input cnm-border cnm-radius-md cnm-p-4 cnm-u-mb-5">
                <span class="cnm-u-text-error cnm-fs-sm cnm-u-font-bold cnm-uppercase">Phase 1: The Old Script (The Limiting Belief)</span>
                <div class="cnm-u-grid cnm-grid-auto-lg cnm-u-gap-4 cnm-mt-2">
                    <div>
                        <label for="selfdef-old-script" class="cnm-rewire-label">What I used to believe about myself:</label>
                        <input type="text" id="selfdef-old-script" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['old_script'] ?? ''); ?>" placeholder="e.g. I am a slow student who panics under pressure.">
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-selfdef-old-script">Draft recovered</span>
                    </div>
                    <div>
                        <label for="selfdef-painful-result" class="cnm-rewire-label">The unhelpful result:</label>
                        <input type="text" id="selfdef-painful-result" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['painful_result'] ?? ''); ?>" placeholder="e.g. Avoiding hard problems, checking clock constantly.">
                        <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-selfdef-painful-result">Draft recovered</span>
                    </div>
                </div>
            </div>

            <!-- Phase 2: The Three Core Pillars -->
            <h3 class="cnm-u-color-primary cnm-fs-lg cnm-mt-5 cnm-mb-2">Phase 2: Defining Your Core Pillars (The New Truth)</h3>
            <div class="cnm-u-grid cnm-grid-auto-lg cnm-u-gap-4 cnm-u-mb-5">
                <!-- Pillar 1 -->
                <div class="cnm-bg-input cnm-border cnm-radius-md cnm-p-4">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                        <strong class="cnm-u-text-gold cnm-fs-base">Pillar 1: Discipline</strong>
                    </div>
                    <label class="cnm-rewire-label cnm-fs-sm">Action-Based Trait:</label>
                    <input type="text" id="selfdef-p1-trait" class="cnm-rewire-input cnm-u-mb-2" value="<?php echo esc_attr($selfDef['pillar_1']['trait'] ?? 'I am consistent and show up every day.'); ?>">
                    <label class="cnm-rewire-label cnm-fs-sm">Proof / Supporting Tool:</label>
                    <input type="text" id="selfdef-p1-proof" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['pillar_1']['proof'] ?? 'I execute my Minimum Viable Day (MVD) without pressure.'); ?>">
                </div>

                <!-- Pillar 2 -->
                <div class="cnm-bg-input cnm-border cnm-radius-md cnm-p-4">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                        <strong class="cnm-text-blue cnm-fs-base">Pillar 2: Focus</strong>
                    </div>
                    <label class="cnm-rewire-label cnm-fs-sm">Action-Based Trait:</label>
                    <input type="text" id="selfdef-p2-trait" class="cnm-rewire-input cnm-u-mb-2" value="<?php echo esc_attr($selfDef['pillar_2']['trait'] ?? 'I am present and steady in my work.'); ?>">
                    <label class="cnm-rewire-label cnm-fs-sm">Proof / Supporting Tool:</label>
                    <input type="text" id="selfdef-p2-proof" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['pillar_2']['proof'] ?? 'I complete my focused study blocks without distractions.'); ?>">
                </div>

                <!-- Pillar 3 -->
                <div class="cnm-bg-input cnm-border cnm-radius-md cnm-p-4">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-2">
                        <strong class="cnm-u-text-success cnm-fs-base">Pillar 3: Resilience</strong>
                    </div>
                    <label class="cnm-rewire-label cnm-fs-sm">Action-Based Trait:</label>
                    <input type="text" id="selfdef-p3-trait" class="cnm-rewire-input cnm-u-mb-2" value="<?php echo esc_attr($selfDef['pillar_3']['trait'] ?? 'I am a learner who adapts calmly to setbacks.'); ?>">
                    <label class="cnm-rewire-label cnm-fs-sm">Proof / Supporting Tool:</label>
                    <input type="text" id="selfdef-p3-proof" class="cnm-rewire-input" value="<?php echo esc_attr($selfDef['pillar_3']['proof'] ?? 'I use every mistake to update my Learning Ledger.'); ?>">
                </div>
            </div>

            <!-- Phase 3: The Mantra -->
            <div class="cnm-rewire-form-group">
                <label for="selfdef-mantra" class="cnm-rewire-label">Phase 3: The Identity Statement (Present Tense)</label>
                <textarea id="selfdef-mantra" class="cnm-rewire-textarea cnm-fs-body cnm-fw-medium cnm-u-color-primary cnm-bc-gold"><?php echo esc_textarea($selfDef['winner_mantra'] ?? 'I am a persistent, disciplined student who prioritizes effort over outcome. I learn calmly from every mistake and remain focused when challenged. I am running my own race.'); ?></textarea>
                <span class="cnm-draft-indicator cnm-u-hidden cnm-fs-xs cnm-u-text-gold cnm-u-mt-1" id="draft-ind-selfdef-mantra">Draft recovered</span>
            </div>

            <button type="button" id="btn-save-selfdef" class="cnm-rewire-btn cnm-rewire-btn-primary">
                Save Self-Definition Statement
            </button>
        </div>
    </div>
</div>
<?php
$rewireWorkspaceBoot = [
    'lang'            => (string) ($lang ?? 'en'),
    'promptsEn'       => $prompts['inner_script_questions_en'] ?? [],
    'promptsHinglish' => $prompts['inner_script_questions_hinglish'] ?? [],
    'components'      => $components ?? [],
];
?>
<script id="cnmRewireWorkspaceBoot" type="application/json"><?php echo wp_json_encode($rewireWorkspaceBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-widgets.js', 'cnm-rewire-widgets');
}
?>
