# CNM Data Collection Engine Specification

The **Data Collection Engine** is the telemetry gathering core of CNM Student OS. It listens for student interactions, focus session telemetry, routine answers, and planner check-offs, sanitizes the data, and writes it to high-performance custom database tables. This provides a reliable data foundation for all other engines.

---

## 1. Core Specification Details

### Purpose
To capture, sanitize, and persist all user-generated study telemetry, habit completions, and performance logs, ensuring high-fidelity data feeds for the calculation engines.

### Student Problem Solved
If database writes are laggy, incomplete, or easily lost, the student's dashboard will display inaccurate streaks, out-of-date readiness scores, and wrong mission states. This breaks trust in the platform and frustrates the student. The telemetry collection must be fast, robust, and non-blocking.

### Inputs
- **Focus Session Events**: Start, pause, resume, and completion timestamps, along with self-reported distraction events.
- **Habit Logs**: Completion status of daily routines (REWIRE, REFOCUS, RISE).
- **Assessment Submissions**: Quiz IDs, question tags, and correct/incorrect answer logs.
- **Planner Interactions**: Task check-offs, due date shifts, and priority changes.
- **User Metadata**: Student ID, session ID, and device characteristics (e.g., mobile vs desktop).

### Outputs
- Clean, index-ready records written to custom database tables.
- Standardized telemetry events dispatched to the WordPress hook registry to trigger real-time recalculations.

### Data Sources
Persists data directly to optimized custom database tables managed via WordPress's `$wpdb` abstraction layer:
- `cnm_telemetry_logs`: General events, habits, focus durations, and distractions.
- `cnm_brain_dump_logs`: Self-reports, moods, and reflections.
- `cnm_student_missions`: Daily task assignments and completion states.

---

## 2. Methodology & High-Level Logic

### Calculation Approach
The engine runs as a lightweight, background listener. When a telemetry event is fired from the client SPA:
1. **Sanitization & Security**:
   - Sanitizes text inputs using `sanitize_text_field()`.
   - Validates integers (Student ID, durations) using `absint()`.
   - Checks session Nonces using `wp_verify_nonce()`.
2. **Prepared Database Writes**:
   - All writes are prepared using `$wpdb->prepare()` to prevent SQL injection.
3. **Derived Metrics Calculation**:
   - For focus sessions, it calculates the **Focus Ratio**:
     `Focus Ratio = (Study Duration - Distraction Deductions) / Study Duration`
     *Distraction Deductions* are calculated based on the number of pauses and self-reported distractions.
4. **Event Dispatch**:
   - Fires standard WordPress hooks (e.g., `do_action('cnm_focus_session_completed', $studentId, $focusRatio)`) to alert other engines to update their calculations.

*Heuristic data-health check:* If a focus session is logged with a duration of 0 or greater than 12 hours, the engine flags it as an "outlier" and holds it for verification to prevent skewing the student's metrics.

### Data Quality Index (Confidence Score)
- Calculates a **Data Quality Score (0.0 to 1.0)** based on data completeness:
  - Checks if required payload parameters are present.
  - Detects duplicate submissions (using session IDs) and discards them.

---

## 3. Transparency & Visibility Rules

### Student Visibility Rules
- **Silent Background Run**: The engine runs silently to prevent performance lag on the user interface.
- **Sync Status**: A subtle checkmark indicator appears on the dashboard header to confirm that study activity has been successfully synced and saved.

### Parent Visibility Rules
- **No Direct Telemetry Feed**: Raw telemetry rows (such as exact click times or pause records) are not visible to parents, preventing micromanagement. Parents see only the high-level metrics compiled by the other engines.

---

## 4. AI & Integration Scope

### Future AI Opportunities
- **Fraud & Outlier Detection**: Train an anomaly detection model to identify if a student is leaving a focus session timer running without studying to game the rank system.
- **Adaptive Logging Frequency**: Adjust telemetry checking intervals dynamically based on student engagement patterns.

### Dependencies
- **WordPress Database Engine (`$wpdb`)**: Provides the database interface.
- **Application Kernel**: Boots the telemetry listener.
