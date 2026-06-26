# CNM Student OS: Dashboard Event System

This document specifies the application events dispatched by sub-modules and captured by the dashboard orchestration system to trigger real-time updates.

---

## Event Catalog

### 1. `cnm.mission.completed`
* **Trigger:** Dispatched when a student checks off a task from their daily run sheet or a focus timer completes.
* **Impact:** 
  * Re-evaluates daily mission completion percentage.
  * Dispatches streak updates.
* **Payload Structure:**
```json
{
  "event": "cnm.mission.completed",
  "timestamp": "2026-06-26T10:15:00Z",
  "data": {
    "student_id": 12,
    "mission_id": 104,
    "mission_type": "study_timer",
    "completed_duration_minutes": 45
  }
}
```

---

### 2. `cnm.braindump.finished`
* **Trigger:** Dispatched when a student submits a text entry in the Brain Dump panel.
* **Impact:** Triggers a re-evaluation of the cognitive Readiness score.
* **Payload Structure:**
```json
{
  "event": "cnm.braindump.finished",
  "timestamp": "2026-06-26T10:02:00Z",
  "data": {
    "student_id": 12,
    "text_length_characters": 182,
    "stress_indicators_count": 2
  }
}
```

---

### 3. `cnm.readiness.updated`
* **Trigger:** Dispatched whenever a student's cognitive readiness score changes.
* **Impact:** 
  * Re-renders the Readiness widget.
  * Dispatches notification warnings if the score drops below the warning threshold (< 50).
* **Payload Structure:**
```json
{
  "event": "cnm.readiness.updated",
  "timestamp": "2026-06-26T10:02:05Z",
  "data": {
    "student_id": 12,
    "old_score": 45,
    "new_score": 85,
    "readiness_status": "optimal"
  }
}
```

---

### 4. `cnm.streak.broken`
* **Trigger:** Dispatched when midnight checks run and a student has missed their daily mission objectives (and has no Freeze Cards left).
* **Impact:** 
  * Resets the study streak count to `0`.
  * Logs the streak break in the student's historical calendar.
  * Triggers a parent notification email.
* **Payload Structure:**
```json
{
  "event": "cnm.streak.broken",
  "timestamp": "2026-06-26T00:00:01Z",
  "data": {
    "student_id": 12,
    "lost_streak_count": 14,
    "timezone": "America/New_York"
  }
}
```

---

### 5. `cnm.weakness.discovered`
* **Trigger:** Dispatched when diagnostic tests are completed and scores in a specific subject category drop below the threshold (< 70%).
* **Impact:** 
  * Appends a new item to the Weakness Radar map.
  * Schedules review tasks in the Spaced Repetition engine.
* **Payload Structure:**
```json
{
  "event": "cnm.weakness.discovered",
  "timestamp": "2026-06-26T14:30:00Z",
  "data": {
    "student_id": 12,
    "subject_category": "Organic Chemistry (Amines)",
    "score_recorded": 58,
    "diagnostic_test_id": 89
  }
}
```

---

### 6. `cnm.notification.read`
* **Trigger:** Dispatched when the user clicks or dismisses an alert.
* **Impact:** Updates the active notifications badge count in the Top Navbar.
* **Payload Structure:**
```json
{
  "event": "cnm.notification.read",
  "timestamp": "2026-06-26T10:20:00Z",
  "data": {
    "student_id": 12,
    "notification_id": 401
  }
}
```
