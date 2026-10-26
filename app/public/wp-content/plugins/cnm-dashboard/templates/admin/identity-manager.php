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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo esc_html($title ?? 'CRM Identity Integration - CNM Staff'); ?></title>
    <style>
        :root {
            --bg-dark: #0b1120;
            --bg-card: #1e293b;
            --bg-card-alt: #162032;
            --border: rgba(255, 255, 255, 0.1);
            --gold: #D6AF36;
            --text-light: #f1f5f9;
            --text-muted: #94a3b8;
            --success: #10b981;
            --warning: #f59e0b;
            --info: #3b82f6;
            --danger: #ef4444;
            --purple: #a855f7;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            background-color: var(--bg-dark);
            color: var(--text-light);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 24px 20px;
        }
        .container { max-width: 1360px; margin: 0 auto; }
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            padding-bottom: 16px;
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
            gap: 16px;
        }
        .header-title { font-size: 22px; font-weight: 700; color: #fff; }
        .nav-tabs {
            display: flex;
            gap: 8px;
            margin-bottom: 24px;
            border-bottom: 1px solid var(--border);
            padding-bottom: 12px;
        }
        .tab-btn {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-muted);
            border: 1px solid var(--border);
            padding: 8px 18px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        .tab-btn:hover { color: #fff; background: rgba(255, 255, 255, 0.1); }
        .tab-btn.active {
            background: var(--gold);
            color: #000;
            border-color: var(--gold);
            font-weight: 700;
        }
        .tab-content { display: none; }
        .tab-content.active { display: block; }
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .card-title {
            font-size: 16px;
            font-weight: 700;
            margin-bottom: 16px;
            color: var(--gold);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .btn {
            background: rgba(255, 255, 255, 0.08);
            color: #fff;
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 6px;
            font-size: 13px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.2s;
        }
        .btn:hover { background: rgba(255, 255, 255, 0.15); }
        .btn-gold { background: var(--gold); color: #000; border: none; font-weight: 700; }
        .btn-gold:hover { background: #e5c158; }
        .btn-danger { background: var(--danger); color: #fff; border: none; }
        .btn-success { background: var(--success); color: #fff; border: none; }
        .btn-sm { padding: 5px 10px; font-size: 12px; }
        .form-row {
            display: flex;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 16px;
            align-items: flex-end;
        }
        .form-group {
            display: flex;
            flex-direction: column;
            gap: 6px;
            flex: 1;
            min-width: 200px;
        }
        .form-label { font-size: 12px; color: var(--text-muted); font-weight: 600; text-transform: uppercase; }
        .input-text, .select-input {
            background: var(--bg-dark);
            border: 1px solid var(--border);
            color: #fff;
            padding: 8px 12px;
            border-radius: 6px;
            font-size: 13px;
            width: 100%;
        }
        .input-text:focus, .select-input:focus {
            outline: none;
            border-color: var(--gold);
        }
        .table-responsive { width: 100%; overflow-x: auto; }
        .table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13px;
            text-align: left;
        }
        .table th {
            background: rgba(0, 0, 0, 0.3);
            color: var(--text-muted);
            padding: 10px 12px;
            font-weight: 600;
            font-size: 11px;
            text-transform: uppercase;
            border-bottom: 1px solid var(--border);
        }
        .table td {
            padding: 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
        }
        .table tr:hover { background: rgba(255, 255, 255, 0.02); }
        .badge {
            display: inline-block;
            padding: 3px 8px;
            border-radius: 4px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
        }
        .badge-success { background: rgba(16, 185, 129, 0.15); color: #34d399; border: 1px solid rgba(16, 185, 129, 0.3); }
        .badge-info { background: rgba(59, 130, 246, 0.15); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3); }
        .badge-warning { background: rgba(245, 158, 11, 0.15); color: #fbbf24; border: 1px solid rgba(245, 158, 11, 0.3); }
        .badge-danger { background: rgba(239, 68, 68, 0.15); color: #f87171; border: 1px solid rgba(239, 68, 68, 0.3); }
        .badge-muted { background: rgba(148, 163, 184, 0.15); color: #94a3b8; border: 1px solid rgba(148, 163, 184, 0.3); }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(170px, 1fr));
            gap: 12px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: var(--bg-card-alt);
            border: 1px solid var(--border);
            padding: 14px 16px;
            border-radius: 8px;
            text-align: center;
        }
        .stat-value { font-size: 24px; font-weight: 700; margin-top: 4px; }
        .stat-label { font-size: 11px; color: var(--text-muted); text-transform: uppercase; font-weight: 600; }
        .conflict-box {
            background: rgba(245, 158, 11, 0.08);
            border: 1px solid rgba(245, 158, 11, 0.3);
            border-radius: 8px;
            padding: 16px;
            margin-bottom: 16px;
        }
        .conflict-title { font-weight: 700; color: #fbbf24; margin-bottom: 8px; display: flex; align-items: center; gap: 6px; }
        .resolution-options {
            display: flex;
            gap: 16px;
            margin-top: 10px;
            flex-wrap: wrap;
            background: rgba(0, 0, 0, 0.2);
            padding: 10px 14px;
            border-radius: 6px;
            align-items: center;
        }
        .resolution-option {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            cursor: pointer;
        }
        .alert {
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 16px;
            font-size: 13px;
        }
        .alert-info { background: rgba(59, 130, 246, 0.15); border: 1px solid var(--info); color: #93c5fd; }
        .alert-warning { background: rgba(245, 158, 11, 0.15); border: 1px solid var(--warning); color: #fde68a; }
        .alert-success { background: rgba(16, 185, 129, 0.15); border: 1px solid var(--success); color: #a7f3d0; }
        .alert-danger { background: rgba(239, 68, 68, 0.15); border: 1px solid var(--danger); color: #fca5a5; }
    </style>
</head>
<body>
<?php
$activeTab = 'identities';
include __DIR__ . '/nav-header.php';
?>
<div class="container">
    <div class="header">
        <div class="header-left">
            <h1 class="header-title">Unified CRM Identity & Workbook Import</h1>
        </div>
        <div>
            <span class="badge badge-info">LMS Schema 8.8.0</span>
        </div>
    </div>

    <!-- Navigation Tabs -->
    <div class="nav-tabs">
        <button class="tab-btn active" id="tabBtnLookup" onclick="switchTab('lookup')">Identity Lookup & Search</button>
        <button class="tab-btn" id="tabBtnImport" onclick="switchTab('import')">CRM Workbook Import & Preview</button>
        <button class="tab-btn" id="tabBtnBatches" onclick="switchTab('batches')">Import Batches History</button>
        <button class="tab-btn" id="tabBtnQueue" onclick="switchTab('queue')">Staff Action Queue</button>
    </div>

    <!-- Notification Bar -->
    <div id="adminNotification" style="display: none;" class="alert"></div>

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
            <h2 class="card-title">Recent Import Batches</h2>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Batch UID</th>
                            <th>Filename</th>
                            <th>Status</th>
                            <th>Total Rows</th>
                            <th>Imported</th>
                            <th>Conflicts</th>
                            <th>Date</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody id="batchesTbody">
                        <tr><td colspan="8" style="text-align: center; color: var(--text-muted);">Loading batches...</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- TAB 4: CONSOLIDATED STAFF ACTION QUEUE -->
    <div id="tab-queue" class="tab-content">
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px;">
                <h2 class="card-title" style="margin: 0;">Consolidated Staff Action Queue</h2>
                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                    <select id="queueTaskTypeFilter" class="select-input" style="font-size: 12px; padding: 6px 10px;" onchange="loadStaffQueue()">
                        <option value="">All Task Types</option>
                        <option value="mentor_assignment">Mentor Assignment</option>
                        <option value="onboarding_followup">Onboarding Followup</option>
                        <option value="diagnostic_review">Diagnostic Review</option>
                        <option value="first_mission_review">First Mission Review</option>
                    </select>
                    <select id="queueStatusFilter" class="select-input" style="font-size: 12px; padding: 6px 10px;" onchange="loadStaffQueue()">
                        <option value="">All Statuses</option>
                        <option value="pending" selected>Pending</option>
                        <option value="completed">Completed</option>
                    </select>
                    <button class="btn btn-sm btn-outline" onclick="loadStaffQueue()">↻ Refresh</button>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Task ID</th>
                            <th>Student ID</th>
                            <th>Task Type</th>
                            <th>Due Date</th>
                            <th>Status</th>
                            <th>Owner ID</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="staffQueueTbody">
                        <tr><td colspan="7" style="text-align: center; color: var(--text-muted);">Loading staff queue...</td></tr>
                    </tbody>
                </table>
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
                    return `${name} (${uid})`;
                }).join(', ');
            }

            const wpDisplay = id.wp_user_id ? `<span class="badge badge-info">#${id.wp_user_id}</span>` : '<span style="color:var(--text-muted);">-</span>';

            tr.innerHTML = `
                <td><strong>${id.unified_id}</strong></td>
                <td><span class="badge badge-${id.identity_type === 'student' ? 'info' : (id.identity_type === 'parent' ? 'success' : 'muted')}">${id.identity_type}</span></td>
                <td><strong>${id.display_name || '-'}</strong></td>
                <td>${id.phone || '-'}</td>
                <td>${id.email || '-'}</td>
                <td>${wpDisplay}</td>
                <td style="font-size: 12px; color: #cbd5e1;">${relSummary}</td>
                <td>${id.lead_id || '-'}</td>
                <td><span class="badge badge-${id.status === 'active' || id.status === 'enrolled' ? 'success' : 'muted'}">${id.status}</span></td>
                <td><button class="btn btn-sm btn-gold btn-identity-profile" onclick="openIdentityDetail(${id.id})">Profile</button></td>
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
                    item.candidates.map(c => `${c.display_name} (Unified ID: ${c.unified_id || '-'}, WP User #${c.wp_user_id || 'none'}, Phone: ${c.phone || '-'})`).join('; ') +
                    '</div>';
            }

            let parentCandidatesHtml = '';
            if (item.parent_candidates && item.parent_candidates.length > 0) {
                parentCandidatesHtml = '<div style="margin-top: 6px; font-size: 12px; color: var(--text-muted);">' +
                    '<strong>Parent Database Match(es):</strong> ' +
                    item.parent_candidates.map(c => `${c.display_name} (Unified ID: ${c.unified_id || '-'}, ID: #${c.id}, Phone: ${c.phone || '-'})`).join('; ') +
                    '</div>';
            }

            let parentSectionHtml = '';
            if (item.parent_match_classification === 'conflict') {
                parentSectionHtml = `
                    <div style="margin-top: 12px; padding-top: 10px; border-top: 1px dashed rgba(255,255,255,0.15);">
                        <div style="font-weight: 600; color: #fbbf24; font-size: 13px;">Parent Conflict: ${item.parent_name || 'Unnamed Parent'} (${item.parent_phone || '-'})</div>
                        <div style="font-size: 12px; color: #cbd5e1; margin-top: 2px;">${item.parent_conflict_reason || 'Parent conflict detected'}</div>
                        ${parentCandidatesHtml}
                        <div class="resolution-options" style="margin-top: 8px;">
                            <label class="resolution-option">
                                <input type="radio" name="parent_res_${item.id}" value="create_new" checked> Create Distinct New Parent
                            </label>
                            <label class="resolution-option">
                                <input type="radio" name="parent_res_${item.id}" value="link_existing"> Link to Existing Parent
                            </label>
                            <label class="resolution-option">
                                <input type="radio" name="parent_res_${item.id}" value="no_parent"> Do Not Link Parent
                            </label>
                            <input type="number" id="target_parent_${item.id}" class="input-text" style="width: 140px; padding: 4px 8px; font-size: 12px;" placeholder="Target Parent ID" value="${item.parent_candidates[0]?.id || ''}">
                            <select id="rel_type_${item.id}" class="select-input" style="width: 110px; padding: 4px 8px; font-size: 12px;">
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
                <div class="conflict-title">Row #${item.row_index}: Student ${item.student_name || 'Unnamed Lead'} (Phone: ${item.student_phone || '-'})</div>
                <div style="font-size: 13px; color: #fff;">Reason: ${item.conflict_reason || (item.parent_conflict_reason ? 'Parent conflict' : 'Ambiguous match')}</div>
                ${candidatesHtml}
                <div class="resolution-options">
                    <label class="resolution-option">
                        <input type="radio" name="res_${item.id}" value="create_new" ${item.match_classification === 'new_lead' || item.match_classification === 'conflict' ? 'checked' : ''}> Create Distinct New Lead
                    </label>
                    <label class="resolution-option">
                        <input type="radio" name="res_${item.id}" value="link_existing"> Link to Existing Student
                    </label>
                    <label class="resolution-option">
                        <input type="radio" name="res_${item.id}" value="ignore"> Skip / Ignore Row
                    </label>
                    <input type="number" id="target_user_${item.id}" class="input-text" style="width: 140px; padding: 4px 8px; font-size: 12px;" placeholder="Target WP User ID" value="${item.candidates[0]?.wp_user_id || ''}">
                </div>
                ${parentSectionHtml}
                <div style="margin-top: 10px;">
                    <button class="btn btn-sm btn-gold" onclick="resolveItem(${item.id})">Save Resolution</button>
                    <span id="res_status_${item.id}" style="font-size: 12px; color: var(--success); display: none; margin-left: 10px;">Saved</span>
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
            <td>#${item.row_index}</td>
            <td><span class="badge ${badgeClass}">${item.match_classification}</span></td>
            <td>${item.external_lead_id || '-'}</td>
            <td><strong>${item.student_name || '-'}</strong></td>
            <td>${item.student_phone || '-'}</td>
            <td>${item.parent_name || '-'}</td>
            <td>${item.parent_phone || '-'}</td>
            <td><span class="badge ${pBadgeClass}">${item.parent_match_classification || 'none'}</span></td>
            <td style="font-size: 12px; color: var(--text-muted);">${item.conflict_reason || item.parent_conflict_reason || (item.resolution_status !== 'none' ? item.resolution_status : 'Ready')}</td>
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

async function commitImport() {
    if (!currentBatchId) {
        showNotification('No active import preview.', 'warning');
        return;
    }
    if (!window.__auto_confirm && typeof confirm === 'function') {
        if (!confirm('Execute import? Verified payments and entitlements will NOT be affected.')) return;
    }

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

async function loadBatches() {
    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/identities/import/batches', {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        const tbody = document.getElementById('batchesTbody');
        tbody.innerHTML = '';

        if (!data.batches || data.batches.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; color: var(--text-muted);">No batches found.</td></tr>';
            return;
        }

        data.batches.forEach(b => {
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td><strong>${b.batch_uid}</strong></td>
                <td>${b.filename}</td>
                <td><span class="badge ${b.status === 'committed' ? 'badge-success' : 'badge-warning'}">${b.status}</span></td>
                <td>${b.total_rows}</td>
                <td>${b.imported_count}</td>
                <td>${b.conflicts_count}</td>
                <td>${b.created_at}</td>
                <td><button class="btn btn-sm btn-gold" onclick="viewBatch(${b.id})">Inspect</button></td>
            `;
            tbody.appendChild(tr);
        });
    } catch (e) {
        console.error(e);
    }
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
        alert('Failed to load batch: ' + e.message);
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

                let actionHtml = `<div style="font-size: 13px; font-weight: bold; margin-bottom: 4px;">${act.type} (Status: <span class="op-status-val">${act.status}</span>)</div>`;
                actionHtml += `<div style="font-size: 12px; color: var(--text-muted); margin-bottom: 8px;">${act.reason || ''}</div>`;

                if (act.type === 'ambiguous_lead_match' && act.status === 'pending_resolution') {
                    actionHtml += '<div style="margin-bottom: 8px; font-size: 12px;"><strong>Candidate Leads:</strong> ';
                    if (act.candidates && act.candidates.length > 0) {
                        actionHtml += act.candidates.map(c => `${c.display_name} (${c.unified_id}, Lead: ${c.lead_id || '-'})`).join('; ');
                    }
                    actionHtml += '</div>';

                    actionHtml += `<div style="display: flex; gap: 8px;">
                        <button class="btn btn-sm btn-outline btn-resolve-separate" onclick="resolveAmbiguousAction(${id.id}, '${act.id}', 'confirm_separate')">Confirm as Separate Identity</button>`;
                    if (act.candidates && act.candidates.length > 0) {
                        actionHtml += `<button class="btn btn-sm btn-gold btn-resolve-lead" onclick="resolveAmbiguousAction(${id.id}, '${act.id}', 'link_to_lead', ${act.candidates[0].id})">Link to Lead (${act.candidates[0].unified_id})</button>`;
                    }
                    actionHtml += '</div>';
                } else if (act.task_id) {
                    // Staff Action Queue Task
                    actionHtml += `<div style="font-size: 11px; color: var(--gold); margin-bottom: 6px;">Due: ${act.due_date ? act.due_date : 'No deadline (Pending prerequisite)'}</div>`;
                    if (act.task_type === 'mentor_assignment') {
                        actionHtml += `<div style="display: flex; gap: 8px; align-items: center; margin-top: 6px;">
                            <input type="number" id="inputMentorId_${act.task_id}" placeholder="Mentor User ID" style="padding: 4px 8px; border-radius: 4px; background: rgba(0,0,0,0.3); border: 1px solid var(--border); color: #fff; width: 140px; font-size: 12px;">
                            <button class="btn btn-sm btn-gold btn-assign-mentor" onclick="assignMentorAction(${id.id}, ${act.task_id})">Assign Mentor</button>
                        </div>`;
                    } else {
                        actionHtml += `<button class="btn btn-sm btn-outline btn-complete-task" onclick="completeStaffTaskAction(${id.id}, ${act.task_id})">Mark Task Completed</button>`;
                    }
                } else if (act.job_id) {
                    actionHtml += `<div style="font-size: 11px; color: #fca5a5; margin-bottom: 6px;">Error: ${act.last_error || 'Execution failed'} (Attempts: ${act.attempts})</div>`;
                    if (act.status === 'failed' || act.status === 'retryable') {
                        actionHtml += `<button class="btn btn-sm btn-gold btn-retry-crm" onclick="retryCrmSyncAction(${act.job_id})">Retry CRM Sync</button>`;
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
                        <div style="font-size: 11px; color: var(--text-muted);">${m.label}</div>
                        <div style="font-weight: bold; margin: 4px 0; color: ${isDone ? 'var(--success)' : 'var(--gold)'};">${isDone ? '✓ Completed' : '⏳ Pending'}</div>
                        <div style="font-size: 10px; color: var(--text-muted); overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${note}">${note}</div>
                    </div>
                `;
            });

            // Readiness Honest Evidence Banner below
            const read = chk.academic_readiness || {};
            chkHtml += `
                <div style="grid-column: 1 / -1; background: rgba(0,0,0,0.2); padding: 8px 12px; border-radius: 6px; font-size: 11px; display: flex; justify-content: space-between; align-items: center;">
                    <span><strong>Academic Readiness:</strong> ${read.score !== undefined ? read.score.toFixed(2) + '%' : '0.00%'} (${read.state || 'Collecting Data'}) - <em>${read.risk_summary || 'Insufficient evidence'}</em></span>
                    <span class="badge ${read.is_unlocked ? 'badge-success' : 'badge-outline'}" style="font-size: 10px;">${read.is_unlocked ? 'Unlocked' : 'Locked / Baseline'}</span>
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
                    <div style="font-weight: bold;">${ob.target_exam || 'N/A'}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Tool States</div>
                    <div style="font-weight: bold; color: var(--gold);">${ob.tool_states || 0}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Test Scores</div>
                    <div style="font-weight: bold;">${ob.test_scores || 0}</div>
                </div>
                <div style="background: rgba(255,255,255,0.03); padding: 10px; border-radius: 6px; text-align: center;">
                    <div style="font-size: 11px; color: var(--text-muted);">Readiness</div>
                    <div style="font-weight: bold; font-size: 12px;">${ob.readiness_state || 'Not Started'}</div>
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
                    <td><strong>${o.order_number}</strong></td>
                    <td><span class="badge badge-info">${o.product_code || o.offer_code}</span></td>
                    <td>${(o.amount / 100).toFixed(2)} ${o.currency}</td>
                    <td><span class="badge badge-${o.payment_status === 'captured' ? 'success' : 'muted'}">${o.payment_status}</span></td>
                    <td><span class="badge badge-${o.admission_status === 'admitted' ? 'success' : 'danger'}">${o.admission_status}</span></td>
                    <td style="color: var(--text-muted); font-size: 11px;">${o.created_at}</td>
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
                    <td><strong>${e.product_code ? e.product_code.toUpperCase() : '-'}</strong></td>
                    <td>${e.source || 'order_purchase'}</td>
                    <td style="font-family: monospace;">${e.reference_id || '-'}</td>
                    <td style="font-size: 11px; color: var(--text-muted);">${e.starts_at || 'Immediate'}</td>
                    <td style="font-size: 11px; color: var(--text-muted);">${e.expires_at || (e.is_unlimited ? 'Unlimited' : '-')}</td>
                    <td><span class="badge badge-${e.status === 'active' ? 'success' : 'muted'}">${e.status}</span></td>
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
    if (!confirm(`Are you sure you want to resolve this action with decision: ${decision}?`)) {
        return;
    }

    try {
        const payload = {
            action_id: actionId,
            resolution: decision,
            target_lead_id: targetLeadId,
            notes: 'Resolved via identity manager admin profile'
        };

        const res = await fetch(`/wp-json/cnm-dashboard/v1/courses/admin/identities/${identityId}/resolve-ambiguous-lead`, {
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

async function loadStaffQueue() {
    const tbody = document.getElementById('staffQueueTbody');
    if (!tbody) return;
    tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: var(--text-muted);">Loading staff tasks...</td></tr>';

    const typeFilter = document.getElementById('queueTaskTypeFilter') ? document.getElementById('queueTaskTypeFilter').value : '';
    const statusFilter = document.getElementById('queueStatusFilter') ? document.getElementById('queueStatusFilter').value : '';

    const params = new URLSearchParams();
    if (typeFilter) params.append('task_type', typeFilter);
    if (statusFilter) params.append('status', statusFilter);

    try {
        const res = await fetch('/wp-json/cnm-dashboard/v1/courses/admin/staff-tasks?' + params.toString(), {
            headers: { 'X-WP-Nonce': REST_NONCE }
        });
        const data = await res.json();
        const tasks = data.tasks || [];

        if (tasks.length === 0) {
            tbody.innerHTML = '<tr><td colspan="7" style="text-align: center; color: var(--text-muted);">No staff tasks found matching criteria.</td></tr>';
            return;
        }

        tbody.innerHTML = tasks.map(t => {
            const isCompleted = t.status === 'completed';
            const statusBadge = isCompleted ? '<span class="badge badge-success">Completed</span>' : '<span class="badge badge-warning">Pending</span>';
            const dueDateFormatted = t.due_date ? t.due_date.replace('T', ' ').slice(0, 16) : 'None';
            const ownerDisplay = t.owner_id ? `#${t.owner_id}` : '<span style="color: var(--text-muted);">Unassigned</span>';

            return `<tr>
                <td><strong>#${t.id}</strong></td>
                <td>Student #${t.student_id}</td>
                <td><code style="color: #60a5fa;">${escapeHtml(t.task_type)}</code></td>
                <td>${escapeHtml(dueDateFormatted)}</td>
                <td>${statusBadge}</td>
                <td>
                    <div style="display: flex; gap: 4px; align-items: center;">
                        <span>${ownerDisplay}</span>
                        ${!isCompleted ? `
                            <input type="number" id="inputOwner_${t.id}" placeholder="UID" style="width: 55px; padding: 2px 4px; font-size: 11px; background: rgba(0,0,0,0.3); border: 1px solid rgba(255,255,255,0.2); color: #fff; border-radius: 3px;">
                            <button class="btn btn-sm btn-outline" style="padding: 2px 6px; font-size: 11px;" onclick="assignTaskOwnerAction(${t.id})">Set</button>
                        ` : ''}
                    </div>
                </td>
                <td>
                    <div style="display: flex; gap: 6px; align-items: center;">
                        ${!isCompleted && t.task_type === 'mentor_assignment' ? `
                            <button class="btn btn-sm btn-primary" style="padding: 3px 8px; font-size: 11px;" onclick="openIdentityDetailByStudentId(${t.student_id})">Assign Mentor</button>
                        ` : ''}
                        ${!isCompleted && t.task_type !== 'mentor_assignment' ? `
                            <button class="btn btn-sm btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="completeTaskDirectAction(${t.id})">Mark Done</button>
                        ` : ''}
                        <button class="btn btn-sm btn-outline" style="padding: 3px 8px; font-size: 11px;" onclick="openIdentityDetailByStudentId(${t.student_id})">View Profile</button>
                    </div>
                </td>
            </tr>`;
        }).join('');
    } catch (e) {
        tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: var(--danger);">Error loading staff queue: ${escapeHtml(e.message)}</td></tr>`;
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

// Auto-run initial search on tab load
document.addEventListener('DOMContentLoaded', () => {
    searchIdentities();
});
</script>
</body>
</html>
