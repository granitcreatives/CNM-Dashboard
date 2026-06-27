# CNM Event Storage Strategy

This document details the event-driven storage strategy for logging and processing domain events (such as `TestSubmitted`, `MissionCompleted`, `FocusSessionCompleted`, `BrainDumpCreated`, `ReadinessUpdated`, and `WeaknessDetected`) to power downstream recalculations.

---

## 1. The Domain Event Ledger

Rather than handling diagnostics sequentially in a single execution thread, the platform logs all core user actions into an append-only transaction ledger. This decouples event logging from the calculation engines.

### `cnm_domain_events`
- **Purpose**: Relational event ledger capturing all state-change events.
- **Columns**:
  - `event_id` (BigInteger, Primary Key, Auto-Increment)
  - `event_name` (String, Not Null, e.g., "FocusSessionCompleted")
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `event_payload` (JSON, Not Null)
  - `created_at` (DateTime, Not Null)

---

## 2. Event Payload Schema Blueprints

To ensure calculation services receive all necessary data, event payloads are structured inside the `event_payload` JSON column:

### `FocusSessionCompleted`
```json
{
  "session_id": 4820,
  "sub_topic_id": 142,
  "duration_seconds": 1500,
  "pause_count": 1,
  "distraction_count": 0,
  "focus_ratio": 0.95
}
```

### `TestSubmitted`
```json
{
  "test_id": 85,
  "score_percentage": 78.50,
  "incorrect_sub_topics": [142, 145]
}
```

### `BrainDumpCreated`
```json
{
  "stress_level": 7,
  "energy_level": 4,
  "mood_level": 5,
  "sentiment_state": "STRESSED",
  "extracted_keywords": ["exam", "math", "tired"]
}
```

---

## 3. Event Processing and Recalculation Cascades

When a new row is inserted into `cnm_domain_events`, the application dispatcher routes it to the corresponding diagnostic services:

```
[Student Action] 
   └── Write to cnm_domain_events (e.g. FocusSessionCompleted)
         └── Dispatcher Triggers Event Hook
               ├── ReadinessService Recalculates Cognitive score
               │     └── Writes to cnm_readiness_states
               ├── StreakService Verifies "Meaningful Study Day"
               │     └── Writes to cnm_streaks
               └── GoalService Verifies target milestone
                     └── Updates cnm_goals
```

1. **FocusSessionCompleted Cascade**:
   - Updates `cnm_focus_sessions` (stores duration, pauses, focus ratios).
   - Triggers `ReadinessService` (evaluates new focus ratios to update the active readiness score in `cnm_readiness_states` and logs to `cnm_readiness_history`).
   - Triggers `StreakService` (checks study duration and action completion to update active counts in `cnm_streaks`).
2. **TestSubmitted Cascade**:
   - Logs score details to `cnm_test_scores`.
   - Triggers `WeaknessService` (if incorrect sub-topics exist, inserts or updates active nodes in `cnm_weakness_nodes`).
   - Triggers `RankService` (updates the student's academic baseline and Predicted Rank in `cnm_rank_states`).
3. **BrainDumpCreated Cascade**:
   - Triggers `ReadinessService` (mood/stress slider values update the active readiness index).
   - If stress indicators exceed thresholds, dispatches a configuration update to `cnm_daily_missions` (e.g., swapping a study task for a wellness break).
