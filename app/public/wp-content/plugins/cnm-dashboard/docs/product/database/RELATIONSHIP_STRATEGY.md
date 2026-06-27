# CNM Database Relationship Strategy

This document establishes the relational rules, parent-student mapping designs, and database constraints that maintain referential integrity across the custom `cnm_` tables.

---

## 1. Relational Constraints & Database Engines

- **InnoDB Storage Engine**: All custom tables are designed for the MySQL InnoDB engine. This supports foreign key constraints, transaction boundaries (Commit/Rollback), and row-level locking.
- **WordPress Core Boundary**: Custom tables reference the core WordPress users table (`wp_users`) via a `student_id` or `recipient_id` column. True database-level foreign key constraints against `wp_users` are avoided to prevent blocking core WordPress operations or updates. Instead, this constraint is enforced at the application middleware and repository layers.
- **Custom-to-Custom Constraints**: Relational constraints among custom tables (such as linking weakness nodes or test records to academic sub-topics) are enforced directly in the database using InnoDB foreign key rules.

---

## 2. Parent-Student Mapping Strategy

To support high-performance access checks and allow parents to monitor multiple students, the platform utilizes a dedicated custom mapping table rather than parsing serialized WordPress meta arrays:

### `cnm_parent_student_mappings`
- **Purpose**: Defines authorized relationships between Parent and Student user profiles.
- **Columns**:
  - `mapping_id` (Integer, Primary Key, Auto-Increment)
  - `parent_id` (Integer, references `wp_users`, Not Null)
  - `student_id` (Integer, references `wp_users`, Not Null)
  - `relationship_type` (String, Not Null, e.g. "GUARDIAN")
  - `created_at` (DateTime, Not Null)
- **Constraints**: Unique composite index on `(parent_id, student_id)`.
- **Query Join Example**:
  When a parent opens the dashboard, the repository joins this mapping table directly to the student diagnostics read models:
  `Select states from cnm_readiness_states join cnm_parent_student_mappings on cnm_readiness_states.student_id = cnm_parent_student_mappings.student_id where parent_id = ?`

---

## 3. Cascade and Deletion Policies

To maintain historical records and avoid orphan rows, deletion behaviors are strictly defined:

| Relationship Path | Action on Delete | Business Rationale |
| :--- | :--- | :--- |
| **Academic Subject** $\rightarrow$ **Topic** | **RESTRICT** | Cannot delete a subject if it contains active topics. |
| **Academic Topic** $\rightarrow$ **Sub-Topic** | **RESTRICT** | Cannot delete a topic if it contains active sub-topics. |
| **Sub-Topic** $\rightarrow$ **Weakness/Focus Session** | **RESTRICT** | Cannot delete a sub-topic if student telemetry (focus logs, quiz scores, active weaknesses) points to it. |
| **Test Record** $\rightarrow$ **Test Scores** | **RESTRICT** | Cannot delete a test definition if students have historical score sheets linked to it. |
| **Student** $\rightarrow$ **Telemetry/Diagnostics** | **CASCADE** | If a student profile is permanently removed (under privacy regulations), all child focus logs, daily mission checklists, readiness states, and streaks are deleted. |
| **Parent Link** $\rightarrow$ **Student Mapping** | **CASCADE** | If a parent account is deleted, the parent-student mapping row is removed, instantly blocking data access. The underlying student data remains unaffected. |
