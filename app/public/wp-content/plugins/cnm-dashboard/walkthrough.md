# Walkthrough - Runtime Engine Hardening, Focus Block, and REWIRE Sprints 1, 2, and 3.1 (with Behaviour Timeline)

We have successfully hardened the **Runtime Engine (Phase 2.6)**, completed the dynamic **Focus Block (Phase 3.1)** reference implementation, and shipped **REWIRE Sprints 1, 2, and 3.1 (Mission Launch, Bug Tracker, Power Zone, Reset Engine, and Operator Profile)**.

---

## 1. Hardened Runtime Infrastructure (Phases 2.6, REWIRE Sprints 1, 2, and 3.1)

### Database Schema Upgrades
- **Migration** `AddRuntimeHardeningTablesMigration.php` (version `6.6.0`):
  - Upgraded `cnm_events` with `event_version` and `correlation_id`.
  - Added metric columns to `cnm_dashboard_snapshot`.
  - Created `cnm_tool_analytics`, `cnm_ai_context`, and `cnm_runtime_metrics`.
- **Migration** `AddSprint1DashboardSnapshotColumnsMigration.php` (version `6.7.0`):
  - Added columns to `cnm_dashboard_snapshot`: `todays_intent`, `current_mission`, `current_challenge`, `latest_bug`, `risk_level`, `behaviour_trend`, `suggested_recovery`, `behaviour_stability`.
- **Migration** `AddSprint2DashboardSnapshotColumnsMigration.php` (version `6.8.0`):
  - Added columns to `cnm_dashboard_snapshot`: `active_study_recommendation`, `todays_priority`, `recovery_status`, `emergency_recovery_score`.
- **Migration** `AddSprint3DashboardSnapshotColumnsMigration.php` (version `6.9.0`):
  - Added columns to `cnm_dashboard_snapshot`: `operator_identity`, `primary_strength`, `primary_limitation`, `behaviour_summary`, `current_behaviour_focus`, `identity_confidence`, `profile_last_updated`, `profile_version`.
- **Migration** `AddBehaviourHistoryTableMigration.php` (version `7.0.0`):
  - Quietly creates `cnm_behaviour_history` weekly logging table: `student_id`, `week_number`, `year_number`, `behaviour_stability`, `identity`, `focus_quality`, `discipline_score`, `confidence`, `readiness`, `generated_at`.
- Hooked to auto-upgrade to version `7.0.0` on plugins loaded.

---

## 2. REWIRE Sprint 3.1: Operator Profile Behavioral Identity

We implemented the Operator Profile as a living, mentor-driven behavioral identity that evolves automatically based on the student's study patterns.

### Architectural Features

#### 1. Reusable Operator Profile Service
- **Service** [OperatorProfileService.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OperatorProfileService.php):
  - Analyzes focus completions, open bug logs, and recovery resets.
  - Dynamically matches candidate archetypes: `Deep Thinker`, `Precision Learner`, `Consistent Climber`, `Momentum Builder`, `Recovery Specialist`.
  - Derives constructive, objective Greatest Strengths and Biggest Limiting Behaviors.
  - Generates a 3-sentence mentor-like summary explaining *why* they study this way.
  - Identifies a single upgrade target (behavior focus) prioritized by behavioral parameters.

#### 2. Sticky Transition Rules (Anti-Jitter)
- Keeps the student's identity stable. Category shifts occur only when:
  - At least 7 days have elapsed since the last profile refresh, OR
  - Behaviour Stability changes by `>=15%`, OR
  - Identity confidence score exceeds the current profile by `>=20%`.
- Increments `profile_version` and updates timestamps when identity shifts.

#### 3. Calibrated XP Incentives
- **Policy** [OperatorProfileXPPolicy.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Services/OperatorProfileXPPolicy.php):
  - Rewards accepting today's behavioral upgrade with a small incentive of `5 XP`. Main XP is earned upon Focus Block completion.

#### 4. Decoupled Event Store Mappings
- Completely silent page rendering. Events are logged only when action occurs:
  - Completing the check-in logs a `BehaviourUpgradeAccepted` event.
  - Identity updates record `OperatorIdentityChanged` and `BehaviourProfileRefreshed` events.
  - Periodic stability changes record `BehaviourPatternUpdated` events.

#### 5. Apple Notes-Like Minimalist UI
- **[NEW]** [operator-profile.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/operator-profile.php):
  - Clean Apple-like layout divided into exactly five panels.
  - Includes a "Start Today's Upgrade" CTA button that locks the upgrade target standby Focus block countdown.

#### 6. Quiet Behavioral Timeline Compilation
- Upon rebuilding the dashboard snapshot, the system automatically logs a weekly summary row to `wp_cnm_behaviour_history` keyed by unique ISO-8601 week/year numbers. This quietly stores historical data for Progress Radar to consume next.

---

## Verification Plan & Checklist

### 1. Database Schema
Verify version upgrade:
```sql
SELECT option_value FROM wp_options WHERE option_name = 'cnm_db_version'; -- should show 7.0.0
```

### 2. Event Store Logs
Verify event logs:
```sql
SELECT event_type FROM wp_cnm_events ORDER BY id DESC LIMIT 5; -- contains BehaviourUpgradeAccepted, OperatorIdentityChanged
```

### 3. Dashboard Snapshot & Timeline History
Verify Operator Profile columns:
```sql
SELECT operator_identity, primary_strength, behaviour_summary, current_behaviour_focus, identity_confidence, profile_version FROM wp_cnm_dashboard_snapshot LIMIT 1;
SELECT * FROM wp_cnm_behaviour_history LIMIT 5;
```
