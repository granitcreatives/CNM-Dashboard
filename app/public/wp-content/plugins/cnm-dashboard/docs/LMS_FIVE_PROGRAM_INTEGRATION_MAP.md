# CNM LMS Five-Program Integration Map & Architecture Specification
**Authoritative Programs**: REWIRE, RECONNECT, REINFORCE, REFOCUS, RISE (+ FULL_CNM)  
**Schema Version**: 8.0.0 (Unified Database)

---

## 1. Five Core Programs & Shared Platform Architecture

The CNM LMS is a unified, single learning operating system with shared infrastructure for curriculum delivery, identity, authentication, outbox event queuing, and reporting.

```mermaid
graph TD
    subgraph Shared Platform Capabilities
        AUTH[Authentication & Entitlements]
        LMS[Shared Course Delivery Engine]
        TAX[Shared Subject / Chapter / Topic Taxonomy]
        OUTBOX[Transactional Outbox Queue]
        LEDGER[Journey Learning Ledger]
        DASH[Student / Parent / Admin Dashboards]
        COMMS[Communications: Replaceable WhatsApp Boundary]
        DOUBTS[Doubts, Q&A & Webinars]
    end

    subgraph 5 Dedicated Programs
        REC[RECONNECT: Conceptual Learning & Theory]
        REN[REINFORCE: Problem-Solving & Practice Drills]
        REW[REWIRE: Cognitive Reframing & Mindset]
        REF[REFOCUS: Study Execution, Planning & Autopsy]
        RIS[RISE: Diagnostic Readiness, Rank & Weakness]
    end

    AUTH -->|Entitlement Check| LMS
    TAX -->|Shared Hierarchy| REC
    TAX -->|Shared Hierarchy| REN
    TAX -->|Shared Hierarchy| RIS
    TAX -->|Shared Hierarchy| REF

    REC -->|Links to Practice| REN
    REN -->|Links to Concept Theory| REC

    LMS -->|lecture_completed| OUTBOX
    OUTBOX -->|Downstream Consumers| DASH
    OUTBOX -->|Authoritative Logging| LEDGER
    OUTBOX -->|Context Sync| REW
    OUTBOX -->|Next Recommended Action| REF
    OUTBOX -->|Staged WhatsApp Contracts| COMMS
```

### Confirmed Program Definitions:
1. **RECONNECT** (`reconnect`):
   - **Focus**: **Conceptual learning** through uploaded video lectures, concept PDFs, downloadable theory notes, detailed explanations, and conceptual support.
   - **Content Assets**: Theory lecture videos, conceptual diagrams, formula derivation sheets, concept summary PDFs.
   - **Audience**: Students building or reinforcing core conceptual foundations before tackling advanced problem sets.
2. **REINFORCE** (`reinforce`):
   - **Focus**: **Problem-solving** through uploaded solution videos, graded exercises, practice sets, sectional tests, worked solutions, and question-linked Q&A.
   - **Content Assets**: Walkthrough videos of difficult problems, stepwise worked solutions, practice question sets, exercise drills.
   - **Audience**: Students developing speed, application dexterity, and test-taking accuracy.
3. **REWIRE** (`rewire`):
   - **Focus**: Cognitive workouts, identity audit, emotional framing, bug tracking, mindset reframing, personal win vault, and mental reset protocols.
   - **Preserved Tools**: Identity Audit, Win Vault (rewire), Bug Tracker, Power Zone, Reset Engine, Emergency Mode, Operator Profile, Progress Radar.
4. **REFOCUS** (`refocus`):
   - **Focus**: Study execution, time tracking, deep work focus sessions, daily missions, weekly power planning, mock exam autopsy, and streak protection.
   - **Preserved Tools**: Power Planner, Study Planner, Daily Missions, Focus Block, Focus Session, Win Vault (refocus), Mock Autopsy, Review Queue, Streak Engine.
5. **RISE** (`rise`):
   - **Focus**: Diagnostic intelligence, academic test scoring, weakness radar, predicted & potential rank estimation, fear deconstruction, and panic detection.
   - **Preserved Tools**: Brain Dump, Exam Readiness Meter (RISE Score), Weakness Radar, Predicted/Potential Rank Predictor, Fear Deconstructor, Panic Detector, RISE Card.
6. **FULL_CNM** (`full_cnm`):
   - **Umbrella Entitlement**: Unlocks universal access across all five programs without boundary restrictions.

### Shared Platform Capabilities:
- **Doubts & Question-Linked Q&A**: Shared escalation channels from lectures, exercises, and autopsies.
- **Webinars & Live Sessions**: Cohort-wide live sessions, masterclasses, and mentor check-ins.
- **Resources & Downloads**: Downloadable formula sheets, study materials, and revision summaries.
- **Communications**: Event-driven notification pipelines behind replaceable gateways (staged WhatsApp contracts with live transmission disabled).
- **Admissions & Payments**: Entitlement reconciliation with WooCommerce and payment gateways.
- **Dashboards**: Unified Student OS Shell, Parent Observability Portal, and Admin Management Portal.

---

## 2. Shared Academic Taxonomy & Cross-Linking Architecture

A single, canonical academic taxonomy is shared across conceptual content (RECONNECT), problem-solving content (REINFORCE), questions, attempts, and tool records. Parallel, competing taxonomies are strictly forbidden.

```mermaid
graph LR
    SUB[wp_cnm_academic_subjects<br/>Physics, Chemistry, Maths, Biology]
    TOP[wp_cnm_academic_topics<br/>Chapters: Thermodynamics, Kinematics...]
    SUBTOP[wp_cnm_academic_sub_topics<br/>Topics / Concepts: Isothermal Expansion...]

    SUB --> TOP --> SUBTOP

    SUBTOP -.->|Concept Lectures & PDFs| REC_C[RECONNECT Concept Material]
    SUBTOP -.->|Solution Videos & Practice Sets| REN_P[REINFORCE Practice & Solutions]
    SUBTOP -.->|Question Tagging| MOCK[RISE Mock Questions & Autopsy]
    SUBTOP -.->|Weakness Graph Nodes| RADAR[Weakness Radar & Review Queue]
```

### Taxonomy Levels:
1. **Subject** (`wp_cnm_academic_subjects`): `subject_id`, `subject_name`, `subject_code` (e.g., Physics, Chemistry, Mathematics, Biology).
2. **Chapter** (`wp_cnm_academic_topics`): `topic_id`, `subject_id`, `topic_name`, `sort_order` (e.g., "Kinetic Theory of Gases & Thermodynamics", "Rotational Dynamics").
3. **Topic / Concept** (`wp_cnm_academic_sub_topics`): `sub_topic_id`, `topic_id`, `sub_topic_name`, `weightage` (e.g., "Isothermal Processes & Work Done", "Carnot Engine Efficiency").

### Cross-Linking Contract (Concept $\leftrightarrow$ Practice):
- **Problem/Question $\rightarrow$ Relevant Concept Material**:
  Every practice problem, solution video, or mock autopsy question in **REINFORCE** carries a `sub_topic_id` and a direct link to the corresponding **RECONNECT** conceptual lecture and theory notes.
- **Concept Material $\rightarrow$ Appropriate Practice**:
  Every conceptual lecture in **RECONNECT** carries a direct link (`linked_practice_lesson_id` / `linked_practice_url`) leading to the targeted exercise drills and worked solution sets in **REINFORCE**.

---

## 3. Activity Classifications & Metric Connection Rules

To preserve data integrity, student interactions are partitioned into three distinct classifications governed by strict connection rules:

```mermaid
graph TD
    subgraph 1. Lecture Activity
        LA[Watch Time & Heartbeats<br/>Threshold Completion] -->|Updates| LP[wp_cnm_lecture_progress]
        LP -->|Emits| O1[Outbox: lecture_completed]
        O1 -->|Logs| LL1[wp_cnm_learning_ledger: LECTURE_COMPLETED]
        O1 -->|Updates| SNAP1[Dashboard Snapshot: Next Sequential Lecture]
    end

    subgraph 2. Practice Attempts
        PA[Exercise & Drill Submissions<br/>Worked Solution Views] -->|Updates| RQ[wp_cnm_review_queue_items]
        RQ -->|Emits| O2[Outbox: review_item_completed]
        O2 -->|Lowers Gravity| WN[Weakness Radar Nodes]
        O2 -->|Logs| LL2[wp_cnm_learning_ledger: review_recalled]
    end

    subgraph 3. Scored Assessments
        SA[Timed Mock & Chapter Tests<br/>wp_cnm_test_scores] -->|Triggers| ENG[Diagnostic Engines]
        ENG -->|Calculates| READ[Readiness Engine: readiness_score]
        ENG -->|Estimates| RANK[Rank Predictor: predicted_rank]
        ENG -->|Awards| XP[XPService: xp_transactions]
        ENG -->|Creates| AUTOPSY[Mock Autopsy Pending Entries]
    end
```

### Strict Metric Connection Rules:
1. **Rule 1: Lecture Activity NEVER Mutates Diagnostic Metrics**:
   - Watching concept lectures (RECONNECT) or solution videos (REINFORCE) updates playback positions, completion percentages, course progress DTOs, and learning ledger event history.
   - It strictly **NEVER** mutates `readiness_score`, `predicted_rank`, `potential_rank`, or test score bands.
2. **Rule 2: Practice Attempts Affect Spaced Revision, Not Official Test Bands**:
   - Completing practice sets or review queue items advances the spaced repetition interval (1d $\rightarrow$ 3d $\rightarrow$ 7d $\rightarrow$ 14d $\rightarrow$ 30d) and lowers node gravity in the Weakness Radar.
   - It does **NOT** insert or modify official test score rows in `wp_cnm_test_scores`.
3. **Rule 3: Only Scored Assessments Drive Diagnostic Engines**:
   - Official mock exam submissions in RISE drive the Readiness Engine, Rank Predictor, and Mock Autopsy follow-up workflows.
4. **Rule 4: Invariants Remain Preserved**:
   - Existing historical records (Student 96 score row 167, 17 universal tool state rows, Student 95 row 24) are immutable and must remain untouched.

---

## 4. Comprehensive Activity & Event Integration Matrix

| Activity | Program | Authoritative Data Source | Domain Event | Consuming Dashboard / Tool | Next Action Triggered | Optional WhatsApp Trigger | Status |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **Concept Lecture Heartbeat** | RECONNECT | `wp_cnm_lecture_progress` | `client_reported_heartbeat` | Course Player & Catalogue | Scrubber position & "Pick Up Where You Left Off" | None | **Active & Verified** |
| **Concept Lecture Completion** | RECONNECT | `wp_cnm_lecture_progress` | `lecture_completed` | 1. AI Context (`wp_cnm_ai_context`)<br>2. Learning Ledger (`LECTURE_COMPLETED`)<br>3. Dashboard Snapshot | Advance to next lecture; suggest REINFORCE practice drill | `CNM_LECTURE_COMPLETION_V1` (Staged contract; live dispatch disabled) | **Active & Verified** |
| **Solution Video Playback** | REINFORCE | `wp_cnm_lecture_progress` | `client_reported_heartbeat` | Solution Player | Updates problem walkthrough position | None | **Active & Verified** |
| **Practice Drill Submission** | REINFORCE | `wp_cnm_review_queue_items` | `review_item_completed` | 1. Weakness Radar (lowers gravity)<br>2. Learning Ledger (`review_recalled`) | Advance spaced interval (1d $\rightarrow$ 3d $\rightarrow$ 7d $\rightarrow$ 14d $\rightarrow$ 30d) | None | **Active & Verified** |
| **Mock Test Submission** | RISE | `wp_cnm_test_scores`, `wp_cnm_test_attempts_meta` | `test_attempt_submitted` | 1. Weakness Radar<br>2. Rank Predictor<br>3. Readiness Engine<br>4. Rank XP | Launch Mock Autopsy; add weak sub-topics to Review Queue | `CNM_TEST_RESULT_MILESTONE_V1` (Staged only) | **Active & Verified** |
| **Mock Autopsy Analysis** | REFOCUS | `wp_cnm_mock_autopsy_entries` | `mock_autopsy_submitted` | 1. Review Queue<br>2. Power Planner Tasks | Schedule review in weekly calendar | None | **Active & Verified** |
| **Daily Mission Done** | REFOCUS | `wp_cnm_daily_missions` | `mission_completed` | Streak Engine & Dashboard | Increment streak counter | `CNM_STREAK_MILESTONE_V1` (Staged only) | **Active & Verified** |
| **Focus Block Finished** | REFOCUS | `wp_cnm_focus_sessions` | `focus_session_completed` | Dashboard Overview & Runtime Engine | Prompt for break or REWIRE reflection | None | **Active & Verified** |
| **REWIRE Cognitive Workout** | REWIRE | `wp_cnm_universal_tool_states` | `tool_completed` | Operator Profile & Reset Engine | Updates identity statement; logs bug resolution | None | **Active & Verified** |

---

## 5. Phased Implementation Backlog

### Sprint 1: Shared Course Delivery & Core LMS Vertical Slice (Current Sprint)
- [x] Schema 8.0.0 migration: `wp_cnm_courses`, `wp_cnm_course_sections`, `wp_cnm_course_lessons`, `wp_cnm_lecture_progress`.
- [x] Admin curriculum management REST & Web portal (`/admin/courses`) with 5-program filtering and Student Progress Inspector.
- [x] Student course catalogue (`/dashboard/courses`) and high-fidelity lesson player (`/dashboard/courses/lesson/{id}`).
- [x] Replaceable media delivery boundary with time-limited HMAC playback tokens.
- [x] Advisory concurrency locking (`GET_LOCK` / `RELEASE_LOCK`) and database transactions for progress/completion.
- [x] Transactional outbox integration emitting `LECTURE_COMPLETED` events to `wp_cnm_learning_ledger`.
- [x] Replaceable WhatsApp notification boundary staging event contracts (`CNM_LECTURE_COMPLETION_V1`) with live dispatch disabled.
- [x] Dynamic `next_recommended_action` computation in dashboard snapshot pointing to sequential lessons.
- [x] Shared academic taxonomy integration (`wp_cnm_academic_subjects` > `topics` > `sub_topics`) and bidirectional Concept (RECONNECT) $\leftrightarrow$ Practice (REINFORCE) cross-linking.
- [x] Preserved 100% of existing historical data (Student 96 score row 167, 17 tool states, Student 95 row 24).

### Sprint 2: RECONNECT Concept Enhancements & Media Attachments
- [ ] Theory PDF and concept notes attachment uploader and viewer.
- [ ] Downloadable revision summaries linked to lecture modules.
- [ ] Direct linking from concept lessons to REINFORCE practice drills.
- [ ] Concept completion milestone badges in Student Journey timeline.

### Sprint 3: REINFORCE Problem-Solving Engine & Worked Solutions
- [ ] Problem set & practice exercise schema extensions.
- [ ] Stepwise worked solution video player with timestamped markers.
- [ ] Question-level bookmarking and "Try Before Viewing Solution" practice mode.
- [ ] Practice drill attempt tracking linked to `wp_cnm_review_queue_items`.

### Sprint 4: Bidirectional Cross-Program Highways & Doubts Escalation
- [ ] Bidirectional navigation widget (Jump to Concept $\leftrightarrow$ Jump to Practice).
- [ ] Autopsy-to-Concept remediation bridge: Weak sub-topics from mock exams link directly to recommended RECONNECT lectures.
- [ ] Question-linked doubt submission interface with faculty review inbox.

### Sprint 5: Shared Platform Capabilities & Comprehensive Cohort Intelligence
- [ ] Live webinar and interactive mentoring session schedule.
- [ ] Parent Observability Portal curriculum progress widgets.
- [ ] Cohort-wide learning analytics and curriculum completion reporting for administrators.
