# CNM LMS: REFOCUS Rank Snapshot (`Topic readiness assessment`) Delivery & Source/Visual Review Package Report

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Active Plugin**: `app/public/wp-content/plugins/cnm-dashboard`  
**Active Site URL**: `http://cnm-student-dashboard.local`  
**Branch**: `feat/connected-refocus-planning-journey`  
**Preceding Baseline Commit**: `268f348` (`style(refocus-home): apply navy-and-gold theme, local Inter font, shortened copy, and honest weightage disclosure`)  
**Core Implementation Commit**: Latest commit on `feat/connected-refocus-planning-journey` (`feat(rank-snapshot): implement REFOCUS Rank Snapshot topic readiness assessment, schema 8.20.0, and verification suites`)  
**Target Schema Version**: `8.20.0` ([`AddRankSnapshotTaxonomyAndActionsMigration`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddRankSnapshotTaxonomyAndActionsMigration.php))  
**Status**: `Rank Snapshot implemented; Local tests reported passing; source/visual review pending.`  
**Date**: 2026-10-29  

---

## 1. Routes, Navigation & Scope Preservation

- **Standalone Web Route**: `GET /dashboard/refocus/rank-snapshot` ([`RefocusRankSnapshotController::showRankSnapshotWeb()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/RefocusRankSnapshotController.php))
- **Legacy Workspace Alias**: `/dashboard#refocus-rank-snapshot` redirects cleanly to `/dashboard/refocus/rank-snapshot` via [`assets/js/app.js`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js) and [`templates/dashboard/refocus/rank-snapshot.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot.php).
- **Authoritative REST Endpoints (`/wp-json/cnm-dashboard/v1/refocus/rank-snapshot/*`)**:
  - `GET /refocus/rank-snapshot` — Full syllabus/subtopic readiness read model (`RefocusRankSnapshotController::getSnapshotData`)
  - `POST /refocus/rank-snapshot/rate` — Per-item atomic rating (`N/A`, `C`, `B`, `A`) with `action_id` idempotency & `expected_item_revision` optimistic concurrency (`RefocusRankSnapshotController::rateItem`)
  - `POST /refocus/rank-snapshot/clear` — Atomic clear back to `Unrated` (`null`, distinct from `N/A`) (`RefocusRankSnapshotController::clearItem`)
  - `POST /refocus/rank-snapshot/undo` — Atomic Undo restoration of a cleared rating, guarded against superseding ratings (`RefocusRankSnapshotController::undoClearItem`)
  - `GET /refocus/rank-snapshot/evidence` — Separate question-level REINFORCE checkpoint evidence drawer (`RefocusRankSnapshotController::getEvidenceDetail`)
  - `GET /refocus/rank-snapshot/priorities-preview` — Read-only suggested priorities preview with zero planner side effects (`RefocusRankSnapshotController::getPrioritiesPreview`)
- **Curriculum Subtopic Authoring Endpoint**:
  - `POST /wp-json/cnm-dashboard/v1/courses/admin/taxonomy/chapter-subtopics` ([`CourseAdminController::upsertChapterSubtopics()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/CourseAdminController.php), [`CourseRepository::upsertChapterSubtopics()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/CourseRepository.php))
- **Connected Return Handoffs**:
  - Program sidebar `Overview` & footer `Continue later` return to `/dashboard/refocus` (with 1:1 synchronised chapter coverage).
  - Priorities preview links to `/dashboard?refocus_tab=week#plan` (`Weekly Planner`) and `/dashboard#refocus-blueprint` (`90-Day Blueprint`).
  - Lesson Player ([`templates/courses/lesson-player.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php)) recognises `?return_to=rank_snapshot` (`← Return to Rank Snapshot`) and renders `#checkpoint-q-{qId}` / `#checkpoint-active-q-{qId}` question anchors.
- **Strict Scope Preservation**:
  - Upgrades canonical `wp_cnm_universal_tool_states` (`tool_type = 'rank_snapshot'`, `tool_key = 'default'`) — no competing rating store, no Home redesign, no planner rewrite, no unsupported rank predictions, zero XP/mastery/academic score awards for rating topics, and zero automatic planner mutations on opening `Review priorities`.

---

## 2. Backward-Compatible Data Contract & Forward Migration `8.20.0`

### 2.1 Forward Migration `8.20.0` ([`AddRankSnapshotTaxonomyAndActionsMigration`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddRankSnapshotTaxonomyAndActionsMigration.php))
Registered in [`TableInstaller.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/TableInstaller.php) (`TARGET_SCHEMA_VERSION = '8.20.0'`) and [`DatabaseServiceProvider.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/DatabaseServiceProvider.php) without modifying any historical migration:
1. **`wp_cnm_academic_topics` additive columns**: `chapter_key VARCHAR(64) NULL`, `class_level VARCHAR(32) NULL`, `exam_scope VARCHAR(32) NULL`, `sort_order INT NOT NULL DEFAULT 0`, `is_test_fixture TINYINT(1) NOT NULL DEFAULT 0`, plus `KEY idx_chapter_key (chapter_key)` and `KEY idx_subject_fixture (subject_id, is_test_fixture)`.
2. **`wp_cnm_academic_sub_topics` additive columns**: `is_required TINYINT(1) NOT NULL DEFAULT 1`, `sort_order INT NOT NULL DEFAULT 0`, `is_test_fixture TINYINT(1) NOT NULL DEFAULT 0`, plus `KEY idx_topic_required_sort (topic_id, is_required, is_test_fixture, sort_order)`.
3. **`wp_cnm_rank_snapshot_actions` idempotency ledger table**:
   - `id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
   - `student_id BIGINT UNSIGNED NOT NULL`
   - `action_id VARCHAR(128) NOT NULL`
   - `operation VARCHAR(24) NOT NULL` (`rate | clear | undo`)
   - `item_scope VARCHAR(24) NOT NULL` (`subtopic | chapter`)
   - `item_key VARCHAR(64) NOT NULL`
   - `payload_hash CHAR(64) NOT NULL`
   - `response_json LONGTEXT NOT NULL`
   - `created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
   - `UNIQUE KEY uniq_student_action (student_id, action_id)`

### 2.2 Canonical `rank_snapshot` JSON State Contract (`wp_cnm_universal_tool_states`)
```json
{
  "schema_version": 2,
  "document_revision": 4,
  "grades": {
    "<32-char md5(classNorm_subject_chapName)>": "B",
    "<preserved-legacy-12-char-md5>": "C"
  },
  "chapter_ratings": {
    "<chapId>": {
      "rating": "B",
      "rated_at": "2026-10-29T17:10:00+05:30",
      "item_revision": 1
    }
  },
  "subtopic_grades": {
    "<sub_topic_id>": "C"
  },
  "subtopic_ratings": {
    "<sub_topic_id>": {
      "rating": "C",
      "rated_at": "2026-10-29T17:12:00+05:30",
      "item_revision": 2,
      "chap_id": "<chapId>",
      "topic_id": 14
    }
  },
  "updated_at": "2026-10-29T17:12:00+05:30"
}
```
- **Downstream Compatibility**:
  - Historical `grades` keys (including protected Student `96` Row `#60` `db911cab1a368af1317bd2453ecdfa42 => C`) remain untouched and are **never** copied onto subtopics.
  - [`ChapterPriorityEngine::extractEffectiveChapterGrades()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/ChapterPriorityEngine.php) and [`BlueprintReadModelService`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/BlueprintReadModelService.php) derive effective chapter readiness from assessed subtopics (worst gap `C > N/A > B > A`, treating partial-only `A` coverage as `'B'` rather than premature `'A' MAINTENANCE`, and omitting unassessed chapters instead of defaulting to `'N/A'`).
  - [`RefocusHomeService`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RefocusHomeService.php) and [`RankSnapshotService`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Refocus/RankSnapshotService.php) agree 1:1 on `fully_rated_chapters`, `partially_rated_chapters`, and `legacy_chapter_rated_chapters`.

---

## 3. Resolved Design vs. Spec Precedence & Real Content Gaps

1. **Written Requirements Enforced Over Mockup Inconsistencies**:
   - **No Misleading Mockup Percentage**: Omitted the `"25% of chapters fully rated"` graphic from the visual reference; renders actual syllabus counts only (`"2 of 15 chapters fully rated"`, `"1 chapter partly rated"`), never labelled mastery.
   - **Overlays Hidden Until Triggered**: The expanded rating guide (when saved ratings exist), Evidence drawer, Priorities preview drawer, and Undo bar are strictly `hidden` until triggered by student interaction — never stacked as extra permanent panels beneath the live page.
   - **Exact Option Order & Definitions (`N/A → C → B → A`)**:
     - `N/A`: `Not yet taught, read or started.`
     - `C`: `Cannot understand the concepts.`
     - `B`: `Understands concepts but cannot solve advanced questions.`
     - `A`: `Understands concepts and can solve the toughest problems.`
     - Includes `"Unrated is different from N/A."` and `"These are student self-assessments, not verified mastery."`
   - **Missing Evidence Wording**: Displays `"No recorded evidence yet"` where no mapped REINFORCE question records exist, and returns `HTTP 503` unavailable + `Retry` when an evidence read fails.
2. **Real Live Content & Evidence Gaps (Reported Separately from Software Completion)**:
   - **Subtopic Taxonomy Gap**: Non-fixture production tables (`wp_cnm_academic_subjects`, `wp_cnm_academic_topics`, `wp_cnm_academic_sub_topics`) currently hold `4` subjects, `3` generic topics (`Algebra`, `Mechanics`, `Physical Chemistry`), and `5` generic subtopics — **`0 / 78` JEE and `0 / 89` NEET canonical syllabus chapters have authored required subtopics in non-fixture tables**. Rank Snapshot surfaces an honest `"Subtopics not configured"` banner while preserving chapter-level readiness rating (`A`, `B`, `C`, `N/A`) without fabricating subtopics.
   - **Subtopic Question-Evidence Mapping Gap**: Non-fixture REINFORCE checkpoint lessons (`0 / 5` content-ready per `docs/REINFORCE_CONTENT_READINESS_REPORT.md`) do not yet carry subtopic-level `sub_topic_id` lesson taxonomy mappings, so live non-fixture subtopics honestly display `"No recorded evidence yet"`. Manual aggregate `wp_cnm_test_scores` and chapter-only questions without subtopic mapping are intentionally excluded from subtopic evidence counts.
   - **Planning Weightage Citation**: `ChapterWeightageData` (`v2025.1`, `IS_VERIFIED_EXAM_FACT = false`) has no archival exam-paper source or covered year range and is explicitly labelled in the Priorities preview as an internal planning weightage model assumption.

---

## 4. Verification Suites, Final Test Logs & 12 Binary PNG Screenshots

### Automated Test Logs Included in Package

| Suite | Log Path in Archive | Duration | Result |
| :--- | :--- | :---: | :--- |
| **Rank Snapshot Backend Integration Suite (`tests/Sprint1/RefocusRankSnapshotTest.php`)** | `scratch/refocus_rank_snapshot_test.log` | `3.02s` | **Exit `0` — `85 passed, 0 failed`** (auth/parent read-only/403 foreign/entitlement, JEE vs NEET & Class 11/12 syllabus accuracy, legacy chapter preservation without copying to subtopics, `"Subtopics not configured"` fallback, `N/A → C → B → A` validation & zero-XP invariant, atomic locking, idempotent `action_id` replay, `409` two-tab revision conflict, Clear + Undo + `409` superseded Undo, separate REINFORCE independent vs assisted evidence, unfinished attempt redaction, `503` failure vs `"No recorded evidence yet"`, read-only priorities preview with reserved `N/A` capacity & deliberate planner scheduling, 1:1 Home/PriorityEngine/Blueprint sync, zero leftover fixtures, all 5 historical DB invariants) |
| **Rank Snapshot Real Headless Chrome Runner (`tests/Sprint1/RefocusRankSnapshotBrowserRunner.php` + `RefocusRankSnapshotBrowserTest.js`)** | `scratch/refocus_rank_snapshot_browser_test.log` | `16.30s` | **Exit `0` — `23 passed, 0 failed`** (`1366×900` desktop + `390×844` & `360×800` mobile, `#refocus-rank-snapshot` alias redirect, local `Inter` variable font, navy-and-gold tokens, WCAG AA `>= 6.26:1` contrast, `0px` horizontal overflow, `0` chapter-rail overlaps, `>= 96px` spacious desktop rows, `100%` `>= 44×44px` controls, expanded guide, chapter search, Evidence drawer + `Escape` focus/scroll return, `HTTP 503` failure recovery + student-scoped `localStorage` reload + Student 2 isolation + idempotent `action_id` retry, `409` conflict resolution, `Next unrated subtopic` → `Next chapter` focus navigation, Clear + Undo, read-only Priorities preview, `Continue later` → Home, `0` JS errors, 12 binary PNGs) |
| **REFOCUS Home Regression (`tests/Sprint1/RefocusHomeTest.php`)** | `scratch/refocus_rank_snapshot_reg_home.log` | `4.19s` | **Exit `0` — `67 passed, 0 failed`** |
| **Connected REFOCUS Planning Regression (`tests/Sprint1/RefocusPlanningJourneyTest.php`)** | `scratch/refocus_rank_snapshot_reg_plan.log` | `1.66s` | **Exit `0` — `71 PASSED, 0 FAILED`** |
| **REFOCUS Parent Privacy Scoping Regression (`tests/Sprint1/RefocusPrivacyScopingTest.php`)** | `scratch/refocus_rank_snapshot_reg_privacy.log` | `1.46s` | **Exit `0` — `59 PASSED, 0 FAILED`** |

### Twelve Binary PNG Screenshots Included in Package

All twelve screenshots are packaged as **real binary PNG image files** (`\x89PNG\r\n\x1a\n` verified, zero `.lnk` shortcuts):
1. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_main_desktop.png` (`1366px` main assessment view)
2. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_main_mobile.png` (`390px` stacked mobile cards & selectors)
3. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_guide_expanded_desktop.png` (`1366px` expanded `N/A → C → B → A` rating guide)
4. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_guide_expanded_mobile.png` (`390px` expanded rating guide)
5. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_evidence_drawer_desktop.png` (`1366×900` separate REINFORCE question evidence drawer)
6. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_evidence_drawer_mobile.png` (`390×844` evidence drawer)
7. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_failure_recovery_desktop.png` (`1366px` `HTTP 503` `"Couldn’t save this rating — Retry."` + `"Unsaved: Rating A (Confirmed: Unrated)"`)
8. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_failure_recovery_mobile.png` (`390px` failure recovery)
9. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_clear_undo_desktop.png` (`1366×900` cleared `"Not rated"` row + persistent `"Rating cleared ... [Undo]"` bar)
10. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_clear_undo_mobile.png` (`390×844` Clear + Undo bar)
11. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_priorities_preview_desktop.png` (`1366×900` read-only Suggested Priorities Preview drawer)
12. `app/public/wp-content/plugins/cnm-dashboard/founder_evidence/rank_snapshot_priorities_preview_mobile.png` (`390×844` Suggested Priorities Preview drawer)

### Protected Academic Database Invariants (Verified Before & After All Runs)

1. `wp_cnm_test_scores` (`student_id = 96`, `score_id = 167`): **`175.00`**
2. `wp_cnm_universal_tool_states` (`student_id = 96` row count): **`17`** (Row `#60` `rank_snapshot` `db911cab1a368af1317bd2453ecdfa42 => C` preserved untouched)
3. `wp_cnm_universal_tool_states` (`student_id = 95`, `id = 24`): **present and unmodified**
4. `wp_cnm_review_history` (`id IN (336, 337)` count): **`2` (untouched)**
