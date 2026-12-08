# CNM Platform Rollout Backlog & Prioritized Implementation Plan

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Evaluation Date**: 2026-10-26  
**Companion Register**: [`docs/CNM_SYSTEM_COMPLETION_REGISTER.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/docs/CNM_SYSTEM_COMPLETION_REGISTER.md)  
**Accepted Phases**: Phase 1 (Shared Shell + Today) & Phase 2 (RECONNECT Playback & Progress Isolation) are strictly preserved and closed.  
**Recently Completed**: Unified Admin Console Navigation Header (Item 1.1) verified via `AdminNavigationWorkflowTest.php` (83/83 passed, exit 0).

---

## 1. Backlog Structure & Ordering Rationale

This backlog translates the Whole-System Completion Register into a finite, sequenced action plan. It categorizes all remaining work into three strictly separated operational horizons:
1. **Section 1: Required for First Paid Pilot** — The critical path required to accept 10–30 paying students, deliver live and recorded curriculum, handle doubts, and verify academic progress with high staff oversight.
2. **Section 2: Required Before Wider Rollout** — Automations, integrations, and architectural enhancements necessary to scale from tens to hundreds of students without operational friction or manual overhead.
3. **Section 3: Later Enhancements** — Advanced optimizations, AI-assisted tools, and native mobile enhancements that add value post-launch but do not block revenue or core pedagogical delivery.

---

## Section 1: Required for First Paid Pilot

The items in this section represent the minimal operational bridge between the existing functional subsystems and live student onboarding.

---

### [COMPLETED] Item 1.1: Unified Admin Switchboard Navigation Header & Inter-Console Routing
- **Category**: Staff Operations & Workflow Continuity
- **Status**: **100% COMPLETED & VERIFIED**
- **Delivered Changes**:
  - `templates/admin/nav-header.php` created: shared, capability-aware header connecting all 7 verified admin consoles (`/admin`, `/admin/courses`, `/admin/identities`, `/admin/orders`, `/admin/doubts`, `/admin/live-sessions`, `/admin/beta`).
  - `templates/admin/admin-dashboard.php` updated: included shared header and added 6 verified quick-launch console cards.
  - `templates/admin/curriculum-manager.php`, `templates/admin/identity-manager.php`, `templates/admin/orders-manager.php`, `templates/admin/doubts-manager.php`, `templates/admin/live-sessions.php`, `templates/admin/beta-operations.php` updated to include shared navigation header.
  - `app/Routing/Middleware/AdminRoleMiddleware.php` tightened: strictly enforces administrator privileges (`manage_options`).
  - `app/Routing/Middleware/DoubtStaffRoleMiddleware.php` created: narrowly admits tutors and doubt desk managers (`manage_cnm_doubts`, `tutor` role).
  - `app/Routing/Middleware/CrmStaffRoleMiddleware.php` created: narrowly admits CRM operators (`manage_cnm_crm`).
  - `app/Controllers/AdminController.php` updated: privileged actions (`switchStudent()`, `createStudent()`, `updatePermissions()`) enforce `manage_options` directly at the controller layer and return 403 Forbidden on unauthorized requests, preventing capability bypass even with valid nonces.
  - `app/Database/Migrations/AddBetaOperationsTablesMigration.php` repaired: corrected SQL syntax for WordPress `dbDelta` compatibility and verified isolated repair/idempotency path.
- **Verification Evidence**:
  - `tests/Sprint1/AdminNavigationWorkflowTest.php`: **83/83 assertions passed (exit code 0)**.
  - `tests/Sprint1/AdminNavigationBrowserTest.js`: Headless Chrome CDP walkthrough across all 7 consoles, keyboard Tab and Enter navigation, mobile 375x667 viewport offscreen scroll/click, and live session/doubt desk control interactions passing with clean screenshots.

---

### Item 1.2: Wire Support Screen Subprogram Anchors to Implemented Universal Tools
- **Category**: Student Experience & Dashboard Integrity
- **Current Status**: The student dashboard `#page-support` template renders action cards (e.g., "Friction Tracker", "Cognitive Reframing", "Strategy Designer") that point to dead hash anchors (`#friction-tracker`, `#cognitive-reframing`). The actual tools implemented in `UniversalToolController` use distinct identifiers: `#bug-tracker`, `#identity-audit`, `#reset-engine`, `#power-zone`, `#operator-profile`, `#win-vault`, and `#rise-fear`.
- **Specific Files to Modify**:
  - `templates/dashboard/overview.php` (update card anchor targets and labels in `#page-support`)
  - `assets/js/app.js` (ensure hashchange listener transitions to the corresponding subprogram tab and triggers tool state fetch)
- **Concrete Acceptance Criteria**:
  1. Card "Friction Tracker" anchors directly to `#bug-tracker`.
  2. Card "Cognitive Reframing" anchors directly to `#identity-audit`.
  3. Card "Reset Protocol" anchors directly to `#reset-engine`.
  4. Card "Power Zone" anchors directly to `#power-zone`.
  5. Card "Operator Profile" anchors directly to `#operator-profile`.
  6. Card "Win Vault" anchors directly to `#win-vault`.
  7. Clicking any card activates the corresponding tool view, loads the student's saved state via REST API, and allows seamless saving.
- **Operational Impact if Omitted**: Students attempting to access mindset and strategy tools from the support screen encounter broken links, appearing unpolished and unfinished.
- **Rough Effort Estimate**: **1 – 2 hours** (HTML href update and JS tab transition verification).

---

### Item 1.3: Production Razorpay Merchant Gateway Configuration & Webhook Verification
- **Category**: Commerce & Financial Operations
- **Current Status**: The complete checkout, order lifecycle, payment signature verification, and entitlement provisioning engine (`CommerceController`, `AdmissionService`, `RazorpayGateway`) is fully implemented and tested under simulated test harnesses. Production deployment requires live credentials and inbound webhook verification.
- **Specific Files to Modify / Create**:
  - `app/public/wp-config.php` (or secure server environment variables): define production constants `CNM_COMMERCE_KEY_ID`, `CNM_COMMERCE_KEY_SECRET`, and `CNM_COMMERCE_WEBHOOK_SECRET`.
  - `app/Services/Commerce/RazorpayGateway.php`: ensure live API endpoints (`api.razorpay.com/v1`) are targeted when production keys are present.
  - `app/Controllers/CommerceController.php`: verify `handleWebhook` executes idempotent admission on `payment.captured` events with SHA256 HMAC signature validation.
- **Concrete Acceptance Criteria**:
  1. Live Razorpay key pair (`rzp_live_...`) loads from environment configuration.
  2. `POST /api/commerce/checkout` successfully creates live Razorpay orders with exact paisa amounts.
  3. Client-side checkout modal opens and completes live UPI/Card transactions.
  4. Inbound webhook `POST /api/commerce/webhook` validates `X-Razorpay-Signature` against `CNM_COMMERCE_WEBHOOK_SECRET`.
  5. Webhook correctly transitions order status to `PAID`, triggers `AdmissionService::provisionAdmission()`, creates WP student user, grants entitlements, and enqueues welcome notification.
  6. Replayed webhooks or duplicate callbacks are safely discarded with HTTP 200 without duplicate admissions.
- **Operational Impact if Omitted**: The platform cannot collect real money online. Paid pilot admissions would require manual bank transfers, manual payment auditing, and manual CLI user provisioning.
- **Rough Effort Estimate**: **4 – 6 hours** (Environment configuration, webhook setup, and live sandbox test transaction).

---

### Item 1.4: Real Syllabus Content Seeding & Media Upload for Pilot Modules
- **Category**: Academic Curriculum & Content
- **Current Status**: The streaming player, validated 90% watched-interval tracking, protected PDF downloader, and checkpoint submission systems are 100% verified. However, current content consists of test fixtures ("NEET Organic Chemistry Sprint 1 Fixture", "Synthetic Mechanics Demo"). Real syllabus modules must be populated.
- **Specific Files / Systems Involved**:
  - Curriculum Manager (`/admin/courses`)
  - Protected PDF storage: `app/protected_resources/courses/`
  - Video asset hosting (local storage or private CDN bucket)
  - Tables: `wp_cnm_courses`, `wp_cnm_course_sections`, `wp_cnm_course_lessons`, `wp_cnm_course_resources`, `wp_cnm_learning_checkpoints`, `wp_cnm_checkpoint_questions`
- **Concrete Acceptance Criteria**:
  1. At least 1–2 authentic foundational subject modules (e.g., Physics: Kinematics / Chemistry: Chemical Bonding) published with real lesson titles and durations.
  2. Authentic high-definition video files accessible via the authenticated media streaming endpoint.
  3. Accompanying PDF revision notes uploaded and downloadable/viewable via `/dashboard/courses/lesson/{id}/resource`.
  4. 3–5 concept-check questions configured per lesson with clear answer explanations.
  5. Watched interval tracking enforces the 90% threshold against actual video durations before enabling checkpoint submissions.
- **Operational Impact if Omitted**: Paying pilot students log into an empty platform or see synthetic dummy content, severely undermining trust.
- **Rough Effort Estimate**: **1 – 2 days** (Content gathering, PDF formatting, video upload, and checkpoint authoring).

---

### Item 1.5: Production Cron Runner for Outbox Workers & Staged Notifications
- **Category**: System Reliability & Asynchronous Communication
- **Current Status**: `UniversalOutboxWorkerService` processes queued events (notifications, admission provisioning, CRM task creation) reliably. In local development and testing, workers are invoked manually or during test runs. Production requires a persistent cron scheduler.
- **Specific Files to Modify / Create**:
  - `bin/run-outbox-worker.php` *(production CLI invocation script with memory limit and lockfile checks)*
  - Host OS Cron / Scheduled Task configuration: run `php bin/run-outbox-worker.php` every 1 to 2 minutes.
  - Or configure WordPress scheduled cron hook (`wp_schedule_event`) in plugin entry point `cnm-dashboard.php`.
- **Concrete Acceptance Criteria**:
  1. The outbox worker executes reliably on a 1-minute schedule.
  2. Pending outbox events in `wp_cnm_outbox_events` transition from `pending` $\rightarrow$ `processing` $\rightarrow$ `delivered`.
  3. Staged WhatsApp notification contracts are dispatched or logged to external provider.
  4. Failed deliveries retry with exponential backoff up to 3 attempts, then transition to `dead_letter` without halting the worker.
  5. Lockfile prevents concurrent overlapping worker executions.
- **Operational Impact if Omitted**: Asynchronous background jobs (admission processing, automated reminders, doubt notifications) stall indefinitely unless an administrator manually runs the worker script via CLI.
- **Rough Effort Estimate**: **3 – 4 hours** (CLI script wrapper, lock mechanism, and cron setup).

---

## Section 2: Required Before Wider Rollout

These items automate manual interventions, connect external marketing funnels, and optimize delivery for scale (100–1,000+ students).

---

### Item 2.1: Marketing Website / Audit Intake Inbound Webhook Receiver
- **Category**: CRM, Lead Generation & Sales Automation
- **Current Status**: Marketing site runs externally on Next.js / Vercel. Leads are currently imported via manual CSV/XLSX workbooks in `/admin/identities`. A public or HMAC-secured API receiver is needed so that external diagnostic audits and marketing landing pages automatically feed leads into the CRM pipeline.
- **Specific Files to Modify / Create**:
  - `app/Controllers/LeadIntakeController.php` *(new REST controller)*
  - `app/Services/CRM/LeadIntakeService.php` *(lead ingestion, validation, and deduplication logic)*
  - `routes/web.php` *(register `POST /wp-json/cnm/v1/leads/audit-intake`)*
- **Concrete Acceptance Criteria**:
  1. Endpoint accepts JSON payloads containing student contact details, exam category, diagnostic score, and mindset friction tags.
  2. Validates incoming requests using a shared HMAC secret header (`X-CNM-Signature`) or bearer token.
  3. Invokes `IdentityRepository` to match existing profiles by canonical phone/email or generate a new Unified ID.
  4. Enqueues a staff lead-qualification task in `wp_cnm_staff_tasks`.
  5. Emits an outbox event to send an instant diagnostic score breakdown to the student via WhatsApp.
- **Operational Impact if Omitted**: Staff must continuously export leads from marketing landing pages and manually upload spreadsheets into the admin console, resulting in slow follow-up times and lead leakage.
- **Rough Effort Estimate**: **1 – 2 days**.

---

### Item 2.2: Live WhatsApp Business Cloud API Delivery Adapter
- **Category**: Student Engagement & Notifications
- **Current Status**: `StagedWhatsAppNotificationService` stages structured JSON event contracts into `wp_cnm_outbox_events`. A production HTTP transport adapter is needed to deliver these payloads to students' WhatsApp accounts via the Meta WhatsApp Business Cloud API (or Twilio/Gupshup).
- **Specific Files to Modify / Create**:
  - `app/Services/Notifications/WhatsAppCloudApiProvider.php` *(implements `WhatsAppNotificationServiceInterface`)*
  - `app/Services/Notifications/NotificationServiceProvider.php` *(binds provider based on environment config)*
- **Concrete Acceptance Criteria**:
  1. Formats approved Meta HSM templates for welcome magic link, tutor reply alert, live masterclass reminder, and spaced repetition daily review reminder.
  2. Dispatches asynchronous HTTP POST requests to `https://graph.facebook.com/v18.0/{phone_number_id}/messages`.
  3. Records Meta message ID and delivery status back into `wp_cnm_outbox_events`.
  4. Gracefully handles user opt-outs and rate limits.
- **Operational Impact if Omitted**: Platform relies entirely on email or in-app dashboard alerts. Student attendance at live sessions and response times to doubt resolutions drop significantly.
- **Rough Effort Estimate**: **2 – 3 days**.

---

### [COMPLETED] Item 2.3: Parent Portal Shell & Design Token Modernization
- **Category**: Parent Experience & Observability
- **Current Status**: **100% COMPLETED & VERIFIED (Wave-2 Parent Portal v2)** — Rebuilt on `cnm-design-tokens.css` (Obsidian Dark + Daylight Light + `@media print`) with modular `<= 400`-line partials under `templates/dashboard/parent/partials/`, tokenized `assets/css/parent-portal.css` + `assets/js/parent-portal.js` (`assets/dist/`), 0-child onboarding (`templates/dashboard/parent/onboarding.php`), Parent Mobile OTP signup/login (`/parent/signup`), 2-step consent-bound single-use code linking + DPDP minor consent + student approval & bidirectional revocation, "Who can see my data" panel in `templates/components/settings-hub.php`, headline verdict + WoW delta, score-trend SVG chart, subject/chapter heat-map, syllabus coverage %, `< 30` cohort average gate, urgent "Request Mentor Callback" (`wp_cnm_staff_tasks`), PTM booking, weekly digest cron (`wp_cnm_parent_digests`) + notification logs, 7d/1d renewal reminders + GST invoice downloads, parent-owned `EN | हिं` toggle, and mobile responsive card + bottom-nav layout.
- **Specific Files Modified / Created**:
  - `templates/dashboard/parent-shell.php` & `templates/dashboard/parent/partials/*.php`
  - `templates/dashboard/parent/onboarding.php` & `templates/auth/parent-otp-signup.php`
  - `assets/css/parent-portal.css` & `assets/js/parent-portal.js`
  - `app/Services/Parent/{ParentDashboardService,ParentOnboardingAndConsentService,ParentActionService,ParentDigestService}.php`
  - `app/Controllers/{DashboardController,ParentPortalController}.php` & `templates/components/settings-hub.php`
- **Concrete Acceptance Criteria**:
  1. Adopts unified design tokens (`cnm-design-tokens.css` + `assets/css/parent-portal.css`) across Dark & Daylight Light modes with `0px` horizontal overflow (`320px`, `390px`, `1440px`).
  2. Renders headline verdict, score trend timeline, Weakness Radar heat-map, syllabus coverage %, and `< 30` batch-average gate.
  3. Actionable "Request Mentor Callback" & PTM booking persist urgent tasks into `wp_cnm_staff_tasks` and `wp_cnm_parent_ptm_bookings`.
  4. Enforces 100% data boundary integrity: REWIRE private reflections, distraction notes, and doubts remain strictly excluded from parent payloads, and 2-step consent-bound linking requires student approval & supports bidirectional revocation.

---

### Item 2.4: Graphy Legacy Course & Student Batch Migration Importer
- **Category**: Data Migration & Legacy Student Onboarding
- **Current Status**: The database schema and models support all legacy progress tracking with provenance isolation (tested up to 8.14.0). However, importing existing Graphy courses and student completion histories currently requires manual SQL queries.
- **Specific Files to Modify / Create**:
  - `app/Services/Migration/GraphyImportService.php`
  - `bin/import-graphy-batch.php`
- **Concrete Acceptance Criteria**:
  1. Ingests standard Graphy CSV exports: course hierarchy, lesson metadata, student accounts, and watch percentages.
  2. Creates courses, sections, and lessons with proper slugification and order indices.
  3. Migrates student progress records with `completion_origin = 'legacy'`, preserving `baseline_progress_percent` and completion status without fabricating intervals.
  4. Provides a `--dry-run` flag that reports exact record insertion counts and identifies conflicts before touching the database.
- **Operational Impact if Omitted**: Transitioning existing cohorts from Graphy into CNM requires laborious manual scripting and risks corrupted student progress records.
- **Rough Effort Estimate**: **2 – 3 days**.

---

### Item 2.5: Cloud Video Transcoding & HLS Streaming Boundary (BunnyCDN / Cloudflare)
- **Category**: Infrastructure, Security & Scalability
- **Current Status**: Lectures currently stream via `LocalFixtureMediaProvider` using HTTP 206 partial range requests. While fully functional for local development and pilot batches, scaling to hundreds of concurrent video streams requires an external CDN with adaptive bitrate HLS streaming and tokenized authentication.
- **Specific Files to Modify / Create**:
  - `app/Services/Media/BunnyStreamProvider.php` (implements `MediaProviderInterface`)
  - `app/Controllers/CourseStudentController.php` (generate short-lived HMAC-signed stream tokens)
- **Concrete Acceptance Criteria**:
  1. Generates time-limited, signed playback tokens (valid for 2 hours).
  2. Delivers adaptive bitrate HLS streams (`.m3u8` / `.ts` segments) matching student network conditions.
  3. Prevents hotlinking and direct downloading of video files.
  4. Maintains exact compatibility with the 90% watched-interval tracking engine in `assets/js/lesson-player.js`.
- **Operational Impact if Omitted**: High server bandwidth costs, video buffering on mobile 4G networks, and exposure of direct MP4 URLs to piracy.
- **Rough Effort Estimate**: **2 – 3 days**.

---

### Item 2.6: Admin Consoles Visual Harmonization & Shared Design Token Adoption
- **Category**: Staff Operations & Visual Coherence
- **Current Status**: All 7 admin consoles are connected via the shared header and verified functionally. However, their individual content bodies use heterogeneous layouts and legacy CSS (e.g. Curriculum uses `.cnm-curriculum-admin-container`, Orders uses a custom dark theme `.orders-table-wrapper`, Live Sessions uses standard admin tables, Doubt Desk uses a split inbox layout, and Beta Operations uses a dual-grid feed).
- **Specific Files to Modify**:
  - `templates/admin/curriculum-manager.php`
  - `templates/admin/orders-manager.php`
  - `templates/admin/doubts-manager.php`
  - `templates/admin/live-sessions.php`
  - `templates/admin/beta-operations.php`
  - `templates/admin/identity-manager.php`
- **Concrete Acceptance Criteria**:
  1. Standardize font family, typography scale, surface elevations, and card borders across all admin consoles to match the approved CNM platform design tokens (`var(--bg-card)`, `var(--border-subtle)`, gold accents).
  2. Maintain responsive data tables and status badge styles consistently.
  3. Preserve all existing event handlers, forms, nonces, and controller endpoints without functional changes.
- **Operational Impact if Omitted**: Visual inconsistency across admin screens, though zero impact on functionality, authorization, or navigation.
- **Rough Effort Estimate**: **1 – 2 days**.

---

## Section 3: Later Enhancements (Post-Scale Optimizations)

These capabilities enhance the platform's technological differentiation after the core academic and commercial engine is operating at scale.

---

### Item 3.1: In-Browser WebRTC Live Classrooms
- **Category**: Live Learning & Engagement
- **Description**: Embed interactive video classrooms directly inside the student dashboard using WebRTC SDKs (e.g., LiveKit or Daily.co), replacing external Zoom/Meet links.
- **Key Deliverables**: Automated in-class attendance capture, synchronized presentation whiteboard, and real-time student doubt submission during live lectures.
- **Rough Effort Estimate**: **1 – 2 weeks**.

### Item 3.2: AI Doubt Assistant & Socratic Hint Generator
- **Category**: Academic Acceleration & AI
- **Description**: Provide an immediate AI tutor response when a student submits a doubt, citing exact video lecture timestamps and conceptual hints while keeping the thread queued for human tutor validation.
- **Key Deliverables**: Integration with LLM API (e.g., Gemini 1.5 Pro), vector embeddings of lecture transcripts, and staff review approval workflow.
- **Rough Effort Estimate**: **1 – 2 weeks**.

### Item 3.3: Rich KaTeX Assessment Question Bank Editor
- **Category**: Curriculum Management
- **Description**: Full web-based question editor in Curriculum Manager supporting complex mathematical and chemical LaTeX rendering, diagram uploads, and randomized question bank test generators.
- **Key Deliverables**: Visual formula preview, bulk question import via LaTeX/Markdown, and automated difficulty weighting.
- **Rough Effort Estimate**: **2 weeks**.

### Item 3.4: Native Mobile Application Wrapper (PWA / React Native)
- **Category**: Mobile Experience
- **Description**: Package the responsive web application into a standalone mobile app with offline video caching and native OS push notifications.
- **Key Deliverables**: Biometric authentication, background video playback, and offline note-taking sync.
- **Rough Effort Estimate**: **3 – 4 weeks**.

---

## 4. Recommended ONE Next Implementation Task

### Selected Task: **Wire Support Screen Subprogram Anchors to Implemented Universal Tools** (Item 1.2)

### Detailed Justification:
1. **Immediate Student-Facing Polish**:
   The admin console navigation is now 100% connected, responsive, and verified across all 7 operational destinations. On the student side, the `#page-support` screen contains 6 prominent cards (Friction Tracker, Cognitive Reframing, Reset Protocol, Power Zone, Operator Profile, Win Vault) that currently point to dead prototype anchors. Wiring these to the already-implemented tools (`#bug-tracker`, `#identity-audit`, `#reset-engine`, `#power-zone`, `#operator-profile`, `#win-vault`) immediately eliminates broken links on the student dashboard.
2. **Zero External Dependencies**:
   Requires no external credentials, no third-party accounts, and no live merchant keys (unlike Razorpay or WhatsApp).
3. **Zero Database Risk**:
   Requires only simple anchor and tab-activation wiring in `templates/dashboard/overview.php` and `assets/js/app.js`. All backend persistence endpoints in `UniversalToolController` and database tables in `wp_cnm_universal_tool_states` are already verified and functional.
4. **Fast Turnaround (< 2 hours)**:
   Completing this item brings the student-facing REWIRE & support hub to 100% operational coherence before seeding live curriculum content or conducting live payment runs.
