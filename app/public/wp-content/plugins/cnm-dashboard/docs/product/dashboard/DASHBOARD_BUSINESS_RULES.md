# CNM Student OS: Dashboard Business Rules

This document specifies the logical behavior rules and lifecycle triggers for key dashboard operations.

---

## 1. Cognitive Readiness Mechanics

* **Root Purpose:** Assess whether the student has the cognitive capacity to study effectively.
* **Calculation Triggers:**
  * Evaluated automatically when the user first logs in for the day.
  * Re-evaluated whenever a new `Brain Dump` entry is completed.
  * Re-evaluated when a study timer completes or diagnostic test results are submitted.
* **Rules of Behavior:**
  * **Sleep Input:** Sleep durations below 7 hours impose a score penalty. Sleep durations above 9 hours are capped for score calculation.
  * **Stress Decay:** Each Brain Dump entry completed decreases the stress offset coefficient, improving the overall readiness score.
  * **Zen Lockout Recommendation:** If the readiness score falls below `50` (Fatigued status), the dashboard must display a prominent warning and suggest the student perform a Brain Dump or take a rest before launching new study blocks.

---

## 2. Study Streak Logic

* **Root Purpose:** Incentivize consistent daily engagement using behavioral reward loops.
* **Daily Goal Criteria:**
  * A day's streak progress is satisfied only when all **Core Daily Missions** (defined in the schedule) are marked as `completed`.
* **Rules of Behavior:**
  * **Midnight Rule:** The student has until 11:59:59 PM in their configured local timezone to satisfy all daily missions before the streak resets.
  * **Freeze Cards:**
    * A student can store up to a maximum of `3` active "Streak Freeze Cards".
    * If the midnight evaluation occurs and the core missions are incomplete, the system checks if a Freeze Card is available.
    * If available, a Freeze Card is consumed. The streak count is preserved, and the parent is notified.
    * If no cards are available, the streak resets to `0` and a "Streak Reset" event is fired.

---

## 3. Mission Expiration and Rollover

* **Root Purpose:** Manage task schedules without letting backlog item clutter cause cognitive fatigue.
* **Rules of Behavior:**
  * **No Automatic Rollover:** Unfinished daily missions do not roll over to the next day by default. They expire at midnight. This prevents students from waking up to an overwhelming backlog.
  * **Missed Missions Log:** Expired missions are logged in the historical archives to help calculate general compliance scores.
  * **Manual Rescheduling:** Students can manually move an expired mission to the current day's active schedule, which flags the task with a "Rescheduled" visual tag.

---

## 4. Notifications Engine

* **Root Purpose:** Deliver real-time alerts without causing distraction during focus states.
* **Rules of Behavior:**
  * **Priority Matrix:** Alerts must classify into priority levels:
    * `Alert` (High): E.g., Streak freezes triggered, direct parent messages. Displayed as a blocking banner.
    * `Warning` (Medium): E.g., Expiring daily missions. Shown in navbar badges.
    * `Info` (Low): E.g., Generic compliance reports generated.
  * **Focus Lockout:** When a student is inside an active focus timer state, notifications are muted and queued to display after the session ends.

---

## 5. Predicted and Potential Rank Calculators

* **Root Purpose:** Provide feedback on target score projections.
* **Rules of Behavior:**
  * **Data Minimums:** The rank algorithms will not run until at least `2` diagnostic test scores are logged.
  * **Decay Rule:** If no new tests are logged within 14 days, the algorithm's confidence level drops, and the Predicted Rank begins to show a downward decay slope to encourage the student to take a new diagnostic test.
  * **Potential Rank Range:** The Potential Rank represents the user's best possible score if all outstanding weaknesses are resolved. It is always equal to or better than the Predicted Rank.
