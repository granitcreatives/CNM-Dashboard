# CNM Weakness Radar Engine Specification

The **Weakness Radar Engine** acts as a diagnostics system that scans student activities to identify, categorize, and track knowledge gaps. It maps performance errors specifically to **topic** and **sub-topic** levels (rather than broad subject categories), ensuring study time is targeted where it is needed most to build long-term value.

---

## 1. Core Specification Details

### Purpose
To dynamically track, weight, and display a student's active knowledge gaps at the precise **topic** and **sub-topic** level. By focusing on detailed sub-concepts rather than generic subjects, the engine creates a structured review path that provides true educational intelligence.

### Student Problem Solved
Students waste hours reviewing material they already know because they do not know how to identify their exact weaknesses. When preparing for exams, they lack a clear list of what to study first, leading to unfocused review and poor study efficiency.

### Inputs
- **Quiz Performance**: Tagged question metadata (subject, topic, sub-topic, difficulty) and incorrect answers.
- **Study Rhythms**: Time spent on tasks tagged with specific topics/sub-topics during focus sessions.
- **Self-Reported Struggles**: Key phrases and topics parsed from Brain Dump logs (e.g. "struggling with fractions").
- **Time Indicators**: Unresolved weakness nodes that have not been practiced in the last 7 days.

### Outputs
A type-safe `WeaknessRadarDTO` payload containing:
- `weaknessNodes` (array): A list of active weakness items, each with:
  - `topicName` (string): The specific topic (e.g., "Quadratic Equations").
  - `subTopicName` (string): The precise sub-topic (e.g., "Factoring Method").
  - `subject` (string): The parent subject (e.g., "Mathematics").
  - `gravity` (int: 1-10): Severity score of the knowledge gap.
  - `status` (string): `IDENTIFIED`, `PRACTICING`, `RESOLVED`.
- `totalWeaknessCount` (int): Number of active gaps.
- `priorityNode` (string): The single most urgent sub-topic to review.

### Data Sources
- `cnm_telemetry_logs` (for focus session topic and sub-topic tags).
- `cnm_student_achievements` (incorrect answer codes and topic/sub-topic tags).
- `cnm_brain_dump_logs` (parsed keyword tags).

### Trigger Events
1. **Quiz Submission**: Fired immediately when an assessment with incorrect answers is submitted.
2. **Brain Dump Logged**: Fired when a student submits a Brain Dump text detailing a struggle area.
3. **Practice Mission Completed**: Fired when a user completes a daily mission that targets an active weakness node.

---

## 2. Methodology & High-Level Logic

### Calculation Approach
The engine operates strictly at the **topic** and **sub-topic** levels to target specific learning gaps. Weakness Radar nodes are generated and managed through a simple gravity scoring system:
1. **Node Creation**: When an incorrect answer is logged for a tagged sub-topic, a new node is created at that specific sub-topic level.
2. **Gravity Scoring (1-10)**: The severity ("gravity") of a node is determined by:
   - *Frequency:* How many times the student has missed questions on this topic.
   - *Difficulty:* The difficulty rating of the missed questions.
   - *Recency:* Errors logged within the last 48 hours carry higher weight.
3. **Status Progression**:
   - `IDENTIFIED`: A node with gravity > 3.
   - `PRACTICING`: The student completes a study session or mission targeting the node.
   - `RESOLVED`: The student answers 3 consecutive questions on the topic correctly.

*Heuristic rule:* If a node remains in `IDENTIFIED` status for more than 7 days without practice, its gravity increases by 1 each day (urgency escalation).

### Confidence Scoring
- **High Confidence (>0.8)**: The weakness is confirmed by multiple incorrect answers across different quizzes.
- **Low Confidence (<0.5)**: A single incorrect answer on a quiz. The node is flagged as "Tentative" and does not trigger high-priority missions until verified by further assessment data.

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Interactive Radar Map**: Shown on the dashboard as a radar-style heat map or clear checklist.
- **Empowering Actions**: Frame weaknesses as "challenges to unlock" rather than failures: *"Your Weakness Radar has detected a gap in Algebra. Complete the targeted review mission to clear this node!"*
- **Clear Goals**: Limit active visible weaknesses on the student dashboard to 3 at a time to prevent cognitive overload.

### Parent Visibility Rules
- **Parent Portal**: Displays a high-level summary of active study topics and progress (e.g. "Focus Areas: 2 Mathematics topics, 1 Science topic").
- **Action-Oriented Insights**: Provides clear guidelines for how parents can support learning or tutoring: *"Your student is currently reviewing Quadratic Equations. If they need support, this is the area to focus on during review."*
- **Strict Guardrails**: Never show individual incorrect test questions or self-deprecating notes from the student's logs. Focus strictly on academic topic summaries.

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **Automated Explanation Generation**: Feed active weakness nodes to an LLM to generate custom study sheets and conceptual summaries.
- **Custom Quiz Generation**: Generate personalized review questions targeting the student's active weakness nodes.

### Dependencies
- **Data Collection Engine**: Tracks tagged focus sessions.
- **Mission Engine**: Consumes active weakness nodes to generate custom review tasks.
