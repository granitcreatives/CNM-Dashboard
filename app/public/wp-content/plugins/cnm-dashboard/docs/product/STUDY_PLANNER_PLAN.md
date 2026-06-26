# Study Planner Module Product Plan

This document serves as the UX and product blueprint for the **Interactive Study Planner** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Allows students to log homework assignments, schedule exam prep times, estimate task durations, and tag tasks by subject.
* **Target User**: Students.
* **Required Permissions**: `cnm_view_student_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The viewport uses a split two-column design:
* **Section A (Task Input Panel - Left Column)**: A card containing form fields for:
  * Task Title.
  * Subject Tag (Dropdown selection - e.g., Math, Science, History).
  * Estimated Duration (Input slider for minutes).
  * Due Date (Date/Time picker).
  * **"Add to Planner" Button**.
* **Section B (Planner Agenda - Right Column)**: Scrollable list of scheduled items sorted chronologically:
  * **Overdue Section**: Highlighted in Sunset Coral.
  * **Today's Agenda**: Color-coded task tags with interactive checkboxes.
  * **Upcoming Schedule**: Grouped by future dates.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "Dashboard" (nested shortcut) or "Study Planner" (if standalone link is added) as active.
* **Primary Actions**:
  * **Complete Toggle Checkbox**: Marks task as completed, launching a task-completion animation.
  * **Delete Button**: Wipes task item.
  * **Subject Filter Toggles**: Horizontal scroll array of subject tags to filter lists.

---

## 4. UI States

### Empty States
* **Agenda Empty**: If no tasks exist for selected ranges:
  * *Visual:* Graphic showing a blank clipboard.
  * *Text:* "Your study agenda is empty. Schedule your first study task!"
  * *Action:* Focuses target cursor onto the Task Title input.

### Loading States
* **Task Skeletons**: Stacked row loaders representing checkboxes, subject badges, and date labels.

---

## 5. Future Integrations
* **Calendar Sync**: Automatically syncs study tasks to Google Calendar or Outlook Calendar using standard ICS/iCal exports.
* **Automated Study Prompts**: If an exam is scheduled, the AI Coach suggesting creating focus blocks leading up to the due date.
