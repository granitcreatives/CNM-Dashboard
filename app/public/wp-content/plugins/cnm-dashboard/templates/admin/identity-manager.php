<?php
/**
 * Admin CRM Identity Integration & Workbook Import Manager
 *
 * Route: /admin/identities
 * Provides Unified ID lookup, parent-student relationship mapping,
 * workbook import preview with ambiguous conflict resolution, and idempotent commit.
 *
 * @var string $title
 * @var WP_User $current_user
 * @var string $rest_nonce
 */

$restNonce = $rest_nonce ?? wp_create_nonce('wp_rest');
$overviewStats = is_array($overviewStats ?? null) ? $overviewStats : [];
$staffMentors = is_array($staffMentors ?? null) ? $staffMentors : [];
$ovIdentitiesTotal = (int) ($overviewStats['identities_total'] ?? 0);
$ovStudents = (int) ($overviewStats['identities_students'] ?? 0);
$ovParents = (int) ($overviewStats['identities_parents'] ?? 0);
$ovLeads = (int) ($overviewStats['identities_leads'] ?? 0);
$ovBatchesTotal = (int) ($overviewStats['batches_total'] ?? 0);
$ovBatchesCommitted = (int) ($overviewStats['batches_committed'] ?? 0);
$ovBatchesPreview = (int) ($overviewStats['batches_preview'] ?? 0);
$ovQueuePending = (int) ($overviewStats['queue_pending_count'] ?? 0);
$ovQueueUnassigned = (int) ($overviewStats['queue_unassigned_count'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'CRM Identity Integration - CNM Staff'); ?></title>
    <style>
        :root {
            --bg-dark: #070E1B;
            --bg-card: #111A2B;
            --bg-card-alt: #0B1322;
            --border: #23354E;
            --gold: #F2B84B;
            --text-light: #F4F7FC;
            --text-muted: #94A3B8;
            --success: #34D399;
            --warning: #FBBF24;
            --info: #38BDF8;
            --danger: #F87171;
            --purple: #C084FC;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-dark);
            color: var(--text-light);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
        }
        .cnm-identities-shell {
            max-width: 1320px;
            margin: 0 auto;
            padding: 26px 24px 56px;
        }
        .tabular { font-variant-numeric: tabular-nums; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
            gap: 16px;
        }
        .header-eyebrow {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 12.5px;
            margin-bottom: 6px;
            flex-wrap: wrap;
        }
        .header-eyebrow a { color: #94A3B8; text-decoration: none; }
        .header-eyebrow a:hover { color: #F4F7FC; }
        .header-title { font-size: 25px; font-weight: 800; color: #fff; margin: 0 0 4px 0; letter-spacing: -0.01em; }
        .header-sub { font-size: 13.5px; color: var(--text-muted); }
        .header-actions { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }

        /* 4-Card Executive KPI Strip */
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 20px;
        }
        .kpi-card {
            background: linear-gradient(145deg, #111A2B 0%, #0B1322 100%);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 15px 16px;
            display: flex;
            flex-direction: column;
            gap: 6px;
            cursor: pointer;
            text-align: left;
            color: inherit;
            font-family: inherit;
            transition: border-color 0.16s ease, transform 0.16s ease;
        }
        .kpi-card:hover { border-color: rgba(242, 184, 75, 0.5); transform: translateY(-1px); }
        .kpi-eyebrow { font-size: 10.5px; font-weight: 800; letter-spacing: 0.08em; text-transform: uppercase; color: #9FB0C7; }
        .kpi-val { font-size: 24px; font-weight: 800; color: #F4F7FC; line-height: 1.15; font-variant-numeric: tabular-nums; }
        .kpi-val.is-gold { color: #F2B84B; }
        .kpi-val.is-emerald { color: #34D399; }
        .kpi-val.is-amber { color: #FBBF24; }
        .kpi-sub { font-size: 12px; color: var(--text-muted); font-variant-numeric: tabular-nums; }

        .nav-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 12px;
            flex-wrap: wrap;
        }
        .tab-btn {
            background: rgba(255, 255, 255, 0.04);
            color: var(--text-muted);
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 7px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.16s ease;
        }
        .tab-btn:hover { color: #fff; background: rgba(255, 255, 255, 0.09); }
        .tab-btn.active {
            background: rgba(242, 184, 75, 0.14);
            color: var(--gold);
            border-color: var(--gold);
            font-weight: 700;
        }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 18px 20px;
            margin-bottom: 18px;
        }
        .card-title {
            font-size: 15.5px;
            font-weight: 700;
            margin-bottom: 14px;
            color: #F4F7FC;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn {
            background: rgba(255, 255, 255, 0.05);
            color: #CBD5E1;
            border: 1px solid rgba(255, 255, 255, 0.12);
            padding: 8px 14px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            transition: all 0.16s ease;
            white-space: nowrap;
        }
        .btn:hover { background: rgba(255, 255, 255, 0.11); color: #fff; border-color: rgba(255, 255, 255, 0.24); }
        .btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .btn-gold { background: var(--gold); color: #070E1B; border: none; font-weight: 700; }
        .btn-gold:hover { background: #F5C76B; color: #070E1B; }
        .btn-gold-outline,
        .btn.btn-gold.btn-gold-outline {
            background: rgba(242, 184, 75, 0.12);
            color: #F2B84B;
            border: 1px solid rgba(242, 184, 75, 0.38);
            font-weight: 700;
        }
        .btn-gold-outline:hover,
        .btn.btn-gold.btn-gold-outline:hover { background: rgba(242, 184, 75, 0.22); border-color: #F2B84B; color: #FEF3C7; }
        .btn-ghost {
            background: rgba(255, 255, 255, 0.04);
            color: #CBD5E1;
            border: 1px solid rgba(255, 255, 255, 0.10);
        }
        .btn-ghost:hover { background: rgba(255, 255, 255, 0.09); border-color: rgba(255, 255, 255, 0.22); color: #fff; }
        .btn-outline { background: transparent; color: #CBD5E1; border: 1px solid rgba(255, 255, 255, 0.16); }
        .btn-danger { background: var(--danger); color: #070E1B; border: none; font-weight: 700; }
        .btn-success { background: var(--success); color: #070E1B; border: none; font-weight: 700; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }

        .form-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 14px;
            align-items: flex-end;
        }
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1;
            min-width: 190px;
        }
        .form-label { font-size: 11px; color: var(--text-muted); font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; }
        .input-text, .select-input {
            background: var(--bg-dark);
            border: 1px solid var(--border);
            color: #fff;
            padding: 8px 12px;
            border-radius: 7px;
            font-size: 13px;
            width: 100%;
            min-height: 36px;
        }
        .input-text:focus, .select-input:focus {
            outline: none;
            border-color: var(--gold);
        }

        .toolbar-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .toolbar-controls {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .toolbar-controls .select-input,
        .toolbar-controls .input-text {
            width: auto;
            min-width: 150px;
            padding: 6px 10px;
            font-size: 12.5px;
        }
        .toggle-pill {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 6px 11px;
            border-radius: 7px;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid var(--border);
            color: #CBD5E1;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            user-select: none;
        }
        .toggle-pill input { accent-color: var(--gold); cursor: pointer; }

        .bulk-bar {
            display: none;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding: 10px 14px;
            margin-bottom: 12px;
            border-radius: 8px;
            background: rgba(242, 184, 75, 0.10);
            border: 1px solid rgba(242, 184, 75, 0.34);
        }

        .table-responsive { width: 100%; overflow-x: auto; }
        .table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            text-align: left;
        }
        .table th {
            background: rgba(7, 14, 27, 0.65);
            color: #9FB0C7;
            padding: 10px 12px;
            font-weight: 700;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            border-bottom: 1px solid var(--border);
            white-space: nowrap;
        }
        .table td {
            padding: 11px 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.06);
            vertical-align: middle;
        }
        .table tr:hover { background: rgba(255, 255, 255, 0.025); }

        .pagination-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid rgba(255, 255, 255, 0.07);
            font-size: 12.5px;
            color: var(--text-muted);
        }

        .badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 3px 8px;
            border-radius: 5px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            white-space: nowrap;
        }
        .badge-success { background: rgba(52, 211, 153, 0.14); color: #34D399; border: 1px solid rgba(52, 211, 153, 0.30); }
        .badge-info { background: rgba(56, 189, 248, 0.14); color: #7DD3FC; border: 1px solid rgba(56, 189, 248, 0.30); }
        .badge-warning { background: rgba(251, 191, 36, 0.14); color: #FBBF24; border: 1px solid rgba(251, 191, 36, 0.32); }
        .badge-danger { background: rgba(248, 113, 113, 0.14); color: #FCA5A5; border: 1px solid rgba(248, 113, 113, 0.32); }
        .badge-muted { background: rgba(148, 163, 184, 0.14); color: #9FB0C7; border: 1px solid rgba(148, 163, 184, 0.28); }
        .badge-gold { background: rgba(242, 184, 75, 0.14); color: #F2B84B; border: 1px solid rgba(242, 184, 75, 0.32); }
        .uid-pill {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 11px;
            color: #9FB0C7;
            background: rgba(255, 255, 255, 0.04);
            border: 1px solid rgba(255, 255, 255, 0.08);
            border-radius: 4px;
            padding: 1px 6px;
            margin-top: 3px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 12px;
            margin-bottom: 18px;
        }
        .stat-card {
            background: var(--bg-card-alt);
            border: 1px solid var(--border);
            padding: 14px 16px;
            border-radius: 10px;
            text-align: center;
        }
        .stat-value { font-size: 24px; font-weight: 800; margin-top: 4px; font-variant-numeric: tabular-nums; }
        .stat-label { font-size: 11px; color: var(--text-muted); text-transform: uppercase; font-weight: 700; }
        .conflict-box {
            background: rgba(245, 158, 11, 0.08);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .conflict-title { font-weight: 700; color: #FBBF24; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
        .resolution-options {
            display: flex;
            gap: 14px;
            margin-top: 10px;
            flex-wrap: wrap;
            background: rgba(0, 0, 0, 0.25);
            padding: 10px 14px;
            border-radius: 6px;
            align-items: center;
        }
        .resolution-option { display: flex; align-items: center; gap: 6px; font-size: 13px; cursor: pointer; }
        .alert { padding: 12px 16px; border-radius: 8px; margin-bottom: 16px; font-size: 13px; line-height: 1.5; }
        .alert-info { background: rgba(56, 189, 248, 0.12); border: 1px solid rgba(56, 189, 248, 0.35); color: #BAE6FD; }
        .alert-warning { background: rgba(251, 191, 36, 0.12); border: 1px solid rgba(251, 191, 36, 0.35); color: #FEF08A; }
        .alert-success { background: rgba(52, 211, 153, 0.12); border: 1px solid rgba(52, 211, 153, 0.35); color: #A7F3D0; }
        .alert-danger { background: rgba(248, 113, 113, 0.12); border: 1px solid rgba(248, 113, 113, 0.35); color: #FECACA; }

        .confirm-backdrop {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(4, 9, 18, 0.8);
            backdrop-filter: blur(4px);
            z-index: 11000;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }
        .confirm-card {
            background: #111A2B;
            border: 1px solid rgba(242, 184, 75, 0.42);
            border-radius: 12px;
            max-width: 440px;
            width: 100%;
            padding: 22px;
            box-shadow: 0 20px 48px rgba(0, 0, 0, 0.55);
        }

        @media (max-width: 1024px) {
            .kpi-strip { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .cnm-identities-shell { padding: 16px 12px 48px; }
            .kpi-strip { grid-template-columns: minmax(0, 1fr); }
            .toolbar-controls .select-input,
            .toolbar-controls .input-text { width: 100%; }
        }
    </style>
</head>
<body>
<?php
$activeTab = 'identities';
include __DIR__ . '/nav-header.php';
?>
<div class="cnm-identities-shell container">
    <div class="header">
        <div class="header-left">
            <div class="header-eyebrow">
                <a href="<?php echo esc_url(home_url('/admin')); ?>">&larr; Admin Portal</a>
                <span style="color: #475569;">|</span>
                <span style="color: #F2B84B; font-weight: 700;">CRM &amp; Admissions Pipeline &middot; Schema 8.8.0</span>
            </div>
            <h1 class="header-title">Unified CRM Identity &amp; Workbook Import</h1>
            <p class="header-sub">Search unified student/parent records, reconcile workbook imports, and clear staff onboarding queues.</p>
        </div>
        <div class="header-actions">
            <button type="button" class="btn btn-ghost" onclick="switchTab('queue')">Staff Queue</button>
            <button type="button" class="btn btn-gold" onclick="switchTab('import')">+ Import Workbook</button>
        </div>
    </div>

    <!-- 4-Card Executive KPI Strip -->
    <section class="kpi-strip" aria-label="CRM Identity & Queue Summary">
        <button type="button" class="kpi-card" onclick="switchTab('lookup')">
            <span class="kpi-eyebrow">Total Identities</span>
            <span class="kpi-val is-gold"><?php echo (int) $ovIdentitiesTotal; ?></span>
            <span class="kpi-sub"><?php echo (int) $ovStudents; ?> students &middot; <?php echo (int) $ovParents; ?> parents &middot; <?php echo (int) $ovLeads; ?> leads</span>
        </button>
        <button type="button" class="kpi-card" onclick="switchTab('batches')">
            <span class="kpi-eyebrow">Import Batches</span>
            <span class="kpi-val"><?php echo (int) $ovBatchesTotal; ?></span>
            <span class="kpi-sub"><?php echo (int) $ovBatchesCommitted; ?> committed &middot; <?php echo (int) $ovBatchesPreview; ?> preview</span>
        </button>
        <button type="button" class="kpi-card" onclick="switchTab('queue')">
            <span class="kpi-eyebrow">Pending Queue Tasks</span>
            <span class="kpi-val <?php echo $ovQueuePending > 0 ? 'is-amber' : 'is-emerald'; ?>"><?php echo (int) $ovQueuePending; ?></span>
            <span class="kpi-sub">Actionable staff follow-ups</span>
        </button>
        <button type="button" class="kpi-card" onclick="switchTab('queue')">
            <span class="kpi-eyebrow">Unassigned Tasks</span>
            <span class="kpi-val <?php echo $ovQueueUnassigned > 0 ? 'is-amber' : 'is-emerald'; ?>"><?php echo (int) $ovQueueUnassigned; ?></span>
            <span class="kpi-sub">Needs mentor / staff owner</span>
        </button>
    </section>

    <!-- Navigation Tabs -->
    <div class="nav-tabs">
        <button class="tab-btn active" id="tabBtnLookup" onclick="switchTab('lookup')">Identity Lookup &amp; Search</button>
        <button class="tab-btn" id="tabBtnImport" onclick="switchTab('import')">CRM Workbook Import &amp; Preview</button>
        <button class="tab-btn" id="tabBtnBatches" onclick="switchTab('batches')">Import Batches History</button>
        <button class="tab-btn" id="tabBtnQueue" onclick="switchTab('queue')">Staff Action Queue</button>
    </div>

    <!-- Notification Bar -->
    <div id="adminNotification" style="display: none;" class="alert" role="status" aria-live="polite"></div>

    <!-- TAB 1: IDENTITY LOOKUP & DIRECTORY -->
    <div id="tab-lookup" class="tab-content active">
        <div class="card">
            <h2 class="card-title">Search Unified Directory</h2>
            <div class="form-row">
                <div class="form-group" style="flex: 2;">
                    <label class="form-label">Search Query (Unified ID, Name, Email, Phone, Lead ID, WP User ID)</label>
                    <input type="text" id="lookupQuery" class="input-text" placeholder="e.g. CNM-STD-0096, 9811122233, Aarav, student@example.com">
                </div>
                <div class="form-group" style="flex: 1;">
                    <label class="form-label">Identity Type</label>
                    <select id="lookupType" class="select-input">
                        <option value="">All Types</option>
                        <option value="student">Student</option>
                        <option value="parent">Parent</option>
                        <option value="lead">Lead</option>
                    </select>
                </div>
                <div class="form-group" style="flex: 1;">
                    <label class="form-label">Status</label>
                    <select id="lookupStatus" class="select-input">
                        <option value="">All Statuses</option>
                        <option value="lead">Lead</option>
                        <option value="active">Active</option>
                        <option value="enrolled">Enrolled</option>
                    </select>
                </div>
                <button class="btn btn-gold" onclick="searchIdentities()">Search Directory</button>
            </div>
        </div>

        <div class="card">
            <h2 class="card-title">Identities (<span id="identitiesCount">0</span> found)</h2>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Permanent Unified ID</th>
                            <th>Identity Type</th>
                            <th>Display Name</th>
                            <th>Phone</th>
                            <th>Email</th>
                            <th>WP Account</th>
                            <th>Relationships</th>
                            <th>Lead ID</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="identitiesTbody">
                        <tr><td colspan="10" style="text-align: center; color: var(--text-muted);">No identities found. Run a search above.</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 2: CRM WORKBOOK IMPORT & PREVIEW -->
    <div id="tab-import" class="tab-content">
        <div class="card">
            <h2 class="card-title">Upload CRM Workbook (.xlsx, .csv)</h2>
            <div class="alert alert-info">
                <strong>Policy Enforcement Notice:</strong><br>
                - People are <strong>never automatically merged</strong> using phone numbers or names alone.<br>
                - Ambiguous matches / conflicts for students and parents <strong>must be explicitly resolved</strong> before import can proceed.<br>
                - Spreadsheet payment and access notes are recorded for CRM visibility and <strong>never grant entitlements or mark gateway payments verified</strong>.
            </div>

            <div class="form-row">
                <div class="form-group" style="flex: 2;">
                    <label class="form-label">Select Workbook File (.xlsx or .csv)</label>
                    <input type="file" id="workbookFile" class="input-text" accept=".xlsx,.csv">
                </div>
                <button class="btn btn-gold" id="btnPreview" onclick="generatePreview()">Generate Import Preview</button>
            </div>
        </div>

        <!-- Preview Results Container -->
        <div id="previewContainer" style="display: none;">
            <!-- Stats Grid -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-label">Total Rows</div>
                    <div class="stat-value" id="statTotalRows">0</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">New Leads</div>
                    <div class="stat-value" style="color: var(--success);" id="statNewLeads">0</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Confirmed Matches</div>
                    <div class="stat-value" style="color: var(--info);" id="statMatches">0</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Duplicates</div>
                    <div class="stat-value" style="color: var(--text-muted);" id="statDuplicates">0</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Ambiguous Conflicts</div>
                    <div class="stat-value" style="color: var(--warning);" id="statConflicts">0</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Ignored Blank / Sample</div>
                    <div class="stat-value" style="color: var(--text-muted);" id="statIgnored">0</div>
                </div>
            </div>

            <!-- Conflict Resolution Section -->
            <div class="card" id="conflictsSection" style="display: none;">
                <h2 class="card-title" style="color: var(--warning);">Ambiguous Matches Requiring Explicit Human Resolution</h2>
                <div class="alert alert-warning">
                    The following rows have potential matches in the database that cannot be safely resolved automatically.
                    Select an explicit action for each conflicting record before proceeding to import.
                </div>
                <div id="conflictsList"></div>
            </div>

            <!-- Import Action Bar -->
            <div class="card" style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <span id="batchInfo" style="font-size: 13px; color: var(--text-muted);"></span>
                </div>
                <button class="btn btn-gold" id="btnCommit" onclick="commitImport()">Commit Import (Execute)</button>
            </div>

            <!-- Preview Items Table -->
            <div class="card">
                <h2 class="card-title">Parsed Rows Preview</h2>
                <div class="table-responsive">
                    <table class="table" id="previewTable">
                        <thead>
                            <tr>
                                <th>Row #</th>
                                <th>Classification</th>
                                <th>Lead ID</th>
                                <th>Student Name</th>
                                <th>Student Phone</th>
                                <th>Parent Name</th>
                                <th>Parent Phone</th>
                                <th>Parent Match</th>
                                <th>Details / Resolution</th>
                            </tr>
                        </thead>
                        <tbody id="previewTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 3: IMPORT BATCHES HISTORY -->
    <div id="tab-batches" class="tab-content">
        <div class="card">
            <div class="toolbar-row">
                <h2 class="card-title" style="margin: 0;">Import Batches History <span id="batchesCountBadge" class="badge badge-muted tabular" style="margin-left: 6px;">0</span></h2>
                <div class="toolbar-controls">
                    <label class="toggle-pill" title="Hide automated test batches (browser_crm_test.csv)">
                        <input type="checkbox" id="batchesHideTestToggle" onchange="renderBatchesTable()">
                        <span id="batchesHideTestLabel">Hide Test Batches</span>
                    </label>
                    <button type="button" class="btn btn-sm btn-ghost" onclick="loadBatches()">↻ Refresh</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Workbook &amp; Batch UID</th>
                            <th>Status</th>
                            <th>Total Rows</th>
                            <th>Imported</th>
                            <th>Conflicts</th>
                            <th>Created</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="batchesTbody">
                        <tr><td colspan="7" style="text-align: center; color: var(--text-muted);">Loading batches...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: CONSOLIDATED STAFF ACTION QUEUE -->
    <div id="tab-queue" class="tab-content">
        <div class="card">
            <div class="toolbar-row">
                <h2 class="card-title" style="margin: 0;">Consolidated Staff Action Queue <span id="queueTotalBadge" class="badge badge-muted tabular" style="margin-left: 6px;">0</span></h2>
                <div class="toolbar-controls">
                    <select id="queueTaskTypeFilter" class="select-input" onchange="queuePage=1; loadStaffQueue()">
                        <option value="">All Task Types</option>
                        <option value="mentor_assignment">Mentor Assignment</option>
                        <option value="onboarding_followup">Onboarding Follow-up</option>
                        <option value="diagnostic_review">Diagnostic Review</option>
                        <option value="first_mission_review">First Mission Review</option>
                    </select>
                    <select id="queueStatusFilter" class="select-input" onchange="queuePage=1; loadStaffQueue()">
                        <option value="">All Statuses</option>
                        <option value="pending" selected>Pending</option>
                        <option value="completed">Completed</option>
                    </select>
                    <input type="search" id="queueSearchInput" class="input-text" placeholder="Search Student / #ID..." aria-label="Search queue by student or ID" oninput="renderStaffQueuePage()">
                    <button type="button" class="btn btn-sm btn-ghost" onclick="loadStaffQueue()">↻ Refresh</button>
                </div>
            </div>

            <!-- Bulk Assign Selected Bar -->
            <div id="queueBulkBar" class="bulk-bar">
                <span id="queueBulkCount" style="font-size: 13px; font-weight: 700; color: #F2B84B;">0 tasks selected</span>
                <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                    <select id="queueBulkMentorSelect" class="select-input" style="width: auto; min-width: 200px; padding: 5px 10px; font-size: 12px;">
                        <option value="">-- Select Staff / Mentor Owner --</option>
                        <?php foreach ($staffMentors as $sm):
                            $smId = is_array($sm) ? (int) ($sm['ID'] ?? 0) : (int) ($sm->ID ?? 0);
                            $smName = is_array($sm) ? (string) ($sm['display_name'] ?? '') : (string) ($sm->display_name ?? '');
                            if ($smId <= 0) continue;
                        ?>
                            <option value="<?php echo esc_attr($smId); ?>">#<?php echo esc_html((string) $smId); ?> — <?php echo esc_html($smName); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-sm btn-gold-outline" id="queueBulkAssignBtn" onclick="bulkAssignSelectedTasks()">Assign Selected</button>
                    <button type="button" class="btn btn-sm btn-ghost" onclick="clearQueueSelection()">Clear</button>
                </div>
            </div>

            <datalist id="cnmStaffMentorList">
                <?php foreach ($staffMentors as $sm):
                    $smId = is_array($sm) ? (int) ($sm['ID'] ?? 0) : (int) ($sm->ID ?? 0);
                    $smName = is_array($sm) ? (string) ($sm['display_name'] ?? '') : (string) ($sm->display_name ?? '');
                    if ($smId <= 0) continue;
                ?>
                    <option value="<?php echo esc_attr($smId); ?>"><?php echo esc_html($smName . ' (#' . $smId . ')'); ?></option>
                <?php endforeach; ?>
            </datalist>

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width: 32px;"><input type="checkbox" id="queueSelectAll" aria-label="Select all visible tasks" onchange="toggleSelectAllQueue(this.checked)"></th>
                            <th>Task</th>
                            <th>Student</th>
                            <th>Task Type</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Owner</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="staffQueueTbody">
                        <tr><td colspan="8" style="text-align: center; color: var(--text-muted);">Loading staff queue...</td></tr>
                    </tbody>
                </table>
            </div>
            <div id="queuePaginationBar" class="pagination-bar" style="display: none;">
                <span id="queuePaginationSummary" class="tabular"></span>
                <div style="display: flex; gap: 8px; align-items: center;">
                    <button type="button" class="btn btn-sm btn-ghost" id="queuePrevBtn" onclick="changeQueuePage(-1)">&larr; Prev</button>
                    <span id="queuePageIndicator" class="tabular" style="font-weight: 700; color: #F4F7FC;">Page 1 of 1</span>
                    <button type="button" class="btn btn-sm btn-ghost" id="queueNextBtn" onclick="changeQueuePage(1)">Next &rarr;</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Accessible Confirmation Modal -->
    <div id="cnmConfirmCommitModal" class="confirm-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnmConfirmCommitTitle" aria-describedby="cnmConfirmCommitMsg">
        <div class="confirm-card">
            <h3 id="cnmConfirmCommitTitle" style="margin: 0 0 8px 0; color: #F4F7FC; font-size: 17px; font-weight: 700;">Confirm Action</h3>
            <p id="cnmConfirmCommitMsg" style="margin: 0 0 18px 0; color: #BBC7D8; font-size: 13.5px; line-height: 1.5;"></p>
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button type="button" id="cnmConfirmCommitCancel" class="btn btn-ghost">Cancel</button>
                <button type="button" id="cnmConfirmCommitOk" class="btn btn-gold">Confirm</button>
            </div>
        </div>
    </div>

    <!-- IDENTITY DETAIL MODAL -->
    <div id="identityDetailModal" style="display: none; position: fixed; inset: 0; background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(4px); z-index: 9999; overflow-y: auto; padding: 30px 15px;">
        <div style="max-width: 900px; margin: 0 auto; background: var(--bg-card, #1e293b); border: 1px solid var(--border, #334155); border-radius: 12px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.5);">
            <div style="display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 1px solid var(--border, #334155); padding-bottom: 16px; margin-bottom: 20px;">
                <div>
                    <h2 id="modalStudentName" style="margin: 0 0 6px 0; font-size: 20px; color: var(--gold, #f59e0b);">Student Profile</h2>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <span id="modalUnifiedId" style="font-family: monospace; font-weight: bold; color: #fff;"></span>
                        <span id="modalTypeBadge" class="badge badge-info">Student</span>
                        <span id="modalStatusBadge" class="badge badge-success">Enrolled</span>
                        <span id="modalWpBadge" class="badge badge-muted">WP User #--</span>
                    </div>
                </div>
                <button class="btn btn-sm btn-outline" onclick="closeIdentityDetail()" style="font-size: 16px; line-height: 1; padding: 6px 12px;">✕ Close</button>
            </div>

            <!-- Profile Overview Grid -->
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 12px; margin-bottom: 20px; background: rgba(255,255,255,0.02); padding: 14px; border-radius: 8px; border: 1px solid rgba(255,255,255,0.05);">
                <div><span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Email</span><div id="modalEmail" style="font-weight: 500; font-size: 13px;">-</div></div>
                <div><span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Phone</span><div id="modalPhone" style="font-weight: 500; font-size: 13px;">-</div></div>
                <div><span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Lead ID</span><div id="modalLeadId" style="font-weight: 500; font-size: 13px;">-</div></div>
                <div><span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Source</span><div id="modalSource" style="font-weight: 500; font-size: 13px;">-</div></div>
                <div><span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">CRM Status</span><div id="modalCrmStatus" style="font-weight: bold; font-size: 13px; color: var(--success);">-</div></div>
                <div><span style="font-size: 11px; color: var(--text-muted); text-transform: uppercase;">Linked Parents</span><div id="modalParents" style="font-size: 12px;">-</div></div>
            </div>

            <!-- Section 1: Outstanding Operational Actions -->
            <div id="modalOpActionsCard" style="display: none; margin-bottom: 20px; background: rgba(239,68,68,0.08); border: 1px solid rgba(239,68,68,0.3); border-radius: 8px; padding: 16px;">
                <h3 style="font-size: 15px; margin: 0 0 10px 0; color: #f87171;">⚠️ Outstanding Operational Actions</h3>
                <div id="modalOpActionsContent"></div>
            </div>

            <!-- Section 2: Onboarding Progress -->
            <div style="margin-bottom: 20px;">
                <h3 style="font-size: 15px; margin-bottom: 10px; color: #cbd5e1;">🚀 Onboarding Progress</h3>
                <div id="modalOnboardingGrid" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                    <!-- Filled by JS -->
                </div>
            </div>

            <!-- Section 3: Purchases (Commerce Authoritative) -->
            <div style="margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <h3 style="font-size: 15px; margin: 0; color: #cbd5e1;">💳 Purchases</h3>
                    <span class="badge badge-info" style="font-size: 10px;">Commerce Authoritative</span>
                </div>
                <div class="table-responsive">
                    <table class="table" style="font-size: 12px;">
                        <thead>
                            <tr>
                                <th>Order #</th>
                                <th>Product</th>
                                <th>Amount</th>
                                <th>Payment</th>
                                <th>Admission</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody id="modalOrdersTbody"></tbody>
                    </table>
                </div>
            </div>

            <!-- Section 4: Program Access (Entitlements Authoritative) -->
            <div style="margin-bottom: 10px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <h3 style="font-size: 15px; margin: 0; color: #cbd5e1;">🎓 Program Access</h3>
                    <span class="badge badge-gold" style="font-size: 10px;">Entitlements Authoritative</span>
                </div>
                <div class="table-responsive">
                    <table class="table" style="font-size: 12px;">
                        <thead>
                            <tr>
                                <th>Program</th>
                                <th>Source</th>
                                <th>Reference</th>
                                <th>Term Starts</th>
                                <th>Term Expires</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody id="modalEntitlementsTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const REST_NONCE = "<?php echo esc_js($restNonce); ?>";
let currentBatchId = 0;
let currentBatchData = null;

function showNotification(msg, type = 'info') {
    const el = document.getElementById('adminNotification');
    if (el) {
        el.className = 'alert alert-' + type;
        el.textContent = msg;
        el.style.display = 'block';
    }
    console.log('[NOTIFICATION ' + type + ']', msg);
}

function clearNotification() {
    const el = document.getElementById('adminNotification');
    if (el) {
        el.textContent = '';
        el.style.display = 'none';
    }
}

function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function switchTab(tabId) {
    document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
    document.querySelectorAll('.tab-content').forEach(c => c.classList.remove('active'));
    const btn = document.getElementById('tabBtn' + tabId.charAt(0).toUpperCase() + tabId.slice(1));
    if (btn) btn.classList.add('active');
    const content = document.getElementById('tab-' + tabId);
    if (content) content.classList.add('active');
    if (tabId === 'batches') loadBatches();
    if (tabId === 'queue') loadStaffQueue();
}

async function searchIdentities() {
    const q = document.getElementById('lookupQuery').value.trim();
    const type = document.getElementById('lookupType').value;
    const status = document.getElementById('lookupStatus').value;

    const params = new URLSearchParams();
    if (q) params.set('q', q);
    if (type) params.set('identity_type', type);
    if (status) params.set('status', status);

    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities?' + params.toString(), {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        const tbody = document.getElementById('identitiesTbody');
        tbody.innerHTML = '';

        if (!data.identities || data.identities.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; color: var(--text-muted);">No matching identities found.</td></tr>';
            document.getElementById('identitiesCount').textContent = '0';
            return;
        }

        document.getElementById('identitiesCount').textContent = data.count;

        data.identities.forEach(id => {
            const tr = document.createElement('tr');
            let relSummary = '-';
            if (id.relationships && id.relationships.length > 0) {
                relSummary = id.relationships.map(r => {
                    const name = r.parent_name || r.student_name || 'Relative';
                    const uid = r.parent_unified_id || r.student_unified_id || '';
                    return `${escapeHtml(name)} (${escapeHtml(uid)})`;
                }).join(', ');
            }

            const wpDisplay = id.wp_user_id ? `<span class="badge badge-info tabular">#${escapeHtml(id.wp_user_id)}</span>` : '<span style="color:var(--text-muted);">-</span>';
            const typeCls = id.identity_type === 'student' ? 'info' : (id.identity_type === 'parent' ? 'success' : 'muted');
            const statusCls = (id.status === 'active' || id.status === 'enrolled') ? 'success' : 'muted';

            tr.innerHTML = `
                <td><strong class="tabular">${escapeHtml(id.unified_id)}</strong></td>
                <td><span class="badge badge-${typeCls}">${escapeHtml(id.identity_type)}</span></td>
                <td><strong>${escapeHtml(id.display_name || '-')}</strong></td>
                <td class="tabular">${escapeHtml(id.phone || '-')}</td>
                <td>${escapeHtml(id.email || '-')}</td>
                <td>${wpDisplay}</td>
                <td style="font-size: 12px; color: #cbd5e1;">${relSummary}</td>
                <td class="tabular">${escapeHtml(id.lead_id || '-')}</td>
                <td><span class="badge badge-${statusCls}">${escapeHtml(id.status)}</span></td>
                <td><button class="btn btn-sm btn-gold-outline btn-identity-profile" onclick="openIdentityDetail(${parseInt(id.id, 10) || 0})">Profile</button></td>
            `;
            tbody.appendChild(tr);
        });
    } catch (e) {
        showNotification('Search error: ' + e.message, 'danger');
    }
}

async function generatePreview() {
    const fileInput = document.getElementById('workbookFile');
    if (!fileInput.files || fileInput.files.length === 0) {
        showNotification('Please select a .xlsx or .csv workbook file to upload.', 'warning');
        return;
    }

    const file = fileInput.files[0];
    const formData = new FormData();
    formData.append('file', file);

    const btn = document.getElementById('btnPreview');
    btn.disabled = true;
    btn.textContent = 'Uploading & Generating Preview...';

    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/preview', {
            method: 'POST',
            headers: {
                'X-WP-Nonce': REST_NONCE
            },
            body: formData
        });
        const data = await res.json();
        btn.disabled = false;
        btn.textContent = 'Generate Import Preview';

        if (!data.success) {
            showNotification('Preview failed: ' + (data.error || 'Unknown error'), 'danger');
            return;
        }

        showNotification('Preview generated successfully! Total rows: ' + (data.preview.summary?.total_rows || 0), 'success');
        renderPreview(data.preview);
    } catch (e) {
        btn.disabled = false;
        btn.textContent = 'Generate Import Preview';
        showNotification('Error: ' + e.message, 'danger');
    }
}

function renderPreview(preview) {
    currentBatchId = preview.batch_id;
    currentBatchData = preview;

    document.getElementById('previewContainer').style.display = 'block';
    document.getElementById('statTotalRows').textContent = preview.summary.total_rows;
    document.getElementById('statNewLeads').textContent = preview.summary.new_leads;
    document.getElementById('statMatches').textContent = preview.summary.confirmed_matches;
    document.getElementById('statDuplicates').textContent = preview.summary.duplicates;
    document.getElementById('statConflicts').textContent = preview.summary.conflicts;
    document.getElementById('statIgnored').textContent = preview.summary.ignored_total;

    document.getElementById('batchInfo').textContent = `Batch UID: ${preview.batch_uid} | File: ${preview.filename}`;

    // Render conflicts section if conflicts exist (student or parent)
    const conflictsSection = document.getElementById('conflictsSection');
    const conflictsList = document.getElementById('conflictsList');
    conflictsList.innerHTML = '';

    const conflictItems = preview.items.filter(i => i.match_classification === 'conflict' || i.parent_match_classification === 'conflict');
    if (conflictItems.length > 0) {
        conflictsSection.style.display = 'block';
        conflictItems.forEach(item => {
            const div = document.createElement('div');
            div.className = 'conflict-box';
            div.id = 'conflict-item-' + item.id;

            let candidatesHtml = '';
            if (item.candidates && item.candidates.length > 0) {
                candidatesHtml = '<div style="margin-top: 6px; font-size: 12px; color: var(--text-muted);">' +
                    '<strong>Student Database Match(es):</strong> ' +
                    item.candidates.map(c => `${escapeHtml(c.display_name)} (Unified ID: ${escapeHtml(c.unified_id || '-')}, WP User #${escapeHtml(c.wp_user_id || 'none')}, Phone: ${escapeHtml(c.phone || '-')})`).join('; ') +
                    '</div>';
            }

            let parentCandidatesHtml = '';
            if (item.parent_candidates && item.parent_candidates.length > 0) {
                parentCandidatesHtml = '<div style="margin-top: 6px; font-size: 12px; color: var(--text-muted);">' +
                    '<strong>Parent Database Match(es):</strong> ' +
                    item.parent_candidates.map(c => `${escapeHtml(c.display_name)} (Unified ID: ${escapeHtml(c.unified_id || '-')}, ID: #${escapeHtml(c.id)}, Phone: ${escapeHtml(c.phone || '-')})`).join('; ') +
                    '</div>';
            }

            const itemIdNum = parseInt(item.id, 10) || 0;
            let parentSectionHtml = '';
            if (item.parent_match_classification === 'conflict') {
                parentSectionHtml = `
                    <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed rgba(255,255,255,0.15);">
                        <div style="font-weight: 600; color: #fbbf24; font-size: 13px;">Parent Conflict: ${escapeHtml(item.parent_name || 'Unnamed Parent')} (${escapeHtml(item.parent_phone || '-')})</div>
                        <div style="font-size: 12px; color: #cbd5e1; margin-top: 2px;">${escapeHtml(item.parent_conflict_reason || 'Parent conflict detected')}</div>
                        ${parentCandidatesHtml}
                        <div class="resolution-options" style="margin-top: 8px;">
                            <label class="resolution-option">
                                <input type="radio" name="parent_res_${itemIdNum}" value="create_new" checked> Create Distinct New Parent
                            </label>
                            <label class="resolution-option">
                                <input type="radio" name="parent_res_${itemIdNum}" value="link_existing"> Link to Existing Parent
                            </label>
                            <label class="resolution-option">
                                <input type="radio" name="parent_res_${itemIdNum}" value="no_parent"> Do Not Link Parent
                            </label>
                            <input type="number" id="target_parent_${itemIdNum}" class="input-text" style="width: 140px; padding: 4px 8px; font-size: 12px;" placeholder="Target Parent ID" value="${escapeHtml(item.parent_candidates[0]?.id || '')}">
                            <select id="rel_type_${itemIdNum}" class="select-input" style="width: 110px; padding: 4px 8px; font-size: 12px;">
                                <option value="parent">Parent</option>
                                <option value="father">Father</option>
                                <option value="mother">Mother</option>
                                <option value="guardian">Guardian</option>
                            </select>
                        </div>
                    </div>
                `;
            }

            div.innerHTML = `
                <div class="conflict-title">Row #${escapeHtml(item.row_index)}: Student ${escapeHtml(item.student_name || 'Unnamed Lead')} (Phone: ${escapeHtml(item.student_phone || '-')})</div>
                <div style="font-size: 13px; color: #fff;">Reason: ${escapeHtml(item.conflict_reason || (item.parent_conflict_reason ? 'Parent conflict' : 'Ambiguous match'))}</div>
                ${candidatesHtml}
                <div class="resolution-options">
                    <label class="resolution-option">
                        <input type="radio" name="res_${itemIdNum}" value="create_new" ${item.match_classification === 'new_lead' || item.match_classification === 'conflict' ? 'checked' : ''}> Create Distinct New Lead
                    </label>
                    <label class="resolution-option">
                        <input type="radio" name="res_${itemIdNum}" value="link_existing"> Link to Existing Student
                    </label>
                    <label class="resolution-option">
                        <input type="radio" name="res_${itemIdNum}" value="ignore"> Skip / Ignore Row
                    </label>
                    <input type="number" id="target_user_${itemIdNum}" class="input-text" style="width: 140px; padding: 4px 8px; font-size: 12px;" placeholder="Target WP User ID" value="${escapeHtml(item.candidates[0]?.wp_user_id || '')}">
                </div>
                ${parentSectionHtml}
                <div style="margin-top: 10px;">
                    <button class="btn btn-sm btn-gold btn-gold-outline" onclick="resolveItem(${itemIdNum})">Save Resolution</button>
                    <span id="res_status_${itemIdNum}" style="font-size: 12px; color: var(--success); display: none; margin-left: 10px;">Saved</span>
                </div>
            `;
            conflictsList.appendChild(div);
        });
    } else {
        conflictsSection.style.display = 'none';
    }

    // Render items table
    const tbody = document.getElementById('previewTbody');
    tbody.innerHTML = '';
    preview.items.forEach(item => {
        const tr = document.createElement('tr');
        let badgeClass = 'badge-muted';
        if (item.match_classification === 'new_lead') badgeClass = 'badge-success';
        if (item.match_classification === 'confirmed_match') badgeClass = 'badge-info';
        if (item.match_classification === 'conflict') badgeClass = 'badge-warning';

        let pBadgeClass = 'badge-muted';
        if (item.parent_match_classification === 'new_parent') pBadgeClass = 'badge-success';
        if (item.parent_match_classification === 'confirmed_match') pBadgeClass = 'badge-info';
        if (item.parent_match_classification === 'conflict') pBadgeClass = 'badge-warning';

        tr.innerHTML = `
            <td class="tabular">#${escapeHtml(item.row_index)}</td>
            <td><span class="badge ${badgeClass}">${escapeHtml(item.match_classification)}</span></td>
            <td class="tabular">${escapeHtml(item.external_lead_id || '-')}</td>
            <td><strong>${escapeHtml(item.student_name || '-')}</strong></td>
            <td class="tabular">${escapeHtml(item.student_phone || '-')}</td>
            <td>${escapeHtml(item.parent_name || '-')}</td>
            <td class="tabular">${escapeHtml(item.parent_phone || '-')}</td>
            <td><span class="badge ${pBadgeClass}">${escapeHtml(item.parent_match_classification || 'none')}</span></td>
            <td style="font-size: 12px; color: var(--text-muted);">${escapeHtml(item.conflict_reason || item.parent_conflict_reason || (item.resolution_status !== 'none' ? item.resolution_status : 'Ready'))}</td>
        `;
        tbody.appendChild(tr);
    });
}

async function resolveItem(itemId) {
    const resRadio = document.querySelector(`input[name="res_${itemId}"]:checked`);
    const selected = resRadio ? resRadio.value : 'create_new';
    const targetUserIdInput = document.getElementById(`target_user_${itemId}`);
    const targetUserId = targetUserIdInput ? targetUserIdInput.value : '';

    const parentRadio = document.querySelector(`input[name="parent_res_${itemId}"]:checked`);
    const parentAction = parentRadio ? parentRadio.value : null;
    const parentTargetInput = document.getElementById(`target_parent_${itemId}`);
    const parentTargetId = parentTargetInput ? parentTargetInput.value : null;
    const relTypeSelect = document.getElementById(`rel_type_${itemId}`);
    const relType = relTypeSelect ? relTypeSelect.value : 'parent';

    const payload = {
        batch_id: currentBatchId,
        item_id: itemId,
        action: selected,
        target_user_id: targetUserId ? parseInt(targetUserId) : null,
        notes: 'Resolved via admin console'
    };

    if (parentAction) {
        payload.parent_action = parentAction;
        payload.parent_target_identity_id = parentTargetId ? parseInt(parentTargetId) : null;
        payload.parent_relationship_type = relType;
        payload.parent_notes = 'Resolved via admin console';
    }

    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/resolve', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify(payload)
        });
        const data = await res.json();
        if (data.success) {
            const statusSpan = document.getElementById(`res_status_${itemId}`);
            statusSpan.style.display = 'inline';
            statusSpan.textContent = 'Saved (' + selected + (parentAction ? ', parent: ' + parentAction : '') + ')';
            showNotification(`Conflict item #${itemId} resolved.`, 'success');
        } else {
            showNotification('Failed to resolve: ' + (data.error || 'Unknown error'), 'danger');
        }
    } catch (e) {
        showNotification('Resolution error: ' + e.message, 'danger');
    }
}

let pendingConfirmCallback = null;
function openIdentityConfirm(title, message, okLabel, onConfirm) {
    if (window.__auto_confirm) {
        if (typeof onConfirm === 'function') onConfirm();
        return;
    }
    const modal = document.getElementById('cnmConfirmCommitModal');
    if (!modal) {
        if (typeof onConfirm === 'function') onConfirm();
        return;
    }
    document.getElementById('cnmConfirmCommitTitle').textContent = title || 'Confirm Action';
    document.getElementById('cnmConfirmCommitMsg').textContent = message || '';
    document.getElementById('cnmConfirmCommitOk').textContent = okLabel || 'Confirm';
    pendingConfirmCallback = onConfirm;
    modal.style.display = 'flex';
    document.getElementById('cnmConfirmCommitCancel').focus();
}
function closeIdentityConfirm() {
    const modal = document.getElementById('cnmConfirmCommitModal');
    if (modal) modal.style.display = 'none';
    pendingConfirmCallback = null;
}

async function commitImport() {
    if (!currentBatchId) {
        showNotification('No active import preview.', 'warning');
        return;
    }
    openIdentityConfirm(
        'Commit Workbook Import?',
        'Execute this CRM import batch? Verified gateway payments and student entitlements will NOT be modified.',
        'Execute Import',
        executeCommitImport
    );
}

async function executeCommitImport() {
    const btn = document.getElementById('btnCommit');
    btn.disabled = true;
    btn.textContent = 'Committing Import...';

    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/commit', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ batch_id: currentBatchId })
        });
        const data = await res.json();
        btn.disabled = false;
        btn.textContent = 'Commit Import (Execute)';

        if (!data.success) {
            showNotification('Import failed: ' + (data.error || 'Unknown error'), 'danger');
            return;
        }

        showNotification(`Import completed successfully! Total imported: ${data.result.imported_count}.`, 'success');
        switchTab('batches');
    } catch (e) {
        btn.disabled = false;
        btn.textContent = 'Commit Import (Execute)';
        showNotification('Commit error: ' + e.message, 'danger');
    }
}

let cachedBatches = [];
function isTestBatchRow(b) {
    const fn = String((b && b.filename) || '').toLowerCase();
    return fn.indexOf('browser_crm_test') !== -1 || /^test[_-]/.test(fn) || fn.indexOf('fixture') !== -1;
}

async function loadBatches() {
    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/batches', {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        cachedBatches = data.batches || [];
        const testCount = cachedBatches.filter(isTestBatchRow).length;
        const realCount = cachedBatches.length - testCount;
        const toggle = document.getElementById('batchesHideTestToggle');
        const lbl = document.getElementById('batchesHideTestLabel');
        if (lbl) lbl.textContent = `Hide Test Batches (${testCount})`;
        if (toggle && !toggle.dataset.userTouched) {
            toggle.checked = (realCount > 0 && testCount > 0);
        }
        renderBatchesTable();
    } catch (e) {
        console.error(e);
    }
}

function renderBatchesTable() {
    const tbody = document.getElementById('batchesTbody');
    const toggle = document.getElementById('batchesHideTestToggle');
    const countBadge = document.getElementById('batchesCountBadge');
    if (!tbody) return;
    const hideTests = !!(toggle && toggle.checked);
    const visible = hideTests ? cachedBatches.filter(b => !isTestBatchRow(b)) : cachedBatches;
    if (countBadge) countBadge.textContent = String(visible.length);

    tbody.innerHTML = '';
    if (visible.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; color: var(--text-muted);">No matching import batches found.</td></tr>';
        return;
    }

    visible.forEach(b => {
        const tr = document.createElement('tr');
        const isCommitted = b.status === 'committed';
        const conflictsNum = parseInt(b.conflicts_count || 0, 10);
        const conflictBadge = conflictsNum > 0
            ? `<span class="badge badge-warning tabular">${conflictsNum} conflict${conflictsNum === 1 ? '' : 's'}</span>`
            : `<span class="badge badge-success tabular">✓ 0</span>`;
        const actionLabel = isCommitted ? 'Inspect' : 'Resume Preview';
        tr.innerHTML = `
            <td>
                <div style="font-weight: 700; color: #F4F7FC;">${escapeHtml(b.filename || 'Workbook')}</div>
                <span class="uid-pill">${escapeHtml(b.batch_uid)}</span>
            </td>
            <td><span class="badge ${isCommitted ? 'badge-success' : 'badge-warning'}">${escapeHtml(b.status)}</span></td>
            <td class="tabular">${escapeHtml(b.total_rows)}</td>
            <td class="tabular">${escapeHtml(b.imported_count)}</td>
            <td>${conflictBadge}</td>
            <td class="tabular" style="font-size: 12px; color: var(--text-muted);">${escapeHtml(b.created_at)}</td>
            <td><button class="btn btn-sm btn-ghost" onclick="viewBatch(${parseInt(b.id, 10) || 0})">${actionLabel}</button></td>
        `;
        tbody.appendChild(tr);
    });
}

async function viewBatch(batchId) {
    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/batches/' + batchId, {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        if (data.batch) {
            document.querySelectorAll('.tab-btn')[1].click();
            renderPreview({
                batch_id: data.batch.id,
                batch_uid: data.batch.batch_uid,
                filename: data.batch.filename,
                summary: {
                    total_rows: data.batch.total_rows,
                    new_leads: data.batch.new_leads_count,
                    confirmed_matches: data.batch.confirmed_matches_count,
                    duplicates: data.batch.duplicates_count,
                    conflicts: data.batch.conflicts_count,
                    ignored_total: data.batch.ignored_count
                },
                items: data.batch.items
            });
        }
    } catch (e) {
        if (window.CNMUI) {
            window.CNMUI.toast('Failed to load batch: ' + (e.message || 'Unknown error'), 'error');
        } else if (typeof showNotification === 'function') {
            showNotification('Failed to load batch: ' + (e.message || 'Unknown error'), 'danger');
        }
    }
}

let currentDetailIdentityId = null;

async function openIdentityDetail(identityId) {
    try {
        currentDetailIdentityId = identityId;
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/' + identityId, {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const text = await res.text();
        let data;
        try {
            data = JSON.parse(text);
        } catch (parseErr) {
            console.error('[OPEN IDENTITY DETAIL ERROR]', res.status, text.slice(0, 300));
            showNotification(`Failed to load identity (HTTP ${res.status}): ${text.slice(0, 100)}`, 'danger');
            return;
        }
        if (!data.success || !data.identity) {
            showNotification('Failed to load identity: ' + (data.error || 'Unknown error'), 'danger');
            return;
        }

        const id = data.identity;
        currentDetailIdentityId = id.id;
        document.getElementById('modalStudentName').textContent = id.display_name || 'Student Profile';
        document.getElementById('modalUnifiedId').textContent = id.unified_id;
        document.getElementById('modalTypeBadge').textContent = id.identity_type.toUpperCase();
        document.getElementById('modalTypeBadge').className = 'badge badge-' + (id.identity_type === 'student' ? 'info' : (id.identity_type === 'parent' ? 'success' : 'muted'));
        document.getElementById('modalStatusBadge').textContent = (id.status || 'lead').toUpperCase();
        document.getElementById('modalStatusBadge').className = 'badge badge-' + (id.status === 'enrolled' || id.status === 'active' ? 'success' : 'muted');
        document.getElementById('modalWpBadge').textContent = id.wp_user_id ? 'WP User #' + id.wp_user_id : 'No WP Account';

        document.getElementById('modalEmail').textContent = id.email || '-';
        document.getElementById('modalPhone').textContent = id.phone || '-';
        document.getElementById('modalLeadId').textContent = id.lead_id || '-';
        document.getElementById('modalSource').textContent = id.source || '-';
        document.getElementById('modalCrmStatus').textContent = (data.crm_status || id.status || '-').toUpperCase();

        // Linked Parents
        const parentsList = (data.parent_relationships && data.parent_relationships.length > 0)
            ? data.parent_relationships.map(p => `${p.parent_name || 'Parent'} (${p.parent_unified_id}) [${p.relationship_type}]`).join(', ')
            : 'None linked';
        document.getElementById('modalParents').textContent = parentsList;

        // Operational Actions
        const opCard = document.getElementById('modalOpActionsCard');
        const opContent = document.getElementById('modalOpActionsContent');
        opContent.innerHTML = '';
        const opActions = data.operational_actions || [];

        if (opActions.length > 0) {
            opCard.style.display = 'block';
            opActions.forEach(act => {
                const div = document.createElement('div');
                div.style.background = 'rgba(0,0,0,0.2)';
                div.style.padding = '12px';
                div.style.borderRadius = '6px';
                div.style.marginBottom = '8px';

                let actionHtml = `<div style="font-size: 13px; font-weight: bold; margin-bottom: 4px;">${escapeHtml(act.type)} (Status: <span class="op-status-val">${escapeHtml(act.status)}</span>)</div>`;
                actionHtml += `<div style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;">${escapeHtml(act.reason || '')}</div>`;

                const safeIdentityId = parseInt(id.id, 10) || 0;
                if (act.type === 'ambiguous_lead_match' && act.status === 'pending_resolution') {
                    actionHtml += '<div style="margin-bottom: 8px; font-size: 12px;"><strong>Candidate Leads:</strong> ';
                    if (act.candidates && act.candidates.length > 0) {
                        actionHtml += act.candidates.map(c => `${escapeHtml(c.display_name)} (${escapeHtml(c.unified_id)}, Lead: ${escapeHtml(c.lead_id || '-')})`).join('; ');
                    }
                    actionHtml += '</div>';

                    const safeActId = escapeHtml(String(act.id || '')).replace(/'/g, '&#039;');
                    actionHtml += `<div style="display: flex; gap: 8px; flex-wrap: wrap;">
                        <button class="btn btn-sm btn-ghost btn-resolve-separate" onclick="resolveAmbiguousAction(${safeIdentityId}, '${safeActId}', 'confirm_separate')">Confirm as Separate Identity</button>`;
                    if (act.candidates && act.candidates.length > 0) {
                        const candId = parseInt(act.candidates[0].id, 10) || 0;
                        actionHtml += `<button class="btn btn-sm btn-gold-outline btn-resolve-lead" onclick="resolveAmbiguousAction(${safeIdentityId}, '${safeActId}', 'link_to_lead', ${candId})">Link to Lead (${escapeHtml(act.candidates[0].unified_id)})</button>`;
                    }
                    actionHtml += '</div>';
                } else if (act.task_id) {
                    const safeTaskId = parseInt(act.task_id, 10) || 0;
                    actionHtml += `<div style="font-size: 11px; color: var(--gold); margin-bottom: 6px;">Due: ${act.due_date ? escapeHtml(act.due_date) : 'No deadline (Pending prerequisite)'}</div>`;
                    if (act.task_type === 'mentor_assignment') {
                        actionHtml += `<div style="display: flex; gap: 8px; align-items: center; margin-top: 6px;">
                            <input type="number" id="inputMentorId_${safeTaskId}" list="cnmStaffMentorList" placeholder="Mentor User ID" style="padding: 4px 8px; border-radius: 4px; background: rgba(0,0,0,0.3); border: 1px solid var(--border); color: #fff; width: 150px; font-size: 12px;">
                            <button class="btn btn-sm btn-gold-outline btn-assign-mentor" onclick="assignMentorAction(${safeIdentityId}, ${safeTaskId})">Assign Mentor</button>
                        </div>`;
                    } else {
                        actionHtml += `<button class="btn btn-sm btn-ghost btn-complete-task" onclick="completeStaffTaskAction(${safeIdentityId}, ${safeTaskId})">Mark Task Completed</button>`;
                    }
                } else if (act.job_id) {
                    const safeJobId = parseInt(act.job_id, 10) || 0;
                    actionHtml += `<div style="font-size: 11px; color: #fca5a5; margin-bottom: 6px;">Error: ${escapeHtml(act.last_error || 'Execution failed')} (Attempts: ${escapeHtml(act.attempts)})</div>`;
                    if (act.status === 'failed' || act.status === 'retryable') {
                        actionHtml += `<button class="btn btn-sm btn-gold-outline btn-retry-crm" onclick="retryCrmSyncAction(${safeJobId})">Retry CRM Sync</button>`;
                    } else if (act.status === 'pending') {
                        actionHtml += `<span class="badge badge-info op-job-pending" style="font-size: 11px;">Pending Worker Pickup</span>`;
                    }
                }

                div.innerHTML = actionHtml;
                opContent.appendChild(div);
            });
        } else {
            opCard.style.display = 'none';
        }

        // Onboarding Progress & 6-Milestone Checklist
        const obGrid = document.getElementById('modalOnboardingGrid');
        obGrid.innerHTML = '';
        const chk = data.onboarding_checklist;
        const ob = data.onboarding_status;

        if (chk && chk.milestones) {
            let chkHtml = '';
            const mList = [
                { k: 'access_granted', label: '1. Access Granted' },
                { k: 'first_login', label: '2. First Login' },
                { k: 'onboarding_submitted', label: '3. Onboarding Submitted' },
                { k: 'diagnostic_completed', label: '4. Diagnostic Completed' },
                { k: 'mentor_assigned', label: '5. Mentor Assigned' },
                { k: 'first_mission_completed', label: '6. First Mission' }
            ];

            mList.forEach(m => {
                const item = chk.milestones[m.k] || {};
                const isDone = !!item.completed;
                const note = isDone ? (item.completed_at ? ('Done: ' + item.completed_at.slice(0, 10)) : 'Verified') : (item.missing_note || 'Pending');
                chkHtml += `
                    <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center; border: 1px solid ${isDone ? 'rgba(34,197,94,0.3)' : 'rgba(255,255,255,0.08)'};">
                        <div style="font-size: 11px; color: var(--text-muted);">${escapeHtml(m.label)}</div>
                        <div style="font-weight: bold; margin: 4px 0; color: ${isDone ? 'var(--success)' : 'var(--gold)'};">${isDone ? '✓ Completed' : '⏳ Pending'}</div>
                        <div style="font-size: 10px; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeHtml(note)}">${escapeHtml(note)}</div>
                    </div>
                `;
            });

            const read = chk.academic_readiness || {};
            const scoreStr = (typeof read.score === 'number') ? read.score.toFixed(2) + '%' : '0.00%';
            chkHtml += `
                <div style="grid-column: 1 / -1; background: rgba(0,0,0,0.2); padding: 8px 12px; border-radius: 6px; font-size: 11px; display: flex; justify-content: space-between; align-items: center;">
                    <span><strong>Academic Readiness:</strong> ${escapeHtml(scoreStr)} (${escapeHtml(read.state || 'Collecting Data')}) - <em>${escapeHtml(read.risk_summary || 'Insufficient evidence')}</em></span>
                    <span class="badge ${read.is_unlocked ? 'badge-success' : 'badge-muted'}" style="font-size: 10px;">${read.is_unlocked ? 'Unlocked' : 'Locked / Baseline'}</span>
                </div>
            `;
            obGrid.innerHTML = chkHtml;
        } else if (ob) {
            obGrid.innerHTML = `
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Wizard</div>
                    <div style="font-weight: bold; color: ${ob.completed ? 'var(--success)' : 'var(--gold)'};">${ob.completed ? 'Completed' : 'Incomplete'}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Target Exam</div>
                    <div style="font-weight: bold;">${escapeHtml(ob.target_exam || 'N/A')}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Tool States</div>
                    <div style="font-weight: bold; color: var(--gold);">${escapeHtml(ob.tool_states || 0)}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Test Scores</div>
                    <div style="font-weight: bold;">${escapeHtml(ob.test_scores || 0)}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Readiness</div>
                    <div style="font-weight: bold; font-size: 12px;">${escapeHtml(ob.readiness_state || 'Not Started')}</div>
                </div>
            `;
        } else {
            obGrid.innerHTML = '<div style="color: var(--text-muted); font-size: 12px;">No student account linked yet.</div>';
        }

        // Purchases (Orders)
        const ordersTbody = document.getElementById('modalOrdersTbody');
        ordersTbody.innerHTML = '';
        const orders = data.orders || [];
        if (orders.length > 0) {
            orders.forEach(o => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><strong class="tabular">${escapeHtml(o.order_number)}</strong></td>
                    <td><span class="badge badge-info">${escapeHtml(o.product_code || o.offer_code)}</span></td>
                    <td class="tabular">${escapeHtml(((o.amount || 0) / 100).toFixed(2))} ${escapeHtml(o.currency)}</td>
                    <td><span class="badge badge-${o.payment_status === 'captured' ? 'success' : 'muted'}">${escapeHtml(o.payment_status)}</span></td>
                    <td><span class="badge badge-${o.admission_status === 'admitted' ? 'success' : 'danger'}">${escapeHtml(o.admission_status)}</span></td>
                    <td class="tabular" style="color: var(--text-muted); font-size: 11px;">${escapeHtml(o.created_at)}</td>
                `;
                ordersTbody.appendChild(tr);
            });
        } else {
            ordersTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--text-muted);">No commerce orders recorded.</td></tr>';
        }

        // Entitlements
        const entTbody = document.getElementById('modalEntitlementsTbody');
        entTbody.innerHTML = '';
        const ents = data.entitlements || [];
        if (ents.length > 0) {
            ents.forEach(e => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><strong>${escapeHtml(e.product_code ? e.product_code.toUpperCase() : '-')}</strong></td>
                    <td>${escapeHtml(e.source || 'order_purchase')}</td>
                    <td style="font-family: monospace;">${escapeHtml(e.reference_id || '-')}</td>
                    <td class="tabular" style="font-size: 11px; color: var(--text-muted);">${escapeHtml(e.starts_at || 'Immediate')}</td>
                    <td class="tabular" style="font-size: 11px; color: var(--text-muted);">${escapeHtml(e.expires_at || (e.is_unlimited ? 'Unlimited' : '-'))}</td>
                    <td><span class="badge badge-${e.status === 'active' ? 'success' : 'muted'}">${escapeHtml(e.status)}</span></td>
                `;
                entTbody.appendChild(tr);
            });
        } else {
            entTbody.innerHTML = '<tr><td colspan="6" style="text-align: center; color: var(--text-muted);">No active or historical entitlements.</td></tr>';
        }

        document.getElementById('identityDetailModal').style.display = 'block';
    } catch (e) {
        showNotification('Error opening identity profile: ' + e.message, 'danger');
    }
}

function closeIdentityDetail() {
    document.getElementById('identityDetailModal').style.display = 'none';
}

async function resolveAmbiguousAction(identityId, actionId, decision, targetLeadId = null) {
    openIdentityConfirm(
        'Resolve Ambiguous Identity?',
        `Are you sure you want to resolve this action with decision: ${decision}?`,
        'Confirm Resolution',
        async function() {
            try {
                const payload = {
                    action_id: actionId,
                    resolution: decision,
                    target_lead_id: targetLeadId,
                    notes: 'Resolved via identity manager admin profile'
                };

                const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/identities/${encodeURIComponent(identityId)}/resolve-ambiguous-lead`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-WP-Nonce': REST_NONCE
                    },
                    body: JSON.stringify(payload)
                });

                const data = await res.json();
                if (data.success) {
                    showNotification('Ambiguous lead resolved successfully!', 'success');
                    openIdentityDetail(identityId);
                    searchIdentities();
                } else {
                    showNotification('Resolution failed: ' + (data.error || 'Unknown error'), 'danger');
                }
            } catch (e) {
                showNotification('Error: ' + e.message, 'danger');
            }
        }
    );
}

async function retryCrmSyncAction(jobId) {
    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/crm/retry-sync', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ job_id: jobId })
        });
        const data = await res.json();
        if (data.success) {
            showNotification('CRM sync job safely retried!', 'success');
            // Refresh modal if open
            if (currentDetailIdentityId) {
                openIdentityDetail(currentDetailIdentityId);
            }
        } else {
            showNotification('Retry failed: ' + (data.error || 'Unknown error'), 'danger');
        }
    } catch (e) {
        showNotification('Error retrying CRM sync: ' + e.message, 'danger');
    }
}

async function assignMentorAction(identityId, taskId) {
    try {
        const input = document.getElementById('inputMentorId_' + taskId);
        const mentorId = input ? parseInt(input.value, 10) : 0;
        if (!mentorId || isNaN(mentorId)) {
            showNotification('Please enter a valid numeric Mentor User ID.', 'danger');
            return;
        }

        const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/identities/${identityId}/assign-mentor`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ mentor_id: mentorId, task_id: taskId })
        });
        const data = await res.json();
        if (data.success) {
            showNotification('Mentor assigned successfully!', 'success');
            openIdentityDetail(identityId);
        } else {
            showNotification('Assignment failed: ' + (data.error || 'Unknown error'), 'danger');
        }
    } catch (e) {
        showNotification('Error assigning mentor: ' + e.message, 'danger');
    }
}

async function completeStaffTaskAction(identityId, taskId) {
    try {
        const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/${taskId}/complete`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ notes: 'Manually marked completed by staff' })
        });
        const data = await res.json();
        if (data.success) {
            showNotification('Staff task completed!', 'success');
            openIdentityDetail(identityId);
        } else {
            showNotification('Task completion failed: ' + (data.error || 'Unknown error'), 'danger');
        }
    } catch (e) {
        showNotification('Error completing task: ' + e.message, 'danger');
    }
}

let queueTasksCache = [];
let queueTotalCount = 0;
let queuePage = 1;
const QUEUE_PAGE_SIZE = 25;
const selectedQueueTaskIds = new Set();

function formatTaskTypeLabel(rawType) {
    const map = {
        mentor_assignment: { label: 'Mentor Assignment', cls: 'badge-gold' },
        onboarding_followup: { label: 'Onboarding Follow-up', cls: 'badge-info' },
        diagnostic_review: { label: 'Diagnostic Review', cls: 'badge-warning' },
        first_mission_review: { label: 'First Mission Review', cls: 'badge-success' }
    };
    if (map[rawType]) return map[rawType];
    const clean = String(rawType || 'Staff Task').replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
    return { label: clean, cls: 'badge-muted' };
}

function updateQueueBulkBar() {
    const bar = document.getElementById('queueBulkBar');
    const countEl = document.getElementById('queueBulkCount');
    const n = selectedQueueTaskIds.size;
    if (bar) bar.style.display = n > 0 ? 'flex' : 'none';
    if (countEl) countEl.textContent = n + (n === 1 ? ' task selected' : ' tasks selected');
}

function toggleQueueTaskSelect(taskId, checked) {
    const idStr = String(taskId);
    if (checked) selectedQueueTaskIds.add(idStr);
    else selectedQueueTaskIds.delete(idStr);
    updateQueueBulkBar();
}

function toggleSelectAllQueue(checked) {
    document.querySelectorAll('.queue-row-checkbox').forEach(cb => {
        cb.checked = checked;
        const tid = cb.getAttribute('data-task-id');
        if (tid) {
            if (checked) selectedQueueTaskIds.add(String(tid));
            else selectedQueueTaskIds.delete(String(tid));
        }
    });
    updateQueueBulkBar();
}

function clearQueueSelection() {
    selectedQueueTaskIds.clear();
    const selAll = document.getElementById('queueSelectAll');
    if (selAll) selAll.checked = false;
    document.querySelectorAll('.queue-row-checkbox').forEach(cb => { cb.checked = false; });
    updateQueueBulkBar();
}

async function bulkAssignSelectedTasks() {
    const mentorSel = document.getElementById('queueBulkMentorSelect');
    const ownerId = mentorSel ? parseInt(mentorSel.value, 10) : 0;
    if (!ownerId || isNaN(ownerId)) {
        showNotification('Please select a staff/mentor owner for bulk assignment.', 'warning');
        return;
    }
    const ids = Array.from(selectedQueueTaskIds);
    if (!ids.length) return;
    const btn = document.getElementById('queueBulkAssignBtn');
    if (btn) { btn.disabled = true; btn.textContent = 'Assigning...'; }
    let okCount = 0;
    for (const tid of ids) {
        try {
            const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/${encodeURIComponent(tid)}/assign-owner`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': REST_NONCE },
                body: JSON.stringify({ owner_id: ownerId })
            });
            const d = await res.json();
            if (d.success) okCount++;
        } catch (err) {}
    }
    if (btn) { btn.disabled = false; btn.textContent = 'Assign Selected'; }
    clearQueueSelection();
    showNotification(`Assigned ${okCount} of ${ids.length} selected task(s) to owner #${ownerId}.`, okCount > 0 ? 'success' : 'danger');
    loadStaffQueue();
}

function changeQueuePage(delta) {
    queuePage = Math.max(1, queuePage + delta);
    renderStaffQueuePage();
}

async function loadStaffQueue() {
    const tbody = document.getElementById('staffQueueTbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: var(--text-muted);">Loading staff tasks...</td></tr>';

    const typeFilter = document.getElementById('queueTaskTypeFilter') ? document.getElementById('queueTaskTypeFilter').value : '';
    const statusFilter = document.getElementById('queueStatusFilter') ? document.getElementById('queueStatusFilter').value : '';

    const params = new URLSearchParams();
    if (typeFilter) params.append('task_type', typeFilter);
    if (statusFilter) params.append('status', statusFilter);
    params.append('limit', '200');

    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks?' + params.toString(), {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        queueTasksCache = (data.tasks || []).slice().sort((a, b) => (parseInt(b.id, 10) || 0) - (parseInt(a.id, 10) || 0));
        queueTotalCount = typeof data.total_count === 'number' ? data.total_count : queueTasksCache.length;
        renderStaffQueuePage();
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: var(--danger);">Error loading staff queue: ${escapeHtml(e.message)}</td></tr>`;
    }
}

function renderStaffQueuePage() {
    const tbody = document.getElementById('staffQueueTbody');
    const searchEl = document.getElementById('queueSearchInput');
    const totalBadge = document.getElementById('queueTotalBadge');
    const pagBar = document.getElementById('queuePaginationBar');
    const pagSummary = document.getElementById('queuePaginationSummary');
    const pagInd = document.getElementById('queuePageIndicator');
    const prevBtn = document.getElementById('queuePrevBtn');
    const nextBtn = document.getElementById('queueNextBtn');
    if (!tbody) return;

    const q = searchEl ? searchEl.value.trim().toLowerCase() : '';
    const filtered = !q ? queueTasksCache : queueTasksCache.filter(t => {
        const hay = [
            '#' + t.id,
            'student #' + t.student_id,
            t.student_name || '',
            t.student_email || '',
            t.student_unified_id || '',
            t.owner_name || '',
            t.task_type || ''
        ].join(' ').toLowerCase();
        return hay.indexOf(q) !== -1;
    });

    const totalVisible = filtered.length;
    const totalPages = Math.max(1, Math.ceil(totalVisible / QUEUE_PAGE_SIZE));
    if (queuePage > totalPages) queuePage = totalPages;
    const startIdx = (queuePage - 1) * QUEUE_PAGE_SIZE;
    const pageItems = filtered.slice(startIdx, startIdx + QUEUE_PAGE_SIZE);

    if (totalBadge) totalBadge.textContent = String(q ? totalVisible : Math.max(queueTotalCount, totalVisible));

    if (pageItems.length === 0) {
        tbody.innerHTML = '<tr><td colspan="8" style="text-align: center; color: var(--text-muted);">No staff tasks found matching criteria.</td></tr>';
        if (pagBar) pagBar.style.display = 'none';
        return;
    }

    tbody.innerHTML = pageItems.map(t => {
        const taskId = parseInt(t.id, 10) || 0;
        const studentId = parseInt(t.student_id, 10) || 0;
        const isCompleted = t.status === 'completed';
        const statusBadge = isCompleted
            ? '<span class="badge badge-success">Completed</span>'
            : '<span class="badge badge-warning">Pending</span>';
        const dueDateHtml = t.due_date
            ? `<span class="tabular">${escapeHtml(String(t.due_date).replace('T', ' ').slice(0, 16))}</span>`
            : '<span style="color: var(--text-muted);">No due date</span>';
        const ownerDisplay = t.owner_id
            ? `<span style="font-size: 12px; color: #E2E8F0;">${escapeHtml(t.owner_name ? (t.owner_name + ' (#' + t.owner_id + ')') : ('#' + t.owner_id))}</span>`
            : '<span style="color: var(--text-muted); font-size: 12px;">Unassigned</span>';
        const taskPill = formatTaskTypeLabel(t.task_type);
        const studentDisplayName = t.student_name ? `<div style="font-weight: 700; color: #F4F7FC;">${escapeHtml(t.student_name)}</div>` : '';
        const studentEmail = t.student_email ? ` &middot; ${escapeHtml(t.student_email)}` : '';
        const isChecked = selectedQueueTaskIds.has(String(taskId)) ? 'checked' : '';

        return `<tr>
            <td>${!isCompleted ? `<input type="checkbox" class="queue-row-checkbox" data-task-id="${taskId}" ${isChecked} aria-label="Select task #${taskId}" onchange="toggleQueueTaskSelect(${taskId}, this.checked)">` : ''}</td>
            <td><strong class="tabular">#${taskId}</strong></td>
            <td>
                ${studentDisplayName}
                <div style="font-size: 12px; color: var(--text-muted);" class="tabular">Student #${studentId}${studentEmail}</div>
            </td>
            <td><span class="badge ${taskPill.cls}">${escapeHtml(taskPill.label)}</span></td>
            <td>${dueDateHtml}</td>
            <td>${statusBadge}</td>
            <td>
                <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                    ${ownerDisplay}
                    ${!isCompleted ? `
                        <div style="display: inline-flex; gap: 4px; align-items: center;">
                            <input type="number" id="inputOwner_${taskId}" list="cnmStaffMentorList" placeholder="UID" style="width: 68px; padding: 3px 6px; font-size: 11.5px; background: var(--bg-dark); border: 1px solid var(--border); color: #fff; border-radius: 4px;">
                            <button class="btn btn-sm btn-ghost" style="padding: 3px 8px; font-size: 11px;" onclick="assignTaskOwnerAction(${taskId})">Set</button>
                        </div>
                    ` : ''}
                </div>
            </td>
            <td>
                <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
                    ${!isCompleted && t.task_type === 'mentor_assignment' ? `
                        <button class="btn btn-sm btn-gold-outline" style="padding: 4px 9px; font-size: 11.5px;" onclick="openIdentityDetailByStudentId(${studentId})">Assign Mentor</button>
                    ` : ''}
                    ${!isCompleted && t.task_type !== 'mentor_assignment' ? `
                        <button class="btn btn-sm btn-ghost" style="padding: 4px 9px; font-size: 11.5px;" onclick="completeTaskDirectAction(${taskId})">Mark Done</button>
                    ` : ''}
                    <button class="btn btn-sm btn-ghost" style="padding: 4px 9px; font-size: 11.5px;" onclick="openIdentityDetailByStudentId(${studentId})">View Profile</button>
                </div>
            </td>
        </tr>`;
    }).join('');

    if (pagBar) {
        pagBar.style.display = 'flex';
        const showFrom = startIdx + 1;
        const showTo = Math.min(totalVisible, startIdx + pageItems.length);
        const totalLabel = q ? totalVisible : Math.max(queueTotalCount, totalVisible);
        if (pagSummary) pagSummary.textContent = `Showing ${showFrom}–${showTo} of ${totalLabel} tasks`;
        if (pagInd) pagInd.textContent = `Page ${queuePage} of ${totalPages}`;
        if (prevBtn) prevBtn.disabled = (queuePage <= 1);
        if (nextBtn) nextBtn.disabled = (queuePage >= totalPages);
    }
}

async function assignTaskOwnerAction(taskId) {
    const input = document.getElementById('inputOwner_' + taskId);
    const ownerId = input ? parseInt(input.value, 10) : 0;
    if (!ownerId || isNaN(ownerId)) {
        showNotification('Please enter a valid numeric Owner User ID.', 'danger');
        return;
    }

    try {
        const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/${taskId}/assign-owner`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ owner_id: ownerId })
        });
        const data = await res.json();
        if (data.success) {
            showNotification(`Task #${taskId} assigned to staff owner #${ownerId}.`, 'success');
            loadStaffQueue();
        } else {
            showNotification('Owner assignment failed: ' + (data.error || 'Unknown error'), 'danger');
        }
    } catch (e) {
        showNotification('Error assigning task owner: ' + e.message, 'danger');
    }
}

async function completeTaskDirectAction(taskId) {
    try {
        const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks/${taskId}/complete`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-WP-Nonce': REST_NONCE
            },
            body: JSON.stringify({ notes: 'Manually completed from staff queue' })
        });
        const data = await res.json();
        if (data.success) {
            showNotification(`Task #${taskId} marked completed.`, 'success');
            loadStaffQueue();
        } else {
            showNotification('Task completion failed: ' + (data.error || 'Unknown error'), 'danger');
        }
    } catch (e) {
        showNotification('Error completing task: ' + e.message, 'danger');
    }
}

async function openIdentityDetailByStudentId(studentId) {
    try {
        const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/identities?student_id=${studentId}&limit=1`, {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        if (data.identities && data.identities.length > 0) {
            openIdentityDetail(data.identities[0].id);
        } else {
            showNotification(`No CNM identity found for student #${studentId}`, 'danger');
        }
    } catch (e) {
        showNotification('Error finding identity: ' + e.message, 'danger');
    }
}

// Auto-run initial search on tab load & wire modal/toggle handlers
document.addEventListener('DOMContentLoaded', () => {
    const cCancel = document.getElementById('cnmConfirmCommitCancel');
    const cOk = document.getElementById('cnmConfirmCommitOk');
    const cModal = document.getElementById('cnmConfirmCommitModal');
    if (cCancel) cCancel.addEventListener('click', closeIdentityConfirm);
    if (cOk) {
        cOk.addEventListener('click', () => {
            const cb = pendingConfirmCallback;
            closeIdentityConfirm();
            if (typeof cb === 'function') cb();
        });
    }
    if (cModal) {
        cModal.addEventListener('click', (e) => {
            if (e.target === cModal) closeIdentityConfirm();
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            if (cModal && cModal.style.display === 'flex') closeIdentityConfirm();
            const dModal = document.getElementById('identityDetailModal');
            if (dModal && dModal.style.display === 'block') closeIdentityDetail();
        }
    });
    const hideTestToggle = document.getElementById('batchesHideTestToggle');
    if (hideTestToggle) {
        hideTestToggle.addEventListener('change', () => { hideTestToggle.dataset.userTouched = '1'; });
    }
    searchIdentities();
});
</script>
</body>
</html>
