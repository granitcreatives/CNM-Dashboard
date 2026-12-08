<?php
/**
 * Partial: Production Launch Preflight Filter Toolbar, 8 Domain Check Cards & Operations Snippets.
 *
 * @var int    $totalChecks
 * @var int    $passedChecks
 * @var int    $failedCritical
 * @var string $checkedAt
 * @var array  $groupCatalog
 * @var array  $checksByGroup
 * @var string $missingConfigSnippet
 * @var string $cliStrictSnippet
 * @var string $crontabSnippet
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- Filter & Live Status Toolbar -->
<div class="cnm-pf-toolbar">
    <div class="cnm-pf-filter-group" role="group" aria-label="Filter preflight checks">
        <button type="button" class="cnm-pf-filter-btn" data-pf-filter="all" aria-pressed="true">All Checks (<span id="cnmPfCountAll"><?php echo (int) $totalChecks; ?></span>)</button>
        <button type="button" class="cnm-pf-filter-btn" data-pf-filter="failed" aria-pressed="false">Failing Only (<span id="cnmPfCountFailed"><?php echo (int) ($totalChecks - $passedChecks); ?></span>)</button>
        <button type="button" class="cnm-pf-filter-btn" data-pf-filter="critical" aria-pressed="false">Critical Failures (<span id="cnmPfCountCrit"><?php echo (int) $failedCritical; ?></span>)</button>
        <button type="button" class="cnm-pf-filter-btn" data-pf-filter="passed" aria-pressed="false">Passing (<span id="cnmPfCountPass"><?php echo (int) $passedChecks; ?></span>)</button>
    </div>
    <div class="cnm-pf-live-meta" id="cnmPfLastChecked" aria-live="polite">
        Last checked: <?php echo esc_html($checkedAt); ?>
    </div>
</div>

<!-- 8 Grouped Readiness Cards -->
<section class="cnm-pf-groups-grid" id="cnmPfGroupsGrid" aria-label="Readiness Check Groups">
    <?php foreach ($groupCatalog as $gKey => $gMeta): ?>
        <?php
        $items = $checksByGroup[$gKey] ?? [];
        $gTotal = count($items);
        $gPassed = 0;
        $gCritFail = 0;
        foreach ($items as $it) {
            if (!empty($it['passed'])) {
                $gPassed++;
            } elseif (($it['severity'] ?? '') === 'critical') {
                $gCritFail++;
            }
        }
        $gTone = ($gTotal > 0 && $gPassed === $gTotal) ? 'green' : ($gCritFail > 0 ? 'red' : 'amber');
        ?>
        <article class="cnm-pf-group-card cnm-pf-group-card--<?php echo esc_attr($gTone); ?>" data-pf-group="<?php echo esc_attr($gKey); ?>">
            <div class="cnm-pf-group-head">
                <div>
                    <h2 class="cnm-pf-group-title"><?php echo esc_html($gMeta['title']); ?></h2>
                    <p class="cnm-pf-group-sub"><?php echo esc_html($gMeta['subtitle']); ?></p>
                </div>
                <span class="cnm-pf-pill cnm-pf-pill--<?php echo esc_attr($gTone); ?>">
                    <?php echo (int) $gPassed; ?>/<?php echo (int) $gTotal; ?> PASS
                </span>
            </div>
            <ul class="cnm-pf-check-list">
                <?php foreach ($items as $chk): ?>
                    <?php
                    $cPassed = !empty($chk['passed']);
                    $cSev = (string) ($chk['severity'] ?? 'warning');
                    $cStatus = (string) ($chk['status'] ?? ($cPassed ? 'ok' : 'fail'));
                    $cTone = $cPassed ? 'green' : ($cSev === 'critical' ? 'red' : 'amber');
                    ?>
                    <li class="cnm-pf-check-row"
                        data-pf-passed="<?php echo $cPassed ? '1' : '0'; ?>"
                        data-pf-severity="<?php echo esc_attr($cSev); ?>">
                        <div class="cnm-pf-check-top">
                            <span class="cnm-pf-check-name"><?php echo esc_html((string) ($chk['label'] ?? $chk['id'] ?? '')); ?></span>
                            <span class="cnm-pf-check-badges">
                                <span class="cnm-pf-pill cnm-pf-pill--<?php echo esc_attr($cTone); ?>">
                                    <?php echo esc_html(strtoupper($cStatus)); ?>
                                </span>
                            </span>
                        </div>
                        <p class="cnm-pf-check-detail"><?php echo esc_html((string) ($chk['detail'] ?? '')); ?></p>
                        <?php if (!$cPassed && !empty($chk['action'])): ?>
                            <p class="cnm-pf-check-action">
                                <strong>Remediation:</strong> <?php echo esc_html((string) $chk['action']); ?>
                            </p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </article>
    <?php endforeach; ?>
</section>

<!-- Actionable Launch Snippets (Placeholders Only, Zero DB Secrets) -->
<section class="cnm-pf-ops-grid" aria-label="Production Configuration and Operations Snippets">
    <article class="cnm-pf-snippet-card">
        <div class="cnm-pf-snippet-head">
            <h2 class="cnm-pf-snippet-title">Missing <code>wp-config.php</code> Constants</h2>
            <button type="button" id="cnmCopyWpConfigBtn" class="cnm-pf-btn cnm-pf-btn--primary">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>
                <span>Copy Missing <code>wp-config.php</code> Constants Snippet</span>
            </button>
        </div>
        <p class="cnm-pf-snippet-desc">
            Dynamically lists <strong>only</strong> constants currently missing or unconfigured using safe placeholder syntax. Never stores or outputs real secrets.
        </p>
        <pre class="cnm-pf-pre" id="cnmMissingWpConfigPre" tabindex="0"><?php echo esc_html($missingConfigSnippet); ?></pre>
    </article>

    <article class="cnm-pf-snippet-card">
        <div class="cnm-pf-snippet-head">
            <h2 class="cnm-pf-snippet-title">WP-CLI Strict Preflight &amp; Linux Crontab</h2>
            <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                <button type="button" id="cnmCopyCliStrictBtn" class="cnm-pf-btn">
                    <span>Copy <code>wp cnm preflight --strict</code></span>
                </button>
                <button type="button" id="cnmCopyCrontabBtn" class="cnm-pf-btn">
                    <span>Copy Crontab</span>
                </button>
            </div>
        </div>
        <p class="cnm-pf-snippet-desc">
            Use <code>wp cnm preflight --strict</code> in deployment pipelines to fail closed when any required check is unready, and run the transactional outbox worker via OS cron.
        </p>
        <pre class="cnm-pf-pre" id="cnmCliStrictPre" tabindex="0"><?php echo esc_html($cliStrictSnippet); ?></pre>
        <pre class="cnm-pf-pre" id="cnmCrontabPre" tabindex="0"><?php echo esc_html($crontabSnippet); ?></pre>
    </article>
</section>
