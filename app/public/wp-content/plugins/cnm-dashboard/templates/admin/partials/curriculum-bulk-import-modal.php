<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Accessible Confirmation Modal -->
    <div id="cnm-confirm-modal" class="cnm-confirm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-confirm-modal-title" aria-describedby="cnm-confirm-modal-msg">
        <div class="cnm-confirm-modal-card">
            <h3 id="cnm-confirm-modal-title" class="cnm-confirm-modal-title">Confirm Action</h3>
            <p id="cnm-confirm-modal-msg" class="cnm-confirm-modal-msg"></p>
            <div class="cnm-u-flex cnm-u-justify-end cnm-s-g-10px">
                <button type="button" id="cnm-confirm-cancel-btn" class="cnm-cur-btn-secondary">Cancel</button>
                <button type="button" id="cnm-confirm-ok-btn" class="cnm-s-bg-danger-cta cnm-s-c-white cnm-s-b-none cnm-u-font-bold cnm-s-p-0-18px cnm-s-rad-8px cnm-s-fs-13px cnm-u-cursor-pointer">Delete</button>
            </div>
        </div>
    </div>

    <!-- Bulk CSV/JSON MCQ & Multi-Lecture Importer Modal -->
    <div id="cnm-bulk-import-modal" class="cnm-cur-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-bulk-import-modal-title">
        <div class="cnm-cur-modal-card is-wide is-gold cnm-s-maxw-860px cnm-s-w-95pct">
            <div class="cnm-cur-modal-head">
                <div>
                    <h3 id="cnm-bulk-import-modal-title" class="cnm-cur-panel-title">Bulk CSV / JSON Curriculum Importer</h3>
                    <p class="cnm-s-m-4px-0-0 cnm-s-fs-12px cnm-s-c-text-muted-ink-subtle">Validate balanced LaTeX ($...$), preview row-by-row errors, and idempotently commit MCQs or multi-lecture playlists.</p>
                </div>
                <button type="button" id="cnm-btn-close-bulk-import" class="cnm-cur-modal-close cnm-s-minw-44px cnm-u-minh-44" aria-label="Close Bulk Importer">&times;</button>
            </div>

            <div id="cnm-bulk-import-alert" class="cnm-cur-alert cnm-u-hidden" role="alert"></div>

            <?php
            $cnmStarterPackCsvUrl  = function_exists('plugins_url')
                ? plugins_url('assets/templates/cnm-bulk-mcq-starter-pack.csv', CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
                : '/wp-content/plugins/cnm-dashboard/assets/templates/cnm-bulk-mcq-starter-pack.csv';
            $cnmStarterPackJsonUrl = function_exists('plugins_url')
                ? plugins_url('assets/templates/cnm-bulk-mcq-starter-pack.json', CNM_DASHBOARD_DIR . 'cnm-dashboard.php')
                : '/wp-content/plugins/cnm-dashboard/assets/templates/cnm-bulk-mcq-starter-pack.json';
            ?>
            <div id="cnm-starter-pyq-pack-card" class="cnm-u-mt-3 cnm-s-p-12px-14px cnm-s-rad-10px cnm-s-b-1px-solid-border-subtle-rgba-255-255-255-2 cnm-s-bg-surface-elevated-rgba-255-255-255-0p04 cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-s-g-10px">
                <div class="cnm-s-fx-1-1-280px">
                    <strong class="cnm-s-fs-13px cnm-u-block">Vetted 64-Question High-Yield PYQ Starter Pack (2025/2026 Syllabus)</strong>
                    <span class="cnm-s-fs-12px cnm-s-c-text-muted-ink-subtle">Idempotently populates CBT Mocks (JEE Main &amp; NEET UG, 36 Qs each) + 34 canonical High-Yield chapter checkpoints across Physics, Chemistry, Maths &amp; Biology.</span>
                </div>
                <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-items-center">
                    <button type="button" id="cnm-btn-seed-starter-pyq-pack" class="cnm-cur-btn-primary cnm-u-minh-44 cnm-s-fs-12p5px">Load 64-Question High-Yield PYQ Starter Pack</button>
                    <a href="<?php echo esc_url($cnmStarterPackCsvUrl); ?>" download="cnm-bulk-mcq-starter-pack.csv" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-s-fs-12px cnm-u-iflex cnm-u-items-center cnm-s-td-none">Download 64-Q CSV</a>
                    <a href="<?php echo esc_url($cnmStarterPackJsonUrl); ?>" download="cnm-bulk-mcq-starter-pack.json" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-s-fs-12px cnm-u-iflex cnm-u-items-center cnm-s-td-none">Download 64-Q JSON</a>
                </div>
            </div>

            <form id="cnm-bulk-import-form" class="cnm-u-flex cnm-u-flex-col cnm-s-g-14px cnm-u-mt-3">
                <div class="cnm-u-grid cnm-s-gtc-rep-auto-fit-mm-180px-1fr cnm-u-gap-3">
                    <div>
                        <label for="cnm-bulk-import-type" class="cnm-cur-label">Import Mode</label>
                        <select id="cnm-bulk-import-type" class="cnm-cur-input cnm-u-minh-44">
                            <option value="mcq">Bulk MCQs / Numerical / PYQs</option>
                            <option value="lectures">Bulk Multi-Lecture Chapter Playlist</option>
                        </select>
                    </div>
                    <div>
                        <label for="cnm-bulk-import-format" class="cnm-cur-label">Payload Format</label>
                        <select id="cnm-bulk-import-format" class="cnm-cur-input cnm-u-minh-44">
                            <option value="auto">Auto-detect (CSV / JSON)</option>
                            <option value="csv">CSV (.csv)</option>
                            <option value="json">JSON (.json)</option>
                        </select>
                    </div>
                    <div>
                        <label for="cnm-bulk-import-course-id" class="cnm-cur-label">Default Course (Optional)</label>
                        <select id="cnm-bulk-import-course-id" class="cnm-cur-input cnm-u-minh-44">
                            <option value="">Auto-resolve from payload</option>
                            <?php foreach (($courses ?? []) as $cItem): ?>
                                <option value="<?php echo (int) ($cItem['id'] ?? 0); ?>">
                                    <?php echo esc_html('#' . (int) ($cItem['id'] ?? 0) . ' Â· ' . (string) ($cItem['title'] ?? 'Course')); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="cnm-bulk-import-lesson-id" class="cnm-cur-label">Target Lesson ID (MCQ Optional)</label>
                        <input type="number" id="cnm-bulk-import-lesson-id" class="cnm-cur-input cnm-u-minh-44" min="0" placeholder="e.g. 1204">
                    </div>
                </div>

                <div class="cnm-u-flex cnm-u-flex-wrap cnm-s-g-10px cnm-u-items-center cnm-u-justify-between">
                    <div class="cnm-u-flex cnm-u-items-center cnm-s-g-10px cnm-u-flex-wrap">
                        <label for="cnm-bulk-import-file" class="cnm-cur-label cnm-u-m-0">Load File (.csv / .json)</label>
                        <input type="file" id="cnm-bulk-import-file" accept=".csv,.json,text/csv,application/json" class="cnm-s-fs-12px">
                    </div>
                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-dl-template-csv" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-s-fs-12px">Download CSV Template</button>
                        <button type="button" id="cnm-btn-dl-template-json" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-s-fs-12px">Download JSON Template</button>
                    </div>
                </div>

                <div>
                    <label for="cnm-bulk-import-payload" class="cnm-cur-label">CSV or JSON Payload</label>
                    <textarea id="cnm-bulk-import-payload" class="cnm-cur-input cnm-s-ff-ui-monospace-sfmono-regular-menlo-consol cnm-s-fs-12px" rows="7" placeholder="Paste CSV rows or JSON array here, or load a file / sample template..."></textarea>
                </div>

                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-flex-wrap cnm-s-g-10px">
                    <label for="cnm-bulk-import-skip-invalid" class="cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-s-fs-12p5px cnm-u-cursor-pointer">
                        <input type="checkbox" id="cnm-bulk-import-skip-invalid" value="1">
                        <span>Skip invalid rows on commit (commit valid rows only)</span>
                    </label>
                    <div class="cnm-u-flex cnm-s-g-10px cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-bulk-preview" class="cnm-cur-btn-secondary cnm-u-minh-44">Run Dry-Run Preview</button>
                        <button type="submit" id="cnm-btn-bulk-commit" class="cnm-cur-btn-primary cnm-u-minh-44" disabled>Commit Validated Import</button>
                    </div>
                </div>
            </form>

            <!-- Dry-Run Preview Table -->
            <div id="cnm-bulk-preview-panel" class="cnm-u-hidden cnm-u-mt-4 cnm-s-bt-1px-solid-border-subtle-rgba-255-255-255 cnm-s-pt-14px">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-s-mb-10px cnm-u-flex-wrap cnm-u-gap-2">
                    <strong class="cnm-s-fs-13px">Dry-Run Validation Report</strong>
                    <span id="cnm-bulk-preview-summary" class="cnm-s-fs-12px cnm-u-font-bold"></span>
                </div>
                <div class="cnm-s-maxh-240px cnm-s-ovy-auto cnm-s-b-1px-solid-border-subtle-rgba-255-255-255 cnm-s-rad-8px">
                    <table class="cnm-u-w-full cnm-s-border-collapse-collapse cnm-s-fs-12px cnm-s-ta-left">
                        <thead>
                            <tr class="cnm-s-bb-1px-solid-border-subtle-rgba-255-255-255">
                                <th class="cnm-s-p-8px-10px">Row</th>
                                <th class="cnm-s-p-8px-10px">Status</th>
                                <th class="cnm-s-p-8px-10px">Summary</th>
                                <th class="cnm-s-p-8px-10px">Validation / LaTeX Notes</th>
                            </tr>
                        </thead>
                        <tbody id="cnm-bulk-preview-tbody"></tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- Non-Blocking Status Toast -->
    <div id="cnm-adm-toast" class="cnm-adm-toast" role="status" aria-live="polite"></div>
</div>
