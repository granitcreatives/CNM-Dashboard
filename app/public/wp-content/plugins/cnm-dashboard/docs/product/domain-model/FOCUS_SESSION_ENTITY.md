# Focus Session Entity

The **Focus Session Entity** represents a timed study block conducted by the student, tracking focus quality, duration, subject tags, and self-reported distractions.

---

## 1. Purpose
To log and analyze focus telemetry, calculating the student's Focus Ratio and study efficiency to feed consistency scores and habit evaluations.

---

## 2. Ownership
The entity is initiated and owned by the Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility. Detailed timelines showing pauses, durations, and focus ratios.
- **Parent**: High-level aggregated statistics (e.g., total study hours, average focus ratio) in weekly scorecards. Pauses or click details are hidden.
- **Admin**: View access.

---

## 4. Lifecycle
- **Active**: The focus timer is currently running on the student's dashboard.
- **Paused**: The student has paused the study block.
- **Completed**: The study duration has ended, metrics are saved, and the focus ratio is locked.
- **Discarded**: The session was canceled by the student before reaching the minimum threshold. No metrics are saved.

---

## 5. Relationships
- **Student**: Has a *Many-to-One* relationship (a Student logs multiple Focus Sessions).
- **Weakness**: Links to the specific topic and sub-topic nodes selected for study during the session.
- **Readiness**: Feeds metrics to update the cognitive capacity parameters of the Readiness Entity.
- **Streak**: Contributes to the "Meaningful Study Day" threshold checks to maintain streaks.

---

## 6. Creation Events
- **Timer Start**: Instantiated when the student clicks the "Start Focus Session" button on their dashboard.

---

## 7. Update Events
- **Timer Paused/Resumed**: Updates active elapsed time and pause event counts.
- **Distraction Logged**: The student self-reports a distraction (or toggles a browser tab away from the workspace), updating the session's distraction count.
- **Timer Completion**: Fired when the time expires or the student manually saves the completed session.

---

## 8. Deletion Rules
- **Completed Logs Locked**: Completed focus logs cannot be deleted by the student. This prevents tampering with the consistency history shown on parent scorecards.
- **Wipe Command**: Administrative profiles can request a telemetry reset in exceptional troubleshooting cases.

---

## 9. Privacy Rules
- **Non-intrusive Telemetry**: The system only tracks active timer duration, manual pause states, and selected study topics. It does **not** track browser history or webcam feeds, preserving student privacy.

---

## 10. Future Expansion Opportunities
- **Device-Sync Integration**: Connect with system-level API settings (like Apple ScreenTime or Android Digital Wellbeing) to automatically track off-device distractions.
