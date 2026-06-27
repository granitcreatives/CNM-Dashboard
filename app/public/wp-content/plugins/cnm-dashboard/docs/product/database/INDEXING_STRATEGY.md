# CNM Database Indexing Strategy

This document specifies the database indexing strategy (both single-column and composite indexes) to ensure query responses remain under $10\text{ms}$ as student records scale.

---

## 1. Primary Indexes & Core Search Keys

Custom tables use numeric primary keys to enable fast single-row lookups. Foreign keys linking to parent identifiers are indexed to optimize relational joins.

---

## 2. Catalog of Custom Indexes

### Telemetry & Focus Query Indexes

* **`cnm_focus_sessions`**:
  - **Index**: `idx_student_completion (student_id, completed_at)`
  - **Type**: Composite
  - **Query Optimized**: Fetching recent study logs over a 7-day or 14-day window to calculate focus metrics (e.g. `WHERE student_id = ? AND completed_at >= ?`).
  
* **`cnm_telemetry_logs`**:
  - **Index**: `idx_student_event (student_id, event_type, created_at)`
  - **Type**: Composite
  - **Query Optimized**: Auditing specific event patterns (e.g. checking when the student last logged a REWIRE check-in to recalculate readiness drivers).

---

### Diagnostics & Read Model Indexes

* **`cnm_weakness_nodes`**:
  - **Index**: `idx_student_status_subtopic (student_id, node_status, sub_topic_id)`
  - **Type**: Composite
  - **Query Optimized**: Fetching a student's active weakness sub-topics to populate the Weakness Radar checklist (e.g. `WHERE student_id = ? AND node_status = 'IDENTIFIED'`).
  
* **`cnm_daily_missions`**:
  - **Index**: `idx_student_date (student_id, assigned_date)`
  - **Type**: Composite
  - **Query Optimized**: Rendering the dashboard daily checklist (e.g. `WHERE student_id = ? AND assigned_date = CURRENT_DATE()`).

* **`cnm_parent_student_mappings`**:
  - **Index**: `idx_parent_student (parent_id, student_id)`
  - **Type**: Composite / Unique
  - **Query Optimized**: Authenticating guardian capability checks (e.g., verifying if a parent is authorized to request stats for a specific student ID).

---

### Historical & Progression Indexes

* **`cnm_readiness_history`**:
  - **Index**: `idx_student_log_date (student_id, logged_at)`
  - **Type**: Composite
  - **Query Optimized**: Populating trend charts over weekly, monthly, or yearly progress views.

* **`cnm_rank_history`**:
  - **Index**: `idx_student_rank_date (student_id, logged_at)`
  - **Type**: Composite
  - **Query Optimized**: Rendering rank and Preparation Tier progress history on student and parent dashboards.

---

## 3. Index Performance Guidelines

1. **Covering Indexes**: In read-intensive models (such as retrieving daily missions), the composite index `(student_id, assigned_date)` acts as a covering index, allowing MySQL to resolve the query directly from the index tree without a second lookup in the data rows.
2. **Write Performance Trade-Off**: High-frequency tables (like raw telemetry logs) use minimal indexing to maintain high write speeds. Historical tables, which are write-once and read-many, are highly indexed to support complex analytical filtering.
3. **Cardinality Management**: Index columns are ordered by cardinality (most selective columns first) to maximize query filter efficiency.
