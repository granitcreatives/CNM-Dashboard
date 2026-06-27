# CNM Domain Relationship Map

This document defines the logical connections and structural associations among all 12 core entities inside the CNM Student OS.

---

## 1. Entity-Relationship Diagram (Logical)

```mermaid
erDiagram
    STUDENT ||--o{ PARENT : "monitored by (Many-to-Many)"
    STUDENT ||--|| STREAK : "owns (One-to-One)"
    STUDENT ||--|| READINESS : "possesses (One-to-One)"
    STUDENT ||--o{ SCORECARD : "accumulates (One-to-Many)"
    STUDENT ||--o{ FOCUS_SESSION : "conducts (One-to-Many)"
    STUDENT ||--o{ BRAIN_DUMP : "logs (One-to-Many)"
    STUDENT ||--o{ WEAKNESS : "identifies (One-to-Many)"
    STUDENT ||--o{ MISSION : "receives (One-to-Many)"
    STUDENT ||--o{ GOAL : "targets (One-to-Many)"
    STUDENT ||--o{ NOTIFICATION : "receives (One-to-Many)"

    PARENT ||--o{ NOTIFICATION : "receives (One-to-Many)"

    TEST ||--o{ WEAKNESS : "reveals (One-to-Many)"
    TEST ||--o{ SCORECARD : "informs (Many-to-One)"
    
    WEAKNESS ||--o{ MISSION : "directs (Many-to-One)"
    FOCUS_SESSION ||--o{ WEAKNESS : "targets (Many-to-Many)"
    STREAK ||--o{ MISSION : "supports (One-to-Many)"
```

---

## 2. Relationship Catalog

| Source Entity | Target Entity | Relationship Type | Business Rule / Description |
| :--- | :--- | :--- | :--- |
| **Student** | **Parent** | Many-to-Many | A student can be linked to multiple legal guardians; a guardian can monitor multiple students (e.g. siblings). |
| **Student** | **Streak** | One-to-One | Every active student has exactly one running consistency streak counter. |
| **Student** | **Readiness** | One-to-One | A student possesses a single, real-time readiness score and well-being state at any given moment. |
| **Student** | **Scorecard** | One-to-Many | A student has a historical timeline of periodic scorecards; only one scorecard is active at a time. |
| **Student** | **Focus Session** | One-to-Many | A student logs multiple timed study sessions over time. |
| **Student** | **Brain Dump** | One-to-Many | A student records qualitative mental and emotional reflections. |
| **Student** | **Weakness** | One-to-Many | A student tracks a list of active knowledge gaps mapped at topic/sub-topic levels. |
| **Student** | **Mission** | One-to-Many | A student receives exactly three daily actionable missions (Habit, Remediation, Prep). |
| **Student** | **Goal** | One-to-Many | A student sets and tracks custom performance and consistency milestones. |
| **Student** | **Notification** | One-to-Many | A student receives dashboard alerts and guidelines. |
| **Parent** | **Notification** | One-to-Many | A parent receives alerts, weekly reports, and action tips. |
| **Test** | **Weakness** | One-to-Many | Quiz attempts and incorrect question codes generate or escalate topic/sub-topic weakness nodes. |
| **Weakness** | **Mission** | Many-to-One | Active sub-topic weakness nodes dictate the focus of the daily "Remediation" mission. |
| **Focus Session** | **Weakness** | Many-to-Many | A student targets active weakness topics during a study session, tracking focused study durations against them. |
| **Streak** | **Mission** | One-to-Many | The active streak count is utilized by the mission engine to customize habit rewards. |
