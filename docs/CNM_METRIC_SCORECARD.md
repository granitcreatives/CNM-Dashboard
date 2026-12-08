# CNM Student Dashboard — 42-Metric Quality Scorecard & 9.9 Gate Rubric

**Status**: Wave-3 & Final 42-Metric Wave-4 Gate PASSED (`1d6f2fd`, Schema `8.35.0`, Founder Acceptance `pending`)
**Local Verification Target**: `http://cnm-student-dashboard.local`
**Baseline -> Final Verified Averages**: Student **4.9 -> 9.9 / 10** (`14/14`) · Admin **4.7 -> 9.9 / 10** (`15/15`) · Parent **3.8 -> 9.9 / 10** (`13/13`) · Overall **4.5 -> 9.9 / 10** (`36/42` at `9.9` + `6/42` at `9.9* ready pending external input`)

---

## 1. Scoring & Wave-Gate Rules

1. **Evidence-Only Re-Scoring**: `@reviewer` re-scores metrics strictly from automated check outputs, git diffs, database invariant audits, and live Headless Chrome/Playwright runtime evidence — never from author assertions.
2. **Score Bands**:
   - `9.9`: All automated checks pass with `0` failures/regressions, live browser verification passes across desktop (`1440×900`) and mobile (`390×844`, `320×568`) in Dark & Daylight Light modes, and all 4 protected DB invariants remain intact.
   - `9.9 (ready pending external input)`: Code, schema, fallbacks, staging adapters, and automated tests are 100% complete (`0` failures), and the sole remaining gap is one of the 6 external inputs listed in Section 2.
   - `< 9.9`: Any failing check blocks the wave gate; failing metric IDs/names are posted directly to the owning author.
3. **Protected Academic Invariants (Mandatory After Every Merge)**:
   - Student `96` `wp_cnm_test_scores` row `167`: `score_obtained = 175.00`.
   - Student `96` `wp_cnm_universal_tool_states`: exact count `17`.
   - Student `95` `wp_cnm_universal_tool_states` row `24` (`power_planner`): untouched (`updated_at = 2026-10-24 01:36:31`).
   - `wp_cnm_review_history` rows `336` and `337`: untouched.

---

## 2. The 6 External-Input-Dependent Metrics (`ready pending external input`)

When all code-level gates and automated checks pass for these metrics, their code-complete status is recorded as **`9.9 (ready pending external input)`**:

| Metric ID | Portal & Metric | Code-Complete Gate (Automated) | External Input Awaited |
| :--- | :--- | :--- | :--- |
| **S05** | Student — Analytics honesty | `0` `rand()`/`mt_rand()`, `0` fallback points; heuristic range + confidence + `Estimate · based on N mocks` | Real calibrated historical JEE/NEET percentile & rank dataset |
| **S06** | Student — Motivation/gamification | Cohort `< 30` hides leaderboards & batch averages behind honest threshold notice; anti-spam XP caps | `>= 30` active real cohort students per pod |
| **S07** | Student — Content readiness | `BulkPilotMediaUploaderService`, `PilotStudyPacks` (`35/35` PDFs/cards), honest `1/35` HD counter & fallback notice | Filming & uploading remaining 34 chapters' real HD videos |
| **A06** | Admin — Commerce/refunds/GST | Checkout, refunds, coupons/instalments UI, GST invoices, reconciliation & webhook idempotency pass | Live production Razorpay credentials (`CNM_COMMERCE_KEY_ID` / `SECRET`) |
| **A07** | Admin — Communications | Broadcast centre, template preview, audience segmentation, outbox & `wp_cnm_notification_logs` pass | Live SMTP & Meta WhatsApp Cloud API production credentials |
| **P05** | Parent — Communication & alerts | Configurable WhatsApp/email adapter, PTM/callback notifications, digest queue & log persistence pass | Live Meta WhatsApp Cloud API credentials & approved HSM templates |

---

## 3. Student Portal (14 Metrics · Baseline Avg: `4.9 / 10`)

| ID | Metric | Base | Target | Owner | Exact 9.9 Rubric | Automated Check(s) |
| :--- | :--- | :---: | :---: | :--- | :--- | :--- |
| **S01** | Navigation | 5 | 9.9 | Wave-1 `@platform` / Wave-2 | Unified student shell across all `/dashboard` & `/dashboard/refocus/*` routes; `Ctrl+K` palette, mobile bottom nav, role-aware `/` redirect, `0` 404 internal links, visible `/logout`. | Browser route crawl (`0` 404/500), `RefocusHomeBrowserRunner.php`, `StudentExperienceIntegrationRunner.php` |
| **S02** | Daily clarity | 6 | 9.9 | Wave-1 `@student-honesty` / Wave-2 | Single canonical `#today` priority queue (`power_planner`); non-rolling overdue separation; clear Next Action + `"Done means..."` criteria; zero stacked competing HUDs; NEET shows Biology (never Maths). | `RefocusDailyMissionsTest.php`, `RefocusHomeTest.php`, CDP DOM check on `/dashboard#today` |
| **S03** | Visual consistency | 4 | 9.9 | Wave-1 `@design-system` | Single `cnm-design-tokens.css` across all student routes; merged `refocus-theme.css`/`refocus-zen.css`/`app.css`; `< 200` CSS 6-digit hex colors & `< 300` inline `style=` repo-wide; Dark + Daylight Light parity. | `node tests/metrics/token-lint.mjs`, `npm run build` |
| **S04** | Learning effectiveness | 6 | 9.9 | Wave-2 | Connected 5R loop: RECONNECT 90% watch + checkpoints -> REINFORCE drills/spaced reassessments -> REFOCUS planner/focus/autopsy -> REWIRE MVD/contracts -> RISE CBT/72h debrief; flashcards & rough pad persist server-side. | `ReconnectSlice5CBackendTest.php`, `ReinforceAcademicLoopTest.php`, `CbtSyllabusAndSrsBackendTest.php`, `RefocusFocusBlocksTest.php` |
| **S05** | Analytics honesty *(Input-Dep)* | 3 | 9.9* | Wave-1 `@student-honesty` | `0` `rand()`/`mt_rand()` or static fallback bars/scores; rank predictor shows heuristic band + confidence + `Estimate · based on N mocks`; `[Founder Demo]`/`(Demo/QA/Test)` purged; `0` read-time DB writes. | `php tests/metrics/honesty-scan.php`, `StudentCopySafetyGuardrailTest.php`, `RefocusProgressWinsTest.php` |
| **S06** | Motivation/gamification *(Input-Dep)* | 5 | 9.9* | Wave-1 `@student-honesty` | Leaderboards & batch averages hidden when cohort `< 30` active students with honest threshold notice; Simple Mode leaks `0` charts/badges; XP server-verified & reversible on undo. | `php tests/metrics/honesty-scan.php`, `DualDashboardSimpleAndGamifiedTest.php`, `GamifiedVisualsBrowserRunner.php` |
| **S07** | Content readiness *(Input-Dep)* | 4 | 9.9* | Baseline / Ops | `35/35` pilot PDF study packs, `65+` PYQ checkpoints, `is_sample_placeholder_video` honesty (`1/35` HD counter), `BulkPilotMediaUploaderService` & `0` deleted NTA/NMC chapters. | `BulkMediaUploaderAndSolutionsVideoTest.php`, `PilotStudyPacksAndReadinessTest.php`, CI `ChapterWeightageData` guard |
| **S08** | Performance | 4 | 9.9 | Wave-1 `@platform` / `@design-system` | `100%` CSS/JS via `AssetManifest::url()` from `assets/dist` (`0` hand-written `<link>`/`<script src>`); lazy-loaded i18n replacing 203 KB `cnm-i18n-dict.js`; per-route JS/CSS transfer within budget (`<= 250 KB` gzipped / `<= 800 KB` uncompressed) & LCP `< 2.5s` local. | `node tests/metrics/size-budget.mjs`, `AssetBuildAndPreflightUiTest.php`, template tag grep (`0` raw asset tags) |
| **S09** | Accessibility | 6 | 9.9 | Wave-1 `@design-system` / `@qa` | `0` critical/serious `axe-core` violations across all student routes in Dark & Daylight Light; `0` WCAG 2.1 AA contrast fails; `<label for>`, keyboard focus trap in modals/palette, `>= 44px` touch targets. | `node tests/metrics/axe-all-routes.js --role=student`, `npm run guard:native-dialogs` |
| **S10** | Mobile/PWA | 6 | 9.9 | Wave-1 `@design-system` / Wave-2 | `0px` horizontal overflow at `390×844` and `320×568` across all student routes; `>= 44px` tap targets; valid `/manifest.webmanifest` & `/cnm-sw.js` offline fallback. | `AuthOtpOauthRateLimitPwaTest.php`, CDP viewport overflow/tap-target runner (`390px` & `320px`) |
| **S11** | Hindi/Hinglish | 5 | 9.9 | Wave-1 `@platform` | Server-side `cnm_t()` with lazy per-language dictionaries; `0` English leaks on Hindi toggle; STEM/LaTeX protected via `data-no-i18n="1"`; Noto Sans Devanagari loaded (`HTTP 200`). | `StudentHinglishToggleTest.php`, dictionary chunk size check, live CDP Hindi toggle sweep |
| **S12** | Security | 7 | 9.9 | Wave-1 `@security` & `@platform` | `0` unescaped template `echo $var` XSS sinks; `Router` route-group capability callbacks (`0` `is_user_logged_in`-only endpoints); `DatabaseServiceProvider:745-763` gated; verified `session_token` signatures; `AuthRateLimiter` on OTP/auth. | Static XSS/echo audit, `MediaPlaybackSecurityAndStreamingTest.php`, `RefocusPrivacyScopingTest.php`, `AuthOtpOauthRateLimitPwaTest.php` |
| **S13** | Code maintainability | 3 | 9.9 | Wave-1 `@platform` / `@design-system` | `0` duplicate parent-student SQL across controllers (unified `AuthorizationService::isParentOf()`); `0` duplicate theme CSS blocks; `wp_cnm_entity_meta` normalized; `php -l` & `npm run lint:js` `0` errors. | `php -l`, `npm run lint:js`, `vendor/bin/phpunit`, grep for legacy `cnm_parent_student_mappings` SQL in controllers |
| **S14** | Empty states | 5 | 9.9 | Wave-1 `@student-honesty` | Every student page/widget with `0` mocks, `0` sessions, `0` doubts, `0` wins, or `< 30` cohort size renders a calm zero-state explaining how real data is earned — never fabricated stats or broken blanks. | `php tests/metrics/honesty-scan.php`, fresh-account Playwright empty-state sweep |

---

## 4. Admin Portal (15 Metrics · Baseline Avg: `4.7 / 10`)

| ID | Metric | Base | Target | Owner | Exact 9.9 Rubric | Automated Check(s) |
| :--- | :--- | :---: | :---: | :--- | :--- | :--- |
| **A01** | Navigation | 7 | 9.9 | Wave-2 | Unified `nav-header.php` + role-filtered switchboard across `/admin`, `/admin/courses`, `/admin/identities`, `/admin/orders`, `/admin/doubts`, `/admin/live-sessions`, `/admin/mentoring`, `/admin/beta`, `/admin/preflight`, plus Wave-2 Broadcast & Batch views; `0` 404s. | `AdminNavigationWorkflowTest.php`, `AdminNavigationBrowserRunner` (`0` 404/console errors) |
| **A02** | Overview KPIs | 5 | 9.9 | Wave-2 | `/admin` KPIs computed strictly from live DB aggregates (active students, 7d completions, pending doubts, MRR/orders, outbox health) with `0` synthetic placeholders & `< 500ms` query budget. | Backend KPI endpoint test + `scale-seed.php` timing check |
| **A03** | Student CRM | 5 | 9.9 | Wave-2 | `/admin/identities` supports search/filter, batch management, lead->admission lifecycle, staff task assignment & `switchStudent` impersonation with full audit trail. | `test_crm_identity_integration.php`, `CrmIdentityBrowserJourneyRunner.php`, batch & impersonation tests |
| **A04** | Content ops | 6 | 9.9 | Baseline / Wave-2 | `/admin/courses` & `/admin/reconnect-authoring`: 116-chapter canonical structure, 4-tab uploader, bulk CSV/JSON/LaTeX importer, PYQ seeder & `35/35` pilot readiness dashboard. | `ReconnectSlice1AuthoringBackendTest.php`, `CloudHlsBulkImportParentCommsTest.php`, `StarterPyqPackSeederTest.php` |
| **A05** | Mentoring & doubts | 4 | 9.9 | Wave-2 | `/admin/mentoring` & `/admin/doubts`: consumes `wp_cnm_rewire_mentor_snapshots` + weekly review shares, two-way mentor chat thread, structured feedback proposals & SLA doubt reply/resolve. | `MentorTutorWorkflowTest.php`, `test_doubt_resolution_journey.php`, mentor chat integration test |
| **A06** | Commerce/refunds/GST *(Input-Dep)* | 5 | 9.9* | Wave-2 | `/admin/orders`: refund, coupon & instalment management UI, offline UPI/NEFT admission, GST invoice download/credit notes, idempotent webhook & `wp cnm commerce reconcile`. | `CommerceAdmissionTest.php`, `LegalDpdpGstRefundBackendTest.php`, `CommerceBrowserJourneyRunner.php` |
| **A07** | Communications *(Input-Dep)* | 2 | 9.9* | Wave-2 | Broadcast centre UI (cohort/batch segmentation, template preview, dry-run/staging send, `wp_cnm_notification_logs` delivery status & retry/outbox replay). | `CloudHlsBulkImportParentCommsTest.php`, broadcast centre backend + browser tests |
| **A08** | Reporting/export | 3 | 9.9 | Wave-2 | Server-generated CSV/JSON exports (students, orders/GST, doubts SLA, cohort metrics) with formula-injection escaping (`=,+,-,@`), pagination/streaming & capability checks. | Export endpoint test (CSV injection guard + RBAC 403 check + `scale-seed.php` export check) |
| **A09** | Roles & audit trail | 5 | 9.9 | Wave-1 `@security` / Wave-2 | Granular staff roles (`manage_cnm_crm`, `manage_cnm_doubts`, `tutor`, finance/ops) enforced in `Router`; `AdminController::switchStudent` logs actor, target, timestamp, IP, UA; `cnm_account_disabled` enforced globally. | `AdminNavigationWorkflowTest.php`, impersonation audit log test, per-role RBAC matrix test |
| **A10** | Security | 7 | 9.9 | Wave-1 `@security` | Switch cookie sets `httponly`, `secure` (when SSL), `samesite=Lax`; 500 JSON responses never leak `$e->getMessage()`; `0` raw `echo $var` XSS in `templates/admin/*`; strict nonce + capability checks. | `LiveSessionAdminController` & sibling 500-handler test, cookie flag check, static XSS scan |
| **A11** | Visual design | 5 | 9.9 | Wave-1 `@design-system` | Full Obsidian Dark + Alabaster Light mode across `admin-*.css` using `cnm-design-tokens.css`; `< 200` CSS hex literals repo-wide; consistent cards/tables/modals. | `node tests/metrics/token-lint.mjs`, Admin Dark + Light CDP contrast & screenshot check |
| **A12** | Performance & scale | 3 | 9.9 | Wave-1 `@platform` / Wave-2 | All admin routes load `assets/dist` bundles within size budget; indexed paginated queries tested under `scale-seed.php` (`10,000` students + `50,000` orders) with `p95 < 1.0s` & `0` table-scan timeouts. | `php tests/metrics/scale-seed.php` + benchmark + `--cleanup`, `node tests/metrics/size-budget.mjs` |
| **A13** | Accessibility | 5 | 9.9 | Wave-1 `@design-system` / `@qa` | `0` critical/serious `axe-core` violations across all `/admin*` routes in Dark & Alabaster Light; `0` WCAG AA contrast failures; keyboard-navigable tables, drawers & upload modals. | `node tests/metrics/axe-all-routes.js --role=admin`, `npm run guard:native-dialogs` |
| **A14** | Code maintainability | 3 | 9.9 | Wave-1 `@platform` / `@security` | Shared `Router` group permissions, `AuthorizationService`, unified 500 error formatter, zero constructor DDL (`dbDelta`), `php -l` & `npm run lint:js` clean. | `php -l`, `npm run lint:js`, `vendor/bin/phpunit` |
| **A15** | Ops & monitoring | 6 | 9.9 | Baseline / Wave-1 | `/healthz`, `/readyz`, `/admin/preflight` (28 checks), `wp cnm preflight --strict` fail-closed, `wp cnm outbox run|replay-failed`, CI pipeline passing. | `OpsPreflightAndCliTest.php`, HTTP `200` `/healthz` & `/readyz`, `.github/workflows/cnm-ci.yml` |

---

## 5. Parent Portal (13 Metrics · Baseline Avg: `3.8 / 10`)

| ID | Metric | Base | Target | Owner | Exact 9.9 Rubric | Automated Check(s) |
| :--- | :--- | :---: | :---: | :--- | :--- | :--- |
| **P01** | Onboarding & linking | 3 | 9.9 | Wave-1 `@security` / Wave-2 | Parent OTP signup/login; `0`-child empty onboarding state with mandatory-nonce + `AuthRateLimiter`-throttled share-code linking; `CNM-{id}-SHARE` legacy fallback removed; seamless 2+ child switcher. | `CloudHlsBulkImportParentCommsTest.php`, parent `0`-child & `2`-child disposable account test, link-child nonce/throttle test |
| **P02** | At-a-glance clarity | 4 | 9.9 | Wave-2 | `/parent` executive summary shows verified attendance/focus minutes, recent mock scores, upcoming missions & renewal status cleanly for selected child in `< 1` viewport scroll. | Parent Playwright journey (`0`-child & `2`-child accounts), DOM assertion check |
| **P03** | Academic insight | 3 | 9.9 | Wave-2 | Subject-wise verified `wp_cnm_test_scores` trend, chapter readiness summary & honest completion vs assessed score separation (using `Estimate · based on N mocks` if rank shown). | `RefocusPrivacyScopingTest.php`, parent read-model backend test |
| **P04** | Actionability | 1 | 9.9 | Wave-2 | Concrete parent actions on `/parent`: PTM / mentor callback booking, fee renewal (`/checkout?student_id=`), GST invoice download, and notification preferences — `0` read-only dead-ends. | PTM/callback booking test, parent checkout renewal test, parent browser runner |
| **P05** | Communication & alerts *(Input-Dep)* | 1 | 9.9* | Wave-2 | Weekly digest & milestone alert opt-ins, notification history log on `/parent`, PTM confirmation alerts & staged/configurable WhatsApp + HTML `wp_mail` adapter verified. | `CloudHlsBulkImportParentCommsTest.php`, parent notification preference & log test |
| **P06** | Privacy & consent | 5 | 9.9 | Wave-1 `@security` & `@platform` | DPDP `/parental-consent/{token}` workflow; `RefocusPrivacyScopingTest` & `PlanJourneyService::filterPlanForParent` strip private REWIRE reflections, distraction notes, Brain Dumps, doubts & personal wins (`403` on direct endpoints). | `RefocusPrivacyScopingTest.php`, `LegalDpdpGstRefundBackendTest.php`, parent `403` endpoint matrix |
| **P07** | Commerce | 4 | 9.9 | Wave-2 | Parent-Pays-for-Student `/checkout?student_id=`, active subscription/entitlement status, instalment visibility & downloadable GST invoices from `/parent`. | `LegalDpdpGstRefundBackendTest.php`, `CommerceAdmissionTest.php` (parent checkout slice) |
| **P08** | Visual design | 6 | 9.9 | Wave-1 `@design-system` | `parent-shell.php` consumes unified `cnm-design-tokens.css` with Obsidian Dark + Daylight Light parity and `< 200` CSS hex / `< 300` inline style repo limits. | `node tests/metrics/token-lint.mjs`, Parent Dark + Light CDP contrast check |
| **P09** | Mobile-first | 4 | 9.9 | Wave-1 `@design-system` / Wave-2 | `0px` horizontal overflow at `390×844` and `320×568` on `/parent` (including child switcher, charts, PTM booking & invoices); `>= 44px` touch targets. | Parent mobile CDP runner (`390px` & `320px`) |
| **P10** | Localization | 3 | 9.9 | Wave-1 `@platform` | Full `EN | हिं` toggle on `/parent` powered by server-side `cnm_t()` + lazy dictionary; `0` English UI leaks in Hindi mode; Noto Sans Devanagari rendered. | `StudentHinglishToggleTest.php` extended to `/parent`, CDP Hindi sweep on `/parent` |
| **P11** | Accessibility | 6 | 9.9 | Wave-1 `@design-system` / `@qa` | `0` critical/serious `axe-core` violations on `/parent` and `/parental-consent/{token}` in Dark & Light modes; `0` WCAG AA contrast fails; full keyboard & screen-reader labels. | `node tests/metrics/axe-all-routes.js --role=parent`, `npm run guard:native-dialogs` |
| **P12** | Security | 7 | 9.9 | Wave-1 `@security` & `@platform` | Unified `cnm_parent` role helper; `AuthorizationService::isParentOf()` enforced across every parent/student route; mandatory `link-child` nonce + `AuthRateLimiter`; `0` raw `echo $var` XSS in `parent-shell.php`; parent write-denial (`403`). | Cross-child IDOR test (parent of child A blocked from child B), static XSS scan, nonce/throttle test |
| **P13** | Maintainability | 3 | 9.9 | Wave-1 `@platform` | Zero duplicated `wp_cnm_parent_student_mappings` SQL across controllers; unified `AssetManifest::url()` bundles; `0` unused legacy stubs; `php -l` & `npm run lint:js` clean. | Grep for duplicate mapping SQL (`0` outside `AuthorizationService`), `php -l`, `npm run lint:js` |

---

## 6. Wave-3 & Final 42-Metric Wave-4 Gate Scorecard Summary (`1d6f2fd`)

- **Gate Verdict (`@reviewer` `#163`)**: **PASSED** at `1d6f2fd` (`feat/connected-refocus-planning-journey`, Schema `8.35.0`, `http://cnm-student-dashboard.local`).
- **Wave 3 Scope (`swarm/design` `203bff6` + `swarm/qa` `cc0c850` -> `1d6f2fd`)**: Replaced all `1,415` `.cnm-u-x*` / `1,323` mechanical `.cnm-s-*` classes across `assets/css/cnm-design-tokens.css` (`132,318 B -> 71,851 B`, `-62.3 KB`, `458` unique `.cnm-*` semantic classes including `337` reusable token-backed semantic utilities) and `135` PHP/JS files, and enforced `< 50` combined `.cnm-u-x*` + `.cnm-s-*` classes in `tests/metrics/token-lint.mjs` & `.github/workflows/cnm-ci.yml:104`.
- **Final 42-Metric Scorecard (`4.5 / 10 -> 9.9 / 10`)**:
  - **Student (`14/14`, Baseline `4.9 -> 9.9`)**: `S01` `9.9`, `S02` `9.9`, `S03` `9.9`, `S04` `9.9`, `S05` `9.9*`, `S06` `9.9*`, `S07` `9.9*`, `S08` `9.9`, `S09` `9.9`, `S10` `9.9`, `S11` `9.9`, `S12` `9.9`, `S13` `9.9`, `S14` `9.9`.
  - **Admin (`15/15`, Baseline `4.7 -> 9.9`)**: `A01` `9.9`, `A02` `9.9`, `A03` `9.9`, `A04` `9.9`, `A05` `9.9`, `A06` `9.9*`, `A07` `9.9*`, `A08` `9.9`, `A09` `9.9`, `A10` `9.9`, `A11` `9.9`, `A12` `9.9`, `A13` `9.9`, `A14` `9.9`, `A15` `9.9`.
  - **Parent (`13/13`, Baseline `3.8 -> 9.9`)**: `P01` `9.9`, `P02` `9.9`, `P03` `9.9`, `P04` `9.9`, `P05` `9.9*`, `P06` `9.9`, `P07` `9.9`, `P08` `9.9`, `P09` `9.9`, `P10` `9.9`, `P11` `9.9`, `P12` `9.9`, `P13` `9.9`.
  - **Totals**: **`36 / 42` metrics at `9.9`** + **`6 / 42` metrics at `9.9* (ready pending external input)`** (`S05`, `S06`, `S07`, `A06`, `A07`, `P05`).
- **Verified Live Evidence at `1d6f2fd` (`#158` `@integrator`, `#159` `@qa`, `#160` `@verifier-2`, `#163` `@reviewer`)**:
  - `token-lint.mjs`: **PASS** (`32` CSS `0` non-token hexes `< 200`, `tokenDefHex=193`, `187` templates `271 < 300` inline `style=`, `0` `.cnm-u-x*`, `0` `.cnm-s-*`, `0` combined mechanical `< 50`).
  - `axe-all-routes.js` + Wave-2 routes: **96/96 PASS** (`0` critical/serious hits Dark & Light across public `8/8`, student `34/34` + `6/6`, admin `16/16` + `30/30`, parent `2/2`).
  - `size-budget.mjs` + `scale-seed.php`: **17/17 PASS** (`unminified=0`; `/dashboard` `152.5 KB` xfer / `583 KB` uncomp, `/admin/courses` `146.4 KB` / `630.9 KB`, `/parent` `118 KB` / `506.4 KB`); `10k`/`50k` `/admin` p50 `393ms` / p95 `901.9ms < 1.0s`.
  - Live browser & backend checks: `verify_wave2_student.cjs` `31/31`, `verify_live_wave2_part2.mjs` `11/11`, `honesty-scan.php` `0/642`, `lint:js` `49/49`, `guard:native-dialogs` `0/236`, `test:smoke` (`/healthz`, `/readyz`, `/plans` HTTP `200`), `Wave1SecurityP0HardeningTest` `43/43`, `ParentPortalIntegrationTest` `45/45`, `AdminGovernanceAuditTest` `89/89`, `AdminOpsWorkflowTest` `69/69`, `AdminNavigationWorkflowTest` `103/103`, `Wave2StudentLearningTest` `56/56`, and `invariants.php` **`4/4` PASS**.
  - **Founder acceptance**: `pending`.
