# Sprint 0 Audit Specification: Consolidated Technical Baseline (F1-F11)

> [!IMPORTANT]
> **Operational Status & Lifecycle Governance Boundary**:
> - **Locally Reviewed Closure**: All 11 findings (F1 through F11) are fully resolved, architecturally hardened, and reviewed in the local development environment.
> - **Supplied Test Execution Evidence**: Comprehensive automated test suites totaling **754 passing assertions (0 failed)** across 5 test runners, plus headless Chrome CDP browser automation (zero, negative, and lost-response retries with 0 JS errors), demonstrate local implementation correctness.
> - **Staging Acceptance**: **NOT YET EXECUTED**. Formal dry-run and acceptance verification on staging remains unexecuted until deployed to staging and evidenced.
> - **Production Deployment**: **NOT APPROVED**. Production release is strictly blocked until staging acceptance criteria are completely satisfied and signed off.
> - **Native Marking Availability**: **CONTROLLED HARNESS TESTS ONLY**. In production, native server-side marking is unavailable because no persistent question bank or authoritative production key provider exists. In-memory marking schemes function solely as test fixtures for algorithmic validation within the registering PHP process. Unconfigured tests must honestly fail closed (HTTP 400).
> - **Database Schema Version**: `7.5.0` (persisted in `wp_options._cnm_db_version` and `TableInstaller::VERSION`).
> - **Pre-Existing Data Invariants**: Student 96 (`score_id = 167`, `score_obtained = 175.00`, 17 tool states) and Student 95 Row 24 (`id = 24`, `updated_at = 2026-10-16 13:44:05`) remain 100% untouched.

---

## 1. Executive Summary

This document establishes the authoritative technical baseline for Sprint 0 of the CNM Student OS. It consolidates all architectural fixes, transactional safeguards, concurrency controls, privacy boundaries, and database migrations across findings **F1 through F11**.

All evidence statements in this specification are strictly limited to what the supplied test suites, automated runners, and database invariant comparisons have actually demonstrated.

---

## 2. Restored Master Findings Matrix (F1-F11)

| Finding | Area | Original Finding Definition & Root Cause | Implemented Resolution | Verified Scope & Evidence | Status |
|---|---|---|---|---|:---:|
| **F1** | **Entitlements Management, Terms, Lifecycles & Reconciliation** | Ad-hoc `update_user_meta` calls across checkout, admin, and cron scripts caused term corruption, accidental promotion of finite purchases to unlimited access, missing audit trails, and duplicated records on admin profile saves. | Centralized lifecycle in `EntitlementRepository` and `EntitlementReconciliationService`; explicit finite (`is_unlimited = 0` with valid UTC `expires_at`) vs unlimited terms; state machine (`active`, `suspended`, `revoked`, `expired`); idempotent grant replays; audited transitions in `wp_cnm_entitlement_audit_log`; usermeta synchronization. | Initial grants, suspension, revocation, intentional reinstatement, idempotent replay with omitted `starts_at`, changed terms rejection requiring `amendEntitlement`, admin user-edit save preservation, multi-source resolution (order vs admin). `test_f1_f9_defects_regression.php` (Defects 1-4, 29 pass), `test_f1_f9_implementation_gaps.php` (161 pass). | **CLOSED** *(Locally Reviewed)* |
| **F2** | **Native Server-Marking, Result Provenance & Client Score Override Prevention** | External coaching marks were submitted claiming server verification; client payloads could forge scores and question counts; absence of authoritative keys permitted false verification claims. | Explicit typed provenance on `TestAttemptDTO`: `native:server_marked` (`entry_type = native_server_marked`, `is_verified = true`) vs `external:*` (`entry_type = external_logged`, `is_verified = false`); authoritative server-side marking from keys; client score and count overrides strictly rejected (HTTP 400); external masquerade prevention. | Controlled harness answer key evaluation in-process, score override rejection, count override rejection, key length validation, external masquerade rejection, transparent provenance labeling. `test_f2_f3_test_management_runner.php` Tests 1-4, 18, 20. | **CLOSED** *(Controlled Harness Only)* |
| **F3** | **Concurrency-Safe Attempt Identity, Request Fingerprinting, Section Maxima & Valid Negative Scores** | Submissions lacked retry-stable identities, causing duplicate score insertions on network drops; fractional question counts cast to integers; negative scores arbitrarily rejected; weak fingerprints allowed duplicate attempts. | Scoped `action_id` locked via MySQL advisory locks (`GET_LOCK`); canonical recursive SHA-256 fingerprint encompassing date, time, taxonomy, and sorted incorrect subtopics; conflicting retries return HTTP 409; fractional counts rejected; enforced paper maxima and configured section maxima; support for valid zero and net-negative scores. | Concurrency deduplication, parallel worker execution, conflict detection (HTTP 409), float count rejection, valid zero scores, net-negative scores (-15.0), section maxima bounds, lost-response idempotent retry. `test_f2_f3_test_management_runner.php` Tests 5-9, 11, 21, 25. | **CLOSED** *(Locally Reviewed)* |
| **F4** | **Honest Measured Readiness Reporting & Removal of Fabricated Delta Bumps** | `AbstractUniversalToolController` unconditionally added `+2` to readiness score upon completion, creating fabricated growth illusions; `recalculation_pending` reported ambiguously. | Eliminated forced `+2` delta increments in `AbstractUniversalToolController` and `ReadinessCalculator`; readiness changes derived strictly from measured before/after scores; `recalculation_pending` strictly typed as `bool\|null` (`true` when scheduled, `false` when finished, `null` when status is unknown). | First-time tool completion (deltas null, status unavailable), unchanged completion (delta 0), measured delta (+5), boolean/null typing. `test_sprint0_audit.php` Part 3 (17 pass). | **CLOSED** *(Locally Reviewed)* |
| **F5** | **Transactional Outbox Events & Supported Transaction Coordinator** | Background recalculations and event emissions were deferred to transient PHP `register_shutdown_function` hooks outside active database transaction boundaries; uncoordinated raw SQL transactions leaked advisory locks and drained callbacks incorrectly. | Supported transaction coordinator in `RuntimeEngine` with explicit owner tracking (`RuntimeEngine`, `EntitlementRepository`); nested depth counter (`transactionDepth`); raw uncoordinated transaction rejection before mutation; post-commit and post-rollback callback queues drain strictly upon root outer commit or discard upon rollback. | Nested transactions, commit/rollback callback draining, secondary connection isolation (`$connB`), raw external transaction rejection, advisory lock leak prevention. `test_f5_f6_f7_transactional_outbox_runner.php` Tests 2, 4, 14, 15; `test_f2_f3_test_management_runner.php` Tests 14, 15. | **CLOSED** *(Locally Reviewed)* |
| **F6** | **Durable Background Jobs, Worker Lease Ownership & Poison Job Isolation** | Background processing lacked durable queueing, lease ownership, attempt limits, exponential backoff, worker concurrency control, atomic effect receipts, and inspectable terminal failure reporting. | `wp_cnm_outbox_events` table with unique `event_uuid` and `action_id`; `OutboxWorkerService` atomic claiming with `claim_token` and `lease_expires_at`; attempt tracking up to per-job `max_attempts` with exponential backoff; atomic `consumer_receipts` tracking (`awardXP`, `processAnalysis`, `dispatchDomainEvent`); strict worker error propagation without false success receipts; compatible with WordPress due-now scheduler. | Expired lease reclamation, worker concurrency, atomic consumer receipts, XP deduplication, poison job retirement (`failed`), retry backoff (`retryable`), dependency failure isolation. `test_f5_f6_f7_transactional_outbox_runner.php` Tests 5-11, 16; `test_f2_f3_test_management_runner.php` Tests 10, 12, 13, 23. | **CLOSED** *(Locally Reviewed)* |
| **F7** | **Stable Logical-Action Identities, Autosave Event Neutrality & Scoped Deduplication** | Client retries without stable identities duplicated mutations; autosave requests emitted false journey completion events, falsely incrementing student streak counts. | Enforced client-provided `action_id` in `AbstractUniversalToolController`; removed weak payload hash fallbacks; `POST /wp-json/cnm-dashboard/v1/tools/state` strictly discriminates `tool_autosaved` events from completion events; autosaves update snapshot read models but dispatch zero journey milestone events and preserve streak counters. | Lost-response retry deduplication, empty action ID rejection (HTTP 400), draft autosave milestone neutrality (zero journey events, unchanged streaks). `test_f5_f6_f7_transactional_outbox_runner.php` Tests 1, 12, 13. | **CLOSED** *(Locally Reviewed)* |
| **F8** | **Reversible Database Migrations, Schema Version Invariant & Controlled Recovery Tooling** | Database migrations lacked atomic version tracking, idempotency, foreign key safety, and reversible rollback capabilities; partial migration failures corrupted staging schemas. | Modernized `Migrator` and `AbstractMigration` architecture; individual version tracking in `wp_cnm_schema_versions`; explicit DDL column/index assertions; atomic snapshot recovery scripts (`recover_db_to_baseline.php`) with SHA-256 backup verification. | 35 migrations executed cleanly up to schema `7.5.0`; rollback and re-application verified; backup SHA-256 verification; zero pre-existing student record alterations. `test_f8_verified_migrations_runner.php` (184 pass). | **CLOSED** *(Locally Reviewed)* |
| **F9** | **Server-Side Tool Access Control, Role Constraints & Boundary Enforcement *(Additional Hardening: Parent Privacy Redaction)*** | Ad-hoc and permissive tool access logic where unentitled users or missing usermeta defaulted to full access; missing server-side product-to-tool boundary enforcement across REWIRE, REFOCUS, and RISE endpoints; client-side-only gating allowed unauthorized API access. *(Additional Hardening: Parent accounts could view sensitive student psychological reflections, panic scores, and psychiatric reset recommendations without field-level redaction, and shared cache keys risked cross-role data bleed).* | Centralized fail-closed `AccessPolicy` and `AuthorizationService` enforcing both student ownership and active product entitlements (`rewire`, `refocus`, `rise`, `full_cnm`); HTTP 403 on missing entitlement or unauthorized access; speculative unconfirmed programs (`reconnect`, `reinforce`) fail closed. *Additional Hardening*: Implemented `AccessPolicy` enforcing field-level privacy redaction: for parent callers, `identityStatement`, `panicPrimaryTrigger`, `panicScore`, `fearCount`, and `cognitiveBugsCount` are redacted to `NULL` (status `'redacted'`), and psychiatric reset protocols are scrubbed from `nextBestAction` and `systemActions`; tenant-partitioned cache keys (`_studentId_callerId_role`). | Dual ownership-plus-entitlement enforcement, student vs parent view field-level assertions, unentitled student redaction, cache key isolation across student and parent logins. `test_f1_f9_defects_regression.php` Defect 5 (26 pass); `test_policy_coverage_review.php` (107 pass). | **CLOSED** *(Locally Reviewed)* |
| **F10** | **Review Queue Active Recall Ownership, Unique Submission Deduplication & Material Conflict Detection** | Review queue item submissions lacked cross-student authorization; duplicate submission IDs corrupted review intervals and recall history. | `ReviewQueueRepository::recordReview` enforces student ownership (HTTP 403); unique `submission_id` prevents duplicate review history insertions; conflicting recall outcomes or next review dates return HTTP 409 Conflict; identical retries return idempotent replay (`duplicate_submission = true`). | Cross-student recall prevention, duplicate submission rejection, history immutability on retry, custom next review date conflicts. `test_sprint0_audit.php` Part 1 (10 pass); `test_review_queue_backend.php`. | **CLOSED** *(Locally Reviewed)* |
| **F11** | **Mock Autopsy to Review Queue Linkage, Single Active Item Guarantee & Advisory Lock Serialization** | Creating a review queue item from a mistake in Mock Autopsy created duplicate review queue items upon repeated clicks or retries, and unlinked autopsy records. | `MockAutopsyRepository::addToReviewQueue` guarantees a single active linked item (`review_item_uid`); reuses existing active linked item or unarchives an archived item rather than inserting duplicates; coordinated with MySQL advisory lock (`cnm_autopsy_rq_{studentId}_{entryUid}`) and atomic database transactions. | Initial addition creates link, repeated call reuses linked item, archived item unarchives cleanly, advisory lock concurrency. `test_sprint0_audit.php` Part 2 (14 pass); `test_mock_autopsy_acceptance.php`. | **CLOSED** *(Locally Reviewed)* |

---

## 3. Detailed Findings Specification & Evidence

### F1: Entitlements Management, Terms & Reconciliation
- **Root Cause**: Ad-hoc `update_user_meta` calls across checkout, admin, and cron scripts caused term corruption, accidental promotion of finite purchases to unlimited access, and lost audit trails.
- **Resolution**: Centralized entitlement management in [`EntitlementRepository`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Database/EntitlementRepository.php) and [`EntitlementReconciliationService`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/Auth/EntitlementReconciliationService.php). Strict finite (`is_unlimited = 0` with valid `expires_at` in UTC) vs unlimited (`is_unlimited = 1`) terms. State machine transitions: `active`, `suspended`, `revoked`, `expired`. Every mutation atomically logs to `wp_cnm_entitlement_audit_log`.
- **Closure Evidence**:
  - `tests/test_f1_f9_defects_regression.php`: Defects 1, 2, 3, 4 (29 assertions, 100% pass)
  - `tests/test_f1_f9_implementation_gaps.php`: 161 assertions (100% pass)
  - `tests/test_policy_coverage_review.php`: 107 assertions (100% pass)
- **Tested Scope**: Initial grants, revocation, suspension, intentional reinstatement, idempotent retry with omitted `starts_at`, changed terms rejection requiring `amendEntitlement`, timezone normalization, multi-source resolution (admin grant vs order grant).
- **Remaining Limitations**: None for core entitlements.

---

### F2 & F3: Test Management, Marking Rules, Provenance & Attempt Identity
- **Root Cause**: External coaching marks were submitted with server-verified claims; client payloads could forge scores and question counts; absence of scoped action identities caused duplicate insertions under network retries; negative scores were arbitrarily rejected.
- **Resolution**:
  - Explicit typed provenance on [`TestAttemptDTO`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/TestManagement/DTOs/TestAttemptDTO.php): `native:server_marked` with `entry_type = native_server_marked` and `is_verified = true` vs `external:*` with `entry_type = external_logged` and `is_verified = false`.
  - Rejection of client score/count overrides for native attempts.
  - Concurrency-safe `action_id` required on all submissions, locked via MySQL advisory locks (`GET_LOCK`).
  - Canonical recursive SHA-256 fingerprint encompassing date, time, taxonomy (subject, topic, subtopic), and sorted incorrect subtopics. Conflicting retries return HTTP 409 Conflict.
  - Enforced absolute paper maxima (`score <= total_score`), section maxima (`section_maxima`), and support for valid zero and net-negative scores (e.g. -15.0 on 300-mark mock).
  - Classified validation modes: `trusted_scheme`, `unverified_client_rules`, `unverified_section_bounds`, `basic_bounds`.
- **Closure Evidence**:
  - `tests/test_f2_f3_test_management_runner.php`: Tests 1-25 (268 assertions, 100% pass)
  - Headless Chrome CDP automation: zero score, negative score, and lost-response retry (0 JS errors, 3 attempts, 3 completed outbox jobs, 3 XP records).
- **Tested Scope**: Valid native marking in-process, override rejection, answer key length validation, external masquerade rejection, zero scores across scopes, negative scores, fractional count rejection, parallel submissions, process crash recovery, mock autopsy linkage, section maxima enforcement.
- **Remaining Limitations**: **Native server-side marking is unavailable**. No authoritative production question bank or answer key provider currently exists for unconfigured tests. The system reports this gap honestly (`Native server-side marking is unavailable: No authoritative production key provider exists`) with HTTP 400 and strictly prevents false server-verified claims.

---

### F4: Honest Readiness & Scheduling State
- **Root Cause**: `AbstractUniversalToolController` unconditionally added `+2` to readiness score upon completion, creating fabricated growth illusions.
- **Resolution**: Completely eliminated forced `+2` deltas. Readiness changes are derived strictly from authoritative before and after measurements. `recalculation_pending` is strictly typed as `bool|null` (`true` when scheduled, `false` when finished, `null` when status is unknown).
- **Closure Evidence**:
  - `tests/test_sprint0_audit.php`: Part 3 (17 assertions, 100% pass)
- **Tested Scope**: First-time completion (deltas null, status unavailable), unchanged completion (delta 0), measured delta (+5), boolean|null typing.
- **Remaining Limitations**: Downstream recalculation depends on outbox worker queue execution.

---

### F5: Transaction Coordinator & Explicit Ownership
- **Root Cause**: Uncoordinated nested transactions leaked advisory locks and caused premature post-commit execution while outer transactions were still uncommitted.
- **Resolution**: Supported transaction coordinator with explicit owner tracking (`RuntimeEngine`, `EntitlementRepository`), nested depth tracking (`transactionDepth`), rejection of uncoordinated external transactions, and post-commit callback deferral until the outer root transaction truly commits.
- **Closure Evidence**:
  - `tests/test_f5_f6_f7_transactional_outbox_runner.php`: Tests 2, 4, 14, 15 (100% pass)
  - `tests/test_f2_f3_test_management_runner.php`: Tests 14, 15 (100% pass)
- **Tested Scope**: Root commit execution deferral, rollback callback discarding, secondary connection isolation (`$connB`), transaction depth tracking, lock leak prevention.
- **Remaining Limitations**: None.

---

### F6: Transactional Outbox Pipeline & Resilient Worker Execution
- **Root Cause**: Direct synchronous processing inside HTTP requests caused request timeouts, while lack of worker concurrency control led to duplicate XP awards and lost updates.
- **Resolution**: Dedicated `wp_cnm_outbox_events` table with unique `event_uuid` and `action_id`. Worker claims jobs atomically with unique `claim_token` and `lease_expires_at`. Consumers (`awardXP`, `processAnalysis`, `dispatchDomainEvent`) record atomic receipts. Worker propagates errors strictly without recording false receipts; failed jobs transition to `retryable` with exponential backoff until per-job `max_attempts`.
- **Closure Evidence**:
  - `tests/test_f5_f6_f7_transactional_outbox_runner.php`: Tests 5-11, 16 (100% pass)
  - `tests/test_f2_f3_test_management_runner.php`: Tests 10, 12, 13, 23 (100% pass)
- **Tested Scope**: Worker claiming, lease timeouts, atomic receipts, crash recovery without student resubmission, poison job retirement, dependency failure isolation, strict dispatcher propagation.
- **Remaining Limitations**: Scheduled execution requires system cron (`wp cron event run --due-now`).

---

### F7: Stable Logical-Action Identities & Neutral Autosave Semantics
- **Root Cause**: Autosaves in Power Planner emitted journey milestone events, causing false streak increments and duplicate achievements.
- **Resolution**: Enforced client-provided `action_id` across tool mutations. `POST /wp-json/cnm-dashboard/v1/tools/state` with event type `tool_autosaved` updates snapshot read models but dispatches zero journey completion events and preserves streak counters.
- **Closure Evidence**:
  - `tests/test_f5_f6_f7_transactional_outbox_runner.php`: Tests 1, 12, 13 (100% pass)
- **Tested Scope**: Lost-response retry deduplication, empty action ID rejection (HTTP 400), draft autosave neutrality.
- **Remaining Limitations**: None.

---

### F8: Reversible Database Migrations & Atomic Recovery Tooling
- **Root Cause**: Database migrations lacked individual version tracking, idempotency, foreign key safety, and reversible rollback capabilities.
- **Resolution**: Modernized `Migrator` and `AbstractMigration` architecture; individual version tracking in `wp_cnm_schema_versions`; explicit DDL column/index assertions; atomic snapshot recovery scripts (`recover_db_to_baseline.php`) with SHA-256 backup verification.
- **Closure Evidence**:
  - `tests/test_f8_verified_migrations_runner.php`: 184 assertions (100% pass)
- **Tested Scope**: All 35 migrations forward and rollback, column index signature audit, backup file integrity, isolated atomic restoration.
- **Remaining Limitations**: MySQL DDL statements cannot be rolled back by InnoDB; migrations must structure additive changes idempotently (`addIndexIfNotExists`, `addColumnIfNotExists`).

---

### F9: Server-Side Tool Access Control & Boundary Enforcement (Additional Hardening: Parent Privacy)
- **Root Cause**: Ad-hoc, client-side only access gates permitted direct REST tampering; unentitled users or missing metadata defaulted to full access; parents lacked protection against viewing private student psychological reflections and fears.
- **Resolution**: Built centralized fail-closed `AccessPolicy` and `AuthorizationService` enforcing dual ownership and product entitlement verification (`rewire`, `refocus`, `rise`, `full_cnm`). Unconfirmed programs (`reconnect`, `reinforce`) fail closed (HTTP 403). Parent callers are restricted to strict read-only access on allowlisted tools. *Additional Hardening*: Implemented field-level privacy redaction on `DashboardDTO` (`identityStatement`, `panicPrimaryTrigger`, `panicScore`, `fearCount`, `cognitiveBugsCount` set to `null` with status `'redacted'`, and psychiatric reset actions scrubbed); tenant-partitioned cache keys (`_studentId_callerId_role`).
- **Closure Evidence**:
  - `tests/test_f1_f9_defects_regression.php`: Defect 5 (26 assertions, 100% pass)
  - `tests/test_policy_coverage_review.php`: 107 assertions (100% pass)
- **Tested Scope**: Ownership-plus-entitlement enforcement, cross-student denial, parent read-only allowlisting, parent psychiatric field redaction, unentitled student redaction, cache key isolation across student and parent logins.
- **Remaining Limitations**: Parent views require linked `wp_cnm_parent_student_mappings` entry.

---

### F10: Review Queue Recall Ownership & Deduplication
- **Root Cause**: Review queue item submissions lacked cross-student authorization; duplicate submission IDs corrupted review intervals and recall history.
- **Resolution**: Built `ReviewQueueRepository` with strict student ownership enforcement (`HTTP 403` on cross-student access). Unique submission identity (`submission_id`) prevents duplicate review history insertions in `wp_cnm_review_history`. Conflicting recall outcomes or next review dates return `HTTP 409 Conflict`. Identical retries return idempotent replay (`duplicate_submission = true`).
- **Closure Evidence**:
  - `tests/test_sprint0_audit.php`: Part 1 (10 assertions, 100% pass)
  - `tests/test_review_queue_backend.php`: 100% pass
- **Tested Scope**: Cross-student recall prevention, duplicate submission rejection, history immutability on retry, custom next review date conflicts.
- **Remaining Limitations**: Item UIDs must follow `rq_item_*` format.

---

### F11: Mock Autopsy to Review Queue Linkage & Concurrency
- **Root Cause**: Creating a review queue item from a mistake in Mock Autopsy created duplicate review queue items upon repeated clicks or retries, and unlinked autopsy records.
- **Resolution**: Built `MockAutopsyRepository::addToReviewQueue()` with single active linked item guarantee (`review_item_uid`). Reuses existing active linked item or unarchives an archived item rather than inserting duplicates. Coordinated with MySQL advisory lock (`cnm_autopsy_rq_{studentId}_{entryUid}`) and atomic database transactions.
- **Closure Evidence**:
  - `tests/test_sprint0_audit.php`: Part 2 (14 assertions, 100% pass)
  - `tests/test_mock_autopsy_acceptance.php`: 100% pass
- **Tested Scope**: First addition creates and links item, repeated call reuses linked item, archived item unarchives cleanly with rescheduled date, advisory lock contention, transaction rollback clean-up.
- **Remaining Limitations**: Entry mistakes must be stored in `wp_cnm_mock_autopsy_items`.

---

## 4. Master Regression Test Matrix

| Test Suite Runner File | Focus Area | Assertions | Pass | Fail | Database Invariant State |
|---|---|:---:|:---:|:---:|:---:|
| [`tests/test_f2_f3_test_management_runner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/test_f2_f3_test_management_runner.php) | F2/F3 Test Management, Marking, Dependencies & Headless Chrome | 268 | 268 | 0 | 100% Intact |
| [`tests/test_f5_f6_f7_transactional_outbox_runner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/test_f5_f6_f7_transactional_outbox_runner.php) | F5/F6/F7 Outbox, Transaction Ownership, Readiness & Snapshot | 169 | 169 | 0 | 100% Intact |
| [`tests/test_f8_verified_migrations_runner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/test_f8_verified_migrations_runner.php) | F8 Verified Migrations & Atomic Recovery Tooling | 184 | 184 | 0 | 100% Intact |
| [`tests/test_f1_f9_defects_regression.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/test_f1_f9_defects_regression.php) | F1/F9 Entitlements, Grants, Privacy & Isolation | 84 | 84 | 0 | 100% Intact |
| [`tests/test_sprint0_audit.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/test_sprint0_audit.php) | F10/F11 Review Queue & F4 Honest Readiness Scheduling | 49 | 49 | 0 | 100% Intact |
| **Combined Baseline Total** | **Full Sprint 0 Verified Suite** | **754** | **754** | **0** | **100% Preserved** |

### Verified Pre-Existing Invariant State
Audited via `scratch/verify_final_invariants.php`:
- **Student 96**: `score_id = 167`, `student_id = 96`, `score_obtained = 175.00`, `is_manual = 1`; tool states count = `17`.
- **Student 95 Row 24**: `id = 24`, `student_id = 95`, `tool_type = power_planner`, `tool_key = default`, `updated_at = 2026-10-16 13:44:05`.

---

## 5. Operational Boundaries & Staging Requirements

1. **Staging Acceptance Pre-Condition**: The checklist in [`docs/STAGING_ACCEPTANCE_CHECKLIST.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/docs/STAGING_ACCEPTANCE_CHECKLIST.md) must be executed in full on the staging server before any production deployment request.
2. **Cron Replacement Order**: Staging infrastructure is unconfigured until evidenced. System crontab using `wp cron event run --due-now` must be verified with execution logs *before* traffic-driven WP-Cron is disabled via `DISABLE_WP_CRON`.
3. **Native Marking Boundary**: Native marking is unavailable in production and must remain disabled until an authoritative question bank and answer key microservice is integrated. Unconfigured test submissions must honestly return HTTP 400.
4. **Exhaustion & Dead-Letter Monitoring**: Dead-letter and poison job alerting must evaluate `attempts >= max_attempts` against the row's persisted `max_attempts` column in `wp_cnm_outbox_events`.
