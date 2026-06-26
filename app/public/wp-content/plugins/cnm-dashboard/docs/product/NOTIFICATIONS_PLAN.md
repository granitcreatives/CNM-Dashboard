# Notifications Module Product Plan

This document serves as the UX and product blueprint for the **System Notifications Panel** screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Displays system alerts, milestone updates, streak warnings, and parent invite confirmations in a unified list.
* **Target User**: Both Students and Parents.
* **Required Permissions**: `cnm_view_student_dashboard` or `cnm_view_parent_dashboard` capabilities.

---

## 2. Layout & Wireframe Grid
Notifications are loaded in an overlay slide-out drawer:
* **Section A (Drawer Header)**: Simple top bar containing:
  * Title ("Notifications").
  * **"Mark all as read" Button**.
  * **Close Button (X)**: Slides the drawer back out of view.
* **Section B (Inbox List Stream)**: A vertical scrollable stream of notification cards:
  * **System Alert Card**: Grey border with bell icon.
  * **Streak Milestone Card**: Gold border with fire icon.
  * **Parent Invite Card**: Purple border with envelope icon.
  * **Alert Status Indicators**: A small glowing blue dot next to unread notifications, which fades when marked read.

---

## 3. Navigation & Actions
* **Trigger Hook**: Tapping the bell icon in the dashboard header slides the drawer in from the right side of the screen (`transform: translateX(0)`).
* **Primary Actions**:
  * **Mark Read Checkbox**: Clears the unread status.
  * **Delete Button (Trash Icon)**: Removes the notification item.
  * **Settings Shortcut Link**: Opens the settings notifications tab.

---

## 4. UI States

### Empty States
* **Zero Alerts**: If the notifications inbox is empty:
  * *Visual:* Graphic showing a bell resting on a cushion.
  * *Text:* "You are all caught up. No unread notifications."

### Loading States
* **List Skeletons**: Stacked row loaders showing placeholders for category icons and text rows.

### Error States
* **Fetch Timeout Alert**: If the inbox fails to load:
  * *Text:* "Failed to sync inbox. Retrying..."

---

## 5. Future Integrations
* **Real-time WebSockets**: Push instant alert notifications using standard WordPress AJAX or WebSockets without page refreshes.
* **SMS Gateway Integration**: Integrates with Twilio API to copy high-priority notifications (like subscription renewal failures or streak drops) directly to SMS alerts.
