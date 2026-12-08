<?php
/**
 * Component: REWIRE → Identity Audit™
 *
 * "Rewrite the beliefs that are quietly controlling your performance."
 *
 * @var object $dto DashboardDTO
 */

$studentId   = $dto->studentId ?? get_current_user_id() ?: 1;
$studentName = esc_html($dto->userName ?? 'Student Member');
$restNonce   = wp_create_nonce('wp_rest');
$siteUrl     = site_url();

$approvedBeliefs = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getApprovedBeliefLibrary();
$widgetRead = function_exists('cnm_app')
    ? cnm_app(\CNM\Dashboard\Services\RewireRiseWidgetReadService::class)
    : new \CNM\Dashboard\Services\RewireRiseWidgetReadService();

// Fetch existing identity audit history for initial server-side render
$historyRecords = $widgetRead->getIdentityAuditHistory((int) $studentId, 50);
?>

<div class="cnm-identity-audit-container cnm-u-w-full cnm-max-w-md cnm-u-m-0 cnm-pad-card cnm-text-bright cnm-font-sans cnm-box-border" id="identityAuditWrapper">

    <!-- ═══════════════════════════════════════
         1. PAGE HEADER
    ════════════════════════════════════════ -->
    <div class="cnm-mb-6">
        <a href="#rewire" onclick="if(window.location.hash!=='#rewire'){window.location.hash='rewire';}" class="cnm-u-iflex cnm-u-items-center cnm-gap-2 cnm-u-text-info cnm-fs-md cnm-u-font-semi cnm-no-underline cnm-u-mb-4 cnm-transition">
            ← Back to REWIRE Dashboard
        </a>
        <div class="cnm-fs-xs cnm-fw-extrabold cnm-text-gold cnm-tracking-widest cnm-uppercase cnm-mb-2">
            CNM SYSTEM LABS → REWIRE
        </div>
        <h1 class="cnm-fs-4xl cnm-fw-black cnm-text-white cnm-mb-2 cnm-tracking-tight cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            IDENTITY AUDIT™
        </h1>
        <p class="cnm-fs-body cnm-text-primary cnm-u-m-0 cnm-leading-normal">
            "Rewrite the beliefs that are quietly controlling your performance."
        </p>
    </div>

    <!-- ═══════════════════════════════════════
         2. SECTION 1 — BELIEF AUDIT INPUT (Full-Width Unboxed Section)
    ════════════════════════════════════════ -->
    <div class="ia-belief-section cnm-mb-8 cnm-relative cnm-u-w-full">
        <h2 class="cnm-fs-xl cnm-fw-extrabold cnm-text-gold cnm-mb-1 cnm-tracking-wide">
            WHAT BELIEF IS HOLDING YOU BACK?
        </h2>
        <p class="cnm-fs-md cnm-text-primary cnm-mb-5 cnm-leading-normal">
            Which thought most often gets in the way of your preparation? Select a belief below or describe your own.
        </p>

        <!-- Search Bar & Category Chips Container -->
        <div class="cnm-mb-4">
            <div id="iaCategoryChips" class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-mb-3">
                <?php foreach (['All', 'Confidence', 'Mistakes', 'Pressure', 'Time', 'Focus', 'Comparison', 'Failure', 'Procrastination', 'Ability'] as $cat): ?>
                    <button type="button" class="ia-chip<?php echo $cat === 'All' ? ' active' : ''; ?>" data-category="<?php echo esc_attr($cat); ?>" style="<?php echo $cat === 'All' ? 'background:rgba(245,158,11,0.2); border:1px solid #F59E0B; color:#F59E0B;' : 'background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.15); color:rgba(255,255,255,0.8);'; ?> padding:6px 14px; border-radius:20px; font-size:12.5px; font-weight:600; cursor:pointer; transition:all 0.2s ease;">
                        <?php echo esc_html((string) $cat); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="cnm-relative cnm-u-flex cnm-u-items-center">
                <span class="cnm-absolute cnm-left-sm cnm-fs-base cnm-text-primary">🔍</span>
                <input type="text" id="iaBeliefSearch" placeholder="Search limiting beliefs by keyword..." class="cnm-u-w-full cnm-pad-input cnm-bg-inset cnm-border cnm-radius-md cnm-text-white cnm-fs-md cnm-outline-none cnm-box-border cnm-transition-colors" />
            </div>
        </div>

        <!-- Selectable Card Grid Component -->
        <div id="iaBeliefCardGrid" class="ia-belief-grid">
            <?php foreach ($approvedBeliefs as $bIdx => $b): 
                $bText = $b['disempowering'] ?? '';
                $bCat  = $b['category'] ?? 'General';
                $bId   = $b['id'] ?? ('belief_' . $bIdx);
            ?>
                <label class="ia-belief-card" data-belief="<?php echo esc_attr($bText); ?>" data-category="<?php echo esc_attr($bCat); ?>">
                    <input type="radio" name="ia_limiting_belief" value="<?php echo esc_attr($bText); ?>" class="ia-belief-radio cnm-absolute cnm-opacity-0 cnm-pointer-none" />
                    <div class="ia-card-inner">
                        <div class="ia-card-checkbox">
                            <span class="ia-check-icon">✓</span>
                        </div>
                        <div class="ia-card-content">
                            <div class="ia-card-category-badge"><?php echo esc_html($bCat); ?></div>
                            <div class="ia-card-text"><?php echo esc_html($bText); ?></div>
                        </div>
                    </div>
                </label>
            <?php endforeach; ?>
        </div>

        <div id="iaBeliefNoResults" class="cnm-u-hidden cnm-p-5 cnm-u-text-center cnm-text-primary cnm-fs-md cnm-bg-inset cnm-radius-md cnm-u-mb-4">
            No matching belief found in library. Describe your own belief below!
        </div>

        <div class="cnm-u-text-center cnm-fs-xs cnm-fw-extrabold cnm-text-primary cnm-tracking-widest cnm-mb-3 cnm-uppercase">
            OR WRITE YOUR OWN
        </div>

        <textarea id="iaLimitingBeliefInput" rows="3" placeholder="Describe the belief that's holding you back..." class="cnm-u-w-full cnm-p-4 cnm-bg-inset cnm-border cnm-radius-md cnm-text-white cnm-fs-base cnm-leading-normal cnm-outline-none cnm-resize-y cnm-u-mb-4 cnm-box-border cnm-transition-colors"></textarea>

        <button type="button" id="btnAnalyzeBelief" disabled class="cnm-u-w-full cnm-bg-gold-soft cnm-border-none cnm-text-gold-ink cnm-p-4 cnm-radius-md cnm-fw-black cnm-fs-body cnm-tracking-wide cnm-u-cursor-disabled cnm-opacity-40 cnm-transition cnm-shadow-md">
            🧠 ANALYZE MY BELIEF
        </button>
    </div>

    <!-- ═══════════════════════════════════════
         3. SECTION 2 & 3 — CNM COACH ANALYSIS & EMPOWERING BELIEF (Progressive)
    ════════════════════════════════════════ -->
    <div id="iaAnalysisResultSection" class="cnm-u-hidden cnm-mb-6">
        
        <!-- CNM Coach Explanation Card -->
        <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border-info cnm-radius-lg cnm-u-mb-5 cnm-shadow-lg">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-mb-3 cnm-border-b cnm-pb-2">
                <span class="cnm-fs-sm cnm-fw-extrabold cnm-u-text-info cnm-tracking-wider cnm-uppercase cnm-u-flex cnm-u-items-center cnm-gap-2">
                    🧠 CNM COACH ANALYSIS
                </span>
                <span id="iaMatchTypeBadge" class="cnm-fs-xs cnm-pad-badge cnm-radius-md cnm-bg-info-soft cnm-border-info cnm-u-text-info cnm-u-font-bold">
                    Approved Library Match
                </span>
            </div>

            <div class="cnm-mb-3">
                <div class="cnm-fs-xs cnm-u-font-bold cnm-text-primary cnm-uppercase cnm-u-mb-1">YOUR LIMITING BELIEF</div>
                <div id="iaDisplayLimitingBelief" class="cnm-fs-body cnm-u-font-bold cnm-text-error cnm-italic">
                    "I'm not smart enough to solve difficult problems."
                </div>
            </div>

            <div>
                <div class="cnm-fs-xs cnm-u-font-bold cnm-text-primary cnm-uppercase cnm-u-mb-1">WHAT THIS BELIEF IS DOING</div>
                <p id="iaDisplayCoachAnalysis" class="cnm-fs-base cnm-text-bright cnm-u-m-0 cnm-leading-relaxed">
                    You're treating difficulty as evidence about your intelligence rather than as feedback about the skill you're currently training.
                </p>
            </div>
        </div>

        <!-- Empowering Belief Hero Card -->
        <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-gold-soft cnm-border-warning cnm-radius-lg cnm-shadow-lg">
            <span class="cnm-fs-xs cnm-fw-extrabold cnm-text-gold cnm-tracking-wider cnm-uppercase cnm-u-block cnm-u-mb-2">
                YOUR RECOMMENDED EMPOWERING BELIEF
            </span>
            <div id="iaDisplayEmpoweringBelief" class="cnm-fs-2xl cnm-fw-black cnm-text-white cnm-u-leading-14 cnm-u-mb-5">
                "I am a resilient problem-solver who breaks down complex concepts until they yield."
            </div>
            <button type="button" id="btnUseEmpoweringBelief" class="cnm-bg-card cnm-border-none cnm-text-gold-ink cnm-pad-btn-lg cnm-radius-md cnm-fw-extrabold cnm-fs-md cnm-u-cursor-pointer cnm-transition">
                ⚡ USE THIS BELIEF
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         4. SECTION 4 & 5 — PERSONALIZE & 3 REFERENCES (Progressive)
    ════════════════════════════════════════ -->
    <div id="iaPersonalizeSection" class="cnm-u-hidden cnm-mb-6">
        
        <!-- Personalize Textarea Card -->
        <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border cnm-radius-lg cnm-u-mb-6 cnm-shadow-lg">
            <h2 class="cnm-fs-xl cnm-fw-extrabold cnm-text-gold cnm-mb-2 cnm-tracking-wide">
                MAKE IT YOURS
            </h2>
            <p class="cnm-fs-md cnm-text-primary cnm-mb-4 cnm-leading-normal">
                Rewrite this belief in words that feel natural and believable to you.
            </p>

            <textarea id="iaStudentEmpoweringInput" rows="3" class="cnm-u-w-full cnm-p-4 cnm-bg-inset cnm-border cnm-radius-md cnm-u-color-emerald cnm-u-font-bold cnm-fs-body cnm-leading-normal cnm-outline-none cnm-resize-y cnm-box-border"></textarea>
        </div>

        <!-- 3 Evidence References Card -->
        <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border cnm-radius-lg cnm-u-mb-6 cnm-shadow-lg">
            <h2 class="cnm-fs-xl cnm-fw-extrabold cnm-u-color-emerald cnm-mb-2 cnm-tracking-wide">
                PROVE IT WITH YOUR OWN EVIDENCE
            </h2>
            <p class="cnm-fs-md cnm-text-primary cnm-mb-5 cnm-leading-normal">
                Your new belief becomes stronger when you can point to real evidence that supports it.
            </p>

            <!-- Reference 1 -->
            <div class="cnm-mb-4">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-u-text-info cnm-u-block cnm-mb-2">
                    REFERENCE 1 — A time I have already demonstrated this:
                </label>
                <input type="text" id="iaRef1Input" placeholder="e.g. When I solved 15 Physics numericals after breaking them down into steps." class="cnm-u-w-full cnm-pad-card-sm cnm-bg-inset cnm-border cnm-radius-md cnm-text-white cnm-fs-md cnm-outline-none cnm-box-border" />
            </div>

            <!-- Reference 2 -->
            <div class="cnm-mb-4">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-u-text-info cnm-u-block cnm-mb-2">
                    REFERENCE 2 — Evidence that proves I can develop this:
                </label>
                <input type="text" id="iaRef2Input" placeholder="e.g. Every time I systematically review solutions in my Learning Ledger, my understanding improves." class="cnm-u-w-full cnm-pad-card-sm cnm-bg-inset cnm-border cnm-radius-md cnm-text-white cnm-fs-md cnm-outline-none cnm-box-border" />
            </div>

            <!-- Reference 3 -->
            <div class="cnm-mb-2">
                <label class="cnm-fs-sm cnm-u-font-bold cnm-u-text-info cnm-u-block cnm-mb-2">
                    REFERENCE 3 — An action I will take that reinforces this identity:
                </label>
                <input type="text" id="iaRef3Input" placeholder="e.g. I will execute a clean 90-minute Focus Block today without giving up on tough questions." class="cnm-u-w-full cnm-pad-card-sm cnm-bg-inset cnm-border cnm-radius-md cnm-text-white cnm-fs-md cnm-outline-none cnm-box-border" />
            </div>
        </div>

        <!-- Rewired Identity Statement Preview -->
        <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-gold-tint cnm-border-warning cnm-radius-lg cnm-u-mb-6">
            <span class="cnm-fs-xs cnm-fw-extrabold cnm-text-gold cnm-tracking-wider cnm-uppercase cnm-u-block cnm-u-mb-2">
                MY REWIRED IDENTITY STATEMENT
            </span>
            <div id="iaIdentityStatementBox" class="cnm-fs-body cnm-u-font-bold cnm-text-white cnm-leading-relaxed cnm-italic">
                "I am a resilient problem-solver. Difficulty does not define my ability. I break problems down, stay with the process, and improve through deliberate practice."
            </div>
        </div>

        <!-- Save Button -->
        <button type="button" id="btnSaveIdentityVault" class="cnm-u-w-full cnm-bg-hero-gradient cnm-border-none cnm-text-white cnm-p-4 cnm-radius-md cnm-fw-black cnm-fs-body cnm-tracking-wide cnm-u-cursor-pointer cnm-shadow-md cnm-transition">
            ✓ SAVE TO MY IDENTITY VAULT
        </button>

        <div id="iaToastMessage" class="cnm-u-hidden cnm-u-mt-3 cnm-pad-card-sm cnm-bg-success-strong cnm-border-success cnm-radius-md cnm-u-color-emerald cnm-fs-md cnm-u-font-bold cnm-u-text-center">
            ✓ Saved to your Identity Vault.
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         5. SECTION 8 — IDENTITY AUDIT HISTORY (Compact 2-Card Viewport)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-p-6 cnm-bg-backdrop cnm-border cnm-radius-lg cnm-mb-8 cnm-shadow-lg">
        <div class="cnm-border-b cnm-pb-3 cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center">
            <div>
                <h3 class="cnm-fs-xl cnm-fw-extrabold cnm-text-gold cnm-mb-1 cnm-tracking-wide">YOUR IDENTITY AUDIT HISTORY</h3>
                <p class="cnm-fs-md cnm-text-primary cnm-u-m-0">
                    Permanent vault of your disempowering belief reframes and evidence anchors.
                </p>
            </div>
            <span id="iaHistoryCountBadge" class="cnm-fs-xs cnm-pad-chip cnm-radius-md cnm-bg-gold-soft cnm-border-warning cnm-text-gold cnm-u-font-bold">
                <?php echo count($historyRecords); ?> Saved Audits
            </span>
        </div>

        <div id="iaHistoryContainer" class="cnm-history-viewport">
            <div id="iaHistoryGrid" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                <?php if (empty($historyRecords)): ?>
                    <div class="cnm-u-text-center cnm-p-8 cnm-text-primary cnm-fs-md">
                        🧠 No identity audits saved yet. Enter a disempowering belief above to complete your first audit!
                    </div>
                <?php else: ?>
                    <?php foreach ($historyRecords as $item): 
                        $dateStr = !empty($item['created_at']) ? substr($item['created_at'], 0, 10) : 'Recent';
                        $cat = esc_html($item['belief_category'] ?? 'General');
                    ?>
                        <div class="cnm-bg-subtle cnm-border cnm-radius-md cnm-p-5">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                                <span class="cnm-fs-xs cnm-pad-badge cnm-radius-md cnm-bg-gold-soft cnm-border-warning cnm-text-gold cnm-u-font-bold">
                                    <?php echo esc_html((string) $cat); ?>
                                </span>
                                <span class="cnm-fs-sm cnm-text-primary"><?php echo esc_html((string) $dateStr); ?></span>
                            </div>

                            <div class="cnm-mb-2">
                                <span class="cnm-fs-xs cnm-u-font-bold cnm-text-error cnm-uppercase">LIMITING BELIEF:</span>
                                <div class="cnm-fs-md cnm-text-primary cnm-italic cnm-mt-1">
                                    "<?php echo esc_html($item['limiting_belief']); ?>"
                                </div>
                            </div>

                            <div class="cnm-mb-2">
                                <span class="cnm-fs-xs cnm-u-font-bold cnm-u-color-emerald cnm-uppercase">EMPOWERING BELIEF:</span>
                                <div class="cnm-fs-base cnm-u-font-bold cnm-u-color-emerald cnm-mt-1">
                                    "<?php echo esc_html($item['student_empowering_belief']); ?>"
                                </div>
                            </div>

                            <div class="cnm-bg-gold-tint cnm-border-l-warning cnm-pad-input cnm-radius-sm cnm-u-mt-3">
                                <span class="cnm-fs-2xs cnm-fw-extrabold cnm-text-gold cnm-uppercase cnm-u-block cnm-mb-1">REWIRED IDENTITY STATEMENT</span>
                                <div class="cnm-fs-md cnm-text-white cnm-u-font-semi cnm-u-leading-14">
                                    <?php echo esc_html($item['identity_statement']); ?>
                                </div>
                            </div>

                            <?php if (!empty($item['reference_1']) || !empty($item['reference_2']) || !empty($item['reference_3'])): ?>
                                <div class="cnm-u-mt-3 cnm-pt-2 cnm-border-t-dashed cnm-fs-sm cnm-text-primary">
                                    <?php if (!empty($item['reference_1'])): ?><div>• <strong>Past Proof:</strong> <?php echo esc_html($item['reference_1']); ?></div><?php endif; ?>
                                    <?php if (!empty($item['reference_2'])): ?><div>• <strong>Growth Evidence:</strong> <?php echo esc_html($item['reference_2']); ?></div><?php endif; ?>
                                    <?php if (!empty($item['reference_3'])): ?><div>• <strong>Action Anchor:</strong> <?php echo esc_html($item['reference_3']); ?></div><?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <div id="iaHistoryScrollHint" style="display:<?php echo count($historyRecords) > 2 ? 'block' : 'none'; ?>; text-align:center; padding-top:12px; font-size:11px; font-weight:800; color:rgba(245,158,11,0.8); letter-spacing:1px; text-transform:uppercase;">
            ↕ SCROLL FOR MORE AUDITS
        </div>
    </div>

</div>

<!-- ═══════════════════════════════════════
     JAVASCRIPT LOGIC
════════════════════════════════════════ -->
<?php
$legacyIdentityAuditBoot = [
    'restNonce' => (string) ($restNonce ?? wp_create_nonce('wp_rest')),
    'restBase'  => esc_url_raw(rest_url('cnm-dashboard/v1/')),
];
?>
<script id="cnmLegacyIdentityAuditBoot" type="application/json"><?php echo wp_json_encode($legacyIdentityAuditBoot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?></script>
<?php
if (function_exists('cnm_enqueue_print_style')) {
    cnm_enqueue_print_style('css/rewire-rise-legacy.css', 'cnm-rewire-rise-legacy');
}
if (function_exists('cnm_enqueue_print_script')) {
    cnm_enqueue_print_script('js/rewire-rise-legacy.js', 'cnm-rewire-rise-legacy');
}
?>
