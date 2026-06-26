# CNM Student OS: Dashboard Implementation Roadmap

This document outlines the phased development path, validation testing cycles, and deployment checkpoints for the main dashboard orchestration layers.

---

## Phased Development Path

```mermaid
graph TD
    UI[Milestone 1: Dashboard UI Shell <br> HTML/CSS/JS Templates] -->
    Orch[Milestone 2: Aggregator Core <br> DashboardService & API Contracts] -->
    Brain[Milestone 3: Brain Dump Module <br> Loggers & Stress Metrics] -->
    Ready[Milestone 4: Readiness Engine <br> Dynamic Math Calculations] -->
    Miss[Milestone 5: Mission & Streak Modules <br> Checklists & Timezone Midnight Rules] -->
    Radar[Milestone 6: Weakness Radar <br> Analytics Category Parsers] -->
    Notif[Milestone 7: Real-time Notifications <br> Event Hooks & Badges] -->
    Test[Milestone 8: Verification & QA <br> Mock Testing Suite] -->
    Prod[Milestone 9: Production Launch <br> Client Activation]
```

---

## Detailed Milestone Descriptions

### Milestone 1: Dashboard UI Shell (Completed)
* **Goal:** Create the visual foundation using the matte-black design system.
* **Deliverables:** Reusable layout frame, sidebar navigation with SVGs, and responsive styles in `assets/css/app.css` and `assets/js/app.js`.

### Milestone 2: Aggregator Core (API Layer)
* **Goal:** Set up the JSON communication endpoints and data composition service.
* **Tasks:**
  * Build the REST controller `CNM\Dashboard\API\DashboardController` mapping endpoints.
  * Implement the central `CNM\Dashboard\Services\DashboardService` orchestrator class.
  * Create mock data generators to simulate connected services.

### Milestone 3: Brain Dump Module
* **Goal:** Build the text logging module.
* **Tasks:**
  * Create the `cnm_brain_dumps` database migration schema.
  * Implement the submission API `/dashboard/brain-dump` for text entry.
  * Code basic text parsing classes to extract tasks.

### Milestone 4: Readiness Engine
* **Goal:** Calculate cognitive preparedness scores based on student logs.
* **Tasks:**
  * Write the `CNM\Dashboard\Services\ReadinessService` logic.
  * Build calculation algorithms checking sleep parameters and dump logs.
  * Connect readiness calculations to trigger re-renders on the dashboard.

### Milestone 5: Daily Missions & Streaks Engine
* **Goal:** Manage checklist items and user engagement streaks.
* **Tasks:**
  * Code the `cnm_missions` database schema.
  * Build the `MissionService` to track task status.
  * Code the daily midnight cron checks to verify streaks and consume freeze cards.

### Milestone 6: Weakness Radar Integration
* **Goal:** Track difficult topics based on practice results.
* **Tasks:**
  * Create the `cnm_weaknesses` database table.
  * Build parsing logic in `AnalyticsService` to flag sub-70% categories on tests.
  * Wire the Weakness Radar card to retrieve active weaknesses from the database.

### Milestone 7: Notifications Engine
* **Goal:** Dispatch and manage real-time alerts.
* **Tasks:**
  * Code the notifications database table and register event listeners.
  * Connect events like `cnm.streak.broken` or `cnm.weakness.discovered` to trigger notifications.
  * Build the REST APIs to retrieve and dismiss notifications.

### Milestone 8: Verification & QA
* **Goal:** Perform full integration testing.
* **Tasks:**
  * Run automated unit tests against the `ReadinessService` and `MissionService` calculations.
  * Verify user permissions (making sure parents cannot view brain dump logs).
  * Validate performance metrics and loading speeds under simulated network delays.

### Milestone 9: Production Launch
* **Goal:** Deploy the dashboard for active student use.
* **Tasks:**
  * Run database migration scripts in the production environment.
  * Verify standard user onboarding flows.
  * Activate user analytical telemetry logs.
