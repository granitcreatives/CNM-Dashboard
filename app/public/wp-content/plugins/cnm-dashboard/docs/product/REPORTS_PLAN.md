# Reports Module Product Plan

This document serves as the UX and product blueprint for the **Academic & Progress Reports** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: Allows parents and tutors to review, compile, and download formal weekly or monthly progress reports, and schedule automated email dispatches.
* **Target User**: Parents, Tutors, and Academic Tutors.
* **Required Permissions**: `cnm_view_parent_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The viewport splits into two main panels:
* **Section A (Recent Reports Table)**: A structured grid detailing previously generated reports:
  * Columns: Date range, student name, status (Generated, Emailed, Pending), and download triggers.
* **Section B (Report Configurations)**: Two panels:
  * **Custom Compiler Card**: Direct selectors for student name, start date, and end date.
  * **Dispatches Scheduler Card**: Frequency selections (Weekly on Sundays, Monthly, Off) and target email text fields.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "Reports" as active.
* **Primary Actions**:
  * **Compile Report Button**: Triggers the background builder to compile a custom PDF report.
  * **Download PDF Icon**: Triggers direct file downloads from storage.
  * **Save Schedule Button**: Registers custom cron intervals for report dispatches.

---

## 4. UI States

### Empty States
* **No Reports Logged**: If no reports have been compiled yet:
  * *Visual:* Graphic showing a folder with an empty file symbol.
  * *Text:* "You haven't compiled any progress reports yet."
  * *Action:* "Generate Custom Report" primary button.

### Loading States
* **Compilation Spinners**: When a user clicks "Compile Report", the button shows a loading spinner alongside a linear progress bar indicating PDF compilation progress.

### Error States
* **Failed Generation Alert**: If PDF compilation fails (e.g. database query timeout):
  * *Text:* "Unable to compile PDF. Please verify parameters and try again."

---

## 5. Future Integrations
* **Slack / WhatsApp Webhooks**: Send summaries directly to parent communications channels.
* **Tutor Annotations**: Allow tutors to attach custom text comments directly to the generated PDF.
