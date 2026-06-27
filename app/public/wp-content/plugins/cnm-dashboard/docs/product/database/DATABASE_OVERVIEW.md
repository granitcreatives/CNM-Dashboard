# CNM Database Architecture Overview

This document presents the storage engine and data management guidelines for the **CNM Student OS**. It defines the database engine choices, hybrid storage design, and how different categories of data are logically isolated to support a student dashboard at scale.

---

## 1. Hybrid Storage Engine Selection

The platform operates on a **Hybrid Storage Architecture** designed to bridge native WordPress utilities with high-performance telemetry requirements:

1. **WordPress Core Database Engine (Auth & Profiles)**:
   - Uses standard WordPress tables (`wp_users`, `wp_usermeta`) to handle user identification, authentication, roles, capabilities, and parent-student metadata settings.
   - *Why:* Reuses WordPress security, password hashes, cookie verification, and role-based permissions without redundant tables.
2. **CNM Custom Relational Engine (Telemetry & Analytics)**:
   - Uses custom tables managed via the WordPress `$wpdb` abstraction layer, prefixed with `cnm_`.
   - *Why:* Prevents the database bottlenecks caused by storing millions of high-frequency focus timer actions and habit telemetry events inside WordPress's generic Entity-Attribute-Value (EAV) postmeta/usermeta structure.

---

## 2. Table Prefixing and SQL Constraints

- All custom tables utilize the standard WordPress table prefix configured for the installation (e.g., `wp_cnm_` or `cnm_`).
- In documents, columns and queries are described using the logical prefix `cnm_` for clarity.
- Character set and collation defaults must match the host WordPress settings (usually `utf8mb4` and `utf8mb4_unicode_520_ci` on modern MySQL/MariaDB setups).

---

## 3. Data Category Isolation

To support 10,000+ students and prevent read/write bottlenecks, data is partitioned into four distinct logical storage categories:

```
┌────────────────────────────────────────────────────────┐
│             CNM CUSTOM STORAGE ENGINE (MySQL)          │
├────────────────────────────────────────────────────────┤
│  ┌────────────────────────┐  ┌──────────────────────┐  │
│  │   Operational (OLTP)   │  │   Historical Logs    │  │
│  │  Active focus, streaks │  │ Past focus, snapshots│  │
│  └────────────────────────┘  └──────────────────────┘  │
│  ┌────────────────────────┐  ┌──────────────────────┐  │
│  │  Read-Models/Analytics │  │   AI Insights (JSON) │  │
│  │ Readiness, scorecards  │  │  Sentiment, advice   │  │
│  └────────────────────────┘  └──────────────────────┘  │
└────────────────────────────────────────────────────────┘
```

1. **Current Operational Data**:
   - Active transactional states (e.g., current focus timer countdowns, daily mission check-offs, active streak counters).
   - *Design:* Optimized for high-frequency writes and single-row index reads.
2. **Historical Data**:
   - Time-series log records (e.g., completed focus session logs, past daily mission archives, historical check-in logs).
   - *Design:* Append-only records optimized for chronological query filters and partition pruning.
3. **Read Models & Analytics**:
   - Pre-aggregated metrics (e.g., Readiness score state records, weekly scorecards).
   - *Design:* Pre-calculated states written by event listeners, allowing the dashboard to read metrics instantly.
4. **AI & Insight Data**:
   - Semi-structured classification sets (e.g., extracted Brain Dump keywords, AI Coach chat history, diagnostic advice payloads).
   - *Design:* Stored utilizing JSON data columns to accommodate dynamic text indices and context objects.
