# Mission Entity

The **Mission Entity** represents a single, targeted daily task generated for a student. It enforces the V1 framework: exactly one Habit Mission, one Weakness Remediation Mission, and one Exam Preparation Mission daily.

---

## 1. Purpose
To combat study procrastination by reducing decision fatigue, providing the student with three distinct, actionable tasks when they start their daily study session.

---

## 2. Ownership
The entity is generated automatically by the system scheduling kernel and belongs to a single Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility. Interactive checklist format on their home dashboard.
- **Parent**: High-level completion stats (e.g., "Missions Completed: 2/3") in the Parent Portal.
- **Admin**: View access.

---

## 4. Lifecycle
- **Generated**: Created at the start of the day (Midnight), active and ready for completion.
- **Completed**: Checked off by the student or verified by the system upon completion of the required action.
- **Expired**: The day has ended (11:59 PM) and the mission was not completed. Archived as incomplete.

---

## 5. Relationships
- **Student**: Has a *Many-to-One* relationship (a Student accumulates many daily Mission sets over time).
- **Weakness**: The Remediation Mission links to a specific sub-topic Weakness Node being targeted.
- **Streak**: Completing all daily missions contributes to maintaining and accelerating the active Streak count.

---

## 6. Creation Events
- **Daily Reset**: Fired automatically by the system scheduler at the start of each calendar day.

---

## 7. Update Events
- **Action Completion**: Triggered when a student completes a focus session, passes a quiz, or logs a routine. The system verifies completion and marks the mission status as Completed.

---

## 8. Deletion Rules
- **Automatic Expiration**: Unfinished missions are automatically marked as Expired at the end of the day. They cannot be manually deleted or modified by the student.

---

## 9. Privacy Rules
- **Behavioral Isolation**: Only completion ratios are reported to parents. Individual logs of *when* a student checked a box or how many attempts it took are kept private.

---

## 10. Future Expansion Opportunities
- **AI Task Breakdown**: Connect with an AI planner that breaks down larger exam goals into small daily preparation missions, matching the student's personal study pace.
