# CNM Mission Engine Specification

The **Mission Engine** generates a targeted, personalized checklist of daily actions ("Daily Missions") for the student. It combines habit building, weakness remediation, and exam preparation to give students an immediate path forward when they open their dashboard.

---

## 1. Core Specification Details

### Purpose
To eliminate academic procrastination and decision fatigue by auto-generating exactly three personalized daily missions tailored to the student's needs.

### Student Problem Solved
When students sit down to study, they are overwhelmed by the volume of tasks. They do not know where to start, leading to decision paralysis, anxiety, and eventually procrastination. They need a simple, prioritized list of three actions to focus on each day.

### Inputs
- **Active Weakness Nodes**: The highest priority gaps from the Weakness Radar.
- **Calendar & Deadlines**: Homework, essays, and tests due in the next 3 days from the Study Planner.
- **Habit Status**: Daily routine completion markers (REWIRE, REFOCUS, RISE).
- **Streak Data**: Current streak count and progress indicators.

### Outputs
A type-safe `MissionDTO` payload containing:
- `missions` (array): Exactly three daily tasks, each containing:
  - `missionId` (int): Unique identifier.
  - `title` (string): e.g., "Algebra Spaced Review".
  - `description` (string): e.g., "Answer 5 Algebra practice questions to clear a weakness node."
  - `category` (string): `HABIT`, `REMEDIATION`, `PREPARATION`.
  - `pointsReward` (int): Gamified points/XP value (e.g., 50 XP).
  - `isCompleted` (boolean): Active status.
- `dailyCompletionProgress` (int: 0-100): Calculated progress for the day.

### Data Sources
- `cnm_student_missions` (custom table storing daily generation logs and completion states).
- `cnm_telemetry_logs` (routine status logs).
- `cnm_study_planner_tasks` (due dates and calendar events).

### Trigger Events
1. **Daily Reset (Midnight Cron)**: Generates three new missions for the day.
2. **Action Completed**: Triggered when a student completes a focus block, logs a routine, or passes a quiz. The engine checks if the criteria for an active mission are met and marks it complete.
3. **Emergency Recalculation**: If a student is added to an exam group or a test date is shifted, the engine re-aligns the "Preparation" mission.

---

## 2. Methodology & High-Level Logic

### Calculation & Framework Approach (Recommended V1 Mission Structure)
To maximize study efficacy and reduce cognitive load, the engine implements a strict **V1 Mission Structure** as the default framework. Every night, the engine generates exactly three structured daily missions to target distinct learning vectors and eliminate decision fatigue:

1. **1 Habit Mission (The Habit Pillar)**: Encourages daily routine consistency and mental readiness.
   - *Example:* "Complete your morning REWIRE session."
2. **1 Weakness Remediation Mission (The Remediation Pillar)**: Targets the highest gravity sub-topic node identified by the Weakness Radar.
   - *Example:* "Answer 5 Algebra practice questions focusing on Factoring Method."
3. **1 Exam Preparation Mission (The Preparation Pillar)**: Focuses on upcoming assessments or milestones in the Study Planner.
   - *Example:* "Spend 15 minutes drafting your English paper outline."

*Heuristic rules:*
- If there are no active sub-topic weaknesses, the Remediation Pillar defaults to a general timed focus study block (e.g., "Complete a 25-minute focus session").
- If there are no upcoming planner deadlines, the Preparation Pillar defaults to a habit reinforcement task (e.g., "Log your evening RISE reflection").

### Alignment Index (Confidence Score)
Instead of a confidence score, the engine calculates a **Mission Alignment Index (0.0 to 1.0)**:
- Represents how closely the generated missions match the student's actual needs. If the student has upcoming exams and active weaknesses, but the system is forced to generate default focus blocks due to lack of planner data, the alignment index is low.

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Gamified Checklist**: Shown at the center of the student dashboard as an interactive checklist. Clicking checkbox assets triggers a satisfying visual glow animation and XP count increases.
- **Micro-rewards**: Completing all 3 missions unlocks a "Perfect Day" streak modifier and bonus XP.
- **Focus Elements**: Once a student selects a mission, the UI hides other dashboard elements, guiding the student to focus on that single task.

### Parent Visibility Rules
- **Parent Portal**: Shows the completion status (e.g., "Daily Progress: 2 out of 3 missions completed").
- **Positive Encouragement**: Provides constructive alerts: *"Your student completed their daily habit and review tasks. Great job encouraging their study consistency today!"*
- **No Nagging Alerts**: The parent is not sent alerts for incomplete missions until the end of the day, allowing the student independent responsibility to finish tasks on their own timeline.

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **Adaptive Task Breakdown**: Use an AI subagent to break a large planner task (e.g., "Research Term Paper") into micro-steps for the daily preparation mission based on student pace.
- **Difficulty Tuning**: Adjust mission tasks automatically based on the student's focus trends to prevent frustration.

### Dependencies
- **Weakness Radar Engine**: Supplies targeted review topics.
- **Streak Engine**: Feeds habit consistency inputs.
- **Data Collection Engine**: Confirms focus session completions.
