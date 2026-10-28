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
| **RISE** | **Exam-performance preparation and rehearsal.** | Full-spectrum exam simulation: diagnostic readiness meters, rehearsal test scoring, weakness radars, exam-pressure protocols, fear deconstruction, and panic trigger detection. | `/dashboard#practice` (`#rise-card`), `/dashboard#progress` (`#exam-readiness`) |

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
1. **Never Use Browser-Local Storage for Production State**: Prototype HTML/JS implementations (e.g. ChatGPT demo prototypes) use `localStorage` purely for interactive mockups. Production persistence must always use the authoritative WordPress database backend.
2. **Single Canonical Planner Store**: `Today's Work` (`#page-today` / `#cnm-tab-pane-today`) and `Weekly Plan` (`#cnm-tab-pane-week`) query and mutate the **same task block records** in `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`). There is zero synchronization drift between day and week views.
3. **Optimistic Locking & Concurrency Guard**: Any mutation to planner blocks must pass optimistic concurrency checks via MySQL advisory lock `cnm_planner_lock_{$studentId}` to prevent race conditions and conflicting concurrent updates.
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
  - Always let **Local manage runtime services** (MySQL on port `10012`, PHP-CGI on port `10010`, Nginx on port `80`/`10011`).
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

```mermaid
flowchart TD
    P1["1. Shared Shell & Today Queue<br/><b>[ACCEPTED]</b>"] --> P2["2. RECONNECT Playback & Progress<br/><b>[ACCEPTED]</b>"]
    P2 --> CW["3. Video-Led Chapter Workspace<br/><b>[ACCEPTED & REPAIRED]</b>"]
    CW --> REF["4. Connected REFOCUS Planning Journey<br/><b>[ACCEPTED & COMMITTED]</b>"]
    REF --> REN["5. REINFORCE Problem-Solving Journey<br/><b>[NEXT BOUNDED BUILD]</b>"]
    REN --> REW["6. REWIRE Mindset & Study-Pattern Journey<br/><b>[PENDING]</b>"]
    REW --> RIS["7. RISE Exam-Performance Preparation<br/><b>[PENDING]</b>"]
    RIS --> PAR["8. Parent Observability Portal Modernization<br/><b>[PENDING]</b>"]
    PAR --> ADM["9. Unified Admin Switchboard Consolidation<br/><b>[PENDING]</b>"]

    classDef done fill:#1b3d22,stroke:#52c41a,color:#fff;
    classDef next fill:#4d3b10,stroke:#faad14,color:#fff;
    classDef pending fill:#1f2421,stroke:#666,color:#aaa;

    class P1,P2,CW,REF done;
    class REN next;
    class REW,RIS,PAR,ADM pending;
```

### Sequence Details:
1. **Phase 1: Shared Shell & Today Execution Queue** `[ACCEPTED]`  
   Unified student shell, navigation bar, `#today` execution queue, task completion toggle.
2. **Phase 2: RECONNECT Concept Playback & Progress Isolation** `[ACCEPTED]`  
   Isolated video lecture player, watched coverage tracking, threshold enforcement, non-linear seek protection.
3. **Chapter Workspace: Video-Led Chapter Workspace** `[ACCEPTED & REPAIRED]`  
   Dominant 16:9 player, contextual timestamped doubts, saved moments (bookmarks), checkpoint evaluation, next learning action, retry submission identity preservation, keyboard operability (Tab/Enter/Space).
4. **Connected REFOCUS Planning Journey** `[ACCEPTED & COMMITTED]`  
   My Roadmap (goal, horizon, 3 priorities) → Weekly Plan (7-day matrix, capacity warning) → Today's Work (overdue separation, "Done means..." condition, honest outcome notes, reopen, criterion-change reset) → Weekly Review (auto-summary, draft vs shared).
5. **REINFORCE Problem-Solving Journey** `[NEXT BOUNDED BUILD]`  
   Animated problem-solving teaching, independent practice, structured drill workflows, stepwise solution review, question-level mistake capture to spaced repetition queue.
6. **REWIRE Mindset & Study-Pattern Journey** `[PENDING]`  
   Guided mindset tools, cognitive barrier reframing, bug tracker persistence, personal win vault, and study-pattern stabilization.
7. **RISE Exam-Performance Preparation Journey** `[PENDING]`  
   Diagnostic readiness index, exam rehearsal simulations, fear deconstruction, and panic trigger detector.
8. **Parent Observability Portal Modernization** `[PENDING]`  
   Read-only student plan visibility, weekly review sharing, attendance, and exam progress observability.
9. **Unified Admin Switchboard Consolidation** `[PENDING]`  
   Curriculum manager, lead/identity reconciliation, doubt resolution switchboard, and live session scheduling.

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
| **Connected REFOCUS Hub** | **Accepted (A)** | `/dashboard#plan` | `wp_cnm_universal_tool_states` (`power_planner`) | `RefocusPlanningJourneyTest.php` (70/70 pass), `RefocusPlanningBrowserRunner.php` (exit 0) |
| **My Roadmap** | **Accepted (A)** | `/dashboard#plan` (Roadmap tab) | `wp_cnm_universal_tool_states` (`data.roadmap`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Weekly Plan Matrix** | **Accepted (A)** | `/dashboard#plan` (Week tab) | `wp_cnm_universal_tool_states` (`data.planner`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Weekly Review Lifecycle** | **Accepted (A)** | `/dashboard#plan` (Review tab) | `wp_cnm_universal_tool_states` (`data.reviews`) | `RefocusPlanningJourneyTest.php`, `RefocusPlanningBrowserTest.js` |
| **Spaced Repetition Queue** | **Accepted (A)** | `/dashboard#revision` | `wp_cnm_review_items`, `wp_cnm_review_history` | `StudentExperienceIntegrationBrowserTest.js` |
| **REINFORCE Problem-Solving** | **Pending Build (D)** | `/dashboard#practice` | `wp_cnm_courses` (`product_code=reinforce`), `wp_cnm_course_lessons` | `test_academic_loop_reconnect_reinforce.php` (initial) |
| **REWIRE Barrier & Mindset** | **Reported (B)** | `/dashboard#support`, `/dashboard#rewire` | `wp_cnm_universal_tool_states` (`tool_type IN ('bug_tracker', 'reset_engine', ...)` | `RewireRiseJourneysBrowserTest.js` |
| **RISE Exam Preparation** | **Reported (B)** | `/dashboard#progress` (`#exam-readiness`) | `wp_cnm_readiness_logs`, `wp_cnm_rise_card`, `wp_cnm_test_scores` | `RewireRiseJourneysBrowserTest.js` |
| **Parent Observability Portal** | **Reported (B)** | `/parent` | `wp_cnm_parent_student_mappings` | `AdminNavigationWorkflowTest.php` |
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
- **Latest SHA-256 Manifest**: `MANIFEST_CONNECTED_REFOCUS_PLANNING_SHA256.txt` (25 entries verified).
- **Latest Review Archive**: `CNM_Connected_Refocus_Planning_Journey_Review.zip` (`f11d8e58020db69fff51602c9e12f0a7cd7621801a7ad7f42094f674de4ac045`).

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

## 8. Next Bounded Build: REINFORCE Problem-Solving Journey

The immediate next bounded engineering increment is the **Connected REINFORCE Problem-Solving Journey**:

1. **Animated Problem-Solving Teaching**:
   - Deliver problem-led learning workspaces for enrolled REINFORCE lessons.
   - Dedicated problem walkthrough video player with stepwise timestamp anchors.
2. **Independent Practice & Sectional Drills**:
   - Structured practice questions attached directly to chapter problem sets.
   - Stepwise worked solutions revealed only after honest student attempt.
3. **Mistake Capture to Spaced Revision Queue**:
   - Incorrect answers in practice drills automatically capture mistakes into `wp_cnm_review_items` for scheduled recall in `/dashboard#revision`.
4. **Preserve One-Workspace Architecture**:
   - Seamless cross-linking between RECONNECT concept lectures and REINFORCE problem-solving lessons.
   - Schedule practice drills directly into the canonical REFOCUS Weekly Plan via `📅 + Add to plan`.
   - Continuous auditing of Student 96, Student 95, and founder database invariants.

---

## 9. Proposed Scope Changes (Founder Review)

> [!NOTE]
> All scope adjustments, feature requests, or modifications to program meanings must be recorded here and explicitly approved by the founder before implementation. Agents must **never alter scope implicitly**.

| # | Proposal Date | Proposed Change | Rationale | Affected Subsystems | Founder Decision | Status |
|---|---|---|---|---|---|---|
| *None* | — | *No active pending scope change proposals.* | — | — | — | Current baseline active |
