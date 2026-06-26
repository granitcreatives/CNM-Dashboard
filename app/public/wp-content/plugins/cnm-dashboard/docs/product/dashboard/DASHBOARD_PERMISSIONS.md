# CNM Student OS: Dashboard Access & Permissions

This document defines the Role-Based Access Control (RBAC) scopes and visibility matrices for all dashboard elements.

---

## Access Control Matrix

The visibility parameters are strictly mapped to prevent unauthorized users (including parents or coaches) from violating student privacy rules:

| Dashboard Element | Student | Parent | Mentor / Coach | Administrator |
| :--- | :--- | :--- | :--- | :--- |
| **Hero Widget** | **Full** | **None** | **None** | **Full** |
| **Readiness Score** | **Full** | **Full** | **Full** | **Full** |
| **Predicted Rank** | **Full** | **Full** | **Full** | **Full** |
| **Potential Rank** | **Full** | **Full** | **Full** | **Full** |
| **Study Streak** | **Full** | **Full** | **Full** | **Full** |
| **Daily Missions List** | **Full** (Interactive) | **Restricted** (Percentages only) | **Full** (View/Edit) | **Full** |
| **Brain Dump Text logs** | **Full** | **None** (Strict Privacy) | **None** (Strict Privacy) | **None** (Strict Privacy) |
| **Weakness Radar** | **Full** | **Full** | **Full** | **Full** |
| **Notifications List** | **Full** (Personal) | **Restricted** (Parent alerts) | **None** | **Full** |
| **System Settings** | **Full** (Personal) | **Full** (Billing only) | **None** | **Full** |

---

## Detailed Policy Descriptions

### 1. Student Access (Full Execution Scope)
* **Goal:** Allow the student to run their day-to-day study blocks without friction.
* **Capabilities:** 
  * Execute daily checklists, check indicators, submit brain dumps, start timers, and review weakness parameters.
  * Access all focus tools and telemetry charts.

### 2. Parent Access (Restricted Monitoring Scope)
* **Goal:** Reassure parents of academic progress while maintaining student autonomy.
* **Capabilities:**
  * Can view the student's **Readiness status trends, exam rank projections, and daily consistency progress**.
  * **Strict Privacy Restriction:** Parents **must never** have read-access to the student's text entries inside the Brain Dump logs to ensure students can write down stress triggers honestly.
  * Parents only view completion percentages (e.g. "Sarah completed 4 out of 5 missions today") rather than private, task-level descriptions.

### 3. Mentor / Coach Access (Instructional Support Scope)
* **Goal:** Enable coaches to guide learning schedules.
* **Capabilities:**
  * Can identify academic categories logged under the Weakness Radar to focus mock sessions.
  * Can configure or append tasks directly onto the student's **Daily Missions checklist**.
  * Restrained from reading brain dump text entries or modifying billing.

### 4. Administrator Access (System Management Scope)
* **Goal:** Permit administrative troubleshooting.
* **Capabilities:**
  * Complete bypass of all security blocks to manage student accounts, configure pricing plans, reset locks, and review system logs.
  * *Note: Encrypted personal fields (like Brain Dump text logs) remain unreadable even to administrators using database protection.*
