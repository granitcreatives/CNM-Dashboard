# Parent Dashboard Product Plan

This document serves as the UX and product blueprint for the **Parent Dashboard Portal** screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Provide parents with diagnostic oversight of linked student streaks, cognitive progress metrics, and handle billing details.
* **Target User**: Parents, guardians, and academic coaches/tutors.
* **Required Permissions**: `cnm_view_parent_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The viewport uses a split responsive CSS grid:
* **Section A (Active Student Selector)**: A horizontal scrolling slider of profiles (`.cnm-student-pill`) allowing parents to toggle views between multiple linked students.
* **Section B (Aggregated Stats Card)**: Grid panels showing:
  * **Streak Status**: Mirroring active student streaks.
  * **Module Completion Card**: Weekly routines completion statistics.
  * **Focus Telemetry Card**: Distraction trends graphs.
* **Section C (Subscription & Actions)**: 
  * **Left Column (Student Invite Manager)**: Invitation logs and code generations.
  * **Right Column (Billing Meta Card)**: Subscription tier statuses (e.g. Free, Premium) and renewal schedules.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "Dashboard" as active.
* **Primary Actions**:
  * **Invite Student Button**: Triggers a modal popup overlay to send an invitation email.
  * **Download PDF Report Button**: Generates a compiled document detailing the active student's metrics.
  * **Upgrade Tier Link**: Redirects user to Stripe customer portals.

---

## 4. UI States

### Empty States
* **No Students Linked**: If a parent account has no linked student profiles:
  * *Visual:* Graphic showing an envelope and a plus icon.
  * *Text:* "You haven't linked any student profiles to your parent account yet."
  * *Action:* "Invite Student" primary button.

### Loading States
* **Skeleton Cards**: Shimmering grey boxes representing avatar selector bubbles, statistics counters, and profile details.

### Error States
* **Alert Card**: If student stats fail to load:
  * *Visual:* Soft red card border with a warning icon.
  * *Text:* "Unable to load student metrics. Please verify permissions."
  * *Action:* "Try Again" reload action.

---

## 5. Future Integrations
* **Tutor Delegation**: Parents can delegate read-only access to academic tutors/coaches.
* **Alert Notifications**: Dispatches automated email alerts if student streaks drop.
