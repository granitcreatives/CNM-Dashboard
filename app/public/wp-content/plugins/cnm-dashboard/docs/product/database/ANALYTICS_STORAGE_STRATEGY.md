# CNM Analytics & Historical Storage Strategy

This document specifies the database strategy for preserving historical progression data. It outlines how snapshots of readiness, predicted rank, potential rank, weakness states, and focus metrics are stored to support analytics charts, parent portals, and AI coach recommendations.

---

## 1. The Historical Data Rule: No Overwriting

Current states (e.g., active readiness or rank) represent only the student's active status. To calculate weekly improvements, map progression curves, and generate AI insights, the system preserves historical records.

When a diagnostic metric recalculation is triggered:
1. The active state row in the read model table (`cnm_readiness_states` or `cnm_rank_states`) is updated.
2. A corresponding record containing the new value, timestamp, and context code is appended to the historical log table.

---

## 2. History & Snapshot Tables

* **`cnm_readiness_history`**:
  - Captures changes in the student's readiness score.
  - *Columns:* `history_id`, `student_id`, `readiness_score`, `logged_at`.
  
* **`cnm_rank_history`**:
  - Captures changes in Predicted Rank, Preparation Tier, Potential Rank, and Potential Tier.
  - *Columns:* `history_id`, `student_id`, `predicted_rank`, `preparation_tier`, `potential_rank`, `potential_tier`, `logged_at`.

* **`cnm_weakness_history`**:
  - Captures the lifecycle duration of knowledge gap nodes.
  - *Columns:* `history_id`, `student_id`, `sub_topic_id`, `duration_days_to_resolve`, `resolved_at`.

* **`cnm_daily_missions_history`**:
  - Archives completed or expired checklist tasks at the end of each day.
  - *Columns:* `archive_id`, `student_id`, `mission_title`, `mission_category`, `is_completed`, `xp_reward`, `completed_at`.

---

## 3. Database Partitioning for 10,000+ Students

To prevent historical tables from slowing down queries as the dataset grows over time, the system implements time-based partitioning:

1. **Partition Key**: Historical tables are range-partitioned based on the `logged_at` timestamp.
2. **Partition Size**: Range partitions are structured by **calendar quarter** (e.g. `PARTITION p_2026_q1 VALUES LESS THAN ('2026-04-01')`).
3. **Partition Pruning**: Queries requesting data for a specific period (like a weekly parent summary) prune active partitions, scanning only the relevant date range. This keeps query times fast ($<10\text{ms}$) even with millions of rows.
