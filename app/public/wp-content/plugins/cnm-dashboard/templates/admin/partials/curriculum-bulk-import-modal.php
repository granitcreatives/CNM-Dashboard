<?php if (!defined('ABSPATH')) { exit; } ?>
    <!-- Accessible Confirmation Modal -->
    <div id="cnm-confirm-modal" class="cnm-confirm-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="cnm-confirm-modal-title" aria-describedby="cnm-confirm-modal-msg">
        <div class="cnm-confirm-modal-card">
            <h3 id="cnm-confirm-modal-title" class="cnm-confirm-modal-title">Confirm Action</h3>
            <p id="cnm-confirm-modal-msg" class="cnm-confirm-modal-msg"></p>
            <div class="cnm-u-flex cnm-u-justify-end cnm-u-xa6798b">
                <button type="button" id="cnm-confirm-cancel-btn" class="cnm-cur-btn-secondary">Cancel</button>
                <button type="button" id="cnm-confirm-ok-btn" class="cnm-u-xe51076 cnm-u-xbbd2b8 cnm-u-x067d8a cnm-u-font-bold cnm-u-x3565df cnm-u-x76ed9a cnm-u-xeefff2 cnm-u-x8410c9">Delete</button>
            </div>
        </div>
    </div>

    <!-- Bulk CSV/JSON MCQ & Multi-Lecture Importer Modal -->
    <div id="cnm-bulk-import-modal" class="cnm-cur-modal-backdrop cnm-u-hidden" role="dialog" aria-modal="true" aria-labelledby="cnm-bulk-import-modal-title">
        <div class="cnm-cur-modal-card is-wide is-gold cnm-u-x843341 cnm-u-xa77731">
            <div class="cnm-cur-modal-head">
                <div>
                    <h3 id="cnm-bulk-import-modal-title" class="cnm-cur-panel-title">Bulk CSV / JSON Curriculum Importer</h3>
                    <p class="cnm-u-x6c63b4 cnm-u-x7a4594 cnm-u-x9f4ac9">Validate balanced LaTeX ($...$), preview row-by-row errors, and idempotently commit MCQs or multi-lecture playlists.</p>
                </div>
                <button type="button" id="cnm-btn-close-bulk-import" class="cnm-cur-modal-close cnm-u-x121dd7 cnm-u-minh-44" aria-label="Close Bulk Importer">&times;</button>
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
            <div id="cnm-starter-pyq-pack-card" class="cnm-u-mt-3 cnm-u-x3ba727 cnm-u-x420aab cnm-u-xfd0373 cnm-u-xa2e2bc cnm-u-flex cnm-u-flex-wrap cnm-u-items-center cnm-u-justify-between cnm-u-xa6798b">
                <div class="cnm-u-xaa878b">
                    <strong class="cnm-u-xeefff2 cnm-u-block">Vetted 64-Question High-Yield PYQ Starter Pack (2025/2026 Syllabus)</strong>
                    <span class="cnm-u-x7a4594 cnm-u-x9f4ac9">Idempotently populates CBT Mocks (JEE Main &amp; NEET UG, 36 Qs each) + 34 canonical High-Yield chapter checkpoints across Physics, Chemistry, Maths &amp; Biology.</span>
                </div>
                <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-gap-2 cnm-u-items-center">
                    <button type="button" id="cnm-btn-seed-starter-pyq-pack" class="cnm-cur-btn-primary cnm-u-minh-44 cnm-u-xad2a2a">Load 64-Question High-Yield PYQ Starter Pack</button>
                    <a href="<?php echo esc_url($cnmStarterPackCsvUrl); ?>" download="cnm-bulk-mcq-starter-pack.csv" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-u-x7a4594 cnm-u-iflex cnm-u-items-center cnm-u-xbc605c">Download 64-Q CSV</a>
                    <a href="<?php echo esc_url($cnmStarterPackJsonUrl); ?>" download="cnm-bulk-mcq-starter-pack.json" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-u-x7a4594 cnm-u-iflex cnm-u-items-center cnm-u-xbc605c">Download 64-Q JSON</a>
                </div>
            </div>

            <form id="cnm-bulk-import-form" class="cnm-u-flex cnm-u-flex-col cnm-u-x1e4e71 cnm-u-mt-3">
                <div class="cnm-u-grid cnm-u-xa393f4 cnm-u-gap-3">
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

                <div class="cnm-u-flex cnm-u-flex-wrap cnm-u-xa6798b cnm-u-items-center cnm-u-justify-between">
                    <div class="cnm-u-flex cnm-u-items-center cnm-u-xa6798b cnm-u-flex-wrap">
                        <label for="cnm-bulk-import-file" class="cnm-cur-label cnm-u-m-0">Load File (.csv / .json)</label>
                        <input type="file" id="cnm-bulk-import-file" accept=".csv,.json,text/csv,application/json" class="cnm-u-x7a4594">
                    </div>
                    <div class="cnm-u-flex cnm-u-gap-2 cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-dl-template-csv" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-u-x7a4594">Download CSV Template</button>
                        <button type="button" id="cnm-btn-dl-template-json" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-u-x7a4594">Download JSON Template</button>
                    </div>
                </div>

                <div>
                    <label for="cnm-bulk-import-payload" class="cnm-cur-label">CSV or JSON Payload</label>
                    <textarea id="cnm-bulk-import-payload" class="cnm-cur-input cnm-u-x55025f cnm-u-x7a4594" rows="7" placeholder="Paste CSV rows or JSON array here, or load a file / sample template..."></textarea>
                </div>

                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-flex-wrap cnm-u-xa6798b">
                    <label for="cnm-bulk-import-skip-invalid" class="cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-u-xad2a2a cnm-u-x8410c9">
                        <input type="checkbox" id="cnm-bulk-import-skip-invalid" value="1">
                        <span>Skip invalid rows on commit (commit valid rows only)</span>
                    </label>
                    <div class="cnm-u-flex cnm-u-xa6798b cnm-u-flex-wrap">
                        <button type="button" id="cnm-btn-bulk-preview" class="cnm-cur-btn-secondary cnm-u-minh-44">Run Dry-Run Preview</button>
                        <button type="submit" id="cnm-btn-bulk-commit" class="cnm-cur-btn-primary cnm-u-minh-44" disabled>Commit Validated Import</button>
                    </div>
                </div>
            </form>

            <!-- Dry-Run Preview Table -->
            <div id="cnm-bulk-preview-panel" class="cnm-u-hidden cnm-u-mt-4 cnm-u-x4b9e68 cnm-u-xcd6488">
                <div class="cnm-u-flex cnm-u-items-center cnm-u-justify-between cnm-u-x2d98ad cnm-u-flex-wrap cnm-u-gap-2">
                    <strong class="cnm-u-xeefff2">Dry-Run Validation Report</strong>
                    <span id="cnm-bulk-preview-summary" class="cnm-u-x7a4594 cnm-u-font-bold"></span>
                </div>
                <div class="cnm-u-x06f7f1 cnm-u-xdb6e0e cnm-u-x34b9ad cnm-u-x76ed9a">
                    <table class="cnm-u-w-full cnm-u-x57b942 cnm-u-x7a4594 cnm-u-x26cef2">
                        <thead>
                            <tr class="cnm-u-xc83611">
                                <th class="cnm-u-x24a4ec">Row</th>
                                <th class="cnm-u-x24a4ec">Status</th>
                                <th class="cnm-u-x24a4ec">Summary</th>
                                <th class="cnm-u-x24a4ec">Validation / LaTeX Notes</th>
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
