<?php
/**
 * Public Pre-Signup 7-Day Free Trial & 5R Pro Plans Showcase (`/plans` & `/free-trial`)
 * Standalone responsive template for prospective students, parents, and authenticated users.
 * Strictly inline vector SVGs (0 raw OS emojis), >= 44px controls, Daylight Light Mode & 100% Hindi ready.
 */
if (!defined('ABSPATH')) {
    exit;
}

use CNM\Dashboard\Services\Commerce\StudentUpgradePersuasionService;

$isLoggedIn = !empty($isLoggedIn);
$studentId  = (int) ($studentId ?? 0);
$examCode   = isset($examCode) ? StudentUpgradePersuasionService::normalizeExam((string) $examCode) : 'JEE';
$chapters   = ($examCode === 'NEET') ? 88 : 78;

$cnmPubLang      = function_exists('cnm_get_student_ui_lang') ? cnm_get_student_ui_lang($studentId) : 'en';
$cnmPubHtmlAttrs = function_exists('cnm_get_student_html_attrs') ? cnm_get_student_html_attrs($studentId) : ('lang="' . esc_attr($cnmPubLang) . '" data-cnm-lang="' . esc_attr($cnmPubLang) . '"');
$cnmPubLangCfg   = function_exists('cnm_get_lang_client_config') ? cnm_get_lang_client_config($studentId) : ['lang' => $cnmPubLang, 'restUrl' => '', 'nonce' => '', 'isReadOnly' => false];
$cnmPubLangCfg['isLoggedIn'] = $isLoggedIn;
$pluginMainFile  = dirname(__DIR__, 2) . '/cnm-dashboard.php';
$interFontUrl    = plugins_url('assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2', $pluginMainFile);
$tokensCssVer    = is_file(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/cnm-design-tokens.css') : '1.0.0';
$uiPrimJsVer     = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-ui-primitives.js') : '1.0.0';
$themeCssVer     = is_file(dirname(__DIR__, 2) . '/assets/css/refocus-theme.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/refocus-theme.css') : '1.0.0';
$upgCssVer       = is_file(dirname(__DIR__, 2) . '/assets/css/student-upgrade.css') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/css/student-upgrade.css') : '1.0.0';
$dictJsVer       = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n-dict.js') : '1.0.0';
$i18nJsVer       = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-i18n.js') : '1.0.0';
$trialJsVer      = is_file(dirname(__DIR__, 2) . '/assets/js/cnm-student-trial.js') ? (string) filemtime(dirname(__DIR__, 2) . '/assets/js/cnm-student-trial.js') : '1.0.0';

$bottlenecks  = isset($bottlenecks) && is_array($bottlenecks) ? $bottlenecks : StudentUpgradePersuasionService::getBottleneckMatcherDefinitions($examCode);
$timelineFaqs = isset($timelineFaqs) && is_array($timelineFaqs) ? $timelineFaqs : StudentUpgradePersuasionService::getTrialTimelineAndFaqs($examCode);

$primaryTrialHref = $isLoggedIn ? site_url('/dashboard/upgrade') : home_url('/signup?intent=trial');
$programCards = [
    [
        'code'     => 'reconnect',
        'name'     => 'RECONNECT',
        'subtitle' => 'Concept Foundations & Lectures',
        'relief'   => 'See tough derivations visually so formulas click once and stay clear in tests.',
        'offer'    => 'reconnect_full',
        'features' => ['Full animated syllabus lectures', 'Formula library & revisit list', 'Direct faculty Concept Doubts'],
    ],
    [
        'code'     => 'reinforce',
        'name'     => 'REINFORCE',
        'subtitle' => 'Practice Sets, Drills & Reassessments',
        'relief'   => 'Close the gap between knowing theory and solving fast without -1 traps.',
        'offer'    => 'reinforce_full',
        'features' => ['Complete Topic & Practice Map', 'Speed drills & mistake reassessments', 'Direct faculty Execution Doubts'],
    ],
    [
        'code'     => 'refocus',
        'name'     => 'REFOCUS',
        'subtitle' => 'Strategy, Weekly Planner & Mock Autopsy',
        'relief'   => 'Wake up every morning to one realistic, high-weightage plan backed by mentor reviews.',
        'offer'    => 'refocus_full',
        'features' => ['90-Day Blueprint & Weekly Planner', 'Mock Autopsy marks recovery', 'Weekly Reviews & Strategy Sessions'],
    ],
    [
        'code'     => 'rewire',
        'name'     => 'REWIRE',
        'subtitle' => 'Mindset, Reflection Logs & Study Contracts',
        'relief'   => 'Steady your focus privately so one exhausting day never costs you a full study week.',
        'offer'    => 'rewire_full',
        'features' => ['Full Light-Day & Inner Study Script', 'Private Reflection Logs (Type A-D)', 'Study Contracts & Mentor Snapshots'],
    ],
    [
        'code'     => 'rise',
        'name'     => 'RISE',
        'subtitle' => 'Timed Exam Rehearsals & Debrief',
        'relief'   => 'Practice realistic 180-minute CBT pacing until your actual exam hall feels familiar.',
        'offer'    => 'rise_full',
        'features' => ['Full-length NTA-style mock rehearsals', 'Score trend & quadrant analytics', 'Error autopsy & Exam-Day Plan'],
    ],
];
?>
<!DOCTYPE html>
<html <?php echo $cnmPubHtmlAttrs; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CNM 5R Study System — 7-Day Free Trial &amp; Pro Plans</title>
    <link rel="preload" href="<?php echo esc_url($interFontUrl); ?>" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/cnm-design-tokens.css', $pluginMainFile) . '?ver=' . rawurlencode($tokensCssVer)); ?>">
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/refocus-theme.css', $pluginMainFile) . '?ver=' . rawurlencode($themeCssVer)); ?>">
    <link rel="stylesheet" href="<?php echo esc_url(plugins_url('assets/css/student-upgrade.css', $pluginMainFile) . '?ver=' . rawurlencode($upgCssVer)); ?>">
    <script>
        window.CNM_LANG_CONFIG = <?php echo wp_json_encode($cnmPubLangCfg); ?>;
        window.CNM_I18N_CONFIG = window.CNM_LANG_CONFIG;
    </script>
    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-ui-primitives.js', $pluginMainFile) . '?ver=' . rawurlencode($uiPrimJsVer)); ?>"></script>
    <style>
        .cnm-skip-link {
            position: absolute;
            top: -100px;
            left: 12px;
            z-index: 9999;
            padding: 10px 16px;
            border-radius: 8px;
            background: #F2B84B;
            color: #17120A;
            font-weight: 700;
            font-size: 14px;
            text-decoration: none;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.35);
            transition: top 0.15s ease;
        }
        .cnm-skip-link:focus {
            top: 12px;
            outline: 2px solid #FFFFFF;
            outline-offset: 2px;
        }
        body.cnm-public-plans-body {
            margin: 0;
            min-height: 100vh;
            background: #080F1D;
            color: #F4F7FC;
            font-family: var(--cnm-font-sans, 'Inter', 'Noto Sans Devanagari', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif);
        }
        .cnm-pub-topbar {
            position: sticky;
            top: 0;
            z-index: 60;
            background: rgba(8, 15, 29, 0.90);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid #23354E;
            padding: 10px 20px;
        }
        .cnm-pub-topbar-inner {
            max-width: 1180px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: nowrap;
        }
        .cnm-pub-brand {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: inherit;
            min-height: 44px;
            flex-shrink: 0;
        }
        .cnm-pub-brand-monogram {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            background: rgba(242, 184, 75, 0.16);
            border: 1px solid rgba(242, 184, 75, 0.4);
            color: #F2B84B;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            flex-shrink: 0;
        }
        .cnm-pub-brand-name {
            font-weight: 800;
            font-size: 15px;
            white-space: nowrap;
        }
        .cnm-pub-topbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: nowrap;
            min-width: 0;
        }
        .cnm-pub-exam-switch {
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .cnm-pub-mobile-subbar {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        .cnm-pub-wrap {
            max-width: 1180px;
            margin: 0 auto;
            padding: 24px 20px 56px;
            box-sizing: border-box;
        }
        html[data-cnm-theme="light"] body.cnm-public-plans-body {
            background: #F3F6FB !important;
            color: #0F172A !important;
        }
        html[data-cnm-theme="light"] .cnm-pub-topbar {
            background: rgba(255, 255, 255, 0.94) !important;
            border-bottom-color: #D8E1EE !important;
        }
        html[data-cnm-theme="light"] .cnm-pub-brand-monogram {
            background: #FEF3C7 !important;
            border-color: #B45309 !important;
            color: #78350F !important;
        }
        @media (max-width: 768px) {
            .cnm-pub-topbar {
                padding: 6px 12px;
                min-height: 56px;
                max-height: 64px;
                box-sizing: border-box;
                display: flex;
                align-items: center;
            }
            .cnm-pub-topbar-inner {
                width: 100%;
                gap: 8px;
            }
            .cnm-pub-exam-switch,
            .cnm-pub-signin-link {
                display: none !important;
            }
            .cnm-pub-topbar .cnm-upg-btn-primary {
                padding: 8px 12px;
                font-size: 13px;
                white-space: nowrap;
            }
            .cnm-pub-mobile-subbar {
                display: flex;
            }
        }
        @media (max-width: 480px) {
            .cnm-pub-brand-name {
                display: none;
            }
        }
        .cnm-pub-legal-footer {
            border-top: 1px solid #23354E;
            background: #0B1324;
            color: #CBD5E1;
            padding: 24px 20px 32px;
            box-sizing: border-box;
            width: 100%;
            max-width: 100%;
        }
        .cnm-pub-legal-footer-inner {
            max-width: 1180px;
            margin: 0 auto;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px 24px;
        }
        .cnm-pub-legal-meta {
            margin: 0;
            font-size: 13px;
            line-height: 1.5;
            color: #CBD5E1;
        }
        .cnm-pub-legal-links {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 6px 10px;
        }
        .cnm-pub-legal-links a {
            display: inline-flex;
            align-items: center;
            min-height: 44px;
            padding: 8px 12px;
            border-radius: 8px;
            color: #F2B84B;
            font-size: 13px;
            font-weight: 600;
            text-decoration: underline;
            text-underline-offset: 3px;
            box-sizing: border-box;
        }
        .cnm-pub-legal-links a:hover,
        .cnm-pub-legal-links a:focus-visible {
            background: rgba(242, 184, 75, 0.14);
            color: #FDE68A;
        }
        .cnm-pub-legal-links a:focus-visible {
            outline: 2px solid #F2B84B;
            outline-offset: 2px;
        }
        html[data-cnm-theme="light"] .cnm-pub-legal-footer {
            background: #E8EEF7 !important;
            border-top-color: #CBD5E1 !important;
            color: #1E293B !important;
        }
        html[data-cnm-theme="light"] .cnm-pub-legal-meta {
            color: #1E293B !important;
        }
        html[data-cnm-theme="light"] .cnm-pub-legal-links a {
            color: #78350F !important;
        }
        html[data-cnm-theme="light"] .cnm-pub-legal-links a:hover,
        html[data-cnm-theme="light"] .cnm-pub-legal-links a:focus-visible {
            background: rgba(120, 53, 15, 0.10) !important;
            color: #451A03 !important;
        }
        html[data-cnm-theme="light"] .cnm-pub-legal-links a:focus-visible {
            outline-color: #78350F !important;
        }
    </style>
</head>
<body class="cnm-public-plans-body cnm-refocus-theme">
    <a href="#main-content" class="cnm-skip-link">Skip to main content</a>
    <header class="cnm-pub-topbar cnm-public-topbar">
        <div class="cnm-pub-topbar-inner">
            <a href="<?php echo esc_url($isLoggedIn ? site_url('/dashboard#today') : home_url('/login')); ?>" class="cnm-pub-brand" aria-label="CNM Exam Prep">
                <span class="cnm-pub-brand-monogram" data-no-i18n="1" aria-hidden="true">C</span>
                <span class="cnm-pub-brand-name">CNM Exam Prep</span>
            </a>

            <div class="cnm-pub-topbar-actions">
                <div class="cnm-pub-exam-switch" role="group" aria-label="Target exam">
                    <a href="<?php echo esc_url(add_query_arg('exam', 'JEE', home_url('/plans'))); ?>" class="cnm-upg-bn-chip<?php echo $examCode === 'JEE' ? ' is-active' : ''; ?>">JEE (78 Chapters)</a>
                    <a href="<?php echo esc_url(add_query_arg('exam', 'NEET', home_url('/plans'))); ?>" class="cnm-upg-bn-chip<?php echo $examCode === 'NEET' ? ' is-active' : ''; ?>">NEET (88 Chapters)</a>
                </div>
                <?php if (function_exists('cnm_render_lang_toggle_html')) { echo cnm_render_lang_toggle_html($cnmPubLang, 'public_plans'); } ?>
                <?php if ($isLoggedIn): ?>
                    <a href="<?php echo esc_url(site_url('/dashboard/upgrade')); ?>" class="cnm-upg-btn-primary">Open Student Plans &rarr;</a>
                <?php else: ?>
                    <a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-upg-btn-secondary cnm-pub-signin-link">Sign In</a>
                    <a href="<?php echo esc_url(home_url('/signup?intent=trial')); ?>" class="cnm-upg-btn-primary">Start Free Trial</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <main id="main-content" class="cnm-pub-wrap" tabindex="-1">
        <div id="cnmPublicPlansRoot">
        <!-- Mobile-only exam switcher & Sign In strip (keeps sticky header compact <=64px) -->
        <div class="cnm-pub-mobile-subbar" aria-label="Exam stream and account links">
            <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(add_query_arg('exam', 'JEE', home_url('/plans'))); ?>" class="cnm-upg-bn-chip<?php echo $examCode === 'JEE' ? ' is-active' : ''; ?>">JEE (78 Chapters)</a>
                <a href="<?php echo esc_url(add_query_arg('exam', 'NEET', home_url('/plans'))); ?>" class="cnm-upg-bn-chip<?php echo $examCode === 'NEET' ? ' is-active' : ''; ?>">NEET (88 Chapters)</a>
            </div>
            <?php if (!$isLoggedIn): ?>
                <a href="<?php echo esc_url(home_url('/login')); ?>" class="cnm-upg-btn-secondary" style="padding: 8px 14px; font-size: 13px;">Sign In</a>
            <?php endif; ?>
        </div>
        <!-- 1. Hero -->
        <div class="cnm-upg-hero">
            <div style="flex: 1 1 400px; min-width: 0;">
                <div class="cnm-upg-eyebrow">PLANS &amp; 7-DAY FREE TRIAL</div>
                <h1 class="cnm-upg-title">Try All 5 Study Programs Free for 7 Days</h1>
                <p class="cnm-upg-sub">Experience starter lessons, practice sets, focus blocks, and mindset tools with no payment required today.</p>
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
                        <span><?php echo (int) $chapters; ?> <?php echo esc_html($examCode); ?> Chapters Mapped</span>
                    </span>
                </div>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="<?php echo esc_url($primaryTrialHref); ?>" class="cnm-upg-btn-primary">
                    Start Your 7-Day Free Trial
                </a>
                <a href="<?php echo esc_url(home_url('/checkout?offer=full_cnm_pro')); ?>" class="cnm-upg-btn-secondary">
                    Unlock All 5 Programs &mdash; &#8377;14,999/yr
                </a>
            </div>
        </div>

        <!-- 2. Interactive Bottleneck Matcher -->
        <section class="cnm-upg-matcher" id="cnmUpgBottleneckMatcher" aria-labelledby="cnmPubMatcherHeading">
            <div style="margin-bottom: 12px;">
                <div class="cnm-upg-eyebrow">FIND YOUR HIGHEST-IMPACT UPGRADE</div>
                <h2 class="cnm-upg-sec-title" id="cnmPubMatcherHeading">Where Do You Want Your Biggest Jump Next?</h2>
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
                    $chkUrl = home_url('/checkout?offer=' . rawurlencode((string) ($bn['offer_code'] ?? 'full_cnm_pro')));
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
                            <a href="<?php echo esc_url($primaryTrialHref); ?>" class="cnm-upg-btn-primary" style="width: 100%; margin-bottom: 8px;">
                                Start 7-Day Free Trial
                            </a>
                            <a href="<?php echo esc_url($chkUrl); ?>" class="cnm-upg-btn-secondary" style="width: 100%;">
                                Upgrade Now &rarr;
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- 3. 7-Day Trial Roadmap -->
        <section class="cnm-upg-roadmap" aria-labelledby="cnmPubRoadmapHeading">
            <div style="margin-bottom: 12px;">
                <div class="cnm-upg-eyebrow">HOW YOUR 7-DAY FREE TRIAL WORKS</div>
                <h2 class="cnm-upg-sec-title" id="cnmPubRoadmapHeading">Prove the System in Your Own Study Routine Before Paying a Rupee</h2>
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

        <!-- 4. All-5R Pro Pass Bundle -->
        <div class="cnm-upg-bundle-card" data-cnm-plan-card="all-5r">
            <div style="flex: 1 1 380px; min-width: 0;">
                <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap; margin-bottom: 8px;">
                    <span class="cnm-upg-pill">Best Value</span>
                    <span class="cnm-upg-pill">Save 40%</span>
                    <span class="cnm-upg-daily-tag">~&#8377;41 / day &middot; Save &#8377;9,996</span>
                </div>
                <h2 style="margin: 0 0 6px; font-size: 21px; font-weight: 800;">CNM All-5R Pro Pass</h2>
                <p class="cnm-upg-sub" style="margin-bottom: 12px;">
                    Complete 1-year access to RECONNECT, REINFORCE, REFOCUS, REWIRE, and RISE — all tools, unlimited doubts, mock tests, and strategy planners.
                </p>
                <div class="cnm-upg-price">&#8377;14,999 <span class="cnm-upg-price-unit">/ Year</span></div>
            </div>
            <div style="display: flex; gap: 10px; flex-wrap: wrap;">
                <a href="<?php echo esc_url(home_url('/checkout?offer=full_cnm_pro')); ?>" class="cnm-upg-btn-primary">
                    Unlock All 5 Programs &rarr;
                </a>
                <a href="<?php echo esc_url($primaryTrialHref); ?>" class="cnm-upg-btn-secondary">
                    Start 7-Day Free Trial
                </a>
            </div>
        </div>

        <!-- 5. 5 Individual Program Cards -->
        <div class="cnm-upg-grid">
            <?php foreach ($programCards as $pm): ?>
                <article class="cnm-upg-card" data-cnm-plan-card="<?php echo esc_attr($pm['code']); ?>">
                    <div style="display: flex; justify-content: space-between; align-items: center; gap: 8px;">
                        <strong style="font-size: 16px;"><?php echo esc_html($pm['name']); ?></strong>
                        <span class="cnm-upg-pill">PRO</span>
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
                    <div style="margin-top: auto; padding-top: 8px;">
                        <a href="<?php echo esc_url(home_url('/checkout?offer=' . rawurlencode($pm['offer']))); ?>" class="cnm-upg-btn-primary" style="width: 100%;">
                            Upgrade to Pro &rarr;
                        </a>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

        <!-- 6. Parent Summary & FAQs -->
        <section class="cnm-upg-parent-card" aria-labelledby="cnmPubParentHeading">
            <div style="flex: 1 1 380px; min-width: 0;">
                <div class="cnm-upg-eyebrow">DISCUSSING WITH PARENTS?</div>
                <h2 class="cnm-upg-sec-title" id="cnmPubParentHeading">Share a Clear, Transparent Academic Summary With Your Parents</h2>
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

        <section class="cnm-upg-faq-sec" aria-labelledby="cnmPubFaqHeading">
            <div style="margin-bottom: 12px;">
                <div class="cnm-upg-eyebrow">COMMON QUESTIONS FROM STUDENTS &amp; PARENTS</div>
                <h2 class="cnm-upg-sec-title" id="cnmPubFaqHeading">Clear Answers Before You Decide</h2>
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
        </div>
    </main>

    <footer class="cnm-pub-legal-footer" role="contentinfo" aria-label="Legal and compliance links">
        <div class="cnm-pub-legal-footer-inner">
            <p class="cnm-pub-legal-meta">
                &copy; <?php echo esc_html(gmdate('Y')); ?> CNM Learning Solutions Private Limited &middot; 18% GST Included (SAC 999293) &middot; DPDP Act 2023 Compliant
            </p>
            <nav class="cnm-pub-legal-links" aria-label="Statutory policies">
                <a href="<?php echo esc_url(home_url('/terms')); ?>">Terms of Service</a>
                <a href="<?php echo esc_url(home_url('/privacy-policy')); ?>">Privacy Policy</a>
                <a href="<?php echo esc_url(home_url('/refund-policy')); ?>">Refund Policy</a>
                <a href="<?php echo esc_url(home_url('/contact-us')); ?>">Contact Us</a>
            </nav>
        </div>
    </footer>

    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n-dict.js', $pluginMainFile) . '?ver=' . rawurlencode($dictJsVer)); ?>" defer></script>
    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-i18n.js', $pluginMainFile) . '?ver=' . rawurlencode($i18nJsVer)); ?>" defer></script>
    <script src="<?php echo esc_url(plugins_url('assets/js/cnm-student-trial.js', $pluginMainFile) . '?ver=' . rawurlencode($trialJsVer)); ?>" defer></script>
</body>
</html>
