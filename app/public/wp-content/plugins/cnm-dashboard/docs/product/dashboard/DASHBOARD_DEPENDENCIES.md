# CNM Student OS: Dashboard Service Dependencies

This document maps all 10 dashboard widgets to the future backend modules, services, and databases they depend on.

---

## Dependency Matrix

Every dashboard widget functions as a consumer of data compiled by one or more future services:

| Widget Name | Primary Service | Secondary Dependencies | Underlying Database Tables (Future) |
| :--- | :--- | :--- | :--- |
| **Hero** | `MissionService` | `REFOCUSService`, `AnalyticsService` | `cnm_missions`, `cnm_focus_sessions` |
| **Readiness** | `ReadinessService` | `BrainDumpService`, `REFOCUSService` | `cnm_brain_dumps`, `cnm_sleep_logs`, `cnm_readiness_history` |
| **Predicted Rank** | `TestsService` | `AnalyticsService` | `cnm_diagnostic_scores`, `cnm_rank_predictions` |
| **Potential Rank**| `TestsService` | `WeaknessRadarService`, `AnalyticsService` | `cnm_diagnostic_scores`, `cnm_weaknesses` |
| **Study Streak** | `MissionService` | `CalendarService` | `cnm_daily_completions`, `cnm_streak_freezes` |
| **Daily Missions** | `MissionService` | `RevisionEngineService` | `cnm_missions`, `cnm_revision_schedules` |
| **Brain Dump** | `BrainDumpService` | None | `cnm_brain_dumps` |
| **Weakness Radar**| `WeaknessRadarService` | `AnalyticsService`, `SolverService` | `cnm_weaknesses`, `cnm_question_logs` |
| **Notifications** | `NotificationService` | None | `cnm_notifications` |
| **Quick Actions** | `DashboardService` | `Config` | None |

---

## Detailed Service Integrations

### 1. Readiness Calculator Dependency
* **Required Modules:**
  * **Brain Dump:** Provides text length, emotional state inputs, and completion timestamps.
  * **REFOCUS:** Provides total logged focus minutes, session success ratios, and fatigue indicators.
  * **Tests:** High-intensity sessions increase cognitive load and temporarily lower readiness.
  * **Revision Engine:** Tracks overall study workload constraints.

### 2. Weakness Radar Dependency
* **Required Modules:**
  * **Analytics:** Collects success rates for each subject category.
  * **Question Solver:** Tracks performance data (wrong answers, timing) on practice questions.
  * **Tests:** Pulls performance data from high-intensity diagnostic mock exams.

### 3. Predicted & Potential Rank Dependency
* **Required Modules:**
  * **Analytics:** Aggregates overall performance metrics.
  * **Tests:** Pulls scores from simulated exam papers.
  * **Weakness Radar:** Potential calculations subtract the estimated negative impact of unresolved weaknesses from the predicted score.

### 4. Daily Missions Dependency
* **Required Modules:**
  * **Study Planner:** Pulls tasks scheduled for the day.
  * **Revision Engine:** Schedules review tasks based on spaced repetition intervals.
  * **Missions Module:** Manages task completion states.
