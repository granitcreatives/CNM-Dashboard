# CNM Brain Dump Engine Specification

The **Brain Dump Engine** processes natural language reflections submitted by the student. It analyzes text length, emotional keywords, and self-reported difficulties to identify stress, anxiety, and learning blocks. This provides crucial context that helps personalize the student's study plan.

---

## 1. Core Specification Details

### Purpose
To capture, analyze, and track a student's cognitive and emotional state of mind through natural language entries, transforming qualitative reflections into actionable dashboard adjustments.

### Student Problem Solved
Traditional dashboards only track numbers (grades, focus hours, streak numbers). They do not understand the human side of learning. If a student is feeling overwhelmed, anxious, or burnt out, the dashboard continues to push high-intensity study recommendations, leading to frustration and disengagement. Students need a safe space to vent and have the system adapt to their current emotional capacity.

### Inputs
- **Reflection Text**: Natural language input entered during REWIRE/RISE routines or a dedicated "Brain Dump" portal.
- **Self-Reported Ratings**: 1-5 slider selections for stress, energy, and mood.
- **Session Timestamp**: Time of day the reflection was logged.

### Outputs
A type-safe `BrainDumpDTO` payload containing:
- `sentimentState` (string): `OPTIMAL`, `NEUTRAL`, `STRESSED`, `OVERWHELMED`.
- `stressIndex` (int: 1-10): Calculated intensity of stress indicators.
- `energyIndex` (int: 1-10): Calculated physical/mental energy level.
- `extractedKeywords` (array): Academic topics or stressors identified in the text (e.g. "Chemistry exam", "sleep", "procrastination").
- `adaptationTrigger` (string): Specific action to adapt the dashboard (e.g. `SHORTEN_MISSIONS`, `TRIGGER_MINDFULNESS_BREAK`).

### Data Sources
- `cnm_brain_dump_logs` (custom table storing encrypted raw text, timestamp, slider values, and parsed keyword lists).

### Trigger Events
1. **Reflection Submitted**: Fired instantly when a student clicks submit on a REWIRE or RISE reflection.
2. **Weekly Reflection Summary**: Triggered on Friday afternoons to compile mood trends.

---

## 2. Methodology & High-Level Logic

### Calculation Approach
During the initial phase, the engine uses pattern matching and heuristic rules to analyze the text entry:
1. **Keyword Mapping**: The system scans the text against a curated lookup dictionary of keywords:
   - *Stress Words:* "test", "exam", "grade", "stressed", "anxious", "scared", "fail".
   - *Fatigue Words:* "tired", "sleep", "exhausted", "late", "bored", "lazy".
   - *Struggle Words:* "don't get", "confused", "stuck", "hard", "difficult", "lost".
2. **Text Density**: Calculates the word count.
   - *Short Entries (1-5 words):* Marked as neutral unless containing strong emotion words.
   - *Long Entries (30+ words):* Amplifies the weight of detected keyword matches, indicating a higher level of reflection.
3. **Sentiment Score Aggregation**: Combine keyword flags and slider ratings to calculate the `stressIndex` and `energyIndex`.

*Heuristic Adaptation Rule:* If the `stressIndex` is >= 8 OR the sentiment state is `OVERWHELMED`, the system triggers an emergency workflow modification. It flags the Mission Engine to replace the academic preparation mission with a 5-minute breathing/reset exercise and shortens the active focus session targets.

### Confidence Scoring
- **High Confidence (>0.8)**: The entry contains 20+ words with matching keywords that align with the self-reported slider ratings.
- **Low Confidence (<0.4)**: Short entries like "good", "fine", or "." result in low confidence. The engine records a neutral sentiment state and relies on other telemetry.

---

## 3. Privacy, Transparency & Visibility Rules

### Student Visibility Rules
- **Full Personal Access**: Students can fully view their own historical raw Brain Dump text entries and reflections to encourage self-reflection.
- **Safe Space Guarantee**: The interface reassures the student that their raw text entries are completely private and will never be shared with parents, teachers, or admins.
- **Immediate Empathetic Feedback**: Displays a validation bubble: *"It sounds like you're carrying a lot of stress about your upcoming exam. We've adjusted your daily missions to focus on just one small step today."*
- **Reflection History**: Shows a simple calendar visualization of mood trends (represented by colors, not raw words) to build self-awareness.

### Parent Visibility Rules
- **Absolute Privacy Boundary**: Parents **must never** see raw Brain Dump text or personal reflections. No student text files or excerpts are ever exposed in parent-facing views or notifications.
- **Aggregated Indicators Only**: Parents may only receive high-level, synthesized behavioral indicators from the analysis:
  - **Stress Level** (e.g., "Normal", "Elevated", "Critical")
  - **Motivation Trend** (e.g., "Stable", "Declining", "Improving")
  - **Emotional Health Status** (e.g., "Optimal", "Vulnerable", "Fatigued")
- **Parent Action Guidelines**: Provide supportive, non-intrusive action guidelines instead of raw data points: *"Your student has self-reported higher stress levels this week. We recommend checking in on their exam schedule and encouraging a screen-free break."*

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **NLP Sentiment Classification**: Integrate a local transformer model to classify reflection text into fine-grained emotional categories.
- **AI Coach Context Integration**: Supply the parsed keywords and emotional state DTOs directly to the AI Coach to personalize interactive chat responses.

### Dependencies
- **Data Collection Engine**: Captures the raw text input.
- **AI Insights Engine**: Consumes sentiment indices to compile weekly reports.
