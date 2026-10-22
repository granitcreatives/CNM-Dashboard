<?php
$file = 'C:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/css/app.css';
$content = file_get_contents($file);

$css = "\r\n\r\n/* ==========================================================================\r\n" .
"   CNM LMS Sprint 1: Course Catalogue & Lecture Player Styles\r\n" .
"   ========================================================================== */\r\n" .
".cnm-lms-catalogue-container, .cnm-lms-player-container {\r\n" .
"    display: flex;\r\n" .
"    flex-direction: column;\r\n" .
"    gap: 24px;\r\n" .
"    width: 100%;\r\n" .
"    max-width: 1200px;\r\n" .
"    margin: 0 auto;\r\n" .
"}\r\n\r\n" .
".cnm-courses-grid {\r\n" .
"    display: grid;\r\n" .
"    grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));\r\n" .
"    gap: 20px;\r\n" .
"}\r\n\r\n" .
".cnm-course-card {\r\n" .
"    display: flex;\r\n" .
"    flex-direction: column;\r\n" .
"    justify-content: space-between;\r\n" .
"    background: rgba(22, 27, 34, 0.7);\r\n" .
"    border: 1px solid rgba(255, 255, 255, 0.08);\r\n" .
"    border-radius: 14px;\r\n" .
"    padding: 24px;\r\n" .
"    backdrop-filter: blur(12px);\r\n" .
"    transition: transform 0.2s ease, border-color 0.2s ease;\r\n" .
"}\r\n\r\n" .
".cnm-course-card:hover {\r\n" .
"    transform: translateY(-2px);\r\n" .
"    border-color: rgba(99, 102, 241, 0.4);\r\n" .
"}\r\n\r\n" .
".cnm-course-card-header {\r\n" .
"    display: flex;\r\n" .
"    justify-content: space-between;\r\n" .
"    align-items: center;\r\n" .
"    margin-bottom: 14px;\r\n" .
"}\r\n\r\n" .
".cnm-course-title {\r\n" .
"    font-size: 1.25rem;\r\n" .
"    font-weight: 600;\r\n" .
"    color: #f1f5f9;\r\n" .
"    margin: 0 0 10px 0;\r\n" .
"}\r\n\r\n" .
".cnm-course-description {\r\n" .
"    font-size: 0.875rem;\r\n" .
"    color: #94a3b8;\r\n" .
"    line-height: 1.5;\r\n" .
"    margin-bottom: 18px;\r\n" .
"    flex-grow: 1;\r\n" .
"}\r\n\r\n" .
".cnm-course-progress-bar {\r\n" .
"    display: flex;\r\n" .
"    flex-direction: column;\r\n" .
"    gap: 6px;\r\n" .
"    margin-bottom: 18px;\r\n" .
"}\r\n\r\n" .
".cnm-progress-track {\r\n" .
"    height: 6px;\r\n" .
"    background: rgba(255, 255, 255, 0.08);\r\n" .
"    border-radius: 999px;\r\n" .
"    overflow: hidden;\r\n" .
"}\r\n\r\n" .
".cnm-progress-fill {\r\n" .
"    height: 100%;\r\n" .
"    background: linear-gradient(90deg, #6366f1, #38bdf8);\r\n" .
"    border-radius: 999px;\r\n" .
"    transition: width 0.3s ease;\r\n" .
"}\r\n\r\n" .
".cnm-progress-text {\r\n" .
"    font-size: 0.75rem;\r\n" .
"    color: #94a3b8;\r\n" .
"}\r\n\r\n" .
".cnm-resume-hero-card {\r\n" .
"    display: flex;\r\n" .
"    align-items: center;\r\n" .
"    gap: 20px;\r\n" .
"    background: linear-gradient(135deg, rgba(99, 102, 241, 0.15), rgba(56, 189, 248, 0.08));\r\n" .
"    border: 1px solid rgba(99, 102, 241, 0.3);\r\n" .
"    border-radius: 14px;\r\n" .
"    padding: 20px 24px;\r\n" .
"}\r\n\r\n" .
".cnm-resume-icon {\r\n" .
"    font-size: 1.8rem;\r\n" .
"    color: #38bdf8;\r\n" .
"}\r\n\r\n" .
".cnm-resume-details {\r\n" .
"    flex-grow: 1;\r\n" .
"}\r\n\r\n" .
".cnm-resume-title {\r\n" .
"    font-size: 1.15rem;\r\n" .
"    font-weight: 600;\r\n" .
"    color: #ffffff;\r\n" .
"    margin: 4px 0;\r\n" .
"}\r\n\r\n" .
".cnm-player-viewport-card {\r\n" .
"    background: #0f172a;\r\n" .
"    border-radius: 16px;\r\n" .
"    overflow: hidden;\r\n" .
"    border: 1px solid rgba(255, 255, 255, 0.1);\r\n" .
"}\r\n\r\n" .
".cnm-video-container {\r\n" .
"    position: relative;\r\n" .
"    width: 100%;\r\n" .
"    aspect-ratio: 16 / 9;\r\n" .
"    background: #020617;\r\n" .
"    display: flex;\r\n" .
"    flex-direction: column;\r\n" .
"    justify-content: flex-end;\r\n" .
"}\r\n\r\n" .
".cnm-video-placeholder {\r\n" .
"    position: absolute;\r\n" .
"    inset: 0;\r\n" .
"    display: flex;\r\n" .
"    flex-direction: column;\r\n" .
"    align-items: center;\r\n" .
"    justify-content: center;\r\n" .
"    cursor: pointer;\r\n" .
"}\r\n\r\n" .
".cnm-play-overlay {\r\n" .
"    display: flex;\r\n" .
"    flex-direction: column;\r\n" .
"    align-items: center;\r\n" .
"    gap: 8px;\r\n" .
"    padding: 16px 28px;\r\n" .
"    background: rgba(15, 23, 42, 0.85);\r\n" .
"    border: 1px solid rgba(255, 255, 255, 0.15);\r\n" .
"    border-radius: 50px;\r\n" .
"    backdrop-filter: blur(8px);\r\n" .
"    transition: transform 0.2s ease, background 0.2s ease;\r\n" .
"}\r\n\r\n" .
".cnm-play-overlay:hover {\r\n" .
"    transform: scale(1.05);\r\n" .
"    background: rgba(99, 102, 241, 0.9);\r\n" .
"}\r\n\r\n" .
".cnm-player-media-badge {\r\n" .
"    position: absolute;\r\n" .
"    top: 16px;\r\n" .
"    right: 16px;\r\n" .
"    padding: 6px 12px;\r\n" .
"    background: rgba(0, 0, 0, 0.7);\r\n" .
"    border-radius: 6px;\r\n" .
"    font-size: 0.75rem;\r\n" .
"    color: #94a3b8;\r\n" .
"}\r\n\r\n" .
".cnm-player-controls-bar {\r\n" .
"    position: relative;\r\n" .
"    z-index: 2;\r\n" .
"    background: rgba(15, 23, 42, 0.9);\r\n" .
"    padding: 10px 16px;\r\n" .
"    border-top: 1px solid rgba(255, 255, 255, 0.08);\r\n" .
"}\r\n\r\n" .
".cnm-player-progress-track {\r\n" .
"    height: 4px;\r\n" .
"    background: rgba(255, 255, 255, 0.15);\r\n" .
"    border-radius: 2px;\r\n" .
"    cursor: pointer;\r\n" .
"    margin-bottom: 8px;\r\n" .
"}\r\n\r\n" .
".cnm-player-progress-fill {\r\n" .
"    height: 100%;\r\n" .
"    background: #6366f1;\r\n" .
"    border-radius: 2px;\r\n" .
"}\r\n\r\n" .
".cnm-player-controls-row {\r\n" .
"    display: flex;\r\n" .
"    align-items: center;\r\n" .
"    justify-content: space-between;\r\n" .
"}\r\n\r\n" .
".cnm-telemetry-notice {\r\n" .
"    margin-top: 14px;\r\n" .
"    padding: 10px 14px;\r\n" .
"    background: rgba(255, 255, 255, 0.03);\r\n" .
"    border-left: 3px solid #6366f1;\r\n" .
"    border-radius: 0 6px 6px 0;\r\n" .
"    color: #94a3b8;\r\n" .
"}\r\n\r\n" .
".cnm-lesson-nav-footer {\r\n" .
"    display: flex;\r\n" .
"    justify-content: space-between;\r\n" .
"    align-items: center;\r\n" .
"    margin-top: 10px;\r\n" .
"}\r\n";

if (strpos($content, "\r\n") === false) {
    $css = str_replace("\r\n", "\n", $css);
}

$content .= $css;
file_put_contents($file, $content);
echo "Successfully appended LMS CSS\n";
