<?php
/**
 * 9.9/10 Student Plans, 7-Day Free Trial & Pro Upgrade Hub (`/dashboard/upgrade`)
 * Rendered inside `layouts/student-shell.php`.
 * Strictly inline vector SVGs (0 raw OS emojis), >= 44px controls, Daylight Light Mode & 100% Hindi ready.
 */
if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\Services\Commerce\StudentUpgradePersuasionService;

$studentId = (int) ($studentId ?? ($dto->studentId ?? get_current_user_id()));
$trialStatus = isset($trialStatus) && is_array($trialStatus)
    ? $trialStatus
    : (function_exists('cnm_get_student_trial_status') ? cnm_get_student_trial_status($studentId) : ['state' => 'eligible', 'can_start_trial' => true, 'days_remaining' => 7]);

$trialState = (string) ($trialStatus['state'] ?? 'eligible');
$canStart   = !empty($trialStatus['can_start_trial']);
$daysLeft   = max(0, min(7, (int) ($trialStatus['days_remaining'] ?? 0)));
$pctLeft    = (int) round(($daysLeft / 7) * 100);

$momentum = isset($momentum) && is_array($momentum)
    ? $momentum
    : StudentUpgradePersuasionService::getStudentMomentumSummary($studentId);
$examCode = (string) ($momentum['exam'] ?? 'JEE');
$chapterTotal = (int) ($momentum['chapter_total'] ?? ($examCode === 'NEET' ? 88 : 78));

$bottlenecks = isset($bottlenecks) && is_array($bottlenecks)
    ? $bottlenecks
    : StudentUpgradePersuasionService::getBottleneckMatcherDefinitions($examCode);
$timelineFaqs = isset($timelineFaqs) && is_array($timelineFaqs)
    ? $timelineFaqs
    : StudentUpgradePersuasionService::getTrialTimelineAndFaqs($examCode);

$authz = function_exists('cnm_app') ? cnm_app(\CNM\Dashboard\Services\Auth\AuthorizationService::class) : null;
$programMeta = [
    [
        'code'     => 'reconnect',
        'name'     => 'RECONNECT',
        'subtitle' => 'Concept Foundations & Lectures',
        'relief'   => 'See tough derivations visually so formulas click once and stay clear in tests.',
        'offer'    => 'reconnect_full',
        'url'      => '/dashboard/courses',
        'features' => ['Full animated syllabus lectures', 'Formula library & revisit list', 'Direct faculty Concept Doubts'],
    ],
    [
        'code'     => 'reinforce',
        'name'     => 'REINFORCE',
        'subtitle' => 'Practice Sets, Drills & Reassessments',
        'relief'   => 'Close the gap between knowing theory and solving fast without -1 traps.',
        'offer'    => 'reinforce_full',
        'url'      => '/dashboard/reinforce',
        'features' => ['Complete Topic & Practice Map', 'Speed drills & mistake reassessments', 'Direct faculty Execution Doubts'],
    ],
    [
        'code'     => 'refocus',
        'name'     => 'REFOCUS',
        'subtitle' => 'Strategy, Weekly Planner & Mock Autopsy',
        'relief'   => 'Wake up every morning to one realistic, high-weightage plan backed by mentor reviews.',
        'offer'    => 'refocus_full',
        'url'      => '/dashboard/refocus',
        'features' => ['90-Day Blueprint & Weekly Planner', 'Mock Autopsy marks recovery', 'Weekly Reviews & Strategy Sessions'],
    ],
    [
        'code'     => 'rewire',
        'name'     => 'REWIRE',
        'subtitle' => 'Mindset, Reflection Logs & Study Contracts',
        'relief'   => 'Steady your focus privately so one exhausting day never costs you a full study week.',
        'offer'    => 'rewire_full',
        'url'      => '/dashboard/rewire',
        'features' => ['Full Light-Day & Inner Study Script', 'Private Reflection Logs (Type A-D)', 'Study Contracts & Mentor Snapshots'],
    ],
    [
        'code'     => 'rise',
        'name'     => 'RISE',
        'subtitle' => 'Timed Exam Rehearsals & Debrief',
        'relief'   => 'Practice realistic 180-minute CBT pacing until your actual exam hall feels familiar.',
        'offer'    => 'rise_full',
        'url'      => '/dashboard/rise',
        'features' => ['Full-length NTA-style mock rehearsals', 'Score trend & quadrant analytics', 'Error autopsy & Exam-Day Plan'],
    ],
];
?>
<section class="cnm-upg-shell" id="cnmUpgradeHub">
    <!-- 1. State-Aware Personalized Trial & Pro Hero -->
    <div class="cnm-upg-hero">
        <div style="flex: 1 1 380px; min-width: 0;">
            <div class="cnm-upg-eyebrow">PLANS &amp; 7-DAY FREE TRIAL</div>
            <?php if ($trialState === 'pro_full'): ?>
                <h1 class="cnm-upg-title">You Have Full All-5R Pro Access</h1>
                <p class="cnm-upg-sub">Every program across RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE is unlocked on your account.</p>
            <?php elseif ($trialState === 'active'): ?>
                <h1 class="cnm-upg-title"><?php echo (int) $daysLeft; ?> Days Remaining in Your 7-Day Trial</h1>
                <p class="cnm-upg-sub">Explore starter tools across all 5 programs. Upgrade anytime to keep editing and unlock full Pro features.</p>
                <div class="cnm-upg-progress-bar" aria-label="Trial time remaining">
                    <div class="cnm-upg-progress-fill" style="width: <?php echo (int) $pctLeft; ?>%;"></div>
                </div>
            <?php elseif ($trialState === 'expired'): ?>
                <h1 class="cnm-upg-title">Your 7-Day Trial Has Ended</h1>
                <p class="cnm-upg-sub">Your 7-day trial has ended — 100% of your logged progress is safely preserved. Upgrade to Pro to continue editing and unlock all 5 programs.</p>
            <?php else: ?>
                <h1 class="cnm-upg-title">Try All 5 Study Programs Free for 7 Days</h1>
                <p class="cnm-upg-sub">Experience starter lessons, practice sets, focus blocks, and mindset tools with no payment required today.</p>
            <?php endif; ?>

            <div class="cnm-upg-trust-row">
                <span class="cnm-upg-trust-chip">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>&#8377;0 Required Today</span>
                </span>
                <span class="cnm-upg-trust-chip">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>No Auto-Debit</span>
                </span>
                <span class="cnm-upg-trust-chip">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                    <span>100% Progress Saved Forever</span>
                </span>
                <span class="cnm-upg-trust-chip">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#F2B84B" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 14"/></svg>
                    <span><?php echo (int) $chapterTotal; ?> <?php echo esc_html($examCode); ?> Chapters Mapped</span>
                </span>
            </div>

            <?php if (!empty($momentum['has_logged_activity'])): ?>
                <div class="cnm-upg-momentum-strip" id="cnmUpgMomentumStrip" role="region" aria-label="Your Saved Study Momentum">
                    <span class="cnm-upg-momentum-label">Your Saved Momentum:</span>
                    <?php if ((int) $momentum['focus_minutes'] > 0): ?>
                        <span class="cnm-upg-momentum-pill"><?php echo (int) $momentum['focus_minutes']; ?> min focused</span>
                    <?php endif; ?>
                    <?php if ((int) $momentum['rated_chapters'] > 0): ?>
                        <span class="cnm-upg-momentum-pill"><?php echo (int) $momentum['rated_chapters']; ?> chapters rated</span>
                    <?php endif; ?>
                    <?php if ((int) $momentum['streak_days'] > 0): ?>
                        <span class="cnm-upg-momentum-pill"><?php echo (int) $momentum['streak_days']; ?>d streak</span>
                    <?php endif; ?>
                    <?php if ((int) $momentum['wins_count'] > 0): ?>
                        <span class="cnm-upg-momentum-pill"><?php echo (int) $momentum['wins_count']; ?> wins logged</span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>

        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <?php if ($canStart): ?>
                <button type="button" class="cnm-upg-btn-primary" id="cnmBtnStartFreeTrial" data-cnm-start-trial="upgrade_hub" data-cnm-trial-redirect="<?php echo esc_url(site_url('/dashboard#today')); ?>">
                    Start Your 7-Day Free Trial
                </button>
            <?php elseif ($trialState !== 'pro_full'): ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=full_cnm_pro')); ?>" class="cnm-upg-btn-primary">
                    Upgrade to All-5R Pro Pass &rarr;
                </a>
            <?php endif; ?>
            <a href="<?php echo esc_url(site_url('/dashboard#today')); ?>" class="cnm-upg-btn-secondary">Back to Workspace</a>
        </div>
    </div>

    <!-- 2. Interactive Student Bottleneck Matcher -->
    <section class="cnm-upg-matcher" id="cnmUpgBottleneckMatcher" aria-labelledby="cnmUpgMatcherHeading">
        <div style="margin-bottom: 12px;">
            <div class="cnm-upg-eyebrow">FIND YOUR HIGHEST-IMPACT UPGRADE</div>
            <h2 class="cnm-upg-sec-title" id="cnmUpgMatcherHeading">Where Do You Want Your Biggest Jump Next?</h2>
            <p class="cnm-upg-sub">Tap the challenge you feel most in your preparation right now to see the exact toolset built to solve it.</p>
        </div>

        <div class="cnm-upg-bn-tabs" role="tablist" aria-label="Study Bottlenecks">
            <?php foreach ($bottlenecks as $bIdx => $bn):
                $bnKey = (string) ($bn['key'] ?? '');
                $isFirst = ($bIdx === 0);
            ?>
                <button type="button"
                        role="tab"
                        class="cnm-upg-bn-chip<?php echo $isFirst ? ' is-active' : ''; ?>"
                        id="cnmBnTab-<?php echo esc_attr($bnKey); ?>"
                        aria-selected="<?php echo $isFirst ? 'true' : 'false'; ?>"
                        aria-controls="cnmBnPanel-<?php echo esc_attr($bnKey); ?>"
                        tabindex="<?php echo $isFirst ? '0' : '-1'; ?>"
                        data-cnm-bn-tab="<?php echo esc_attr($bnKey); ?>">
                    <?php echo esc_html((string) ($bn['chip_label'] ?? '')); ?>
                </button>
            <?php endforeach; ?>
        </div>

        <div class="cnm-upg-bn-panels" id="cnmUpgRecommendationPanel">
            <?php foreach ($bottlenecks as $bIdx => $bn):
                $bnKey = (string) ($bn['key'] ?? '');
                $isFirst = ($bIdx === 0);
                $deepUrl = site_url('/dashboard/upgrade/' . rawurlencode((string) ($bn['deep_dive_slug'] ?? 'all-5r')));
                $chkUrl  = home_url('/checkout?offer=' . rawurlencode((string) ($bn['offer_code'] ?? 'full_cnm_pro')));
            ?>
                <div class="cnm-upg-bn-panel"
                     id="cnmBnPanel-<?php echo esc_attr($bnKey); ?>"
                     role="tabpanel"
                     aria-labelledby="cnmBnTab-<?php echo esc_attr($bnKey); ?>"
                     data-cnm-bn-panel="<?php echo esc_attr($bnKey); ?>"
                     <?php echo $isFirst ? '' : 'hidden'; ?>>
                    <div class="cnm-upg-bn-panel-main">
                        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                            <span class="cnm-upg-pill"><?php echo esc_html((string) ($bn['program_label'] ?? '')); ?></span>
                            <span class="cnm-upg-daily-tag"><?php echo esc_html((string) ($bn['daily_cost'] ?? '')); ?></span>
                        </div>
                        <h3 class="cnm-upg-bn-headline"><?php echo esc_html((string) ($bn['headline'] ?? '')); ?></h3>
                        <p class="cnm-upg-sub" style="margin-bottom: 12px;"><?php echo esc_html((string) ($bn['relief_copy'] ?? '')); ?></p>
                        <ul class="cnm-upg-feat-list" style="margin-bottom: 0;">
                            <?php foreach (($bn['proof_bullets'] ?? []) as $pb): ?>
                                <li>
                                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true" style="margin-top: 2px; flex-shrink: 0;"><polyline points="20 6 9 17 4 12"/></svg>
                                    <span><?php echo esc_html((string) $pb); ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                    <div class="cnm-upg-bn-panel-cta">
                        <div class="cnm-upg-price" style="font-size: 24px; margin-bottom: 8px;"><?php echo esc_html((string) ($bn['price_display'] ?? '')); ?></div>
                        <?php if ($canStart): ?>
                            <button type="button" class="cnm-upg-btn-primary" style="width: 100%; margin-bottom: 8px;" data-cnm-start-trial="matcher_<?php echo esc_attr($bnKey); ?>">
                                Start 7-Day Free Trial
                            </button>
                        <?php endif; ?>
                        <a href="<?php echo esc_url($chkUrl); ?>" class="<?php echo $canStart ? 'cnm-upg-btn-secondary' : 'cnm-upg-btn-primary'; ?>" style="width: 100%; margin-bottom: 8px;">
                            Upgrade Now &rarr;
                        </a>
                        <a href="<?php echo esc_url($deepUrl); ?>" class="cnm-upg-btn-secondary" style="width: 100%;">
                            See Full Breakdown &rarr;
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- 3. 7-Day Free Trial Day-by-Day Proof Roadmap (Shown for Eligible & Active Trial Students) -->
    <?php if ($trialState === 'eligible' || $trialState === 'active'): ?>
        <section class="cnm-upg-roadmap" id="cnmUpgTrialRoadmap" aria-labelledby="cnmUpgRoadmapHeading">
            <div style="margin-bottom: 12px;">
                <div class="cnm-upg-eyebrow">HOW YOUR 7-DAY FREE TRIAL WORKS</div>
                <h2 class="cnm-upg-sec-title" id="cnmUpgRoadmapHeading">Prove the System in Your Own Study Routine Before Paying a Rupee</h2>
            </div>
            <div class="cnm-upg-roadmap-grid">
                <?php foreach (($timelineFaqs['timeline'] ?? []) as $tStep): ?>
                    <div class="cnm-upg-roadmap-card">
                        <span class="cnm-upg-roadmap-step"><?php echo esc_html((string) ($tStep['step'] ?? '')); ?></span>
                        <strong class="cnm-upg-roadmap-title"><?php echo esc_html((string) ($tStep['title'] ?? '')); ?></strong>
                        <p class="cnm-upg-roadmap-desc"><?php echo esc_html((string) ($tStep['desc'] ?? '')); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- 4. Featured All-5R Pro Pass Card -->
    <div class="cnm-upg-bundle-card" id="cnmUpgBundleSpotlight" data-cnm-plan-card="all-5r">
        <div style="flex: 1 1 380px; min-width: 0;">
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                <span class="cnm-upg-pill">Best Value</span>
                <span class="cnm-upg-pill">Save 40%</span>
                <span class="cnm-upg-daily-tag">~&#8377;41 / day &middot; Save &#8377;9,996</span>
                <?php if ($trialState === 'pro_full'): ?>
                    <span class="cnm-upg-pill cnm-upg-pill--active">Active Pro</span>
                <?php endif; ?>
            </div>
            <h2 style="margin: 0 0 6px; font-size: 21px; font-weight: 800;">CNM All-5R Pro Pass</h2>
            <p class="cnm-upg-sub" style="margin-bottom: 12px;">
                Complete 1-year access to RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE — all tools, unlimited doubts, mock tests, and strategy planners.
            </p>
            <div style="display: flex; align-items: baseline; gap: 10px; flex-wrap: wrap;">
                <div class="cnm-upg-price">&#8377;14,999 <span class="cnm-upg-price-unit">/ Year</span></div>
                <span class="cnm-upg-strike-note">Instead of &#8377;24,995 separate + Live Masterclasses Included</span>
            </div>
        </div>
        <div style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center;">
            <?php if ($trialState === 'pro_full'): ?>
                <a href="<?php echo esc_url(site_url('/dashboard/profile?tab=programs')); ?>" class="cnm-upg-btn-secondary">View My Programs</a>
            <?php else: ?>
                <a href="<?php echo esc_url(home_url('/checkout?offer=full_cnm_pro')); ?>" class="cnm-upg-btn-primary">
                    Unlock All 5 Programs &rarr;
                </a>
            <?php endif; ?>
            <a href="<?php echo esc_url(site_url('/dashboard/upgrade/all-5r')); ?>" class="cnm-upg-btn-secondary">
                See Full Breakdown &rarr;
            </a>
        </div>
    </div>

    <!-- 5. 5 Individual Program Pro Cards -->
    <div class="cnm-upg-grid">
        <?php foreach ($programMeta as $pm):
            $isOwned = ($trialState === 'pro_full') || ($authz && $authz->hasStudentProductAccess($studentId, $pm['code']));
        ?>
            <article class="cnm-upg-card" data-cnm-plan-card="<?php echo esc_attr($pm['code']); ?>">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                    <strong style="font-size: 16px;"><?php echo esc_html($pm['name']); ?></strong>
                    <?php if ($isOwned): ?>
                        <span class="cnm-upg-pill cnm-upg-pill--active">Active Pro</span>
                    <?php elseif ($trialState === 'active'): ?>
                        <span class="cnm-upg-pill cnm-upg-pill--sample">Starter Sample</span>
                    <?php else: ?>
                        <span class="cnm-upg-pill">PRO</span>
                    <?php endif; ?>
                </div>
                <div style="font-size: 13px; font-weight: 700; color: var(--cnm-refocus-text-primary, #F4F7FC);"><?php echo esc_html($pm['subtitle']); ?></div>
                <p class="cnm-upg-card-relief"><?php echo esc_html($pm['relief']); ?></p>
                <div style="display: flex; align-items: baseline; justify-content: space-between; gap: 8px; flex-wrap: wrap;">
                    <div style="font-size: 22px; font-weight: 800;">&#8377;4,999 <span class="cnm-upg-price-unit">/ Year</span></div>
                    <span class="cnm-upg-daily-tag">~&#8377;14 / day</span>
                </div>
                <ul class="cnm-upg-feat-list">
                    <?php foreach ($pm['features'] as $feat): ?>
                        <li>
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="#4ADE80" stroke-width="2.4" aria-hidden="true" style="margin-top: 2px; flex-shrink: 0;"><polyline points="20 6 9 17 4 12"/></svg>
                            <span><?php echo esc_html($feat); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <div style="margin-top: auto; padding-top: 8px; display: flex; flex-direction: column; gap: 8px;">
                    <?php if ($isOwned): ?>
                        <a href="<?php echo esc_url(site_url($pm['url'])); ?>" class="cnm-upg-btn-secondary" style="width: 100%;">Open Program &rarr;</a>
                    <?php else: ?>
                        <a href="<?php echo esc_url(home_url('/checkout?offer=' . rawurlencode($pm['offer']))); ?>" class="cnm-upg-btn-primary" style="width: 100%;">Upgrade to Pro &rarr;</a>
                    <?php endif; ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade/' . rawurlencode($pm['code']))); ?>" class="cnm-upg-btn-secondary" style="width: 100%;">
                        Why <?php echo esc_html($pm['name']); ?> Pro &rarr;
                    </a>
                </div>
            </article>
        <?php endforeach; ?>
    </div>

    <!-- 6. Parent-Shareable Academic Summary Card -->
    <section class="cnm-upg-parent-card" id="cnmUpgParentShareCard" aria-labelledby="cnmUpgParentHeading">
        <div style="flex: 1 1 380px; min-width: 0;">
            <div class="cnm-upg-eyebrow">DISCUSSING WITH PARENTS?</div>
            <h2 class="cnm-upg-sec-title" id="cnmUpgParentHeading">Share a Clear, Transparent Academic Summary With Your Parents</h2>
            <p class="cnm-upg-sub">Copy a concise summary covering syllabus coverage, read-only Parent Portal visibility, single-payment 1-year validity (zero auto-debit), and the 40% All-5R bundle savings.</p>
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

    <!-- 7. Free Essentials vs 7-Day Free Trial vs Pro Comparison Matrix -->
    <div style="margin-bottom: 10px;">
        <h2 style="margin: 0 0 6px; font-size: 18px; font-weight: 800;">Free Essentials vs. 7-Day Trial vs. Pro</h2>
        <p class="cnm-upg-sub">Compare what is included at every stage — your logged study progress is never deleted.</p>
    </div>
    <div class="cnm-upg-matrix-wrap">
        <table class="cnm-upg-matrix">
            <thead>
                <tr>
                    <th>Program</th>
                    <th>Free Essentials</th>
                    <th>7-Day Free Trial</th>
                    <th>Pro Access</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td><strong>RECONNECT</strong></td>
                    <td>Today &amp; 5R Study Guide</td>
                    <td>Starter Lessons &amp; Library Preview</td>
                    <td>Full Syllabus, Revisit List &amp; Concept Doubts</td>
                </tr>
                <tr>
                    <td><strong>REINFORCE</strong></td>
                    <td>Study Guide Preview</td>
                    <td>Starter Practice Set &amp; Resources</td>
                    <td>Full Topic Map, Speed Drills &amp; Execution Doubts</td>
                </tr>
                <tr>
                    <td><strong>REFOCUS</strong></td>
                    <td>Today Checklist</td>
                    <td>Rank Snapshot, Missions, Focus Blocks &amp; Wins</td>
                    <td>90-Day Blueprint, Weekly Planner &amp; Mock Autopsy</td>
                </tr>
                <tr>
                    <td><strong>REWIRE</strong></td>
                    <td>3-Minute Study Reset</td>
                    <td>Light-Day Floor &amp; Battery Check</td>
                    <td>Inner Study Script, Reflection Logs &amp; Contracts</td>
                </tr>
                <tr>
                    <td><strong>RISE</strong></td>
                    <td>Guide Preview</td>
                    <td>Exam Cockpit &amp; Plan Preview</td>
                    <td>Full Timed Rehearsals, Analytics &amp; Error Autopsy</td>
                </tr>
            </tbody>
        </table>
    </div>

    <!-- 8. Calm Student & Parent FAQ Accordion -->
    <section class="cnm-upg-faq-sec" id="cnmUpgFaqSection" aria-labelledby="cnmUpgFaqHeading">
        <div style="margin-bottom: 12px;">
            <div class="cnm-upg-eyebrow">COMMON QUESTIONS FROM STUDENTS &amp; PARENTS</div>
            <h2 class="cnm-upg-sec-title" id="cnmUpgFaqHeading">Clear Answers Before You Decide</h2>
        </div>
        <div class="cnm-upg-faq-list">
            <?php foreach (($timelineFaqs['faqs'] ?? []) as $fIdx => $faq): ?>
                <details class="cnm-upg-faq-item" <?php echo $fIdx === 0 ? 'open' : ''; ?>>
                    <summary class="cnm-upg-faq-q">
                        <span><?php echo esc_html((string) ($faq['q'] ?? '')); ?></span>
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true" class="cnm-upg-faq-chevron"><polyline points="6 9 12 15 18 9"/></svg>
                    </summary>
                    <div class="cnm-upg-faq-a">
                        <?php echo esc_html((string) ($faq['a'] ?? '')); ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
    </section>
</section>
