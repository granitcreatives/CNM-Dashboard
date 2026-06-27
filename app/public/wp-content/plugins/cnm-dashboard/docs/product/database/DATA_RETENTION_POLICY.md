# CNM Data Retention & Compliance Policy

This document defines the data aging, pruning, archiving, and regulatory compliance policies (such as COPPA and GDPR) for the CNM Student OS database.

---

## 1. Data Retention & Pruning Schedule

To maintain database performance at 10,000+ students, raw, high-frequency transaction logs are periodically pruned or archived once they are summarized in the historical scorecards:

| Table / Data Category | Retention Period | Action when Period Expires |
| :--- | :--- | :--- |
| **`cnm_telemetry_logs`** (raw clicks, routine check-ins) | 90 Days | **Hard Delete**. Data is already aggregated in weekly scorecards. |
| **`cnm_focus_sessions`** (raw timer logs, distractions) | 1 Year | **Archive**. Relocated to cold analytics storage tables. |
| **`cnm_brain_dump_logs`** (raw text reflections) | 180 Days | **Anonymize**. Purges raw text, keeping only the sentiment scores. |
| **`cnm_daily_missions`** (expired daily checklist rows) | 30 Days | **Hard Delete**. Cleared from active read tables (already archived in history). |
| **`cnm_readiness_history`** & **`cnm_rank_history`** | 3 Years | **Archive**. Kept for long-term longitudinal studies and growth reports. |

---

## 2. Student Reflection Purging Rules

Because student trust is critical for self-reflection features, the system implements a strict **Brain Dump Deletion Policy**:
- If a student requests to delete a historical reflection entry, the corresponding row in `cnm_brain_dump_logs` is **permanently and immediately deleted** (hard-deleted).
- To preserve progress charts and scorecard integrity, the calculated sentiment indices (stress, energy) stored in `cnm_brain_dump_aggregates` and scorecards are **retained** but fully anonymized.

---

## 3. Regulatory Compliance Policies (COPPA & GDPR)

CNM Student OS primarily serves users under the age of 18, requiring strict compliance with COPPA (Children's Online Privacy Protection Act) and GDPR (General Data Protection Regulation):

1. **The "Right to be Forgotten" (GDPR Article 17)**:
   - When a parent or school administrator requests account termination, the database engine executes a **Cascade Purge**.
   - The student profile, parent-student mapping relationships, and all associated raw telemetry rows, brain dump reflections, and grades are permanently deleted from both live and hot backup tables within 30 days.
2. **Parental Consent Enforcement (COPPA)**:
   - Student telemetry is blocked from database writes until a verified Parent Entity accepts the mapping invitation, confirming parental consent.
   - If consent is not obtained within 14 days of account invitation, the pending student profile and all temporary logs are automatically hard-deleted.
