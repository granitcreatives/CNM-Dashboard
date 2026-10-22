# Sprint 0 Staging Acceptance Checklist & Operational Configuration Guide

> [!IMPORTANT]
> **Operational Lifecycle & Status Governance Notice**:
> - **Locally Reviewed Closure**: All 11 findings (F1 through F11) have been architecturally designed, resolved, and reviewed in the local development environment.
> - **Supplied Test Execution Evidence**: Automated verification suites comprising **754 passing assertions (0 failed)** across 5 runners, plus real headless Chrome CDP browser automation (zero, negative, and lost-response retries with 0 JS errors), have been executed locally with 100% test integrity and zero invariant mutations.
> - **Staging Acceptance**: **NOT YET EXECUTED**. This checklist governs the formal validation protocol to be performed on the target staging environment prior to release consideration.
> - **Production Deployment**: **NOT APPROVED**. Production rollout is strictly blocked until staging acceptance criteria are completely satisfied and signed off.
> - **Native Marking Status**: **CONTROLLED HARNESS TESTS ONLY**. Native server-side marking is unconfigured in production because no authoritative production question bank or answer key provider exists. In-memory marking schemes function solely as test fixtures for algorithmic validation within the registering PHP process. Unconfigured tests must honestly fail closed (`HTTP 400`).
> - **Target Plugin Schema Version**: `7.5.0` (managed via `wp_options._cnm_db_version` and `TableInstaller::VERSION`).

---

## Part 1: Staging Acceptance Test Protocol

Every test check below is derived from current source code, specifying an isolated fixture, exact PHP/REST request payload, expected results across HTTP and database layers, evidence to retain for audit, and complete fixture-only cleanup.

Where checks share a fixture across a sequence, the fixture is retained until dependent checks complete, followed by complete cleanup.

---

### 1. Entitlements Subsystem & Tool Access Boundaries (Findings F1 & F9)

#### Check 1.1: Finite Grant Creation with Explicit UTC Expiry [Finding F1 - Defect 3]
- **Fixture [Shared with Check 1.2]**: Create staging test student `user_stag_ent_11@example.com` (`role: student`). Record `$studentId`.
- **Exact Action**:
  ```php
  $repo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
  $record = $repo->grantEntitlement($studentId, 'refocus', [
      'source'       => 'order_checkout',
      'reference_id' => '1001',
      'starts_at'    => '2026-10-21 00:00:00',
      'expires_at'   => '2026-11-21 00:00:00',
      'is_unlimited' => false,
      'actor_id'     => get_current_user_id(),
      'reason'       => 'Staging acceptance finite grant test'
  ]);
  $entId = (int) $record['id'];
  ```
- **Expected Result**: Returns array representing persisted row with positive `id`. In table `wp_cnm_entitlements`, record has `status = 'active'`, `is_unlimited = 0`, `expires_at = '2026-11-21 00:00:00'`, `product_code = 'refocus'`. In table `wp_cnm_entitlement_audit_log`, a row is inserted with `action = 'grant'`, `actor_id = <current_user>`, and new state JSON. Access check `$repo->hasAccess($studentId, 'refocus')` evaluates to `true`.
- **Evidence to Retain**:
  ```sql
  SELECT id, student_id, product_code, status, is_unlimited, starts_at, expires_at, source, reference_id FROM wp_cnm_entitlements WHERE id = %d;
  SELECT id, entitlement_id, student_id, product_code, action, actor_id, reason FROM wp_cnm_entitlement_audit_log WHERE entitlement_id = %d;
  ```
- **Fixture Retention**: Retain `$studentId` and `$entId` for Check 1.2.

#### Check 1.2: Idempotent Grant Replay [Finding F1 - Defect 1]
- **Fixture [Dependent on Check 1.1]**: Use existing active entitlement from Check 1.1 (`$studentId`, `$entId`).
- **Exact Action**:
  ```php
  $repo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
  $replayRecord = $repo->grantEntitlement($studentId, 'refocus', [
      'source'       => 'order_checkout',
      'reference_id' => '1001',
      'is_unlimited' => false,
      'expires_at'   => '2026-11-21 00:00:00',
      'actor_id'     => get_current_user_id(),
  ]);
  ```
- **Expected Result**: Returns existing record array with identical `id` (`$replayRecord['id'] === $entId`). Zero new rows inserted in `wp_cnm_entitlements`. Original `expires_at` is NOT mutated or extended.
- **Evidence to Retain**:
  ```sql
  SELECT COUNT(*) FROM wp_cnm_entitlements WHERE student_id = %d AND product_code = 'refocus' AND source = 'order_checkout' AND reference_id = '1001'; -- Must equal 1
  ```
- **Fixture Cleanup [Checks 1.1 & 1.2]**:
  ```sql
  DELETE FROM wp_cnm_entitlement_audit_log WHERE student_id = %d;
  DELETE FROM wp_cnm_entitlements WHERE student_id = %d;
  ```
  Delete staging test user `user_stag_ent_11` via `wp_delete_user($studentId)`.

#### Check 1.3: Suspension & Revocation Lifecycle [Finding F1 - Defect 2]
- **Fixture [Shared with Check 1.4]**: Create staging test student `user_stag_ent_13@example.com`. Issue active `'rise'` grant via `grantEntitlement()`. Record `$studentId` and `$entId`.
- **Exact Action**:
  ```php
  $repo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
  // 1. Suspend
  $suspended = $repo->suspendEntitlement($studentId, 'rise', get_current_user_id(), 'Payment inquiry pending');
  $accessAfterSuspend = $repo->hasAccess($studentId, 'rise');

  // 2. Revoke
  $revoked = $repo->revokeEntitlement($studentId, 'rise', get_current_user_id(), 'Chargeback refund', [
      'source' => 'order_checkout',
      'reference_id' => '1002'
  ]);
  $accessAfterRevoke = $repo->hasAccess($studentId, 'rise');
  ```
- **Expected Result**:
  - `$suspended` is `true`. `wp_cnm_entitlements.status = 'suspended'`. `$accessAfterSuspend` is `false`. Audit log records action `'suspend'`.
  - `$revoked` is `true`. `wp_cnm_entitlements.status = 'revoked'`, `revoked_by = <actor_id>`, `revoked_at` populated. `$accessAfterRevoke` is `false`. Audit log records action `'revoke'`.
- **Evidence to Retain**: Output of audit query showing transition history:
  ```sql
  SELECT id, action, actor_id, reason, created_at FROM wp_cnm_entitlement_audit_log WHERE entitlement_id = %d ORDER BY id ASC;
  ```
- **Fixture Retention**: Retain `$studentId` and `$entId` for Check 1.4 reinstatement test.

#### Check 1.4: Intentional Reinstatement [Finding F1 - Defect 1]
- **Fixture [Dependent on Check 1.3]**: Use revoked entitlement from Check 1.3 (`$studentId`, `$entId`).
- **Exact Action**:
  ```php
  $repo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
  $reinstated = $repo->reinstateEntitlement($studentId, 'rise', get_current_user_id(), 'Issue resolved by support', [
      'source' => 'order_checkout',
      'reference_id' => '1002'
  ]);
  $accessAfterReinstate = $repo->hasAccess($studentId, 'rise');
  ```
- **Expected Result**: Returns array representing updated row. In `wp_cnm_entitlements`, `status` is `'active'`, `revoked_by` is `null`, `revoked_at` is `null`. `$accessAfterReinstate` evaluates to `true`. In `wp_cnm_entitlement_audit_log`, a row is recorded with `action = 'reinstate'`.
- **Evidence to Retain**:
  ```sql
  SELECT id, status, revoked_by, revoked_at, updated_at FROM wp_cnm_entitlements WHERE id = %d;
  SELECT id, action, actor_id, reason FROM wp_cnm_entitlement_audit_log WHERE entitlement_id = %d AND action = 'reinstate';
  ```
- **Fixture Cleanup [Checks 1.3 & 1.4]**:
  ```sql
  DELETE FROM wp_cnm_entitlement_audit_log WHERE student_id = %d;
  DELETE FROM wp_cnm_entitlements WHERE student_id = %d;
  ```
  Delete user `user_stag_ent_13` via `wp_delete_user($studentId)`.

#### Check 1.5: Multi-Source Access Conflict Resolution [Finding F1 - Defect 2]
- **Fixture**: Create student `user_stag_ent_15@example.com`. Issue two grants for product `'refocus'`:
  1. Source: `'order_checkout'`, Reference ID: `'2001'`, `is_unlimited = false`, `expires_at = '2026-11-01 00:00:00'`.
  2. Source: `'admin_grant'`, Reference ID: `'2002'`, `is_unlimited = false`, `expires_at = '2026-12-01 00:00:00'`.
- **Exact Action**:
  ```php
  $repo = cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class);
  // Revoke only the WooCommerce order grant
  $repo->revokeEntitlement($studentId, 'refocus', get_current_user_id(), 'Order refund', [
      'source' => 'order_checkout',
      'reference_id' => '2001'
  ]);
  $hasAccess = $repo->hasAccess($studentId, 'refocus');
  ```
- **Expected Result**: Order grant has `status = 'revoked'`. Admin grant retains `status = 'active'`. Overall `$hasAccess` evaluates to `true` because the student possesses another active grant for `'refocus'`.
- **Evidence to Retain**:
  ```sql
  SELECT id, source, reference_id, status FROM wp_cnm_entitlements WHERE student_id = %d AND product_code = 'refocus';
  ```
- **Fixture Cleanup**:
  ```sql
  DELETE FROM wp_cnm_entitlement_audit_log WHERE student_id = %d;
  DELETE FROM wp_cnm_entitlements WHERE student_id = %d;
  ```
  Delete user `user_stag_ent_15` via `wp_delete_user($studentId)`.

#### Check 1.6: Admin User-Edit Profile Save Preservation [Finding F1 - Defect 4]
- **Fixture**: Create student `user_stag_ent_16@example.com` with finite entitlement (`is_unlimited = 0`, expiry in 30 days).
- **Exact Action**: Navigate to `wp-admin/user-edit.php?user_id={$studentId}` as an administrator. Change the user's display name and click "Update User" (`POST /wp-admin/user-edit.php`).
- **Expected Result**: Profile updates. In `wp_cnm_entitlements`, record retains exact `is_unlimited = 0` and original `expires_at`. User meta `_cnm_entitlements` preserves finite purchase metadata without converting it to unlimited access.
- **Evidence to Retain**: Pre-save vs post-save query comparison:
  ```sql
  SELECT id, product_code, status, is_unlimited, expires_at FROM wp_cnm_entitlements WHERE student_id = %d;
  ```
- **Fixture Cleanup**:
  ```sql
  DELETE FROM wp_cnm_entitlement_audit_log WHERE student_id = %d;
  DELETE FROM wp_cnm_entitlements WHERE student_id = %d;
  ```
  Delete user `user_stag_ent_16` via `wp_delete_user($studentId)`.

#### Check 1.7: Explicit Ownership-Plus-Product-Entitlement Access Enforcement [Finding F9]
- **Fixture**: Create Student A `user_stag_own_ent_a@example.com`, Student B `user_stag_own_ent_b@example.com`, and Parent P `user_stag_own_ent_p@example.com`.
  - Issue active `'refocus'` grant to Student A only.
  - Issue active `'rise'` grant to Student B only.
  - Map Parent P to Student A via `wp_cnm_parent_student_mappings`.
- **Exact Actions**:
  1. **Authorized Student Access (Both Ownership AND Product Entitlement present)**:
     Student A requests own Refocus tool state:
     `GET /wp-json/cnm-dashboard/v1/tools/state?tool_type=power_planner`
     Headers: `X-WP-Nonce: <student_a_nonce>`
     *(Evaluation: Student A owns the account AND possesses active 'refocus' entitlement)*
  2. **Unentitled Student Access (Ownership present, Product Entitlement absent)**:
     Student A requests RISE tool state:
     `GET /wp-json/cnm-dashboard/v1/tools/state?tool_type=rise_card`
     Headers: `X-WP-Nonce: <student_a_nonce>`
     *(Evaluation: Student A owns the account but lacks 'rise' entitlement)*
  3. **Cross-Student Access Violation (Entitlement present, Ownership absent)**:
     Student B requests Student A's tool state:
     `GET /wp-json/cnm-dashboard/v1/tools/state?tool_type=power_planner&student_id={$studentA_id}`
     Headers: `X-WP-Nonce: <student_b_nonce>`
     *(Evaluation: Student B is not Student A, not admin, not parent)*
  4. **Parent Write Mutation Rejection (Read-Only Role Constraint)**:
     Parent P attempts to update Student A's tool state:
     `POST /wp-json/cnm-dashboard/v1/tools/state`
     Headers: `X-WP-Nonce: <parent_p_nonce>`
     Body: `{"tool_type": "power_planner", "student_id": {$studentA_id}, "action_id": "act_parent_write_01"}`
     *(Evaluation: Parent write mutations to student learning records are strictly forbidden)*
- **Expected Results**:
  - Action 1 returns `HTTP 200 OK` with persisted tool state JSON.
  - Action 2 returns `HTTP 403 Forbidden` (`{"error": "Permission denied."}`).
  - Action 3 returns `HTTP 403 Forbidden` (`{"error": "Permission denied."}`).
  - Action 4 returns `HTTP 403 Forbidden` (`{"error": "Permission denied."}`).
- **Evidence to Retain**: HTTP status codes and response bodies demonstrating fail-closed enforcement across all 4 boundaries.
- **Fixture Cleanup**:
  ```sql
  DELETE FROM wp_cnm_entitlement_audit_log WHERE student_id IN (%d, %d);
  DELETE FROM wp_cnm_entitlements WHERE student_id IN (%d, %d);
  DELETE FROM wp_cnm_parent_student_mappings WHERE parent_id = %d AND student_id = %d;
  ```
  Delete users Student A, Student B, and Parent P via `wp_delete_user()`.

---

### 2. Score Submission & Result Provenance (Findings F2 & F3)

#### Check 2.1: Native Marking Gap Reporting (Controlled Harness Notice) [Finding F2]
- **Controlled Harness Notice**: In production, native server-marking is unconfigured because no authoritative question bank or key provider exists. Staging must verify fail-closed gap reporting.
- **Fixture**: Staging student `user_stag_test_21@example.com`. Unconfigured test ID `9999`.
- **Exact Request**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_gap_01",
    "test_id": 9999,
    "is_native": true,
    "answers": {"1": "A", "2": "B"}
  }
  ```
- **Expected Result**: `HTTP 400 Bad Request`.
  ```json
  {
    "error": "Native server-side marking is unavailable: No authoritative production key provider exists for test ID 9999. Authoritative answer keys and question definitions are not configured; cannot produce false server-verified claims."
  }
  ```
- **Evidence to Retain**: HTTP 400 response body and response headers. Zero rows inserted in `wp_cnm_test_scores` or `wp_cnm_outbox_events`.
- **Fixture Cleanup**: Delete user `user_stag_test_21` via `wp_delete_user($studentId)`.

#### Check 2.2: Controlled Harness Native Marking & Override Rejection (In-Process) [Finding F2]
- **Controlled Harness In-Process Notice**: Because no remote key microservice exists, the in-memory marking scheme is registered directly in PHP process memory. This acceptance test must be executed **within the PHP process registering the in-memory marking scheme** (via WP-CLI `wp eval-file` or staging test runner script).
- **Fixture Creation**:
  ```php
  $testRepo = cnm_app(\CNM\Dashboard\Modules\TestManagement\Database\TestRepository::class);
  $testId = (int) $testRepo->insert([
      'test_name'       => 'Staging Controlled Harness Test 418',
      'test_type'       => 'Practice Test',
      'exam_type'       => 'NEET',
      'subject_id'      => 1,
      'topic_id'        => 1,
      'sub_topic_id'    => 1,
      'total_questions' => 5,
      'total_score'     => 20.0
  ]);
  $studentId = wp_create_user('user_stag_test_22', 'Password!123', 'user_stag_test_22@example.com');
  $u = new WP_User($studentId); $u->set_role('student');
  cnm_app(\CNM\Dashboard\Database\EntitlementRepository::class)->grantEntitlement($studentId, 'rise', ['source' => 'staging', 'is_unlimited' => 1]);
  wp_set_current_user($studentId);
  ```
- **Exact Action (Executing within Same PHP Process)**:
  ```php
  use CNM\Dashboard\Modules\TestManagement\Services\TestService;
  use CNM\Dashboard\Modules\TestManagement\Controllers\TestController;

  // 1. Register in-memory authoritative marking scheme for test 418
  TestService::registerTestMarkingScheme($testId, [
      1 => 'A', 2 => 'B', 3 => 'C', 4 => 'D', 5 => 'A'
  ], [
      'correct_marks'      => 4.0,
      'negative_marks'     => 1.0,
      'unattempted_marks'  => 0.0,
  ]);

  $controller = cnm_app(TestController::class);

  // 2. Submit valid native attempt (3 correct = 12, 1 incorrect = -1, 1 unattempted = 0 -> Net 11.0)
  $reqValid = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
  $reqValid->set_header('content-type', 'application/json');
  $reqValid->set_body(json_encode([
      'action_id' => 'act_stag_native_02',
      'test_id'   => $testId,
      'is_native' => true,
      'answers'   => [1 => 'A', 2 => 'B', 3 => 'X', 4 => '', 5 => 'A']
  ]));
  $respValid = $controller->submitAttempt($reqValid);

  // 3. Submit client score override attempt (claiming 20.0 marks)
  $reqOverride = new WP_REST_Request('POST', '/cnm-dashboard/v1/tests');
  $reqOverride->set_header('content-type', 'application/json');
  $reqOverride->set_body(json_encode([
      'action_id'      => 'act_stag_native_02_override',
      'test_id'        => $testId,
      'is_native'      => true,
      'answers'        => [1 => 'A', 2 => 'B', 3 => 'X', 4 => '', 5 => 'A'],
      'score_obtained' => 20.0
  ]));
  $respOverride = $controller->submitAttempt($reqOverride);
  ```
- **Expected Result**:
  - `$respValid->get_status()` is `201`. Payload contains `score_obtained = 11.0`, `correct_count = 3`, `incorrect_count = 1`, `unattempted_count = 1`, `entry_type = "native_server_marked"`, `is_verified = true`, `provenance = "native:server_marked"`.
  - `$respOverride->get_status()` is `400`. Payload error: *"Validation Error: Client score override rejected. Native score (11) must be authoritatively calculated server-side."*
- **Evidence to Retain**: Response status codes and payloads recorded in script output.
- **Fixture Cleanup**:
  ```php
  TestService::clearMarkingSchemes();
  global $wpdb;
  $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_test_scores WHERE student_id = %d", $studentId));
  $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_outbox_events WHERE student_id = %d", $studentId));
  $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_entitlements WHERE student_id = %d", $studentId));
  $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}cnm_tests WHERE test_id = %d", $testId));
  wp_delete_user($studentId);
  ```

#### Check 2.3: External Provenance & Masquerade Prevention [Finding F2]
- **Fixture**: Staging student `user_stag_test_23@example.com`. Test definition ID `101` (total questions: 10, total score: 40).
- **Exact Request (Masquerade Attempt)**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_masq_01",
    "test_id": 101,
    "correct_count": 8,
    "incorrect_count": 2,
    "unattempted_count": 0,
    "score_obtained": 30.0,
    "is_verified": true,
    "entry_type": "native_server_marked"
  }
  ```
- **Expected Result**: `HTTP 400 Bad Request`. Error: *"Validation Error: External test results cannot claim server verification or masquerade as native attempts."* Zero rows written to database.
- **Exact Request (Legitimate External Log)**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_ext_01",
    "test_id": 101,
    "correct_count": 8,
    "incorrect_count": 2,
    "unattempted_count": 0,
    "score_obtained": 30.0,
    "test_source": "Coaching Test",
    "attempt_date": "2026-10-21"
  }
  ```
- **Expected Result**: `HTTP 201 Created`. `entry_type = "external_logged"`, `is_verified = false`, `provenance = "external:Coaching Test"`, `is_manual = false`.
- **Evidence to Retain**: HTTP 400 rejection and HTTP 201 response.
- **Fixture Cleanup**: Delete test scores and outbox events for student `user_stag_test_23`, then delete user.

#### Check 2.4: Valid Zero Scores Across Scopes [Finding F3]
- **Fixture**: Student `user_stag_test_24@example.com`.
- **Exact Actions**:
  1. Standard test:
     ```bash
     POST /wp-json/cnm-dashboard/v1/tests
     Headers:
       Content-Type: application/json
       X-WP-Nonce: <student_nonce>
     Body:
     {
       "action_id": "act_stag_zero_std",
       "test_id": 101,
       "correct_count": 0,
       "incorrect_count": 0,
       "unattempted_count": 10,
       "score_obtained": 0.0,
       "attempt_date": "2026-10-21"
     }
     ```
  2. Manual full syllabus mock:
     ```bash
     POST /wp-json/cnm-dashboard/v1/tests/manual
     Headers:
       Content-Type: application/json
       X-WP-Nonce: <student_nonce>
     Body:
     {
       "action_id": "act_stag_zero_man",
       "test_name": "Staging Zero Mock",
       "test_scope": "full_syllabus",
       "subject_stream": "medical",
       "test_source": "Allen",
       "max_marks": 300,
       "physics_marks": 0.0,
       "chemistry_marks": 0.0,
       "math_bio_marks": 0.0,
       "attempt_date": "2026-10-21"
     }
     ```
- **Expected Result**: Both return `HTTP 201 Created` with `score_obtained = 0.0`, `score_percentage = 0.0%`.
- **Evidence to Retain**: Database score rows in `wp_cnm_test_scores` showing `score_obtained = 0.00`.
- **Fixture Cleanup**: Delete test scores and outbox events, then delete user.

#### Check 2.5: Valid Net-Negative Scores & Negative Subject Marks [Finding F3]
- **Fixture**: Student `user_stag_test_25@example.com`.
- **Exact Action (Actual Net-Negative Score Case)**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests/manual
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_net_neg_01",
    "test_name": "Staging Net Negative Mock",
    "test_scope": "full_syllabus",
    "subject_stream": "medical",
    "test_source": "Allen",
    "max_marks": 300,
    "physics_marks": -5.0,
    "chemistry_marks": -10.0,
    "math_bio_marks": 0.0,
    "attempt_date": "2026-10-21"
  }
  ```
- **Expected Result**: `HTTP 201 Created`. Net `score_obtained = -15.0` (-5 + -10 + 0), `score_percentage = -5.0%` (-15 / 300 * 100). Both negative subject marks preserved in database. Entry type is `external_logged`, `is_verified = false`.
- **Evidence to Retain**:
  ```sql
  SELECT score_id, student_id, score_obtained, score_percentage, physics_marks, chemistry_marks, math_bio_marks, max_marks
  FROM wp_cnm_test_scores WHERE student_id = %d AND score_obtained < 0;
  ```
- **Fixture Cleanup**: Delete created score and outbox event, then delete user.

#### Check 2.6: Complete Bounds-Test Requests, Paper Maxima & Fractional Rejection [Finding F3]
- **Fixture Creation**:
  - Test Definition: Test ID `101` (`total_score = 40.0`, `total_questions = 10`).
  - Create Student: `user_stag_bounds_26@example.com` (`role: student`).
  - Grant Entitlement: Issue active `'rise'` entitlement to student.
- **Exact Action 1 (Paper Absolute Maximum Exceeded)**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_bounds_paper_01",
    "test_id": 101,
    "correct_count": 10,
    "incorrect_count": 0,
    "unattempted_count": 0,
    "score_obtained": 45.0,
    "attempt_date": "2026-10-21"
  }
  ```
  - **Expected Result 1**: `HTTP 400 Bad Request`.
    `{"error": "Validation Error: Score obtained (45) cannot exceed total score (40)."}`
- **Exact Action 2 (Configured Section Maximum Exceeded)**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests/manual
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_bounds_sec_02",
    "test_name": "Section Maxima Enforcement Mock",
    "test_scope": "full_syllabus",
    "subject_stream": "medical",
    "test_source": "Allen",
    "max_marks": 300,
    "section_maxima": {
      "physics": 100,
      "chemistry": 100,
      "math_bio": 100
    },
    "physics_marks": 105.0,
    "chemistry_marks": 50.0,
    "math_bio_marks": 50.0,
    "attempt_date": "2026-10-21"
  }
  ```
  - **Expected Result 2**: `HTTP 400 Bad Request`.
    `{"error": "Validation Error: Physics marks (105) exceed configured section maximum (100)."}`
- **Exact Action 3 (Fractional Question Counts Rejected)**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/tests
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "action_id": "act_stag_bounds_frac_03",
    "test_id": 101,
    "correct_count": 7.5,
    "incorrect_count": 2.5,
    "unattempted_count": 0,
    "score_obtained": 25.0,
    "attempt_date": "2026-10-21"
  }
  ```
  - **Expected Result 3**: `HTTP 400 Bad Request`.
    `{"error": "Validation Error: Question counts must be exact integers."}`
- **Evidence to Retain**: HTTP 400 error payloads confirming rejection across all 3 bounds checks. Zero rows written to `wp_cnm_test_scores` or `wp_cnm_outbox_events`.
- **Fixture Cleanup**:
  ```sql
  DELETE FROM wp_cnm_entitlement_audit_log WHERE student_id = %d;
  DELETE FROM wp_cnm_entitlements WHERE student_id = %d;
  ```
  Delete user `user_stag_bounds_26` via `wp_delete_user($studentId)`.

---

### 3. Idempotency & Concurrency (Findings F3 & F5)

#### Check 3.1: Lost-Response Retry & Idempotent Replay [Finding F3]
- **Fixture [Shared with Check 3.2]**: Student `user_stag_idem_31@example.com`.
- **Exact Action**:
  1. Submit attempt with `action_id = "act_stag_retry_01"`, `test_id = 101`, `correct_count = 8`, `incorrect_count = 2`, `unattempted_count = 0`, `score_obtained = 30.0`. First attempt commits on server.
  2. Simulate transport loss (client network drops before receiving HTTP response).
  3. Client resubmits unchanged form with identical `action_id = "act_stag_retry_01"`.
- **Expected Result**: Second request returns `HTTP 201 Created` with identical `score_id`. Database contains exactly 1 row in `wp_cnm_test_scores`, 1 row in `wp_cnm_outbox_events`, and 1 row in `wp_cnm_xp_transactions`. Zero duplicate insertions.
- **Evidence to Retain**:
  ```sql
  SELECT COUNT(*) FROM wp_cnm_test_scores WHERE student_id = %d; -- Must equal 1
  SELECT COUNT(*) FROM wp_cnm_outbox_events WHERE action_id = 'act_stag_retry_01'; -- Must equal 1
  ```
- **Fixture Retention**: Retain `action_id = "act_stag_retry_01"` for Check 3.2.

#### Check 3.2: Conflicting Payload Rejection [Finding F3]
- **Fixture [Dependent on Check 3.1]**: Use `action_id = "act_stag_retry_01"` from Check 3.1.
- **Exact Action**: Resubmit `action_id = "act_stag_retry_01"` with altered `score_obtained = 25.0` (previously `30.0`).
- **Expected Result**: `HTTP 409 Conflict`.
  ```json
  {
    "error": "Conflicting payload for previously submitted action identity 'act_stag_retry_01'.",
    "action_id": "act_stag_retry_01",
    "conflict_details": {"conflict_type": "payload_mismatch"}
  }
  ```
- **Evidence to Retain**: HTTP 409 response payload.
- **Fixture Cleanup [Checks 3.1 & 3.2]**:
  ```sql
  DELETE FROM wp_cnm_test_scores WHERE student_id = %d;
  DELETE FROM wp_cnm_outbox_events WHERE action_id = 'act_stag_retry_01';
  DELETE FROM wp_cnm_xp_transactions WHERE student_id = %d;
  ```
  Delete user `user_stag_idem_31` via `wp_delete_user($studentId)`.

#### Check 3.3: Outer Transaction Root Commit Deferral [Finding F5]
- **Fixture**: Student `user_stag_tx_33@example.com`. Open separate secondary DB connection `$connB`.
- **Exact Action**:
  ```php
  \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
  // Submit attempt inside outer transaction
  $service = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
  $dto = $service->submitAttempt($studentId, [
      'action_id' => 'act_stag_outer_01',
      'test_id' => 101,
      'correct_count' => 10,
      'incorrect_count' => 0,
      'unattempted_count' => 0,
      'score_obtained' => 40.0
  ]);
  ```
- **Expected Result**: `$connB` queries `wp_cnm_test_scores` and sees 0 rows before commit. Upon `RuntimeEngine::commit()`, `$connB` immediately sees 1 row, and post-commit worker executes.
- **Evidence to Retain**: Query outputs before and after commit.
- **Fixture Cleanup**: Delete test score and outbox event, then delete user.

#### Check 3.4: Outer Transaction Rollback Purity [Finding F5]
- **Fixture**: Student `user_stag_tx_34@example.com`.
- **Exact Action**:
  ```php
  \CNM\Dashboard\Services\RuntimeEngine::beginTransaction();
  $service = cnm_app(\CNM\Dashboard\Modules\TestManagement\Services\TestService::class);
  $dto = $service->submitAttempt($studentId, [
      'action_id' => 'act_stag_rollback_01',
      'test_id' => 101,
      'correct_count' => 10,
      'incorrect_count' => 0,
      'unattempted_count' => 0,
      'score_obtained' => 40.0
  ]);
  \CNM\Dashboard\Services\RuntimeEngine::rollback();
  ```
- **Expected Result**: 0 rows in `wp_cnm_test_scores`, 0 rows in `wp_cnm_outbox_events`, 0 rows in `wp_cnm_xp_transactions`. All post-commit callbacks discarded.
- **Evidence to Retain**: SQL query confirming zero rows created.
- **Fixture Cleanup**: None needed. Delete user.

---

### 4. Background Outbox Worker & Crash Recovery (Finding F6)

#### Check 4.1: Background Worker Execution via Due-Now Scheduler [Finding F6]
- **Fixture**: Submit test attempt leaving outbox event in `pending` status. Record `$jobId`.
- **Exact Action**: Trigger WordPress scheduler for all due-now hooks via WP-CLI:
  ```bash
  wp cron event run --due-now
  ```
- **Expected Result**: Scheduler executes due hook `cnm_process_outbox_events`. Worker claims event with unique `claim_token`, processes consumers (`awardXP`, `processAnalysis`, `dispatchDomainEvent`), records atomic receipts in `consumer_receipts`, and transitions `status` to `'completed'`. XP awarded in `wp_cnm_xp_transactions`.
- **Evidence to Retain**:
  ```sql
  SELECT status, attempts, claim_token, consumer_receipts FROM wp_cnm_outbox_events WHERE id = %d;
  ```
- **Fixture Cleanup**: Delete outbox event and XP transaction.

#### Check 4.2: Crash Recovery Without Student Resubmission [Finding F6]
- **Fixture**: Insert outbox event simulating process crash after commitment (`status = 'claimed'`, `lease_expires_at` in the past, `attempts = 1`, consumer receipt missing).
- **Exact Action**: Run WordPress scheduler via WP-CLI:
  ```bash
  wp cron event run --due-now
  ```
- **Expected Result**: Worker detects expired lease, reclaims job, executes missing consumers, records receipts, and marks `status = 'completed'` without requiring student resubmission.
- **Evidence to Retain**: Outbox row showing completed status and updated attempts.
- **Fixture Cleanup**: Delete outbox event.

#### Check 4.3: Dependency Failure Isolation & Retry Backoff [Finding F6]
- **Fixture**: Simulate consumer failure (e.g., container unbind of `XPService`).
- **Exact Action**: Process outbox job via `processBatch()`.
- **Expected Result**: Consumer throws `RuntimeException`. Consumer transaction rolls back, NO success receipt written to `consumer_receipts`, job transitions to `status = 'retryable'`, `attempts` incremented, `scheduled_at` backed off.
- **Evidence to Retain**: Outbox row with `status = 'retryable'`, `attempts = 1`, and `last_error` populated.
- **Fixture Cleanup**: Re-bind service, complete job, delete fixture.

---

### 5. Review Queue & Mock Autopsy (Findings F10 & F11)

#### Check 5.1: Review Queue Cross-Student Access Denial [Finding F10]
- **Fixture**: Student A owns review item `rq_item_stag_51`. Student B attempts access.
- **Exact Action**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/review-queue/review
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_b_nonce>
  Body:
  {
    "submission_id": "sub_stag_51_cross",
    "item_uid": "rq_item_stag_51",
    "recall_result": "recalled_independently"
  }
  ```
- **Expected Result**: `HTTP 403 Forbidden`. Error: *"Review item not found or does not belong to student."*
- **Evidence to Retain**: HTTP 403 response body. Zero rows added to `wp_cnm_review_history`.
- **Fixture Cleanup**: Delete test review item.

#### Check 5.2: Review Recall Deduplication & Exact Signature [Finding F10]
- **Fixture**: Student A owns review item `rq_item_stag_52`.
- **Exact Action**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/review-queue/review
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_a_nonce>
  Body:
  {
    "submission_id": "sub_stag_52_uniq",
    "item_uid": "rq_item_stag_52",
    "recall_result": "partly_recalled"
  }
  ```
  Resubmit identical request immediately.
- **Expected Result**: First request returns `HTTP 200 OK` with `success = true`. Second request returns `HTTP 200 OK` with `duplicate_submission = true`. Exactly 1 row in `wp_cnm_review_history`.
- **Evidence to Retain**:
  ```sql
  SELECT COUNT(*) FROM wp_cnm_review_history WHERE submission_id = 'sub_stag_52_uniq'; -- Must equal 1
  ```
- **Fixture Cleanup**: Delete review item and history row.

#### Check 5.3: Mock Autopsy Single Linked Item Guarantee [Finding F11]
- **Fixture**: Student owns Mock Autopsy mistake entry with `entry_uid = 'ma_entry_stag_53'` in `wp_cnm_mock_autopsy_items`.
- **Exact Action**:
  ```bash
  POST /wp-json/cnm-dashboard/v1/mock-autopsy/add-to-review-queue
  Headers:
    Content-Type: application/json
    X-WP-Nonce: <student_nonce>
  Body:
  {
    "entry_uid": "ma_entry_stag_53"
  }
  ```
  Call endpoint twice consecutively.
- **Expected Result**: First call creates review item in `wp_cnm_review_items`, links its `item_uid` into `wp_cnm_mock_autopsy_items.review_item_uid`, and returns `['success' => true, 'entry_uid' => 'ma_entry_stag_53', 'review_item' => ...]`. Second call reuses existing item, returning `['success' => true, 'already_linked' => true, 'entry_uid' => 'ma_entry_stag_53']` with identical `review_item_uid`. Zero duplicate review items created. Advisory lock `cnm_autopsy_rq_{studentId}_{entryUid}` serializes concurrent attempts.
- **Evidence to Retain**:
  ```sql
  SELECT entry_uid, review_item_uid FROM wp_cnm_mock_autopsy_items WHERE entry_uid = 'ma_entry_stag_53';
  SELECT COUNT(*) FROM wp_cnm_review_items WHERE item_uid = (SELECT review_item_uid FROM wp_cnm_mock_autopsy_items WHERE entry_uid = 'ma_entry_stag_53'); -- Must equal 1
  ```
- **Fixture Cleanup**: Delete autopsy entry and linked review item.

---

### 6. Dashboard Updates & Privacy Redaction (Findings F4, F7, F9)

#### Check 6.1: Field-Level Parent Privacy Redaction [Finding F9 Hardening]
- **Fixture [Shared with Check 6.2]**: Linked student `user_stag_priv_student` and parent `user_stag_priv_parent`.
- **Exact Action**:
  ```php
  $aggregator = cnm_app(\CNM\Dashboard\Modules\Dashboard\Services\DashboardAggregatorService::class);
  $studentDto = $aggregator->getDashboardData($studentId, $studentId);
  $parentDto  = $aggregator->getDashboardData($studentId, $parentId);
  ```
- **Expected Result**:
  - Student DTO: `$studentDto->identityStatement`, `$studentDto->panicPrimaryTrigger`, `$studentDto->panicScore = 95`, `$studentDto->fearCount >= 1`, `$studentDto->cognitiveBugsCount >= 1`.
  - Parent DTO: `$parentDto->identityStatement = null`, `$parentDto->panicPrimaryTrigger = null`, `$parentDto->panicScore = null`, `$parentDto->fearCount = null`, `$parentDto->cognitiveBugsCount = null`. Availability flags set to `'redacted'` (`$parentDto->availability['panic_score'] === 'redacted'`, `$parentDto->availability['fear_count'] === 'redacted'`, `$parentDto->availability['cognitive_bugs'] === 'redacted'`).
  - Parent recommendations and `nextBestAction` scrubbed of psychiatric reset protocols.
- **Evidence to Retain**: JSON dump comparison of student vs parent DTO.
- **Fixture Retention**: Retain users for Check 6.2.

#### Check 6.2: Tenant-Isolated Cache Keys [Finding F9 Hardening]
- **Fixture [Dependent on Check 6.1]**: Use student and parent from Check 6.1.
- **Exact Action**: Warm cache with student query, then immediately execute parent query.
- **Expected Result**: Parent query receives redacted DTO. Cache key `dashboard_overview_{studentId}_{parentId}_parent` is distinct from `dashboard_overview_{studentId}_{studentId}_student`. Zero cross-role data bleed.
- **Evidence to Retain**: Cache key inspection output.
- **Fixture Cleanup [Checks 6.1 & 6.2]**: Delete test student, parent, mapping, and psychological tool data.

#### Check 6.3: Autosave Event Neutrality [Finding F7]
- **Fixture**: Student performs 5 draft autosaves in Power Planner.
- **Exact Action**: Send draft state updates via `POST /wp-json/cnm-dashboard/v1/tools/state` with event type `tool_autosaved`.
- **Expected Result**: Snapshot read-models refresh, but ZERO Journey completion events dispatched, and streak count remains unchanged.
- **Evidence to Retain**:
  ```sql
  SELECT COUNT(*) FROM wp_cnm_journey_timeline_ledger WHERE student_id = %d; -- Must remain 0
  ```
- **Fixture Cleanup**: Delete test tool state and student.

#### Check 6.4: Honest Measured Readiness Delta [Finding F4]
- **Fixture**: Student completes tool session without prior readiness baseline.
- **Exact Action**: Call `RuntimeEngine::complete()`.
- **Expected Result**: Readiness delta is `null` (not fabricated `+2`). `recalculation_pending` is `true` until outbox worker processes recalculation.
- **Evidence to Retain**: Tool completion payload showing `readiness_delta = null`.
- **Fixture Cleanup**: Delete test tool session.

---

## Part 2: Required Staging Infrastructure Configuration

> [!WARNING]
> **Staging Infrastructure Operational State: UNCONFIGURED UNTIL EVIDENCED**
> The staging host does not possess pre-configured cron runners, database configurations, or monitoring daemons. All configurations must be explicitly installed, tested, and evidenced in execution logs before transitioning staging to active status.

---

### 1. Reliable Background Worker Execution & WordPress Due-Now Scheduler

Default traffic-triggered WP-Cron is traffic-dependent and unreliable during staging test cycles. The staging environment must use the WordPress due-now scheduler for all scheduled hooks. However, traffic-driven cron **must NOT be disabled until the replacement system cron is verified running with logged evidence**:

#### Step 1: Configure Replacement System Cron Runner with Due-Now Scheduler
Configure system crontab (`crontab -e` on staging server) invoking the WordPress due-now scheduler for all scheduled hooks every minute, redirecting output to an audit log:

```bash
* * * * * cd /var/www/html && wp cron event run --due-now >> /var/log/cnm_cron.log 2>&1
```

#### Step 2: Verify Replacement Cron in Execution Logs FIRST
Before altering WordPress configuration, monitor `/var/log/cnm_cron.log` and verify that the system cron triggers and completes successfully:

```bash
tail -f /var/log/cnm_cron.log
```
*Required Evidentiary Log Lines (at least one):*
```text
Executed the cron event 'cnm_process_outbox_events' in 0.05s.
Success: Executed a total of 1 cron events.
```

#### Step 3: Disable Web-Traffic WP-Cron ONLY AFTER Evidenced Log Proof
Only after confirming valid execution logs from Step 2, update `wp-config.php` to prevent duplicate web-request cron triggers:

```php
define('DISABLE_WP_CRON', true);
```

#### Step 4: Verify Scheduler Registration Status
Confirm scheduler registration via WP-CLI:

```bash
wp cron event list --hook=cnm_process_outbox_events
```
*Expected Output:*
```text
+---------------------------+---------------------+-----------------------+------------+
| hook                      | next_run_gmt        | next_run_relative     | recurrence |
+---------------------------+---------------------+-----------------------+------------+
| cnm_process_outbox_events | 2026-10-21 17:00:00 | 45 seconds            | 1 minute   |
+---------------------------+---------------------+-----------------------+------------+
```

---

### 2. Database Engine & Advisory Lock Permissions
- **Storage Engine**: MariaDB 10.5+ or MySQL 8.0+ running **InnoDB**. MyISAM is strictly refused.
- **Advisory Lock Privileges**: Ensure database user has privileges to run `GET_LOCK()`, `RELEASE_LOCK()`, and `IS_FREE_LOCK()`.
- **Transaction Isolation Level**: `READ COMMITTED` or `REPEATABLE READ`.

---

### 3. Outbox Failure Visibility, Clock Alignment & Backlog Monitoring

#### Application Clock Alignment
WordPress stores timestamps in `wp_cnm_outbox_events` (`scheduled_at`, `lease_expires_at`, `created_at`, `updated_at`) using `current_time('mysql')` (local site timezone).

> [!CAUTION]
> **Clock Drift & Timezone Mismatch**:
> Direct MySQL CLI queries using `NOW()` will produce false positives or false negatives if the MySQL server timezone does not match the WordPress site timezone. Ensure MySQL connection timezone matches (`SET time_zone = ...`), or query relative to `NOW()` only when configured identically.

#### Monitoring Queries & Health Checks

```sql
-- 1. OVERDUE PENDING BACKLOG ALERT (Stoppage or Worker Starvation)
-- Flags jobs that have been pending for > 5 minutes past their scheduled time
SELECT id, student_id, tool_type, event_type, status, scheduled_at, created_at
FROM wp_cnm_outbox_events
WHERE status = 'pending'
  AND scheduled_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
ORDER BY scheduled_at ASC;

-- 2. STALLED / CRASHED WORKER LEASE ALERT
-- Flags jobs claimed by workers whose lease has expired without completion
SELECT id, student_id, tool_type, event_type, status, claimed_by, claim_token, lease_expires_at, attempts
FROM wp_cnm_outbox_events
WHERE status = 'claimed'
  AND lease_expires_at < NOW()
ORDER BY lease_expires_at ASC;

-- 3. DEAD-LETTER & EXHAUSTION MONITORING (Using per-job max_attempts)
-- Flags jobs with terminal failures or retry exhaustion
SELECT id, student_id, tool_type, event_type, status, attempts, max_attempts, last_error, updated_at
FROM wp_cnm_outbox_events
WHERE status = 'failed'
   OR (status = 'retryable' AND attempts >= max_attempts)
ORDER BY updated_at DESC;
```

#### Alerting Rules
- **Backlog Alert**: Trigger warning if `overdue pending backlog count > 0` for 3 consecutive checks.
- **Worker Crash Alert**: Trigger critical alert if `stalled claimed leases > 0`.
- **Poison / Exhausted Job Alert**: Trigger critical alert if `status = 'failed'` or `attempts >= max_attempts`.
- **Log Stream**: Monitor `/var/log/php/error.log` for prefixes `[CNM Outbox]` and `[CNM Event Dispatcher Error]`.
