# Goal Entity

The **Goal Entity** represents an academic or behavioral milestone set by the student (such as a target quiz score, focus duration milestone, or streak duration target).

---

## 1. Purpose
To give students agency and a sense of ownership over their learning path by allowing them to define custom, measurable milestones and track their progress toward them.

---

## 2. Ownership
The entity is created and owned by the Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility. Interactive charts showing progress toward target values.
- **Parent**: Full visibility, allowing parents to align their encouragement and rewards with the student's active targets.
- **Admin**: View access.

---

## 4. Lifecycle
- **Active**: The student is actively working toward the target. The system monitors relevant telemetry.
- **Achieved**: The goal criteria have been met, triggering XP rewards and parent alerts.
- **Missed**: The target date has passed without meeting the criteria. Archived as missed.

---

## 5. Relationships
- **Student**: Has a *Many-to-One* relationship (a Student sets multiple Goals).
- **Test**: Links to target test or assessment entities if the goal is grade-based.
- **Streak**: Links to streak data if the goal is consistency-based.

---

## 6. Creation Events
- **Goal Creation**: Instantiated when a student adds a new milestone target using the goal panel on their dashboard.

---

## 7. Update Events
- **Progress Sync**: Telemetry logs update the goal's active completion percentage.
- **Target Achieved Event**: Fired when verification criteria are met, updating status to Achieved.

---

## 8. Deletion Rules
- **Active Deletion**: Active goals can be deleted or modified by the student at any time. Achieved or missed goals are archived and cannot be deleted, preserving historical progress logs.

---

## 9. Privacy Rules
- **Encouragement Transparency**: Fully visible to parents to allow for positive coaching and reward alignments.

---

## 10. Future Expansion Opportunities
- **AI Smart Targets**: Integrate an AI advisor that reviews historical performance to recommend realistic milestones, helping students avoid setting goals that are too easy or demotivatingly hard.
