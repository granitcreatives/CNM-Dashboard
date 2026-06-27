# CNM Streak Engine Specification

The **Streak Engine** calculates and manages the student's daily engagement streaks. It monitors routine completion and study sessions to incentivize daily learning habits while integrating grace parameters to prevent discouragement.

---

## 1. Core Specification Details

### Purpose
To build positive long-term learning habits by tracking consecutive days of study activity, rewarding progress, and offering "Streak Freezes" to protect momentum.

### Student Problem Solved
Habit formation is fragile. When a student builds a streak of 10 or 15 days and then misses a single day (due to illness, weekend rest, or busy schedules), their streak resets to zero. This "all-or-nothing" reset is highly discouraging, often leading the student to abandon the habit completely.

### Inputs
- **Daily Activities**: Completed REWIRE, REFOCUS, or RISE logs.
- **Focus Telemetry**: Timed study blocks completed.
- **Calendar Data**: Identification of weekends or scheduled school holidays.
- **Streak Status**: Active count, freeze state, and available streak freeze tokens.

### Outputs
A type-safe `StreakDTO` payload containing:
- `currentStreak` (int): Number of consecutive active days.
- `streakState` (string): `ACTIVE`, `FROZEN`, `BROKEN`.
- `availableFreezes` (int: 0-3): Number of freeze tokens the student possesses.
- `daysToNextMilestone` (int): Days required to reach the next achievement level (e.g., 7, 30, 100 days).
- `weeklyCompletionMap` (array): Boolean status for the last 7 days.

### Data Sources
- `cnm_telemetry_logs` (habit logs).
- `cnm_student_achievements` (earned streak freeze tokens).

### Trigger Events
1. **First Action of the Day**: Increments or reactivates the streak when the first habit or study session is logged.
2. **Nightly Expiration Check (11:59 PM Cron)**: Evaluates if the student completed an activity.
   - *If yes:* Maintains active state.
   - *If no:* Checks for available freeze tokens. If available, consumes one and freezes the streak. If none, resets the streak.

---

## 2. Methodology & High-Level Logic

### Calculation Approach
A day is counted as active if the student performs at least **one** of the following core actions:
1. Logs a morning REWIRE exercise.
2. Completes a focus session of at least 15 minutes.
3. Logs an evening RISE reflection.

*Heuristic rules & Grace Parameters:*
- **Streak Freeze Tokens**: Students earn 1 Streak Freeze token for every 7-day streak milestone completed (capped at 3 maximum).
- **Proactive Protection**: If the student has not logged an activity by 8:00 PM, the system triggers a warning notification. If the day ends without activity, a token is automatically consumed to "freeze" the streak at its current count.

### Alternative Approach under Evaluation (Meaningful Study Day Model)
For future validation, the system is designed to evaluate a **Meaningful Study Day Model** to track weekend consistency more dynamically instead of relying on a simple automatic exemption toggle:
- Under this model, weekend consistency is actively tracked. A short but productive weekend study session counts toward the streak if it meets two criteria:
  1. **Minimum Focus Duration**: The student completes a timed focus session $\ge$ a minimum threshold (e.g., 15 minutes).
  2. **Academic Value Action**: The student completes at least one high-value academic action (e.g., clearing a Weakness Radar node, submitting a quiz, or marking a high-priority planner task complete).
- This model rewards active effort on weekends while maintaining healthy pacing guidelines.

### Data Verification (Confidence Score)
Since streaks are based on concrete database records, this calculation is deterministic. The **Data Integrity Index** is set to 1.0 if the time stamps match server records, and decays only if local offline cache syncing errors are detected.

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Visual Highlight**: Displayed on the student dashboard as an amber-glowing flame counter. Reaching a milestone (e.g., 7 days) triggers a celebration animation.
- **Freeze Indicators**: Shield icons represent available streak freezes. When a freeze is active, the flame turns to a blue "ice-flame" design, showing the streak is protected.
- **Motivational Reminders**: Prompts focus on preservation: *"Your 12-day streak is frozen today. Log a study block tomorrow to keep the flame burning!"*

### Parent Visibility Rules
- **Parent Portal**: Displays the active streak count and weekly activity patterns.
- **Supportive Insights**: Encourages parents to praise effort rather than perfection: *"Your student has maintained their habit streak for 14 days! They used a freeze token on Tuesday to rest, which is a great practice for healthy pacing."*
- **Notifications**: Alerts parents when a streak milestone is reached so they can celebrate the achievement.

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **Risk Assessment**: Train a simple predictive model on historical telemetry to identify when a student is at risk of breaking their streak (e.g., three consecutive late-evening logins).
- **Custom Encouragement**: Trigger context-specific notifications when a streak is frozen to motivate return.

### Dependencies
- **Data Collection Engine**: Tracks the timestamped log completions.
- **Mission Engine**: Consumes streak stats to generate daily habit missions.
