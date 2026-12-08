<?php if (!defined('ABSPATH')) { exit; } ?>
    <?php
    $pilotReadiness = null;
    if (class_exists(\CNM\Dashboard\Services\Curriculum\PilotReadinessService::class)) {
        try {
            $pilotSvc = new \CNM\Dashboard\Services\Curriculum\PilotReadinessService();
            $pilotReadiness = $pilotSvc->getReadinessReport();
        } catch (\Throwable $e) {
            $pilotReadiness = null;
        }
    }
    $prPilotTotal   = (int) ($pilotReadiness['pilot_chapters'] ?? 35);
    $prCanonTotal   = (int) ($pilotReadiness['total_canonical_chapters'] ?? 116);
    $prVideos       = (int) ($pilotReadiness['real_hd_videos'] ?? 0);
    $prPdfs         = (int) ($pilotReadiness['study_pdfs_on_disk'] ?? 0);
    $prFormulas     = (int) ($pilotReadiness['formula_sheets_ready'] ?? 0);
    $prHandbooks    = (int) ($pilotReadiness['handbook_notes_ready'] ?? 0);
    $prFormHbReady  = min($prFormulas, $prHandbooks);
    $prCheckpoints  = (int) ($pilotReadiness['checkpoint_mcqs_ready'] ?? 0);
    $prMcqTotal     = (int) ($pilotReadiness['checkpoint_mcqs_total'] ?? 0);
    $prCbtTotal     = (int) ($pilotReadiness['cbt_questions_ready'] ?? 0);
    $prPdfKb        = (float) ($pilotReadiness['total_pdf_kb_on_disk'] ?? 0.0);
    $prCloudStatus  = is_array($pilotReadiness['cloud_hls_provider_status'] ?? null) ? $pilotReadiness['cloud_hls_provider_status'] : [];
    $prCloudLabel   = (string) ($prCloudStatus['label'] ?? 'Local Fixture Fallback');
    $prCloudReady   = !empty($prCloudStatus['cloud_ready']);
    $prBySubject    = is_array($pilotReadiness['by_subject'] ?? null) ? $pilotReadiness['by_subject'] : [];
    $prLessons      = is_array($pilotReadiness['pilot_lessons'] ?? null) ? $pilotReadiness['pilot_lessons'] : [];
    $prPct          = static function (int $n, int $d): int {
        return $d > 0 ? (int) round(min(100, max(0, ($n / $d) * 100))) : 0;
    };
    $prPctVideos    = $prPct($prVideos, $prPilotTotal);
    $prPctPdfs      = $prPct($prPdfs, $prPilotTotal);
    $prPctFormHb    = $prPct($prFormHbReady, $prPilotTotal);
    $prPctCheck     = $prPct($prCheckpoints, $prPilotTotal);
    ?>
    <!-- Honest Pilot 35-Chapter Content Readiness Card (M13 / M20 / M30) -->
    <section id="cnmPilotReadinessCard" aria-label="Pilot 35-Chapter Content Readiness Dashboard">
        <div class="cnm-pr-header">
            <div>
                <div class="cnm-pr-eyebrow">Pilot Content Readiness &middot; Honest Production Audit (M13 / M20 / M30)</div>
                <h2 class="cnm-pr-title">35 High-Yield Pilot Chapters Across Canonical RECONNECT (#1907&ndash;#1910)</h2>
                <p class="cnm-pr-sub" id="cnm-pr-subtitle">
                    <?php echo esc_html($prPilotTotal . ' High-Yield pilot chapters audited out of ' . $prCanonTotal . ' canonical chapters Â· Cloud HLS Driver: ' . $prCloudLabel . ($prCloudReady ? ' (Live)' : ' (Awaiting Cloud Keys)')); ?>
                </p>
            </div>
            <div class="cnm-pr-actions">
                <button type="button" id="cnm-btn-provision-pilot-packs" class="cnm-cur-btn-primary cnm-u-minh-44 cnm-s-fs-12p5px">
                    Provision 35 Pilot Study PDFs &amp; Formulas
                </button>
                <button type="button" id="cnm-btn-refresh-pilot-readiness" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-s-fs-12px">
                    Refresh Audit
                </button>
            </div>
        </div>

        <div class="cnm-pr-bars-grid">
            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">HD Video Lectures (Cloud HLS)</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-videos"><?php echo (int) $prVideos; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="HD Video Lectures readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctVideos; ?>">
                    <div class="cnm-pr-fill is-amber" id="cnm-pr-bar-videos" style="width: <?php echo (int) $prPctVideos; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-videos">
                    <?php echo $prVideos === 0 ? 'Honest status: 0 real HD videos uploaded yet (sample_lecture.mp4 fixture excluded).' : esc_html($prVideos . ' real non-fixture HD videos verified.'); ?>
                </div>
            </div>

            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">Theory &amp; Formula PDFs</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-pdfs"><?php echo (int) $prPdfs; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="Theory and Formula PDFs readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctPdfs; ?>">
                    <div class="cnm-pr-fill is-emerald" id="cnm-pr-bar-pdfs" style="width: <?php echo (int) $prPctPdfs; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-pdfs">
                    <?php echo esc_html(sprintf('Verified %%PDF-1.4 on disk (>1 KB) Â· %.1f KB total across pilot chapters.', $prPdfKb)); ?>
                </div>
            </div>

            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">Formula &amp; Handbook Cards</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-formulas"><?php echo (int) $prFormHbReady; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="Formula and Handbook Cards readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctFormHb; ?>">
                    <div class="cnm-pr-fill is-sky" id="cnm-pr-bar-formulas" style="width: <?php echo (int) $prPctFormHb; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-formulas">
                    <?php echo esc_html($prFormulas . ' formula sheets Â· ' . $prHandbooks . ' structured handbooks ready for students.'); ?>
                </div>
            </div>

            <div class="cnm-pr-metric">
                <div class="cnm-pr-metric-top">
                    <span class="cnm-pr-metric-label">Vetted PYQ Checkpoints</span>
                    <span class="cnm-pr-metric-val" id="cnm-pr-val-checkpoints"><?php echo (int) $prCheckpoints; ?> / <?php echo (int) $prPilotTotal; ?></span>
                </div>
                <div class="cnm-pr-track" role="progressbar" aria-label="Vetted PYQ Checkpoints readiness" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int) $prPctCheck; ?>">
                    <div class="cnm-pr-fill is-violet" id="cnm-pr-bar-checkpoints" style="width: <?php echo (int) $prPctCheck; ?>%;"></div>
                </div>
                <div class="cnm-pr-metric-note" id="cnm-pr-note-checkpoints">
                    <?php echo esc_html($prMcqTotal . ' published chapter checkpoint MCQs Â· ' . $prCbtTotal . ' CBT bank questions live.'); ?>
                </div>
            </div>
        </div>

        <div class="cnm-pr-footer">
            <div class="cnm-pr-subj-strip" id="cnm-pr-subject-strip">
                <?php foreach ($prBySubject as $subRow): ?>
                    <span class="cnm-pr-subj-pill">
                        <?php echo esc_html((string) ($subRow['subject'] ?? '') . ': PDF ' . (int) ($subRow['study_pdfs_on_disk'] ?? 0) . '/' . (int) ($subRow['pilot_chapters'] ?? 0) . ' Â· HD ' . (int) ($subRow['real_hd_videos'] ?? 0) . '/' . (int) ($subRow['pilot_chapters'] ?? 0)); ?>
                    </span>
                <?php endforeach; ?>
            </div>

            <div class="cnm-pr-hls-row">
                <label for="cnm-pilot-hls-lesson-select" class="screen-reader-text">Select Pilot Chapter for Direct Cloud HLS Upload</label>
                <select id="cnm-pilot-hls-lesson-select" class="cnm-adm-select cnm-u-minh-44 cnm-s-maxw-260px cnm-s-fs-12px">
                    <?php if (!empty($prLessons)): ?>
                        <?php foreach ($prLessons as $pl): ?>
                            <option value="<?php echo (int) ($pl['lesson_id'] ?? 0); ?>">
                                <?php echo esc_html((string) ($pl['subject'] ?? '') . ' â€” ' . (string) ($pl['chapter'] ?? '')); ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="0">No pilot lessons loaded</option>
                    <?php endif; ?>
                </select>
                <button type="button" id="cnm-btn-pilot-cloud-hls-upload" class="cnm-cur-btn-secondary cnm-u-minh-44 cnm-s-fs-12p5px">
                    Direct Cloud HLS Upload
                </button>
            </div>
        </div>

        <div id="cnm-pilot-hls-status-box" role="status" aria-live="polite"></div>
    </section>

    <!-- Collapsible Server Upload & Delivery Capability Readout -->
    <details id="cnm-admin-upload-capabilities-banner" class="cnm-adm-limits-details">
        <summary class="cnm-adm-limits-summary">
            <span class="cnm-u-iflex cnm-u-items-center cnm-u-gap-2 cnm-u-flex-wrap">
                <strong class="cnm-adm-limits-title">Server Upload Limits &amp; Media Delivery</strong>
                <span class="cnm-adm-limits-meta">(.mp4 up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB &middot; .vtt 5MB &middot; Visuals 10MB &middot; PDF 25MB)</span>
            </span>
            <span class="cnm-adm-limits-status">Protected HTTP Byte-Range Delivery Active &#9662;</span>
        </summary>
        <div class="cnm-adm-limits-body">
            <span>Lecture Video: <code>.mp4</code> (up to <?php echo esc_html((string) $uploadLimits['max_video_mb']); ?>MB; PHP <code>upload_max_filesize=<?php echo esc_html((string) $uploadLimits['php_upload_max_filesize']); ?></code>, Nginx <code><?php echo esc_html((string) $uploadLimits['nginx_client_max_body_size']); ?></code>)</span>
            <span>&bull;</span>
            <span>Captions: <code>.vtt</code> (max <?php echo esc_html((string) $uploadLimits['max_captions_mb']); ?>MB)</span>
            <span>&bull;</span>
            <span>Concept Visuals: <code>.svg, .png, .jpg, .webp</code> (max <?php echo esc_html((string) $uploadLimits['max_visual_mb']); ?>MB)</span>
            <span>&bull;</span>
            <span>Supplement PDFs: <code>.pdf</code> (max <?php echo esc_html((string) $uploadLimits['max_pdf_mb']); ?>MB)</span>
        </div>
    </details>

