# CNM Predicted Rank Engine Specification

The **Predicted Rank Engine** calculates the student's current projected academic rank (e.g. Predicted Rank: AIR 8500) as the primary outcome metric. It also maps static grade books and telemetry averages to a secondary, gamified **Preparation Tier** system (e.g., Bronze, Silver, Gold, Platinum, Diamond) showing where the student is heading behaviorally.

---

## 1. Core Specification Details

### Purpose
To provide a forward-looking indicator of a student's current projected academic rank (the primary metric) by translating behavior, focus, and grades, while displaying a secondary gamified Preparation Tier (e.g., Bronze, Silver, Gold, Platinum, Diamond) as a motivational layer.

### Student Problem Solved
Traditional grade cards (A, B, C) are lagging indicators. By the time a student gets their grade card, it is too late to change the outcome. Students lack a real-time trajectory warning that lets them adjust their behavior before it is too late.

### Inputs
- **Academic Grades**: Raw percentages from current assignments, tests, and quizzes.
- **Cognitive Diagnostics**: Recent Readiness Scores.
- **Efficiency Telemetry**: Average focus ratios over the past 14 days.
- **Consistency Inputs**: Current habit streak length.
- **Knowledge Gaps**: Number of unresolved critical topics identified by the Weakness Radar.

### Outputs
A type-safe `PredictedRankDTO` payload containing:
- `predictedRank` (string): The primary outcome metric, such as a projected competitive rank or index (e.g., "AIR 8500").
- `preparationTier` (string): The secondary motivational tier (e.g., "Gold").
- `progressToNextTier` (int: 0-100): Percent progress toward the next Preparation Tier upgrade.
- `direction` (string): Trajectory vector (`UPWARD`, `STABLE`, `DECLINING`).
- `requiredActions` (array): Action items needed to advance (e.g., "Complete 2 focus sessions to unlock Gold").

### Data Sources
- `cnm_telemetry_logs` (focus sessions, habits).
- `cnm_student_achievements` (assessment logs).
- `cnm_settings` (parent/student visibility toggle parameters).

### Trigger Events
1. **New Grade Logged**: Fired when a teacher inserts a score or the student completes an in-app quiz.
2. **Weekly Baseline Recap**: A weekly cron run (Sunday at midnight) to capture and store a snapshot of the rank history for charting.
3. **Major Habit Shift**: Triggered if a student breaks a streak of 10+ days (triggers immediate trajectory downward flag).

---

## 2. Methodology & High-Level Logic

### Calculation Approach
The Predicted Rank is determined by combining the student's **academic performance baseline** with a **behavioral velocity multiplier**:
1. **Academic Baseline**: Calculated using a recency-weighted average of the student's exam and quiz scores. Newer grades count twice as much as older grades.
2. **Behavioral Velocity Multiplier**: Adjusted based on focus quality, streak consistency, and readiness metrics.
   - *Accelerators:* Having a focus ratio above 0.85 and a streak of 7+ days multiplies the baseline upward, raising the predicted rank.
   - *Decelerators:* High weakness counts (from the Weakness Radar) and low readiness pull the rank tier down, warning the student that their current trajectory is declining.

*Example Preparation Tiering Strategy (Secondary Motivational Layer):*
* **Bronze**: Baseline grades < 60% OR focus ratios < 0.40.
* **Silver**: Baseline grades 60-75% with stable consistency.
* **Gold**: Baseline grades 75-88% with a streak > 3 days.
* **Platinum**: Baseline grades 88-95% with high focus quality.
* **Diamond**: Baseline grades > 95% combined with peak habit consistency.

### Confidence Scoring
- **High Confidence (>0.8)**: High density of recent assessments (e.g. 3+ quizzes in the past 14 days).
- **Low Confidence (<0.5)**: Few recent grades. When confidence is low, the engine holds the rank at the last stable tier and lists the status as "Estimating (needs assessment data)".

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Primary Metric Priority**: The student's dashboard displays **Predicted Rank** (e.g., "Predicted Rank: AIR 8500") as the main academic output.
- **Gamified Display**: The **Preparation Tier** (e.g., "Gold") is shown alongside the rank as a secondary badge with glowing assets (similar to esports ranking badges) to motivate day-to-day routines.
- **Motivational Language**: Focuses on upward progress. Instead of showing "You are failing", it displays: *"Your current Predicted Rank is AIR 8500. Reach a Gold Preparation Tier by completing your daily REWIRE routines this week!"*
- **Milestone Goals**: Integrates with the daily planner to suggest steps for tier promotion.

### Parent Visibility Rules
- **Parent Portal**: Displays both the primary Predicted Rank, the secondary Preparation Tier, and the trajectory arrow.
- **Parent Support Actions**: Provides concrete suggestions to help parents support their student: *"Your student's Preparation Tier is shifting toward Gold. Encouraging two distraction-free study blocks this week will help lock in this progress."*

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **standardized Test Score Projection**: Correlate student rank trajectories with regional standardized exams to predict final scores.
- **Dynamic Curriculum Alignment**: Feed rank trajectories into the daily planner to auto-schedule remediation tasks.

### Dependencies
- **Readiness Engine**: Feeds core stability metrics.
- **Weakness Radar Engine**: Feeds unmastered topic counts.
- **Streak Engine**: Feeds behavioral velocity inputs.
