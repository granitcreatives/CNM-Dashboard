# CNM LMS: REFOCUS Home (`Overview`) Delivery & Source/Visual Review Package Report

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Active Plugin**: `app/public/wp-content/plugins/cnm-dashboard`  
**Active Site URL**: `http://cnm-student-dashboard.local`  
**Branch**: `feat/connected-refocus-planning-journey`  
**Preceding Baseline Commit**: `38ccbbd` (`docs(mentoring): record commit 1bdadbc in CNM_EXECUTION_BASELINE.md`)  
**Core Implementation Commit**: `ea620cf` (`feat(refocus-home): implement REFOCUS Home (Overview) page and verification suites`; recorded in `9412cb6`)  
**Integration Closure Commit**: `1731a74` (`fix(refocus-home): resolve Mock Autopsy access, Strategy Sessions labelling, and legacy chapter ratings`)  
**Theme & Presentation Commit**: Latest commit on `feat/connected-refocus-planning-journey` (scoped navy-and-gold `refocus-theme.css`, bundled local `Inter` variable font, shortened copy & accessible disclosures, honest `v2025.1` planning-model weightage disclosure, refreshed 6 PNG screenshots)  
**Status**: `Implemented; Local tests reported passing; source/visual review pending.`  
**Date**: 2026-10-29  

---

## 1. Scope & Architectural Summary

This bounded delivery implements and packages **REFOCUS Home (`Overview`) only**:
- **Primary Web Route**: `GET /dashboard/refocus` ([`RefocusHomeController::showHomeWeb()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/RefocusHomeController.php))
- **Read-Only View-Model Endpoint**: `GET /wp-json/cnm-dashboard/v1/refocus/home` ([`RefocusHomeController::getHomeData()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/RefocusHomeController.php))
- **Authoritative Server Read-Model**: [`RefocusHomeService::getHomeViewModel()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php)
- **Scoped Navy-and-Gold Theme & Responsive Template**: [`assets/css/refocus-theme.css`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-theme.css), [`assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2), and [`templates/dashboard/refocus/home.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/home.php)

### Strict Scope Preservation
- **Rank Snapshot**: Remains a separate tool (`#refocus-rank-snapshot`) and is neither rebuilt nor embedded into Home.
- **Canonical Planner Store**: Reuses `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`) with **zero parallel task stores** and **zero database mutations on page load** (verified across `wp_cnm_universal_tool_states`, `wp_cnm_focus_sessions`, `wp_cnm_win_vault`, `wp_cnm_review_items`, `wp_cnm_test_scores`, and `wp_usermeta`).
- **Preserved Routes & Saved Links**: `/dashboard#plan`, `/dashboard?refocus_tab=week#plan`, `/dashboard?refocus_tab=review#plan`, `/dashboard#today`, `/dashboard#revision`, `/dashboard#refocus` (Focus Block), `/dashboard#refocus-autopsy`, legacy `/dashboard#rise-autopsy`, and `/dashboard/courses/*` continue reaching their intended tools without regression.
- **Other Phases Untouched**: Mentor / Tutor Workflows (`1bdadbc`), REINFORCE (`5602120`), and Chapter Workspace (`561e2cb`) remain intact; REWIRE / RISE Integration has not started.

---

## 2. Program Navigation & Destination Mapping

| Group | Navigation Label | Real Destination | Unentitled / Unpublished Behaviour |
| :--- | :--- | :--- | :--- |
| *(Standalone above groups)* | **Overview** | `/dashboard/refocus` | Active (`aria-current="page"`); redirects anonymous visitors to `/login` (`401` on REST) and returns `403` when unentitled to `refocus` |
| **ASSESS & PLAN** | Rank Snapshot | `/dashboard#refocus-rank-snapshot` | Enabled for REFOCUS students |
| **ASSESS & PLAN** | 90-Day Blueprint | `/dashboard#refocus-blueprint` | Enabled for REFOCUS students |
| **ASSESS & PLAN** | Weekly Planner | `/dashboard?refocus_tab=week#plan` | Enabled for REFOCUS students |
| **EXECUTE** | Daily Missions | `/dashboard#refocus-daily-missions` | Enabled for REFOCUS students (100% mission count & minute parity with Home) |
| **EXECUTE** | Focus Blocks | `/dashboard#refocus` | Enabled for REFOCUS students (`focus-block.php`, accepting `?focus_task_id={id}&return_to=refocus_home` without auto-starting timers) |
| **REVIEW & IMPROVE** | Mock Autopsy | `/dashboard#refocus-autopsy` *(plus `#rise-autopsy` alias)* | Enabled for all REFOCUS-entitled students without requiring RISE purchase; student test-evidence logging/inspection at `/tests/add`, `/tests/history`, `/tests/{id}` enforces student ownership |
| **REVIEW & IMPROVE** | Weekly Review | `/dashboard?refocus_tab=review#plan` | Enabled for REFOCUS students |
| **REVIEW & IMPROVE** | Strategy Sessions | Dynamic by real published REFOCUS content: `Strategy Lessons` (`/dashboard/courses/{id}`) and/or `Strategy Sessions (Live)` (`/dashboard/live-sessions`) | Shows honest disabled `Strategy Sessions` (`Unavailable` badge, no fake link) when neither taught REFOCUS lessons nor scheduled/recorded REFOCUS live webinars exist |
| **REVIEW & IMPROVE** | Progress & Wins | `/dashboard#refocus-win-vault` | Enabled for REFOCUS students |
| *(Workspace return)* | Back to Main Workspace | `/dashboard#today` | Present in left rail and header |

---

## 3. Resolution of the Three Integration Questions

### Question 1 — Mock Autopsy Access Policy, Dependencies & Underlying Test Evidence

1. **Inspection Findings**:
   - In [`AccessPolicy.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Access/AccessPolicy.php), `'mock_autopsy'` is already mapped to `AccessPolicy::PRODUCT_REFOCUS` (`'refocus'`).
   - All eight `/mock-autopsy/*` REST routes in [`routes/web.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/routes/web.php) use `ProductAccessMiddleware:refocus`, [`MockAutopsyController`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/Tools/MockAutopsyController.php) checks `$this->accessPolicy->canAccessTool($studentId, 'mock_autopsy')`, and [`MockAutopsyRepository`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/MockAutopsyRepository.php) queries `wp_cnm_test_scores` strictly scoped by `WHERE score_id = %d AND student_id = %d`.
   - **Three narrow integration gaps were identified and fixed**:
     1. **Underlying Student Test Evidence Routes**: In [`TestManagementModule.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/TestManagement/TestManagementModule.php), `/tests/add` (`GET`/`POST`), `/tests/history` (`GET`), and `/tests/{id}` (`GET`) previously attached `ProductAccessMiddleware::class . ':rise'`, blocking REFOCUS-only students with `HTTP 403` before reaching [`TestController::checkAccess()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/TestManagement/Controllers/TestController.php) (even though `TestController::checkAccess()` already explicitly authorised `canAccessTool($userId, 'readiness_meter') || canAccessTool($userId, 'mock_autopsy')`).
     2. **Legacy `#rise-autopsy` Hash Alias**: [`assets/js/app.js`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js) listed `'refocus-autopsy'` in `ALLOWED_ROUTES`, so saved or legacy `#rise-autopsy` bookmarks fell back to `'today'`.
     3. **Dashboard Shell Server Gating**: [`templates/dashboard/overview.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php) and [`templates/dashboard/student-shell.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/student-shell.php) rendered `#page-refocus-autopsy` without checking `$showRefocus`.
2. **Narrow Corrections Implemented & Tested (`1731a74`)**:
   - [`ProductAccessMiddleware.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Routing/Middleware/ProductAccessMiddleware.php): Extended `handle(Request $request, callable $next, string ...$args)` to accept comma-separated product codes (`:rise,refocus`), granting passage when `hasProductAccess()` holds for any listed product and returning `403` otherwise.
   - [`TestManagementModule.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/TestManagement/TestManagementModule.php): Updated `/tests/add`, `/tests/history`, and `/tests/{id}` to `ProductAccessMiddleware::class . ':rise,refocus'`. Inside `TestController`, `checkAccess()` enforces `readiness_meter || mock_autopsy`, blocks parent writes (`addTestForm` / `submitTest` → `403`), and `viewTest()` enforces `(int) $attempt->studentId !== $targetStudentId` → `403`.
   - [`assets/js/app.js`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js): Added `'rise-autopsy'` to `ALLOWED_ROUTES` and mapped `targetId === 'rise-autopsy'` → `'refocus-autopsy'` in `normalizeTargetId()`.
   - [`templates/dashboard/overview.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php) & [`templates/dashboard/student-shell.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/student-shell.php): Server-gated `#page-refocus-autopsy` on `$showRefocus`.
   - [`RefocusHomeService.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php): Routes `Mock Autopsy` to `/dashboard#refocus-autopsy` (`available = true` for all REFOCUS students).
   - **RISE Features Strictly Preserved**: REFOCUS-only students are **never** granted `rise` entitlement; `exam_readiness`, `brain_dump`, `fear_deconstructor`, `panic_detector`, and `rise_card` remain `false` (`403`), verified in `RefocusHomeTest.php` and `RefocusHomeBrowserTest.js`.

---

### Question 2 — Strategy Sessions Destination Audit, Labelling & Honest Availability

1. **Inspection Findings (Code + Live Local Database)**:
   - `/dashboard/live-sessions` (`#page-live-sessions`, [`templates/live-sessions/student-list.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/live-sessions/student-list.php), backed by `wp_cnm_live_sessions`) is a **scheduled live webinar / masterclass meeting listing** (Zoom / Google Meet / custom join links and optional post-session `recording_url` links), **not** a recorded taught strategy-lesson catalogue.
   - Taught course/lesson catalogues live in `/dashboard/courses/{id}` and `/dashboard/courses/lesson/{id}` (`wp_cnm_courses` + `wp_cnm_course_lessons` filtered by `product_code = 'refocus'`).
   - **Current Non-Fixture Live Database State**:
     - `wp_cnm_courses` (`product_code = 'refocus'`, `is_test_fixture = 0`): 1 published course (`id = 5`, `Thermodynamics Vertical Slice`) containing **0 lessons** (`wp_cnm_course_lessons` count = `0`; the remaining 3 `product_code = 'refocus'` rows are Sprint 0 test fixtures with `is_test_fixture = 1`).
     - `wp_cnm_live_sessions` (`program_slug = 'refocus'`): **0 non-fixture rows** (`LiveSessionRepository::listSessions(['program_slug' => 'refocus'])` also SQL-matches `OR program_slug = 'all'`, so strict `program_slug === 'refocus'` filtering is required).
2. **Implemented Separation & Honest Availability (`1731a74`)**:
   - [`RefocusHomeService::inspectRefocusStrategyDestinations()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php) inspects both sources independently:
     - **Taught REFOCUS Strategy Lessons**: Published non-fixture `wp_cnm_courses` (`product_code = 'refocus'`, `is_test_fixture = 0`) joined with published `wp_cnm_course_lessons`.
     - **Scheduled / Recorded REFOCUS Live Webinars**: Published `wp_cnm_live_sessions` with `strtolower($program_slug) === 'refocus'` where either `end_time_utc >= now` (scheduled/live) or `recording_url !== ''` (recorded live webinar).
   - **Program Navigation (`REVIEW & IMPROVE`)**:
     - Both taught lessons & live webinars exist → renders **two distinct items**: `Strategy Lessons` (`/dashboard/courses/{id}`) and `Strategy Sessions (Live)` (`/dashboard/live-sessions`).
     - Only taught lessons exist → `Strategy Sessions · Lessons` (`/dashboard/courses/{id}`).
     - Only live webinars exist → `Strategy Sessions (Live)` (`/dashboard/live-sessions`).
     - Neither exists → disabled `Strategy Sessions` item with `Unavailable` badge (`No taught REFOCUS strategy lessons or live REFOCUS sessions are published yet`) and no misleading link to `/dashboard/live-sessions`.
   - **Home Guidance Card (`buildGuidanceCard`)**:
     - Priority 1: Authorised assigned-mentor feedback (`Mentor Guidance`, omitted for parent views).
     - Priority 2: Published taught REFOCUS strategy lesson (`eyebrow = 'STRATEGY LESSON'`, CTA `Open strategy lesson →` to `/dashboard/courses/lesson/{id}?return_to=refocus_home`, omitting duration when `duration_seconds = 0`).
     - Priority 3: Active/recorded REFOCUS live webinar (`eyebrow = 'LIVE STRATEGY WEBINAR'` or `'RECORDED LIVE WEBINAR'`, subtitle `Scheduled live webinar · X min scheduled`, CTA `View live webinar schedule →` to `/dashboard/live-sessions`, never exposing raw Zoom/Meet URLs and never rendering a fake video play-button `<polygon>`).
     - Priority 4 (Honest Unavailable State): `eyebrow = 'STRATEGY GUIDANCE'`, `title = "Strategy guidance isn't available yet."`, `description = 'No published REFOCUS lessons or upcoming live sessions are available.'`, `meta_line = null`, `duration_minutes = null`, `action = null`, `has_playable_media = false`, zero play icons, watch actions, fabricated lessons, or durations.

---

### Question 3 — Legacy Chapter Ratings Recognition & Future Subtopic Transition

1. **Inspection Findings (Live `rank_snapshot` Records)**:
   - Existing `wp_cnm_universal_tool_states` (`tool_type = 'rank_snapshot'`) records (including protected Student `96` Row `#60` and historical Student `87` Row `#14` with `78` rated chapters) store chapter-level ratings (`A`, `B`, `C`, `N/A`) in `data.grades` keyed by 12-char MD5 chapter hashes (`substr(md5($subject . '_' . $chapterName), 0, 12)`), with **zero subtopic records** in `wp_cnm_academic_topics` / `wp_cnm_academic_sub_topics` (`0` rows currently authored).
2. **Legacy Chapter Recognition Contract ([`RefocusHomeService::evaluateAssessmentProgress()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php))**:
   - Reports explicit provenance fields:
     - `assessment_granularity`: `'none' | 'chapter_legacy' | 'subtopic' | 'mixed'`
     - `legacy_chapter_rated_chapters`: chapters assessed via chapter-level `grades` where no required subtopics are configured yet
     - `subtopic_fully_rated_chapters`: chapters where every required subtopic has an explicit rating (`A`, `B`, `C`, or `N/A`)
     - `rated_subtopics_count`: strictly counts actual explicit subtopic ratings (**`0`** for legacy chapter-only assessments — never fabricates subtopic counts from chapter keys)
   - Students with legacy chapter-level `grades` and no plan enter **State C (`state_setup_in_progress`)** rather than **State B (`state_first_visit`)** — Home never calls them unassessed.
   - In State C (`buildSetupInProgressCard`), setup progress displays concise coverage (`"4 of 15 chapters fully rated"`, or `"2 of 15 chapters rated (chapter-level)"` for pure legacy chapter assessments — never labelled mastery), separate partial count (`"1 chapter partially rated"`), concise copy (`"Rate a chapter at a time. Continue whenever you're ready."`), and an accessible `"How ratings are counted"` disclosure (`#cnmRhHowRatingsCounted`) detailing `N/A` vs unrated handling and chapter-level provenance (`"0 subtopics rated"`).
   - Explicit `N/A` counts as assessed (`explicit_na_count`) and never as learned/mastered (`mastered_ab_count`); unrated chapters remain unassessed.
   - Established students who already have a saved `power_planner` plan remain in operational States **A / D / E** even when topic assessment is partial or legacy chapter-level.
3. **Documented Transition to Future Subtopic Assessment**:
   - When required subtopics are authored for a chapter (either via `wp_cnm_academic_topics` + `wp_cnm_academic_sub_topics` or explicit `required_subtopics` in `rank_snapshot`):
     1. A chapter with only a legacy chapter-level grade and `0` rated subtopics automatically transitions from `fully_rated_chapters` into **`partially_rated_chapters`** (`rated_subtopics_count = 0` for that chapter), while `assessment_granularity` reports `'mixed'` (if other chapters remain chapter-only) or `'subtopic'`.
     2. Its legacy chapter-level grade remains preserved in `chapter_lookup_ratings` so priority explanations (`Concept needs work · Your rating: C`) continue functioning without data loss until subtopic ratings supersede or complete the chapter.
     3. Once every required subtopic of that chapter receives an explicit rating (`A`, `B`, `C`, or `N/A`), the chapter is counted in `subtopic_fully_rated_chapters` (and `fully_rated_chapters`).

---

## 4. Verification Suites, Final Test Logs & Visual Evidence

### Automated Test Logs Included in Package

| Suite | Log Path in Archive | Duration | Result |
| :--- | :--- | :---: | :--- |
| **REFOCUS Home Backend Acceptance & Integration Closure (`tests/Sprint1/RefocusHomeTest.php`)** | `scratch/refocus_home_backend_test.log` | `4.02s` | **Exit `0` — `67 passed, 0 failed`** (auth/ownership/entitlement, zero-mutation audit, States A–E + `HTTP 503` `state_unavailable`, shortened Priority B/C headlines & single-sentence support, honest `v2025.1` planning-model weightage disclosure without summary `%`, shortened Setup progress + `"How ratings are counted"` disclosure, shortened unavailable guidance without play button, Mock Autopsy `:rise,refocus` + ownership + RISE isolation, Strategy Sessions taught lesson vs live webinar vs unavailable, legacy chapter ratings + subtopic transition, weekly capacity edge cases, consistency/Win Vault provenance) |
| **REFOCUS Home Real Headless Chrome Runner (`tests/Sprint1/RefocusHomeBrowserRunner.php` + `RefocusHomeBrowserTest.js`)** | `scratch/refocus_home_browser_test.log` | `14.17s` | **Exit `0` — `15 passed, 0 failed`** (`1366×900` desktop + `390×844` & `360×800` mobile, navy-and-gold theme tokens, bundled local `Inter` variable font verified via `document.fonts.check`, WCAG AA `>= 6.26:1` live DOM contrast, zero horizontal overflow, unclipped `900px` desktop rail, mobile drawer `Escape` focus return, stacked CTAs, `>= 44×44px` targets, `#cnmRhHowRatingsCounted` & `#cnmRhWeightageDisclosure` keyboard/toggle checks, `#refocus-autopsy` + `#rise-autopsy` + `/tests/add` + `/tests/history` REFOCUS-only verification, 503 retry recovery, 0 JS errors) |
| **Connected REFOCUS Planning Regression (`tests/Sprint1/RefocusPlanningJourneyTest.php`)** | `scratch/refocus_home_reg_planning.log` | `1.90s` | **Exit `0` — `71 PASSED, 0 FAILED`** |
| **REFOCUS Parent Privacy Scoping Regression (`tests/Sprint1/RefocusPrivacyScopingTest.php`)** | `scratch/refocus_home_reg_privacy.log` | `1.50s` | **Exit `0` — `59 PASSED, 0 FAILED`** |
| **Mentor / Tutor Workflows Regression (`tests/Sprint1/MentorTutorWorkflowTest.php`)** | `scratch/refocus_home_reg_mentor.log` | `2.69s` | **Exit `0` — `70 PASSED, 0 FAILED`** |
| **Connected REFOCUS Browser Regression (`tests/Sprint1/RefocusPlanningBrowserRunner.php`)** | `scratch/refocus_home_reg_planning_browser.log` | `27.82s` | **Exit `0` — `ALL CHECKS PASSED [SUCCESS]`** |

### Six Binary PNG Screenshots Included in Package

All six screenshots are packaged as **real binary PNG image files** (`\x89PNG\r\n\x1a\n` verified, zero `.lnk` shortcuts):
1. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/refocus_home_returning_desktop.png` (`1366×900`, returning student State A + live webinar guidance + momentum strip)
2. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/refocus_home_returning_mobile.png` (`390×844`, single-column stacked CTAs + accessible mobile header)
3. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/refocus_home_first_visit_desktop.png` (`1366×900`, State B `"Welcome to REFOCUS."` + `"No plan yet."` + honest unavailable Strategy Sessions state)
4. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/refocus_home_first_visit_mobile.png` (`390×844`, State B mobile layout)
5. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/refocus_home_setup_in_progress_desktop.png` (`1366×900`, State C partial vs fully rated chapters + explicit `N/A` vs unrated + unset availability)
6. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/refocus_home_setup_in_progress_mobile.png` (`390×844`, State C mobile layout with non-wrapping provenance badges)

### Protected Academic Database Invariants (Verified Before & After All Runs)

1. `wp_cnm_test_scores` (`student_id = 96`, `score_id = 167`): **`175.00`**
2. `wp_cnm_universal_tool_states` (`student_id = 96` row count): **`17`**
3. `wp_cnm_universal_tool_states` (`student_id = 95`, `id = 24`): **present and unmodified**
4. `wp_cnm_review_history` (`id IN (336, 337)` count): **`2` (untouched)**
