# REFOCUS Module Product Plan

This document serves as the UX and product blueprint for the **REFOCUS Study Timer** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: A Pomodoro-style study timer helping students track focus blocks and log distraction events to compute their "focus ratio" metrics.
* **Target User**: Students.
* **Required Permissions**: `cnm_view_student_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The viewport is centered on a single card frame:
* **Section A (The Circular Timer Dial)**: A large SVG progress circle showing time remaining (default 25 minutes) with glowing edges.
* **Section B (The Distraction Log Area)**: Located directly below the timer:
  * **"I Got Distracted" Button**: A red warning button. Tapping it increments a count of distraction events recorded during the session.
* **Section C (Session Statistics Panel)**:
  * **Daily Focus Blocks Counter**: Shows active blocks completed.
  * **Focus Ratio Percentage**: Displays focus percentage calculated as `(Actual focus time / Total session time)`.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "REFOCUS" as active.
* **Primary Actions**:
  * **Start Timer Button**: Primary Indigo button. Begins the session.
  * **Pause / Resume Button**: Suspends countdown.
  * **Log Distraction Button**: Increments count of distraction events during the session.
  * **Cancel Button**: Terminates current session, discarding data.

---

## 4. UI States

### Active Countdown State
* **Timer Active**:
  * *Visual:* Circle border animates with a glowing gradient. The browser tab title updates with the time remaining (e.g. `[24:12] REFOCUS`).

### Completion State
* **Session Complete Dialog**:
  * *Visual:* Modal overlay with success checkmarks.
  * *Text:* "Awesome job! You completed a 25-minute focus session with only 2 distractions."
  * *Action:* "Take a 5-minute break" primary button.

### Loading States
* **Skeleton Timer Dial**: A pulsing circle shape with muted loaders representing numeric times.

### Error States
* **Save Failure Warning**: If session telemetry fails to upload:
  * *Text:* "Telemetry sync failed. Saving session data locally."

---

## 5. Future Integrations
* **Browser Do-Not-Disturb Push notifications**: Triggers push alerts when sessions start or end.
* **Smart Habit triggers**: Tapping "Break Time" automatically suggests checking off a RISE habit (like stretching or drinking water).
