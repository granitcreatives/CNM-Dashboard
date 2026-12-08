<?php
/**
 * Partial: CRM Identity Lookup & Workbook Import Preview Tabs.
 */

if (!defined('ABSPATH')) {
    exit;
}
?>
<!-- TAB 1: IDENTITY LOOKUP & DIRECTORY -->
<div id="tab-lookup" class="tab-content active">
    <div class="card">
        <h2 class="card-title">Search Unified Directory</h2>
        <div class="form-row">
            <div class="form-group cnm-flex-2">
                <label class="form-label" for="lookupQuery">Search Query (Unified ID, Name, Email, Phone, Lead ID, WP User ID)</label>
                <input type="text" id="lookupQuery" class="input-text" placeholder="e.g. CNM-STD-0096, 9811122233, Aarav, student@example.com">
            </div>
            <div class="form-group cnm-flex-1">
                <label class="form-label" for="lookupType">Identity Type</label>
                <select id="lookupType" aria-label="Identity Type" class="select-input">
                    <option value="">All Types</option>
                    <option value="student">Student</option>
                    <option value="parent">Parent</option>
                    <option value="lead">Lead</option>
                </select>
            </div>
            <div class="form-group cnm-flex-1">
                <label class="form-label" for="lookupStatus">Status</label>
                <select id="lookupStatus" aria-label="Status" class="select-input">
                    <option value="">All Statuses</option>
                    <option value="lead">Lead</option>
                    <option value="active">Active</option>
                    <option value="enrolled">Enrolled</option>
                </select>
            </div>
            <button type="button" class="btn btn-gold" onclick="searchIdentities()">Search Directory</button>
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
                    <tr><td colspan="10" class="cnm-u-text-center cnm-text-muted">No identities found. Run a search above.</td></tr>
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
            <div class="form-group cnm-flex-2">
                <label class="form-label" for="workbookFile">Select Workbook File (.xlsx or .csv)</label>
                <input type="file" id="workbookFile" class="input-text" accept=".xlsx,.csv">
            </div>
            <button type="button" class="btn btn-gold" id="btnPreview" onclick="generatePreview()">Generate Import Preview</button>
        </div>
    </div>

    <!-- Preview Results Container -->
    <div id="previewContainer" class="cnm-u-hidden">
        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-label">Total Rows</div>
                <div class="stat-value" id="statTotalRows">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">New Leads</div>
                <div class="stat-value cnm-text-success" id="statNewLeads">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Confirmed Matches</div>
                <div class="stat-value cnm-text-info" id="statMatches">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Duplicates</div>
                <div class="stat-value cnm-text-muted" id="statDuplicates">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Ambiguous Conflicts</div>
                <div class="stat-value cnm-text-warning" id="statConflicts">0</div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Ignored Blank / Sample</div>
                <div class="stat-value cnm-text-muted" id="statIgnored">0</div>
            </div>
        </div>

        <!-- Conflict Resolution Section -->
        <div class="card cnm-u-hidden" id="conflictsSection">
            <h2 class="card-title cnm-text-warning">Ambiguous Matches Requiring Explicit Human Resolution</h2>
            <div class="alert alert-warning">
                The following rows have potential matches in the database that cannot be safely resolved automatically.
                Select an explicit action for each conflicting record before proceeding to import.
            </div>
            <div id="conflictsList"></div>
        </div>

        <!-- Import Action Bar -->
        <div class="card cnm-u-flex cnm-u-justify-between cnm-u-items-center">
            <div>
                <span id="batchInfo" class="cnm-fs-md cnm-text-muted"></span>
            </div>
            <button type="button" class="btn btn-gold" id="btnCommit" onclick="commitImport()">Commit Import (Execute)</button>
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
