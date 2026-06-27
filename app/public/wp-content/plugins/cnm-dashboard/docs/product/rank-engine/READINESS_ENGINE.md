# CNM Readiness Engine Specification

The **Readiness Engine** calculates the student's real-time cognitive and academic readiness score (0-100), serving as a core health-check indicator. It evaluates habits, focus metrics, test performances, and emotional indicators to help the student know if they are prepared for academic success or heading toward burnout.

---

## 1. Core Specification Details

### Purpose
To synthesize a singular, actionable **Readiness Score (0-100)** that acts as a real-time pulse of a student's capacity to absorb new material and perform under exam pressure.

### Student Problem Solved
Students suffer from test anxiety, imposter syndrome, and burnout. They often do not know if their study habits are working or when they should stop studying and rest, leading to inefficient late-night cramming.

### Inputs
- **Academic Inputs**: Score percentages from recent quizzes and assignments.
- **Habit/Consistency Inputs**: Daily routines completion status (REWIRE, REFOCUS, RISE).
- **Focus Telemetry**: The ratio of distraction-free study time to total study time from focus sessions.
- **Psychological Indicators**: Energy and stress scores self-reported during daily check-ins.
- **Time Inputs**: Days remaining until the next scheduled exam or major milestone.

### Outputs
A type-safe `ReadinessDTO` payload containing:
- `score` (int: 0-100): The aggregated readiness index.
- `state` (string): Descriptive tier label (`OPTIMAL`, `STEADY`, `VULNERABLE`, `FATIGUED`).
- `drivers` (array): Key positive/negative metrics driving the score (e.g., "+High Focus Ratio", "-Missed Morning Routines").
- `actionMessage` (string): Direct recommendation (e.g., "Focus on review today, sleep 8+ hours").

### Data Sources
- `cnm_telemetry_logs` (for focus logs, habit logs).
- `cnm_brain_dump_logs` (for self-reported stress/energy scores).
- `cnm_student_achievements` & custom course tables (for assessment results).

### Trigger Events
1. **Focus Session Completed**: Recalculates immediately on completion of a timed study block.
2. **Routine Logging**: Fired when a student completes a REWIRE or RISE activity.
3. **Assessment Submitted**: Triggered when a new quiz grade is posted.
4. **Scheduled Cron**: A nightly run (1:00 AM) to decay scores for idle days.

---

## 2. Methodology & High-Level Logic

### Calculation Approach
The Readiness Score is structured as a composite index across three weighted dimensions:
1. **Cognitive Capacity (35%)**: Focus ratios, self-reported energy, and stress indices. High stress and low focus reduce this bucket.
2. **Habit Consistency (35%)**: Historical adherence to the daily routines over a 7-day moving window.
3. **Academic Mastery (30%)**: Recency-weighted average of quiz scores and completed prep tasks.

*Heuristic rules:*
- A severe drop in self-reported energy or a spike in stress applies a "burnout cap" that limits the maximum possible Readiness Score to 60, encouraging rest.
- Missing consecutive daily routines triggers a consistency decay rate of 5% per day.

### Confidence Scoring
A confidence score (0.0 to 1.0) accompanies the Readiness Score to denote data reliability:
- **High Confidence (>0.8)**: The student has logged focus sessions, completed routines, and taken a quiz in the last 4 days.
- **Low Confidence (<0.4)**: Sparse telemetry. The system defaults the score to 50 (neutral) and displays a prompt: *"Need more logs to calculate accurate readiness."*

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Dashboard Widget**: Shown as a premium gauge with glowing colors reflecting the state (Green for Optimal, Amber for Vulnerable, Soft Red for Fatigued).
- **Details Panel**: Displays the positive/negative drivers. Focuses on encouraging language: *"Your focus is excellent! A little more sleep will push you to Optimal."*
- **Actionable Steps**: Always pair low readiness with a small, high-impact mission (e.g., "Clear 1 small task").

### Parent Visibility Rules
- **Parent Portal**: Displays the state (`Optimal`, `Steady`, `Vulnerable`, `Fatigued`) and a weekly summary trend (e.g., "Improving", "Declining").
- **Privacy Protections**: Raw stress/energy answers and brain dump text are **never** exposed to parents. Only the aggregated state and action steps are visible: *"Your student is showing signs of academic fatigue. We recommend encouraging a light study day."*

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **Predictive Burnout Modeling**: Train a light model to spot patterns of focus decline and stress spikes preceding sharp academic drops.
- **Dynamic Weight Adjustments**: Adjust calculations automatically based on historical correlation between a student's focus telemetry and actual quiz scores.

### Dependencies
- **Data Collection Engine**: Feeds raw focus telemetry and habit event logs.
- **Brain Dump Engine**: Analyzes stress and energy metrics.
- **Streak Engine**: Feeds habit consistency inputs.
