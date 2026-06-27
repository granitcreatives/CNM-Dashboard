# Streak Entity

The **Streak Entity** tracks the number of consecutive days a student has maintained active engagement with the platform, incorporating grace mechanics and the Meaningful Study Day validation model.

---

## 1. Purpose
To incentivize daily habit formation through gamified progress tracking. It provides a visual indicator of consistency while using streak freezes to prevent the discouragement of accidental resets.

---

## 2. Ownership
The entity is managed by the system's habit-tracking engine and belongs to a single Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility. Displayed prominently as a glowing flame counter on the home dashboard.
- **Parent**: Full visibility. Highly encouraged as a positive talking point for parents to celebrate effort.
- **Admin**: View access.

---

## 4. Lifecycle
- **Active**: The student is logging activities daily, and the streak counter is incrementing.
- **Frozen**: The student missed a day, but possessed a Streak Freeze token. The streak is paused, and the counter is preserved.
- **Broken**: The student missed a day, had no available freeze tokens, and the streak counter was reset to zero.

---

## 5. Relationships
- **Student**: Has a *One-to-One* relationship (each Student has exactly one active Streak tracker).
- **Focus Session**: Interacts with Focus Session logs to evaluate "Meaningful Study Day" criteria.
- **Missions**: Completing daily missions contributes to maintaining the streak.

---

## 6. Creation Events
- **First Action**: Instantiated when a new student completes their first daily routine or focus session on the platform.

---

## 7. Update Events
- **Daily Action Completed**: The student logs an activity, incrementing the streak count.
- **Nightly Expiration Check**: Triggered at 11:59 PM. If no activity is found, the system checks for a freeze token. If found, it updates status to Frozen. If not, it updates status to Broken (resetting the count to zero).

---

## 8. Deletion Rules
- **Non-deletable**: The Streak Entity remains active for the life of the student's profile. It cannot be deleted, only reset to zero.

---

## 9. Privacy Rules
- **Public Effort**: The streak count is transparently shared with linked parents to enable positive reinforcement. No privacy restrictions apply to the streak count.

---

## 10. Future Expansion Opportunities
- **AI Streak-Loss Prevention**: Analyze focus trends to predict when a student is likely to break their streak, triggering proactive, friendly reminders to complete a quick REWIRE session.
