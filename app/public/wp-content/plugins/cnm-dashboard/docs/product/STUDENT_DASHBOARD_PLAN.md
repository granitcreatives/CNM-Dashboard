# Student Dashboard Product Plan

This document serves as the UX and product blueprint for the **Student Dashboard Portal** screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Provide students with a motivating, central command center summarizing their daily streaks, progress, focus habits, and planner tasks.
* **Target User**: Students (primarily middle and high school students, ages 11–18).
* **Required Permissions**: `cnm_view_student_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The viewport uses a responsive CSS Grid with a radial background gradient glow:
* **Section A (Greeting Hero)**: Full-width banner greeting the student dynamically.
* **Section B (Daily Telemetry Grid)**: Three columns on desktop, stacking on mobile:
  * **Streak Tracker Card**: Amber-glowing active streak count.
  * **Routines Progress Ring**: Circle SVG animating active percentage of daily habits (REWIRE, REFOCUS, RISE).
  * **Focus Score Card**: Teal-glowing average distraction-free ratio.
* **Section C (Split Panel)**: Two columns:
  * **Left Column (Study Planner Checklist)**: Compact lists of due tasks.
  * **Right Column (AI Advisor Prompt Card)**: Micro chatbot helper widget.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "Dashboard" as active.
* **Primary Actions**:
  * **Start Daily Routine Button**: Primary Electric Indigo button in the hero card. Launches the REWIRE exercise flow.
  * **Complete Task Checkbox**: Interactive check bubbles next to planner tasks.
  * **Quick AI Chat Input**: Input field at the bottom of the AI Advisor widget to trigger conversation threads.

---

## 4. UI States

### Empty States
* **No Tasks Left**: Rendered inside the Study Planner checklist if all tasks are complete:
  * *Visual:* Graphic showing a checkbox and a green checkmark.
  * *Text:* "You are all caught up! Time to do a focus session or take a break."
  * *Action:* "Add Task" button.

### Loading States
* **Skeleton Loaders**: Multi-layered gray gradient rectangles animating with a pulsing blur effect (`@keyframes pulse`) representing card headers, text blocks, and the progress ring circle outline.

### Error States
* **Soft Error Banner**: If API requests fail to fetch metrics:
  * *Visual:* Soft red card border with a warning icon.
  * *Text:* "Unable to load telemetry. Please verify your connection."
  * *Action:* "Retry Loading" primary text button.

---

## 5. Future Integrations
* **Mobile Sync**: Syncs streak counts to Apple Health or Android Fit API routines.
* **Badges System**: Integrates with a gamified achievements engine to unlock badge assets as streaks reach milestones (7, 30, 100 days).
