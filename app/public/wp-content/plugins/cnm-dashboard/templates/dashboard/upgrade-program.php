<?php
/**
 * Dedicated Per-Program & All-5R Persuasion Deep-Dive Page (`/dashboard/upgrade/{program}`)
 * Rendered inside `layouts/student-shell.php`.
 * Strictly inline vector SVGs (0 raw OS emojis), >= 44px controls, Daylight Light Mode & 100% Hindi ready.
 */
if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\Services\Commerce\StudentUpgradePersuasionService;

$studentId = (int) ($studentId ?? get_current_user_id());
$slug = isset($slug) ? (string) $slug : 'all-5r';
$trialStatus = isset($trialStatus) && is_array($trialStatus)
    ? $trialStatus
    : (function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status($studentId) : ['state' => 'eligible', 'can_start_trial' => true]);

$trialState = (string) ($trialStatus['state'] ?? 'eligible');
$canStart   = !empty($trialStatus['can_start_trial']);

$momentum = isset($momentum) && is_array($momentum)
    ? $momentum
    : StudentUpgradePersuasionService::getStudentMomentumSummary($studentId);
$examCode = (string) ($momentum['exam'] ?? 'JEE');

$deepDives = isset($deepDives) && is_array($deepDives)
    ? $deepDives
    : StudentUpgradePersuasionService::getProgramDeepDiveCatalog($examCode);
$spec = isset($spec) && is_array($spec)
    ? $spec
    : ($deepDives[$slug] ?? $deepDives['all-5r']);
$timelineFaqs = isset($timelineFaqs) && is_array($timelineFaqs)
    ? $timelineFaqs
    : StudentUpgradePersuasionService::getTrialTimelineAndFaqs($examCode);

$programs = isset($programs) && is_array($programs) ? $programs : [];
$progCode = (string) ($spec['program_code'] ?? 'full_cnm');
$isOwned = ($trialState === 'pro_full')
    || !empty($programs['full_cnm'])
    || ($progCode !== 'full_cnm' && !empty($programs[$progCode]));

$offerCode = (string) ($spec['offer_code'] ?? 'full_cnm_pro');
$checkoutUrl = home_url('/checkout?offer=' . rawurlencode($offerCode));
$bundleCheckoutUrl = home_url('/checkout?offer=full_cnm_pro');
?>
<section class="cnm-upg-shell" id="cnmProgramDeepDiveHub" data-program-slug="<?php echo esc_attr($slug); ?>">
    <!-- Top Navigation & 6-Plan Switcher -->
    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px;">
        <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-secondary" style="padding: 8px 14px;">
            &larr; All Plans &amp; 7-Day Trial
        </a>
        <div class="cnm-upg-bn-tabs" id="cnmProgUpgTabs" aria-label="Switch Program Plan">
            <?php foreach ($deepDives as $dKey => $dItem):
                $isActiveTab = ($dKey === $slug);
            ?>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade/' . rawurlencode($dKey))); ?>"
                   class="cnm-upg-bn-chip<?php echo $isActiveTab ? ' is-active' : ''; ?>"
                   <?php echo $isActiveTab ? 'aria-current="page"' : ''; ?>>
                    <?php echo esc_html((string) ($dItem['tab_label'] ?? strtoupper($dKey))); ?>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- 1. Program Transformation Hero -->
    <div class="cnm-upg-hero cnm-upg-hero--deep">
        <div style="flex: 1 1 420px; min-width: 0;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                <span class="cnm-upg-pill"><?php echo esc_html((string) ($spec['badge'] ?? '')); ?></span>
                <span class="cnm-upg-daily-tag"><?php echo esc_html((string) ($spec['daily_cost'] ?? '')); ?></span>
                <?php if ($isOwned): ?>
                    <span class="cnm-upg-pill cnm-upg-pill--active">Active Pro</span>
                <?php endif; ?>
            </div>
            <div class="cnm-upg-eyebrow"><?php echo esc_html((string) ($spec['eyebrow'] ?? '')); ?></div>
            <h1 class="cnm-upg-title"><?php echo esc_html((string) ($spec['title'] ?? '')); ?></h1>
            <p class="cnm-upg-sub"><?php echo esc_html((string) ($spec['subtitle'] ?? '')); ?></p>
        </div>

        <div class="cnm-upg-deep-price-card">
            <div class="cnm-upg-price">
                <?php echo esc_html((string) ($spec['price'] ?? '₹4,999')); ?>
                <span class="cnm-upg-price-unit"><?php echo esc_html((string) ($spec['price_unit'] ?? '/ Year')); ?></span>
            </div>
            <div style="font-size: 12.5px; color: var(--cnm-refocus-text-subtle, #9FB0C7); margin-bottom: 12px;">
                Single payment &middot; 365 days full access &middot; No auto-debit
            </div>
            <?php if ($isOwned): ?>
                <a href="<?php echo esc_url(site_url((string) ($spec['workspace_url'] ?? '/dashboard#today'))); ?>" class="cnm-upg-btn-primary" style="width: 100%; margin-bottom: 8px;">
                    Open Program &rarr;
                </a>
            <?php else: ?>
                <a href="<?php echo esc_url($checkoutUrl); ?>" class="cnm-upg-btn-primary" style="width: 100%; margin-bottom: 8px;">
                    Upgrade Now &rarr;
                </a>
                <?php if ($canStart): ?>
                    <button type="button" class="cnm-upg-btn-secondary" style="width: 100%;" data-cnm-start-trial="deep_dive_<?php echo esc_attr($slug); ?>">
                        Start 7-Day Free Trial
                    </button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- 2. Typical Study Friction vs. With Pro Transformation Grid -->
    <section style="margin-bottom: 24px;" aria-labelledby="cnmProgShiftHeading">
        <div style="margin-bottom: 12px;">
            <div class="cnm-upg-eyebrow">WHY STUDENTS UPGRADE</div>
            <h2 class="cnm-upg-sec-title" id="cnmProgShiftHeading">How Your Daily Preparation Shifts</h2>
        </div>
        <div class="cnm-upg-ba-grid" id="cnmProgBeforeAfterGrid">
            <?php foreach (($spec['before_after'] ?? []) as $row): ?>
                <div class="cnm-upg-ba-row">
                    <div class="cnm-upg-ba-col cnm-upg-ba-col--before">
                        <span class="cnm-upg-ba-kicker">Common Study Friction</span>
                        <p><?php echo esc_html((string) ($row['without'] ?? '')); ?></p>
                    </div>
                    <div class="cnm-upg-ba-col cnm-upg-ba-col--after">
                        <span class="cnm-upg-ba-kicker cnm-upg-ba-kicker--after">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                            <span>With CNM Pro</span>
                        </span>
                        <p><?php echo esc_html((string) ($row['with'] ?? '')); ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 3. Subtool-by-Subtool Breakdown Grid -->
    <section style="margin-bottom: 24px;" aria-labelledby="cnmProgToolsHeading">
        <div style="margin-bottom: 12px;">
            <div class="cnm-upg-eyebrow">WHAT IS INCLUDED</div>
            <h2 class="cnm-upg-sec-title" id="cnmProgToolsHeading">Every Workspace &amp; Feature Inside This Plan</h2>
        </div>
        <div class="cnm-upg-subtools-grid" id="cnmProgSubtoolsGrid">
            <?php foreach (($spec['subtools'] ?? []) as $st):
                $tierStr = (string) ($st['tier'] ?? 'Pro Exclusive');
                $isTrialTier = (stripos($tierStr, 'Trial') !== false || stripos($tierStr, 'Free') !== false);
            ?>
                <article class="cnm-upg-subtool-card">
                    <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 8px;">
                        <strong style="font-size: 15px; line-height: 1.35;"><?php echo esc_html((string) ($st['name'] ?? '')); ?></strong>
                        <span class="cnm-upg-pill<?php echo $isTrialTier ? ' cnm-upg-pill--sample' : ''; ?>"><?php echo esc_html($tierStr); ?></span>
                    </div>
                    <p class="cnm-upg-roadmap-desc"><?php echo esc_html((string) ($st['desc'] ?? '')); ?></p>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 4. Smart All-5R Bundle Math Callout (Shown on Individual ₹4,999 Pages) -->
    <?php if ($slug !== 'all-5r' && $trialState !== 'pro_full' && empty($programs['full_cnm'])): ?>
        <div class="cnm-upg-bundle-card" id="cnmProgSmartBundleNudge">
            <div style="flex: 1 1 380px; min-width: 0;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                    <span class="cnm-upg-pill">Smart Bundle Math</span>
                    <span class="cnm-upg-pill">Save &#8377;9,996</span>
                </div>
                <h2 style="margin: 0 0 6px; font-size: 20px; font-weight: 800;">Want All 5 Programs Working Together + Live Masterclasses?</h2>
                <p class="cnm-upg-sub">
                    Unlocking all 5 programs separately costs &#8377;24,995/year. The CNM All-5R Pro Pass gives you RECONNECT, REINFORCE, REFOCUS, REWIRE, RISE, and Live Interactive Masterclasses for &#8377;14,999/year (~&#8377;41/day).
                </p>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="<?php echo esc_url($bundleCheckoutUrl); ?>" class="cnm-upg-btn-primary">
                    Unlock All 5 Programs &mdash; &#8377;14,999/yr
                </a>
                <a href="<?php echo esc_url(site_url('/dashboard/upgrade/all-5r')); ?>" class="cnm-upg-btn-secondary">
                    Explore All-5R Pass &rarr;
                </a>
            </div>
        </div>
    <?php endif; ?>

    <!-- 5. Parent-Shareable Summary -->
    <section class="cnm-upg-parent-card" aria-labelledby="cnmProgParentHeading">
        <div style="flex: 1 1 380px; min-width: 0;">
            <div class="cnm-upg-eyebrow">DISCUSSING WITH PARENTS?</div>
            <h2 class="cnm-upg-sec-title" id="cnmProgParentHeading">Share a Clear, Transparent Academic Summary With Your Parents</h2>
            <p class="cnm-upg-sub">Copy a clear overview covering syllabus coverage, read-only Parent Portal visibility, and single-payment 1-year validity.</p>
        </div>
        <div style="display: flex; flex-direction: column; align-items: flex-start; gap: 8px;">
            <button type="button"
                    class="cnm-upg-btn-secondary"
                    id="cnmBtnCopyParentPitch"
                    data-parent-en="<?php echo esc_attr((string) ($timelineFaqs['parent_summary_en'] ?? '')); ?>"
                    data-parent-hi="<?php echo esc_attr((string) ($timelineFaqs['parent_summary_hi'] ?? '')); ?>">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                <span>Copy Summary for Parents</span>
            </button>
            <div id="cnmParentCopyStatus" class="cnm-trial-status-msg" role="status" aria-live="polite" hidden></div>
        </div>
    </section>
</section>
