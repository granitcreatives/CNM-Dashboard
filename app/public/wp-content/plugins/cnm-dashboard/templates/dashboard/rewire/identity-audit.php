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
$tableAudits = \CNM\Dashboard\Modules\Dashboard\Controllers\DashboardController::ensureIdentityAuditTableSchema($wpdb);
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
#iaDropdownTrigger:hover, #iaDropdownTrigger:focus {
    border-color: #F59E0B !important;
    box-shadow: 0 0 12px rgba(245, 158, 11, 0.15);
}
.ia-dropdown-row:hover, .ia-dropdown-row:focus {
    background: rgba(255, 255, 255, 0.06) !important;
    border-left-color: #F59E0B !important;
    outline: none;
}
.ia-dropdown-row.selected {
    background: rgba(245, 158, 11, 0.12) !important;
    border-left-color: #F59E0B !important;
}
.ia-dropdown-row.selected .ia-row-check {
    display: inline-block !important;
}
</style>

<div class="cnm-identity-audit-container" id="identityAuditWrapper" style="max-width:860px; margin:0 auto; padding:24px 16px; color:#F8FAFC; font-family:Inter, system-ui, -apple-system, sans-serif;">

    <!-- ═══════════════════════════════════════
         1. PAGE HEADER
    ════════════════════════════════════════ -->
    <div style="margin-bottom:28px;">
        <a href="#rewire" onclick="if(window.location.hash!=='#rewire'){window.location.hash='rewire';}" style="display:inline-flex; align-items:center; gap:6px; color:#38BDF8; font-size:13px; font-weight:600; text-decoration:none; margin-bottom:16px; transition:all 0.2s ease;">
            ← Back to REWIRE Dashboard
        </a>
        <div style="font-size:11px; font-weight:800; color:#F59E0B; letter-spacing:1.5px; text-transform:uppercase; margin-bottom:6px;">
            CNM SYSTEM LABS → REWIRE
        </div>
        <h1 style="font-size:30px; font-weight:900; color:#FFF; margin:0 0 8px 0; letter-spacing:-0.5px; display:flex; align-items:center; gap:12px;">
            IDENTITY AUDIT™
        </h1>
        <p style="font-size:15px; color:rgba(255,255,255,0.7); margin:0; line-height:1.5;">
            "Rewrite the beliefs that are quietly controlling your performance."
        </p>
    </div>

    <!-- ═══════════════════════════════════════
         2. SECTION 1 — BELIEF AUDIT INPUT
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:16px; margin-bottom:28px; box-shadow:0 8px 32px rgba(0,0,0,0.4); position:relative;">
        <h2 style="font-size:18px; font-weight:800; color:#F59E0B; margin:0 0 4px 0; letter-spacing:0.5px;">
            WHAT BELIEF IS HOLDING YOU BACK?
        </h2>
        <p style="font-size:13.5px; color:rgba(255,255,255,0.7); margin:0 0 20px 0; line-height:1.5;">
            Rewrite the belief that's affecting your performance.
        </p>

        <!-- Custom Searchable Dropdown Component -->
        <div id="iaCustomDropdownWrapper" style="position:relative; margin-bottom:20px;">
            <!-- Trigger Button -->
            <button type="button" id="iaDropdownTrigger" aria-expanded="false" style="width:100%; min-height:54px; padding:14px 18px; background:rgba(15,23,42,0.9); border:1px solid rgba(255,255,255,0.15); border-radius:12px; color:#FFF; font-size:14px; font-weight:600; text-align:left; display:flex; align-items:center; justify-content:space-between; gap:12px; cursor:pointer; outline:none; transition:all 0.2s ease; box-sizing:border-box;">
                <span id="iaDropdownTriggerText" style="color:rgba(255,255,255,0.6); overflow:hidden; text-overflow:ellipsis; white-space:nowrap; display:flex; align-items:center; gap:8px;">
                    <span>🔍</span> Choose a limiting belief...
                </span>
                <span style="color:#F59E0B; font-size:12px; transition:transform 0.2s ease;" id="iaDropdownChevron">▾</span>
            </button>

            <!-- Floating Panel -->
            <div id="iaDropdownPanel" style="display:none; position:absolute; top:calc(100% + 6px); left:0; right:0; z-index:1000; background:#0F172A; border:1px solid rgba(245,158,11,0.35); border-radius:12px; box-shadow:0 16px 40px rgba(0,0,0,0.7); backdrop-filter:blur(16px); overflow:hidden; opacity:0; transform:translateY(-6px); transition:opacity 0.15s ease, transform 0.15s ease;">
                <!-- Sticky Search Bar -->
                <div style="padding:12px 16px; background:rgba(15,23,42,0.95); border-bottom:1px solid rgba(255,255,255,0.08); position:sticky; top:0; z-index:10;">
                    <div style="position:relative; display:flex; align-items:center;">
                        <span style="position:absolute; left:12px; font-size:13px; color:rgba(255,255,255,0.4);">🔍</span>
                        <input type="text" id="iaDropdownSearch" placeholder="Search beliefs..." style="width:100%; padding:10px 12px 10px 34px; background:rgba(0,0,0,0.4); border:1px solid rgba(255,255,255,0.12); border-radius:8px; color:#FFF; font-size:13px; outline:none; box-sizing:border-box; transition:border-color 0.2s ease;" />
                    </div>
                </div>

                <!-- Grouped Belief Items List -->
                <div id="iaDropdownList" style="max-height:360px; overflow-y:auto; overflow-x:hidden; padding:8px 0; scroll-behavior:smooth;" class="cnm-history-viewport">
                    <?php 
                    $groupedBeliefs = [];
                    foreach ($approvedBeliefs as $b) {
                        $c = $b['category'] ?? 'General';
                        $groupedBeliefs[$c][] = $b;
                    }
                    ?>
                    <?php foreach ($groupedBeliefs as $catName => $items): ?>
                        <div class="ia-group-block" data-group-category="<?php echo esc_attr($catName); ?>">
                            <div style="padding:10px 16px 4px 16px; font-size:11px; font-weight:800; color:#F59E0B; letter-spacing:1px; text-transform:uppercase;">
                                <?php echo esc_html($catName); ?>
                            </div>
                            <?php foreach ($items as $b): ?>
                                <div class="ia-dropdown-row" data-belief="<?php echo esc_attr($b['disempowering']); ?>" data-category="<?php echo esc_attr($catName); ?>" tabindex="0" style="padding:12px 16px; font-size:13.5px; color:#E2E8F0; line-height:1.4; cursor:pointer; display:flex; align-items:center; justify-content:space-between; gap:12px; transition:all 0.15s ease; border-left:3px solid transparent;">
                                    <span class="ia-row-text"><?php echo esc_html($b['disempowering']); ?></span>
                                    <span class="ia-row-check" style="display:none; color:#10B981; font-weight:900; font-size:14px;">✓</span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                    <div id="iaDropdownNoResults" style="display:none; padding:24px 16px; text-align:center; color:rgba(255,255,255,0.5); font-size:13px;">
                        No matching belief found.
                    </div>
                </div>
            </div>
        </div>

        <div style="text-align:center; font-size:11px; font-weight:800; color:rgba(255,255,255,0.4); letter-spacing:1.5px; margin-bottom:14px; text-transform:uppercase;">
            OR WRITE YOUR OWN
        </div>

        <textarea id="iaLimitingBeliefInput" rows="3" placeholder="Describe the belief that's holding you back..." style="width:100%; padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.15); border-radius:12px; color:#FFF; font-size:14.5px; line-height:1.5; outline:none; resize:vertical; margin-bottom:16px; box-sizing:border-box; transition:border-color 0.2s ease;"></textarea>

        <!-- Category Chips -->
        <div style="margin-bottom:20px;">
            <div id="iaCategoryChips" style="display:flex; flex-wrap:wrap; gap:8px;">
                <?php foreach (['All', 'Confidence', 'Mistakes', 'Pressure', 'Time', 'Focus', 'Comparison', 'Failure', 'Procrastination', 'Ability'] as $cat): ?>
                    <button type="button" class="ia-chip<?php echo $cat === 'All' ? ' active' : ''; ?>" data-category="<?php echo $cat; ?>" style="<?php echo $cat === 'All' ? 'background:rgba(245,158,11,0.2); border:1px solid #F59E0B; color:#F59E0B;' : 'background:rgba(255,255,255,0.06); border:1px solid rgba(255,255,255,0.15); color:rgba(255,255,255,0.8);'; ?> padding:6px 14px; border-radius:20px; font-size:12.5px; font-weight:600; cursor:pointer; transition:all 0.2s ease;">
                        <?php echo $cat; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>

        <button type="button" id="btnAnalyzeBelief" disabled style="width:100%; background:linear-gradient(135deg, #F59E0B 0%, #D97706 100%); border:none; color:#000; padding:16px; border-radius:12px; font-weight:900; font-size:15px; letter-spacing:0.5px; cursor:not-allowed; opacity:0.5; transition:all 0.2s ease; box-shadow:0 4px 16px rgba(245,158,11,0.25);">
            🧠 ANALYZE MY BELIEF
        </button>
    </div>

    <!-- ═══════════════════════════════════════
         3. SECTION 2 & 3 — CNM COACH ANALYSIS & EMPOWERING BELIEF (Progressive)
    ════════════════════════════════════════ -->
    <div id="iaAnalysisResultSection" style="display:none; margin-bottom:28px;">
        
        <!-- CNM Coach Explanation Card -->
        <div class="cnm-card cnm-glass-card" style="padding:24px; background:rgba(15,23,42,0.9); border:1.5px solid rgba(56,189,248,0.3); border-radius:16px; margin-bottom:20px; box-shadow:0 8px 32px rgba(0,0,0,0.4);">
            <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:14px; border-bottom:1px solid rgba(255,255,255,0.08); padding-bottom:10px;">
                <span style="font-size:12px; font-weight:800; color:#38BDF8; letter-spacing:1px; text-transform:uppercase; display:flex; align-items:center; gap:6px;">
                    🧠 CNM COACH ANALYSIS
                </span>
                <span id="iaMatchTypeBadge" style="font-size:11px; padding:3px 10px; border-radius:12px; background:rgba(56,189,248,0.15); border:1px solid rgba(56,189,248,0.4); color:#38BDF8; font-weight:700;">
                    Approved Library Match
                </span>
            </div>

            <div style="margin-bottom:14px;">
                <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase; margin-bottom:4px;">YOUR LIMITING BELIEF</div>
                <div id="iaDisplayLimitingBelief" style="font-size:15px; font-weight:700; color:#FCA5A5; font-style:italic;">
                    "I'm not smart enough to solve difficult problems."
                </div>
            </div>

            <div>
                <div style="font-size:11px; font-weight:700; color:rgba(255,255,255,0.5); text-transform:uppercase; margin-bottom:4px;">WHAT THIS BELIEF IS DOING</div>
                <p id="iaDisplayCoachAnalysis" style="font-size:14px; color:#E2E8F0; margin:0; line-height:1.6;">
                    You're treating difficulty as evidence about your intelligence rather than as feedback about the skill you're currently training.
                </p>
            </div>
        </div>

        <!-- Empowering Belief Hero Card -->
        <div class="cnm-card cnm-glass-card" style="padding:28px; background:radial-gradient(circle at top left, rgba(245,158,11,0.15), rgba(15,23,42,0.95)); border:2px solid #F59E0B; border-radius:16px; box-shadow:0 8px 32px rgba(245,158,11,0.2);">
            <span style="font-size:11px; font-weight:800; color:#F59E0B; letter-spacing:1px; text-transform:uppercase; display:block; margin-bottom:8px;">
                YOUR RECOMMENDED EMPOWERING BELIEF
            </span>
            <div id="iaDisplayEmpoweringBelief" style="font-size:20px; font-weight:900; color:#FFF; line-height:1.4; margin-bottom:20px;">
                "I am a resilient problem-solver who breaks down complex concepts until they yield."
            </div>
            <button type="button" id="btnUseEmpoweringBelief" style="background:#F59E0B; border:none; color:#000; padding:12px 24px; border-radius:10px; font-weight:800; font-size:13.5px; cursor:pointer; transition:all 0.2s ease;">
                ⚡ USE THIS BELIEF
            </button>
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         4. SECTION 4 & 5 — PERSONALIZE & 3 REFERENCES (Progressive)
    ════════════════════════════════════════ -->
    <div id="iaPersonalizeSection" style="display:none; margin-bottom:28px;">
        
        <!-- Personalize Textarea Card -->
        <div class="cnm-card cnm-glass-card" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:16px; margin-bottom:24px; box-shadow:0 8px 32px rgba(0,0,0,0.4);">
            <h2 style="font-size:18px; font-weight:800; color:#F59E0B; margin:0 0 6px 0; letter-spacing:0.5px;">
                MAKE IT YOURS
            </h2>
            <p style="font-size:13.5px; color:rgba(255,255,255,0.7); margin:0 0 16px 0; line-height:1.5;">
                Rewrite this belief in words that feel natural and believable to you.
            </p>

            <textarea id="iaStudentEmpoweringInput" rows="3" style="width:100%; padding:16px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.15); border-radius:12px; color:#10B981; font-weight:700; font-size:15px; line-height:1.5; outline:none; resize:vertical; box-sizing:border-box;"></textarea>
        </div>

        <!-- 3 Evidence References Card -->
        <div class="cnm-card cnm-glass-card" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:16px; margin-bottom:24px; box-shadow:0 8px 32px rgba(0,0,0,0.4);">
            <h2 style="font-size:18px; font-weight:800; color:#10B981; margin:0 0 6px 0; letter-spacing:0.5px;">
                PROVE IT WITH YOUR OWN EVIDENCE
            </h2>
            <p style="font-size:13.5px; color:rgba(255,255,255,0.7); margin:0 0 20px 0; line-height:1.5;">
                Your new belief becomes stronger when you can point to real evidence that supports it.
            </p>

            <!-- Reference 1 -->
            <div style="margin-bottom:18px;">
                <label style="font-size:12px; font-weight:700; color:#38BDF8; display:block; margin-bottom:6px;">
                    REFERENCE 1 — A time I have already demonstrated this:
                </label>
                <input type="text" id="iaRef1Input" placeholder="e.g. When I solved 15 Physics numericals after breaking them down into steps." style="width:100%; padding:12px 14px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.12); border-radius:10px; color:#FFF; font-size:13.5px; outline:none; box-sizing:border-box;" />
            </div>

            <!-- Reference 2 -->
            <div style="margin-bottom:18px;">
                <label style="font-size:12px; font-weight:700; color:#38BDF8; display:block; margin-bottom:6px;">
                    REFERENCE 2 — Evidence that proves I can develop this:
                </label>
                <input type="text" id="iaRef2Input" placeholder="e.g. Every time I systematically review solutions in my Learning Ledger, my understanding improves." style="width:100%; padding:12px 14px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.12); border-radius:10px; color:#FFF; font-size:13.5px; outline:none; box-sizing:border-box;" />
            </div>

            <!-- Reference 3 -->
            <div style="margin-bottom:10px;">
                <label style="font-size:12px; font-weight:700; color:#38BDF8; display:block; margin-bottom:6px;">
                    REFERENCE 3 — An action I will take that reinforces this identity:
                </label>
                <input type="text" id="iaRef3Input" placeholder="e.g. I will execute a clean 90-minute Focus Block today without giving up on tough questions." style="width:100%; padding:12px 14px; background:rgba(0,0,0,0.35); border:1px solid rgba(255,255,255,0.12); border-radius:10px; color:#FFF; font-size:13.5px; outline:none; box-sizing:border-box;" />
            </div>
        </div>

        <!-- Rewired Identity Statement Preview -->
        <div class="cnm-card cnm-glass-card" style="padding:24px; background:rgba(245,158,11,0.08); border:1.5px solid rgba(245,158,11,0.4); border-radius:16px; margin-bottom:24px;">
            <span style="font-size:11px; font-weight:800; color:#F59E0B; letter-spacing:1px; text-transform:uppercase; display:block; margin-bottom:8px;">
                MY REWIRED IDENTITY STATEMENT
            </span>
            <div id="iaIdentityStatementBox" style="font-size:15px; font-weight:700; color:#FFF; line-height:1.6; font-style:italic;">
                "I am a resilient problem-solver. Difficulty does not define my ability. I break problems down, stay with the process, and improve through deliberate practice."
            </div>
        </div>

        <!-- Save Button -->
        <button type="button" id="btnSaveIdentityVault" style="width:100%; background:linear-gradient(135deg, #10B981 0%, #059669 100%); border:none; color:#FFF; padding:16px; border-radius:12px; font-weight:900; font-size:15.5px; letter-spacing:0.5px; cursor:pointer; box-shadow:0 4px 20px rgba(16,185,129,0.3); transition:all 0.2s ease;">
            ✓ SAVE TO MY IDENTITY VAULT
        </button>

        <div id="iaToastMessage" style="display:none; margin-top:12px; padding:12px 16px; background:rgba(16,185,129,0.2); border:1px solid #10B981; border-radius:10px; color:#6EE7B7; font-size:13.5px; font-weight:700; text-align:center;">
            ✓ Saved to your Identity Vault.
        </div>
    </div>

    <!-- ═══════════════════════════════════════
         5. SECTION 8 — IDENTITY AUDIT HISTORY (Compact 2-Card Viewport)
    ════════════════════════════════════════ -->
    <div class="cnm-card cnm-glass-card" style="padding:28px; background:rgba(15,23,42,0.85); border:1px solid rgba(255,255,255,0.12); border-radius:16px; margin-bottom:32px; box-shadow:0 8px 32px rgba(0,0,0,0.4);">
        <div style="border-bottom:1px solid rgba(255,255,255,0.1); padding-bottom:14px; margin-bottom:20px; display:flex; justify-content:space-between; align-items:center;">
            <div>
                <h3 style="font-size:18px; font-weight:800; color:#F59E0B; margin:0 0 4px 0; letter-spacing:0.5px;">YOUR IDENTITY AUDIT HISTORY</h3>
                <p style="font-size:13px; color:rgba(255,255,255,0.7); margin:0;">
                    Permanent vault of your disempowering belief reframes and evidence anchors.
                </p>
            </div>
            <span id="iaHistoryCountBadge" style="font-size:11px; padding:4px 12px; border-radius:12px; background:rgba(245,158,11,0.15); border:1px solid rgba(245,158,11,0.4); color:#F59E0B; font-weight:700;">
                <?php echo count($historyRecords); ?> Saved Audits
            </span>
        </div>

        <div id="iaHistoryContainer" class="cnm-history-viewport">
            <div id="iaHistoryGrid" style="display:flex; flex-direction:column; gap:16px;">
                <?php if (empty($historyRecords)): ?>
                    <div style="text-align:center; padding:32px; color:rgba(255,255,255,0.5); font-size:13.5px;">
                        🧠 No identity audits saved yet. Enter a disempowering belief above to complete your first audit!
                    </div>
                <?php else: ?>
                    <?php foreach ($historyRecords as $item): 
                        $dateStr = !empty($item['created_at']) ? substr($item['created_at'], 0, 10) : 'Recent';
                        $cat = esc_html($item['belief_category'] ?? 'General');
                    ?>
                        <div style="background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:20px;">
                            <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                                <span style="font-size:11px; padding:3px 10px; border-radius:10px; background:rgba(245,158,11,0.15); border:1px solid rgba(245,158,11,0.3); color:#F59E0B; font-weight:700;">
                                    <?php echo $cat; ?>
                                </span>
                                <span style="font-size:12px; color:rgba(255,255,255,0.5);"><?php echo $dateStr; ?></span>
                            </div>

                            <div style="margin-bottom:10px;">
                                <span style="font-size:11px; font-weight:700; color:#FCA5A5; text-transform:uppercase;">LIMITING BELIEF:</span>
                                <div style="font-size:13.5px; color:rgba(255,255,255,0.85); font-style:italic; margin-top:2px;">
                                    "<?php echo esc_html($item['limiting_belief']); ?>"
                                </div>
                            </div>

                            <div style="margin-bottom:10px;">
                                <span style="font-size:11px; font-weight:700; color:#6EE7B7; text-transform:uppercase;">EMPOWERING BELIEF:</span>
                                <div style="font-size:14px; font-weight:700; color:#10B981; margin-top:2px;">
                                    "<?php echo esc_html($item['student_empowering_belief']); ?>"
                                </div>
                            </div>

                            <div style="background:rgba(245,158,11,0.08); border-left:3px solid #F59E0B; padding:10px 14px; border-radius:6px; margin-top:12px;">
                                <span style="font-size:10.5px; font-weight:800; color:#F59E0B; text-transform:uppercase; display:block; margin-bottom:2px;">REWIRED IDENTITY STATEMENT</span>
                                <div style="font-size:13px; color:#FFF; font-weight:600; line-height:1.4;">
                                    <?php echo esc_html($item['identity_statement']); ?>
                                </div>
                            </div>

                            <?php if (!empty($item['reference_1']) || !empty($item['reference_2']) || !empty($item['reference_3'])): ?>
                                <div style="margin-top:12px; pt:8px; border-top:1px dashed rgba(255,255,255,0.08); font-size:12px; color:rgba(255,255,255,0.7);">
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
        return '<?php echo $restNonce; ?>';
    }

    function getRestUrl(path) {
        return '<?php echo esc_url_raw(rest_url('cnm-dashboard/v1/')); ?>' + path;
    }

    const dropdownWrapper = document.getElementById('iaCustomDropdownWrapper');
    const dropdownTrigger = document.getElementById('iaDropdownTrigger');
    const triggerText     = document.getElementById('iaDropdownTriggerText');
    const chevron         = document.getElementById('iaDropdownChevron');
    const dropdownPanel   = document.getElementById('iaDropdownPanel');
    const dropdownSearch  = document.getElementById('iaDropdownSearch');
    const dropdownList    = document.getElementById('iaDropdownList');
    const noResultsEl     = document.getElementById('iaDropdownNoResults');
    const beliefInput     = document.getElementById('iaLimitingBeliefInput');
    const btnAnalyze      = document.getElementById('btnAnalyzeBelief');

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

    function toggleDropdown(open) {
        if (!dropdownPanel) return;
        const isOpen = open !== undefined ? open : (dropdownPanel.style.display === 'none' || !dropdownPanel.style.display);
        if (isOpen) {
            dropdownPanel.style.display = 'block';
            setTimeout(() => {
                dropdownPanel.style.opacity = '1';
                dropdownPanel.style.transform = 'translateY(0)';
            }, 10);
            if (chevron) chevron.style.transform = 'rotate(180deg)';
            if (dropdownTrigger) dropdownTrigger.setAttribute('aria-expanded', 'true');
            if (dropdownSearch) {
                dropdownSearch.focus();
            }
        } else {
            dropdownPanel.style.opacity = '0';
            dropdownPanel.style.transform = 'translateY(-6px)';
            setTimeout(() => {
                dropdownPanel.style.display = 'none';
            }, 150);
            if (chevron) chevron.style.transform = 'rotate(0deg)';
            if (dropdownTrigger) dropdownTrigger.setAttribute('aria-expanded', 'false');
        }
    }

    function escapeHtml(str) {
        return (str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function selectBeliefRow(text, category) {
        selectedBeliefText = text;
        if (beliefInput) {
            beliefInput.value = text;
        }
        if (triggerText) {
            triggerText.innerHTML = '<span style="color:#10B981; font-weight:800;">✓</span> <span style="color:#FFF; font-weight:600;">' + escapeHtml(text) + '</span>';
        }
        if (category) {
            currentCategory = category;
        }

        // Highlight selected row
        document.querySelectorAll('.ia-dropdown-row').forEach(row => {
            if (row.getAttribute('data-belief') === text) {
                row.classList.add('selected');
            } else {
                row.classList.remove('selected');
            }
        });

        toggleDropdown(false);
        updateAnalyzeButtonState();
    }

    function resetTriggerPlaceholder() {
        selectedBeliefText = '';
        if (triggerText) {
            triggerText.innerHTML = '<span>🔍</span> Choose a limiting belief...';
        }
        document.querySelectorAll('.ia-dropdown-row').forEach(row => {
            row.classList.remove('selected');
        });
    }

    function filterBeliefRows() {
        const query = (dropdownSearch?.value || '').trim().toLowerCase();
        let totalVisible = 0;

        document.querySelectorAll('.ia-group-block').forEach(group => {
            const groupCat = group.getAttribute('data-group-category');
            let groupVisibleCount = 0;

            const categoryMatch = (currentCategory === 'All' || groupCat === currentCategory);

            group.querySelectorAll('.ia-dropdown-row').forEach(row => {
                const beliefText = (row.getAttribute('data-belief') || '').toLowerCase();
                const textMatch = !query || beliefText.includes(query);

                if (categoryMatch && textMatch) {
                    row.style.display = 'flex';
                    groupVisibleCount++;
                    totalVisible++;
                } else {
                    row.style.display = 'none';
                }
            });

            if (groupVisibleCount > 0) {
                group.style.display = 'block';
            } else {
                group.style.display = 'none';
            }
        });

        if (noResultsEl) {
            noResultsEl.style.display = totalVisible === 0 ? 'block' : 'none';
        }
    }

    // Toggle dropdown on trigger click
    if (dropdownTrigger) {
        dropdownTrigger.addEventListener('click', function(e) {
            e.stopPropagation();
            toggleDropdown();
        });
    }

    // Search input filter event
    if (dropdownSearch) {
        dropdownSearch.addEventListener('input', filterBeliefRows);
        dropdownSearch.addEventListener('click', e => e.stopPropagation());
    }

    // Select row click event
    document.querySelectorAll('.ia-dropdown-row').forEach(row => {
        row.addEventListener('click', function(e) {
            e.stopPropagation();
            const text = this.getAttribute('data-belief');
            const cat  = this.getAttribute('data-category');
            selectBeliefRow(text, cat);
        });
        row.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                const text = this.getAttribute('data-belief');
                const cat  = this.getAttribute('data-category');
                selectBeliefRow(text, cat);
            }
        });
    });

    // Enable/disable Analyze button based on textarea input
    if (beliefInput) {
        beliefInput.addEventListener('input', function() {
            const text = (beliefInput.value || '').trim();
            if (selectedBeliefText && text !== selectedBeliefText) {
                resetTriggerPlaceholder();
            }
            updateAnalyzeButtonState();
        });
    }

    // Category chips selection & dropdown filtering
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
            filterBeliefRows();
        });
    });

    // Close panel when clicking outside
    document.addEventListener('click', function(e) {
        if (dropdownWrapper && !dropdownWrapper.contains(e.target)) {
            toggleDropdown(false);
        }
    });

    // Keyboard navigation inside dropdown panel
    document.addEventListener('keydown', function(e) {
        if (dropdownPanel && dropdownPanel.style.display !== 'none') {
            if (e.key === 'Escape') {
                toggleDropdown(false);
            }
        }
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
                        alert(rawErr);
                    } else {
                        if (rawErr) console.error('Identity Audit analyze error:', rawErr);
                        alert('Something went wrong. Please try again.');
                    }
                }
            })
            .catch(err => {
                btnAnalyze.disabled = false;
                btnAnalyze.textContent = '🧠 ANALYZE MY BELIEF';
                console.error('Identity Audit analyze error:', err);
                alert('Something went wrong. Please try again.');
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
                alert('Please analyze a disempowering belief first.');
                return;
            }

            const empVal  = (studentEmpInput?.value || '').trim();
            const r1Val   = (ref1Input?.value || '').trim();
            const r2Val   = (ref2Input?.value || '').trim();
            const r3Val   = (ref3Input?.value || '').trim();
            const stmtBox = document.getElementById('iaIdentityStatementBox');
            const stmtVal = (stmtBox?.textContent || '').replace(/^"|"$/g, '').trim();

            if (!empVal) {
                alert('Please enter or select an empowering belief before saving.');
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
                } else {
                    const rawErr = (data && data.error) ? String(data.error) : '';
                    if (rawErr && !/database|mysql|wpdb|php|stack trace|fatal|uncaught|rest_no_route/i.test(rawErr)) {
                        alert(rawErr);
                    } else {
                        if (rawErr) console.error('Save Identity Audit error:', rawErr);
                        alert("We couldn't save this audit. Please try again.");
                    }
                }
            })
            .catch(err => {
                btnSaveVault.disabled = false;
                btnSaveVault.style.opacity = '1';
                btnSaveVault.style.cursor = 'pointer';
                btnSaveVault.textContent = '✓ SAVE TO MY IDENTITY VAULT';
                console.error('Save Identity Audit error:', err);
                alert("We couldn't save this audit. Please try again.");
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
            gridEl.innerHTML = '<div style="text-align:center; padding:32px; color:rgba(255,255,255,0.5); font-size:13.5px;">🧠 No identity audits saved yet. Enter a disempowering belief above to complete your first audit!</div>';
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
                <div style="background:rgba(255,255,255,0.04); border:1px solid rgba(255,255,255,0.08); border-radius:12px; padding:20px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
                        <span style="font-size:11px; padding:3px 10px; border-radius:10px; background:rgba(245,158,11,0.15); border:1px solid rgba(245,158,11,0.3); color:#F59E0B; font-weight:700;">
                            ${cat}
                        </span>
                        <span style="font-size:12px; color:rgba(255,255,255,0.5);">${dateStr}</span>
                    </div>

                    <div style="margin-bottom:10px;">
                        <span style="font-size:11px; font-weight:700; color:#FCA5A5; text-transform:uppercase;">LIMITING BELIEF:</span>
                        <div style="font-size:13.5px; color:rgba(255,255,255,0.85); font-style:italic; margin-top:2px;">
                            "${lim}"
                        </div>
                    </div>

                    <div style="margin-bottom:10px;">
                        <span style="font-size:11px; font-weight:700; color:#6EE7B7; text-transform:uppercase;">EMPOWERING BELIEF:</span>
                        <div style="font-size:14px; font-weight:700; color:#10B981; margin-top:2px;">
                            "${emp}"
                        </div>
                    </div>

                    <div style="background:rgba(245,158,11,0.08); border-left:3px solid #F59E0B; padding:10px 14px; border-radius:6px; margin-top:12px;">
                        <span style="font-size:10.5px; font-weight:800; color:#F59E0B; text-transform:uppercase; display:block; margin-bottom:2px;">REWIRED IDENTITY STATEMENT</span>
                        <div style="font-size:13px; color:#FFF; font-weight:600; line-height:1.4;">
                            ${stmt}
                        </div>
                    </div>

                    ${refsHtml ? `<div style="margin-top:12px; pt:8px; border-top:1px dashed rgba(255,255,255,0.08); font-size:12px; color:rgba(255,255,255,0.7);">${refsHtml}</div>` : ''}
                </div>
            `;
        });

        gridEl.innerHTML = html;
    }

    function escapeHtml(str) {
        return String(str).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Hydrate history from server on SPA navigation
    window.addEventListener('cnm:page:changed', function(e) {
        if (e && e.detail && (e.detail.targetId === 'identity-audit' || e.detail.targetId === 'rewire-identity-audit')) {
            fetchHistoryFromServer();
        }
    });

    // Hydrate history from server on cold load
    fetchHistoryFromServer();
})();
</script>

