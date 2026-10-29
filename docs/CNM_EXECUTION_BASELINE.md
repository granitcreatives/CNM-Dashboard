# CNM LMS Execution Baseline & System Authority

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Active Plugin**: `app/public/wp-content/plugins/cnm-dashboard`  
**Active Site URL**: `http://cnm-student-dashboard.local`  
**Document Status**: Active System Authority · Mandatory Pre-Implementation Reading  
**Last Updated**: 2026-10-29  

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
| **REFOCUS** | **Study strategy, planning, execution and mentorship.** | Strategic execution framework: My Roadmap (goals, horizons, up to 3 concrete priorities) → Weekly Plan (7-day matrix, availability capacity warning) → Today's Work (execution queue, overdue separation, honest outcome confirmation) → Weekly Review (automated summaries, reflection, question for mentor). Revision queue is one connected activity within REFOCUS. | `/dashboard#plan`, `/dashboard#today`, `/dashboard#revision` |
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
|    wp_cnm_lesson_bookmarks, wp_cnm_doubts, wp_cnm_checkpoint_attempts                           |
|  - Canonical Planner Store: wp_cnm_universal_tool_states (tool_type = 'power_planner')           |
|  - Spaced Repetition Queue: wp_cnm_review_items, wp_cnm_review_history                          |
|  - Verified Academic Scores: wp_cnm_test_scores                                                 |
+-------------------------------------------------------------------------------------------------+
```

### 2.1 Persistence & Store Rules
1. **Server Data is Authoritative; Scoped Recoverable Browser Drafts Allowed**: The server database is the authoritative production data store. Scoped recoverable browser drafts (such as in-flight form input recovery) are permitted for resilient student UX, but production state must always persist to the server database.
2. **Single Canonical Planner Store**: `Today's Work` (`#page-today` / `#cnm-tab-pane-today`) and `Weekly Plan` (`#cnm-tab-pane-week`) query and mutate the **same task block records** in `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`). There is zero synchronization drift between day and week views.
3. **Concurrency Control: Advisory Locking & Revision Checks (Described Separately)**:
   - **MySQL Advisory Locking (`cnm_planner_lock_{$studentId}`)**: Serializes concurrent write requests per student at the database session level to prevent simultaneous toggle race conditions and HTTP 502 collisions.
   - **Optimistic Concurrency Revision Checks (`expected_revision`)**: Detects stale in-flight mutations from multiple browser tabs/sessions and aborts with `StalePlannerConflictException` if `current_revision !== expected_revision`.
4. **Honest Separation of Scores vs Outcomes**: Self-reported completion ("Done means..." confirmation + outcome notes) is strictly separated from assessed academic scores (`wp_cnm_test_scores`). Self-reported study blocks never fabricate test grades.
5. **Video Playback Invariance**: Video playback progression, pause events, and timers **must never auto-complete tasks**. Task completion requires deliberate student outcome confirmation.
6. **Connected Learning Loops**:
   - Lessons opened from the plan include `?return_to=plan`.
   - The Chapter Workspace renders an explicit `← Return to Plan` link.
   - The Chapter Workspace provides a `📅 + Add to plan` action that idempotently schedules study blocks with duration and explicit completion conditions into the canonical planner store.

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

- **Immediate Next Action**: Package REINFORCE Academic Loop for source review; prepare next bounded build (Mentor / Tutor Workflows).
- **Next Bounded Build**: Connected REINFORCE Problem-Solving Journey (animated problem-solving teaching and independent practice).

```mermaid
flowchart TD
    CW["1. Chapter Workspace<br/><b>[ACCEPTED & REPAIRED]</b>"] --> REF["2. Connected REFOCUS<br/><b>[REPAIRS IMPLEMENTED; LOCAL TESTS REPORTED PASSING; SOURCE REVIEW PENDING]</b>"]
    REF --> REN["3. REINFORCE Academic Loop<br/><b>[NEXT BOUNDED BUILD]</b>"]
    REN --> MEN["4. Mentor / Tutor Workflows<br/><b>[PLANNED]</b>"]
    MEN --> REW["5. REWIRE & RISE Integration<br/><b>[PLANNED]</b>"]
    REW --> PIL["6. Whole-Platform Readiness & Controlled Pilot<br/><b>[PLANNED]</b>"]

    classDef done fill:#1b3d22,stroke:#52c41a,color:#fff;
    classDef curr fill:#1a365d,stroke:#3182ce,color:#fff;
    classDef next fill:#4d3b10,stroke:#faad14,color:#fff;
    classDef pending fill:#1f2421,stroke:#666,color:#aaa;

    class CW done;
    class REF curr;
    class REN next;
    class MEN,REW,PIL pending;
```

### Preserved Implementation Sequence:
1. **Chapter Workspace: Video-Led Learning Environment** `[ACCEPTED & REPAIRED]`  
   Dominant 16:9 player, contextual timestamped doubts, saved moments (bookmarks), checkpoint evaluation, next learning action, retry submission identity preservation, keyboard operability (Tab/Enter/Space).
2. **Connected REFOCUS: Study Strategy, Planning & Execution** `[REPAIRS IMPLEMENTED; LOCAL TESTS REPORTED PASSING; SOURCE REVIEW PENDING]`  
   My Roadmap (goal, horizon, 3 priorities) → Weekly Plan (7-day matrix, capacity warning) → Today's Work (overdue separation, "Done means..." condition, honest outcome notes, reopen, criterion-change reset) → Weekly Review (auto-summary, honest draft saving without false mentor sharing claims). Server data is authoritative; scoped recoverable browser drafts permitted. Parent API restricted: private review drafts, personal reflections, and mentor questions strictly excluded by default.
3. **REINFORCE Academic Loop: Problem-Solving & Independent Practice** `[IMPLEMENTED & PASSING; BROWSER VERIFIED; SOURCE REVIEW PENDING]`
   Animated problem-solving teaching, independent practice, structured drill workflows, stepwise worked solutions, and question-level mistake capture to spaced repetition queue (`/dashboard#revision`).
4. **Mentor / Tutor Workflows** `[PLANNED]`  
   Authorized tutor retrieval switchboard, student weekly review inspection, strategy feedback channel, and live mentorship session scheduling.
5. **REWIRE / RISE Integration** `[PLANNED]`  
   REWIRE guided mindset and study-pattern stabilization (identity audit, barrier deconstruction, bug tracker, reset engine) and RISE exam-performance preparation and rehearsal (rehearsal tests, weakness tracking, exam-pressure protocols). Existing tool names do not authorise diagnostic claims.
6. **Whole-Platform Readiness & Controlled Pilot** `[PLANNED]`  
   Parent observability portal modernization, unified admin switchboard consolidation, multi-role integration hardening, end-to-end performance verification, and controlled student pilot launch.

---

## 5. Current Accepted / Reported / Pending Status Register

| Domain / Subsystem | Current Delivery Status | Authoritative Routes | Primary Storage Tables | Key Automated Test Suites |
| :--- | :---: | :--- | :--- | :--- |
| **Shared Student Shell** | **Accepted (A)** | `/dashboard` | `wp_users`, `wp_usermeta` | `StudentExperienceIntegrationBrowserTest.js` |
| **Today Execution Queue** | **Accepted (A)** | `/dashboard#today` | `wp_cnm_universal_tool_states` (`power_planner`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Chapter Workspace (RECONNECT)** | **Accepted (A)** | `/dashboard/courses/lesson/{id}` | `wp_cnm_courses`, `wp_cnm_course_lessons`, `wp_cnm_lecture_progress`, `wp_cnm_lesson_bookmarks`, `wp_cnm_doubts` | `VideoLedChapterWorkspaceBrowserRunner.php`, `VideoLedChapterWorkspaceBrowserTest.js` |
| **Contextual Doubts Engine** | **Accepted (A)** | `/wp-json/cnm-dashboard/v1/courses/lesson/{id}/doubt` | `wp_cnm_doubts` | `DoubtResolutionBrowserJourneyTest.js`, `VideoLedChapterWorkspaceBrowserRunner.php` |
| **Saved Moments (Bookmarks)** | **Accepted (A)** | `/wp-json/cnm-dashboard/v1/courses/lesson/{id}/bookmark` | `wp_cnm_lesson_bookmarks` | `VideoLedChapterWorkspaceBrowserRunner.php` |
| **Conceptual Checkpoints** | **Accepted (A)** | `/courses/checkpoints/{id}/submit` | `wp_cnm_learning_checkpoints`, `wp_cnm_checkpoint_questions`, `wp_cnm_checkpoint_attempts` | `PhaseCCheckpointBackendTest.php`, `PhaseCCheckpointBrowserJourneyTest.js` |
| **Connected REFOCUS Hub** | **Repairs implemented; local tests reported passing; source review pending. (C)** | `/dashboard#plan` | `wp_cnm_universal_tool_states` (`power_planner`) | `RefocusPlanningJourneyTest.php` (71/71 pass), `RefocusPrivacyScopingTest.php` (59/59 pass), `RefocusPlanningBrowserRunner.php` (exit 0) |
| **My Roadmap** | **Accepted (A)** | `/dashboard#plan` (Roadmap tab) | `wp_cnm_universal_tool_states` (`data.roadmap`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Weekly Plan Matrix** | **Accepted (A)** | `/dashboard#plan` (Week tab) | `wp_cnm_universal_tool_states` (`data.planner`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Weekly Review Lifecycle** | **Repairs implemented; local tests reported passing; source review pending. (C)** | `/dashboard#plan` (Review tab) | `wp_cnm_universal_tool_states` (`data.reviews`) | `RefocusPlanningJourneyTest.php`, `RefocusPrivacyScopingTest.php` |
| **Spaced Repetition Queue** | **Accepted (A)** | `/dashboard#revision` | `wp_cnm_review_items`, `wp_cnm_review_history` | `StudentExperienceIntegrationBrowserTest.js` |
| **REINFORCE Problem-Solving** | **Pending Build (D)** | `/dashboard#practice` | `wp_cnm_courses` (`product_code=reinforce`), `wp_cnm_course_lessons` | `test_academic_loop_reconnect_reinforce.php` (initial) |
| **REWIRE Barrier & Mindset** | **Reported (B)** | `/dashboard#support`, `/dashboard#rewire` | `wp_cnm_universal_tool_states` (`tool_type IN ('bug_tracker', 'reset_engine', ...)` | `RewireRiseJourneysBrowserTest.js` |
| **RISE Exam Preparation** | **Reported (B)** | `/dashboard#progress` (`#exam-readiness`) | `wp_cnm_readiness_logs`, `wp_cnm_rise_card`, `wp_cnm_test_scores` | `RewireRiseJourneysBrowserTest.js` |
| **Parent Observability Portal** | **Reported; Privacy Restricted (B)** | `/parent`, `/plan/full` (parent read) | `wp_cnm_parent_student_mappings` | `RefocusPrivacyScopingTest.php`, `AdminNavigationWorkflowTest.php` |
| **Unified Admin Switchboard** | **Accepted (A)** | `/admin` | `wp_users`, `wp_cnm_courses`, `wp_cnm_crm_leads` | `AdminNavigationWorkflowTest.php` (83/83 pass), `AdminNavigationBrowserTest.js` |

*Status Legend*:  
- **Accepted (A)**: Completed, verified on real browser, unit tests passing, founder reviewed/accepted.  
- **Reported (B)**: Code implemented and passing tests, awaiting end-to-end integration closure.  
- **In Progress (C)**: Active development branch.  
- **Pending Build (D)**: Next bounded build in sequence.  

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
  - `a32aa20`: REFOCUS closure repair: parent API response restrictions, private review draft/reflection exclusion, and honest review draft saving.
  - `b00e30e`: REINFORCE Academic Loop implementation, practice events, mistake capture, and bounded runner hardening.
- **Latest SHA-256 Manifest**: `MANIFEST_REINFORCE_ACADEMIC_LOOP_SHA256.txt` (lists every file inside the package; package hash recorded in the sidecar `CNM_REINFORCE_Academic_Loop_Review.zip.sha256`).
- **Latest Review Archive**: `CNM_REINFORCE_Academic_Loop_Review.zip` (REINFORCE Academic Loop source-review package; SHA-256: `997c8dde5895c13e34814246af8c6ce01e0ac4650ae53c163521a0ee780fbe73`). Status: **Implemented; Local tests reported passing; source review pending.**
- **Prior Review Archive**: `CNM_REFOCUS_Closure_Source_Review.zip` (REFOCUS closure repair; SHA-256 manifest: `MANIFEST_REFOCUS_CLOSURE_SOURCE_REVIEW_SHA256.txt`).

---

## 7. Open Blockers & System Health

- **Architectural Blockers**: **None**.
- **Service & Infrastructure Health**:
  - MySQL, PHP 8.2, and Nginx running cleanly under Local supervision.
  - Zero port collisions or duplicate daemon processes.
  - REST endpoints responding with valid authentication and authorization enforcement.
- **Content & Production Notes**:
  - Courses currently use local fixture videos (`sample_lecture.mp4`). Production rollout requires linking signed Cloudflare Stream / BunnyCDN streams.
  - Syllabus exercise questions and PDF notes can be authoritatively seeded via Curriculum Manager (`/admin/courses`).

---

## 8. Next Bounded Build: Mentor / Tutor Workflows

> [!IMPORTANT]
> **IMMEDIATE ACTION**: Complete REFOCUS closure repairs (parent API response scoping, private review draft protection, honest draft saving).
> **NEXT BOUNDED BUILD**: Connected REINFORCE Problem-Solving Journey (animated problem-solving teaching and independent practice).

With the **REINFORCE Academic Loop** implemented and verified (91/91 backend unit/integration tests passing, full browser attempt and reassessment journeys verified with exit code 0, additive schema v8.18.0, and protected invariants 100% intact), the next bounded engineering increment is **Mentor / Tutor Workflows**:

1. **Authorized Tutor Retrieval Switchboard**:
   - Authorized mentors and tutors retrieve student study plans and weekly reviews.
   - Transparent, role-based inspection with explicit authorization checks.
2. **Student Weekly Review Inspection & Strategy Feedback**:
   - Read-only review of student weekly submissions (reflections, adjustments, mentor questions).
   - Direct feedback channel from mentors back into the student workspace.
3. **Preserve One-Workspace Architecture**:
   - Seamless progression across Chapter Workspace (RECONNECT), REFOCUS Study Strategy, REINFORCE Problem-Solving, and Mentor/Tutor workflows.
   - Continuous auditing of Student 96, Student 95, and founder database invariants.

---

## 9. Proposed Scope Changes (Founder Review)

> [!NOTE]
> All scope adjustments, feature requests, or modifications to program meanings must be recorded here and explicitly approved by the founder before implementation. Agents must **never alter scope implicitly**.

| # | Proposal Date | Proposed Change | Rationale | Affected Subsystems | Founder Decision | Status |
|---|---|---|---|---|---|---|
| *None* | — | *No active pending scope change proposals.* | — | — | — | Current baseline active |
