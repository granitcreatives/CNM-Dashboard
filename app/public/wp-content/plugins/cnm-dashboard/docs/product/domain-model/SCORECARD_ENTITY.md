# Scorecard Entity

The **Scorecard Entity** represents a periodic (weekly or monthly) summary that aggregates a student's academic achievements, study consistency, focus quality, and wellness trends.

---

## 1. Purpose
To serve as the primary report summarizing a student's progress over a specific timeframe, helping parents and students evaluate learning efficacy, habit consistency, and growth trajectory.

---

## 2. Ownership
The entity is generated and compiled by the system's analytics module. It belongs to the associated Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility of their own current and historical scorecards, allowing them to track improvement trends.
- **Parent**: Full visibility. This is the primary dashboard tool and report card used by parents to monitor their student.
- **Admin**: View access for support.

---

## 4. Lifecycle
- **Active**: The current scorecard is accumulating daily telemetry, quiz grades, and habits in real time.
- **Compiled**: The tracking period (e.g. week) has ended. The scorecard metrics are calculated, verified, and locked.
- **Dispatched**: The scorecard has been sent to the parent portal and notified via active channels (email/SMS).
- **Archived**: Stored historically.

---

## 5. Relationships
- **Student**: Has a *Many-to-One* relationship (a Student has many historically archived Scorecards, but only one active Scorecard at a time).
- **Test**: Aggregates scores from many Test attempts completed during the scorecard period.
- **Focus Sessions**: Aggregates focus ratios and total hours from Focus Sessions completed in the period.
- **Streaks**: Logs streak progress and milestones achieved in the period.

---

## 6. Creation Events
- **Period Commencement**: Fired automatically by the system scheduler at the start of a tracking period (e.g., Monday at 12:01 AM for weekly scorecards).

---

## 7. Update Events
- **Telemetry Ingestion**: Real-time event updates logging focus sessions, habit streaks, or assessment scores during the active tracking period.
- **Period Closure**: Fired at the end of the tracking period (e.g. Sunday at 11:59 PM) to lock metrics and compute final averages.

---

## 8. Deletion Rules
- **Archival Only**: Compiled scorecards cannot be deleted. They represent official progress history and are kept for audit reports.
- **Active Reset**: If a student profile is reset, the current active scorecard is wiped clean.

---

## 9. Privacy Rules
- **Access Boundary**: Accessible strictly to the student and their linked parent actors.
- **Emotional Safety Guard**: Excludes raw Brain Dump text logs. It only contains the aggregated emotional wellness indices.

---

## 10. Future Expansion Opportunities
- **Automated PDF Export**: Automatically export scorecards into formatted PDF files for printing or emailing to external academic advisors.
- **Cohort Benchmarking**: Provide anonymous comparison curves showing the student's progress relative to their target goals or average student cohort profiles.
