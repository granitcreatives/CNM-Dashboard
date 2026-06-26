# CNM Student OS: Dashboard Logical Data Model

This document outlines the logical schemas, data fields, validations, and ownership models for every dashboard widget.

---

## 1. Hero Widget Schema
* **Payload Structure:** `StudentHeroPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `next_mission_title` | string | `max: 120` chars | `MissionModule` | Realtime on update | `MissionService` |
| `has_active_session` | boolean | `true / false` | `REFOCUSModule` | Realtime on event | `REFOCUSService` |
| `greeting_msg` | string | `max: 200` chars | `DashboardModule` | On user session load | `DashboardService` |

---

## 2. Readiness Card Schema
* **Payload Structure:** `StudentReadinessPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `readiness_score` | integer | `0` to `100` | `ReadinessModule` | On login & data logs | `ReadinessService` |
| `readiness_status` | string | `optimal`, `normal`, `fatigued` | `ReadinessModule` | Dynamic evaluation | `ReadinessService` |
| `last_calculated_at`| datetime | Valid ISO timestamp | `ReadinessModule` | Dynamic evaluation | `ReadinessService` |

---

## 3. Predicted Rank Card Schema
* **Payload Structure:** `PredictedRankPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `predicted_rank` | integer | `>= 1` | `TestsModule` | Daily calculations | `TestsService` |
| `percentile` | integer | `0` to `100` | `TestsModule` | Daily calculations | `TestsService` |
| `confidence_rating` | float | `0.0` to `1.0` | `TestsModule` | Daily calculations | `TestsService` |

---

## 4. Potential Rank Card Schema
* **Payload Structure:** `PotentialRankPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `potential_rank` | integer | `>= 1` | `TestsModule` | On weakness discovery | `TestsService` |
| `potential_percentile`| integer | `0` to `100` | `TestsModule` | On weakness discovery | `TestsService` |

---

## 5. Study Streak Card Schema
* **Payload Structure:** `StudyStreakPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `streak_count` | integer | `>= 0` | `MissionsModule` | Daily evaluation | `MissionService` |
| `streak_frozen` | boolean | `true / false` | `MissionsModule` | Daily evaluation | `MissionService` |
| `freeze_cards_left` | integer | `0` to `5` | `MissionsModule` | Daily evaluation | `MissionService` |
| `last_completed_at` | datetime | Valid ISO timestamp | `MissionsModule` | Realtime on execution | `MissionService` |

---

## 6. Daily Missions Card Schema
* **Payload Structure:** `DailyMissionsPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `total_missions` | integer | `>= 0` | `MissionsModule` | On day schedule load | `MissionService` |
| `completed_missions`| integer | `<= total_missions` | `MissionsModule` | Realtime on execution | `MissionService` |
| `missions_list` | array | Collection of `Mission` objects | `MissionsModule` | Realtime on update | `MissionService` |

### Nested `Mission` Object Properties
```json
{
  "id": "integer",
  "title": "string (max 100)",
  "type": "string (study_timer, test, review, habit)",
  "status": "string (pending, in_progress, completed, expired)"
}
```

---

## 7. Brain Dump Card Schema
* **Payload Structure:** `BrainDumpPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `last_dump_completed`| datetime | Valid ISO timestamp | `BrainDumpModule` | Realtime on submit | `BrainDumpService` |
| `dump_count_today` | integer | `>= 0` | `BrainDumpModule` | Realtime on submit | `BrainDumpService` |

---

## 8. Weakness Radar Card Schema
* **Payload Structure:** `WeaknessRadarPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `weakness_list` | array | Collection of `Weakness` objects | `AnalyticsModule` | On diagnostic tests | `AnalyticsService` |

### Nested `Weakness` Object Properties
```json
{
  "topic_name": "string (max 100)",
  "score": "integer (0 to 100)",
  "severity_level": "string (critical, warning, notice)"
}
```

---

## 9. Notifications Card Schema
* **Payload Structure:** `NotificationsPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `notification_list` | array | Collection of `Notification` objects | `NotificationModule` | Realtime on event | `NotificationService` |

### Nested `Notification` Object Properties
```json
{
  "id": "integer",
  "content": "string (max 250)",
  "level": "string (info, warning, success, alert)",
  "is_read": "boolean",
  "created_at": "datetime"
}
```

---

## 10. Quick Actions Card Schema
* **Payload Structure:** `QuickActionsPayload`

| Field | Data Type | Validation / Range | Source Module | Update Frequency | Ownership |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `shortcuts` | array | Collection of `Shortcut` objects | `DashboardModule` | Static config | `DashboardService` |

### Nested `Shortcut` Object Properties
```json
{
  "label": "string",
  "action_code": "string (url hash link or trigger hook)",
  "key_combination": "string"
}
```
