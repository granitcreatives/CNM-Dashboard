# CNM LMS: REINFORCE Academic Loop Delivery & Closure Repair Report

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Active Plugin**: `app/public/wp-content/plugins/cnm-dashboard`  
**Active Site URL**: `http://cnm-student-dashboard.local`  
**Schema Version**: `8.18.0` (`AddReinforcePracticeLoopMigration` preserved intact; all four tables use `InnoDB`)  
**Implementation Commit**: `b00e30e` (`feat(reinforce): implement REINFORCE academic loop, practice events, mistake capture, and bounded runners`)  
**Closure Repair Commit**: `5602120` (`fix(reinforce): repair five REINFORCE closure defects and Windows runner pipe blocking`)  
**Status**: `REINFORCE implemented; source-review defects pending.` (Closure repairs delivered for founder re-review; next build after closure remains mentor/tutor workflows.)  
**Date**: 2026-10-29  

---

## 1. Five Source-Review Closure Defects & Implemented Fixes

### Defect 1 — Honest Reassessment (No Immediate Independent Pass After Revealed Feedback)
- **Server-Side Enforcement ([`PracticeLoopRepository.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/PracticeLoopRepository.php), [`PracticeLoopController.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/PracticeLoopController.php))**:
  - When a due reassessment attempt is answered wrongly, the failed attempt is preserved (`status = 'failed'`, `attempt_count` incremented, `passed_at = null`), the worked `explanation` is revealed only after committing the failed attempt, and `due_date` is rescheduled forward by `ReviewQueueRepository::INTERVALS[0]` (`+1` day in `Asia/Kolkata`).
  - Any immediate follow-up `POST /practice/reassess` on the same question after revealed feedback is refused server-side with **HTTP `409`** (`This reassessment is scheduled for YYYY-MM-DD — complete your revision first.`).
- **Client UI ([`lesson-player.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php))**:
  - On a wrong reassessment answer, the UI displays the revealed explanation and the rescheduled date, disables radio inputs, and hides the submit button so an immediate retry cannot be submitted in-page. On reload while not yet due, it displays `Not correct last time — rescheduled for YYYY-MM-DD after revision.` with no answer controls.
- **Tests Updated ([`ReinforceAcademicLoopTest.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/Sprint1/ReinforceAcademicLoopTest.php), [`ReinforceAcademicLoopBrowserRunner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/Sprint1/ReinforceAcademicLoopBrowserRunner.php), [`ReinforceAcademicLoopBrowserTest.js`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/Sprint1/ReinforceAcademicLoopBrowserTest.js))**:
  - Replaced the previous `wrong -> reveal -> immediate correct answer` expectation with two-day verification: `wrong -> reveal -> due_date rescheduled -> immediate correct answer refused 409 (both backend and browser fetch) -> due_date advanced to next scheduled review day -> independent pass`.

### Defect 2 — Consistent Answer Recording & Client Retry Payload Retention
- **Server-Side Locking, Replay Integrity & Atomic Merge ([`PracticeLoopRepository.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/PracticeLoopRepository.php))**:
  - Unified checkpoint advisory lock key to `cnm_chk_lock_{$studentId}_{$checkpointId}` across `PracticeLoopRepository` and `CheckpointRepository`.
  - Added atomic `recordFirstAnswer()`: acquires `cnm_chk_lock_{$studentId}_{$checkpointId}`, opens `RuntimeEngine::beginTransaction()`, locks the active `wp_cnm_checkpoint_attempts` row `FOR UPDATE`, and checks existing `first_answer` events:
    - Same `action_id` with identical `choice_id` -> idempotent `200` replay.
    - Same `action_id` with changed `choice_id` -> rejected with **HTTP `409`**.
    - New `action_id` on an already-answered question -> returns the original authoritative `choice_id` (`replayed = true`) **without mutating `saved_answers`**.
    - New question -> inserts `first_answer` event and merges `[$questionId => $choiceId]` into freshly locked `saved_answers`, checking `$ok === false` and `$updated === false` and rolling back both writes on failure (`HTTP 500`).
- **Client Retry Path ([`lesson-player.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php))**:
  - Replaced `practicePendingAction()` with `practiceGetPending()` / `practiceEnsurePending(kind, id, payload)` storing **both** `action_id` (`id`) and the original payload (`{ choice_id }`) in `sessionStorage`, and keeping radio inputs `disabled` while an unresolved `/practice/answer` or `/practice/reassess` retry is pending.
  - Hardened `submitCheckpointEval()` (`CHK_SUBMIT_PENDING_KEY`) to store and lock **both** `actionId` and frozen `answers` across lost-response/network retries and reloads.
- **Tests Verified**:
  - Same-`action_id` changed-choice replay (`409`), new-`action_id` authoritative choice preservation (`saved_answers` unmodified), **4 parallel worker processes** (`checkpoint_concurrency_worker.php --action=record_practice_answer`) answering 4 different questions simultaneously with 0 lost answers, injected failure between event insert and `saved_answers` update (atomic rollback + clean retry), and browser `sessionStorage` + disabled-radio assertions across lost responses.

### Defect 3 — Atomic Reassessment Commit & Write-Result Checking
- **Server-Side Transaction ([`PracticeLoopRepository.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/PracticeLoopRepository.php))**:
  - `submitReassessment()` acquires `cnm_ra_lock_{$studentId}_{$reassessmentId}`, opens `RuntimeEngine::beginTransaction()`, locks `wp_cnm_practice_reassessments` `FOR UPDATE`, inserts into `wp_cnm_practice_reassessment_attempts` (checking `$ok === false`), updates `wp_cnm_practice_reassessments` (`status`, `attempt_count`, `due_date`, `passed_at`, `last_attempt_at`) checking `$updated === false`, and rolls back cleanly on any write error before throwing (`HTTP 500`).
- **Tests Verified**:
  - Fault-injection test (`FailingUpdateWpdb` failing `update()` once on `wp_cnm_practice_reassessments`) verifies `HTTP 500`, `0` persisted attempt rows after rollback, unchanged `status`/`attempt_count`, and clean `200` pass on subsequent retry with the same `action_id` and `choice_id`.

### Defect 4 — Authoritative Reassessment Access Scope
- **Server-Side Scope Derivation ([`PracticeLoopController.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Controllers/PracticeLoopController.php))**:
  - `reassess()` loads the stored reassessment item first and passes **both** `(int) $item['checkpoint_id']` and `(int) $item['lesson_id']` as authoritative parameters to `practiceContext()`.
  - `practiceContext()` never allows request parameters to override authoritative `$authoritativeCheckpointId` / `$authoritativeLessonId`, rejects any conflicting client `checkpoint_id`, `lesson_id`, or `course_id` with **HTTP `400` (`conflicting_scope`)**, and enforces that the stored course, stored lesson, and stored checkpoint are all `published` (`403` otherwise).
- **Tests Verified**:
  - Conflicting client `checkpoint_id` (`400 conflicting_scope`) and `lesson_id` (`400 conflicting_scope`).
  - Owned reassessment whose original lesson is unpublished (`draft`) while a different accessible published `checkpoint_id` is supplied in the request -> **HTTP `403`** (`0` attempts recorded).
  - Owned reassessment whose original checkpoint is unpublished (`draft`) while a different accessible published `checkpoint_id` is supplied -> **HTTP `403`**.

### Defect 5 — Actually Bounded Windows-Safe Runners & Short Timeout Demonstration
- **Root Cause Eliminated**:
  - On Windows PHP (`8.2.29` Win64), `proc_open` anonymous pipes (`['pipe', 'w']`) reject `stream_set_blocking(..., false)` (returning `false` and leaving `blocked = true`), causing `fread()` / `stream_get_contents()` to block inside Win32 `ReadFile()` whenever a stalled child keeps stdout/stderr open.
  - Replaced anonymous pipes across [`ReinforceAcademicLoopBrowserRunner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/Sprint1/ReinforceAcademicLoopBrowserRunner.php), [`VideoLedChapterWorkspaceBrowserRunner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/Sprint1/VideoLedChapterWorkspaceBrowserRunner.php), and [`RefocusPlanningBrowserRunner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/Sprint1/RefocusPlanningBrowserRunner.php) by redirecting child `stdout` and `stderr` **directly to separate log files from process start** (`['file', $stdoutLog, 'wb']`, `['file', $stderrLog, 'wb']`) with `['bypass_shell' => true]`.

| Component | Stream Handling | Actual Enforced Deadline | Diagnostic / Termination Controls |
| :--- | :--- | :---: | :--- |
| **PHP Outer Browser Runners (`ReinforceAcademicLoopBrowserRunner.php`, `VideoLedChapterWorkspaceBrowserRunner.php`, `RefocusPlanningBrowserRunner.php`)** | Child `stdout` and `stderr` redirected directly to separate files from process start (`proc_open` `'file'` descriptors + `bypass_shell = true`). Tailed incrementally every `100ms` via non-blocking disk `fopen(..., 'rb')` + `fseek` + `fread`. | **300 seconds** (5 minutes) outer journey deadline (overridable via `--outer-timeout-sec` for focused timeout testing) | Logs timestamped `[DEADLINE_DETECTED]` and `[CHILD_TERMINATION_START]`, terminates ONLY the spawned child tree via file-redirected `taskkill.exe /PID <pid> /T /F` (`5s` ceiling), never calls `proc_close()` on a still-running handle, runs `finally` fixture cleanup, and exits `124`. |
| **Node Inner Browser Tests (`ReinforceAcademicLoopBrowserTest.js`, `VideoLedChapterWorkspaceBrowserTest.js`, `RefocusPlanningBrowserTest.js`)** | Headless Chrome spawned with `{ stdio: 'ignore', windowsHide: true }` so Chrome never inherits Node stdio handles. Progress written with ISO timestamps. | **240 seconds** (4 minutes) inner journey deadline (`240000ms`) | In `ReinforceAcademicLoopBrowserTest.js`: captures current URL, pending step, console JS errors, recent network statuses, and failure screenshot under **`3,000ms` per-call `withDeadline()`** limits; kills ONLY `chrome.pid` tree (`taskkill /PID <pid> /T /F`, `timeout: 5000ms`) and exits `124`. |
| **Per-Navigation / Assertion Waits (`waitFor`)** | Evaluates CDP predicates every `150ms`–`250ms` with bounded `Runtime.evaluate` deadlines. | **15 seconds** default (`WAIT_DEADLINE_MS = 15000`) | Throws step-labelled timeout error triggering bounded diagnostic capture and guaranteed Chrome child cleanup. |
| **External PowerShell Watchdogs (`run_reinforce_timeout_demo.ps1`, `run_bounded_php_runner.ps1`)** | `Start-Process -RedirectStandardOutput ... -RedirectStandardError ...` writing directly to separate files from start; native `.Handle` retained immediately for reliable `.ExitCode` validation. | **30 seconds** for short timeout demo; **360 seconds** for full browser journeys | Kills PHP runner tree on watchdog expiry and exits **`125`** (never counted as pass); missing/null or nonzero exit codes explicitly fail. |

---

## 2. Database Schema (v8.18.0) & Protected Invariants

- **Schema Preservation**: Migration `8.18.0` ([`AddReinforcePracticeLoopMigration.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/Migrations/AddReinforcePracticeLoopMigration.php)) was preserved without modification. All four tables (`wp_cnm_checkpoint_attempts`, `wp_cnm_practice_events`, `wp_cnm_practice_reassessments`, `wp_cnm_practice_reassessment_attempts`) are `InnoDB`, supporting full transactional rollback via `RuntimeEngine`.
- **Protected Academic Invariants (Verified Intact Before & After All Runs)**:
  1. `wp_cnm_test_scores` (`student_id = 96`, `score_id = 167`): **`175.00`**
  2. `wp_cnm_universal_tool_states` (`student_id = 96` row count): **`17`**
  3. `wp_cnm_universal_tool_states` (`student_id = 95`, `id = 24`): **`2026-10-24 01:36:31` (unmodified)**
  4. `wp_cnm_review_history` (`id IN (336, 337)` count): **`2` (untouched)**

---

## 3. Final Verification Logs & Measured Durations

| Suite / Verification Script | Log File | Duration | Exit / Result |
| :--- | :--- | :---: | :--- |
| **REINFORCE Backend Acceptance & Closure Defects (`ReinforceAcademicLoopTest.php`)** | [`scratch/reinforce_academic_loop_backend_test.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/reinforce_academic_loop_backend_test.log) | **`6.48s`** | **Exit `0` — `112 PASSED, 0 FAILED`** (includes 4-worker concurrency, fault-injected atomic rollbacks, honest reassessment 409, and unpublished-lesson scope checks) |
| **Short Stalled-Child Timeout Demo (`run_reinforce_timeout_demo.ps1` -> `ReinforceRunnerTimeoutTest.php`)** | [`scratch/reinforce_timeout_demo.stdout.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/reinforce_timeout_demo.stdout.log), [`scratch/reinforce_timeout_runner.stdout.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/reinforce_timeout_runner.stdout.log) | **`8.67s`** (`< 20s` budget; runner timeout at `5.22s`) | **Exit `0` — `20 PASSED, 0 FAILED`** (runner exited `124`, synthetic child + descendant terminated, Local services + `54/54` interactive Chrome PIDs untouched, `HTTP 200 OK`) |
| **REINFORCE Real Browser Journey (`ReinforceAcademicLoopBrowserRunner.php`)** | [`scratch/reinforce_academic_loop_browser_test.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/reinforce_academic_loop_browser_test.log) | **`31.88s`** | **Exit `0` — `ALL CHECKS PASSED [SUCCESS]`** (`attempt` + `reassess_fail` + `reassess_pass`) |
| **Chapter Workspace Browser Regression (`VideoLedChapterWorkspaceBrowserRunner.php`)** | [`scratch/chapter_workspace_browser_regression.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/chapter_workspace_browser_regression.log) | **`19.77s`** | **Exit `0` — `ALL CHECKS PASSED`** |
| **Connected REFOCUS Browser Regression (`RefocusPlanningBrowserRunner.php`)** | [`scratch/refocus_planning_browser_regression.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/refocus_planning_browser_regression.log) | **`30.21s`** | **Exit `0` — `ALL CHECKS PASSED [SUCCESS]`** |
| **Read-Only Content Readiness & Provenance (`ReinforceContentReadinessReport.php`)** | [`scratch/reinforce_content_readiness.log`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/reinforce_content_readiness.log) | **`1.21s`** | **Exit `0`** (`13` total courses: `8` flagged fixtures, `5` non-fixture preserved untouched; `0/5` content-ready) |

---

## 4. Content Readiness & Provenance Summary

Full per-course and per-lesson provenance is recorded in [`REINFORCE_CONTENT_READINESS_REPORT.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/REINFORCE_CONTENT_READINESS_REPORT.md):
- **Courses `#51` (Lesson `#109`), `#53` (Lesson `#112`), `#55` (Lesson `#115`), `#57` (Lesson `#118`)**: `status = draft`, `is_test_fixture = 0`, created `2026-10-23` (`created_by = 0`), `0` checkpoints/questions, `LocalFixtureMediaProvider` placeholder (`sample_lecture.mp4`). Preserved untouched (never deleted based on names alone).
- **Course `#293` (`Advanced Physics Problem Solving [Founder Demo]`, `status = published`) / Lesson `#437` (`Applied Mechanics Practice Problems [Founder Demo]`, `status = published`)**: Published Checkpoint `#100` with `2` authored questions and `2` authored worked solutions, `0` optional hints, `LocalFixtureMediaProvider` placeholder (`sample_lecture.mp4`), and no `linked_concept_lesson_id`.
- **Policy Guardrails**: Optional hints (`hint`) and supplementary PDFs are reported as optional and never treated as blocking gaps; no arbitrary question-count minimum and no new third-party CDN purchase requirement are introduced.
