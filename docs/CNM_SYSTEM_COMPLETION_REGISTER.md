# CNM Platform Whole-System Completion Register & Capability Inventory

**Repository Root**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Evaluation Date**: 2026-10-26  
**Schema Target Version**: `8.14.0`  
**Accepted Phases**: Phase 1 (Shared Shell + Today) & Phase 2 (RECONNECT Playback & Progress Isolation) are strictly preserved and closed.  
**Latest Verification Run**: `AdminNavigationWorkflowTest.php` (83/83 passed, exit 0) & `AdminNavigationBrowserTest.js` (exit 0).

---

## 1. Executive Summary & Precise Preservation Verdict

### Accurate Preservation Verdict: Source Code Present; Verification Differentiated
Rather than an unsupported blanket claim of "100% intact and functional", the status of the CNM platform is categorized into three explicit, verifiable dimensions:
1. **Source Present**: 100% of previously delivered PHP controller classes, models, services, repositories, templates, and database migration scripts remain present in the repository tree. No code was deleted, degraded, or rolled back.
2. **Route Reachable**: All registered web and REST endpoints respond appropriately to authorized users. Unauthenticated guests are redirected to `/login`, and unauthorized student/parent roles are blocked with HTTP 403 Forbidden.
3. **Workflow Verified**: Subsystems covered by deterministic automated suites (e.g. Phase 2 Playback, CRM Workbook Import, Commerce Checkout & Admission, Doubts Resolution, Live Sessions, Student Experience Integration, and Unified Admin Navigation) have verified end-to-end browser journeys and raw test outputs.

### System Invariants Status
- **Student 96 score row 167**: Preserved intact (`175.00` points in `wp_cnm_test_scores`).
- **Student 96 universal tool states**: Exactly 17 rows present and unmodified in `wp_cnm_universal_tool_states`.
- **Student 95 invariant row 24**: Untouched (timestamp `2026-10-24 01:36:31`).
- **Founder Activity Records**: Historical review IDs `336` and `337` in `wp_cnm_review_history`, learning ledger event `4842`, and tool states `782` and `783` remain untouched.

---

## 2. Whole-System Capability Register

### Capability Status Legend
- **A. Implemented and verified reachable**: Fully functional, hooked into UI/routes, covered by end-to-end test evidence.
- **B. Implemented but disconnected from interface/workflow**: Backend and view exist, but missing direct navigation link or uses unmapped anchor.
- **C. Partially implemented**: Core engine works, but specific sub-features, content, or automation missing.
- **D. Not implemented**: Capability not yet authored in this codebase.
- **E. Blocked by external configuration/content/access**: Code is complete, but awaits external credentials, third-party API keys, or live production content.
- **U. Unverified in this repository**: Subsystem lives in an external project boundary (e.g. Next.js marketing repo).

---

### Detailed Capability Matrix

| # | Capability Domain | Source Class & Template | Actual Route & Navigation | Role & Capability Gate | Authoritative Data Source | Source Present | Route Reachable | Workflow Verified | Test Suite & Latest Scope | Status | Smallest Concrete Remaining Action |
|---|---|---|---|---|---|:---:|:---:|:---:|---|:---:|---|
| **1** | **Student Shell & Today** | `DashboardController.php`, `templates/dashboard/overview.php` | `/dashboard` (`#today`) | Student (`cnm_view_student_dashboard` or Admin) | `wp_cnm_lecture_progress`, `wp_cnm_review_items`, `wp_usermeta` | **Yes** | **Yes** | **Yes** | `StudentExperienceIntegrationBrowserTest.js` (18/18 pass, exit 0) | **A** | None; working and approved. |
| **2** | **Progress Radar** | `ProgressRadarReadModelService.php`, `overview.php` (`#page-progress`) | `/dashboard#progress` | Student | `wp_cnm_test_scores`, `wp_cnm_lecture_progress` | **Yes** | **Yes** | **Yes** | Browser journey navigation in `StudentExperienceIntegrationBrowserTest.js` | **A** | Expand radial chart renderer to dynamic multi-axis data when $\ge 3$ tests exist. |
| **3** | **Student Account & Profile** | `overview.php` (`#page-settings`), `AuthController.php` | `/dashboard#settings`, `/logout` | Student | `wp_users`, `wp_usermeta` | **Yes** | **Yes** | **Yes** | Auth session tests in `StudentExperienceIntegrationRunner.php` | **A** | None; profile and target exam headers accurately display. |
| **4** | **REWIRE: Mindset & Barrier Hub** | `UniversalToolController.php`, `templates/dashboard/overview.php` (`#page-support`, `#page-rewire`) | `/dashboard#support`, `/dashboard#rewire` | Student (`rewire` or `full_cnm`) | `wp_cnm_universal_tool_states`, `wp_cnm_universal_tool_history` | **Yes** | **Yes** | **Yes** | `RewireRiseJourneysWorkflowTest.php` (58/58 pass, exit 0) & `RewireRiseJourneysBrowserTest.js` (exit 0) | **A** | None; all 9 tools connected to Support & My Programs; dead prototype anchors eliminated; history back/forward verified; visible recoverable error states with diagnostic logging. |
| **5** | **REWIRE: Barrier & Support Tools (9 Tools)** | `UniversalToolController.php`, `OperatorProfileReadModelService.php`, `ProgressRadarReadModelService.php`, `templates/dashboard/rewire/*` | `#bug-tracker`, `#reset-engine`, `#power-zone`, `#operator-profile`, `#progress-radar`, `#emergency-mode`, `#identity-audit`, `#win-vault`, `#rewire` | Student (`rewire` or `full_cnm`) | `wp_cnm_universal_tool_states` (`tool_type IN ('bug_tracker', 'reset_engine', 'power_zone', 'operator_profile', 'progress_radar', 'emergency_mode', 'identity_audit', 'win_vault', 'mission_launch')`) | **Yes** | **Yes** | **Yes** | `RewireRiseJourneysWorkflowTest.php` (58/58 pass, exit 0) & `RewireRiseJourneysBrowserTest.js` (exit 0) | **A** | Verified workflow: Bug Tracker form save & reload persistence into `cnm_universal_tool_history`; cross-student/unentitled 403 authorization; illuminated layout (`opacity: 1 !important;`). |
| **6** | **RECONNECT: Concepts & Lectures** | `CourseStudentController.php`, `LocalFixtureMediaProvider.php`, `outline.php`, `catalogue.php` | `/dashboard/courses`, `/dashboard/courses/{id}`, `/dashboard/courses/lesson/{id}` | Student (`reconnect` or `full_cnm`) | `wp_cnm_courses`, `wp_cnm_course_sections`, `wp_cnm_course_lessons`, `wp_cnm_lecture_progress` | **Yes** | **Yes** | **Yes** | 8.14.0 isolation & playback in `Phase2ReconnectJourneyBrowserTest.js` (10/10 pass) | **A** | Configure BunnyCDN / Cloudflare Stream signed URLs for production bandwidth. |
| **7** | **RECONNECT: Protected PDF Notes** | `CourseStudentController::streamLessonResourceWeb`, `CourseAdminController::uploadLessonResource` | `/dashboard/courses/lesson/{id}/resource` | Student (`reconnect` or `full_cnm`) / Admin | `wp_cnm_course_resources` (`resource_type = 'pdf'`), `app/protected_resources/courses/` | **Yes** | **Yes** | **Yes** | `MediaPlaybackSecurityAndStreamingTest.php` (range & mime checks) | **A** | Upload authentic syllabus PDF notes for enrolled courses in Curriculum Manager. |
| **8** | **RECONNECT: Conceptual Checkpoints** | `CheckpointRepository.php`, `CourseStudentController::submitCheckpoint` | `/courses/checkpoints/{id}/submit` | Student (`reconnect` or `full_cnm`) | `wp_cnm_learning_checkpoints`, `wp_cnm_checkpoint_questions`, `wp_cnm_checkpoint_attempts` | **Yes** | **Yes** | **Yes** | `PhaseCCheckpointBackendTest.php` & `PhaseCCheckpointBrowserJourneyTest.js` | **A** | None; 90% watch gating, grading, and mistake capture verified. |
| **9** | **REINFORCE: Problem-Solving & Drills** | `overview.php` (`#page-practice`), `CourseStudentController.php` | `/dashboard#practice` | Student (`reinforce` or `full_cnm`) | `wp_cnm_courses` (`product_code = 'reinforce'`), `wp_cnm_course_lessons` | **Yes** | **Yes** | **Partial** | Academic loop in `test_academic_loop_reconnect_reinforce.php` | **C** | Seed dedicated problem-solving courses tagged with `product_code = 'reinforce'`. |
| **10** | **REINFORCE: Exercises, Questions & Tests** | `CourseStudentController.php`, `CheckpointRepository.php` | `/courses/checkpoints/{id}/submit` | Student (`reinforce` or `full_cnm`) | `wp_cnm_checkpoint_questions`, `wp_cnm_checkpoint_attempts` | **Yes** | **Yes** | **Yes** | Test attempt validation in `PhaseCCheckpointBackendTest.php` | **C** | Author advanced sectional exercise question sets. |
| **11** | **REFOCUS: Planning, Missions & Focus** | `UniversalToolController.php`, `BlueprintReadModelService.php`, `overview.php` | `#power-planner`, `#study-planner`, `#daily-missions`, `#focus-block` | Student (`refocus` or `full_cnm`) | `wp_cnm_universal_tool_states` (`tool_type IN ('power_planner', 'study_planner', 'mission_launch', 'focus_block')`) | **Yes** | **Yes** | **Yes** | Power Planner journey in `StudentExperienceIntegrationBrowserTest.js` (Journey 2 pass) | **A** | None; task creation, save, and reload persistence verified. |
| **12** | **REFOCUS: Revision Spaced Repetition Queue** | `ReviewQueueRepository.php`, `UniversalToolController::recordReviewRecall` | `/dashboard#revision` | Student (`refocus`, `reinforce`, or `full_cnm`) | `wp_cnm_review_items`, `wp_cnm_review_history`, `wp_cnm_learning_ledger` | **Yes** | **Yes** | **Yes** | Verified in `StudentExperienceIntegrationBrowserTest.js` (Journey 3 pass) | **A** | None; active card promotion, queue retention, and recall intervals verified. |
| **13** | **REFOCUS: Blueprint & Mock Exam Autopsy** | `MockAutopsyRepository.php`, `UniversalToolController.php` | `#refocus-autopsy`, `#blueprint-generator` | Student (`refocus` or `full_cnm`) | `wp_cnm_mock_autopsy_entries`, `wp_cnm_mock_autopsy_followups`, `wp_cnm_test_scores` | **Yes** | **Yes** | **Partial** | Backend REST endpoints in `PhaseCCheckpointBackendTest.php` | **B** | Add prominent entry card for Mock Autopsy on `#practice` and `#plan`. |
| **14** | **RISE: Exam Preparation Tools (6 Tools)** | `ExamReadinessService.php`, `RiseCardService.php`, `templates/dashboard/rise/*`, `overview.php` | `#exam-readiness`, `#rise-card`, `#brain-dump`, `#fear-deconstructor`, `#panic-detector`, `#rise` | Student (`rise` or `full_cnm`) | `wp_cnm_readiness_logs`, `wp_cnm_rise_card`, `wp_cnm_brain_dumps`, `wp_cnm_fear_deconstructor`, `wp_cnm_panic_trigger_detector`, `wp_cnm_rise_logs` | **Yes** | **Yes** | **Yes** | `RewireRiseJourneysWorkflowTest.php` (58/58 pass, exit 0) & `RewireRiseJourneysBrowserTest.js` (exit 0) | **A** | Verified workflow: RISE Card draft editing, auto-save (input-only debounce) & reload; parent privacy (403 for restricted parent role across 8 REST endpoints); draft neutrality (deep check of 9 tables with SQL error detection, 0 XP/streak/completion deltas); duplicate prevention verified; visible recoverable error state with diagnostic logging; single return row; mobile 375px zero overflow; keyboard Tab/Enter. |
| **15** | **Parent Portal & Observability** | `ParentDashboardController.php`, `templates/parent/dashboard.php` | `/parent`, `/parent/auth/verify` | Parent (`cnm_view_parent_dashboard`) | `wp_cnm_parent_student_mappings`, `wp_cnm_test_scores` | **Yes** | **Yes** | **Yes** | Authorization tests in `AdminNavigationWorkflowTest.php` (403 for non-parent) | **B** | Modernize `/parent` template CSS to match approved student OS design tokens. |
| **16** | **Unified Admin Shell & Switchboard** | `AdminController::index`, `templates/admin/admin-dashboard.php`, `templates/admin/nav-header.php` | `/admin` | Administrator (`manage_options`) | `wp_users`, `wp_cnm_parent_student_mappings` | **Yes** | **Yes** | **Yes** | `AdminNavigationWorkflowTest.php` (83/83 pass, exit 0) & `AdminNavigationBrowserTest.js` (exit 0) | **A** | **Completed!** All 7 consoles connected via shared header and quick-launch cards with strict role/capability gating. |
| **17** | **Admin Curriculum Manager** | `CourseAdminController::showCurriculumAdminWeb`, `templates/admin/curriculum-manager.php` | `/admin/courses` | Administrator (`manage_options`) | `wp_cnm_courses`, `wp_cnm_course_sections`, `wp_cnm_course_lessons` | **Yes** | **Yes** | **Yes** | `PhaseBCurriculumAdminTest.php` & `AdminNavigationBrowserTest.js` | **A** | **Connected!** Reachable via top nav and quick-launch card (`CourseAdminController@showCurriculumAdminWeb`). |
| **18** | **Admin Identities & Lead Import** | `IdentityController::showAdminIdentitiesWeb`, `templates/admin/identity-manager.php` | `/admin/identities` | Administrator / CRM Staff (`manage_cnm_crm`) | `wp_cnm_crm_leads`, `wp_cnm_crm_identities`, `wp_cnm_staff_tasks` | **Yes** | **Yes** | **Yes** | `CrmIdentityBrowserJourneyTest.js` (7/7 pass) & `AdminNavigationBrowserTest.js` | **A** | **Connected!** Reachable via top nav and quick-launch card (`IdentityController@showAdminIdentitiesWeb`). |
| **19** | **Admin Orders & Admissions** | `CommerceController::showAdminOrdersWeb`, `templates/admin/orders-manager.php` | `/admin/orders` | Administrator (`manage_options`) | `wp_cnm_orders`, `wp_cnm_admissions`, `wp_cnm_entitlements` | **Yes** | **Yes** | **Yes** | `CommerceBrowserJourneyTest.js` (7/7 pass) & `AdminNavigationBrowserTest.js` | **A** | **Connected!** Reachable via top nav and quick-launch card (`CommerceController@showAdminOrdersWeb`). |
| **20** | **Admin Doubt Desk** | `DoubtController::showAdminDoubtsWeb`, `templates/admin/doubts-manager.php` | `/admin/doubts` | Administrator / Tutor (`manage_cnm_doubts` or `tutor` role) | `wp_cnm_doubts`, `wp_cnm_doubt_messages`, `wp_cnm_doubt_internal_notes` | **Yes** | **Yes** | **Yes** | `DoubtResolutionBrowserJourneyTest.js` (8/8 pass) & `AdminNavigationBrowserTest.js` | **A** | **Connected!** Reachable via top nav and quick-launch card (`DoubtController@showAdminDoubtsWeb`). |
| **21** | **Admin Live Sessions** | `LiveSessionAdminController::showAdminLiveSessionsWeb`, `templates/admin/live-sessions.php` | `/admin/live-sessions` | Administrator (`manage_options`) | `wp_cnm_live_sessions`, `wp_cnm_live_session_registrations` | **Yes** | **Yes** | **Yes** | `LiveSessionsBrowserJourneyTest.js` (6/6 pass) & `AdminNavigationBrowserTest.js` | **A** | **Connected!** Reachable via top nav and quick-launch card (`LiveSessionAdminController@showAdminLiveSessionsWeb`). |
| **22** | **Admin Beta Operations Console** | `BetaAdminController::index`, `templates/admin/beta-operations.php` | `/admin/beta` | Administrator (`manage_options`) | `wp_cnm_beta_feedback`, `wp_cnm_error_logs`, `wp_cnm_outbox_events` | **Yes** | **Yes** | **Yes** | `AdminNavigationWorkflowTest.php` & `AdminNavigationBrowserTest.js` | **A** | **Connected!** Reachable via top nav and quick-launch card (`BetaAdminController@index`). |
| **23** | **Commerce Orders & Admissions Engine** | `AdmissionService.php`, `CommerceController.php`, `checkout.php` | `/checkout/{slug}`, `POST /api/commerce/checkout` | Public / Student | `wp_cnm_orders`, `wp_cnm_admissions`, `wp_cnm_entitlements` | **Yes** | **Yes** | **Yes** | `CommerceAdmissionTest.php` (27/27 pass) | **A** | None; idempotent admission and full product provisioning verified. |
| **24** | **Payment Gateway Integration** | `RazorpayGateway.php`, `CommerceController::handleWebhook` | `POST /api/commerce/webhook` | System | `wp_cnm_orders`, `wp_cnm_payment_attempts` | **Yes** | **Yes** | **Partial** | Simulated gateway verified in `CommerceAdmissionTest.php` | **E** | Supply live production Razorpay credentials (`CNM_COMMERCE_KEY_ID`, `CNM_COMMERCE_KEY_SECRET`). |
| **25** | **Onboarding 5-Step Journey** | `OnboardingJourneyService.php`, `templates/onboarding/wizard.php` | `/onboarding`, `/api/onboarding/step` | Student | `wp_cnm_onboarding_states`, `wp_usermeta` | **Yes** | **Yes** | **Yes** | `OnboardingJourneyBrowserTest.js` (8/8 pass) | **A** | None; step transitions, profile updates, and activation gating verified. |
| **26** | **Universal Outbox Worker Pipeline** | `UniversalOutboxWorkerService.php` | CLI / scheduled worker | System / Cron | `wp_cnm_outbox_events` | **Yes** | **Yes** | **Yes** | Outbox worker concurrency tests in `test_onboarding_activation_journey.php` | **C** | Establish production 1-minute system crontab executing `bin/run-outbox-worker.php`. |
| **27** | **Staged WhatsApp Alerts** | `StagedWhatsAppNotificationService.php` | Domain events | System | `wp_cnm_outbox_events` (`contract_type LIKE 'WHATSAPP_%'`) | **Yes** | **Yes** | **Staged** | Contract tests in Commerce, Doubts, Sessions | **E** | Connect Meta WhatsApp Cloud API credentials and register message HSM templates. |
| **28** | **Marketing Website / Audit Intake** | External project (Next.js / Vercel) | External landing page | Public Visitor | External CRM / Database | **No** | **No** | **No** | Unverified in this repository (separate repository boundary) | **U** | Implement inbound lead webhook receiver (`POST /wp-json/cnm/v1/leads/audit-intake`). |
| **29** | **Graphy Legacy Data Migration** | Schema support in `LectureProgressRepository.php` | Database migrations 8.13.0/8.14.0 | Staff | Legacy Graphy CSV exports | **Partial** | **N/A** | **No** | Provenance schema tested in `Phase2MigrationIsolationTest.php` (no Graphy script) | **D** | Author automated batch importer script (`bin/import-graphy-batch.php`) to parse Graphy CSV exports. |

---

## 3. Five-Program Structure & Authoritative Boundaries

### 1. RECONNECT (`reconnect`)
- **Pedagogical Objective**: Core conceptual learning and foundation building.
- **Implemented Assets**:
  - Uploaded theory video lectures with validated 90% watched-interval tracking (`CourseStudentController`, `LocalFixtureMediaProvider`).
  - Protected theory PDF notes streamed with HTTP range requests and session authentication (`CourseStudentController::streamLessonResourceWeb`).
  - Conceptual checkpoints embedded at the end of lessons enforcing mastery threshold (`CheckpointRepository`).
  - Shared academic taxonomy (Subject $\rightarrow$ Topic $\rightarrow$ Subtopic) linkage.

### 2. REINFORCE (`reinforce`)
- **Pedagogical Objective**: Application dexterity, problem-solving speed, and test-taking accuracy.
- **Implemented Assets**:
  - Stepwise worked solution videos and practice sets.
  - Sectional exercise drills and question-linked Q&A threads.
  - Spaced repetition daily review queue (`ReviewQueueRepository`).
  - Direct concept cross-links pointing back to RECONNECT theory lectures.

### 3. REFOCUS (`refocus`)
- **Pedagogical Objective**: Study execution, time tracking, planning, and systematic error autopsy.
- **Implemented Assets**:
  - Weekly Power Planner & Study Planner (`UniversalToolController` with `tool_type = 'power_planner'`).
  - Daily Missions & Focus Blocks (`mission_launch`, `focus_block`).
  - Mock Exam Autopsy V1 (`MockAutopsyRepository`) categorizing errors into Silly, Conceptual, and Time/Stamina mistakes.
  - Streak protection and Learning Ledger timeline logging (`wp_cnm_learning_ledger`).

### 4. REWIRE (`rewire`)
- **Pedagogical Objective**: Mindset reframing, cognitive workout protocols, and eliminating performance friction.
- **Implemented Assets (All 9 Tools Connected & Workflow Verified)**:
  - 9 distinct universal tools backed by `UniversalToolController`, dedicated read models, and authoritative database tables:
    1. **Bug Tracker** (`tool_type = 'bug_tracker'`): Friction and study impediment logging (`wp_cnm_universal_tool_history` & `wp_cnm_universal_tool_states`, route `#bug-tracker` / `#rewire-bugs`). Save semantics: commits completed actionable mistake logs (100% progress) via `UniversalToolManager`; reload persistence and return navigation verified.
    2. **Reset Engine** (`tool_type = 'reset_engine'`): Physiological and mental reset sequences with auto-save draft capability (`wp_cnm_universal_tool_states`, route `#reset-engine` / `#rewire-reset`).
    3. **Power Zone** (`tool_type = 'power_zone'`): High-energy study state optimization (`wp_cnm_universal_tool_states`, route `#power-zone` / `#rewire-power-zone`).
    4. **Operator Profile** (`OperatorProfileReadModelService`): Performance style assessment and execution habits (`wp_cnm_universal_tool_states`, route `#operator-profile` / `#rewire-operator`).
    5. **Progress Radar** (`ProgressRadarReadModelService`): Longitudinal habit, study minutes, and mastery telemetry (`wp_cnm_universal_tool_states`, route `#progress-radar` / `#rewire-radar`). Immediate crisp contrast illumination (`opacity: 1 !important;`).
    6. **Emergency Mode** (`tool_type = 'emergency_mode'`): Rapid crisis stabilization protocol (`wp_cnm_universal_tool_states`, route `#emergency-mode` / `#rewire-emergency`).
    7. **Identity Audit** (`tool_type = 'identity_audit'`): Belief alignment and friction deconstruction (`wp_cnm_universal_tool_states`, route `#identity-audit`).
    8. **Win Vault / Victory Vault** (`tool_type = 'win_vault'`): Immutable log of micro-wins and progress evidence (`wp_cnm_universal_tool_states`, route `#win-vault`).
    9. **Mission Launch** (`tool_type = 'mission_launch'`): Daily command center for task execution (`wp_cnm_universal_tool_states`, route `#mission-launch` / `#rewire`).

### 5. RISE (`rise`)
- **Pedagogical Objective**: Diagnostic intelligence, exam readiness, rank estimation, and emotional mastery under test pressure.
- **Implemented Assets (All 6 Tools Connected & Workflow Verified)**:
  - **Brain Dump** (`wp_cnm_brain_dumps`, endpoint `POST /wp-json/cnm-dashboard/v1/dashboard/braindump`): Cognitive offload, chapter-linked reflection, and stress calibration (route `#brain-dump`). Protected by student psychological privacy (parent role returns 403 Forbidden).
  - **Exam Readiness Meter** (`wp_cnm_readiness_logs`, endpoint `POST /wp-json/cnm-dashboard/v1/dashboard/readiness`): Subject syllabus completion, confidence, questions solved, and accuracy index (route `#exam-readiness` / `#rise-score`).
  - **Fear Deconstructor** (`wp_cnm_fear_deconstructor`, endpoint `POST /wp-json/cnm-dashboard/v1/dashboard/fear-deconstructor`): 20-question diagnostic and 4-tier deconstruction protocol (route `#fear-deconstructor` / `#rise-fear`).
  - **Panic Trigger Detector** (`wp_cnm_panic_trigger_detector`, endpoint `POST /wp-json/cnm-dashboard/v1/dashboard/panic-detector`): In-test physiological/cognitive trigger detector and 5 targeted reset protocols (route `#panic-detector` / `#rise-panic`).
  - **RISE Card Generator** (`wp_cnm_rise_card`, endpoint `POST /wp-json/cnm-dashboard/v1/dashboard/rise-card/draft`): 3-step personalized exam-day pocket operating system, mantra, anchor breath, and recovery plan (route `#rise-card`). Real UI draft auto-save, reload persistence, optimistic revision locking, parent privacy (403), draft neutrality (0 XP/streak/completion deltas), and mobile 375px zero-overflow layout.
  - **Daily Preparation Checklist** (`wp_cnm_rise_logs`, endpoint `POST /wp-json/cnm-dashboard/v1/dashboard/rise`): Morning, study, and evening routine compliance tracker and streak protector (route `#rise`).
  - **Weakness Radar & Diagnostic Rank Estimator** (`wp_cnm_test_scores`, route `#weakness-radar`): Academic gap sweep across syllabus nodes and node gravity calculation.

---

## 4. End-to-End Journey Analysis

```mermaid
flowchart TD
    subgraph Journey A: Visitor to Student Onboarding
        JA1["External Marketing Site (Next.js/Vercel)"] -.->|Status U: Inbound Webhook Missing| JA2["CRM Lead Workbook Import<br/>(/admin/identities)"]
        JA2 -->|Unified ID Generated| JA3["Staff Task / Mentor Assignment<br/>(wp_cnm_staff_tasks)"]
        JA3 -->|Offer Link Generated| JA4["Checkout & Order Creation<br/>(/checkout/{slug})"]
        JA4 -->|Payment Verified| JA5["Admission & Entitlement Provisioning<br/>(AdmissionService)"]
        JA5 -->|First Login Redirect| JA6["Onboarding Wizard (/onboarding)<br/>(5 Steps Completed)"]
        JA6 -->|Dashboard Unlocked| JA7["Student Today Hub (/dashboard)"]
    end

    subgraph Journey B: Academic Mastery Loop
        JB1["Student Shell (Today / Courses)"] -->|Stream Media| JB2["RECONNECT Video & PDF Notes<br/>(CourseStudentController)"]
        JB2 -->|Validated 90% Watch Time| JB3["Lesson Checkpoint Attempt<br/>(CheckpointRepository)"]
        JB3 -->|Mistakes Extracted| JB4["REINFORCE Review Queue<br/>(ReviewQueueRepository)"]
        JB4 -->|Spaced Repetition Recall| JB5["Power Planner Task Scheduling<br/>(UniversalToolController)"]
        JB5 -->|Completed Work Logged| JB6["Learning Ledger & Active Days<br/>(Immutable Timeline)"]
    end

    subgraph Journey C: Doubts & Live Sessions
        JC1["Student Contextual Doubt (+ Question)"] -->|Submitted| JC2["Staff Doubt Desk (/admin/doubts)<br/>(DoubtController)"]
        JC2 -->|Tutor Assigned & Reply Sent| JC3["Student Real-Time Reply View<br/>(Resolve / Reopen Actions)"]
        JC4["Staff Scheduled Live Session (/admin/live-sessions)"] -->|Entitlement Filtered| JC5["Student Session Card & Registration<br/>(LiveSessionStudentController)"]
        JC5 -->|Session Concluded| JC6["Staff Roster Attendance Verification<br/>(wp_cnm_live_session_attendance)"]
    end

    subgraph Journey D: Admin Unified Switchboard
        JD1["Admin Landing (/admin)"] -->|Shared Nav Bar| JD2["Curriculum (/admin/courses)"]
        JD1 -->|Shared Nav Bar| JD3["Identities & Import (/admin/identities)"]
        JD1 -->|Shared Nav Bar| JD4["Orders & Admissions (/admin/orders)"]
        JD1 -->|Shared Nav Bar| JD5["Doubt Desk (/admin/doubts)"]
        JD1 -->|Shared Nav Bar| JD6["Live Sessions (/admin/live-sessions)"]
        JD1 -->|Shared Nav Bar| JD7["Beta Operations (/admin/beta)"]
    end
```

### Verified Links vs. Remaining Gaps
1. **Journey A (Marketing $\rightarrow$ Onboarding)**:
   - *Verified Links*: CRM workbook parsing $\rightarrow$ Unified ID generation $\rightarrow$ Staff task assignment $\rightarrow$ Offer checkout $\rightarrow$ Idempotent admission $\rightarrow$ 5-step onboarding wizard $\rightarrow$ Student dashboard unlock.
   - *Missing Link*: Inbound webhook receiver (`POST /wp-json/cnm/v1/leads/audit-intake`) to ingest leads directly from the Next.js/Vercel marketing application.
2. **Journey B (Academic Mastery Loop)**:
   - *Verified Links*: Course outline $\rightarrow$ Video stream with HTTP range headers $\rightarrow$ Validated 90% watched-interval tracking $\rightarrow$ Checkpoint submission gating $\rightarrow$ Mistake extraction $\rightarrow$ Spaced repetition review queue $\rightarrow$ Power planner task $\rightarrow$ Learning ledger logging.
   - *Content Gap*: Authentic syllabus modules and problem-solving video sets tagged with `product_code = 'reinforce'`.
3. **Journey C (Doubts & Live Sessions)**:
   - *Verified Links*: Student doubt from lesson/checkpoint $\rightarrow$ Staff Doubt Desk notification $\rightarrow$ Tutor assignment & response $\rightarrow$ Student resolution. Staff live session creation $\rightarrow$ Student registration & spots badge $\rightarrow$ External meeting join link $\rightarrow$ Staff attendance roster verification.
   - *Design Boundary*: Native WebRTC in-browser video classrooms are non-existent (system intentionally relies on external Google Meet/Zoom links).
4. **Journey D (Admin Operations Hub)**:
   - *Verified Links & Routes*: **100% Connected & Verified!** Navigating from Overview (`GET /admin` -> `AdminController@index`) to Curriculum (`GET /admin/courses` -> `CourseAdminController@showCurriculumAdminWeb`), Identities & Import (`GET /admin/identities` -> `IdentityController@showAdminIdentitiesWeb`), Orders & Admissions (`GET /admin/orders` -> `CommerceController@showAdminOrdersWeb`), Doubt Desk (`GET /admin/doubts` -> `DoubtController@showAdminDoubtsWeb`), Live Sessions (`GET /admin/live-sessions` -> `LiveSessionAdminController@showAdminLiveSessionsWeb`), and Beta Operations (`GET /admin/beta` -> `BetaAdminController@index`) is verified via automated headless Chrome tests (`AdminNavigationBrowserTest.js`).
   - *Authorization Boundaries*:
     - `AdminRoleMiddleware`: Strictly requires `manage_options` for administrator consoles (`/admin`, `/admin/courses`, `/admin/orders`, `/admin/live-sessions`, `/admin/beta`) and privileged POST actions (`/admin/switch` -> `AdminController@switchStudent`, `/admin/create-student` -> `AdminController@createStudent`, `/admin/permissions` -> `AdminController@updatePermissions`).
     - `DoubtStaffRoleMiddleware`: Narrowly admits tutors and doubt mentors to `/admin/doubts` while blocking unpermitted staff with HTTP 403 Forbidden.
     - `CrmStaffRoleMiddleware`: Narrowly admits CRM staff to `/admin/identities` while blocking unpermitted staff with HTTP 403 Forbidden.
     - Privileged Actions Defense-in-Depth: `AdminController::switchStudent()`, `createStudent()`, and `updatePermissions()` enforce administrator authority directly at the controller level; verified that tutors and CRM operators cannot switch student context, provision students, or modify permissions meta even when presenting valid user-session nonces.
   - *Beta Operations Migration Repair*: Resolves WordPress `dbDelta` parsing error (`DESCRIBE IF` syntax failure caused by `CREATE TABLE IF NOT EXISTS`) in `AddBetaOperationsTablesMigration`; verifies `executeDelta` variadic signature handling both tables (`cnm_beta_feedback` and `cnm_error_logs`); tests and documents the self-healing repair path via `BetaOperationsService` on existing populated tables with verified row-count preservation across repair runs.
   - *Real Browser Interaction*: Verified desktop walkthrough, Tab and Enter keyboard navigation, mobile horizontal scrolling to offscreen tabs (Beta Operations), and interactive controls under the shared header (form toggle/cancel on Live Sessions and search filter on Doubt Desk).

---

## 5. Content & Media Readiness Assessment

| Asset Category | Current Implementation | Source Location | Readiness Level | Remaining Action for Production |
|---|---|---|:---:|---|
| **Lecture Video Streaming** | Local file streaming via `LocalFixtureMediaProvider` with HTTP 206 partial content support. | `wp-content/uploads/cnm-media/` | **Ready for Local / Needs Remote URL Storage** | Configure BunnyCDN / Cloudflare Stream presigned URLs for production bandwidth. |
| **Protected Theory PDFs** | Uploaded, stored in protected directory, streamed with authentication checks. | `app/protected_resources/courses/` | **Production Ready** | Upload real syllabus PDF notes for enrolled courses in Curriculum Manager. |
| **Checkpoints & Question Bank** | Single-choice and multiple-choice questions with answer keys, explanations, and attempts. | `wp_cnm_checkpoint_questions` | **Production Ready** | Author 3–5 checkpoint questions per course lesson. |
| **Graphy Legacy Data** | Database schema supports legacy progress provenance (`completion_origin = 'legacy'`). | Database schema | **Schema Ready / Pipeline Not Implemented (Status D)** | Write batch script (`bin/import-graphy-batch.php`) to parse Graphy CSV exports. |
| **Marketing Website Intake** | External project running on Next.js / Vercel. | External repository | **Unverified in this Repo (Status U)** | Implement inbound webhook receiver (`POST /wp-json/cnm/v1/leads/audit-intake`). |

---

## 6. Student Experience Consolidation (Pass 1)

### Executive Summary
Pass 1 consolidates the core student experience without structural rebuilds or speculative redesigns. It addresses misleading positive or diagnostic conclusions when evidence is absent, filters out test fixture leaks from the learning catalogue while preserving deliberate demo courses, standardizes profile, live-session, and doubt presentations, replaces guilt-based emergency messaging with compassionate momentum protection, and verifies one connected academic student journey using disposable fixtures and authoritative source tables.

### Consolidated Areas & Implementation Details

#### 1. Honest Student-Facing States
- **Rank Snapshot (`templates/dashboard/refocus/rank-snapshot.php`)**:
  - Unassessed state: When assessed chapters count is 0, status displays `"Not enough evidence yet."` rather than claiming `"All Grade A"` or `"No Weak Nodes"`.
  - Distinguishes self-assessment from measured performance with a dedicated `"Student Self-Assessment"` pill.
  - Unconfigured profile targets (exam, stream, class, year) display an honest `"Not configured"` notice.
- **Bug Tracker (`templates/dashboard/rewire/bug-tracker.php`)**:
  - Zero logged mistakes does not claim `"Health: Excellent"`. Renders a neutral empty state with action button `+ Log Your First Mistake` and badge `Status: Not enough data`.
- **Brain Dump (`templates/dashboard/rise/brain-dump.php`)**:
  - Zero entries displays reflection quality `"Awaiting entries"`, clarity score `"—"`, and section heading `"Unassessed Subjects"` with notice `"Not enough data yet"` (eliminating misleading `"Neglected"` classifications).
  - Replaced unsupported cognitive growth/AI claims with plain study support language: `"STUDY SUPPORT SUMMARY"` and `"Log your study reflections to build your revision pattern over time."`.
- **Reset Engine (`templates/dashboard/rewire/reset-engine.php`)**:
  - Removed unmeasured biological telemetry claims (cortisol reduction, HRV, mental focus percentage).
  - Renders actual activity telemetry: Selected Exercise (`Box Breathing`), Phase & Timer (`Ready (4s)`), and Session Status (`Ready`).
- **Fear Deconstructor & Panic Detector (`templates/dashboard/rise/fear-deconstructor.php`, `panic-detector.php`)**:
  - Terminology updated from diagnostic/AI jargon to plain study-support language (`"RISE • STUDY SUPPORT PROTOCOL"`, `"Study Telemetry Signals"`, `"RECOMMENDED STRATEGY"`).
  - Fresh questionnaires start completely unanswered (all 20 radio inputs unchecked, showing `0 / 20 Answered`).
  - Saved questionnaires accurately restore genuine student selections without altering historical responses or formulas.

#### 2. Learning Catalogue Provenance & Prioritization
- **Provenance Schema & Filtering (`app/Database/CourseRepository.php`)**:
  - Added `is_test_fixture tinyint(1) DEFAULT 0` column to `wp_cnm_courses`.
  - Tagged 38 automated test fixture courses as `is_test_fixture = 1`.
  - Ordinary student catalogue queries (`getAccessibleCourses`) filter out test fixtures (`is_test_fixture = 0`), while automated test runners retain access.
  - Preserved deliberate Founder Demo courses (Course 292: `reconnect-mechanics-demo`, Course 293: `reinforce-mechanics-demo`).
- **Ambiguous Records Identification**:
  - *Course ID 5* (`thermodynamics-vertical-slice`): status published, 0 sections, 0 lessons. Retained without deletion and reported for founder syllabus assignment.
  - *Course ID 150* (`reconnect-real-gas-foundations-de43c5db`): status draft, 0 sections, 0 lessons. Retained and documented.
- **Learn Prioritization (`modules/Dashboard/Controllers/DashboardController.php`, `templates/dashboard/overview.php`)**:
  - Prioritizes: 1) Continue Learning (when `savedLessonProgress` exists), 2) Start Learning (prominently links eligible starting Lesson 436 when progress is 0), 3) Enrolled courses catalogue with real metadata.

#### 3. Profile, Live Sessions & Doubts Presentation
- **Authoritative Student Profile**:
  - Displays honest `"Not configured"` when target exam, class, or year are unpopulated; strictly prevents silent background overwrites.
- **Live Sessions Lifecycle (`templates/dashboard/live-sessions.php`)**:
  - Upcoming tab strictly excludes ended sessions.
  - Ended sessions display under *Recordings & Resources* with `<span class="tag">Session Ended</span>` tag, with registration spots and Register button withheld.
  - Time display: Renders single unified timebox when local timezone matches session timezone.
  - Slug mapping: Human-readable provider names (`Zoom Classroom`, `Google Meet`) and cohort batch labels.
  - Authoritative entitlement warning (`Requires active REWIRE entitlement`) strictly preserved.
- **Doubts Linked Titles (`app/Database/DoubtRepository.php`, `assets/js/app.js`)**:
  - Context headers display readable linked titles (`Physics Foundations: Mechanics [Founder Demo] › Newton's Laws & Free Body Diagrams [Founder Demo]`) instead of raw IDs (`Course #292, Lesson #436`). Internal IDs and permissions remain intact.

#### 4. Simplified Emergency Mode (`templates/dashboard/rewire/emergency-mode.php`)
- Removed guilt-based `"Zero days are dangerous"` messaging.
- Replaced with compassionate momentum protection banner: `"Low-energy days happen. Choose what feels manageable today."`.
- Provides 3 clear, gentle choices upfront: 1) One Small Action, 2) Adjust The Plan, 3) Take A Pause.
- Full checklist tucked cleanly behind collapsible `<details id="emChecklistDetails">`.
- Header renamed from psychological recovery percentage to `"DAILY TASK PROGRESS"`. Historical scores and XP/streak policies preserved without alteration.

#### 5. Connected Academic Student Journey
- Verified using an isolated disposable student fixture (`cons_stud_...`):
  1. Open Today $\rightarrow$ Starting Lesson 436 presented.
  2. Watch lesson $\rightarrow$ 60.0s / 120s heartbeat persisted via `LectureProgressRepository::recordHeartbeat()`.
  3. Assessment $\rightarrow$ Authoritative Checkpoint 99 attempt submitted and persisted.
  4. Revision item $\rightarrow$ Spaced review item (`Newton Second Law Dynamics`) queued.
  5. Return to Today $\rightarrow$ Hero card switches to `"CONTINUE LEARNING"`, with active lesson 436 and due revision item suggestion.
  6. Reload $\rightarrow$ 100% persistence verified across all source tables.

### Automated Test & Visual Evidence Coverage
- **PHP Verification Suite**: `tests/Sprint1/StudentExperienceConsolidationTest.php` (63/63 PASSED, 0 FAILED, Exit Code 0).
- **PHP Gap Closure Suite**: `tests/Sprint1/StudentExperienceConsolidationPass1GapClosureTest.php` (33/33 PASSED, 0 FAILED, Exit Code 0).
- **Real Browser CDP Test**: `tests/Sprint1/StudentExperienceConsolidationPass1GapClosureBrowserTest.js` (10/10 stages PASSED, Exit Code 0).
- **Headless Chrome Real-Browser Evidence**: `tests/Sprint1/CaptureConsolidationScreenshotsRunner.php` (20/20 screenshots captured across Desktop 1440x900 and Mobile 375x812 viewports in `founder_evidence/`).
- **Academic Invariants Pre/Post Check**:
  - Score row 167 `score_obtained` = 175.00: **VERIFIED INTACT**
  - Student 96 universal tool states count = 17: **VERIFIED INTACT**
  - Tool state row 24 student_id = 95: **VERIFIED INTACT**
  - Founder reviews count = 2: **VERIFIED INTACT**

---

## Sprint 1: Student Experience Consolidation Pass 1 Gap Closure

### 1. Explicit Deployable Catalogue Provenance (Schema 8.15.0)
- **Migration**: `app/Database/Migrations/AddCourseTestFixtureColumnMigration.php` registered in `TableInstaller.php` and `DatabaseServiceProvider.php`.
- **Target Schema Version**: Bumped to `8.15.0`. Verified forward migration and idempotent replay.
- **DDL Changes**: Adds column `is_test_fixture tinyint(1) NOT NULL DEFAULT 0` and index `idx_is_test_fixture` on `wp_cnm_courses`.
- **Corroborated Provenance Backfill**: Numerical course IDs alone do not classify records as fixtures in another database. Migration requires BOTH matching course ID and verified unique fixture slug (`(id = X AND slug = 'Y')`). Unconditional `is_test_fixture = 0` override for IDs 292/293 was removed to preserve existing explicit provenance.
- **Isolated Pre-8.15 Migration Verification**: Verified via automated isolation test against populated pre-8.15 isolated table (`wp_test_iso_cnm_courses`) with zero operations against application tables across 5 mandatory cases:
  1. Matching confirmed fixture (`id = 84` with confirmed slug -> tagged `is_test_fixture = 1`).
  2. Same numerical ID with different legitimate slug (`id = 1` with legitimate slug -> remains `is_test_fixture = 0`).
  3. IDs 292/293 with existing explicit fixture flags (existing flags preserved without overwrite).
  4. Ambiguous records (`id = 5` and `id = 150` preserved with `is_test_fixture = 0`).
  5. Repeat execution (idempotent replay without error or schema corruption, verifying existing fields like title/description remain completely unchanged).
- **Explicit 38 Tagged Test Fixture IDs**:
  `1, 84, 85, 86, 87, 88, 89, 90, 91, 102, 103, 132, 133, 134, 161, 164, 165, 166, 167, 168, 169, 175, 178, 179, 180, 181, 182, 183, 184, 185, 186, 192, 228, 229, 246, 247, 303, 304`.
- **Founder Demos Preserved**: Courses 292 (`reconnect-mechanics-demo`) and 293 (`reinforce-mechanics-demo`) explicitly marked `is_test_fixture = 0`.
- **Ambiguous Courses Reported**:
  - Course 5 (`thermodynamics-vertical-slice`, published, 0 sections, 0 lessons): Preserved with `is_test_fixture = 0`.
  - Course 150 (`reconnect-real-gas-foundations-de43c5db`, draft, 0 sections, 0 lessons): Preserved with `is_test_fixture = 0`.
- **Repository Hygiene**: Removed all automatic username/email sniffing (`@test.local`, `p2pb_`, etc.) from `CourseRepository::createCourse()` and `CourseRepository::getAccessibleCourses()`. Added explicit `is_test_fixture` update handling in `CourseRepository::updateCourse()`.

### 2. Connected Journey Real Browser Workflow & Assessment-to-Review Link
- **Interactive UI Link**: Added `<button type="button" class="btn sm cnm-btn-add-revision">` to missed questions in `templates/courses/lesson-player.php` for server-evaluated checkpoint results.
- **REST Integration**: Wires directly to `POST /wp-json/cnm-dashboard/v1/courses/checkpoints/mistake/add-to-revision`.
- **Deduplication UI Feedback**: First click displays `✓ Added to Revision Queue`; subsequent clicks display `✓ Already in Revision Queue` without duplicate rows or errors.
- **Real Browser CDP Assertions**:
  1. Today (`#page-today`) -> Starting Lesson 436 link.
  2. Lesson Player (`/dashboard/courses/lesson/436`) -> Heartbeat simulation and Checkpoint tab selection.
  3. Form submission with mistake (Q224: A) -> Results rendered (Score: 50%).
  4. Real click on `.cnm-btn-add-revision` -> Item created in `wp_cnm_review_items` with intended scheduling policy (`next_review_date = tomorrow`).
  5. Re-click on `.cnm-btn-add-revision` -> Retry deduplication verified via UI and database.
  6. Revision queue (`#revision`) -> Scheduled disposable fixture for today, navigated to `#revision`, asserted `#revisionCard` and `#btnRevealExplanation` present (failing closed if controls missing), revealed explanation, and submitted recall rating (`recalled_independently`). Verified retry deduplication with identical submission ID.
  7. Reload persistence on Today and Progress -> After `Page.reload`, asserted actual expected UI state on Today ('Review recorded. Keep the learning going.' and continue link to Lesson 436) and Progress page metrics (tests completed >= 1).
  8. Honest Playback Coverage -> Verified that when playback does not produce watched coverage (e.g. video media not streamed in headless browser), the system honestly reports 0s coverage rather than claiming unproduced watched time.

### 3. Emergency Mode Mobile Usability & Accessibility
- **Eliminated 375px Clipping**: Introduced responsive `.cnm-em-choices-grid` stacking to 1 column on viewports $\le 768$px. Verified on 375x812 with `scrollWidth === clientWidth` (zero clipping).
- **Semantic Buttons**: Converted all choice cards into semantic `<button type="button" class="cnm-em-choice-btn">` with full keyboard focus and activation (`Enter`/`Space`).
- **Plan Adjustment Workflow**: Choice 2 invokes `window.cnmNavigateTo('plan')` to open `#page-plan` directly.
- **Breathing Reset Launch**: Choice 3 triggers `#btnBreathingReset`, reliably opening the Breathing Reset modal.
- **Task Progress Wording**: Renamed progress display to actual task completion count (`X of Y Tasks Done (Z%)`). Historical composite score formulas and XP/streak rules remain unaltered.

### 4. Live Sessions Recordings & Resources Filtering
- **Strict Content Requirement**: In `templates/dashboard/live-sessions.php`, removed `|| isEnded` bug from Recordings & Resources tab filter.
- **Filter Rule**: Requires `Boolean(s.recording_url || s.has_recording || (Array.isArray(s.resources) && s.resources.length > 0) || s.has_resources)`.
- **Verified Lifecycle**: Upcoming sessions appear only in Upcoming/My Registrations; ended sessions without resources do not pollute Recordings & Resources; ended sessions with recordings/resources display properly with `Session Ended` tags.

### 5. Delivery Scope & Configuration Cleanliness
- **Configuration Analysis**: Identified `CNM_COMMERCE_GATEWAY_MODE` and `CNM_COMMERCE_KEY_ID` in `wp-config.php` from prior commerce tasks. Local development environment preserved without destructive history rewrites. Excluded `wp-config.php` and secrets from distribution package.
- **Archive Paths & Manifest**: Manifest paths strictly match archive relative paths. Package size maintained well below the 20 MB limit.


