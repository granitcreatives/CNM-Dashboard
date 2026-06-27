# Brain Dump Entity

The **Brain Dump Entity** represents a qualitative reflection entry logged by the student, containing self-reported emotional ratings (stress, energy, focus) and a natural language text reflection.

---

## 1. Purpose
To provide a qualitative emotional outlet for the student. It translates written reflections into quantitative diagnostics (sentiment states, stress indices), allowing the system to customize study plans and recommend pacing adjustments.

---

## 2. Ownership
The entity is created and owned exclusively by the student. The student retains full control over their reflections.

---

## 3. Visibility Rules
- **Student**: Full visibility. The student has complete access to their historical raw reflection text logs via a personal calendar view.
- **Parent**: Strictly restricted. **Parents must never see raw Brain Dump text.** No personal reflection details are exposed. Parents only receive aggregated indicators:
  - **Stress Level** (e.g. "Elevated")
  - **Motivation Trend** (e.g. "Stable")
  - **Emotional Health Status** (e.g. "Optimal")
- **Admin / System**: System processes the text locally to extract keywords and sentiment indices. Raw text is locked and secured.

---

## 4. Lifecycle
- **Draft**: The student is actively writing the reflection on the screen.
- **Submitted**: The reflection has been saved, processed by the diagnostic parser, and locked.
- **Archived**: Older entries preserved in history for student-only review.

---

## 5. Relationships
- **Student**: Has a *Many-to-One* relationship (a Student logs many Brain Dumps over time).
- **Readiness**: Directly influences the cognitive capacity parameters of the active Readiness Entity.
- **AI Insights**: Provides aggregated sentiment context used to generate week-end advice.

---

## 6. Creation Events
- **Routine Submission**: Instantiated when a student completes and submits a daily REWIRE or RISE routine.

---

## 7. Update Events
- **Immutable**: Once submitted, the Brain Dump Entity is locked and cannot be updated. This ensures the integrity of emotional history tracking.

---

## 8. Deletion Rules
- **Student Purge**: The student can request to delete a historical reflection entry. Doing so permanently purges the raw text from the system. Aggregated, anonymized metadata (e.g., "Student had 1 elevated stress log on Tuesday") may be retained for scorecard statistics.

---

## 9. Privacy Rules
- **The Absolute Privacy Boundary**: This entity enforces the primary trust boundary of the platform. Raw text reflections must be stored securely (e.g. encrypted) and are shielded from parent and tutor portals under all circumstances.

---

## 10. Future Expansion Opportunities
- **AI Coach Context**: Feed active sentiment tags and extracted keywords directly into the AI Coach conversational memory, allowing the AI to offer highly empathetic study advice during chat sessions.
