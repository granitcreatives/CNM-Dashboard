# CNM Database Migration Roadmap

This document outlines the roadmap for deploying and upgrading the custom `cnm_` tables safely within the WordPress ecosystem without risking database integrity or data loss.

---

## 1. Schema Lifecycle & WordPress Activation Hooks

WordPress custom tables are created and updated using the plugin activation hook lifecycle:

1. **Activation Hook**:
   - The plugin entry file hooks into `register_activation_hook()`.
   - Triggers the `MigrationEngine` to check current database versions and run structural table creations.
2. **Schema Compilation via `dbDelta`**:
   - Uses the core WordPress database function `dbDelta()` (located in `wp-admin/includes/upgrade.php`).
   - *Why:* `dbDelta` scans existing tables, compares them against target schema definitions, and executes only the required incremental updates (e.g., adding a missing column or changing an index), preserving existing data.

---

## 2. Version Control & Incremental Migrations

To track structural table changes across deployments, database versions are stored in the WordPress options table:

- **Version Key**: Stored as option `_cnm_db_version` in `wp_options`.
- **Migration Pipeline**:
  - The migration manager checks the value of `_cnm_db_version` upon activation.
  - If the code database version is greater than the option version, it executes the incremental migration scripts sequentially (e.g. migrating from `v1.0.0` to `v1.1.0`).
  - Once migrations complete, `_cnm_db_version` is updated.

---

## 3. Rollback, Recovery & Uninstall Safeguards

To prevent accidental data loss during updates or when admins toggle features, strict guidelines are enforced:

* **Deactivation Safety**: Deactivating the CNM Student OS plugin **does not drop tables** or delete data. It only clears scheduled cron runs.
* **Uninstall Purge (Opt-In)**: Tables are dropped only during explicit plugin uninstallation (triggered via `uninstall.php` when deleting the plugin from the WordPress admin panel). This action is protected by an admin setting toggle: *"Purge CNM data on deletion"*.
* **Pre-Migration Backups**: Major database structural changes trigger a hook warning, instructing administrators to run standard site backups before proceeding with the upgrade.

---

## 4. Future Database Schema Roadmap (Enhancements)

The following custom tables and structure enhancements are planned for future database updates to increase granularity and analytics capabilities:

1. **Question-Level Performance Storage (`cnm_test_question_results`)**:
   - *Purpose:* Log student answers for each individual quiz question code (correct/incorrect status, selected choice, time taken).
   - *Benefit:* Enables the Weakness Radar to calculate knowledge gaps with question-level precision rather than topic-level only.

2. **Potential Rank History (`cnm_potential_rank_history`)**:
   - *Purpose:* Log progression timestamps of the student's Potential Rank and potential Preparation Tier (ceiling).
   - *Benefit:* Allows students and parents to visualize how the potential capability ceiling shifts over time in response to habit improvements.

3. **Aggregated Scorecards (`cnm_scorecards`)**:
   - *Purpose:* Dedicated storage for weekly/monthly pre-calculated performance scorecards.
   - *Benefit:* Speeds up historical lookups for long-term analytics and reports, avoiding redundant history scans on parent dashboard loads.
