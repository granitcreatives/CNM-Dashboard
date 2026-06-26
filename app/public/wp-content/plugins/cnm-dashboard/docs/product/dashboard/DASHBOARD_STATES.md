# CNM Student OS: Dashboard UI States

This document specifies the expected UI layouts, loading states, and recovery behaviors for all states of the dashboard shell.

---

## 1. Loading State
* **Visual Presentation:** 
  * Displays a full-screen shimmering skeleton loader using the `--cnm-skeleton` animation tokens.
  * All layout metrics (sidebar shape, topbar search shape, statistics tiles, daily checklists lines) remain visible but flat, replaced by gray boxes.
* **Transition Trigger:** Active when the view is waiting for GET requests (such as `/dashboard/summary` or `/dashboard/missions`) to complete.

---

## 2. Empty State
* **Visual Presentation:** 
  * Cards display centered illustrations, secondary descriptions, and gold action buttons.
  * Example (Missions): "All missions complete for today. Excellent consistency! [Take a Break Button]"
* **Transition Trigger:** API loads successfully but returns an empty data array (`[]` or `null`).

---

## 3. First Login (Onboarding State)
* **Visual Presentation:** 
  * A full-page overlay tutorial introducing the sidebar menus and metrics widgets.
  * A clear primary gold button: `Create Your First Daily Mission`.
* **Transition Trigger:** Evaluated when the student's database metadata shows `has_completed_onboarding = false`.

---

## 4. Offline State
* **Visual Presentation:** 
  * A small warning bar appears at the top of the viewport: `Offline Mode - Displaying cached data`.
  * Interactive action buttons (e.g. submit brain dump) are disabled, displaying a tooltipped lock.
* **Transition Trigger:** Detected via browser event `window.addEventListener('offline')`.

---

## 5. Syncing State
* **Visual Presentation:** 
  * A micro spinner rotates next to the search bar in the Top Navbar.
  * Card stats display a subtle pulsing fade while refreshing values.
* **Transition Trigger:** Executing background fetch synchronization calls.

---

## 6. Error State
* **Visual Presentation:** 
  * Cards display a warning message: `Syncing failed. Tap to retry`.
  * Includes a reload button using primary gold styling.
* **Transition Trigger:** REST API returns status codes `500`, `502`, `503`, or connection timeouts occur.

---

## 7. Success State
* **Visual Presentation:** 
  * Triggers a sliding toast notification from the right side of the screen with a progress timer bar.
  * E.g. "Mission Completed! +10 readiness points."
* **Transition Trigger:** API POST returns `success: true`.

---

## 8. Premium Locked State
* **Visual Presentation:** 
  * Select cards (e.g., predicted rank or AI advisor coach logs) are overlayed with a dark container and a gold badge: `Unlock Premium OS`.
  * Displays a primary upgrade button redirecting to checkout.
* **Transition Trigger:** Evaluated user licensing data returns `is_premium = false`.

---

## 9. Returning Student vs. New Student States
* **New Student State:**
  * Displays a large guide card prompting the student to execute their first diagnostic test to establish rank baselines.
* **Returning Student State:**
  * Displays a greeting banner summarizing their streak count and recent progress compared to the previous week.
