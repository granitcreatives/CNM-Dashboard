# CNM Student OS: Dashboard API Contract

This document defines the REST API endpoints and JSON payload structures for communication between the frontend dashboard shell and the backend services.

> [!IMPORTANT]
> **No API routes or controllers are implemented in this phase.** This document defines the future API contract that developers must follow when building controllers.

---

## Base API Configurations
* **Namespace:** `cnm-dashboard/v1`
* **Root Endpoint:** `/wp-json/cnm-dashboard/v1`
* **Authentication:** Required (Standard WordPress Cookie nonce verification or JWT bearer token).
* **Headers:**
  ```http
  X-WP-Nonce: [WordPress Nonce Token]
  Content-Type: application/json
  Accept: application/json
  ```

---

## Endpoints Catalog

### 1. GET `/dashboard/summary`
* **Description:** Retrieves the consolidated payload for all dashboard widgets.
* **Role Check:** `student`, `parent`, `administrator`
* **Success Response (200 OK):**
```json
{
  "success": true,
  "data": {
    "hero": {
      "next_mission_title": "Biochemistry Practice Set 2",
      "has_active_session": false,
      "greeting_msg": "Welcome back, Sarah. Ready to dominate today?"
    },
    "readiness": {
      "readiness_score": 82,
      "readiness_status": "optimal",
      "last_calculated_at": "2026-06-26T10:00:00Z"
    },
    "rank_projection": {
      "predicted_rank": 1420,
      "predicted_percentile": 92,
      "potential_rank": 1580,
      "potential_percentile": 98,
      "confidence_rating": 0.85
    },
    "streak": {
      "streak_count": 12,
      "streak_frozen": false,
      "freeze_cards_left": 2,
      "last_completed_at": "2026-06-25T20:15:00Z"
    },
    "missions_summary": {
      "total_missions": 5,
      "completed_missions": 2
    }
  }
}
```

---

### 2. GET `/dashboard/missions`
* **Description:** Retrieves the full daily run sheet checklist of missions.
* **Role Check:** `student`, `parent` (read-only percentages), `administrator`
* **Success Response (200 OK):**
```json
{
  "success": true,
  "data": {
    "date": "2026-06-26",
    "total_missions": 5,
    "completed_missions": 2,
    "missions_list": [
      {
        "id": 101,
        "title": "Daily Brain Dump",
        "type": "habit",
        "status": "completed",
        "duration_minutes": 5
      },
      {
        "id": 102,
        "title": "Solve 20 Math Questions",
        "type": "study_timer",
        "status": "completed",
        "duration_minutes": 45
      },
      {
        "id": 103,
        "title": "Physics Active Recall",
        "type": "review",
        "status": "pending",
        "duration_minutes": 30
      },
      {
        "id": 104,
        "title": "Analytical Writing Drill",
        "type": "study_timer",
        "status": "pending",
        "duration_minutes": 60
      },
      {
        "id": 105,
        "title": "Submit chemistry formula log",
        "type": "habit",
        "status": "pending",
        "duration_minutes": 10
      }
    ]
  }
}
```

---

### 3. POST `/dashboard/brain-dump`
* **Description:** Submits freeform text logs to clear cognitive clutter.
* **Role Check:** `student`, `administrator`
* **Request Payload:**
```json
{
  "content": "Feeling slightly overwhelmed about upcoming mock test. Need to review molecular biology formula steps first but feel like I am running out of time."
}
```
* **Success Response (200 OK):**
```json
{
  "success": true,
  "message": "Brain dump processed successfully.",
  "data": {
    "readiness_impact": 15,
    "new_readiness_score": 85,
    "logged_tasks_found": [
      "Review molecular biology formulas"
    ]
  }
}
```

---

### 4. GET `/dashboard/weaknesses`
* **Description:** Retrieves identified subject weaknesses.
* **Role Check:** `student`, `parent`, `administrator`
* **Success Response (200 OK):**
```json
{
  "success": true,
  "data": {
    "weakness_list": [
      {
        "topic_name": "Organic Chemistry (Hydrocarbons)",
        "score": 58,
        "severity_level": "critical"
      },
      {
        "topic_name": "Physics (Electromagnetism)",
        "score": 71,
        "severity_level": "warning"
      },
      {
        "topic_name": "Math (Coordinate Geometry)",
        "score": 82,
        "severity_level": "notice"
      }
    ]
  }
}
```
