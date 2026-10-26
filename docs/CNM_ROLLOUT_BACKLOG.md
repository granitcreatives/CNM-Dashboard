# CNM Platform Rollout Backlog & Prioritized Implementation Plan

**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard`  
**Evaluation Date**: 2026-10-26  
**Companion Register**: [`docs/CNM_SYSTEM_COMPLETION_REGISTER.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/docs/CNM_SYSTEM_COMPLETION_REGISTER.md)  
**Accepted Phases**: Phase 1 (Shared Shell + Today) & Phase 2 (RECONNECT Playback & Progress Isolation) are strictly preserved and closed.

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

### Item 1.1: Unified Admin Switchboard Navigation Header & Inter-Console Routing
- **Category**: Staff Operations & Workflow Continuity
- **Current Status**: All 6 dedicated consoles (`/admin/courses`, `/admin/orders`, `/admin/doubts`, `/admin/identities`, `/admin/live-sessions`, `/admin/beta`) are 100% implemented, role-gated, and functional. However, the root `/admin` template contains only high-level metrics with **zero navigation links** to these consoles, forcing staff to manually type URL paths.
- **Specific Files to Modify / Create**:
  - `templates/admin/header.php` *(new reusable navigation header partial)*
  - `templates/admin/overview.php` *(include shared header and add navigation quick-access cards)*
  - `templates/admin/courses.php` *(include shared header)*
  - `templates/admin/orders.php` *(include shared header)*
  - `templates/admin/doubts.php` *(include shared header)*
  - `templates/admin/identities.php` *(include shared header)*
  - `templates/admin/live_sessions.php` *(include shared header)*
  - `templates/admin/beta.php` *(include shared header)*
  - `assets/css/admin.css` *(styling for unified admin navigation bar and responsive hamburger menu)*
- **Concrete Acceptance Criteria**:
  1. A shared `<nav class="cnm-admin-nav">` is displayed at the top of every admin console view.
  2. Clear top-level links are present:
     - **Overview** (`/admin`)
     - **Curriculum** (`/admin/courses`)
     - **Orders & Admissions** (`/admin/orders`)
     - **Doubt Desk** (`/admin/doubts`)
     - **CRM & Identities** (`/admin/identities`)
     - **Live Sessions** (`/admin/live-sessions`)
     - **Beta Ops** (`/admin/beta`)
  3. The current active console tab is highlighted with an active visual indicator.
  4. Nested detail views (e.g., editing a specific course section or viewing a doubt thread) display breadcrumb navigation returning to the parent console.
  5. Navigation works seamlessly on tablet and mobile viewports.
- **Operational Impact if Omitted**: High operational friction and human error. Staff, mentors, and academic administrators cannot switch between course editing, verifying admissions, resolving student doubts, and checking live session rosters without memorizing internal route URLs.
- **Rough Effort Estimate**: **3 – 4 hours** (Frontend HTML/CSS partial & template inclusion).

---

### Item 1.2: Production Razorpay Merchant Gateway Configuration & Webhook Verification
- **Category**: Commerce & Financial Operations
- **Current Status**: The complete checkout, order lifecycle, payment signature verification, and entitlement provisioning engine (`CommerceController`, `AdmissionService`, `RazorpayGateway`) is fully implemented and tested under simulated test harnesses. Production deployment requires live credentials and inbound webhook verification.
- **Specific Files to Modify / Create**:
  - `app/public/wp-config.php` (or secure server environment variables): define production constants `CNM_COMMERCE_KEY_ID`, `CNM_COMMERCE_KEY_SECRET`, and `CNM_COMMERCE_WEBHOOK_SECRET`.
  - `app/Services/Commerce/RazorpayGateway.php`: ensure live API endpoint endpoints (`api.razorpay.com/v1`) are targeted when production keys are present.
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

### Item 1.3: Real Syllabus Content Seeding & Media Upload for Pilot Modules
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

### Item 1.4: Wire Support Screen Subprogram Anchors to Implemented Universal Tools
- **Category**: Student Experience & Dashboard Integrity
- **Current Status**: The dashboard `#page-support` template renders several action cards (e.g., "Friction Tracker", "Cognitive Reframing", "Strategy Designer") that point to dead hash anchors (`#friction-tracker`, `#cognitive-reframing`). The actual tools implemented in `UniversalToolController` use distinct identifiers: `#bug-tracker`, `#identity-audit`, `#reset-engine`, `#power-zone`, `#operator-profile`, `#win-vault`, and `#rise-fear`.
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
- **Operational Impact if Omitted**: Students attempting to access mindset and strategy tools from the support screen click broken links, giving the impression that the REWIRE tools are non-functional.
- **Rough Effort Estimate**: **1 – 2 hours** (HTML href update and JS tab transition verification).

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
- **Current Status**: Leads are currently imported via manual CSV/XLSX workbooks in `/admin/identities`. A public or HMAC-secured API receiver is needed so that external diagnostic audits and marketing landing pages automatically feed leads into the CRM pipeline.
- **Specific Files to Modify / Create**:
  - `app/Controllers/LeadIntakeController.php` *(new REST controller)*
  - `app/Services/CRM/LeadIntakeService.php` *(lead ingestion, validation, and deduplication logic)*
  - `routes/api.php` *(register `POST /wp-json/cnm/v1/leads/audit-intake`)*
- **Concrete Acceptance Criteria**:
  1. Endpoint accepts JSON payloads containing student contact details, exam category, diagnostic score, and mindset friction tags.
  2. Validates incoming requests using a shared HMAC secret header (`X-CNM-Signature`) or bearer token.
  3. Invokes `IdentityRepository` to match existing profiles by canonical phone/email or generate a new Unified ID.
  4. Enqueues a staff lead-qualification task in `wp_cnm_staff_tasks`.
  5. Emits an outbox event to send an instant diagnostic score breakdown to the student via WhatsApp.
- **Operational Impact if Omitted**: Staff must continuously export leads from marketing landing pages (Webflow/WordPress/Typeform) and manually upload spreadsheets into the admin console, resulting in slow follow-up times and lead leakage.
- **Rough Effort Estimate**: **1 – 2 days**.

---

### Item 2.2: Live WhatsApp Business Cloud API Delivery Adapter
- **Category**: Student Engagement & Notifications
- **Current Status**: `StagedWhatsAppNotificationService` stages structured JSON event contracts into `wp_cnm_outbox_events`. A production HTTP transport adapter is needed to deliver these payloads to students' WhatsApp accounts via the Meta WhatsApp Business Cloud API (or Twilio/Gupshup).
- **Specific Files to Modify / Create**:
  - `app/Services/Notifications/WhatsAppCloudApiProvider.php` *(implements `WhatsAppNotificationServiceInterface`)*
  - `app/Services/Notifications/NotificationServiceProvider.php` *(binds provider based on environment config)*
- **Concrete Acceptance Criteria**:
  1. Formats approved Meta HSM templates for:
     - Onboarding welcome and login magic link.
     - Tutor response alert when a doubt is answered.
     - Live masterclass reminder (1 hour before session start).
     - Spaced repetition daily review reminder.
  2. Dispatches asynchronous HTTP POST requests to `https://graph.facebook.com/v18.0/{phone_number_id}/messages`.
  3. Records Meta message ID and delivery status back into `wp_cnm_outbox_events`.
  4. Gracefully handles user opt-outs and rate limits.
- **Operational Impact if Omitted**: Platform relies entirely on email or in-app dashboard alerts. Student attendance at live sessions and response times to doubt resolutions drop significantly.
- **Rough Effort Estimate**: **2 – 3 days** (API client development, error handling, and Meta template verification).

---

### Item 2.3: Parent Portal Shell & Design Token Modernization
- **Category**: Parent Experience & Observability
- **Current Status**: The Parent Dashboard (`/parent`) is functionally isolated and cryptographically secure (verified test scores and RISE metrics visible; private journals and reflections strictly blocked). However, it uses older, legacy CSS rather than the approved dark/light student OS design system tokens.
- **Specific Files to Modify**:
  - `templates/parent/dashboard.php`
  - `assets/css/parent.css` (re-align with tokens from `assets/css/app.css`)
- **Concrete Acceptance Criteria**:
  1. Adopts the unified design tokens: fonts, background elevation, card borders, and responsive grid.
  2. Renders real-time RISE quadrant progression and test score timeline.
  3. Adds an actionable "Request Mentor Callback" button that automatically creates an urgent task in `wp_cnm_staff_tasks`.
  4. Verifies 100% data boundary integrity: reflections, journals, and private study notes remain strictly excluded from the parent API payload.
- **Operational Impact if Omitted**: Parents encounter a visual interface that looks outdated compared to the premium student dashboard, impacting brand perception during renewal discussions.
- **Rough Effort Estimate**: **1 – 2 days**.

---

### Item 2.4: Graphy Legacy Course & Student Batch Migration Importer
- **Category**: Data Migration & Legacy Student Onboarding
- **Current Status**: The database schema and models support all legacy progress tracking with provenance isolation (tested up to 8.14.0). However, importing hundreds of existing Graphy courses and student completion histories currently requires manual SQL queries.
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

### Selected Task: **Unified Admin Console Navigation Header & Inter-Console Routing** (Item 1.1)

### Detailed Justification:
1. **Unblocks Operational Execution**:
   The CNM platform currently possesses six dedicated, fully functioning administrative engines:
   - Curriculum Manager (`/admin/courses`)
   - Order & Admission Auditor (`/admin/orders`)
   - Doubt Resolution Desk (`/admin/doubts`)
   - Unified CRM & Identity Switchboard (`/admin/identities`)
   - Live Session Masterclass Scheduler (`/admin/live-sessions`)
   - Beta Ops & Outbox Replay Console (`/admin/beta`)
   
   However, the root `/admin` dashboard template contains no links connecting them. To publish courses, review payments, answer doubts, or inspect student records, staff must currently memorize and manually type URLs into the browser address bar. Providing a unified header transforms these disconnected consoles into a cohesive operational hub.

2. **Zero External Blockers & Zero Third-Party Credentials Required**:
   Unlike Razorpay live keys (requires payment gateway approval) or WhatsApp delivery (requires Meta business verification), this task requires **zero external API credentials**. It can be designed, implemented, and fully tested immediately in the canonical environment.

3. **Zero Database Schema Risk**:
   The task requires no database migrations, no changes to user tables, and no alterations to existing business logic. All underlying REST APIs and controllers are already implemented, tested, and role-gated with capability checks.

4. **Highest Leverage for First Paid Pilot**:
   Before admitting paying pilot students, the operational team must populate curriculum (Item 1.3) and manage orders (Item 1.2). Building the shared navigation header immediately empowers staff to execute all subsequent pilot setup tasks with speed and confidence.
