# Component Library Product Plan

This document catalogues the reusable UI component designs, CSS conventions, and their implementation mappings for the **CNM Student Dashboard**.

---

## 1. Cards
* **Specifications**: Glassmorphic panels with 16px border-radii, `rgba(17,19,28,0.7)` background overlays, and a `backdrop-filter: blur(12px)`.
* **Reused In**: Student Dashboard widgets, Parent overview panels, settings forms, and active wizards.

---

## 2. Buttons
* **Specifications**:
  * *Primary:* Electric Indigo (`#6366f1`), glowing hover shadows, and dynamic scale animations (`transform: scale(0.98)` on click).
  * *Warning:* Sunset Coral (`#f43f5e`), used for destructive actions like deleting tasks or logging distractions.
  * *Secondary:* Glassmorphic outline buttons with transparent backdrops.
* **Reused In**: Wizards, forms, dialog modals, headers, and navigation panels.

---

## 3. Inputs
* **Specifications**: Borderless input fields with slate-colored backdrops (`#181b28`) and bottom borders. On focus, the bottom border animates to Electric Indigo with a glowing input-shadow.
* **Reused In**: Profile settings, study planner inputs, AI coach chatboxes, and wizard text areas.

---

## 4. Tables
* **Specifications**: Slate tables with sticky headers, thin boundaries, and subtle hover highlighting on row selections.
* **Reused In**: Parent reports summaries list, billing invoices history.

---

## 5. Charts
* **Specifications**: HTML5 Canvas or SVG charting components using responsive container bounds. Custom tooltips appear on cursor hover.
* **Reused In**: Telemetry analytics panels (focus times, goal progress history).

---

## 6. Progress Rings
* **Specifications**: SVG circles animated via `stroke-dasharray` and `stroke-dashoffset`.
* **Reused In**: Daily routine compliance summary widgets, parent portal monitoring circles.

---

## 7. Statistics Cards
* **Specifications**: Cards featuring large display numbers (using the **Outfit** font) and secondary percentage trend badges.
* **Reused In**: Dashboard metrics, analytics overview grids.

---

## 8. Timelines
* **Specifications**: Vertical layout lines featuring step bullet points showing timestamps, completion statuses, and checklist milestones.
* **Reused In**: Study planner daily agendas, REWIRE wizard logs.

---

## 9. Tabs
* **Specifications**: Rounded pill selectors in a horizontal flex layout. Active options highlight with a background color change.
* **Reused In**: Settings modules (Profile vs. Notifications vs. Billing), reports summaries categorizations.

---

## 10. Accordions
* **Specifications**: Expandable drawers with custom arrow icons.
* **Reused In**: FAQ pages, help logs, coach diagnostic guidelines.

---

## 11. Drawers
* **Specifications**: Off-canvas side panels sliding in from screen boundaries with dark overlay backdrops.
* **Reused In**: System notifications inbox list.

---

## 12. Dialogs (Modals)
* **Specifications**: Centered overlay modals. They blur the background and require user action to dismiss.
* **Reused In**: Parent student invites modal, session complete screens.

---

## 13. Toasts
* **Specifications**: Floating notifications that appear at screen corners and fade out automatically after 3 seconds.
* **Reused In**: Compliance alerts, successful configurations updates.

---

## 14. Skeleton Loaders
* **Specifications**: Grey shape placeholders with a looping shimmer animation.
* **Reused In**: All card elements when data is loading from the API.

---

## 15. Empty States
* **Specifications**: Centered layouts with clean vector graphics, descriptive text, and a primary action button.
* **Reused In**: Empty planners, zero inbox logs.

---

## 16. Navigation Components
* **Specifications**: Responsive menus, active hover classes, mobile hamburger triggers, and user profile badges.
* **Reused In**: App shell wrappers, header layouts.
