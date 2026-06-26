# RISE Module Product Plan

This document serves as the UX and product blueprint for the **RISE Habit Tracker** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: A daily goal-setting and habit tracker helping students establish successful routines (e.g. morning prep, study setups, evening reflection).
* **Target User**: Students.
* **Required Permissions**: `cnm_view_student_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The viewport splits into three grid columns:
* **Section A (Progress Summary Card)**: A horizontal progress bar showing active daily habits completed (e.g., `3 / 5 Habits Done`), with a golden flame icon indicating weekly compliance rates.
* **Section B (Daily Habit Categories)**: Three cards:
  * **Morning Routine**: Morning checklist items (e.g. review study plan, pack bag).
  * **Study Habits**: Study preparation checklist items (e.g. 1 Pomodoro session completed, desk cleared).
  * **Evening Reflection**: Wind-down checklist items (e.g. log REWIRE journal, read).
* **Section C (Streak Metrics Card)**: Displays active completion streaks and records streak history.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "RISE" as active.
* **Primary Actions**:
  * **Habit Checkbox**: Toggle check bubble states. Triggers a soft sound and particles burst animation on checking.
  * **Add Custom Goal Button**: Opens a dialog to define custom daily targets.
  * **Reset Checklist Option**: Wipes active records, logging compliance statistics.

---

## 4. UI States

### Empty States
* **No Goals Added**: If all defaults are deleted or custom goals lists are empty:
  * *Visual:* Graphic showing a target board with a missing arrow.
  * *Text:* "No active RISE goals tracked. What habits do you want to build?"
  * *Action:* "Add Custom Habit" primary button.

### Loading States
* **Skeleton Lists**: Muted rectangular outlines representing category cards, text lines, and checklist check fields.

### Error States
* **Sync Alert Warning**: If checklist updates fail to save to the database:
  * *Text:* "Goal progress sync failed. Reconnecting..."

---

## 5. Future Integrations
* **Parent Collaboration**: Parents can suggest RISE goals, and award rewards when students complete them.
* **Gamification Badges**: Earn experience points (XP) for consecutive checkouts, leveling up the student avatar.
