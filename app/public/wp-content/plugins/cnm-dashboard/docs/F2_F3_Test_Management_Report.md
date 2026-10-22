# Sprint 0 Findings F2/F3: Test Management, Attempt Identity & Result Provenance Implementation Report

> [!IMPORTANT]
> **Status**: Findings F2 and F3 remain **OPEN** pending review.
> **Deployment Status**: Not deployed. Pre-existing student records (including Student 96 and Student 95 Row 24) remained 100% untouched throughout all tests and operations.

---

## Executive Summary

Sprint 0 findings **F2** and **F3** address the architectural, concurrency, validation, and domain integrity of test attempts, score recording, and result provenance within the CNM Student OS. This correction pass resolves the three scoped requirements:

1. **Scoped Strict Dispatcher Behavior & Legacy Preservation**:
   - In [`OutboxWorkerService::dispatchTestDomainEvent()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OutboxWorkerService.php#L1175-L1220), the dispatcher's previous error-propagation state is saved (`getThrowOnError()`) before setting `$dispatcher->setThrowOnError(true)`.
   - The prior setting is strictly restored in a `finally` block on **both success and failure**.
   - Added `getThrowOnError(): bool` and `isThrowOnError(): bool` to [`EventDispatcher`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Events/EventDispatcher.php).
   - Tested that subsequent legacy dispatches retain their original non-throwing behavior: listener exceptions are safely caught and logged without breaking legacy callers.

2. **Required Service Enforcement (`XPService`, `WeaknessService`) & Optional Extensions**:
   - [`OutboxWorkerService::awardTestXP()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OutboxWorkerService.php#L1100-L1135) throws a `RuntimeException` if required `XPService` is unavailable or unresolvable from the container.
   - [`OutboxWorkerService::processTestAnalysis()`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OutboxWorkerService.php#L1136-L1174) throws a `RuntimeException` if required `WeaknessService` is unavailable or unresolvable from the container.
   - Genuinely optional extensions ([`QuestionAnalysisInterface`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Contracts/QuestionAnalysisInterface.php)) remain strictly optional: their absence does not throw or block consumer completion.
   - Added `unbind(string $abstract)` and `instance(string $abstract, $instance)` to [`Container`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Container.php) for safe lifecycle control.
   - Verified that when a required service is missing: the consumer transaction rolls back, **no success receipt** is written to `consumer_receipts`, and the job remains uncompleted (`status = retryable`). Restoring the dependency allows the worker to successfully process the job and commit receipts.

3. **Production Form Cleansing & Corrected Browser Lost-Response Test**:
   - Removed all test-only global assignments (`window.getOrCreateActionId` and `window.resetActionId`) and wrapper checks from [`templates/test-management/add-test.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/add-test.php). The production form contains zero test-only hooks.
   - Corrected [`scratch/test_browser_form.js`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/test_browser_form.js): the first submission reaches the backend, commits to the database, and returns HTTP 201. Transport failure is simulated by raising `TypeError('Failed to fetch')` before application code receives the response.
   - The unchanged form's `.catch()` handler handles the transport error, displays the alert, and re-enables the submit button without clearing `action_id`.
   - Retrying through the unchanged form submits the identical `action_id`, which the server recognizes as an idempotent replay.
   - Verified in MySQL: exactly 1 attempt row for that `action_id`, 1 completed outbox job, 1 XP award, and **0 JavaScript errors**.

---

## Changed Files Summary

| File | Changes Made |
|---|---|
| [`app/Events/EventDispatcher.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Events/EventDispatcher.php) | Added `getThrowOnError(): bool` and `isThrowOnError(): bool`. Preserved default `$throwOnError = false` for legacy callers. Enabled exception propagation when configured by worker. |
| [`app/Container.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Container.php) | Added `unbind(string $abstract): void` and `instance(string $abstract, $instance): void` to support dynamic dependency resolution and testing. |
| [`app/Services/OutboxWorkerService.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OutboxWorkerService.php) | In `awardTestXP()`: throws `RuntimeException` if `XPService` is missing from container. In `processTestAnalysis()`: throws `RuntimeException` if `WeaknessService` is missing; keeps `QuestionAnalysisInterface` optional. In `dispatchTestDomainEvent()`: captures prior `throwOnError` state and restores it in `finally` on both success and failure. |
| [`templates/test-management/add-test.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/add-test.php) | Removed test-only `window.getOrCreateActionId` and `window.resetActionId` global assignments. Restored clean direct call to `resetActionId()` in `.then()`. Kept valid negative/zero score inputs and retry-stable `action_id` retention. |
| [`scratch/test_browser_form.js`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/scratch/test_browser_form.js) | Corrected lost-response test: permits initial request to commit on server, then simulates transport failure `TypeError('Failed to fetch')` before application code receives response. Tests unchanged form submission and verifies identical `action_id`, 0 JS errors, 1 attempt, 1 outbox job, and 1 XP award. |
| [`tests/test_f2_f3_test_management_runner.php`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/tests/test_f2_f3_test_management_runner.php) | Expanded to 268 assertions across 25 test suites. Added Test 22d (legacy dispatch preservation after worker dispatch), Test 23 (required dependencies `XPService`, `WeaknessService`, and optional extension `QuestionAnalysisInterface`), and updated Test 25 (real browser verification with identical `action_id` assertion). |

---

## Actual Test Execution Output

```
======================================================
Starting F2/F3 Test Management Verification Suite
======================================================
  [PASS] Pre-condition: Student 95 row 24 invariant exists
  [PASS] Pre-condition: Student 96 score row 167 exists
  [PASS] Pre-condition: Student 96 has exactly 17 tool states

[Test 1: Native Marking Gap Reporting & Description]
  [PASS] Native marking gap reported: Native server-side marking is unavailable: No authoritative production key provider exists for test ID 394. Authoritative answer keys and question definitions are not configured; cannot produce false server-verified claims.
  [PASS] submitNativeAttempt throws InvalidArgumentException when answer key missing
  [PASS] REST submission for unconfigured native test returns HTTP 400
  [PASS] REST error message conveys native marking gap

[Test 2: Authoritative Native Marking & Rejection of Overrides]
  [PASS] Valid native submission via REST returns HTTP 201
  [PASS] Authoritative correct count is 3
  [PASS] Authoritative incorrect count is 1
  [PASS] Authoritative unattempted count is 1
  [PASS] Authoritative score obtained is exactly 11.0
  [PASS] Authoritative percentage is 55.0%
  [PASS] Entry type is native_server_marked
  [PASS] Attempt is verified (is_verified=true)
  [PASS] Provenance is native:server_marked
  [PASS] is_manual is false for native server-marked attempt
  [PASS] REST submission with client score override returns HTTP 400
  [PASS] Error message identifies score override rejection
  [PASS] REST submission with client correct count override returns HTTP 400
  [PASS] Error message identifies count override rejection

[Test 3: Native Key Length & Marking Rules Validation]
  [PASS] Answer key length mismatch returns HTTP 400
  [PASS] Error specifies answer key length mismatch
  [PASS] Negative correct_marks rule returns HTTP 400
  [PASS] Error specifies correct_marks must be positive
  [PASS] Total score inconsistency returns HTTP 400
  [PASS] Error specifies score inconsistency

[Test 4: External Provenance & Masquerade Rejection]
  [PASS] Normal external attempt submission returns HTTP 201
  [PASS] Logged test has entryType 'external_logged'
  [PASS] Logged test has isVerified false
  [PASS] Logged test provenance retains external prefix: external:Custom
  [PASS] Logged test is marked isManual=true
  [PASS] submitAttempt rejects external result claiming is_verified=true with HTTP 400
  [PASS] Error message identifies verification masquerade rejection
  [PASS] submitAttempt rejects external result claiming native_server_marked entry_type with HTTP 400
  [PASS] submitManualAttempt rejects client claiming is_verified=true with HTTP 400
  [PASS] Error message identifies manual masquerade rejection

[Test 5: Valid Zero Scores Across All Scopes]
  [PASS] External test with 0.0 score accepted with HTTP 201
  [PASS] Score obtained is exactly 0.0
  [PASS] Percentage is 0.0%
  [PASS] Manual full syllabus with 0.0 marks accepted with HTTP 201
  [PASS] Manual full syllabus net score is 0.0
  [PASS] Percentage is 0.0%
  [PASS] Manual subject test with 0.0 score accepted with HTTP 201
  [PASS] Manual subject test score is 0.0

[Test 6: Valid Negative Scores & Configured Marking]
  [PASS] External test with -2.0 score accepted with HTTP 201
  [PASS] Score obtained is -2.0
  [PASS] Percentage is -10.0% (-2/20 * 100)
  [PASS] Manual mock with negative subject mark accepted with HTTP 201
  [PASS] Negative physics mark (-5.0) preserved
  [PASS] Net score obtained is 10.0 (-5 + 15 + 0)
  [PASS] Net negative full syllabus mock accepted with HTTP 201
  [PASS] Net negative score is -15.0
  [PASS] Percentage is -5.0%
  [PASS] Manual subject test with -8.0 score accepted with HTTP 201
  [PASS] Manual subject test score is -8.0

[Test 7: Fractional Counts & Strict Validation]
  [PASS] Fractional float count (2.5) rejected with HTTP 400
  [PASS] Error identifies fractional count rejection
  [PASS] Fractional string count ('3.5') rejected with HTTP 400
  [PASS] Non-numeric score rejected with HTTP 400
  [PASS] Negative question count rejected with HTTP 400
  [PASS] Count sum mismatch rejected with HTTP 400
  [PASS] Score exceeding paper total rejected with HTTP 400
  [PASS] Score exceeding scheme maximum achievable marks rejected with HTTP 400
  [PASS] Full syllabus subject sum mismatch rejected with HTTP 400

[Test 8: Concurrency-Safe Attempt Identity & Conflicting Retries]
  [PASS] Missing action_id rejected with HTTP 400
  [PASS] Error specifies action_id required
  [PASS] Initial valid submission returns HTTP 201
  [PASS] Different student on same action_id returns HTTP 409 Conflict
  [PASS] Conflict error details student mismatch
  [PASS] Different test_id on same action_id returns HTTP 409 Conflict
  [PASS] Conflict error details test mismatch
  [PASS] Changed payload on same action_id returns HTTP 409 Conflict
  [PASS] Conflict error details payload mismatch
  [PASS] Identical retry returns HTTP 201
  [PASS] Identical retry returns identical score_id
  [PASS] Exactly 1 attempt row in database after retry (no duplicate rows)
  [PASS] Exactly 1 outbox event in database after retry (no duplicate outbox)
  [PASS] Exactly 1 XP transaction recorded after retry (no duplicate XP)

[Test 9: Parallel Submissions Concurrency]
  [PASS] Both parallel worker output files were generated
  [PASS] Both parallel submissions succeeded cleanly
  [PASS] Both workers returned identical score_id
  [PASS] Exactly 1 attempt row in database after parallel execution
  [PASS] Exactly 1 outbox event in database after parallel execution
  [PASS] Exactly 1 XP transaction awarded after parallel execution

[Test 10: Atomic Attempt Acceptance & Failure Recovery]
  [PASS] Injected crash before commit returns error status
  [PASS] Zero test score rows in database after rolled back insert
  [PASS] Zero outbox event rows in database after rolled back insert
  [PASS] Injected downstream crash returns error status
  [PASS] Outbox event persisted atomically before downstream crash
  [PASS] Outbox status is 'pending' due to incomplete downstream work
  [PASS] Test score row persisted atomically
  [PASS] Exactly 1 XP transaction recorded before crash
  [PASS] Retry recovery succeeds with HTTP 201
  [PASS] Retry returns original score_id
  [PASS] Outbox status recovered to 'completed'
  [PASS] Consumer receipts include awardXP
  [PASS] Consumer receipts include analysis
  [PASS] Consumer receipts include dispatchDomainEvent
  [PASS] Test score count remains strictly 1 (no duplicate attempt)
  [PASS] XP transaction count remains strictly 1 (no duplicate XP)

[Test 11: Downstream Compatibility & Attribution]
  [PASS] Linked positive attempt submitted successfully
  [PASS] Linked zero attempt submitted successfully
  [PASS] Linked negative attempt submitted successfully
  [PASS] Attempt has subject_id = 2 (Physics)
  [PASS] Attempt has sub_topic_id = 1
  [PASS] Attempt has test_name_custom populated
  [PASS] REST getSummary returns HTTP 200
  [PASS] Total tests count is 3
  [PASS] Physics subject breakdown has 3 tests
  [PASS] Physics avg percentage accurately reflects positive, zero, and negative scores (26.666666666667%)
  [PASS] Physics subject present in summary breakdown
  [PASS] WeaknessRepository::getSubTopicAttempts returns all 3 linked attempts
  [PASS] Positive percentage (100.0%) in subtopic attempts
  [PASS] Zero percentage (0.0%) in subtopic attempts
  [PASS] Negative percentage (-20.0%) in subtopic attempts

[Test 12: Cross-Student Access & Entitlements]
  [PASS] Cross-student getHistory returns HTTP 403
  [PASS] Cross-student getAttemptDetailRest returns HTTP 403
  [PASS] Cross-student submitAttempt returns HTTP 403
  [PASS] Unentitled student getSummary returns HTTP 403
  [PASS] Unentitled student submitAttempt returns HTTP 403
  [PASS] Mapped parent can read student attempt (HTTP 200)
  [PASS] Mapped parent cannot submit test for student (HTTP 403)

[Test 13: Mock Autopsy Linkage]
  [PASS] Mock Autopsy getStudentTests returns exactly 3 attempts
  [PASS] Positive score attempt in autopsy test list
  [PASS] Zero score attempt in autopsy test list
  [PASS] Negative score attempt in autopsy test list
  [PASS] Autopsy getTestScore accurately reflects zero score (0.0)
  [PASS] Autopsy getTestScore accurately reflects negative score (-4.0)
  [PASS] Autopsy successfully created for zero-score test attempt
  [PASS] Autopsy successfully created for negative-score test attempt
  [PASS] Cross-student autopsy creation throws HTTP 403 Exception
  [PASS] MockAutopsyRepository prevents cross-student autopsy creation

[Test 14: Process Termination Without Resubmission]
  [PASS] Initial request simulated crash during downstream
  [PASS] Outbox event persisted before termination
  [PASS] Outbox event unfinished after termination
  [PASS] Attempt persisted atomically before process termination
  [PASS] Scheduled worker successfully recovered unfinished job without resubmission
  [PASS] Outbox status recovered to completed by scheduled worker
  [PASS] Receipts contain awardXP
  [PASS] Receipts contain analysis
  [PASS] Receipts contain dispatchDomainEvent
  [PASS] Exactly 1 attempt row exists
  [PASS] Exactly 1 XP transaction recorded
  [PASS] Worker re-run does not duplicate XP

[Test 15: Worker-Versus-Request Races & Stale Claim Prevention]
  [PASS] processJob rejects worker with forged claim token
  [PASS] Stale worker processing was rejected
  [PASS] recordConsumerReceipt returns false for invalid claim token
  [PASS] markJobCompleted returns false for invalid claim token
  [PASS] Job remains claimed by Worker A
  [PASS] Job claim token remains intact
  [PASS] No unauthorized consumer receipts written

[Test 16: Advisory Lock Acquisition Failure]
  [PASS] Connection A successfully acquired lock
  [PASS] Lock contention returns HTTP 400 error status
  [PASS] Error explains lock acquisition failure
  [PASS] Connection A released advisory lock
  [PASS] Zero attempt rows inserted after failed lock acquisition
  [PASS] Zero outbox event rows inserted after failed lock acquisition

[Test 17: Coordinated Outer Transaction Support]
  [PASS] Attempt accepted inside outer transaction
  [PASS] Attempt score rolled back by outer transaction rollback
  [PASS] Outbox event rolled back by outer transaction rollback
  [PASS] Second attempt accepted inside outer transaction
  [PASS] Attempt score durably committed with outer transaction commit
  [PASS] Outbox event durably committed with outer transaction commit

[Test 18: Forged Marking Rules & Absolute Maximum Enforcement]
  [PASS] Forged marking rules override rejected with HTTP 400
  [PASS] Error explains forged rules rejection
  [PASS] Score exceeding paper total rejected with HTTP 400
  [PASS] Error explains absolute maximum enforcement
  [PASS] Score not matching scheme calculation rejected with HTTP 400
  [PASS] Error explains scheme calculation mismatch
  [PASS] [Controller REST Request] Valid authoritative scheme score accepted with HTTP 201
  [PASS] Authoritative scheme sets validation_mode = 'trusted_scheme'
  [PASS] [Controller REST Request] Client-reported marking rules accepted with HTTP 201
  [PASS] Client-reported rules produce validation_mode = 'unverified_client_rules'
  [PASS] Client-reported rules are NEVER labeled trusted_scheme
  [PASS] [Controller REST Request] Section bounds manual attempt accepted with HTTP 201
  [PASS] Client section bounds produce validation_mode = 'unverified_section_bounds'
  [PASS] Client section bounds are NEVER labeled trusted_scheme
  [PASS] [Controller REST Request] Basic bounds attempt accepted with HTTP 201
  [PASS] Basic bounds attempt produces validation_mode = 'basic_bounds'
  [PASS] Basic bounds attempt is NEVER labeled trusted_scheme

[Test 19: Fingerprint Verification On Changed Omitted Fields]
  [PASS] Initial manual attempt accepted with HTTP 201
  [PASS] Changed attempt_date on same action_id returns HTTP 409 Conflict
  [PASS] Conflict details identifies payload_mismatch
  [PASS] Changed time_taken_seconds returns HTTP 409 Conflict
  [PASS] Changed incorrect_sub_topics returns HTTP 409 Conflict
  [PASS] Identical replay returns HTTP 201
  [PASS] Identical replay returns exact original score_id

[Test 20: Section Maxima Enforcement & Configured Bounds]
  [PASS] Physics marks exceeding section maximum rejected with HTTP 400
  [PASS] Error details physics section maximum violation
  [PASS] Chemistry marks exceeding scalar section_max rejected with HTTP 400
  [PASS] Error details chemistry section maximum violation
  [PASS] Valid marks within section maxima accepted with HTTP 201
  [PASS] Total score obtained is exactly 250.0 (95+85+70)

[Test 21: Real Frontend Template Form Verification]
  [PASS] Real frontend template add-test.php exists
  [PASS] offline_physics_marks does not contain min='0'
  [PASS] offline_chemistry_marks does not contain min='0'
  [PASS] offline_math_bio_marks does not contain min='0'
  [PASS] offline_score_obtained does not contain min='0'
  [PASS] Template contains getOrCreateActionId function
  [PASS] Template contains resetActionId function
  [PASS] Template passes action_id in POST payload
  [PASS] Real form zero-score submission accepted with HTTP 201
  [PASS] Score is exactly 0.0
  [PASS] Real form negative-score submission accepted with HTTP 201
  [PASS] Score is exactly -5.0
  [PASS] [Controller REST Request] Retried real form submission returns HTTP 201 idempotent replay
  [PASS] Retried submission returns same score_id

[Test 22: EventDispatcherInterface Resolution & Consumer Failure Propagation]
  [PASS] EventDispatcher initial throwOnError is false (legacy safe)
  [PASS] [Controller REST Request] Attempt submitted successfully
  [PASS] TestAttemptSubmitted listener received dispatched event
  [PASS] Event studentId matches (2478)
  [PASS] Event payload contains score_id
  [PASS] Event score_id matches (800)
  [PASS] Event payload preserves external provenance (external:Coaching Test)
  [PASS] Event payload preserves entry_type (external_logged)
  [PASS] Dispatcher throwOnError restored to false in finally after successful dispatch
  [PASS] Failed consumer dispatchDomainEvent received NO success receipt in DB
  [PASS] Job status is NOT marked completed after consumer failure
  [PASS] Dispatcher throwOnError restored to false in finally after failed dispatch
  [PASS] Retried job durably recorded dispatchDomainEvent success receipt
  [PASS] Recovered listener received event on retry
  [PASS] Dispatcher throwOnError remains false after recovered dispatch
  [PASS] Legacy listener executed on legacy dispatch
  [PASS] Later legacy dispatch with failing listener did not throw (swallowed and logged as expected)
  [PASS] Dispatcher throwOnError strictly preserved as false for legacy callers

[Test 23: Required Dependencies (XPService, WeaknessService) & Optional Extensions]
  [PASS] awardTestXP throws RuntimeException when required XPService is unavailable
  [PASS] [Controller REST Request] Attempt accepted even when downstream worker fails
  [PASS] Missing XPService: awardXP consumer received NO success receipt in DB
  [PASS] Missing XPService: job remains uncompleted (status=retryable)
  [PASS] Restored XPService: awardXP consumer durably recorded success receipt
  [PASS] Restored XPService: job successfully completed
  [PASS] processTestAnalysis throws RuntimeException when required WeaknessService is unavailable
  [PASS] Missing WeaknessService: analysis consumer received NO success receipt in DB
  [PASS] Missing WeaknessService: job remains uncompleted (status=retryable)
  [PASS] Restored WeaknessService: analysis consumer durably recorded success receipt
  [PASS] processTestAnalysis succeeds when optional QuestionAnalysisInterface is absent

[Test 24: Coordinated Outer Transaction Isolation & Post-Commit Worker Deferral]
  [PASS] RuntimeEngine root transaction active (depth = 1)
  [PASS] [Controller REST Request] Attempt accepted inside Runtime-owned outer transaction
  [PASS] Connection B sees 0 test scores before commit (uncommitted data isolated)
  [PASS] Connection B sees 0 outbox events before commit (uncommitted data isolated)
  [PASS] RuntimeEngine transaction depth returned to 0 after rollback
  [PASS] Rollback leaves 0 test score rows in database
  [PASS] Rollback leaves 0 outbox event rows in database
  [PASS] Rollback leaves 0 XP transactions in database
  [PASS] [Controller REST Request] Attempt accepted inside Runtime-owned outer transaction
  [PASS] Connection B sees 0 test scores before root commit
  [PASS] RuntimeEngine transaction depth returned to 0 after commit
  [PASS] Attempt score durably committed to database
  [PASS] Outbox event durably committed
  [PASS] Post-commit deferred worker ran and marked job completed
  [PASS] XP transaction durably awarded strictly post-commit
  [PASS] [Controller REST Request] Attempt accepted inside EntitlementRepository-owned outer transaction
  [PASS] Entitlement rollback discarded uncommitted attempt (only committed one from 23b remains)
  [PASS] Entitlement rollback left 0 outbox rows for rolled back action

[Test 25: Real Browser Form Verification in Headless Chrome]
  [PASS] Browser automation completed full execution cycle
  [PASS] Zero-score submission succeeded in real browser
  [PASS] Negative-score submission succeeded in real browser
  [PASS] Lost-response retry succeeded in real browser
  [PASS] Lost-response retry submitted identical action_id through unchanged form
  [PASS] Zero JavaScript errors encountered during browser tests
  [PASS] Database contains exactly 3 scores (zero, negative, retry - no retry duplicate)
  [PASS] Database contains exactly 3 outbox events
  [PASS] All browser outbox events completed by worker
  [PASS] Database contains exactly 3 XP transactions

[Test Invariant Verification]
  [PASS] Invariant: Student 95 row 24 remained 100% untouched
  [PASS] Invariant: Student 96 score row 167 remained 100% untouched
  [PASS] Invariant: Student 96 tool states count remained exactly 17

[Cleaning up isolated test fixtures...]
Cleaned up 30 users, 35 test scores, 24 test records, and 2 autopsies.

------------------------------------------------------
RESULTS: Passed: 268 | Failed: 0
------------------------------------------------------
```

---

## Full Regression Matrix Across Accepted Sprint 0 Fixes

| Test Runner | Verified Area | Pass Count | Fail Count | Invariant Status |
|---|---|:---:|:---:|:---:|
| `test_f2_f3_test_management_runner.php` | F2/F3 Test Management, Marking, Dependencies & Headless Browser | **268** | 0 | Preserved |
| `test_f5_f6_f7_transactional_outbox_runner.php` | F5/F6/F7 Outbox, Transaction Ownership, Readiness & Snapshot | **169** | 0 | Preserved |
| `test_f8_verified_migrations_runner.php` | F8 Verified Migrations & Atomic Recovery | **184** | 0 | Preserved |
| `test_f1_f9_defects_regression.php` | F1/F9 Entitlements, Grants, Privacy & Isolation | **84** | 0 | Preserved |
| `test_sprint0_audit.php` | F10/F11 Review Queue & F4 Honest Readiness Scheduling | **49** | 0 | Preserved |
| **Combined Total** | **Full Sprint 0 Verified Suite** | **754** | **0** | **100% Untouched** |
