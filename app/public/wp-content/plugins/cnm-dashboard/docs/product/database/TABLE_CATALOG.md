# CNM Database Table Catalog

This catalog outlines the logical schema designs for all custom tables inside the CNM Student OS, mapping domain entities to relational structures without using SQL DDL commands.

---

## 1. Academic Structure Tables

### `cnm_academic_subjects`
- **Purpose**: Tracks the parent subjects (e.g., Mathematics, English).
- **Columns**:
  - `subject_id` (Integer, Primary Key, Auto-Increment)
  - `subject_name` (String, Unique, Not Null)
- **Scale/Ownership**: Owned by Curriculum Module. Static system data.

### `cnm_academic_topics`
- **Purpose**: Tracks major topics within subjects (e.g., Algebra, Geometry).
- **Columns**:
  - `topic_id` (Integer, Primary Key, Auto-Increment)
  - `subject_id` (Integer, Foreign Key references `cnm_academic_subjects`, Not Null)
  - `topic_name` (String, Not Null)
- **Scale/Ownership**: Owned by Curriculum Module.

### `cnm_academic_sub_topics`
- **Purpose**: Tracks precise sub-topics (e.g., Factoring Quadratics).
- **Columns**:
  - `sub_topic_id` (Integer, Primary Key, Auto-Increment)
  - `topic_id` (Integer, Foreign Key references `cnm_academic_topics`, Not Null)
  - `sub_topic_name` (String, Not Null)
- **Scale/Ownership**: Owned by Curriculum Module. The core foreign key referenced by diagnostic engines.

---

## 2. Assessment & Performance Tables

### `cnm_test_records`
- **Purpose**: Configuration metadata for syllabus assessments.
- **Columns**:
  - `test_id` (Integer, Primary Key, Auto-Increment)
  - `test_name` (String, Not Null)
  - `sub_topic_id` (Integer, Foreign Key references `cnm_academic_sub_topics`, Not Null)
  - `total_score` (Integer, Not Null)

### `cnm_test_scores`
- **Purpose**: Records individual student test submissions.
- **Columns**:
  - `score_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references WordPress `wp_users`, Not Null)
  - `test_id` (Integer, Foreign Key references `cnm_test_records`, Not Null)
  - `score_percentage` (Decimal, Not Null)
  - `incorrect_sub_topics` (JSON array of sub-topic IDs, Nullable)
  - `submitted_at` (DateTime, Not Null)

---

## 3. Telemetry & Focus Logs

### `cnm_focus_sessions`
- **Purpose**: Telemetry logs of timed study sessions.
- **Columns**:
  - `session_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `sub_topic_id` (Integer, Foreign Key references `cnm_academic_sub_topics`, Not Null)
  - `duration_seconds` (Integer, Not Null)
  - `pause_count` (Integer, Not Null)
  - `distraction_count` (Integer, Not Null)
  - `focus_ratio` (Decimal, Not Null)
  - `completed_at` (DateTime, Not Null)

### `cnm_telemetry_logs`
- **Purpose**: Append-only transactional event log.
- **Columns**:
  - `log_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `event_type` (String, Not Null, e.g. "routine_logged", "mission_staged")
  - `event_payload` (JSON, Not Null)
  - `created_at` (DateTime, Not Null)

---

## 4. Emotional Wellness & Privacy Tables

### `cnm_brain_dump_logs`
- **Purpose**: Contains the student's raw natural language entries.
- **Columns**:
  - `dump_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `reflection_text` (Text, Encrypted at rest, Not Null)
  - `logged_at` (DateTime, Not Null)
- **Privacy Rule**: Visible strictly to the student. Direct parent queries against this table are **blocked** at the database gateway layer.

### `cnm_brain_dump_aggregates`
- **Purpose**: Holds the pre-calculated emotional markers for parent monitoring queries.
- **Columns**:
  - `aggregate_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `stress_level` (String, Not Null, e.g., "Elevated")
  - `motivation_trend` (String, Not Null, e.g., "Stable")
  - `emotional_health_status` (String, Not Null, e.g., "Fatigued")
  - `analyzed_at` (DateTime, Not Null)
- **Privacy Rule**: Accessible by both student and authorized parent queries. Exposes zero raw text.

---

## 5. Diagnostic states (Read Models)

### `cnm_readiness_states`
- **Purpose**: Stores active Readiness DTO values for immediate dashboard rendering.
- **Columns**:
  - `student_id` (Integer, Primary Key, references `wp_users`)
  - `readiness_score` (Integer, Not Null)
  - `readiness_state` (String, Not Null)
  - `driving_factors` (JSON array, Not Null)
  - `last_calculated_at` (DateTime, Not Null)

### `cnm_rank_states`
- **Purpose**: Stores active Predicted Rank and Preparation Tier DTOs.
- **Columns**:
  - `student_id` (Integer, Primary Key, references `wp_users`)
  - `predicted_rank` (String, Not Null, e.g., "AIR 8500")
  - `preparation_tier` (String, Not Null, e.g., "Gold")
  - `potential_rank` (String, Not Null, e.g., "AIR 500")
  - `potential_tier` (String, Not Null, e.g., "Diamond")
  - `progress_percentage` (Integer, Not Null)
  - `trajectory` (String, Not Null)
  - `last_calculated_at` (DateTime, Not Null)

### `cnm_weakness_nodes`
- **Purpose**: Active knowledge gaps under tracking.
- **Columns**:
  - `node_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `sub_topic_id` (Integer, Foreign Key references `cnm_academic_sub_topics`, Not Null)
  - `gravity` (Integer, Not Null, Range 1-10)
  - `node_status` (String, Not Null, e.g. "IDENTIFIED", "PRACTICING")
  - `last_incorrect_at` (DateTime, Not Null)

### `cnm_daily_missions`
- **Purpose**: Active daily checklist.
- **Columns**:
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `mission_slot` (Integer, Range 1-3, Not Null)
  - `mission_title` (String, Not Null)
  - `mission_category` (String, Not Null)
  - `xp_reward` (Integer, Not Null)
  - `is_completed` (Boolean, Not Null)
  - `assigned_date` (Date, Not Null)
- **Constraint**: Composite Primary Key `(student_id, mission_slot, assigned_date)`.

### `cnm_streaks`
- **Purpose**: Active streak counts.
- **Columns**:
  - `student_id` (Integer, Primary Key, references `wp_users`)
  - `current_streak` (Integer, Not Null)
  - `freeze_tokens` (Integer, Not Null, Capped at 3)
  - `is_frozen` (Boolean, Not Null)
  - `last_active_date` (Date, Not Null)

---

## 6. Historical Progression Tables

### `cnm_readiness_history`
- **Purpose**: Progression logs for Readiness.
- **Columns**:
  - `history_id` (BigInteger, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `readiness_score` (Integer, Not Null)
  - `logged_at` (DateTime, Not Null)

### `cnm_rank_history`
- **Purpose**: Progression logs for Rank and Tier shifts.
- **Columns**:
  - `history_id` (BigInteger, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `predicted_rank` (String, Not Null)
  - `preparation_tier` (String, Not Null)
  - `logged_at` (DateTime, Not Null)

### `cnm_weakness_history`
- **Purpose**: Record of resolved knowledge gaps.
- **Columns**:
  - `history_id` (BigInteger, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `sub_topic_id` (Integer, references `cnm_academic_sub_topics`, Not Null)
  - `duration_days_to_resolve` (Integer, Not Null)
  - `resolved_at` (DateTime, Not Null)

---

## 7. Planning & Messaging Tables

### `cnm_goals`
- **Purpose**: Student-defined targets.
- **Columns**:
  - `goal_id` (Integer, Primary Key, Auto-Increment)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `goal_title` (String, Not Null)
  - `target_value` (String, Not Null)
  - `goal_status` (String, Not Null)
  - `deadline` (Date, Not Null)

### `cnm_notifications`
- **Purpose**: Notification ledger.
- **Columns**:
  - `notification_id` (Integer, Primary Key, Auto-Increment)
  - `recipient_id` (Integer, references `wp_users`, Not Null)
  - `title` (String, Not Null)
  - `content` (Text, Not Null)
  - `status` (String, Not Null, e.g. "SENT", "READ")
  - `created_at` (DateTime, Not Null)
