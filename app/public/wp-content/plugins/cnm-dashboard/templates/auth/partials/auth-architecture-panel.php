<?php
/**
 * Auth Partial: CNM 5-Program Architecture Panel (Login / Register)
 *
 * @var string $cnmAuthLang
 * @var string $panelMode 'login' | 'register'
 * @var bool   $isTrialIntent
 */
if (!defined('ABSPATH')) {
    exit;
}

$authPanelLang = isset($cnmAuthLang) ? (string) $cnmAuthLang : 'en';
$authPanelMode = isset($panelMode) ? (string) $panelMode : 'login';
$authShowTrial = !empty($isTrialIntent);
?>
<section class="cnm-auth-arch-panel" id="cnmAuthArchitecturePanel" aria-label="<?php echo esc_attr(cnm_t('CNM 5-Program Study System', $authPanelLang)); ?>">
    <div>
        <?php if ($authShowTrial): ?>
            <div class="cnm-auth-trial-badge">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                <span><?php echo esc_html(cnm_t('7-Day Free Trial Ready After Setup · ₹0 Today', $authPanelLang)); ?></span>
            </div>
        <?php endif; ?>
        <span class="cnm-auth-eyebrow"><?php echo esc_html(cnm_t('CNM Student Portal · 5-Program Study System', $authPanelLang)); ?></span>
        <?php if ($authPanelMode === 'register'): ?>
            <h2 class="cnm-auth-arch-title"><?php echo esc_html(cnm_t('Build daily study momentum without burnout.', $authPanelLang)); ?></h2>
            <p class="cnm-auth-arch-sub"><?php echo esc_html(cnm_t('Create your student account to access focus blocks, concept drills, private study resets, and timed mock rehearsals.', $authPanelLang)); ?></p>
        <?php else: ?>
            <h2 class="cnm-auth-arch-title"><?php echo esc_html(cnm_t('Focused JEE & NEET prep without burnout.', $authPanelLang)); ?></h2>
            <p class="cnm-auth-arch-sub"><?php echo esc_html(cnm_t('One calm study workspace built for clear concepts, steady daily practice, private reflections, and timed exam readiness.', $authPanelLang)); ?></p>
        <?php endif; ?>
    </div>

    <div class="cnm-auth-programs">
        <div class="cnm-auth-program-row">
            <span class="cnm-auth-program-badge">RECONNECT</span>
            <div class="cnm-auth-program-desc"><?php echo esc_html(cnm_t('Master core syllabus concepts through animated video lectures, theory notes, and checkpoint understanding checks.', $authPanelLang)); ?></div>
        </div>
        <div class="cnm-auth-program-row">
            <span class="cnm-auth-program-badge">REINFORCE</span>
            <div class="cnm-auth-program-desc"><?php echo esc_html($authPanelMode === 'register'
                ? cnm_t('Turn weak concepts into reliable marks via spaced retrieval and speed-accuracy drills.', $authPanelLang)
                : cnm_t('Lock core concepts through spaced retrieval and high-yield PYQ checkpoints.', $authPanelLang)); ?></div>
        </div>
        <div class="cnm-auth-program-row">
            <span class="cnm-auth-program-badge">REFOCUS</span>
            <div class="cnm-auth-program-desc"><?php echo esc_html($authPanelMode === 'register'
                ? cnm_t('Run calm 25/50m focus blocks, daily missions, and weekly study reviews.', $authPanelLang)
                : cnm_t('Run distraction-free focus sprints, daily missions, and calm weekly plans.', $authPanelLang)); ?></div>
        </div>
        <div class="cnm-auth-program-row">
            <span class="cnm-auth-program-badge">REWIRE</span>
            <div class="cnm-auth-program-desc"><?php echo esc_html($authPanelMode === 'register'
                ? cnm_t('Private mindset reset studio and study habit tracker strictly for your eyes only.', $authPanelLang)
                : cnm_t('Private self-reflection tools to manage exam stress, procrastination, and low-energy days.', $authPanelLang)); ?></div>
        </div>
        <div class="cnm-auth-program-row">
            <span class="cnm-auth-program-badge">RISE</span>
            <div class="cnm-auth-program-desc"><?php echo esc_html($authPanelMode === 'register'
                ? cnm_t('Timed mock exam rehearsals, score trends, and exam-day pacing plans.', $authPanelLang)
                : cnm_t('Practice timed mock tests, review mistakes, and build calm exam-day pacing.', $authPanelLang)); ?></div>
        </div>
    </div>

    <div class="cnm-auth-arch-foot">
        <?php if ($authPanelMode === 'register'): ?>
            <span><?php echo esc_html(cnm_t('JEE & NEET Ready', $authPanelLang)); ?></span>
            <span>·</span>
            <span><?php echo esc_html(cnm_t('Recorded Study Progress', $authPanelLang)); ?></span>
            <span>·</span>
            <span><?php echo esc_html(cnm_t('Private Reflections', $authPanelLang)); ?></span>
        <?php else: ?>
            <span><?php echo esc_html(cnm_t('Private Student Reflections', $authPanelLang)); ?></span>
            <span>·</span>
            <span><?php echo esc_html(cnm_t('Recorded Mock Progress', $authPanelLang)); ?></span>
            <span>·</span>
            <span><?php echo esc_html(cnm_t('Zero Distraction Feed', $authPanelLang)); ?></span>
        <?php endif; ?>
    </div>
    <div class="cnm-mt-3">
        <a href="<?php echo esc_url(home_url('/plans')); ?>" class="cnm-auth-trial-explore-link cnm-u-iflex cnm-u-items-center cnm-u-minh-44 cnm-pad-btn-sm cnm-radius-md cnm-fs-md cnm-u-font-bold cnm-no-underline">
            <?php echo esc_html(cnm_t('Explore 7-Day Free Trial & Pro Plans', $authPanelLang)); ?> &rarr;
        </a>
    </div>
</section>
