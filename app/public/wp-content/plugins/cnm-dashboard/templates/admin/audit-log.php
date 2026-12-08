<?php
/**
 * Admin OS Console: Immutable Governance Audit Trail (`/admin/audit`)
 *
 * Displays searchable, append-only admin/staff mutation logs across impersonation,
 * entitlements, commerce refunds, doubts, curriculum authoring, CRM imports,
 * role changes, broadcasts, and queue operations, plus formula-safe CSV export.
 *
 * @var array<string, mixed> $filters
 * @var array<string, mixed> $auditData
 * @var array<string, mixed> $facets
 * @var string               $auditRestUrl
 * @var string               $auditExportUrl
 * @var string               $restNonce
 */

if (!defined('ABSPATH')) {
    exit;
}

$activeTab = 'audit';
include __DIR__ . '/nav-header.php';

cnm_enqueue_print_style('css/admin-governance.css', 'cnm-admin-governance');

$filters    = is_array($filters ?? null) ? $filters : [];
$auditData  = is_array($auditData ?? null) ? $auditData : ['items' => [], 'total' => 0, 'limit' => 30, 'offset' => 0];
$facets     = is_array($facets ?? null) ? $facets : ['categories' => [], 'actions' => []];
$items      = is_array($auditData['items'] ?? null) ? $auditData['items'] : [];
$total      = (int) ($auditData['total'] ?? count($items));
$restUrl    = !empty($auditRestUrl) ? (string) $auditRestUrl : rest_url('cnm-dashboard/v1/ops/audit');
$exportUrl  = !empty($auditExportUrl) ? (string) $auditExportUrl : rest_url('cnm-dashboard/v1/ops/audit/export');
$nonce      = !empty($restNonce) ? (string) $restNonce : wp_create_nonce('wp_rest');
?>

<main class="cnm-gov-page"
      id="cnmAuditRoot"
      data-rest-url="<?php echo esc_attr($restUrl); ?>"
      data-export-url="<?php echo esc_attr($exportUrl); ?>"
      data-rest-nonce="<?php echo esc_attr($nonce); ?>"
      data-initial-total="<?php echo (int) $total; ?>">

    <div class="cnm-gov-head">
        <div>
            <h1 class="cnm-gov-title">Governance Audit Trail</h1>
            <p class="cnm-gov-sub">
                Immutable append-only ledger of all administrative &amp; staff mutations across impersonation, RBAC, commerce, curriculum, doubts, and queues.
            </p>
        </div>
        <div class="cnm-gov-actions">
            <button type="button" id="cnmAuditExportCsvBtn" class="cnm-gov-btn cnm-gov-btn--primary">
                Export CSV (Formula-Safe)
            </button>
        </div>
    </div>

    <section class="cnm-gov-kpi-grid" aria-label="Audit Trail Summary">
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Matching Audit Events</div>
            <div class="cnm-gov-kpi-val" id="cnmAuditTotalCount"><?php echo (int) $total; ?></div>
            <div class="cnm-gov-kpi-sub">Append-only immutable log</div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Active Categories</div>
            <div class="cnm-gov-kpi-val"><?php echo count((array) ($facets['categories'] ?? [])); ?></div>
            <div class="cnm-gov-kpi-sub">Domains captured</div>
        </div>
        <div class="cnm-gov-kpi-card">
            <div class="cnm-gov-kpi-label">Distinct Verbs</div>
            <div class="cnm-gov-kpi-val"><?php echo count((array) ($facets['actions'] ?? [])); ?></div>
            <div class="cnm-gov-kpi-sub">Tracked mutation actions</div>
        </div>
    </section>

    <section class="cnm-gov-card" aria-label="Filter and Search Audit Events">
        <form id="cnmAuditFilterForm" class="cnm-gov-filter-form" method="get" action="<?php echo esc_url(home_url('/admin/audit')); ?>">
            <div class="cnm-gov-field">
                <label for="cnmAuditSearch" class="cnm-gov-label">Search</label>
                <input type="text"
                       id="cnmAuditSearch"
                       name="q"
                       class="cnm-gov-input"
                       value="<?php echo esc_attr((string) ($filters['q'] ?? '')); ?>"
                       placeholder="Action, summary, actor ID, target ID...">
            </div>

            <div class="cnm-gov-field">
                <label for="cnmAuditCategory" class="cnm-gov-label">Category</label>
                <select id="cnmAuditCategory" name="category" class="cnm-gov-select">
                    <option value="">All Categories</option>
                    <?php foreach ((array) ($facets['categories'] ?? []) as $cat): ?>
                        <option value="<?php echo esc_attr((string) $cat); ?>" <?php selected((string) ($filters['category'] ?? ''), (string) $cat); ?>>
                            <?php echo esc_html((string) $cat); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cnm-gov-field">
                <label for="cnmAuditAction" class="cnm-gov-label">Action</label>
                <select id="cnmAuditAction" name="action" class="cnm-gov-select">
                    <option value="">All Actions</option>
                    <?php foreach ((array) ($facets['actions'] ?? []) as $act): ?>
                        <option value="<?php echo esc_attr((string) $act); ?>" <?php selected((string) ($filters['action'] ?? ''), (string) $act); ?>>
                            <?php echo esc_html((string) $act); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="cnm-gov-field">
                <label for="cnmAuditDateFrom" class="cnm-gov-label">From (UTC)</label>
                <input type="date"
                       id="cnmAuditDateFrom"
                       name="date_from"
                       class="cnm-gov-input"
                       value="<?php echo esc_attr((string) ($filters['date_from'] ?? '')); ?>">
            </div>

            <div class="cnm-gov-field">
                <label for="cnmAuditDateTo" class="cnm-gov-label">To (UTC)</label>
                <input type="date"
                       id="cnmAuditDateTo"
                       name="date_to"
                       class="cnm-gov-input"
                       value="<?php echo esc_attr((string) ($filters['date_to'] ?? '')); ?>">
            </div>

            <div class="cnm-gov-field">
                <button type="submit" class="cnm-gov-btn cnm-gov-btn--primary">Apply Filters</button>
            </div>
        </form>

        <div class="cnm-gov-table-wrap">
            <table class="cnm-gov-table">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">UTC Timestamp</th>
                        <th scope="col">Actor</th>
                        <th scope="col">Category</th>
                        <th scope="col">Action</th>
                        <th scope="col">Summary &amp; Target</th>
                        <th scope="col">Details</th>
                    </tr>
                </thead>
                <tbody id="cnmAuditTableBody">
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="7" class="cnm-gov-empty">No audit events recorded yet.</td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($items as $row): ?>
                            <?php
                            $rowJson = wp_json_encode(
                                [
                                    'audit_id'    => (int) ($row['audit_id'] ?? 0),
                                    'created_at'  => (string) ($row['created_at'] ?? ''),
                                    'actor_id'    => (int) ($row['actor_id'] ?? 0),
                                    'actor_name'  => (string) ($row['actor_name'] ?? ''),
                                    'actor_role'  => (string) ($row['actor_role'] ?? ''),
                                    'action'      => (string) ($row['action'] ?? ''),
                                    'target_type' => (string) ($row['target_type'] ?? ''),
                                    'target_id'   => (int) ($row['target_id'] ?? 0),
                                    'details'     => is_array($row['details'] ?? null) ? $row['details'] : [],
                                ],
                                JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                            ) ?: '{}';
                            $actorLabel = trim((string) ($row['actor_name'] ?? '')) !== ''
                                ? ($row['actor_name'] . ' (#' . (int) ($row['actor_id'] ?? 0) . ' · ' . (string) ($row['actor_role'] ?? 'system') . ')')
                                : ('#' . (int) ($row['actor_id'] ?? 0) . ' · ' . (string) ($row['actor_role'] ?? 'system'));
                            $targetSuffix = !empty($row['target_type'])
                                ? ' [' . (string) $row['target_type'] . ' #' . (int) ($row['target_id'] ?? 0) . ']'
                                : '';
                            ?>
                            <tr>
                                <td class="cnm-gov-mono">#<?php echo (int) ($row['audit_id'] ?? 0); ?></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($row['created_at'] ?? '')); ?></td>
                                <td><?php echo esc_html($actorLabel); ?></td>
                                <td><span class="cnm-gov-pill cnm-gov-pill--info"><?php echo esc_html((string) ($row['category'] ?? 'general')); ?></span></td>
                                <td class="cnm-gov-mono"><?php echo esc_html((string) ($row['action'] ?? '')); ?></td>
                                <td><?php echo esc_html((string) ($row['summary'] ?? '') . $targetSuffix); ?></td>
                                <td>
                                    <button type="button"
                                            class="cnm-gov-btn cnm-gov-btn--sm cnm-audit-inspect-btn"
                                            data-audit-row="<?php echo esc_attr($rowJson); ?>">
                                        Inspect
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="cnm-gov-pagination">
            <span id="cnmAuditPageInfo">
                Showing <?php echo $total === 0 ? 0 : 1; ?>–<?php echo min($total, count($items)); ?> of <?php echo (int) $total; ?>
            </span>
            <div class="cnm-gov-actions">
                <button type="button" id="cnmAuditPrevBtn" class="cnm-gov-btn cnm-gov-btn--sm" disabled>Previous</button>
                <button type="button" id="cnmAuditNextBtn" class="cnm-gov-btn cnm-gov-btn--sm" <?php echo count($items) >= $total ? 'disabled' : ''; ?>>Next</button>
            </div>
        </div>
    </section>
</main>

<div id="cnmAuditDetailModal" class="cnm-gov-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnmAuditDetailTitle" hidden>
    <div class="cnm-gov-modal">
        <div class="cnm-gov-card-head">
            <div>
                <h2 id="cnmAuditDetailTitle" class="cnm-gov-card-title">Audit Event Details</h2>
                <p id="cnmAuditDetailMeta" class="cnm-gov-card-sub"></p>
            </div>
            <button type="button" id="cnmAuditDetailClose" class="cnm-gov-btn cnm-gov-btn--sm">Close</button>
        </div>
        <pre id="cnmAuditDetailJson" class="cnm-gov-pre"></pre>
    </div>
</div>

<?php cnm_enqueue_print_script('js/admin-audit.js', 'cnm-admin-audit'); ?>
