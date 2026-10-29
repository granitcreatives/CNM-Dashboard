# CNM LMS Execution Baseline & System Authority

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Active Plugin**: `app/public/wp-content/plugins/cnm-dashboard`  
**Active Site URL**: `http://cnm-student-dashboard.local`  
**Document Status**: Active System Authority · Mandatory Pre-Implementation Reading  
**Last Updated**: 2026-10-30  

---

> [!IMPORTANT]
> **MANDATORY AGENT OPERATING DIRECTIVE**
> 1. Every agent and developer must read this baseline document **before starting any implementation**.
> 2. Apply all implementations and fixes directly to the active local WordPress site running in Local (`C:\Users\Preoator\Local Sites\cnm-student-dashboard`).
> 3. Update the status, commit hashes, and verification evidence in this document **after each delivery**.
> 4. **Do not change product scope, architectural boundaries, or program definitions implicitly.**
> 5. Record any proposed scope adjustments or enhancements in [Section 9: Proposed Scope Changes (Founder Review)](#9-proposed-scope-changes-founder-review) for explicit founder approval before implementing.

---

## 1. Authoritative Five-Program Definitions

The CNM Learning Operating System comprises five distinct, interlocking programs designed to guide students preparing for competitive examinations (JEE/NEET). The definitions below are authoritative; agents must not conflate or alter them:

| Program | Authoritative Scope & Definition | Core Learning Activity & Deliverables | Primary User Routes |
| :--- | :--- | :--- | :--- |
| **RECONNECT** | **Animated concept teaching.** | Conceptual understanding through uploaded video lectures, downloadable theory notes, concept PDFs, derivation sheets, and checkpoint understanding checks. | `/dashboard/courses`, `/dashboard/courses/{id}`, `/dashboard/courses/lesson/{id}` |
| **REINFORCE** | **Animated problem-solving teaching and independent practice.** | Problem application dexterity through animated problem-solving walkthroughs, stepwise solution explanations, graded exercises, timed sectional drills, and mistake capture. | `/dashboard#practice`, `/dashboard/courses/{id}` (`product_code=reinforce`) |
| **REFOCUS** | **Study strategy, planning, execution and mentorship.** | Strategic execution framework: REFOCUS Overview / Home (next canonical mission or setup state, data-backed priority explanation, weekly allocated capacity vs saved availability, strategy session / authorised mentor guidance, meaningful-study-day consistency & recent Win Vault strip) → Rank Snapshot (subtopic/chapter readiness self-assessment `N/A → C → B → A`, separate REINFORCE question evidence, read-only suggested priorities preview) → 90-Day Blueprint (capacity-bounded 3-phase / 13-week strategic roadmap, separated `N/A (Not started)` vs `Unrated` assessment summary, two-way availability sync, in-place recalculation diff, atomic 7-day publishing into canonical `power_planner`) → My Roadmap & Weekly Plan (7-day matrix, availability capacity warning, Blueprint provenance) → Today's Work (execution queue, overdue separation, honest outcome confirmation) → Focus Blocks, Mock Autopsy, Weekly Review, Strategy Sessions & Progress/Wins. Revision queue is one connected activity within REFOCUS. | `/dashboard/refocus`, `/dashboard/refocus/rank-snapshot`, `/dashboard/refocus/blueprint`, `/dashboard#refocus-blueprint`, `/dashboard#plan`, `/dashboard#today`, `/dashboard#revision` |
| **REWIRE** | **Guided mindset and study-pattern work.** | Cognitive and psychological stabilization: identity audits, mindset reframing, barrier deconstruction, bug tracking, study-pattern consistency, and emotional reset engines. | `/dashboard#support`, `/dashboard#rewire` |
| **RISE** | **Exam-performance preparation and rehearsal.** | Exam-performance preparation and rehearsal: rehearsal tests, weakness tracking, exam-pressure protocols, fear deconstruction, and panic trigger handling. Existing tool names do not authorise diagnostic claims. | `/dashboard#practice` (`#rise-card`), `/dashboard#progress` (`#exam-readiness`) |

---

## 2. One-Workspace Architecture Principles

The CNM platform is built as a single, connected workspace rather than fragmented micro-apps or isolated browser prototypes:

```
+-------------------------------------------------------------------------------------------------+
|                                 UNIFIED STUDENT WORKSPACE (/dashboard)                         |
|                                                                                                 |
|   +--------------------+  +--------------------+  +--------------------+  +-----------------+   |
|   |   #today           |  |   #courses         |  |   #plan            |  |   #support      |   |
|   |   Today's Work     |  |   RECONNECT /      |  |   Connected        |  |   REWIRE        |   |
|   |   Execution Queue  |  |   REINFORCE        |  |   REFOCUS Hub      |  |   Mindset Hub   |   |
|   +---------+----------+  +---------+----------+  +---------+----------+  +--------+--------+   |
|             |                       |                       |                      |            |
+-------------|-----------------------|-----------------------|----------------------|------------+
              |                       |                       |                      |
              v                       v                       v                      v
+-------------------------------------------------------------------------------------------------+
|                                   CANONICAL PERSISTENCE LAYER                                   |
|  - Relational Schema: wp_cnm_courses, wp_cnm_course_lessons, wp_cnm_lecture_progress,           |
|    wp_cnm_lesson_bookmarks, wp_cnm_doubts, wp_cnm_checkpoint_attempts,                          |
|    wp_cnm_practice_events, wp_cnm_practice_reassessments, wp_cnm_practice_reassessment_attempts,|
|    wp_cnm_mentor_shared_reviews, wp_cnm_mentor_review_feedback,                                 |
|    wp_cnm_rank_snapshot_actions (Schema 8.20.0)                                                 |
|  - Canonical Planner & Assessment Store: wp_cnm_universal_tool_states                           |
|    (tool_type = 'power_planner', 'rank_snapshot', 'blueprint')                                  |
|  - Spaced Repetition Queue: wp_cnm_review_items, wp_cnm_review_history                          |
|  - Verified Academic Scores: wp_cnm_test_scores                                                 |
+-------------------------------------------------------------------------------------------------+
```

### 2.1 Persistence & Store Rules
1. **Server Data is Authoritative; Scoped Recoverable Browser Drafts Allowed**: The server database is the authoritative production data store. Scoped recoverable browser drafts (such as in-flight form input recovery and unresolved retry identity+payload locks) are permitted for resilient student UX, but production state must always persist to the server database.
2. **Single Canonical Planner Store**: `Today's Work` (`#page-today` / `#cnm-tab-pane-today`) and `Weekly Plan` (`#cnm-tab-pane-week`) query and mutate the **same task block records** in `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`). There is zero synchronization drift between day and week views.
3. **Concurrency Control: Advisory Locking & Revision Checks (Described Separately)**:
   - **MySQL Advisory Locking (`cnm_planner_lock_{$studentId}`, `cnm_chk_lock_{$studentId}_{$checkpointId}`, `cnm_ra_lock_{$studentId}_{$reassessmentId}`)**: Serializes concurrent write requests per student/resource at the database session level and pairs with `InnoDB` transactions (`RuntimeEngine`) for multi-table atomic writes.
   - **Optimistic Concurrency Revision Checks (`expected_revision`)**: Detects stale in-flight planner mutations from multiple browser tabs/sessions and aborts with `StalePlannerConflictException` if `current_revision !== expected_revision`.
4. **Honest Separation of Scores vs Outcomes**: Self-reported completion ("Done means..." confirmation + outcome notes) is strictly separated from assessed academic scores (`wp_cnm_test_scores`). Viewing hints or worked solutions is recorded separately from independent problem solving, and revealed reassessment feedback reschedules the next independent reassessment rather than permitting an immediate pass.
5. **Video Playback Invariance**: Video playback progression, pause events, and timers **must never auto-complete tasks**. Task completion requires deliberate student outcome confirmation.
6. **Connected Learning Loops**:
   - Lessons opened from the plan include `?return_to=plan` (`← Return to Plan`); lessons opened from REFOCUS Overview include `?return_to=refocus_home` (`← Return to REFOCUS`); lessons and checkpoint question anchors opened from Rank Snapshot include `?return_to=rank_snapshot` (`← Return to Rank Snapshot`) and `#checkpoint-q-{qId}`.
   - Focus Block setup opened from REFOCUS Overview (`?focus_task_id={id}&return_to=refocus_home`) displays the canonical `power_planner` mission context and passes `mission_id` on deliberate session start without auto-starting timers or auto-completing tasks.
   - The Chapter Workspace provides a `📅 + Add to plan` action that idempotently schedules study/practice blocks with duration and explicit completion conditions into the canonical planner store.

---

## 3. Local-Site Standing Execution Requirement

All feature implementations, repairs, and migrations must be delivered directly to the active local WordPress installation:

- **Target Path**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`
- **Active Plugin**: `app\public\wp-content\plugins\cnm-dashboard`
- **Local Host URL**: `http://cnm-student-dashboard.local`
- **Local Service Management**:
  - Always let **Local manage runtime services** (observed configuration: MySQL on port `10012`, PHP-CGI on port `10010`, Nginx on port `80`/`10011`). Local ports are observed configuration for this environment, not fixed architectural requirements. Let Local supervise and determine port assignment.
  - **Never launch manual daemon processes** (such as standalone `mysqld` or `nginx`) that conflict with Local's sockets or lock the database directory.
  - Test every changed journey through `http://cnm-student-dashboard.local` using disposable test accounts.
  - Leave Local services running after every build. Never declare a task "complete" if the local site is inaccessible or returning service errors.

### 3.1 Historical Academic Database Invariants (Must Remain 100% Intact)
Every test suite and deployment must audit and preserve these non-negotiable database records:
1. **Student 96 score row 167**: Must exist with `score_obtained = 175.00` in `wp_cnm_test_scores`.
2. **Student 96 universal tool states**: Must contain **exactly 17 rows** in `wp_cnm_universal_tool_states`.
3. **Student 95 invariant row 24**: Must remain present and unmodified in `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`).
4. **Founder review records**: Historical review IDs `336` and `337` in `wp_cnm_review_history` must remain untouched.

---

## 4. Implementation Sequence & Roadmap

- **Current Active Work**: **Agreed REFOCUS v1 Sequence & Connected Behaviour (Per-Tool Statuses Tracked Separately — Whole REFOCUS Phase Not Complete).**
  - **REFOCUS Rank Snapshot** (`b44ad5a` / `660dfe8`): **Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.**
  - **REFOCUS Home / Overview** (`268f348`): **Implemented; Local tests reported passing; source/visual review pending.**
  - **REFOCUS 90-Day Blueprint**: **Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.**
  - **REFOCUS Weekly Planner** (`/dashboard?refocus_tab=week#plan` & `#refocus-power-planner`): **Core weekly planning hub source-review closed; connected with 90-Day Blueprint & unified Rank Snapshot profiles; Local tests passing.**
  - **REFOCUS Daily Missions**: **Designed; not yet implemented through a new instruction.**
  - **Remaining REFOCUS v1 Tools in Sequence (`Focus Blocks`, `Mock Autopsy`, `Weekly Review` mentor-share review, `Strategy Sessions` content, `Progress & Wins`)**: **Tracked individually in Section 5.1 below; REFOCUS phase remains active and open.**
  - *(Prior milestones: Mentor / Tutor Workflows `1bdadbc` — Implemented & Verified on Local Site, under source review; REINFORCE `5602120` — five closure findings resolved in source review, supplied Local test evidence reviewed, content readiness remains pending.)*
- **Phase Progression Gate (Do Not Auto-Advance)**: **Do NOT mark the whole REFOCUS phase complete or automatically advance to REWIRE / RISE Integration.** Current work remains the agreed REFOCUS v1 tools and their connected behaviour (with individual tool statuses kept separate, and Daily Missions awaiting its explicit implementation instruction). REWIRE / RISE Integration is a later planned phase and must not begin without an explicit founder instruction.

```mermaid
flowchart TD
    CW["1. Chapter Workspace<br/><b>[ACCEPTED & REPAIRED]</b>"] --> REF["2. Connected REFOCUS Hub<br/><b>[FOCUSED CLOSURE SOURCE REVIEW COMPLETE]</b>"]
    REF --> REN["3. REINFORCE Academic Loop<br/><b>[SOURCE REVIEW COMPLETE; CONTENT READINESS PENDING]</b>"]
    REN --> MEN["4. Mentor / Tutor Workflows<br/><b>[IMPLEMENTED & VERIFIED — UNDER SOURCE REVIEW]</b>"]
    MEN --> REFP["4B. Agreed REFOCUS v1 Sequence (Per-Tool Statuses Separate)<br/>Rank Snapshot: <b>[SOURCE REVIEW COMPLETE; CONTENT PENDING]</b><br/>Home + 90-Day Blueprint: <b>[SOURCE/VISUAL REVIEW PENDING]</b><br/>Daily Missions: <b>[DESIGNED — NOT YET IMPLEMENTED]</b>"]
    REFP --> REW["5. REWIRE & RISE Integration<br/><b>[LATER PLANNED PHASE — DO NOT AUTO-ADVANCE]</b>"]
    REW --> PIL["6. Whole-Platform Readiness & Controlled Pilot<br/><b>[PLANNED]</b>"]

    classDef done fill:#1b3d22,stroke:#52c41a,color:#fff;
    classDef curr fill:#1a365d,stroke:#3182ce,color:#fff;
    classDef pending fill:#1f2421,stroke:#666,color:#aaa;

    class CW,REF,REN done;
    class MEN,REFP curr;
    class REW,PIL pending;
```

### Preserved Implementation Sequence:
1. **Chapter Workspace: Video-Led Learning Environment** `[ACCEPTED & REPAIRED]`  
   Dominant 16:9 player, contextual timestamped doubts, saved moments (bookmarks), checkpoint evaluation, next learning action, retry submission identity preservation, keyboard operability (Tab/Enter/Space).
2. **Connected REFOCUS: Study Strategy, Planning & Execution** `[Focused closure source review complete; Local test logs reviewed; mentor delivery deferred to the mentor/tutor phase.]`  
   My Roadmap (goal, horizon, 3 priorities) → Weekly Plan (7-day matrix, capacity warning) → Today's Work (overdue separation, "Done means..." condition, honest outcome notes, reopen, criterion-change reset) → Weekly Review (auto-summary, honest draft saving without false mentor sharing claims; obsolete hidden Share with Mentor control removed). Parent API restricted: private review drafts, personal reflections, and mentor questions strictly excluded by default.
3. **REINFORCE Academic Loop: Problem-Solving & Independent Practice** `[Five closure findings resolved in source review; supplied Local test evidence reviewed. Content readiness remains pending.]`  
   Central animated problem-solving lecture player (PDFs supplementary; missing real media surfaced explicitly), independent-attempt-first gating, separate recording of independent / assisted / solution-viewed activity, atomic answer + progress recording under shared checkpoint lock, question-level mistake capture to `/dashboard#revision`, honest spaced reassessments (wrong + revealed feedback reschedules via revision policy and blocks immediate independent pass), authoritative stored-item access scope, and file-redirected bounded Windows browser runners (`5602120`).
4. **Mentor / Tutor Workflows** `[IMPLEMENTED & VERIFIED ON LOCAL SITE — READY FOR SOURCE REVIEW]`  
   Schema `8.19.0` (`wp_cnm_mentor_shared_reviews`, `wp_cnm_mentor_review_feedback`); deliberate student weekly review sharing (immutable shared snapshots isolated from private working drafts and later draft edits; `"Shared"` shown only after persistence + assigned-mentor retrievability check; honest missing-assignment handling), assignment-enforced mentor retrieval (`/admin/mentoring`) clearly separating independent practice / assisted activity / self-reported task completion, mentor strategy feedback + concrete suggested next action, student deliberate idempotent scheduling into canonical `power_planner` without duplicate tasks, parent privacy stripping across all planner endpoints, and preserved contextual doubt connection (`/admin/doubts?search=...`).
4B. **Agreed REFOCUS v1 Sequence & Connected Behaviour** `[ACTIVE WORK — INDIVIDUAL TOOL STATUSES SEPARATE; DO NOT MARK WHOLE REFOCUS COMPLETE OR AUTO-ADVANCE TO REWIRE / RISE]`  
   Completing each REFOCUS v1 tool's core journey and canonical connections in sequence before optional enhancements: **REFOCUS Home (`Overview`)** (`/dashboard/refocus`, `268f348` — `Implemented; Local tests reported passing; source/visual review pending.`), **REFOCUS Rank Snapshot** (`/dashboard/refocus/rank-snapshot`, `b44ad5a` / `660dfe8` — `Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`), **REFOCUS 90-Day Blueprint** (`/dashboard#refocus-blueprint`, `/dashboard/refocus/blueprint` — `Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.`), **REFOCUS Weekly Planner** (`/dashboard?refocus_tab=week#plan` & `/dashboard#refocus-power-planner` — `Focused closure source review complete on core weekly planning hub; connected with 90-Day Blueprint & unified Rank Snapshot profiles; Local tests passing.`), **REFOCUS Daily Missions** (`Designed; not yet implemented through a new instruction.`), and remaining `EXECUTE` / `REVIEW & IMPROVE` tools tracked individually in Section 5.1. Separate content-readiness gaps (real syllabus subtopic authoring and verified historical exam-weightage data) remain open and are not marked complete because software tests pass.
5. **REWIRE / RISE Integration** `[LATER PLANNED PHASE — NOT STARTED; DO NOT AUTO-ADVANCE]`  
   REWIRE guided mindset and study-pattern stabilization (identity audit, barrier deconstruction, bug tracker, reset engine) and RISE exam-performance preparation and rehearsal (rehearsal tests, weakness tracking, exam-pressure protocols). Existing tool names do not authorise diagnostic claims. Do not start automatically; awaits completion of agreed REFOCUS page work and explicit instruction.
6. **Whole-Platform Readiness & Controlled Pilot** `[PLANNED]`  
   Parent observability portal modernization, unified admin switchboard consolidation, multi-role integration hardening, end-to-end performance verification, and controlled student pilot launch.

---

## 5. Current Accepted / Reported / Pending Status Register

| Domain / Subsystem | Current Delivery Status | Authoritative Routes | Primary Storage Tables | Key Automated Test Suites |
| :--- | :---: | :--- | :--- | :--- |
| **Shared Student Shell** | **Accepted (A)** | `/dashboard` | `wp_users`, `wp_usermeta` | `StudentExperienceIntegrationBrowserTest.js` |
| **Today Execution Queue** | **Accepted (A)** | `/dashboard#today` | `wp_cnm_universal_tool_states` (`power_planner`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Chapter Workspace (RECONNECT)** | **Accepted (A)** | `/dashboard/courses/lesson/{id}` | `wp_cnm_courses`, `wp_cnm_course_lessons`, `wp_cnm_lecture_progress`, `wp_cnm_lesson_bookmarks`, `wp_cnm_doubts` | `VideoLedChapterWorkspaceBrowserRunner.php` (`19.77s`, exit `0`) |
| **Contextual Doubts Engine** | **Accepted (A)** | `/wp-json/cnm-dashboard/v1/courses/lesson/{id}/doubt` | `wp_cnm_doubts` | `DoubtResolutionBrowserJourneyTest.js`, `VideoLedChapterWorkspaceBrowserRunner.php` |
| **Saved Moments (Bookmarks)** | **Accepted (A)** | `/wp-json/cnm-dashboard/v1/courses/lesson/{id}/bookmark` | `wp_cnm_lesson_bookmarks` | `VideoLedChapterWorkspaceBrowserRunner.php` |
| **Conceptual Checkpoints** | **Accepted (A)** | `/courses/checkpoints/{id}/submit` | `wp_cnm_checkpoints`, `wp_cnm_checkpoint_questions`, `wp_cnm_checkpoint_attempts` | `PhaseCCheckpointBackendTest.php`, `PhaseCCheckpointBrowserJourneyTest.js` |
| **REFOCUS Home (Overview)** | **Implemented; Local tests reported passing; source/visual review pending.** | `/dashboard/refocus`, `/wp-json/cnm-dashboard/v1/refocus/home` | `wp_cnm_universal_tool_states` (`power_planner`, `rank_snapshot`, `blueprint`), `wp_cnm_focus_sessions`, `wp_cnm_win_vault`, `wp_cnm_mentor_review_feedback`, `wp_cnm_courses`, `wp_cnm_live_sessions` | `RefocusHomeTest.php` (`67/67` pass, `4.19s`), `RefocusHomeBrowserRunner.php` (`15/15` pass, `14.17s`, exit `0`) |
| **REFOCUS Rank Snapshot** | **Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.** | `/dashboard/refocus/rank-snapshot`, `/dashboard#refocus-rank-snapshot`, `/wp-json/cnm-dashboard/v1/refocus/rank-snapshot/*` | `wp_cnm_universal_tool_states` (`rank_snapshot`), `wp_cnm_rank_snapshot_actions`, `wp_cnm_academic_subjects`, `wp_cnm_academic_topics`, `wp_cnm_academic_sub_topics`, `wp_cnm_practice_events`, `wp_cnm_checkpoint_attempts` | `RefocusRankSnapshotTest.php` (`101/101` pass, `3.36s`), `RefocusRankSnapshotBrowserRunner.php` (`23/23` pass, `17.15s`, exit `0`) |
| **REFOCUS 90-Day Blueprint** | **Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.** | `/dashboard#refocus-blueprint`, `/dashboard/refocus/blueprint`, `/wp-json/cnm-dashboard/v1/blueprint/*` | `wp_cnm_universal_tool_states` (`blueprint`, `power_planner`, `rank_snapshot`), `wp_cnm_universal_tool_history`, `wp_cnm_test_scores`, `wp_cnm_focus_sessions` | `RefocusBlueprintTest.php` (`40/40` pass, `3.03s`), `RefocusBlueprintBrowserRunner.php` (`17/17` pass, `11.12s`, exit `0`) |
| **REFOCUS Daily Missions (Dedicated Page)** | **Designed; not yet implemented (awaits new instruction).** |*(Currently routes to `/dashboard#today` execution queue)* | `wp_cnm_universal_tool_states` (`power_planner`) | — *(Not yet instructed)* |
| **Connected REFOCUS Hub** | **Focused closure source review complete; Local test logs reviewed; mentor delivery deferred to the mentor/tutor phase. (A)** | `/dashboard#plan` | `wp_cnm_universal_tool_states` (`power_planner`) | `RefocusPlanningJourneyTest.php` (71/71), `RefocusPrivacyScopingTest.php` (59/59), `RefocusPlanningBrowserRunner.php` (`30.21s`, exit `0`) |
| **My Roadmap** | **Accepted (A)** | `/dashboard#plan` (Roadmap tab) | `wp_cnm_universal_tool_states` (`data.roadmap`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Weekly Plan Matrix** | **Accepted (A)** | `/dashboard#plan` (Week tab) | `wp_cnm_universal_tool_states` (`data.planner`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Weekly Review Lifecycle** | **Focused closure source review complete; Local test logs reviewed; mentor delivery deferred to the mentor/tutor phase. (A)** | `/dashboard#plan` (Review tab) | `wp_cnm_universal_tool_states` (`data.reviews`) | `RefocusPlanningJourneyTest.php`, `RefocusPrivacyScopingTest.php`, `RefocusPlanningBrowserRunner.php` |
| **Spaced Repetition Queue** | **Accepted (A)** | `/dashboard#revision` | `wp_cnm_review_items`, `wp_cnm_review_history` | `ReinforceAcademicLoopTest.php`, `StudentExperienceIntegrationBrowserTest.js` |
| **REINFORCE Problem-Solving** | **Five closure findings resolved in source review; supplied Local test evidence reviewed; content readiness pending. (A)** | `/dashboard#practice`, `/dashboard/courses/lesson/{id}` | `wp_cnm_courses` (`product_code=reinforce`), `wp_cnm_practice_events`, `wp_cnm_practice_reassessments`, `wp_cnm_practice_reassessment_attempts` | `ReinforceAcademicLoopTest.php` (`112/112` pass, `6.48s`), `ReinforceRunnerTimeoutTest.php` (`20/20` pass, `8.67s`), `ReinforceAcademicLoopBrowserRunner.php` (`31.88s`, exit `0`) |
| **Mentor / Tutor Workflows** | **Implemented & Verified — Under Source Review (C)** | `/dashboard#plan` (Review tab), `/admin/mentoring`, `/mentoring/*` | `wp_usermeta` (`cnm_assigned_mentor_id`), `wp_cnm_mentor_shared_reviews`, `wp_cnm_mentor_review_feedback`, `wp_cnm_universal_tool_states` (`power_planner`), `wp_cnm_doubts` | `MentorTutorWorkflowTest.php` (`70/70` pass, `4.94s`), `MentorTutorWorkflowBrowserRunner.php` (`12/12` runner + `41/41` browser assertions pass, `31.33s`, exit `0`) |
| **REWIRE Barrier & Mindset** | **Reported (B)** | `/dashboard#support`, `/dashboard#rewire` | `wp_cnm_universal_tool_states` (`tool_type IN ('bug_tracker', 'reset_engine', ...)`) | `RewireRiseJourneysBrowserTest.js` |
| **RISE Exam Preparation** | **Reported (B)** | `/dashboard#progress` (`#exam-readiness`) | `wp_cnm_readiness_logs`, `wp_cnm_rise_card`, `wp_cnm_test_scores` | `RewireRiseJourneysBrowserTest.js` |
| **Parent Observability Portal** | **Reported; Privacy Restricted (B)** | `/parent`, `/plan/full` (parent read) | `wp_cnm_parent_student_mappings` | `RefocusPrivacyScopingTest.php`, `AdminNavigationWorkflowTest.php` |
| **Unified Admin Switchboard** | **Accepted (A)** | `/admin` | `wp_users`, `wp_cnm_courses`, `wp_cnm_crm_leads` | `AdminNavigationWorkflowTest.php` (83/83 pass), `AdminNavigationBrowserTest.js` |

*Status Legend*:  
- **Accepted (A)**: Completed, verified on real browser, unit tests passing, founder reviewed/accepted.  
- **Reported (B)**: Code implemented and passing tests, awaiting end-to-end integration closure.  
- **In Progress / Under Review (C)**: Active phase awaiting founder source-review closure.  
- **Pending Build (D)**: Next bounded build in sequence.  

### 5.1 Per-Tool REFOCUS v1 Inventory & Separate Status Register (Whole REFOCUS Phase Remains Open)

Each tool in the agreed REFOCUS v1 sequence is inventoried and tracked separately below so individual tool statuses never conflate and the overall REFOCUS phase is never marked complete prematurely:

| Sequence Group | REFOCUS v1 Tool | Primary Route(s) | Existing Functionality & Canonical Connections | Separate Individual Tool Status |
| :--- | :--- | :--- | :--- | :--- |
| **OVERVIEW** | **1. Overview (`REFOCUS Home`)** | `/dashboard/refocus`, `GET /refocus/home` | Server-authoritative navy-and-gold REFOCUS overview reading `power_planner`, `rank_snapshot`, `blueprint` (including 7-day availability map), `StudyActivityService`, `wp_cnm_win_vault`, `MentorWorkflowService`, and `LiveSessionRepository` with zero mutations on load and parent-safe links. | **Implemented; Local tests reported passing; source/visual review pending.** (`268f348`) |
| **ASSESS & PLAN** | **2a. Rank Snapshot** | `/dashboard/refocus/rank-snapshot`, `/dashboard#refocus-rank-snapshot` | `N/A → C → B → A` subtopic & chapter readiness assessment (`Unrated != N/A`), per-item `409` concurrency & `action_id` replay, Clear+Undo, separate REINFORCE question evidence drawer, read-only priorities preview, checked DB queries, and unified `ChapterPriorityEngine` profile sync. | **Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.** (`b44ad5a` / `660dfe8`) |
| **ASSESS & PLAN** | **2b. 90-Day Blueprint** | `/dashboard#refocus-blueprint`, `/dashboard/refocus/blueprint`, `/blueprint/*` | Connected REFOCUS journey bar; unified subtopic+chapter Rank Snapshot reader separating `N/A (Not started)` from `Unrated`; two-way availability sync (`power_planner` ↔ `blueprint` ↔ `REFOCUS Home`); checked DB queries (`source_unavailable` vs empty evidence); in-place recalculation diff without full-page reload; atomic transactional 7-day publishing (`power_planner` + `blueprint.published_info`) with clean titles, deduplication, completion preservation, and parent read-only view. | **Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.** |
| **ASSESS & PLAN** | **2c. Weekly Planner** | `/dashboard?refocus_tab=week#plan` (`connected-plan.php`), `/dashboard#refocus-power-planner` (`power-planner.php`) | 7-day capacity matrix, availability editor, `90-Day Blueprint` provenance badges & quick-nav (`90-Day Blueprint ↗`), unified `ChapterPriorityEngine::extractChapterAssessmentProfiles()` weak-node recovery reader in `power-planner.php`, and partial-save protection preserving `roadmap`/`reviews`/`assumptions`. | **Core weekly planning hub source-review closed; connected with 90-Day Blueprint & unified Rank Snapshot profiles; Local tests passing.** |
| **EXECUTE** | **3a. Daily Missions** | *(Routes to `/dashboard#today` execution queue)* | Dedicated Daily Missions page is designed; current execution queue operates on `/dashboard#today` (`overview.php`) and `#plan` Today tab (`connected-plan.php`) with Blueprint task provenance and self-reported outcome confirmation. | **Designed; not yet implemented through a new instruction.** |
| **EXECUTE** | **3b. Focus Blocks** | `/dashboard#focus-block`, `/refocus/session/*` | Pomodoro / custom focus timer (`wp_cnm_focus_sessions`), deliberate session start with canonical `mission_id` context (`?focus_task_id={id}&return_to=refocus_home`), zero auto-start or auto-completion, feeding `StudyActivityService` and Blueprint 7-day study telemetry. | **Existing core timer & mission-context handoff operational; full REFOCUS v1 sequence pass pending.** |
| **REVIEW & IMPROVE** | **4a. Mock Autopsy** | `/dashboard#refocus-autopsy`, `/mock-autopsy/*` | Test-mistake root-cause diagnosis over `wp_cnm_test_scores` (`ProductAccessMiddleware` `:rise,refocus`), planner follow-up task scheduling, and spaced-repetition review queue handoff (`/dashboard#revision`). | **Existing v1 tool operational & REFOCUS-entitlement wired; full REFOCUS v1 sequence pass pending.** |
| **REVIEW & IMPROVE** | **4b. Weekly Review** | `/dashboard?refocus_tab=review#plan`, `/mentoring/*` | Automated weekly scheduled/completed/unfinished summary, private student reflection draft saving, parent privacy stripping, and deliberate immutable mentor sharing + suggested next-action scheduling (`Schema 8.19.0`). | **Draft lifecycle source-review closed; Mentor / Tutor Workflows sharing & feedback under source review (`1bdadbc`).** |
| **REVIEW & IMPROVE** | **4c. Strategy Sessions** | `/dashboard/courses/{id}` (`product_code=refocus`), `/dashboard/live-sessions` | Separate routing for taught REFOCUS strategy lessons vs scheduled/recorded REFOCUS live webinars (`program_slug='refocus'`), with concise honest unavailable state when no non-fixture content is published. | **Routing & honest unavailable state implemented; published REFOCUS strategy content pending.** |
| **REVIEW & IMPROVE** | **4d. Progress & Wins** | `/dashboard#refocus-win-vault` | `wp_cnm_win_vault` separating `"Assessed"` achievements from `"Self-reported"` student wins, surfaced read-only in REFOCUS Home's momentum strip. | **Existing Win Vault operational & read-only Home momentum wired; full REFOCUS v1 sequence pass pending.** |

---

## 6. Current Commits & Feature Branches

- **Active Branch**: `feat/connected-refocus-planning-journey`
- **Base Milestone Commit**: `58f2aa1` (`feat/video-led-chapter-workspace`)
- **Key Milestones in Repository**:
  - `561e2cb`: Acceptance closure for Video-led Chapter Workspace.
  - `701c37a`: Chapter Workspace keyboard operability and moment removal fixes.
  - `51f60ee`: Doubt submission retry identity preservation.
  - `05bf7ba`: Core Connected REFOCUS Planning Journey (`My Roadmap → Weekly Plan → Today’s Work → Weekly Review`).
  - `70400ee`: Concurrency guard preventing simultaneous task-toggle race condition; final evidence screenshots.
  - `e19009a`: System execution baseline (`CNM_EXECUTION_BASELINE.md`) and agent operating instructions (`AGENTS.md`) documented and linked.
  - `a32aa20`: REFOCUS closure repair: parent API response restrictions, private review draft/reflection exclusion, and honest review draft saving (focused closure source review complete).
  - `b00e30e`: Initial REINFORCE Academic Loop implementation, practice events, mistake capture, and schema `8.18.0`.
  - `5602120`: REINFORCE closure defect repairs: honest spaced reassessment rescheduling (`409` on immediate pass after reveal), atomic locked answer + progress recording & client identity+payload retry lock, atomic reassessment transaction & write checks, authoritative stored-item access scope, and direct file-redirected Windows bounded runners + synthetic stall verification (focused source review complete; supplied Local test evidence reviewed).
  - `e500c3e`: Baseline status update recording REINFORCE closure package state.
  - `1bdadbc`: Connected Mentor / Tutor Workflows implementation, schema `8.19.0`, assignment-enforced `/admin/mentoring` console, immutable weekly review sharing, separated learning evidence, connected contextual doubts, idempotent suggestion-to-planner scheduling, and bounded backend/browser verification suites.
  - `38ccbbd`: Recorded Mentor / Tutor Workflows commit `1bdadbc` in `CNM_EXECUTION_BASELINE.md`.
  - `ea620cf`: Server-authoritative REFOCUS Home (`Overview`) page at `/dashboard/refocus` and read-only view-model endpoint `GET /wp-json/cnm-dashboard/v1/refocus/home`, preserving `/dashboard#plan`, `#today`, `#revision`, and course links, with bounded backend (`RefocusHomeTest.php` `57/57`) and headless Chrome (`RefocusHomeBrowserRunner.php` `15/15`) verification suites.
  - `9412cb6`: Recorded REFOCUS Home commit `ea620cf` in `CNM_EXECUTION_BASELINE.md`.
  - `1731a74`: Narrow REFOCUS Home integration corrections resolving Mock Autopsy access for REFOCUS-only students (`ProductAccessMiddleware` `:rise,refocus` on `/tests/add`, `/tests/history`, `/tests/{id}` + `#rise-autopsy` → `refocus-autopsy` alias + `$showRefocus` view gating without broadly granting RISE), Strategy Sessions taught-lesson vs live-webinar separation & honest unavailable state, and legacy chapter-level `rank_snapshot` rating recognition (`RefocusHomeTest.php` `64/64`, `RefocusHomeBrowserRunner.php` `15/15`, refreshed 6 PNG screenshots).
  - `268f348`: Scoped navy-and-gold REFOCUS Home theme (`assets/css/refocus-theme.css` under `.cnm-refocus-theme`), bundled local `Inter` variable font (`assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2`), subject accent pills (`#38BDF8` Physics, `#4ADE80` Chemistry, `#C084FC` Mathematics), shortened Priority / Setup / Unavailable Guidance copy with accessible disclosures (`#cnmRhWeightageDisclosure`, `#cnmRhHowRatingsCounted`), honest labelling of `ChapterWeightageData` `v2025.1` as an internal planning model assumption (removing unsupported numeric weightage from the Home summary), and refreshed 6 desktop/mobile PNG screenshots (`RefocusHomeTest.php` `67/67`, `RefocusHomeBrowserRunner.php` `15/15`).
  - `bef06b0` / `28de8ce`: REFOCUS Rank Snapshot (`Title: Rank Snapshot`, `Subtitle: Topic readiness assessment`) implemented at `/dashboard/refocus/rank-snapshot` (retaining `/dashboard#refocus-rank-snapshot` alias) as a backward-compatible upgrade of canonical `wp_cnm_universal_tool_states` (`tool_type = 'rank_snapshot'`), forward migration `8.20.0` (`wp_cnm_rank_snapshot_actions` idempotency ledger + additive `chapter_key`/`is_required`/`sort_order`/`is_test_fixture` taxonomy columns), curriculum subtopic authoring endpoint `POST /courses/admin/taxonomy/chapter-subtopics`, exact `N/A → C → B → A` self-assessments (`Unrated != N/A`), per-item optimistic concurrency (`409`) & idempotent retries, Clear + Undo, separate question-level REINFORCE evidence drawer, read-only suggested priorities preview with reserved `N/A` capacity, `ChapterPriorityEngine` / `BlueprintReadModelService` / `RefocusHomeService` 1:1 coverage sync, and bounded backend & headless Chrome verification suites.
  - `b44ad5a` / `660dfe8` / `8421b72`: Resolved three Rank Snapshot source-review findings (`Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`): (1) connected `BlueprintReadModelService::getCandidateChaptersWithPrerequisites()` and `gatherEvidenceInputs()` to the unified `readAuthoritativeChapterAssessments()` / `ChapterPriorityEngine::extractChapterAssessmentProfiles()` subtopic-and-chapter reader so subtopic-only `C`/`B`/`N/A` ratings drive Blueprint task proposals while keeping explicit `N/A` (`"not started"`) strictly distinct from `Unrated`; (2) removed invented `B` ratings from incomplete `A` assessments (`A + Unrated` stays `A` with separate `partially_rated` coverage and `INCOMPLETE_ASSESSMENT` completion guidance) and from `A + N/A` combinations (retains `N/A` untouched-content study needs across `ChapterPriorityEngine`, `BlueprintReadModelService`, `RefocusHomeService`, and `RankSnapshotService::getPrioritiesPreview()`); and (3) replaced unchecked `get_results(...) ?: []` / `get_row` / `get_var` / `getCurrentState` calls in `RankSnapshotService` and `PracticeLoopRepository::getEventsByQuestion()` with checked `$wpdb->last_error` query guards so real MySQL failures return `HTTP 503` unavailable/retry or `evidence_unavailable = true` (`"Test evidence unavailable"`) and never masquerade as `"No recorded evidence yet"` or `"Subtopics not configured"` (`RefocusRankSnapshotTest.php` `101/101`, `RefocusRankSnapshotBrowserRunner.php` `23/23`).
  - `90-Day Blueprint Core Journey & REFOCUS Connections` *(active branch commit recorded below)*: Completed core journey and upstream/downstream connections for **REFOCUS 90-Day Blueprint** (`/dashboard#refocus-blueprint`, standalone parent-safe `/dashboard/refocus/blueprint`, `/wp-json/cnm-dashboard/v1/blueprint/*`) while preserving Rank Snapshot untouched: separated `N/A (Not started)` vs `Unrated` canonical chapter counts; checked DB queries (`source_unavailable` vs empty baseline/telemetry/Snapshot/planner); two-way availability sync (`power_planner` ↔ `blueprint` ↔ `REFOCUS Home` 7-day map recognition); transactional `saveRawBlueprintState()` fix ensuring `publishToPlanner()` atomically commits `blueprint.published_info` alongside `power_planner` inside raw MySQL transactions; clean published task titles/provenance (`source = 'blueprint'`, `source_title = '90-Day Blueprint'`) across `PlanJourneyService`, `connected-plan.php`, `DashboardController`, and `overview.php`; unified `ChapterPriorityEngine::extractChapterAssessmentProfiles()` in `power-planner.php` + partial-save preservation of `roadmap`/`reviews`/`assumptions`; in-place DOM recalculation (`renderBlueprint`) eliminating full-page reload; and parent read-only scoping (`AccessPolicy`, `RefocusHomeController::showBlueprintWeb`, `RefocusHomeService::buildProgramNavigation`) (`RefocusBlueprintTest.php` `40/40`, `RefocusBlueprintBrowserRunner.php` `17/17`, `RefocusHomeTest.php` `67/67`, `RefocusPlanningJourneyTest.php` `71/71`, `RefocusPrivacyScopingTest.php` `59/59`).
- **Latest SHA-256 Manifest**: `MANIFEST_REFOCUS_RANK_SNAPSHOT_REPAIR_SHA256.txt` (lists every file inside `CNM_REFOCUS_Rank_SNAPSHOT_Repair_Review.zip` / `CNM_REFOCUS_Rank_Snapshot_Repair_Review.zip`; package hash recorded in `CNM_REFOCUS_Rank_Snapshot_Repair_Review.zip.sha256`; prior manifests preserved at `MANIFEST_REFOCUS_RANK_SNAPSHOT_SHA256.txt`, `MANIFEST_REFOCUS_HOME_SHA256.txt`, and `MANIFEST_REINFORCE_ACADEMIC_LOOP_SHA256.txt`).
- **Latest Review Archive**: `CNM_REFOCUS_Rank_Snapshot_Repair_Review.zip`. Rank Snapshot Repair Milestone Status: **Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.** (Initial Rank Snapshot archive `CNM_REFOCUS_Rank_Snapshot_Review.zip` `28de8ce` preserved. REFOCUS Home archive `CNM_REFOCUS_Home_Review.zip` `268f348`: Implemented; Local tests reported passing; source/visual review pending. REFOCUS 90-Day Blueprint: Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending. REFOCUS Daily Missions: Designed; not yet implemented through a new instruction. Mentor / Tutor Workflows `1bdadbc`: Implemented & Verified — Under Source Review. REINFORCE archive `CNM_REINFORCE_Academic_Loop_Review.zip` `5602120`: five closure findings resolved in source review; supplied Local test evidence reviewed; content readiness remains pending.)

---

## 7. Open Blockers & System Health

- **Architectural Blockers**: **None**.
- **Service & Infrastructure Health**:
  - MySQL, PHP 8.2, and Nginx running cleanly under Local supervision (`http://cnm-student-dashboard.local` returning `HTTP 200 OK`).
  - Zero port collisions, zero orphan test processes, and zero leftover disposable fixtures.
  - All protected historical database invariants verified intact.
- **Content & Source Limitations (Pending — Not Marked Complete by Passing Software Tests)**:
  - **REINFORCE content readiness remains pending.** Existing non-fixture REINFORCE lessons (`0 / 5` content-ready; see [`docs/REINFORCE_CONTENT_READINESS_REPORT.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/docs/REINFORCE_CONTENT_READINESS_REPORT.md)) currently reference local placeholder clips (`sample_lecture.mp4` via `LocalFixtureMediaProvider`) and lack `linked_concept_lesson_id` links (four of the five belong to historical `draft` courses preserved untouched). Optional hints and supplementary PDFs remain optional, and no new third-party CDN purchase or arbitrary question-count requirement is introduced.
  - **Verified historical exam-weightage data gap (pending — separate from software completion)**:
    - `ChapterWeightageData` (`DATASET_VERSION = 'v2025.1'`, `IS_VERIFIED_EXAM_FACT = false`) carries no archival exam-paper source or covered year range. Passing software tests verifies only that the UI and planning readers label `v2025.1` honestly as an internal planning model assumption (and omit unsupported numeric weightage from the REFOCUS Home summary); **verified historical exam-weightage data remains pending**.
    - Non-fixture taught REFOCUS strategy lessons (`wp_cnm_courses.product_code = 'refocus'` with published `wp_cnm_course_lessons`) and upcoming/recorded REFOCUS live webinars (`wp_cnm_live_sessions.program_slug = 'refocus'`) are not yet published in the live Local DB; Home renders the concise honest unavailable state (`"Strategy guidance isn't available yet."` / `"No published REFOCUS lessons or upcoming live sessions are available."`) without play icons or watch links.
  - **Real syllabus subtopic authoring & question-mapping content gap (pending — separate from software completion)**:
    - Live non-fixture academic taxonomy tables (`wp_cnm_academic_subjects`, `wp_cnm_academic_topics`, `wp_cnm_academic_sub_topics`) currently contain `4` subjects (`Mathematics`, `Physics`, `Chemistry`, `Biology`), `3` generic topics (`Algebra`, `Mechanics`, `Physical Chemistry`), and `5` generic subtopics — **`0 / 78` JEE and `0 / 89` NEET canonical syllabus chapters currently have authored required subtopics in production tables**, and existing non-fixture REINFORCE checkpoint lessons lack `sub_topic_id` subtopic taxonomy mappings.
    - Passing software tests used disposable `is_test_fixture = 1` taxonomy fixtures that are cleaned up post-run; **real syllabus subtopic authoring remains pending**. Rank Snapshot renders an honest `"Subtopics not configured"` banner on unauthored chapters while preserving chapter-level readiness assessment (`A`, `B`, `C`, `N/A`) without fabricating subtopics, renders `"No recorded evidence yet"` where no mapped REINFORCE question records exist, and provides `POST /wp-json/cnm-dashboard/v1/courses/admin/taxonomy/chapter-subtopics` (`CourseRepository::upsertChapterSubtopics`) so curriculum authors can populate real chapter subtopics incrementally.

---

## 8. Bounded Build Summary: Mentor / Tutor Workflows (Ready for Source Review)

> [!IMPORTANT]
> **REINFORCE CLOSURE STATUS**: `Five closure findings resolved in source review (5602120); supplied Local test evidence reviewed. Content readiness remains pending.`  
> **MENTOR / TUTOR WORKFLOWS STATUS**: `Implemented & verified on active Local site (Schema 8.19.0); ready for focused source review.`  
> **RANK SNAPSHOT REPAIR MILESTONE STATUS**: `Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`  
> **ACTIVE WORK & PROGRESSION GATE**: Current work remains the agreed **REFOCUS v1** tools and their connected behaviour with individual tool statuses kept separate (**REFOCUS Home** `268f348` — `Implemented; Local tests reported passing; source/visual review pending.`; **REFOCUS Rank Snapshot** `b44ad5a` / `660dfe8` — `Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`; **REFOCUS 90-Day Blueprint** — `Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.`; **REFOCUS Daily Missions** — `Designed; not yet implemented through a new instruction.`). **Do NOT mark the whole REFOCUS phase complete or automatically advance to REWIRE / RISE Integration.**

The **Mentor / Tutor Workflows** bounded build reuses existing mentor/tutor roles (`mentor`, `tutor`, `cnm_tutor`, `instructor`, `manage_cnm_doubts`), `cnm_assigned_mentor_id` student assignments (`OnboardingJourneyService::assignMentor`), contextual doubt workflows (`wp_cnm_doubts`), canonical planner/review storage (`power_planner`), and dashboard/admin components:

1. **Deliberate Weekly Review Sharing & Immutable Shared Snapshots (`wp_cnm_mentor_shared_reviews`)**:
   - Private review drafts remain private in the student's workspace (`Save Review Draft`).
   - Deliberate sharing (`POST /mentoring/reviews/share`) persists an immutable shared snapshot that later draft edits never silently alter, showing `"Shared"` only after server persistence and assigned-mentor retrievability verification (`getShareForAssignedMentor`).
   - Missing mentor assignments are handled honestly (`409 no_mentor_assigned` server-side; `"No Mentor Assigned Yet"` notice and no share button client-side).
2. **Assignment-Enforced Mentor Retrieval & Separated Learning Evidence (`/admin/mentoring`, `GET /mentoring/mentor/students/{id}`)**:
   - Assigned mentors retrieve shared reviews and learning evidence clearly separating **independent practice** (server-assessed unaided solves, spaced reassessments, verified test scores), **assisted / solution-viewed activity** (never counted as independent solves), and **self-reported task completion** (`"Done means..."` planner blocks).
   - Strict server-side assignment enforcement (`403` for unassigned mentors, other students, and parents; `401` for anonymous callers; `PlanJourneyService::filterPlanForParent` and `filterPlannerDataForParent` strip all mentoring/review/feedback data).
3. **Mentor Strategy Feedback, Concrete Suggested Next Action & Connected Contextual Doubts (`wp_cnm_mentor_review_feedback`)**:
   - Assigned mentors submit written feedback and a concrete suggested next action (`title`, `subject`, `task_type`, `duration_minutes`, `"Done means..."` `completion_criterion`, `target_date`, optional `lesson_id`).
   - Students read feedback in `#plan` (`Weekly Review` tab) and deliberately schedule the action into canonical `power_planner` (`POST /mentoring/suggestions/{id}/add-to-plan`) without duplicate tasks across retries, reloads, or new `action_id`s.
   - Contextual lesson doubts (`wp_cnm_doubts`) are surfaced with lecture/timestamp references and deep-linked directly into the existing `/admin/doubts?search=...` Doubt Desk rather than creating a disconnected second doubt inbox.
4. **Local Verification Evidence Recorded**:
   - `tests/Sprint1/MentorTutorWorkflowTest.php`: `70 / 70` passed (`4.94s`, exit `0`)
   - `tests/Sprint1/MentorTutorWorkflowBrowserRunner.php`: `12 / 12` runner checks + `41 / 41` headless Chrome assertions passed (`31.33s`, exit `0`)
   - `tests/Sprint1/RefocusPrivacyScopingTest.php`: `59 / 59` passed (`2.85s`, exit `0`)
   - `tests/Sprint1/RefocusPlanningJourneyTest.php`: `71 / 71` passed (`2.65s`, exit `0`)
   - `tests/Sprint1/RefocusPlanningBrowserRunner.php`: passed (`42.60s`, exit `0`)
   - `tests/Sprint1/AdminNavigationWorkflowTest.php`: `83 / 83` passed (`32.24s`, exit `0`)

### 8.1 Bounded Page Delivery: REFOCUS Home / Overview (`Implemented; Local tests reported passing; source/visual review pending.`)

> [!NOTE]
> **REFOCUS HOME STATUS**: `Implemented; Local tests reported passing; source/visual review pending.` (`268f348`)  
> This bounded delivery implements **REFOCUS Home (`Overview`)** (`/dashboard/refocus`, `GET /wp-json/cnm-dashboard/v1/refocus/home`). **REFOCUS Rank Snapshot** is tracked in Section 8.2 below (`Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`), **REFOCUS 90-Day Blueprint** is tracked in Section 8.3 below (`Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.`), **REFOCUS Daily Missions** is designed and awaits a new implementation instruction, **Mentor / Tutor Workflows (`1bdadbc`)** remains under source review, **REINFORCE (`5602120`)** remains source-review closed with content readiness pending, and **do not mark the whole REFOCUS phase complete or automatically advance to REWIRE / RISE Integration**.

1. **Stable Route, Scoped UI & Preserved Workspace Links**:
   - Dedicated server-rendered route `GET /dashboard/refocus` (`RefocusHomeController::showHomeWeb`) and read-only JSON endpoint `GET /wp-json/cnm-dashboard/v1/refocus/home` (`RefocusHomeController::getHomeData`) enforcing authentication (`401` / `/login`), student ownership or linked-parent delegation (`403`), and `refocus` product entitlement (`403`).
   - Standalone `Overview` navigation item visibly separated above `ASSESS & PLAN` (`Rank Snapshot`, `90-Day Blueprint`, `Weekly Planner`), `EXECUTE` (`Daily Missions`, `Focus Blocks`), and `REVIEW & IMPROVE` (`Mock Autopsy`, `Weekly Review`, `Strategy Sessions`, `Progress & Wins`), mapped to real destinations with honest unavailable indicators where unentitled or unpublished and zero broken `/dashboard#plan`, `#today`, `#revision`, `#refocus`, `#rise-autopsy`, or course links.
   - Scoped `.cnm-refocus-theme` / `.cnm-rh-*` navy-and-gold theme (`assets/css/refocus-theme.css` — `#070E1B` page, `#080F1D` rail, `#111A2B` card, `#162238` raised/inset, `#2B3B52` border, `#F4F7FC` primary text, `#BBC7D8` secondary text, `#F2B84B` / `#FFCA66` / `#17120A` gold accent, `#38BDF8` Physics / `#4ADE80` Chemistry / `#C084FC` Mathematics subject pills, reusable for future approved REFOCUS pages without globally overriding other tools) paired with locally bundled `Inter` variable font (`assets/fonts/inter/Inter-VariableFont_slnt,wght.woff2`, verified loaded via `document.fonts.check`) and responsive layout (`1366px` desktop 2-column grid + unclipped `100vh` left rail; `390px` and `360px` mobile accessible drawer with `Escape` focus restoration, stacked mission CTAs, natural long-title wrapping, `16px` body text, `>= 14px` supporting copy, `>= 44×44px` interactive targets, WCAG AA `>= 6.26:1` verified contrast, `:focus-visible`, and `prefers-reduced-motion`).
2. **Authoritative Read-Only Domain Model & Concise Honest Presentation (`RefocusHomeService::getHomeViewModel`)**:
   - Reads directly from canonical `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`, `rank_snapshot`, `blueprint`), `CourseRepository`, `ChapterPriorityEngine` / `ChapterWeightageData`, `StudyActivityService`, `wp_cnm_win_vault` (read-only), `MentorWorkflowService` (excluding private mentor feedback from parent views), and `LiveSessionRepository` (`program_slug = 'refocus'`).
   - Strictly **zero database mutations on page load** (never creates tasks, completes work, awards points/wins, updates streaks, or modifies ratings).
   - Implements States **A** (incomplete canonical mission today), **B** (first visit: no ratings and no plan), **C** (setup in progress: concise coverage `"X of Y chapters fully rated"` — never labelled mastery — plus separate `"N chapters partially rated"`, `"Rate a chapter at a time. Continue whenever you're ready."`, and accessible `"How ratings are counted"` disclosure `#cnmRhHowRatingsCounted`), **D** (plan exists, nothing scheduled today), **E** (today's missions completed), and **`state_unavailable`** (`HTTP 503` distinct recovery state with bounded 3-attempt retry that never resembles a new student or empty plan).
   - **Priority Card & Honest Weightage**: Keeps one clear reason (`"Advanced practice needed · Your rating: B"` for `B`, `"Concept needs work · Your rating: C"` for `C`) and at most one brief supporting sentence naming the linked lesson or prerequisite when supported. Moves detailed evidence/source explanations into `#cnmRhWeightageDisclosure`, keeps unsupported numeric weightage out of the Home summary, and explicitly labels `ChapterWeightageData` `v2025.1` (`IS_VERIFIED_EXAM_FACT = false`, no archival paper source or covered year range) as an internal planning model assumption rather than measured historical exam weightage.
   - Connected canonical task handoffs across Lesson Player (`?return_to=refocus_home` → `← Return to REFOCUS`), Focus Block setup (`?focus_task_id={id}&return_to=refocus_home` passing `mission_id` without auto-starting timers or auto-completing missions), and Daily Missions (`Cancelled` exclusion, canonical ID deduplication, and explicit numeric duration summation matching Home 100%).
3. **Resolved Integration Boundaries (Mock Autopsy, Strategy Sessions & Legacy Chapter Ratings)**:
   - **Mock Autopsy**: Mapped to `AccessPolicy::PRODUCT_REFOCUS` (`#refocus-autopsy`, with legacy `#rise-autopsy` hash normalized cleanly to `refocus-autopsy` in `assets/js/app.js` and `#page-refocus-autopsy` server-gated on `$showRefocus`). Underlying student test-evidence pages (`/tests/add`, `/tests/history`, `/tests/{id}`) accept `:rise,refocus` in `ProductAccessMiddleware` while `TestController` and `MockAutopsyRepository` enforce `readiness_meter || mock_autopsy` tool authorization, parent read-only restrictions, and strict `student_id` ownership over `wp_cnm_test_scores`—without broadly granting RISE entitlement (genuinely RISE-specific features such as `exam_readiness`, `brain_dump`, `fear_deconstructor`, `panic_detector`, and `rise_card` remain strictly gated to `rise`).
   - **Strategy Sessions**: Inspects taught REFOCUS strategy lessons (`wp_cnm_courses` / `wp_cnm_course_lessons` with `product_code = 'refocus'` and `is_test_fixture = 0`) separately from scheduled/live/recorded REFOCUS live webinars (`wp_cnm_live_sessions` with `program_slug = 'refocus'`, excluding ended unrecorded meetings). Taught lessons are labeled `STRATEGY LESSON` / `Strategy Lessons` and routed to `/dashboard/courses/{id}` or `/dashboard/courses/lesson/{id}?return_to=refocus_home` (omitting duration when `duration_seconds = 0`); live webinars are labeled `LIVE STRATEGY WEBINAR` / `Strategy Sessions (Live)` and routed to `/dashboard/live-sessions` without fake video-catalogue play affordances; when neither is published (the current non-fixture DB state), Home shows the concise unavailable state (`"Strategy guidance isn't available yet."` / `"No published REFOCUS lessons or upcoming live sessions are available."`) with zero play icons, watch actions, fabricated lessons, or durations.
   - **Legacy Chapter Ratings**: Recognises existing chapter-level `rank_snapshot` `grades` (`assessment_granularity = 'chapter_legacy'`, `legacy_chapter_rated_chapters > 0`, `rated_subtopics_count = 0`) without calling those students unassessed or claiming subtopics were rated (`"X of Y chapters rated (chapter-level)"`, with chapter-level provenance and `"0 subtopics rated"` in `#cnmRhHowRatingsCounted`). When required subtopics are introduced on a chapter during future subtopic assessment, legacy chapter-only ratings transition cleanly to `partially_rated_chapters` (`0` subtopics rated, preserving `chapter_lookup_ratings` for priority explanations) until every required subtopic receives an explicit rating.
4. **Focused Verification & Regression Evidence**:
   - `tests/Sprint1/RefocusHomeTest.php`: `67 / 67` passed (`4.02s`, exit `0`)
   - `tests/Sprint1/RefocusHomeBrowserRunner.php` + `RefocusHomeBrowserTest.js`: `15 / 15` runner checks + all headless Chrome desktop (`1366px`) & mobile (`390px`, `360px`) assertions and 6 refreshed navy-and-gold screenshots passed (`14.17s`, exit `0`, `0` JS errors)
   - `tests/Sprint1/RefocusPlanningJourneyTest.php`: `71 / 71` passed (`1.90s`, exit `0`)
   - `tests/Sprint1/RefocusPrivacyScopingTest.php`: `59 / 59` passed (`1.50s`, exit `0`)
   - `tests/Sprint1/MentorTutorWorkflowTest.php`: `70 / 70` passed (`2.69s`, exit `0`)
   - `tests/Sprint1/RefocusPlanningBrowserRunner.php`: passed (`27.82s`, exit `0`)

### 8.2 Bounded Page Delivery: REFOCUS Rank Snapshot (`Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`)

> [!NOTE]
> **REFOCUS RANK SNAPSHOT STATUS**: `Focused source review complete; supplied Local tests passing; curriculum/content readiness pending.`  
> This bounded delivery (`b44ad5a` / `660dfe8`) upgrades the existing **`rank_snapshot`** universal tool into the standalone **REFOCUS Rank Snapshot** page (`/dashboard/refocus/rank-snapshot` + `/dashboard#refocus-rank-snapshot` alias) and preserves its current implementation untouched. Current work continues through the agreed **REFOCUS v1** sequence with individual tool statuses kept separate (**REFOCUS Home `268f348`**: `Implemented; Local tests reported passing; source/visual review pending.`; **REFOCUS 90-Day Blueprint**: `Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.`; **REFOCUS Daily Missions**: designed, not yet implemented through a new instruction). **Do NOT mark the whole REFOCUS phase complete or automatically advance to REWIRE / RISE Integration.**

1. **Authoritative Data Contract & Forward Migration `8.20.0` (`AddRankSnapshotTaxonomyAndActionsMigration`)**:
   - Upgrades canonical `wp_cnm_universal_tool_states` (`tool_type = 'rank_snapshot'`, `tool_key = 'default'`) without introducing a competing rating store:
     - Preserves historical chapter-level `grades` (`md5("{$classNorm}_{$subject}_{$chapName}")`, plus legacy 12-char MD5 & chapter-title readers) untouched and **never** copies a chapter rating onto its subtopics.
     - Extends `data` backward-compatibly with `schema_version = 2`, `document_revision`, `chapter_ratings[chap_id] = {rating, rated_at, item_revision}`, and `subtopic_grades[sub_topic_id]` + `subtopic_ratings[sub_topic_id] = {rating, rated_at, item_revision, chap_id, topic_id}` keyed by stable integer `sub_topic_id`s.
   - Forward migration `8.20.0` adds `chapter_key`, `class_level`, `exam_scope`, `sort_order`, `is_test_fixture` to `wp_cnm_academic_topics`; `is_required`, `sort_order`, `is_test_fixture` to `wp_cnm_academic_sub_topics`; and idempotency ledger table `wp_cnm_rank_snapshot_actions` (`UNIQUE KEY uniq_student_action (student_id, action_id)`).
   - Curriculum authoring endpoint `POST /wp-json/cnm-dashboard/v1/courses/admin/taxonomy/chapter-subtopics` (`CourseAdminController::upsertChapterSubtopics`, `CourseRepository::upsertChapterSubtopics`) maps authored required subtopics to canonical syllabus `chapter_key`s.
2. **Exact Rating Semantics, Reliable Mutations, Clear + Undo & Concurrency**:
   - Enforces exact option order **`N/A → C → B → A`** with Section 4 definitions (`N/A`: `Not yet taught, read or started.`; `C`: `Cannot understand the concepts.`; `B`: `Understands concepts but cannot solve advanced questions.`; `A`: `Understands concepts and can solve the toughest problems.`), `"Unrated is different from N/A."`, and `"These are student self-assessments, not verified mastery."`
   - Never preselects `N/A` for missing data, rejects invalid values (`D`, `E`, `''`, numbers) server-side (`400`), awards zero XP/mastery/academic scores for rating topics, and never overwrites student ratings from test scores.
   - Per-item atomic mutations (`POST /rate`, `POST /clear`, `POST /undo`) serialize per student via MySQL advisory lock `cnm_rank_snapshot_lock_{$studentId}`, enforce per-item `expected_item_revision` optimistic concurrency (`HTTP 409` returning authoritative `server_item` with Keep/Apply resolution), replay identical `action_id` retries idempotently (`wp_cnm_rank_snapshot_actions`), and persist failed-request recovery drafts in student-scoped `localStorage` (`cnm_rs_recovery_v1_u{studentId}`).
3. **Syllabus Accuracy, Coverage Sync, Non-Fabricated Assessment Interpretation, Separate Question Evidence & Checked DB Queries**:
   - Dynamically loads JEE (`Physics`, `Chemistry`, `Mathematics`) vs NEET (`Physics`, `Chemistry`, `Biology`) and Class `11` / `12` / `11 & 12` chapters from student metadata; displays concise actual syllabus coverage counts (`"X of Y chapters fully rated"`, `"Z partly rated"` — never rendering misleading mockup percentages or mastery labels) in 1:1 agreement with `RefocusHomeService`, `ChapterPriorityEngine::extractChapterAssessmentProfiles()`, and `BlueprintReadModelService`.
   - **Unified Subtopic-to-Blueprint Task Connection & Honest Coverage Separation (Source-Review Findings 1 & 2)**:
     - Both `BlueprintReadModelService::gatherEvidenceInputs()` and `BlueprintReadModelService::getCandidateChaptersWithPrerequisites()` share `readAuthoritativeChapterAssessments()` (`ChapterPriorityEngine::extractChapterAssessmentProfiles()`), so subtopic-only `C`, `B`, and `N/A` ratings drive Blueprint 7-day task proposals even when legacy `grades` is empty, while keeping explicit `N/A` (`"not started"`) strictly distinct from `Unrated` (unrated chapters remain omitted rather than counted as `N/A`).
     - Partly assessed `A`-only chapters (`A + Unrated`) remain `A` (never turning into a false `B` application gap) with separate `coverage_state = 'partially_rated'` / `priority_level = 'INCOMPLETE_ASSESSMENT'` recommending finishing remaining subtopic ratings; `A + N/A` chapters retain `N/A` untouched-content study needs without manufacturing a `B` diagnosis.
   - **Real Database Query-Failure Detection vs Empty States (Source-Review Finding 3)**:
     - `RankSnapshotService` (`runCheckedDbCall`, `wpdbGetResultsChecked`, `wpdbGetRowChecked`, `wpdbGetVarChecked`) and `PracticeLoopRepository::getEventsByQuestion()` inspect `$wpdb->last_error` and return type (while temporarily suppressing raw HTML error printing) so actual MySQL query failures on checkpoint attempts, question tags, practice events, tool states, or academic taxonomy return `HTTP 503` (`rank_snapshot_unavailable` / `evidence_unavailable` / `priorities_unavailable`) or `evidence_unavailable = true` (`"Test evidence unavailable"` + Retry) and **never** masquerade as `"No recorded evidence yet"` or `"Subtopics not configured"`.
   - Separates independent REINFORCE checkpoint question solves (`Independent answers: X of Y correct`) from `assisted` / `solution_viewed` activity (`PracticeLoopRepository::deriveMode`), excludes unmapped chapter-only questions and manual aggregate `wp_cnm_test_scores` (`"No recorded evidence yet"` vs `HTTP 503` unavailable + Retry), redacts correctness/explanations on unfinished attempts, and deep-links `View question →` to `/dashboard/courses/lesson/{id}?return_to=rank_snapshot#checkpoint-q-{qId}`.
   - `GET /priorities-preview` (`Review priorities`) performs **zero mutations** to `power_planner`, excludes unrated topics, surfaces `incomplete_assessments` for partly rated chapters, ranks `C` ahead of comparable `N/A` and `B`, reserves recommendation capacity for explicit `N/A` topics so untouched content is not indefinitely postponed, separates `A` into `Maintenance & reassessment`, honestly labels `v2025.1` weightage as an internal planning model assumption, and supports deliberate idempotent `Add to today's plan` (`POST /plan/task/create`).
4. **Focused Verification & Regression Evidence (Bounded Windows-Safe Runners)**:
   - `tests/Sprint1/RefocusRankSnapshotTest.php`: `101 / 101` passed (`3.36s`, exit `0`; logs: `scratch/refocus_rank_snapshot_review_fixes_test.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusRankSnapshotBrowserRunner.php` + `RefocusRankSnapshotBrowserTest.js`: `23 / 23` runner checks + all 11 headless Chrome desktop (`1366×900`) & mobile (`390×844`, `360×800`) steps and 12 binary PNG screenshots passed (`17.15s`, exit `0`, `0` JS errors; logs: `scratch/refocus_rank_snapshot_review_fixes_browser.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusHomeTest.php`: `67 / 67` passed (`4.07s`, exit `0`; logs: `scratch/refocus_rank_snapshot_review_reg_home.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusPlanningJourneyTest.php`: `71 / 71` passed (`1.60s`, exit `0`; logs: `scratch/refocus_rank_snapshot_review_reg_plan.stdout.log`, `.stderr.log`)
5. **Separate Content-Readiness Gaps Retained (Not Complete)**:
   - **Real syllabus subtopic authoring** (`0 / 78` JEE and `0 / 89` NEET canonical syllabus chapters authored in production academic tables; REINFORCE subtopic question mappings pending) and **verified historical exam-weightage data** (`ChapterWeightageData` `v2025.1`, `IS_VERIFIED_EXAM_FACT = false`, lacking archival exam-paper source and covered year range) remain open content-readiness work and are **not** marked complete because the software tests pass.

### 8.3 Bounded Tool Delivery: REFOCUS 90-Day Blueprint — Core Journey & Connected Ecosystem (`Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.`)

> [!NOTE]
> **REFOCUS 90-DAY BLUEPRINT STATUS**: `Core journey & REFOCUS connections implemented; Local tests passing; source/visual review pending.`  
> Completes the core journey and canonical upstream/downstream connections of **`90-Day Blueprint`** (`ASSESS & PLAN` #2: `/dashboard#refocus-blueprint`, standalone parent-safe `/dashboard/refocus/blueprint`, `/wp-json/cnm-dashboard/v1/blueprint/*`) while preserving Rank Snapshot's implementation untouched. Individual REFOCUS v1 tool statuses remain separate (see Section 5.1); **do NOT mark the whole REFOCUS phase complete or automatically advance to REWIRE / RISE Integration.**

1. **Connected REFOCUS Journey Navigation, Entitlement Gating & Parent Read-Only Scoping**:
   - Connected journey navigation bar (`#cnmBpJourneyNav`) linking `← REFOCUS Overview` (`/dashboard/refocus`) → `1. Rank Snapshot` (`/dashboard/refocus/rank-snapshot`) → `2. 90-Day Blueprint` → `3. Weekly Planner →` (`/dashboard?refocus_tab=week#plan`) + `Today's Work ↗` (`/dashboard#today`).
   - `#page-refocus-blueprint` in `templates/dashboard/overview.php` is server-gated on `$showRefocus` so non-REFOCUS students see an honest entitlement notice without invoking `buildBlueprint()`.
   - Linked parents receive `HTTP 200` read-only access on `GET /wp-json/cnm-dashboard/v1/blueprint/state?student_id=...` (`AccessPolicy::$parentVisibleAllowlist`) and on standalone `GET /dashboard/refocus/blueprint?student_id=...` (`RefocusHomeController::showBlueprintWeb` + parent-scoped URLs in `RefocusHomeService::buildProgramNavigation()`), rendering `#cnmBpParentReadOnlyBadge` (`Read-Only Parent View`), hiding all mutation buttons, disabling inline inputs, and returning `HTTP 403` on all mutation endpoints (`POST /blueprint/draft`, `/save`, `/publish`) and for unlinked parents—while keeping `/dashboard` (`StudentRoleMiddleware`) strictly student/admin-only.
2. **Upstream Rank Snapshot & Evidence Connection, `N/A` vs `Unrated` Separation & Checked DB Queries**:
   - Consumes unified subtopic-and-chapter assessment profiles (`BlueprintReadModelService::readAuthoritativeChapterAssessments()` / `ChapterPriorityEngine::extractChapterAssessmentProfiles()`), keeping explicit `N/A (Not started)` strictly distinct from `Unrated` (`countCanonicalSyllabusChapters()`, `display_summary = "A: ... | B: ... | C: ... | N/A (Not started): ... | Unrated: ..."`), never manufacturing a false `B` from partial `A` (`A + Unrated`), and retaining untouched-content study needs for `A + N/A`.
   - Checked `$wpdb->last_error` query wrappers (`runCheckedDbCall`) across `wp_cnm_test_scores`, `wp_cnm_focus_sessions`, `wp_cnm_universal_tool_states`, and `RankSnapshotService` subtopic queries mark `source_unavailable = true` (`"Source Unavailable"` + `#cnmBpRetryRefreshBtn` Retry) on real SQL failures so query errors never masquerade as `"No assessments recorded"` or verified `0h` study.
3. **Two-Way Availability Sync & In-Place Recalculation Diff (Zero Full-Page Reload)**:
   - Prefills weekly availability from canonical `power_planner` (`assumptions.weekly_availability_hours` / `daily_availability_hours`) when Blueprint has no saved override, while `RefocusHomeService::evaluateAvailability()` recognizes Blueprint's 7-day availability map (`weekly_availability_hours = ['Monday' => 4.0, ...]`) for Step 2 setup readiness and weekly capacity allocation.
   - `Save & Recalculate Blueprint` (`POST /blueprint/draft`) updates the entire Blueprint workspace in-place via XSS-safe `renderBlueprint(bp, revisionDiff)` without reloading `/dashboard`, displaying `#cnmBpRevisionDiffBanner` (`additions`, `removals`, `moves`, preserved completed/manual counts, and honest unfinished past-task surfacing with zero silent rollover).
4. **Atomic Transactional Publishing to Weekly Planner & Clean Downstream Provenance**:
   - Fixed `BlueprintReadModelService::saveRawBlueprintState()` to check `!RuntimeEngine::isRawExternalTransactionActive()` before delegating to `RuntimeEngine::autosave()`, ensuring `publishToPlanner()` atomically commits both `power_planner` and `blueprint.published_info` (`published_task_ids`, `published_through_date`, `status = 'active'`) plus `wp_cnm_universal_tool_history` inside its MySQL advisory lock and `START TRANSACTION ... COMMIT` block (returning `HTTP 409` on concurrent manual-commitment capacity conflicts and `HTTP 503` on persistence failures).
   - Published blocks carry clean human-readable titles (`"{chapter} — {task_type}"`), `origin = 'blueprint'`, `source = 'blueprint'`, clean `notes` (without `[Blueprint: ...]` clutter), idempotent `blueprint_task_id` deduplication, and preserved student completion status/notes on re-publish—surfacing gold `90-Day Blueprint` / `Blueprint` provenance badges and `90-Day Blueprint ↗` quick navigation across `PlanJourneyService`, `connected-plan.php`, `DashboardController`, `overview.php`, and `power-planner.php` (with `UniversalToolRepository::saveState()` preserving `roadmap`, `reviews`, and `assumptions` on `schemaVersion` partial matrix saves).
5. **Bounded Verification & Affected Regression Evidence (Rank Snapshot Suites Not Rerun)**:
   - `tests/Sprint1/RefocusBlueprintTest.php`: `40 / 40` passed (`3.03s`, exit `0`; logs: `scratch/refocus_blueprint_backend.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusBlueprintBrowserRunner.php` + `RefocusBlueprintBrowserTest.js`: `17 / 17` runner checks + all headless Chrome desktop (`1366×900`), mobile (`390×844`), downstream Weekly Planner/Today handoff, and linked-parent read-only assertions + 6 binary PNG screenshots passed (`11.12s`, exit `0`, `0` JS errors; logs: `scratch/refocus_blueprint_browser.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusHomeTest.php`: `67 / 67` passed (`~4.5s`, exit `0`; logs: `scratch/refocus_home_regression_bp.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusPlanningJourneyTest.php`: `71 / 71` passed (`~1.6s`, exit `0`; logs: `scratch/refocus_planning_regression_bp.stdout.log`, `.stderr.log`)
   - `tests/Sprint1/RefocusPrivacyScopingTest.php`: `59 / 59` passed (`1.43s`, exit `0`; logs: `scratch/refocus_privacy_regression_bp.stdout.log`, `.stderr.log`)
   - **Retained Content-Readiness Gaps**: Real syllabus subtopic authoring (`0 / 78` JEE and `0 / 89` NEET canonical chapters authored in non-fixture taxonomy tables) and verified historical exam-weightage data (`ChapterWeightageData` `v2025.1`, `IS_VERIFIED_EXAM_FACT = false`) remain open and separate from software test completion.

---

## 9. Proposed Scope Changes (Founder Review)

> [!NOTE]
> All scope adjustments, feature requests, or modifications to program meanings must be recorded here and explicitly approved by the founder before implementation. Agents must **never alter scope implicitly**.

| # | Proposal Date | Proposed Change | Rationale | Affected Subsystems | Founder Decision | Status |
|---|---|---|---|---|---|---|
| *None* | — | *No active pending scope change proposals.* | — | — | — | Current baseline active |
