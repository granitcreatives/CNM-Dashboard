# Student Entity

The **Student Entity** represents the primary actor in the CNM Student OS. It aggregates a student's learning history, profile details, operational preferences, and serves as the parent owner for all study activity and diagnostic entities.

---

## 1. Purpose
To serve as the primary representation of the student within the platform, linking demographic data, performance history, habit logs, and personalized dashboard preferences under a single logical actor.

---

## 2. Ownership
The entity is initialized by the system administrator upon registration or student enrollment. It is owned by the student user themselves, who has authority to manage their own settings and trigger daily activities.

---

## 3. Visibility Rules
- **Student**: Full visibility of their own profile details, dashboard preferences, and history logs.
- **Parent**: Full visibility of the student's profile details and dashboard configurations, but strictly restricted from seeing raw text reflections.
- **System Administrator**: Full visibility of all fields for troubleshooting and setup.

---

## 4. Lifecycle
The Student Entity transitions through the following logical states:
- **Pending**: Created during initialization, awaiting active registration or account verification.
- **Active**: Normal operating state, allowing focus sessions, quiz logs, and daily routine check-ins.
- **Suspended**: Temporary restriction state where logins or writes are blocked.
- **Archived**: Deactivated status. Data is kept for history and report audits but user interactions are disabled.

---

## 5. Relationships
- **Parent**: Has a *Many-to-Many* or *Many-to-One* relationship (a Student can be linked to multiple authorized Parents/Guardians).
- **Streak**: Has a *One-to-One* relationship (each Student has one active Streak tracker).
- **Missions**: Has a *One-to-Many* relationship (a Student has many historically generated Daily Missions).
- **Weakness Nodes**: Has a *One-to-Many* relationship (a Student has many active/resolved Weakness Nodes).
- **Brain Dumps**: Has a *One-to-Many* relationship (a Student logs many Brain Dumps).
- **Focus Sessions**: Has a *One-to-Many* relationship (a Student conducts many timed Focus Sessions).
- **Goals**: Has a *One-to-Many* relationship (a Student sets many study or performance Goals).
- **Scorecards**: Has a *One-to-Many* relationship (a Student aggregates weekly/monthly performance Scorecards).

---

## 6. Creation Events
- **Account Invitation / Registration**: Instantiated when a school administrator, parent, or the student themselves registers an account.
- **Profile Initialization**: Triggered when the student first logs in and completes their initial onboarding checklist.

---

## 7. Update Events
- **Profile Modifications**: Student updates their timezone, notification channels, or preferences.
- **Metric Recalculations**: Daily cron runs or user actions trigger internal metric updates on the student profile aggregate (e.g. current Predicted Rank updates).

---

## 8. Deletion Rules
- **Deletion Restrictions**: A Student Entity cannot be permanently deleted if there is active history data, unless requested under regulatory compliance rules (e.g. GDPR/COPPA).
- **Cascade Rules**: When deleted, all child behavioral records (Focus Sessions, Streak details, Daily Missions, Brain Dumps) undergo a cascade-deletion or anonymization process.

---

## 9. Privacy Rules
- **Reflections Privacy**: The student's qualitative reflection text remains private to the Student Entity. Parents only receive aggregated, high-level metrics.
- **Data Encapsulation**: Student telemetry is isolated to prevent cross-tenant leakage.

---

## 10. Future Expansion Opportunities
- **Decentralized Profiles**: Integrate with global educational standards (like LTI or open badges) to allow students to export their achievements and study statistics to other learning systems.
