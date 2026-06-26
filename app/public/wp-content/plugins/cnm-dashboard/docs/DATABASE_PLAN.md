# Database Plan

This document outlines the high-level database architecture for the **CNM Student Dashboard**. 

To maintain high performance, support complex time-series queries, and avoid bloating the default WordPress metadata tables (`wp_usermeta` and `wp_postmeta`), we will design a dedicated relational schema. All tables will use the database prefix defined in WordPress (e.g., `wp_cnm_`).

---

## 1. Architectural Strategy
We will bypass the WordPress meta architecture for student telemetry data. 
* **The Problem with Postmeta**: Storing thousands of student clicks, test attempts, and daily logs inside `wp_usermeta` or `wp_postmeta` creates massive vertical tables, leading to poor indexes, slow queries, and database locks.
* **The Solution**: Dedicated custom tables with indexes designed for fast aggregate joins (e.g. loading dashboard widgets, parent reporting panels, and analytics queries).

---

## 2. Table Schemas (High-Level Mapping)

### A. Core User Mappings

#### 1. `cnm_students`
Links standard WordPress user records with student-specific academic information.
* `id` (Primary Key, BIGINT, Auto-Increment)
* `wp_user_id` (Foreign Key -> `wp_users.ID`, unique mapping)
* `grade_level` (TINYINT)
* `school_name` (VARCHAR)
* `timezone` (VARCHAR)
* `current_streak` (INT)
* `longest_streak` (INT)
* `onboarding_completed` (BOOLEAN)
* `created_at` & `updated_at`

#### 2. `cnm_parents`
Links standard WordPress user records to parent profiles.
* `id` (Primary Key, BIGINT, Auto-Increment)
* `wp_user_id` (Foreign Key -> `wp_users.ID`, unique mapping)
* `subscription_tier` (VARCHAR - e.g. Free, Premium, Enterprise)
* `billing_status` (VARCHAR)
* `phone_number` (VARCHAR)
* `created_at` & `updated_at`

#### 3. `cnm_parent_student` (Junction Table)
Establishes a many-to-many relationship, as a student can have multiple parents/guardians, and a parent can manage multiple students.
* `parent_id` (Foreign Key -> `cnm_parents.id`)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `relationship_type` (VARCHAR - e.g. Mother, Father, Guardian, Tutor)
* `status` (VARCHAR - e.g. Pending, Approved, Revoked)
* Primary Key (`parent_id`, `student_id`)

---

### B. Module Telemetry & Time-Series Data

#### 4. `cnm_rewire_logs` (REWIRE Module)
Stores daily logs of students' cognitive REWIRE workouts (mental framing exercise telemetry).
* `id` (Primary Key)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `exercise_type` (VARCHAR)
* `mood_before` & `mood_after` (TINYINT)
* `duration_seconds` (INT)
* `journal_entry_encrypted` (TEXT)
* `created_at`

#### 5. `cnm_refocus_logs` (REFOCUS Module)
Logs of cognitive breathing, distraction-blocking, or focus sessions.
* `id` (Primary Key)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `focus_duration` (INT - minutes)
* `distractions_reported` (INT)
* `success_rating` (TINYINT)
* `created_at`

#### 6. `cnm_rise_logs` (RISE Module)
Goal setting and habit tracker logs.
* `id` (Primary Key)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `habit_key` (VARCHAR)
* `status` (VARCHAR - Completed, Partially Completed, Skipped)
* `created_at`

---

### C. Assessments, Planners & AI Interactions

#### 7. `cnm_study_planners`
Stores interactive planner items.
* `id` (Primary Key)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `task_title` (VARCHAR)
* `task_description` (TEXT)
* `subject_tag` (VARCHAR)
* `due_date` (DATETIME)
* `estimated_minutes` (INT)
* `completed_at` (DATETIME, Nullable)
* `created_at`

#### 8. `cnm_tests` & `cnm_test_attempts`
Tracks standard mock tests, mini quizzes, and results.
* **`cnm_tests`**: Test metadata (title, category, passing score).
* **`cnm_test_attempts`**: 
  * `id` (Primary key)
  * `test_id` (Foreign Key -> `cnm_tests.id`)
  * `student_id` (Foreign Key -> `cnm_students.id`)
  * `raw_score` (DECIMAL)
  * `percentage` (DECIMAL)
  * `answers_json` (LONGTEXT)
  * `time_taken_seconds` (INT)
  * `created_at`

#### 9. `cnm_ai_coach_chats` (AI Coach Module)
Stores message history for the AI chatbot support.
* `id` (Primary key)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `message_sender` (VARCHAR - 'Student' or 'AI')
* `message_content_encrypted` (TEXT)
* `token_count` (INT)
* `created_at`

---

### D. Analytics & Notifications

#### 10. `cnm_telemetry_analytics`
Collects event-tracking logs for parents and tutors to view reports.
* `id` (Primary key)
* `student_id` (Foreign Key -> `cnm_students.id`)
* `event_category` (VARCHAR - e.g. click, screen_view, completion)
* `event_action` (VARCHAR)
* `device_meta` (VARCHAR)
* `created_at`

#### 11. `cnm_notifications`
Dispatched system notifications.
* `id` (Primary key)
* `user_id` (Foreign Key -> `wp_users.ID`, can target students or parents)
* `title` (VARCHAR)
* `message` (TEXT)
* `delivery_channel` (VARCHAR - Web, Email, SMS)
* `status` (VARCHAR - Pending, Dispatched, Read, Failed)
* `created_at` & `read_at`

---

## 3. Relationships Entity-Relationship Outline

```
 wp_users [1] ─── owns ─── [1] cnm_students [1] ─── owns ─── [N] cnm_study_planners
 wp_users [1] ─── owns ─── [1] cnm_parents [1]               [N] cnm_rewire_logs
                                    │                        [N] cnm_refocus_logs
                                 (Parent_Student)            [N] cnm_rise_logs
                                    │                        [N] cnm_test_attempts
                                    └── [N:N] ────────────── [N] cnm_ai_coach_chats
                                                             [N] cnm_telemetry_analytics
```
* Custom tables point to `cnm_students.id` or `cnm_parents.id` where indexing is optimal.
* Relational joins use Foreign Keys with `ON DELETE CASCADE` or `ON DELETE SET NULL` constraints to handle database cleanup automatically.
* Field security: Encrypted text (`_encrypted`) fields will protect sensitive data like journals and chatbot messages, conforming to student privacy standards.
