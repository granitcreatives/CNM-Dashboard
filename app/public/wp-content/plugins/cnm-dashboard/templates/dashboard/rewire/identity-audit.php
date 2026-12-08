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

global $wpdb;
$tableAudits = $wpdb->prefix . 'cnm_identity_audits';
$approvedBeliefs = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::getApprovedBeliefLibrary();

// Fetch existing identity audit history for initial server-side render
$historyRecords = $wpdb->get_results($wpdb->prepare(
    "SELECT * FROM {$tableAudits} WHERE student_id = %d ORDER BY audit_id DESC LIMIT 50",
    $studentId
), ARRAY_A) ?: [];

foreach ($historyRecords as &$rec) {
    $rec['related_tools'] = json_decode($rec['related_tools'] ?? '[]', true) ?: [];
}
unset($rec);
?>

<style>
/* Full-Width Application Workspace Container & Unboxed Styles */
#page-identity-audit,
#page-identity-audit .cnm-identity-audit-container,
#identityAuditWrapper {
    width: 100% !important;
    max-width: none !important;
    margin: 0 !important;
    padding: 16px 24px 80px !important;
    box-sizing: border-box !important;
}

/* Hide redundant shell header when Identity Audit page is active */
.cnm-main-content:has(#page-identity-audit:not([style*="display: none"])) > #pageTitle,
.cnm-main-content:has(#identityAuditWrapper) > #pageTitle {
    display: none !important;
}

.cnm-history-viewport {
    max-height: 420px;
    overflow-y: auto;
    overflow-x: hidden;
    padding-right: 6px;
    scroll-behavior: smooth;
}
.cnm-history-viewport::-webkit-scrollbar {
    width: 6px;
}
.cnm-history-viewport::-webkit-scrollbar-track {
    background: rgba(255, 255, 255, 0.04);
    border-radius: 4px;
}
.cnm-history-viewport::-webkit-scrollbar-thumb {
    background: rgba(245, 158, 11, 0.35);
    border-radius: 4px;
}
.cnm-history-viewport::-webkit-scrollbar-thumb:hover {
    background: rgba(245, 158, 11, 0.6);
}

/* Selectable Limiting Belief Card Grid Styles */
.ia-belief-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 28px;
    max-height: none;
    overflow: visible;
    overflow-y: visible;
    width: 100%;
}

@media (max-width: 768px) {
    .ia-belief-grid {
        grid-template-columns: 1fr;
    }
}

.ia-belief-card {
    display: block;
    position: relative;
    background: rgba(15, 23, 42, 0.65);
    border: 1px solid rgba(255, 255, 255, 0.12);
    border-radius: 12px;
    padding: 14px 16px;
    cursor: pointer;
    transition: all 0.2s ease;
    user-select: none;
    box-sizing: border-box;
}

.ia-belief-card:hover {
    border-color: rgba(245, 158, 11, 0.5);
    background: rgba(255, 255, 255, 0.05);
    transform: translateY(-1px);
}

.ia-belief-card:focus-within {
    border-color: #38BDF8;
    box-shadow: 0 0 0 2px rgba(56, 189, 248, 0.35);
    outline: none;
}

.ia-belief-card.selected {
    background: rgba(245, 158, 11, 0.12) !important;
    border: 1.5px solid #F59E0B !important;
    box-shadow: 0 4px 16px rgba(245, 158, 11, 0.18) !important;
}

.ia-card-inner {
    display: flex;
    align-items: flex-start;
    gap: 12px;
}

.ia-card-checkbox {
    width: 20px;
    height: 20px;
    min-width: 20px;
    border-radius: 6px;
    border: 1.5px solid rgba(255, 255, 255, 0.3);
    background: rgba(0, 0, 0, 0.4);
    display: flex;
    align-items: center;
    justify-content: center;
    margin-top: 1px;
    transition: all 0.2s ease;
}

.ia-belief-card.selected .ia-card-checkbox {
    background: #F59E0B;
    border-color: #F59E0B;
    color: #000;
}

.ia-check-icon {
    display: none;
    font-size: 13px;
    font-weight: 900;
    line-height: 1;
}

.ia-belief-card.selected .ia-check-icon {
    display: block;
}

.ia-card-content {
    flex: 1;
}

.ia-card-category-badge {
    font-size: 10px;
    font-weight: 800;
    color: #F59E0B;
    letter-spacing: 0.8px;
    text-transform: uppercase;
    margin-bottom: 4px;
}

.ia-card-text {
    font-size: 13.5px;
    color: #E2E8F0;
    line-height: 1.45;
    font-weight: 500;
}

.ia-belief-card.selected .ia-card-text {
    color: #FFF;
    font-weight: 600;
}
</style>

<div class="cnm-identity-audit-container cnm-u-w-full cnm-u-xe3b5b0 cnm-u-m-0 cnm-u-x1cb6c5 cnm-u-x6a0f6c cnm-u-x6cd1f3 cnm-u-x9da40e" id="identityAuditWrapper">

    <!-- ═══════════════════════════════════════
         1. PAGE HEADER
    ════════════════════════════════════════ -->
    <div class="cnm-u-x3e43f6">
        <a href="#rewire" onclick="if(window.location.hash!=='#rewire'){window.location.hash='rewire';}" class="cnm-u-iflex cnm-u-items-center cnm-u-x63af93 cnm-u-x984182 cnm-u-xeefff2 cnm-u-font-semi cnm-u-xbc605c cnm-u-mb-4 cnm-u-x4e108a">
            ← Back to REWIRE Dashboard
        </a>
        <div class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x1d24cb cnm-u-x4342a5 cnm-u-x4feedf">
            CNM SYSTEM LABS → REWIRE
        </div>
        <h1 class="cnm-u-x630fae cnm-u-x1b959d cnm-u-xbbd2b8 cnm-u-xee3d77 cnm-u-xe386e2 cnm-u-flex cnm-u-items-center cnm-u-gap-3">
            IDENTITY AUDIT™
        </h1>
        <p class="cnm-u-xf11276 cnm-u-xe055ae cnm-u-m-0 cnm-u-xc09af2">
            "Rewrite the beliefs that are quietly controlling your performance."
        </p>
    </div>

    <!-- ═══════════════════════════════════════
         2. SECTION 1 — BELIEF AUDIT INPUT (Full-Width Unboxed Section)
    ════════════════════════════════════════ -->
    <div class="ia-belief-section cnm-u-x4827bf cnm-u-x50666a cnm-u-w-full">
        <h2 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-xa238d6 cnm-u-x5db9ed">
            WHAT BELIEF IS HOLDING YOU BACK?
        </h2>
        <p class="cnm-u-x309466 cnm-u-xe055ae cnm-u-x337e09 cnm-u-xc09af2">
            Which thought most often gets in the way of your preparation? Select a belief below or describe your own.
        </p>

        <!-- Search Bar & Category Chips Container -->
        <div class="cnm-u-xeb7e85">
            <div id="iaCategoryChips" class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-x390758">
                <?php foreach (['All', 'Confidence', 'Mistakes', 'Pressure', 'Time', 'Focus', 'Comparison', 'Failure', 'Procrastination', 'Ability'] as $cat): ?>
                    <button type="button" class="ia-chip<?php echo $cat === 'All' ? ' active' : ''; ?>" data-category="<?php echo esc_attr($cat); ?>" style="<?php echo $cat === 'All' ? 'background:rgba(245,158,11,0.2); border:1px solid #F59E0B; color:#F59E0B;' : 'background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.15); color:rgba(255,255,255,0.8);'; ?> padding:6px 14px; border-radius:20px; font-size:12.5px; font-weight:600; cursor:pointer; transition:all 0.2s ease;">
                        <?php echo esc_html((string) $cat); ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <div class="cnm-u-x50666a cnm-u-flex cnm-u-items-center">
                <span class="cnm-u-x9eb582 cnm-u-xb2637e cnm-u-xdf6710 cnm-u-x709770">🔍</span>
                <input type="text" id="iaBeliefSearch" placeholder="Search limiting beliefs by keyword..." class="cnm-u-w-full cnm-u-x508a87 cnm-u-x87bbc0 cnm-u-x50a0db cnm-u-x420aab cnm-u-xbbd2b8 cnm-u-x309466 cnm-u-x7d5edc cnm-u-x9da40e cnm-u-x828348" />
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
                    <input type="radio" name="ia_limiting_belief" value="<?php echo esc_attr($bText); ?>" class="ia-belief-radio cnm-u-x9eb582 cnm-u-xc5e8ff cnm-u-x8a3031" />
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

        <div id="iaBeliefNoResults" class="cnm-u-hidden cnm-u-xf8d354 cnm-u-text-center cnm-u-x175d91 cnm-u-xeefff2 cnm-u-xa321fa cnm-u-x420aab cnm-u-mb-4">
            No matching belief found in library. Describe your own belief below!
        </div>

        <div class="cnm-u-text-center cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-x709770 cnm-u-x1d24cb cnm-u-x390758 cnm-u-x4342a5">
            OR WRITE YOUR OWN
        </div>

        <textarea id="iaLimitingBeliefInput" rows="3" placeholder="Describe the belief that's holding you back..." class="cnm-u-w-full cnm-u-x872b66 cnm-u-x3327a4 cnm-u-x50a0db cnm-u-xf9fa07 cnm-u-xbbd2b8 cnm-u-x22baad cnm-u-xc09af2 cnm-u-x7d5edc cnm-u-x58ccd1 cnm-u-mb-4 cnm-u-x9da40e cnm-u-x828348"></textarea>

        <button type="button" id="btnAnalyzeBelief" disabled class="cnm-u-w-full cnm-u-xaf3354 cnm-u-x067d8a cnm-u-x0d755c cnm-u-x872b66 cnm-u-xf9fa07 cnm-u-x1b959d cnm-u-xf11276 cnm-u-x5db9ed cnm-u-xeba8ef cnm-u-xdb9ab8 cnm-u-x4e108a cnm-u-xeffdbb">
            🧠 ANALYZE MY BELIEF
        </button>
    </div>

    <!-- ═══════════════════════════════════════
         3. SECTION 2 & 3 — CNM COACH ANALYSIS & EMPOWERING BELIEF (Progressive)
    ════════════════════════════════════════ -->
    <div id="iaAnalysisResultSection" class="cnm-u-hidden cnm-u-x3e43f6">
        
        <!-- CNM Coach Explanation Card -->
        <div class="cnm-card cnm-glass-card cnm-u-x0acd09 cnm-u-xae08fe cnm-u-x40f839 cnm-u-x96e646 cnm-u-mb-5 cnm-u-x51e344">
            <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-x390758 cnm-u-xad0718 cnm-u-xb8fb4b">
                <span class="cnm-u-x7a4594 cnm-u-x6b1af0 cnm-u-x984182 cnm-u-x2ecb57 cnm-u-x4342a5 cnm-u-flex cnm-u-items-center cnm-u-x63af93">
                    🧠 CNM COACH ANALYSIS
                </span>
                <span id="iaMatchTypeBadge" class="cnm-u-xe9e0e4 cnm-u-xdb8a1a cnm-u-xf9fa07 cnm-u-x1e6344 cnm-u-x57cb2c cnm-u-x984182 cnm-u-font-bold">
                    Approved Library Match
                </span>
            </div>

            <div class="cnm-u-x390758">
                <div class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-x175d91 cnm-u-x4342a5 cnm-u-mb-1">YOUR LIMITING BELIEF</div>
                <div id="iaDisplayLimitingBelief" class="cnm-u-xf11276 cnm-u-font-bold cnm-u-x8b328e cnm-u-xb99638">
                    "I'm not smart enough to solve difficult problems."
                </div>
            </div>

            <div>
                <div class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-x175d91 cnm-u-x4342a5 cnm-u-mb-1">WHAT THIS BELIEF IS DOING</div>
                <p id="iaDisplayCoachAnalysis" class="cnm-u-xdf6710 cnm-u-x6a0f6c cnm-u-m-0 cnm-u-x6dbc24">
                    You're treating difficulty as evidence about your intelligence rather than as feedback about the skill you're currently training.
                </p>
            </div>
        </div>

        <!-- Empowering Belief Hero Card -->
        <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xbb5a34 cnm-u-x5db5c2 cnm-u-x96e646 cnm-u-xd56c04">
            <span class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x2ecb57 cnm-u-x4342a5 cnm-u-block cnm-u-mb-2">
                YOUR RECOMMENDED EMPOWERING BELIEF
            </span>
            <div id="iaDisplayEmpoweringBelief" class="cnm-u-x4ef9d2 cnm-u-x1b959d cnm-u-xbbd2b8 cnm-u-x0c84f6 cnm-u-mb-5">
                "I am a resilient problem-solver who breaks down complex concepts until they yield."
            </div>
            <button type="button" id="btnUseEmpoweringBelief" class="cnm-u-x3e057c cnm-u-x067d8a cnm-u-x0f094d cnm-u-xab97eb cnm-u-x420aab cnm-u-x6b1af0 cnm-u-x309466 cnm-u-x8410c9 cnm-u-x4e108a">
                ⚡ USE THIS BELIEF
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         4. SECTION 4 & 5 — PERSONALIZE & 3 REFERENCES (Progressive)
    ════════════════════════════════════════ -->
    <div id="iaPersonalizeSection" class="cnm-u-hidden cnm-u-x3e43f6">
        
        <!-- Personalize Textarea Card -->
        <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x701142 cnm-u-x96e646 cnm-u-mb-6 cnm-u-x51e344">
            <h2 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x98fa46 cnm-u-x5db9ed">
                MAKE IT YOURS
            </h2>
            <p class="cnm-u-x309466 cnm-u-xe055ae cnm-u-x41f4e7 cnm-u-xc09af2">
                Rewrite this belief in words that feel natural and believable to you.
            </p>

            <textarea id="iaStudentEmpoweringInput" rows="3" class="cnm-u-w-full cnm-u-x872b66 cnm-u-x3327a4 cnm-u-x50a0db cnm-u-xf9fa07 cnm-u-x1b1142 cnm-u-font-bold cnm-u-xf11276 cnm-u-xc09af2 cnm-u-x7d5edc cnm-u-x58ccd1 cnm-u-x9da40e"></textarea>
        </div>

        <!-- 3 Evidence References Card -->
        <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x701142 cnm-u-x96e646 cnm-u-mb-6 cnm-u-x51e344">
            <h2 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-x1b1142 cnm-u-x98fa46 cnm-u-x5db9ed">
                PROVE IT WITH YOUR OWN EVIDENCE
            </h2>
            <p class="cnm-u-x309466 cnm-u-xe055ae cnm-u-x337e09 cnm-u-xc09af2">
                Your new belief becomes stronger when you can point to real evidence that supports it.
            </p>

            <!-- Reference 1 -->
            <div class="cnm-u-xeb7e85">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x984182 cnm-u-block cnm-u-x4feedf">
                    REFERENCE 1 — A time I have already demonstrated this:
                </label>
                <input type="text" id="iaRef1Input" placeholder="e.g. When I solved 15 Physics numericals after breaking them down into steps." class="cnm-u-w-full cnm-u-x3ba727 cnm-u-x3327a4 cnm-u-x701142 cnm-u-x420aab cnm-u-xbbd2b8 cnm-u-x309466 cnm-u-x7d5edc cnm-u-x9da40e" />
            </div>

            <!-- Reference 2 -->
            <div class="cnm-u-xeb7e85">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x984182 cnm-u-block cnm-u-x4feedf">
                    REFERENCE 2 — Evidence that proves I can develop this:
                </label>
                <input type="text" id="iaRef2Input" placeholder="e.g. Every time I systematically review solutions in my Learning Ledger, my understanding improves." class="cnm-u-w-full cnm-u-x3ba727 cnm-u-x3327a4 cnm-u-x701142 cnm-u-x420aab cnm-u-xbbd2b8 cnm-u-x309466 cnm-u-x7d5edc cnm-u-x9da40e" />
            </div>

            <!-- Reference 3 -->
            <div class="cnm-u-x2d98ad">
                <label class="cnm-u-x7a4594 cnm-u-font-bold cnm-u-x984182 cnm-u-block cnm-u-x4feedf">
                    REFERENCE 3 — An action I will take that reinforces this identity:
                </label>
                <input type="text" id="iaRef3Input" placeholder="e.g. I will execute a clean 90-minute Focus Block today without giving up on tough questions." class="cnm-u-w-full cnm-u-x3ba727 cnm-u-x3327a4 cnm-u-x701142 cnm-u-x420aab cnm-u-xbbd2b8 cnm-u-x309466 cnm-u-x7d5edc cnm-u-x9da40e" />
            </div>
        </div>

        <!-- Rewired Identity Statement Preview -->
        <div class="cnm-card cnm-glass-card cnm-u-x0acd09 cnm-u-x132d80 cnm-u-x5a2edb cnm-u-x96e646 cnm-u-mb-6">
            <span class="cnm-u-xe9e0e4 cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x2ecb57 cnm-u-x4342a5 cnm-u-block cnm-u-mb-2">
                MY REWIRED IDENTITY STATEMENT
            </span>
            <div id="iaIdentityStatementBox" class="cnm-u-xf11276 cnm-u-font-bold cnm-u-xbbd2b8 cnm-u-x6dbc24 cnm-u-xb99638">
                "I am a resilient problem-solver. Difficulty does not define my ability. I break problems down, stay with the process, and improve through deliberate practice."
            </div>
        </div>

        <!-- Save Button -->
        <button type="button" id="btnSaveIdentityVault" class="cnm-u-w-full cnm-u-xca2514 cnm-u-x067d8a cnm-u-xbbd2b8 cnm-u-x872b66 cnm-u-xf9fa07 cnm-u-x1b959d cnm-u-x1efdc0 cnm-u-x5db9ed cnm-u-x8410c9 cnm-u-xa9d223 cnm-u-x4e108a">
            ✓ SAVE TO MY IDENTITY VAULT
        </button>

        <div id="iaToastMessage" class="cnm-u-hidden cnm-u-mt-3 cnm-u-xb5edc1 cnm-u-x24b0e2 cnm-u-x5bfcc6 cnm-u-x420aab cnm-u-xf2aefd cnm-u-x309466 cnm-u-font-bold cnm-u-text-center">
            ✓ Saved to your Identity Vault.
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         5. SECTION 8 — IDENTITY AUDIT HISTORY (Compact 2-Card Viewport)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card cnm-u-x263cc9 cnm-u-xe67cfd cnm-u-x701142 cnm-u-x96e646 cnm-u-x7316ba cnm-u-x51e344">
        <div class="cnm-u-xa497bb cnm-u-x3ac866 cnm-u-mb-5 cnm-u-flex cnm-u-justify-between cnm-u-items-center">
            <div>
                <h3 class="cnm-u-x35868d cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-xa238d6 cnm-u-x5db9ed">YOUR IDENTITY AUDIT HISTORY</h3>
                <p class="cnm-u-xeefff2 cnm-u-xe055ae cnm-u-m-0">
                    Permanent vault of your disempowering belief reframes and evidence anchors.
                </p>
            </div>
            <span id="iaHistoryCountBadge" class="cnm-u-xe9e0e4 cnm-u-x2be79f cnm-u-xf9fa07 cnm-u-x09272e cnm-u-x965037 cnm-u-xce8662 cnm-u-font-bold">
                <?php echo count($historyRecords); ?> Saved Audits
            </span>
        </div>

        <div id="iaHistoryContainer" class="cnm-history-viewport">
            <div id="iaHistoryGrid" class="cnm-u-flex cnm-u-flex-col cnm-u-gap-4">
                <?php if (empty($historyRecords)): ?>
                    <div class="cnm-u-text-center cnm-u-xcee304 cnm-u-x175d91 cnm-u-x309466">
                        🧠 No identity audits saved yet. Enter a disempowering belief above to complete your first audit!
                    </div>
                <?php else: ?>
                    <?php foreach ($historyRecords as $item): 
                        $dateStr = !empty($item['created_at']) ? substr($item['created_at'], 0, 10) : 'Recent';
                        $cat = esc_html($item['belief_category'] ?? 'General');
                    ?>
                        <div class="cnm-u-xa38688 cnm-u-x2acde7 cnm-u-xf9fa07 cnm-u-xf8d354">
                            <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                                <span class="cnm-u-xe9e0e4 cnm-u-xdb8a1a cnm-u-x420aab cnm-u-x09272e cnm-u-x675301 cnm-u-xce8662 cnm-u-font-bold">
                                    <?php echo esc_html((string) $cat); ?>
                                </span>
                                <span class="cnm-u-x7a4594 cnm-u-x175d91"><?php echo esc_html((string) $dateStr); ?></span>
                            </div>

                            <div class="cnm-u-x2d98ad">
                                <span class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-x8b328e cnm-u-x4342a5">LIMITING BELIEF:</span>
                                <div class="cnm-u-x309466 cnm-u-x1fd7aa cnm-u-xb99638 cnm-u-xaeb83f">
                                    "<?php echo esc_html($item['limiting_belief']); ?>"
                                </div>
                            </div>

                            <div class="cnm-u-x2d98ad">
                                <span class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-xf2aefd cnm-u-x4342a5">EMPOWERING BELIEF:</span>
                                <div class="cnm-u-xdf6710 cnm-u-font-bold cnm-u-x1b1142 cnm-u-xaeb83f">
                                    "<?php echo esc_html($item['student_empowering_belief']); ?>"
                                </div>
                            </div>

                            <div class="cnm-u-x132d80 cnm-u-x3162e0 cnm-u-x8ebf6e cnm-u-xb08f71 cnm-u-mt-3">
                                <span class="cnm-u-x05998e cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x4342a5 cnm-u-block cnm-u-xcdbb71">REWIRED IDENTITY STATEMENT</span>
                                <div class="cnm-u-xeefff2 cnm-u-xbbd2b8 cnm-u-font-semi cnm-u-x0c84f6">
                                    <?php echo esc_html($item['identity_statement']); ?>
                                </div>
                            </div>

                            <?php if (!empty($item['reference_1']) || !empty($item['reference_2']) || !empty($item['reference_3'])): ?>
                                <div class="cnm-u-mt-3 cnm-u-x810111 cnm-u-x013696 cnm-u-x7a4594 cnm-u-xe055ae">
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
<script>
(function() {
    let currentCategory = 'All';
    let currentAnalysis = null;
    let selectedBeliefText = '';

    function getFetchNonce() {
        return <?php echo wp_json_encode((string) $restNonce, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    }

    function getRestUrl(path) {
        return '<?php echo esc_url_raw(rest_url('cnm-dashboard/v1/')); ?>' + path;
    }

    const beliefSearchInput = document.getElementById('iaBeliefSearch');
    const cardGridContainer = document.getElementById('iaBeliefCardGrid');
    const noResultsEl       = document.getElementById('iaBeliefNoResults');
    const beliefInput       = document.getElementById('iaLimitingBeliefInput');
    const btnAnalyze        = document.getElementById('btnAnalyzeBelief');

    function updateAnalyzeButtonState() {
        const text = (beliefInput?.value || '').trim();
        if (text.length >= 3) {
            btnAnalyze.disabled = false;
            btnAnalyze.style.opacity = '1';
            btnAnalyze.style.cursor = 'pointer';
        } else {
            btnAnalyze.disabled = true;
            btnAnalyze.style.opacity = '0.5';
            btnAnalyze.style.cursor = 'not-allowed';
        }
    }

    function selectBeliefCard(text, category) {
        selectedBeliefText = text;
        if (beliefInput) {
            beliefInput.value = text;
        }
        if (category) {
            currentCategory = category;
        }

        // Highlight selected card and set radio state
        document.querySelectorAll('.ia-belief-card').forEach(card => {
            const cardBelief = card.getAttribute('data-belief');
            const radio = card.querySelector('.ia-belief-radio');
            if (cardBelief === text) {
                card.classList.add('selected');
                if (radio) radio.checked = true;
            } else {
                card.classList.remove('selected');
                if (radio) radio.checked = false;
            }
        });

        updateAnalyzeButtonState();
    }

    function clearBeliefCardSelection() {
        selectedBeliefText = '';
        document.querySelectorAll('.ia-belief-card').forEach(card => {
            card.classList.remove('selected');
            const radio = card.querySelector('.ia-belief-radio');
            if (radio) radio.checked = false;
        });
    }

    function filterBeliefCards() {
        const query = (beliefSearchInput?.value || '').trim().toLowerCase();
        let totalVisible = 0;

        document.querySelectorAll('.ia-belief-card').forEach(card => {
            const cardCat  = card.getAttribute('data-category');
            const cardText = (card.getAttribute('data-belief') || '').toLowerCase();

            const categoryMatch = (currentCategory === 'All' || cardCat === currentCategory);
            const textMatch     = !query || cardText.includes(query);

            if (categoryMatch && textMatch) {
                card.style.display = 'block';
                totalVisible++;
            } else {
                card.style.display = 'none';
            }
        });

        if (noResultsEl) {
            noResultsEl.style.display = totalVisible === 0 ? 'block' : 'none';
        }
    }

    // Attach card selection events (click & radio change)
    document.querySelectorAll('.ia-belief-card').forEach(card => {
        card.addEventListener('click', function(e) {
            const text = this.getAttribute('data-belief');
            const cat  = this.getAttribute('data-category');
            selectBeliefCard(text, cat);
        });

        const radio = card.querySelector('.ia-belief-radio');
        if (radio) {
            radio.addEventListener('change', function(e) {
                if (this.checked) {
                    const text = card.getAttribute('data-belief');
                    const cat  = card.getAttribute('data-category');
                    selectBeliefCard(text, cat);
                }
            });
        }
    });

    // Search input filter event
    if (beliefSearchInput) {
        beliefSearchInput.addEventListener('input', filterBeliefCards);
    }

    // Enable/disable Analyze button based on textarea input
    if (beliefInput) {
        beliefInput.addEventListener('input', function() {
            const text = (beliefInput.value || '').trim();
            if (selectedBeliefText && text !== selectedBeliefText) {
                let foundMatchingCard = false;
                document.querySelectorAll('.ia-belief-card').forEach(card => {
                    if (card.getAttribute('data-belief') === text) {
                        card.classList.add('selected');
                        const radio = card.querySelector('.ia-belief-radio');
                        if (radio) radio.checked = true;
                        foundMatchingCard = true;
                        selectedBeliefText = text;
                    } else {
                        card.classList.remove('selected');
                        const radio = card.querySelector('.ia-belief-radio');
                        if (radio) radio.checked = false;
                    }
                });

                if (!foundMatchingCard) {
                    clearBeliefCardSelection();
                }
            }
            updateAnalyzeButtonState();
        });
    }

    // Category chips selection & card filtering
    document.querySelectorAll('.ia-chip').forEach(chip => {
        chip.addEventListener('click', function() {
            document.querySelectorAll('.ia-chip').forEach(c => {
                c.style.background = 'rgba(255,255,255,0.06)';
                c.style.borderColor = 'rgba(255,255,255,0.15)';
                c.style.color = 'rgba(255,255,255,0.8)';
            });
            this.style.background = 'rgba(245,158,11,0.2)';
            this.style.borderColor = '#F59E0B';
            this.style.color = '#F59E0B';
            currentCategory = this.getAttribute('data-category') || 'All';
            filterBeliefCards();
        });
    });

    // Analyze CTA Button
    if (btnAnalyze) {
        btnAnalyze.addEventListener('click', function() {
            const text = (beliefInput.value || '').trim();
            if (!text) return;

            btnAnalyze.disabled = true;
            btnAnalyze.textContent = '🧠 ANALYZING COGNITIVE PATTERN...';

            fetch(getRestUrl('dashboard/identity-audit/analyze'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': getFetchNonce()
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    limiting_belief: text,
                    category: currentCategory
                })
            })
            .then(res => res.json())
            .then(data => {
                btnAnalyze.disabled = false;
                btnAnalyze.textContent = '🧠 ANALYZE MY BELIEF';

                if (data && data.success) {
                    currentAnalysis = data;
                    renderAnalysisResult(data);
                } else {
                    const rawErr = (data && data.error) ? String(data.error) : '';
                    if (rawErr && !/database|mysql|wpdb|php|stack trace|fatal|uncaught|rest_no_route/i.test(rawErr)) {
                        if (window.CNMUI) window.CNMUI.toast(rawErr, 'error');
                    } else {
                        if (rawErr) console.error('Identity Audit analyze error:', rawErr);
                        if (window.CNMUI) window.CNMUI.toast('Something went wrong. Please try again.', 'error');
                    }
                }
            })
            .catch(err => {
                btnAnalyze.disabled = false;
                btnAnalyze.textContent = '🧠 ANALYZE MY BELIEF';
                console.error('Identity Audit analyze error:', err);
                if (window.CNMUI) window.CNMUI.toast('Something went wrong. Please try again.', 'error');
            });
        });
    }

    function renderAnalysisResult(data) {
        if (!data) return;
        const limEl = document.getElementById('iaDisplayLimitingBelief');
        if (limEl) limEl.textContent = '"' + (data.limiting_belief || '') + '"';

        const coachEl = document.getElementById('iaDisplayCoachAnalysis');
        if (coachEl) coachEl.textContent = data.coach_analysis || '';

        const empEl = document.getElementById('iaDisplayEmpoweringBelief');
        if (empEl) empEl.textContent = '"' + (data.empowering_belief || '') + '"';

        const badgeEl = document.getElementById('iaMatchTypeBadge');
        if (badgeEl) {
            badgeEl.textContent = data.matched ? (data.match_type === 'exact' ? 'CNM Library Exact Match' : 'CNM Library Semantic Match') : 'CNM Intelligent Reframe';
        }

        const studentInput = document.getElementById('iaStudentEmpoweringInput');
        if (studentInput) {
            studentInput.value = data.empowering_belief || '';
        }

        const resSec = document.getElementById('iaAnalysisResultSection');
        if (resSec) resSec.style.display = 'block';

        const persSec = document.getElementById('iaPersonalizeSection');
        if (persSec) persSec.style.display = 'block';

        updateIdentityStatementPreview();

        if (resSec) {
            resSec.scrollIntoView({ behavior: 'smooth' });
        }
    }

    // "USE THIS BELIEF" CTA Button
    const btnUseEmpowering = document.getElementById('btnUseEmpoweringBelief');
    if (btnUseEmpowering) {
        btnUseEmpowering.addEventListener('click', function() {
            const studentInput = document.getElementById('iaStudentEmpoweringInput');
            if (currentAnalysis && studentInput) {
                studentInput.value = currentAnalysis.empowering_belief || '';
                updateIdentityStatementPreview();
                studentInput.scrollIntoView({ behavior: 'smooth' });
                studentInput.focus();
            }
        });
    }

    // Dynamic Identity Statement Preview Updater
    const studentEmpInput = document.getElementById('iaStudentEmpoweringInput');
    const ref1Input = document.getElementById('iaRef1Input');
    const ref2Input = document.getElementById('iaRef2Input');
    const ref3Input = document.getElementById('iaRef3Input');

    [studentEmpInput, ref1Input, ref2Input, ref3Input].forEach(el => {
        if (el) el.addEventListener('input', updateIdentityStatementPreview);
    });

    function updateIdentityStatementPreview() {
        const empText = (studentEmpInput?.value || '').trim();
        const r3Text  = (ref3Input?.value || '').trim();

        let stmt = empText;
        if (!stmt) {
            stmt = 'I am a resilient problem-solver who executes daily commitments with discipline.';
        }

        if (r3Text) {
            stmt += ' Action Anchor: ' + r3Text;
        }

        const previewBox = document.getElementById('iaIdentityStatementBox');
        if (previewBox) {
            previewBox.textContent = '"' + stmt + '"';
        }
    }

    // Save to Identity Vault Button with Double-Click Lock & Server Hydration
    const btnSaveVault = document.getElementById('btnSaveIdentityVault');
    if (btnSaveVault) {
        btnSaveVault.addEventListener('click', function() {
            if (btnSaveVault.disabled) return;

            if (!currentAnalysis) {
                if (window.CNMUI) window.CNMUI.toast('Please analyze a disempowering belief first.', 'warning');
                return;
            }

            const empVal  = (studentEmpInput?.value || '').trim();
            const r1Val   = (ref1Input?.value || '').trim();
            const r2Val   = (ref2Input?.value || '').trim();
            const r3Val   = (ref3Input?.value || '').trim();
            const stmtBox = document.getElementById('iaIdentityStatementBox');
            const stmtVal = (stmtBox?.textContent || '').replace(/^"|"$/g, '').trim();

            if (!empVal) {
                if (window.CNMUI) window.CNMUI.toast('Please enter or select an empowering belief before saving.', 'warning');
                return;
            }

            btnSaveVault.disabled = true;
            btnSaveVault.style.opacity = '0.6';
            btnSaveVault.style.cursor = 'not-allowed';
            btnSaveVault.textContent = '⏳ SAVING TO IDENTITY VAULT...';

            fetch(getRestUrl('dashboard/identity-audit/save'), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': getFetchNonce()
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    limiting_belief: currentAnalysis.limiting_belief,
                    belief_category: currentAnalysis.category || currentCategory,
                    matched_belief_id: currentAnalysis.matched_belief_id || '',
                    coach_analysis: currentAnalysis.coach_analysis,
                    approved_empowering_belief: currentAnalysis.empowering_belief,
                    student_empowering_belief: empVal,
                    reference_1: r1Val,
                    reference_2: r2Val,
                    reference_3: r3Val,
                    identity_statement: stmtVal,
                    related_tools: currentAnalysis.related_tools || []
                })
            })
            .then(res => res.json())
            .then(data => {
                btnSaveVault.disabled = false;
                btnSaveVault.style.opacity = '1';
                btnSaveVault.style.cursor = 'pointer';
                btnSaveVault.textContent = '✓ SAVE TO MY IDENTITY VAULT';

                if (data && data.success) {
                    const toast = document.getElementById('iaToastMessage');
                    if (toast) {
                        toast.textContent = '✓ Saved to your Identity Vault.';
                        toast.style.display = 'block';
                        setTimeout(() => { toast.style.display = 'none'; }, 4000);
                    }

                    if (Array.isArray(data.history)) {
                        renderHistoryList(data.history);
                    } else {
                        fetchHistoryFromServer();
                    }

                    window.dispatchEvent(new CustomEvent('cnm:identity-audit-saved', { detail: data }));
                } else {
                    const rawErr = (data && data.error) ? String(data.error) : '';
                    if (rawErr && !/database|mysql|wpdb|php|stack trace|fatal|uncaught|rest_no_route/i.test(rawErr)) {
                        if (window.CNMUI) window.CNMUI.toast(rawErr, 'error');
                    } else {
                        if (rawErr) console.error('Save Identity Audit error:', rawErr);
                        if (window.CNMUI) window.CNMUI.toast("We couldn't save this audit. Please try again.", 'error');
                    }
                }
            })
            .catch(err => {
                btnSaveVault.disabled = false;
                btnSaveVault.style.opacity = '1';
                btnSaveVault.style.cursor = 'pointer';
                btnSaveVault.textContent = '✓ SAVE TO MY IDENTITY VAULT';
                console.error('Save Identity Audit error:', err);
                if (window.CNMUI) window.CNMUI.toast("We couldn't save this audit. Please try again.", 'error');
            });
        });
    }

    // Fetch history from server (source of truth)
    function fetchHistoryFromServer() {
        fetch(getRestUrl('dashboard/identity-audit/history'), {
            method: 'GET',
            headers: {
                'X-WP-Nonce': getFetchNonce()
            },
            credentials: 'same-origin'
        })
        .then(res => res.json())
        .then(data => {
            if (data && data.success && Array.isArray(data.history)) {
                renderHistoryList(data.history);
            }
        })
        .catch(err => {
            console.error('Fetch history error:', err);
        });
    }

    function renderHistoryList(records) {
        const badgeEl = document.getElementById('iaHistoryCountBadge');
        if (badgeEl) {
            badgeEl.textContent = (records ? records.length : 0) + ' Saved Audits';
        }

        const hintEl = document.getElementById('iaHistoryScrollHint');
        if (hintEl) {
            hintEl.style.display = (records && records.length > 2) ? 'block' : 'none';
        }

        const gridEl = document.getElementById('iaHistoryGrid');
        if (!gridEl) return;

        if (!records || records.length === 0) {
            gridEl.innerHTML = '<div class="cnm-u-text-center cnm-u-xcee304 cnm-u-x175d91 cnm-u-x309466">🧠 No identity audits saved yet. Enter a disempowering belief above to complete your first audit!</div>';
            return;
        }

        let html = '';
        records.forEach(item => {
            const dateStr = item.created_at ? item.created_at.substring(0, 10) : 'Recent';
            const cat = escapeHtml(item.belief_category || 'General');
            const lim = escapeHtml(item.limiting_belief || '');
            const emp = escapeHtml(item.student_empowering_belief || item.approved_empowering_belief || '');
            const stmt = escapeHtml(item.identity_statement || '');

            let refsHtml = '';
            if (item.reference_1) refsHtml += `<div>• <strong>Past Proof:</strong> ${escapeHtml(item.reference_1)}</div>`;
            if (item.reference_2) refsHtml += `<div>• <strong>Growth Evidence:</strong> ${escapeHtml(item.reference_2)}</div>`;
            if (item.reference_3) refsHtml += `<div>• <strong>Action Anchor:</strong> ${escapeHtml(item.reference_3)}</div>`;

            html += `
                <div class="cnm-u-xa38688 cnm-u-x2acde7 cnm-u-xf9fa07 cnm-u-xf8d354">
                    <div class="cnm-u-flex cnm-u-justify-between cnm-u-items-center cnm-u-mb-3">
                        <span class="cnm-u-xe9e0e4 cnm-u-xdb8a1a cnm-u-x420aab cnm-u-x09272e cnm-u-x675301 cnm-u-xce8662 cnm-u-font-bold">
                            ${cat}
                        </span>
                        <span class="cnm-u-x7a4594 cnm-u-x175d91">${dateStr}</span>
                    </div>

                    <div class="cnm-u-x2d98ad">
                        <span class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-x8b328e cnm-u-x4342a5">LIMITING BELIEF:</span>
                        <div class="cnm-u-x309466 cnm-u-x1fd7aa cnm-u-xb99638 cnm-u-xaeb83f">
                            "${lim}"
                        </div>
                    </div>

                    <div class="cnm-u-x2d98ad">
                        <span class="cnm-u-xe9e0e4 cnm-u-font-bold cnm-u-xf2aefd cnm-u-x4342a5">EMPOWERING BELIEF:</span>
                        <div class="cnm-u-xdf6710 cnm-u-font-bold cnm-u-x1b1142 cnm-u-xaeb83f">
                            "${emp}"
                        </div>
                    </div>

                    <div class="cnm-u-x132d80 cnm-u-x3162e0 cnm-u-x8ebf6e cnm-u-xb08f71 cnm-u-mt-3">
                        <span class="cnm-u-x05998e cnm-u-x6b1af0 cnm-u-xce8662 cnm-u-x4342a5 cnm-u-block cnm-u-xcdbb71">REWIRED IDENTITY STATEMENT</span>
                        <div class="cnm-u-xeefff2 cnm-u-xbbd2b8 cnm-u-font-semi cnm-u-x0c84f6">
                            ${stmt}
                        </div>
                    </div>

                    ${refsHtml ? `<div class="cnm-u-mt-3 cnm-u-x810111 cnm-u-x013696 cnm-u-x7a4594 cnm-u-xe055ae">${refsHtml}</div>` : ''}
                </div>
            `;
        });

        gridEl.innerHTML = html;
    }

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function handlePageTitleVisibility() {
        const pt = document.getElementById('pageTitle');
        if (!pt) return;
        const wrapper = document.getElementById('identityAuditWrapper') || document.getElementById('page-identity-audit');
        if (wrapper && wrapper.offsetParent !== null) {
            pt.style.display = 'none';
        }
    }

    // Hydrate history from server on SPA navigation
    window.addEventListener('cnm:page:changed', function(e) {
        handlePageTitleVisibility();
        if (e && e.detail && (e.detail.targetId === 'identity-audit' || e.detail.targetId === 'rewire-identity-audit')) {
            fetchHistoryFromServer();
        }
    });

    window.addEventListener('hashchange', handlePageTitleVisibility);

    // Hydrate history from server on cold load & hide duplicate title
    handlePageTitleVisibility();
    setTimeout(handlePageTitleVisibility, 50);
    fetchHistoryFromServer();
})();
</script>

