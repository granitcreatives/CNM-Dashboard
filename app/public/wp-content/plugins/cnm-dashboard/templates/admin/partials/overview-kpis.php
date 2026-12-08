<?php
/**
 * Admin Overview Partial: Core 3 System Pods + Operational KPIs Strip (Revenue, Expiring, At-Risk, Doubt SLA, WoW)
 */

if (!defined('ABSPATH')) {
    exit;
}

$opsKpis = is_array($operationalKpis ?? null) ? $operationalKpis : [];
$revTodayInr = (float) ($opsKpis['revenue_today_inr'] ?? 0);
$revMtdInr = (float) ($opsKpis['revenue_mtd_inr'] ?? 0);
$expiring7d = (int) ($opsKpis['expiring_7d_count'] ?? 0);
$expiring30d = (int) ($opsKpis['expiring_30d_count'] ?? 0);
$atRisk7d = (int) ($opsKpis['at_risk_7d_count'] ?? 0);
$medianDoubtLabel = (string) ($opsKpis['median_doubt_response_label'] ?? '—');
$doubtSampleSize = (int) ($opsKpis['doubt_response_sample_size'] ?? 0);
$wow = is_array($opsKpis['wow'] ?? null) ? $opsKpis['wow'] : [];

$revWowLabel = (string) ($wow['revenue']['label'] ?? '0 vs 0 prior');
$ordersWowLabel = (string) ($wow['paid_orders']['label'] ?? '0 vs 0 prior');
$focusWowLabel = (string) ($wow['focus_blocks']['label'] ?? '0 vs 0 prior');
$doubtsWowLabel = (string) ($wow['doubts']['label'] ?? '0 vs 0 prior');
$studentsWowLabel = (string) ($wow['new_students']['label'] ?? '0 vs 0 prior');

$quickSegBase = array_filter(['show_fixtures' => $showFixtures ? '1' : null]);
?>
<!-- Operational KPIs Strip: Revenue Today & MTD, Expiring Plans, At-Risk 7d+, Median Doubt 1st Response, WoW Velocity -->
<section class="cnm-ops-kpi-strip" aria-label="Operational KPIs and Week-over-Week Velocity">
    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">OPS // REVENUE TODAY &amp; MTD</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo esc_html($revWowLabel); ?></span>
        </span>
        <div class="cnm-adm-ov-kpi-val is-gold cnm-adm-tabular">
            &#8377;<?php echo esc_html(number_format_i18n($revTodayInr, 0)); ?>
            <span class="cnm-adm-ov-kpi-sub">Today</span>
        </div>
        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
            MTD: &#8377;<?php echo esc_html(number_format_i18n($revMtdInr, 0)); ?> &middot; Orders: <?php echo esc_html($ordersWowLabel); ?>
        </div>
    </div>

    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">OPS // EXPIRING PLANS</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo (int) $expiring30d; ?> in 30d</span>
        </span>
        <div class="cnm-adm-ov-kpi-val cnm-adm-tabular <?php echo $expiring7d > 0 ? 'is-gold' : 'is-emerald'; ?>">
            <?php echo (int) $expiring7d; ?>
            <span class="cnm-adm-ov-kpi-sub">Expiring &le; 7d</span>
        </div>
        <div class="cnm-ops-kpi-links">
            <a href="<?php echo esc_url(add_query_arg(array_merge($quickSegBase, ['segment' => 'expiring_7d']), home_url('/admin'))); ?>" class="cnm-ops-kpi-link">Triage 7d (<?php echo (int) $expiring7d; ?>) &rarr;</a>
            <a href="<?php echo esc_url(add_query_arg(array_merge($quickSegBase, ['segment' => 'expiring_30d']), home_url('/admin'))); ?>" class="cnm-ops-kpi-link">View 30d (<?php echo (int) $expiring30d; ?>) &rarr;</a>
        </div>
    </div>

    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">OPS // AT-RISK (7D+ NO STUDY)</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular">Inactive</span>
        </span>
        <div class="cnm-adm-ov-kpi-val cnm-adm-tabular <?php echo $atRisk7d > 0 ? 'is-gold' : 'is-emerald'; ?>">
            <?php echo (int) $atRisk7d; ?>
            <span class="cnm-adm-ov-kpi-sub">Entitled Scholars</span>
        </div>
        <div class="cnm-ops-kpi-links">
            <a href="<?php echo esc_url(add_query_arg(array_merge($quickSegBase, ['segment' => 'at_risk_7d']), home_url('/admin'))); ?>" class="cnm-ops-kpi-link">Follow-Up Triage &rarr;</a>
        </div>
    </div>

    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">OPS // MEDIAN DOUBT RESPONSE</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo esc_html($doubtsWowLabel); ?></span>
        </span>
        <div class="cnm-adm-ov-kpi-val is-emerald cnm-adm-tabular">
            <?php echo esc_html($medianDoubtLabel); ?>
            <span class="cnm-adm-ov-kpi-sub">1st Response</span>
        </div>
        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
            <?php echo $doubtSampleSize > 0 ? ((int) $doubtSampleSize . ' responded doubts') : 'No doubt responses logged yet'; ?>
            &middot; Focus: <?php echo esc_html($focusWowLabel); ?> &middot; Reg: <?php echo esc_html($studentsWowLabel); ?>
        </div>
    </div>
</section>

<!-- 3 Precision Instrumentation Pods -->
<div class="cnm-lab-pod-grid">
    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">SYS // COHORT MATRIX</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo (int) $cohortActivePct; ?>% Active</span>
        </span>
        <div class="cnm-adm-ov-kpi-val is-gold cnm-adm-tabular">
            <?php echo (int) $realStudents; ?>
            <span class="cnm-adm-ov-kpi-sub"><?php echo $realStudents === 1 ? 'Real Scholar' : 'Real Scholars'; ?></span>
        </div>
        <div class="cnm-kpi-sparkbar" aria-hidden="true">
            <span class="cnm-kpi-spark-seg is-emerald" style="width: <?php echo (int) $cohortActivePct; ?>%;"></span>
            <?php if ($cohortDisabledPct > 0): ?>
                <span class="cnm-kpi-spark-seg is-rose" style="width: <?php echo (int) $cohortDisabledPct; ?>%;"></span>
            <?php endif; ?>
        </div>
        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
            NEET <?php echo (int) $neetScholars; ?> &middot; JEE <?php echo (int) $jeeScholars; ?> &middot; <?php echo (int) $fixtureStudents; ?> Vaulted
        </div>
    </div>

    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">SYS // COGNITIVE EXEC</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo esc_html(number_format_i18n($focusHoursTotal, 1)); ?>h Deep</span>
        </span>
        <div class="cnm-adm-ov-kpi-val is-emerald cnm-adm-tabular">
            <?php echo esc_html(number_format_i18n($focusBlocksTotal)); ?>
            <span class="cnm-adm-ov-kpi-sub">Focus Blocks</span>
        </div>
        <div class="cnm-kpi-sparkbar" aria-hidden="true">
            <span class="cnm-kpi-spark-seg is-sky" style="width: <?php echo (int) $progSegPcts['reconnect']; ?>%;" title="RECONNECT"></span>
            <span class="cnm-kpi-spark-seg is-indigo" style="width: <?php echo (int) $progSegPcts['reinforce']; ?>%;" title="REINFORCE"></span>
            <span class="cnm-kpi-spark-seg is-amber" style="width: <?php echo (int) $progSegPcts['refocus']; ?>%;" title="REFOCUS"></span>
            <span class="cnm-kpi-spark-seg is-emerald" style="width: <?php echo (int) $progSegPcts['rewire']; ?>%;" title="REWIRE"></span>
            <span class="cnm-kpi-spark-seg is-rose" style="width: <?php echo (int) $progSegPcts['rise']; ?>%;" title="RISE"></span>
        </div>
        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
            <?php echo esc_html(number_format_i18n($plannerStatesTotal)); ?> Plans &middot; <?php echo esc_html(number_format_i18n($winsVaultedTotal)); ?> Wins &middot; <?php echo esc_html(number_format_i18n($xpAwardedTotal)); ?> XP
        </div>
    </div>

    <div class="cnm-adm-ov-kpi-card">
        <span class="cnm-adm-ov-kpi-eyebrow">
            <span class="cnm-lab-coord">SYS // EXAM &amp; TRIAGE</span>
            <span class="cnm-kpi-eyebrow-pill cnm-adm-tabular"><?php echo esc_html(number_format_i18n($checkpointAvgAccuracy, 1)); ?>% Acc</span>
        </span>
        <div class="cnm-adm-ov-kpi-val cnm-adm-tabular <?php echo $openDoubts > 0 ? 'is-gold' : 'is-emerald'; ?>">
            <?php echo esc_html(number_format_i18n($verifiedTestsTotal)); ?>
            <span class="cnm-adm-ov-kpi-sub">Verified Scores</span>
        </div>
        <div class="cnm-kpi-sparkbar" aria-hidden="true">
            <?php if ($openDoubtsPct > 0): ?>
                <span class="cnm-kpi-spark-seg is-amber" style="width: <?php echo (int) $openDoubtsPct; ?>%;"></span>
            <?php endif; ?>
            <span class="cnm-kpi-spark-seg is-emerald" style="width: <?php echo (int) max(6, $resolvedDoubtsPct); ?>%;"></span>
        </div>
        <div class="cnm-adm-ov-kpi-sub cnm-adm-tabular">
            <?php echo (int) $checkpointRunsTotal; ?> Drills &middot; <?php echo (int) $mockAutopsiesTotal; ?> Autopsies &middot; <?php echo (int) $openDoubts; ?> Open Doubts
        </div>
    </div>
</div>
