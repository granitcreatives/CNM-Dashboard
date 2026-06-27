# Readiness Entity

The **Readiness Entity** represents the real-time cognitive and academic capacity of a student, represented by a score from 0-100 and a categorized status state.

---

## 1. Purpose
To provide a diagnostic indicator of a student's capacity to learn, focus, and perform on assessments. It balances academic output with mental well-being, helping prevent academic burnout.

---

## 2. Ownership
The entity is managed by the system diagnostics engine and belongs to a single Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility of the readiness score, state, details, and driving parameters (e.g. "+High Focus").
- **Parent**: Visibility of the categorized state (`Optimal`, `Steady`, `Vulnerable`, `Fatigued`) and the direction of the weekly trend. Raw mood or stress answers are hidden to maintain student trust.
- **Admin**: Full view access.

---

## 4. Lifecycle
- **Calculated**: Fresh state calculated based on recent telemetry and check-ins.
- **Decaying**: Active state when a student is inactive for 24+ hours, slowly reducing the score until new data is logged.
- **Locked**: Historical states locked for weekly scorecard archives.

---

## 5. Relationships
- **Student**: Has a *One-to-One* relationship (each Student has one active Readiness state).
- **Focus Session**: Influenced by the duration and focus ratios of recently completed study blocks.
- **Brain Dump**: Influenced by mood ratings, stress levels, and emotional keywords parsed from reflections.
- **Streak**: Influenced by habit streak consistency.

---

## 6. Creation Events
- **Student Onboarding**: Instantiated when a student completes their initial profile setup.

---

## 7. Update Events
- **Telemetry Event Hooked**: Triggered when a student logs a routine (REWIRE/RISE), finishes a focus session, or posts an assignment grade.
- **Nightly Expiration**: A nightly cron event that applies score decay if no active logs were received for the day.

---

## 8. Deletion Rules
- **Non-deletable**: The Readiness Entity is permanent for the lifetime of the active Student profile. It can only be reset to a default baseline (50) if the student profile is reset.

---

## 9. Privacy Rules
- **Encapsulated Metrics**: Only the final score, status category, and high-level behavioral drivers are visible to parents. The raw sentiment details, personal stress notes, and sleep logs are hidden to preserve a safe space for the student.

---

## 10. Future Expansion Opportunities
- **AI Stress-Trigger Detection**: Integrate machine learning to identify specific habit trends (such as declining focus times followed by late-night study) that predict drop-offs in readiness before the student feels overwhelmed.
