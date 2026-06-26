# CNM Student OS: Dashboard Widgets Specifications

This document defines the functional scope, access parameters, dependencies, states, and future AI enhancements for all 10 core widgets of the CNM Student OS.

---

## 1. Hero Widget
* **Purpose:** Prompts the student with their immediate call-to-action for the day.
* **Business Objective:** Reduce decision-making latency.
* **Student Benefit:** Eliminates start-of-day friction.
* **Parent Visibility:** None (Not relevant to parents).
* **Required Data:** `next_mission_title` (string), `has_active_session` (bool), `time_since_last_login` (int).
* **Future AI Inputs:** AI recommends the next action (e.g., "Ready for physics?" or "Take a 5-minute break first").
* **Dependencies:** `MissionService`, `AnalyticsService`.
* **Empty State:** Displays "All missions complete for today. Rest up!"
* **Loading State:** Single shimmering banner card block.
* **Error State:** Banner with a recovery reload button.

---

## 2. Readiness Card
* **Purpose:** Displays the calculated cognitive energy indicator (0–100).
* **Business Objective:** Maximize study quality rather than quantity.
* **Student Benefit:** Identifies fatigue, preventing burnout.
* **Parent Visibility:** **Full** (Parents can monitor cognitive trends).
* **Required Data:** `readiness_score` (int), `readiness_status` (string), `sleep_hours` (float), `stress_decay_offset` (float).
* **Future AI Inputs:** Predicts fatigue patterns based on weekly habit trends.
* **Dependencies:** `BrainDumpService`, `REFOCUS Service`.
* **Empty State:** "Log a brain dump or sleep duration to calculate readiness."
* **Loading State:** Circular skeleton outline.
* **Error State:** Gray circular warning text: "Readiness unavailable."

---

## 3. Predicted Rank Card
* **Purpose:** Projects estimated exam outcome metrics based on diagnostic data.
* **Business Objective:** Drive engagement by connecting daily study metrics with final outcomes.
* **Student Benefit:** Continuous feedback on rank projection.
* **Parent Visibility:** **Full** (Primary KPI monitored by parents).
* **Required Data:** `predicted_rank` (int), `percentile` (int), `confidence_rating` (float).
* **Future AI Inputs:** AI analyzes performance logs to predict sub-section scoring gaps.
* **Dependencies:** `TestsService`, `AnalyticsService`.
* **Empty State:** "Complete 2 diagnostic tests to unlock rank predictions."
* **Loading State:** Two flat metric skeletons.
* **Error State:** "Data sync failure. Unable to project rank."

---

## 4. Potential Rank Card
* **Purpose:** Projects potential outcomes if the student resolves all active weaknesses.
* **Business Objective:** Encourage continued effort by showing room for growth.
* **Student Benefit:** Visualizes the benefits of focusing on weak topics.
* **Parent Visibility:** **Full** (Helps manage student academic expectations).
* **Required Data:** `potential_rank` (int), `potential_score` (int), `remediation_multiplier` (float).
* **Future AI Inputs:** Computes potential score increases by analyzing progress speed.
* **Dependencies:** `WeaknessRadarService`, `TestsService`.
* **Empty State:** "No weaknesses identified yet. Practice more to analyze!"
* **Loading State:** Double line skeleton outlines.
* **Error State:** "Unable to calculate potential."

---

## 5. Study Streak Card
* **Purpose:** Displays the consecutive count of daily study goal completions.
* **Business Objective:** Improve user retention.
* **Student Benefit:** Positive reinforcement for daily habits.
* **Parent Visibility:** **Full** (Reassures parents of daily work consistency).
* **Required Data:** `streak_count` (int), `streak_frozen` (bool), `last_completed_at` (datetime).
* **Future AI Inputs:** Suggests rest days and handles streak freezes.
* **Dependencies:** `MissionService`, `CalendarService`.
* **Empty State:** "0 Days Streak. Start today to build your streak!"
* **Loading State:** Metric box skeleton with flame icon outline.
* **Error State:** "Streak stats syncing failed."

---

## 6. Daily Missions Card
* **Purpose:** Displays the checklist run sheet of targets for the current day.
* **Business Objective:** Focus the student on immediate tasks.
* **Student Benefit:** Clear checklists to track progress.
* **Parent Visibility:** **Restricted** (Parents view only completion percentages, e.g. "4/5 complete", protecting task-level details).
* **Required Data:** `total_missions` (int), `completed_missions` (int), `missions_list` (array of objects: ID, title, status, duration).
* **Future AI Inputs:** Generates customized review schedules based on memory decay curves.
* **Dependencies:** `MissionService`, `RevisionEngine`.
* **Empty State:** "All clear! You have no missions scheduled."
* **Loading State:** Four bullet list lines shimmering.
* **Error State:** "Failed to load run sheet."

---

## 7. Brain Dump Card
* **Purpose:** A quick input panel to log mental clutter before studying.
* **Business Objective:** Promote mental wellness.
* **Student Benefit:** Reduces stress and improves focus.
* **Parent Visibility:** **None** (Content is strictly private to protect the student's personal notes).
* **Required Data:** `last_dump_completed` (datetime), `dump_count_today` (int).
* **Future AI Inputs:** Classifies logged text to extract hidden tasks or identify stress triggers.
* **Dependencies:** `BrainDumpService`.
* **Empty State:** "Ready to clear your mind? Click to dump."
* **Loading State:** Standard placeholder layout blocks.
* **Error State:** "Dump engine offline."

---

## 8. Weakness Radar Card
* **Purpose:** Flags academic topics showing knowledge decay or poor test scores.
* **Business Objective:** Direct revision to areas where it is needed most.
* **Student Benefit:** Focuses study time on difficult areas rather than easy ones.
* **Parent Visibility:** **Full** (Helps identify subjects requiring support).
* **Required Data:** `weakness_list` (array of objects: topic_name, score, severity_level).
* **Future AI Inputs:** Recommends specific review papers or practice sets based on identified weaknesses.
* **Dependencies:** `AnalyticsService`, `SolverService`.
* **Empty State:** "No academic weaknesses detected."
* **Loading State:** Circular chart skeleton representation.
* **Error State:** "Weakness map failed to load."

---

## 9. Notifications Card
* **Purpose:** Lists recent alerts (e.g., test scores, parent feedback, system logs).
* **Business Objective:** Inform the user of updates across the platform.
* **Student Benefit:** Centralized notification hub.
* **Parent Visibility:** **Restricted** (Only alerts relevant to the student's status are visible).
* **Required Data:** `notification_list` (array of objects: ID, content, level, date).
* **Future AI Inputs:** Filters notifications to show only high-priority alerts.
* **Dependencies:** `NotificationService`.
* **Empty State:** "All caught up! No notifications."
* **Loading State:** Three box templates.
* **Error State:** "Syncing notifications failed."

---

## 10. Quick Actions Card
* **Purpose:** Fast action triggers (e.g., start a timer, create a card, or adjust settings).
* **Business Objective:** Optimize workflow speed.
* **Student Benefit:** Instant access to core actions.
* **Parent Visibility:** None (Not relevant to parents).
* **Required Data:** List of active shortcut commands.
* **Future AI Inputs:** Prioritizes shortcuts based on the student's current workflow.
* **Dependencies:** `DashboardController`, `Config`.
* **Empty State:** "No shortcuts defined."
* **Loading State:** Three small inline button outlines.
* **Error State:** "Shortcuts load failed."
