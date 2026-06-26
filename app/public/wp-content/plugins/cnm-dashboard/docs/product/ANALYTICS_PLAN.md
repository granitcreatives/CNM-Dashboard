# Analytics Module Product Plan

This document serves as the UX and product blueprint for the **Telemetry & Performance Analytics** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Aggregate and display historical trends of student focus times, habit completions, and mood levels using interactive charts.
* **Target User**: Both Students (for self-reflection) and Parents/Tutors (for oversight).
* **Required Permissions**: `cnm_view_student_dashboard` or `cnm_view_parent_dashboard` capabilities.

---

## 2. Layout & Wireframe Grid
The layout features a dashboard layout:
* **Section A (Filters Header)**: Horizontal action bar containing:
  * **Timeframe Select**: Toggle buttons for "7 Days", "30 Days", "All Time".
  * **Print/Export Button**: For exporting data tables.
* **Section B (Key Statistics Cards Grid)**: Four cards:
  * **Total Focus Hours**: Accumulated Pomodoro sessions.
  * **Average Focus Ratio**: Graph showing distraction-free rates.
  * **REWIRE Compliance**: Percentage of days logged.
  * **Active Streaks**: Current streak count.
* **Section C (Charts Panel)**: Two columns:
  * **Left Column (Focus Trends Chart)**: A line chart showing focus duration per day.
  * **Right Column (Habit Completion Chart)**: A stacked bar chart showing habit compliance (Morning vs Study vs Evening).

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "Analytics" as active.
* **Primary Actions**:
  * **Time Range Toggle**: Updates chart data dynamically.
  * **Export CSV Link**: Downloads raw logs.
  * **Hover Tooltips**: Interactive chart popups showing exact values on cursor hover.

---

## 4. UI States

### Empty States
* **No Telemetry Logged**: If a new student loads the page before completing any workouts:
  * *Visual:* Graphic showing an empty line chart grid.
  * *Text:* "We are waiting for your first focus session to build graphs."
  * *Action:* "Go to Timer" link button.

### Loading States
* **Chart Skeletons**: Grid lines pulsing with a shimmer effect, hiding charts until API requests resolve.

### Error States
* **Render Error Alert**: If graphing libraries fail:
  * *Text:* "Failed to compile metrics chart. Reloading data..."

---

## 5. Future Integrations
* **Interactive Tutors Panel**: Tutors can overlay homework grades on top of focus times to study academic correlation.
* **PDF Compile Engine**: Auto-compiles these charts into emailable PDF reports.
