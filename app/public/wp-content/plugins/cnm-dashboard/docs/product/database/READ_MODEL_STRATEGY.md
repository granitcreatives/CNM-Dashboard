# CNM Read Model Strategy

This document details the read model architecture that optimizes dashboard performance, ensuring that no complex metric calculations run when a user loads a page.

---

## 1. Dashboard Read Optimization

To guarantee sub-$150\text{ms}$ dashboard page loads, the system avoids running SQL aggregate functions (like `AVG`, `SUM`, or complex multi-table joins) during front-end request processing. 

Instead, the dashboard uses a **materialized read model** approach. Diagnostic metrics are calculated in response to events and saved in single-row state tables, which the dashboard reads directly.

---

## 2. Read Model State Tables

The active state tables serve as pre-calculated, index-ready DTO stores for dashboard queries:

* **`cnm_readiness_states`**:
  - Contains the pre-calculated Readiness DTO (score, state, and JSON arrays of driving factors).
  - *Query Pattern:* `SELECT * FROM cnm_readiness_states WHERE student_id = ?` (resolved via primary key, taking $<2\text{ms}$).
  
* **`cnm_rank_states`**:
  - Contains the pre-calculated Predicted Rank, Preparation Tier, and Potential Rank trajectory details.
  - *Query Pattern:* `SELECT * FROM cnm_rank_states WHERE student_id = ?` (primary key read).

* **`cnm_streaks`**:
  - Contains the active streak counts and freeze token balances.
  - *Query Pattern:* `SELECT * FROM cnm_streaks WHERE student_id = ?` (primary key read).

* **`cnm_daily_missions`**:
  - Contains the three daily missions generated for the current date.
  - *Query Pattern:* `SELECT * FROM cnm_daily_missions WHERE student_id = ? AND assigned_date = ?` (resolved via composite index, taking $<3\text{ms}$).

---

## 3. Materialization & Update Triggers

Read model states are updated only when relevant events modify the underlying data. The application layer handles these updates immediately after logging the event:

```
[User Action Event]
   └── Update raw transaction tables
         └── Calculate new metric totals
               └── Overwrite row in cnm_readiness_states / cnm_rank_states
```

- **Daily Routine Logging**: Triggers an immediate write to `cnm_readiness_states` and `cnm_streaks` to update scores and progress rings.
- **Timed Study Session Completion**: Recalculates the focus ratio, updates `cnm_focus_sessions`, and overwrites the student's row in `cnm_readiness_states`.
- **New Quiz Score Submitted**: Updates `cnm_test_scores`, recalculates academic baselines, and overwrites the student's row in `cnm_rank_states` with the new Predicted Rank.
- **Nightly Reset (11:59 PM Cron)**: Recalculates the daily streak status, marks incomplete missions as expired, generates new daily missions, and writes them to `cnm_daily_missions` for the next day.
