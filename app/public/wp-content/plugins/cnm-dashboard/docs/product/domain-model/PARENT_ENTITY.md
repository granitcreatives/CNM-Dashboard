# Parent Entity

The **Parent Entity** represents a parent, guardian, or authorized supervisor linked to one or more Student Entities within the platform. It defines the permissions and boundaries for student progress monitoring.

---

## 1. Purpose
To represent the guardian actor who supports the student's academic journey by monitoring high-level consistency, receiving progress scorecards, and reviewing supportive insights without intruding on the student's private reflection space.

---

## 2. Ownership
The entity is initialized when a parent registers an account, accepts a school invitation, or is linked by a student. It is owned by the parent user.

---

## 3. Visibility Rules
- **Parent**: Full visibility of their own settings, linked student profiles, and the high-level progress indicators (Readiness, Preparation Tiers, and active study topics).
- **Student**: View access to see who is linked as their guardian.
- **Admin**: Full administrative access.

---

## 4. Lifecycle
- **Pending Link**: Parent registration is complete, but relationship authorization with the student is awaiting confirmation.
- **Active**: Parent is fully linked, enabling the Parent Portal views and weekly notification dispatches.
- **Archived**: Account deactivated, historical relationship records preserved for auditing.

---

## 5. Relationships
- **Student**: Has a *Many-to-Many* relationship (a Parent can be linked to and monitor multiple students, e.g. siblings, and a Student can have multiple parents/guardians linked).
- **Notification**: Has a *One-to-Many* relationship (a Parent receives many alerts, email summaries, and weekly reports).

---

## 6. Creation Events
- **Invitation Acceptance**: Created when a parent accepts an email link sent by a student or a school admin.
- **Co-registration**: Created during signup when a parent registers themselves alongside a student profile.

---

## 7. Update Events
- **Link Modification**: Adding or removing a linked student profile.
- **Notification Preferences**: Toggling email alerts, SMS reminders, or report delivery schedules.

---

## 8. Deletion Rules
- **Unlinking Constraints**: Deleting a parent-student relationship link removes the parent's permission to view the student's telemetry, but does not delete the parent or student entities themselves.
- **Compliance Deletion**: If a parent requests deletion under privacy laws (COPPA/GDPR), their personal profile details are purged, and relationships are removed.

---

## 9. Privacy Rules
- **The Text Barrier**: The Parent Entity is strictly barred from accessing the raw text reflections logged by the Student in their Brain Dumps.
- **Aggregated Telemetry Only**: The parent portal only displays aggregated indices:
  - **Stress Level** (e.g. "Elevated")
  - **Motivation Trend** (e.g. "Stable")
  - **Emotional Health Status** (e.g. "Fatigued")
  - Topic-level learning areas (e.g. "Algebra Review") instead of individual quiz mistakes.

---

## 10. Future Expansion Opportunities
- **Tutor Invitation**: Allow parents to delegate limited view access to external tutors or educators, creating a collaborative support team for the student.
