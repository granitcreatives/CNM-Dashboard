# CNM Database Caching Strategy

This document outlines the caching design for the CNM Student OS, using Redis/Memcached objects and WordPress Transients to shield the database from redundant queries.

---

## 1. Caching Layer Architecture

The database caching layer acts as a buffer between the relational database tables (MySQL) and the REST API / Presentation layers. We standardise on **object-level caching** integrated with the WordPress Object Cache API:

```
[REST API / Client Request] ──> [WordPress Object Cache (Redis/Memcached)]
                                             │ (Cache Hit)
                                             ├──> Return Cached DTO
                                             │ (Cache Miss)
                                             └──> Query MySQL Read Models 
                                                    └──> Populate Cache
```

If an object cache (like Redis) is not configured in the host WordPress environment, the caching layer falls back to WordPress **Transients** stored in the database.

---

## 2. Cached Datasets & Expiration Rules

We divide cached datasets into three categories based on update frequency:

### A. Static/Curriculum Data (24-Hour Expiry)
- **Data cached**: The academic subject, topic, and sub-topic hierarchy trees.
- **Transients key**: `cnm_curriculum_tree`
- **Rationale**: The curriculum structure rarely changes. Caching the entire tree eliminates recurrent joins across subjects, topics, and sub-topics.

### B. Dashboard DTO Aggregates (10-Minute Expiry / Event-Invalidated)
- **Data cached**: The assembled `DashboardDTO` payload containing active readiness, rank, streak, and mission lists.
- **Cache key pattern**: `cnm_dash_dto_{student_id}`
- **Rationale**: Protects database read performance when the student frequently refreshes the page.

### C. Relationship Mappings (1-Hour Expiry)
- **Data cached**: Parent-student relationship maps.
- **Cache key pattern**: `cnm_parent_link_{parent_id}`
- **Rationale**: Prevents repeating authorization checks on every child telemetry query.

---

## 3. Cache Invalidation Triggers

Caching must never result in out-of-date information on the dashboard. The system enforces **event-driven cache invalidation**:

- **Focus Session Completed**: Deletes `cnm_dash_dto_{student_id}` immediately.
- **Quiz Score Submitted**: Deletes `cnm_dash_dto_{student_id}` immediately.
- **Mission Status Changed**: Deletes `cnm_dash_dto_{student_id}` immediately.
- **New Parent Link Established**: Deletes `cnm_parent_link_{parent_id}`.
