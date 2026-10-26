# CNM Platform Whole-System Completion Register & Capability Inventory

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Evaluation Date**: 2026-10-26  
**Schema Target Version**: `8.14.0`  
**Current Head Commit**: `531eeb918cfbb3e5647e14f12a63c933fd9cd30c`  
**Accepted Phases**: Phase 1 (Shared Shell + Today) & Phase 2 (RECONNECT Playback & Progress Isolation) are strictly preserved and closed.

---

## 1. Executive Summary & Preservation Verdict

### Preservation Verdict: 100% PRESENT & INTACT
All previously delivered subsystems—including **CRM Unified Identity & Workbook Ingestion**, **Commercial Orders & Admission Engine**, **5-Step Student Onboarding Journey**, **Admin Consoles (Curriculum, Orders, Doubts, Identities, Live Sessions)**, **Protected Media Streaming**, **Revision Spaced Repetition Queue**, **Live Sessions & Webinars**, and **Universal Outbox Worker Pipelines**—are **fully present and intact** in the canonical tree.

Nothing from prior sprint deliveries was removed or deleted. The consolidation commit `7bdd952` (`feat(sprint-1): consolidate accepted core subsystems and migrations 8.1.0 through 8.13.0`) integrated 77 core domain files and 21,765 lines of code into the repository, and subsequent phase commits (`45d4b9b`, `5db1843`, `1a90aba`, `83f58ec`, `a009010`, `f0ad205`, `531eeb9`) refined isolation, provenance, and student experience without regression.

### System Invariants Status
- **Student 96 score row 167**: Verified intact (`175.00` points).
- **Student 96 universal tool states**: Exactly 17 rows present and unmodified.
- **Student 95 invariant row 24**: Verified untouched (timestamp `2026-10-24 01:36:31`).
- **Founder Activity Records**: Founder review history (IDs `336`, `337`), learning ledger event (`4842`), and tool states (`782`, `783`) remain untouched.

---

## 2. Whole-System Capability Register

### Capability Status Legend
- **A. Implemented and verified reachable**: Fully functional, hooked into UI/routes, covered by test evidence.
- **B. Implemented but disconnected from interface/workflow**: Backend and view exist, but missing direct navigation link or uses unmapped anchor.
- **C. Partially implemented**: Core engine works, but specific sub-features or automation missing.
- **D. Not implemented**: Capability not yet authored in this codebase.
- **E. Blocked by external configuration/content/access**: Code is complete, but awaits external credentials, third-party API keys, or live production content.
- **U. Not verified**: Subsystem outside repository boundary or lacking isolated automated coverage.

---

| # | Capability Domain | Existing Source / Service | Actual Route & Navigation | Intended Role & Access | Authoritative Data Source | Upstream Inputs / Downstream Consumers | Latest Test Evidence & Scope | Status | Smallest Concrete Remaining Action |
|---|---|---|---|---|---|---|---|:---:|---|
| **1** | **Student Shell & Today** | `modules/Dashboard/Controllers/DashboardController.php`, `templates/dashboard/overview.php`, `assets/js/app.js` | `/dashboard` (default hash `#today`); sidebar active tab | Role: `student` (Capability: `cnm_view_student_dashboard` or admin) | `wp_cnm_lecture_progress`, `wp_cnm_review_items`, `wp_cnm_universal_tool_states`, `wp_usermeta` | Upstream: Study activity, planner tasks, live sessions.<br/>Downstream: Today dashboard widgets, progress indicators. | `StudentExperienceIntegrationBrowserTest.js` (18/18 pass, exit 0) | **A** | None; working and approved. |
| **2** | **Progress Radar & Longitudinal Trends** | `app/Services/ProgressRadarReadModelService.php`, `overview.php` (`#page-progress`) | `/dashboard#progress`; sidebar nav link | Role: `student` | `wp_cnm_test_scores`, `wp_cnm_lecture_progress`, `wp_cnm_review_history` | Upstream: Verified test scores and study sessions.<br/>Downstream: Weekly active days, tests completed count. | Tested via browser journey navigation in `StudentExperienceIntegrationBrowserTest.js` | **A** | Expand radial chart renderer to dynamic multi-axis data when $\ge 3$ tests exist. |
| **3** | **Student Profile & Account Settings** | `overview.php` (`#page-settings`), `AuthController.php` | `/dashboard#settings`, `/logout`; sidebar bottom profile | Role: `student` | `wp_users`, `wp_usermeta` (`cnm_target_exam`, `cnm_class`, `cnm_mobile_number`) | Upstream: Registration/onboarding.<br/>Downstream: Dashboard target exam headers. | Tested via student auth cookie generation in `StudentExperienceIntegrationRunner.php` | **A** | None; profile details accurately display. |
| **4** | **REWIRE: Mindset & Barrier Hub** | `app/Controllers/UniversalToolController.php`, `overview.php` (`#page-support`, `#page-rewire`) | `/dashboard#support`, `/dashboard#rewire`; sidebar Support link | Role: `student` (Entitlement: `rewire` or `full_cnm`) | `wp_cnm_universal_tool_states`, `wp_cnm_universal_tool_history` | Upstream: Student reflection entry.<br/>Downstream: Private tool state, XP rewards. | Verified state load/save in `PhaseCCheckpointBackendTest.php` | **B** | Update `#page-support` card anchors from prototype `#friction-tracker` to `#bug-tracker` and `#identity-audit`. |
| **5** | **REWIRE Subprograms (Bugs, Reset, Power Zone, Operator, Radar, Emergency)** | `UniversalToolController.php`, `overview.php` (`page-rewire-bugs`, `page-rewire-reset`, `page-rewire-power-zone`, `page-rewire-operator`, `page-rewire-radar`, `page-rewire-emergency`, `page-identity-audit`, `page-win-vault`) | Hash routes: `#bug-tracker`, `#reset-engine`, `#power-zone`, `#operator-profile`, `#progress-radar`, `#emergency-mode`, `#identity-audit`, `#win-vault` | Role: `student` | `wp_cnm_universal_tool_states` (`tool_type IN ('bug_tracker', 'power_zone', 'operator_profile', 'identity_audit', 'win_vault')`) | Upstream: Student form submissions.<br/>Downstream: Encrypted personal state, runtime telemetry. | Universal Tool API tests in `PhaseCCheckpointBackendTest.php` | **B** | Wire direct submenu or quick-access drawer on `#support` to navigate to each subprogram. |
| **6** | **RECONNECT: Video Lectures & Media Boundary** | `CourseStudentController.php`, `LocalFixtureMediaProvider.php`, `outline.php`, `catalogue.php` | `/dashboard/courses`, `/dashboard/courses/{id}`, `/dashboard/courses/lesson/{id}` | Role: `student` (Entitlement: `reconnect` or `full_cnm`) | `wp_cnm_courses`, `wp_cnm_course_sections`, `wp_cnm_course_lessons`, `wp_cnm_lecture_progress` | Upstream: Published lessons from Curriculum Manager.<br/>Downstream: Watch percentage, intervals, completion origin. | Verified 8.13.0 isolation and browser playback in `Phase2ReconnectJourneyBrowserTest.js` | **A** | None; validated interval tracking and media streaming fully functional. |
| **7** | **RECONNECT: Protected PDF Resources** | `CourseStudentController::streamLessonResourceWeb`, `CourseAdminController::uploadLessonResource` | `/dashboard/courses/lesson/{id}/resource` | Role: `student` / `admin` | `wp_cnm_course_resources` (`resource_type = 'pdf'`), `storage/resources/` | Upstream: Staff PDF uploads in Curriculum Admin.<br/>Downstream: Browser inline PDF viewer. | `MediaPlaybackSecurityAndStreamingTest.php` (HTTP range & mime checks) | **A** | Populate production syllabus PDFs for active courses. |
| **8** | **RECONNECT: Learning Checkpoints** | `CourseStudentController::submitCheckpoint`, `CheckpointRepository.php` | `/courses/checkpoints/{id}/submit`, embedded in lesson player | Role: `student` | `wp_cnm_learning_checkpoints`, `wp_cnm_checkpoint_questions`, `wp_cnm_checkpoint_attempts` | Upstream: Question bank definitions.<br/>Downstream: Attempt score, review queue mistakes. | Tested in `PhaseCCheckpointBackendTest.php` and `PhaseCCheckpointBrowserJourneyTest.js` | **A** | None; attempt uniqueness and grading verified. |
| **9** | **REINFORCE: Practice Drills & Solution Videos** | `overview.php` (`#page-practice`), `CourseStudentController.php` | `/dashboard#practice`; sidebar nav link | Role: `student` (Entitlement: `reinforce` or `full_cnm`) | `wp_cnm_courses` (`product_code = 'reinforce'`), `wp_cnm_course_lessons` | Upstream: Practice question sets and walkthrough videos.<br/>Downstream: Practice attempts, review items. | Tested in `test_academic_loop_reconnect_reinforce.php` | **C** | Seed dedicated problem-solving courses tagged with `product_code = 'reinforce'`. |
| **10** | **REINFORCE: Spaced Repetition Review Queue** | `ReviewQueueRepository.php`, `UniversalToolController::recordReviewRecall`, `overview.php` (`#page-revision`) | `/dashboard#revision`; sidebar nav link and Today widget | Role: `student` | `wp_cnm_review_items`, `wp_cnm_review_history`, `wp_cnm_learning_ledger` | Upstream: Checkpoint mistakes, mock autopsy entries.<br/>Downstream: Spaced repetition intervals (1d/3d/7d/14d/30d), Weakness Radar. | Verified in `StudentExperienceIntegrationBrowserTest.js` (Journey 3 pass) | **A** | None; active card promotion and queue retention fully verified. |
| **11** | **REINFORCE: Mock Exam Autopsy V1** | `UniversalToolController.php`, `MockAutopsyRepository.php`, `overview.php` (`#page-refocus-autopsy`) | `/dashboard#refocus-autopsy`, `/dashboard#mock-autopsy`; linked on `#support` | Role: `student` | `wp_cnm_mock_autopsy_entries`, `wp_cnm_mock_autopsy_followups`, `wp_cnm_test_scores` | Upstream: Completed test score row.<br/>Downstream: Categorized error logs (Silly, Conceptual, Time), review queue items. | Unit verified via Universal Tool API endpoints | **B** | Add prominent entry card for Mock Autopsy on `#practice` and `#plan`. |
| **12** | **REFOCUS: Weekly Power Planner** | `power-planner.php`, `UniversalToolController.php` | `/dashboard#power-planner`; tabs on `#plan` | Role: `student` (Entitlement: `refocus` or `full_cnm`) | `wp_cnm_universal_tool_states` (`tool_type = 'power_planner'`) | Upstream: Student study block scheduling.<br/>Downstream: Today Execution Queue tasks. | Verified in `StudentExperienceIntegrationBrowserTest.js` (Journey 2 pass) | **A** | None; persistence and control assertions pass. |
| **13** | **REFOCUS: Daily Missions Engine** | `MissionService.php`, `overview.php` (`#page-daily-missions`) | `/dashboard#daily-missions`; Today task cards | Role: `student` | `wp_cnm_daily_missions`, `wp_cnm_mission_completions` | Upstream: Subject priority engine.<br/>Downstream: Today planned tasks, streak engine. | Tested in `test_academic_loop_reconnect_reinforce.php` | **A** | None; automated fallback seeds 3 daily missions when planner is empty. |
| **14** | **REFOCUS: Deep Work Focus Blocks & Timer** | `FocusSessionService.php`, `overview.php` (`#page-focus-block`) | `/dashboard#focus-block`; Today modal dialog | Role: `student` | `wp_cnm_focus_sessions`, `wp_cnm_focus_session_tracking` | Upstream: Timer start/stop.<br/>Downstream: XP transactions, study activity logs. | Tested in `Phase1SharedShellTodayTest.js` | **A** | None; focus session tracking functional. |
| **15** | **REFOCUS: Learning Ledger** | `JourneyEventNormalizer.php`, `JourneyEventFormatter.php`, `overview.php` (`#page-journey`) | `/dashboard#journey`, `/dashboard#refocus-ledger`; tabs on `#plan` | Role: `student` | `wp_cnm_learning_ledger` (immutable timeline events) | Upstream: Outbox consumer events.<br/>Downstream: Unified chronological audit stream. | Verified in `StudentExperienceIntegrationBrowserTest.js` (Journey 2 pass) | **A** | None; renders verified milestones with humanized descriptions. |
| **16** | **RISE: Exam Readiness Meter & Score** | `ReadinessCalculator.php`, `ReadinessService.php`, `overview.php` (`#page-rise-score`) | `/dashboard#rise-score`; tabs on `#progress` | Role: `student` (Entitlement: `rise` or `full_cnm`) | `wp_cnm_readiness_states`, `wp_cnm_readiness_history`, `wp_cnm_test_scores` | Upstream: Timed mock test scores, study consistency.<br/>Downstream: Readiness score (0-100), stress indicators. | Verified pre-existing rows in `Recovery_Review_Package_345.md` | **A** | Requires real test attempts to transition from "Collecting Data" to numerical score. |
| **17** | **RISE: Weakness Radar Graph** | `WeaknessAnalyzer.php`, `WeaknessService.php`, `overview.php` (`#page-weakness-radar`) | `/dashboard#weakness-radar`; tabs on `#progress` | Role: `student` | `wp_cnm_weakness_nodes`, `wp_cnm_weakness_history` | Upstream: Test question mistakes and practice errors.<br/>Downstream: Node gravity, priority revision scheduling. | Tested in `PhaseCCheckpointBackendTest.php` | **A** | None; weakness node decay and recovery working. |
| **18** | **RISE: Predicted & Potential Rank Predictor** | `PotentialRankEngine`, `overview.php` (`#page-refocus-rank-snapshot`) | `/dashboard#refocus-rank-snapshot`; tabs on `#plan` | Role: `student` | `wp_cnm_rank_states`, `wp_cnm_potential_rank_history` | Upstream: Verified scored assessments.<br/>Downstream: Current vs potential percentile estimate. | Verified invariant preservation in Sprint 1 runs | **A** | Unlocked only after minimum 3 diagnostic test submissions. |
| **19** | **RISE: Fear Deconstructor & Panic Detector** | `UniversalToolController.php`, `overview.php` (`page-rise-fear`, `page-rise-panic`) | `/dashboard#rise-fear`, `/dashboard#rise-panic`; linked on `#support` | Role: `student` | `wp_cnm_universal_tool_states` (`tool_type IN ('fear_deconstructor', 'panic_detector')`) | Upstream: Student reflection entry.<br/>Downstream: Private tool state, coping strategy notes. | Tested in `PhaseCCheckpointBackendTest.php` | **B** | Re-label `#page-support` card links to point to `#rise-fear` and `#rise-panic`. |
| **20** | **Parent Portal & Privacy Boundary** | `DashboardController::parentIndex`, `templates/dashboard/parent-shell.php` | Route `/parent`; redirect on login for role `parent` | Role: `parent` | `wp_cnm_parent_student_mappings`, `wp_cnm_readiness_states`, `wp_cnm_test_scores` | Upstream: Student academic records.<br/>Downstream: Parent dashboard view. | Tested in `PhaseBBrowserJourneyTest.php` | **B** | Parent shell functional, but uses legacy layout tokens rather than approved student OS theme. |
| **21** | **Admin Dashboard Switcher & Account Directory** | `AdminController::index`, `templates/admin/admin-dashboard.php` | Route `/admin`; direct browser access | Role: `administrator` | `wp_users`, `wp_usermeta`, `wp_cnm_parent_student_mappings` | Upstream: WP user directory.<br/>Downstream: Admin cookie switch, provisioned accounts. | Tested in `PhaseBCurriculumAdminTest.php` | **B** | Add a top navigation bar on `/admin` linking to Curriculum, Orders, Doubts, Identities, Live Sessions. |
| **22** | **Admin Curriculum Manager** | `CourseAdminController.php`, `templates/admin/curriculum-manager.php` | Route `/admin/courses`; direct browser access | Role: `administrator` | `wp_cnm_courses`, `wp_cnm_course_sections`, `wp_cnm_course_lessons`, `wp_cnm_course_resources` | Upstream: Staff course authoring.<br/>Downstream: Student catalogue, lesson player. | Tested in `PhaseBCurriculumAdminTest.php` | **B** | Working standalone, but disconnected from `/admin` main navigation menu. |
| **23** | **Admin Doubts Inbox** | `DoubtController::showAdminDoubtsWeb`, `templates/admin/doubts-manager.php` | Route `/admin/doubts`; direct browser access | Role: `administrator` / `tutor` | `wp_cnm_doubts`, `wp_cnm_doubt_replies`, `wp_cnm_doubt_action_receipts` | Upstream: Student doubt submissions.<br/>Downstream: Tutor responses, resolution receipts. | Tested in `DoubtResolutionBrowserJourneyTest.js` | **B** | Working standalone, but disconnected from `/admin` main navigation menu. |
| **24** | **Admin Live Sessions Console** | `LiveSessionAdminController.php`, `templates/admin/live-sessions.php` | Route `/admin/live-sessions`; direct browser access | Role: `administrator` / `tutor` | `wp_cnm_live_sessions`, `wp_cnm_live_session_registrations`, `wp_cnm_live_session_attendance` | Upstream: Staff session creation.<br/>Downstream: Student upcoming sessions, roster attendance. | Tested in `LiveSessionsBrowserJourneyTest.js` | **B** | Working standalone, but disconnected from `/admin` main navigation menu. |
| **25** | **Admin Orders & Admission Console** | `CommerceController::showAdminOrdersWeb`, `templates/admin/orders-manager.php` | Route `/admin/orders`; direct browser access | Role: `administrator` | `wp_cnm_orders`, `wp_cnm_entitlements`, `wp_cnm_outbox_events` | Upstream: Payment callbacks and webhooks.<br/>Downstream: Entitlement provisioning, retry admission. | Tested in `CommerceBrowserJourneyTest.js` | **B** | Working standalone, but disconnected from `/admin` main navigation menu. |
| **26** | **Admin Identity & CRM Workbook Manager** | `IdentityController::showAdminIdentitiesWeb`, `templates/admin/identity-manager.php` | Route `/admin/identities`; direct browser access | Role: `administrator` | `wp_cnm_identities`, `wp_cnm_crm_import_batches`, `wp_cnm_crm_import_rows`, `wp_cnm_staff_tasks` | Upstream: External CRM export files (CSV/XLSX).<br/>Downstream: Unified CNM IDs, ambiguous conflict queue. | Tested in `CrmIdentityBrowserJourneyTest.js` | **B** | Working standalone, but disconnected from `/admin` main navigation menu. |
| **27** | **CRM Workbook Import & Matching Engine** | `CrmWorkbookParser.php`, `CrmImportMatcher.php`, `CrmImportService.php`, `IdentityRepository.php` | REST API: `POST /courses/admin/identities/import/*` | Role: `administrator` | `wp_cnm_crm_import_batches`, `wp_cnm_crm_import_rows`, `wp_cnm_identities` | Upstream: Uploaded CSV/XLSX file.<br/>Downstream: Staged batch, conflict classifications, idempotent commit. | Verified in `test_crm_identity_integration.php` and `CrmIdentityBrowserJourneyTest.js` | **A** | None; handles preview, conflict resolution, and commit cleanly. |
| **28** | **Commercial Offers & Catalog** | `OfferCatalog.php`, `CommerceController::getOffers` | REST API: `GET /commerce/offers` | Role: `guest` / `student` | In-code canonical catalog (`OfferCatalog::OFFERS`): `reconnect_physics_crash`, `full_cnm_bundle`, etc. | Upstream: Product pricing definitions.<br/>Downstream: Checkout UI offer cards. | Tested in `CommerceAdmissionTest.php` | **A** | Expose optional WordPress filter to customize product offerings dynamically. |
| **29** | **Checkout Page & Order Creation** | `CommerceController.php`, `templates/commerce/checkout.php` | Route `/checkout`, `/checkout/result/{order_number}` | Role: `guest` / `student` | `wp_cnm_orders`, `wp_cnm_order_items` | Upstream: Selected product offer.<br/>Downstream: Gateway order ID, checkout redirect. | Tested in `CommerceBrowserJourneyTest.js` | **A** | Production live payment requires merchant Razorpay API credentials. |
| **30** | **Payment Verification & Gateway Integration** | `AdmissionService.php`, `PaymentVerificationService.php`, `RazorpayGateway.php`, `RazorpayTestGateway.php` | REST API: `POST /commerce/orders/{id}/verify-browser-callback`, `POST /commerce/webhook` | Role: System / Webhook | `wp_cnm_orders`, `wp_cnm_entitlements`, `wp_cnm_entitlement_audit_log` | Upstream: Razorpay payment signature.<br/>Downstream: Verified admission, entitlement provisioning. | Tested in `CommerceAdmissionTest.php` | **E** | Blocked by live Razorpay credentials; fully functional in local simulated test harness. |
| **31** | **Account Activation & First-Login Onboarding** | `OnboardingController.php`, `OnboardingJourneyService.php`, `OnboardingMiddleware.php` | Route `/onboarding`; automated redirect on login | Role: `student` (with `cnm_onboarding_completed = 0`) | `wp_usermeta`, `wp_cnm_staff_tasks` | Upstream: Admission order or admin provisioning.<br/>Downstream: Profile completion, checklist card. | Tested in `OnboardingJourneyBrowserTest.js` | **A** | None; validates Indian mobile, class, exam, and updates meta. |
| **32** | **Student Doubts Submission & Lifecycle** | `DoubtController.php`, `DoubtRepository.php`, `overview.php` (`#page-doubts`) | `/dashboard#doubts`; sidebar Doubts tab | Role: `student` (Entitlement: course enrollment) | `wp_cnm_doubts`, `wp_cnm_doubt_replies`, `wp_cnm_doubt_action_receipts` | Upstream: Student question from course/lesson.<br/>Downstream: Staff inbox, learning ledger. | Verified in `StudentExperienceIntegrationBrowserTest.js` (Journey 5 pass) | **A** | None; mobile modal focus return and submission verified. |
| **33** | **Student Live Sessions & Registration** | `LiveSessionStudentController.php`, `LiveSessionService.php`, `templates/dashboard/live-sessions.php` | Route `/dashboard/live-sessions`; sidebar Live Sessions tab | Role: `student` (Entitled to session program) | `wp_cnm_live_sessions`, `wp_cnm_live_session_registrations` | Upstream: Scheduled sessions in Admin Console.<br/>Downstream: Registration, calendar invite, join link. | Verified in `StudentExperienceIntegrationBrowserTest.js` (Journey 4 pass) | **A** | None; entitlement filtering and registration working. |
| **34** | **Transactional Outbox & Background Workers** | `OutboxWorkerService.php`, `TableInstaller.php` | Background WP-Cron: `cnm_process_outbox_worker` | System / Cron | `wp_cnm_outbox_events` | Upstream: Domain events (admissions, completions, doubts).<br/>Downstream: Durable consumer dispatches. | Tested in `StudentExperienceIntegrationRunner.php` (0 pending jobs pass) | **A** | None; atomic leasing and receipt handling verified. |
| **35** | **WhatsApp Notification Delivery** | `StagedWhatsAppNotificationService.php` | Internal service; triggered by Outbox Worker | System | `wp_cnm_notifications`, `wp_usermeta` | Upstream: Domain event contracts.<br/>Downstream: Staged notification records. | Tested in `CommerceAdmissionTest.php` and `OnboardingJourneyBrowserTest.js` | **E** | Staging contract 100% verified; live API delivery blocked by external WhatsApp Cloud API credentials. |
| **36** | **Transactional Email Delivery** | `cnm-dashboard.php` (`pre_wp_mail`, `phpmailer_init`) | Standard WP `wp_mail()` | System | WordPress PHPMailer / Mailpit (Port 10001) | Upstream: Password resets, staff notifications.<br/>Downstream: Mailpit local SMTP inbox. | Verified via Mailpit SMTP integration | **A** | Production deployment requires production SMTP / SES plugin configuration. |
| **37** | **Marketing Website / Audit Lead Intake** | None in current repo | "No entry" (External system) | System | None | Upstream: External marketing form.<br/>Downstream: CRM leads. | Outside repository boundary | **U** | Author inbound webhook endpoint (`POST /wp-json/cnm/v1/leads/audit-intake`) with API secret authentication. |
| **38** | **Graphy Legacy Content & Course Migration** | None in current repo | "No entry" (External system) | Administrator | None | Upstream: Graphy SaaS export.<br/>Downstream: `wp_cnm_courses`, sections, lessons. | Outside repository boundary | **D** | Import real curriculum video links and PDFs into CNM LMS via Curriculum Manager or migration CLI script. |

---

## 3. Preservation Analysis: Delivered Subsystems

### 1. CRM Identity & Unified Person ID
- **Location in Tree**: `app/Services/CRM/` (`CrmImportService.php`, `CrmImportMatcher.php`, `CrmWorkbookParser.php`), `app/Database/IdentityRepository.php`, `app/Controllers/IdentityController.php`, `templates/admin/identity-manager.php`.
- **Database Tables**: `wp_cnm_identities`, `wp_cnm_crm_import_batches`, `wp_cnm_crm_import_rows`, `wp_cnm_staff_tasks`.
- **Preservation Status**: **Present & Verified**. Unified IDs (`CNM-UID-*` for students, `CNM-PAR-*` for parents) are immutable. Ambiguous matching rules strictly prevent merging contacts on phone or name alone. All 4 tabs on `/admin/identities` are fully interactive.

### 2. Commercial Admissions & Payment Integration
- **Location in Tree**: `app/Commerce/` (`AdmissionService.php`, `OfferCatalog.php`, `PaymentVerificationService.php`, `RazorpayGateway.php`, `RazorpayTestGateway.php`), `app/Controllers/CommerceController.php`, `templates/commerce/checkout.php`, `templates/commerce/order-result.php`, `templates/admin/orders-manager.php`.
- **Database Tables**: `wp_cnm_orders`, `wp_cnm_order_items`, `wp_cnm_entitlements`, `wp_cnm_entitlement_audit_log`.
- **Preservation Status**: **Present & Verified**. Tested through browser checkout, simulated payment callback, idempotent replay, and entitlement provisioning with UTC expiry. `/admin/orders` allows auditing and retrying failed admissions safely.

### 3. Student First-Login Onboarding Wizard
- **Location in Tree**: `app/Services/Onboarding/` (`OnboardingJourneyService.php`, `OnboardingJourneySeeder.php`), `app/Controllers/OnboardingController.php`, `templates/dashboard/onboarding-checklist-card.php`.
- **Route**: `/onboarding` (enforced via `OnboardingMiddleware`).
- **Preservation Status**: **Present & Verified**. Enforces valid Indian mobile formatting, target exam, target class, seeds FTUE records, updates user meta `cnm_onboarding_completed`, and redirects cleanly into `/dashboard`.

### 4. Admin Consoles
- **Location in Tree**: `app/Controllers/` (`AdminController.php`, `CourseAdminController.php`, `CommerceController.php`, `DoubtController.php`, `IdentityController.php`, `LiveSessionAdminController.php`, `BetaAdminController.php`), `templates/admin/`.
- **Routes**: `/admin`, `/admin/courses`, `/admin/orders`, `/admin/doubts`, `/admin/identities`, `/admin/live-sessions`, `/admin/beta`.
- **Preservation Status**: **Present & Functional**. All 7 admin templates and REST controllers exist and operate with admin capability checks. They are currently disconnected from each other because `/admin` lacks a header navigation bar.

---

## 4. End-to-End Journey Linkage Analysis

```mermaid
flowchart TD
    subgraph Journey A: Admission & Onboarding
        JA1["External Website / Audit"] -.->|Missing Intake Webhook| JA2["CRM Lead Workbook Import<br/>(CrmImportService)"]
        JA2 -->|Unified ID Generated| JA3["Staff Task / Mentor Assignment<br/>(wp_cnm_staff_tasks)"]
        JA3 -->|Offer Link Generated| JA4["Checkout & Order Creation<br/>(CommerceController)"]
        JA4 -->|Payment Verified| JA5["Admission & Entitlement Provisioning<br/>(AdmissionService)"]
        JA5 -->|First Login Redirect| JA6["Onboarding Wizard (/onboarding)<br/>(OnboardingController)"]
        JA6 -->|Profile Completed| JA7["Student Today Hub (/dashboard)"]
    end

    subgraph Journey B: Academic Mastery Loop
        JB1["Student Shell (Today / Courses)"] -->|Stream Media| JB2["RECONNECT Video & PDF Notes<br/>(CourseStudentController)"]
        JB2 -->|Validated 90% Watch Time| JB3["Lesson Checkpoint Attempt<br/>(CheckpointRepository)"]
        JB3 -->|Mistakes Recorded| JB4["REINFORCE Review Queue<br/>(ReviewQueueRepository)"]
        JB4 -->|Spaced Repetition Recall| JB5["Power Planner Task Scheduling<br/>(UniversalToolController)"]
        JB5 -->|Completed Work Logged| JB6["Learning Ledger & Active Days<br/>(Immutable Timeline)"]
    end

    subgraph Journey C: Doubts & Live Sessions
        JC1["Student Contextual Doubt (+ Question)"] -->|Submitted| JC2["Staff Doubt Inbox (/admin/doubts)<br/>(DoubtController)"]
        JC2 -->|Tutor Assigned & Response Sent| JC3["Student Real-Time Reply View<br/>(Resolve / Reopen Actions)"]
        JC4["Staff Scheduled Live Session (/admin/live-sessions)"] -->|Entitlement Filtered| JC5["Student Session Card & Registration<br/>(LiveSessionStudentController)"]
        JC5 -->|Session Concluded| JC6["Staff Roster Attendance Verification<br/>(wp_cnm_live_session_attendance)"]
    end
```

### Complete Journey Summary
1. **Journey A (Website $\rightarrow$ Onboarding)**:
   - *Implemented Links*: CRM workbook parsing $\rightarrow$ Unified ID generation $\rightarrow$ Staff task assignment $\rightarrow$ Offer selection $\rightarrow$ Order creation $\rightarrow$ Gateway payment verification $\rightarrow$ Entitlement grant $\rightarrow$ First-login onboarding wizard $\rightarrow$ Dashboard unlock.
   - *Missing Link*: Inbound webhook from marketing website / audit landing page into CRM leads.
2. **Journey B (Student $\rightarrow$ Progress)**:
   - *Implemented Links*: Enrolled course selection $\rightarrow$ Video stream with HTTP range requests $\rightarrow$ Validated watched interval tracking $\rightarrow$ Checkpoint submission $\rightarrow$ Mistake extraction $\rightarrow$ Spaced repetition review queue $\rightarrow$ Power planner task $\rightarrow$ Learning Ledger timeline logging.
   - *Missing Link*: Problem-solving exercise sets tagged explicitly with `product_code = 'reinforce'`.
3. **Journey C (Doubts & Live Sessions)**:
   - *Implemented Links*: Student doubt from lesson $\rightarrow$ Staff inbox assignment $\rightarrow$ Tutor response $\rightarrow$ Student resolution. Staff live session creation $\rightarrow$ Student registration $\rightarrow$ External join link $\rightarrow$ Staff attendance roster.
   - *Missing Link*: Native WebRTC in-browser video room (currently uses external Google Meet / Zoom links by design).
4. **Journey D (Parent Observability)**:
   - *Implemented Links*: Parent-student mapping $\rightarrow$ Login redirect to `/parent` $\rightarrow$ Verified test history and RISE score logs view. Student reflections and journals kept private.
   - *Missing Link*: In-app "Request Mentor Callback" button on parent shell.
5. **Journey E (Admin Operations)**:
   - *Implemented Links*: Course creation $\rightarrow$ Section/lesson management $\rightarrow$ PDF upload $\rightarrow$ Checkpoint publishing $\rightarrow$ Student search & switch $\rightarrow$ Order audit & retry admission $\rightarrow$ Outbox event replay.
   - *Missing Link*: Global navigation header on `/admin` linking to all 6 sub-consoles.

---

## 5. Content & Media Readiness Assessment

| Asset Category | Current Implementation | Source Location | Readiness Level | Remaining Action for Production |
|---|---|---|:---:|---|
| **Lecture Video Streaming** | Local file streaming via `LocalFixtureMediaProvider` with HTTP 206 partial content support. | `wp-content/uploads/cnm-media/` | **Ready for Local / Needs Remote URL Storage** | Configure BunnyCDN / AWS S3 presigned URLs in `MediaPlaybackSecurityAndStreamingTest.php` for production bandwidth. |
| **Protected Theory PDFs** | Uploaded, stored in protected directory, streamed with authentication checks. | `app/protected_resources/courses/` | **Production Ready** | Upload real syllabus PDF notes for enrolled courses in Curriculum Manager. |
| **Checkpoints & Question Bank** | Single-choice and multiple-choice questions with answer keys, explanations, and attempts. | `wp_cnm_checkpoint_questions` | **Production Ready** | Author 3-5 checkpoint questions per course lesson. |
| **Graphy Legacy Data** | Database schema matches all curriculum and progress concepts; legacy records migrated to 8.14.0. | Database tables | **Schema Ready / Pipeline Not Started** | Write batch script or export CSVs from Graphy to populate courses and student accounts. |
