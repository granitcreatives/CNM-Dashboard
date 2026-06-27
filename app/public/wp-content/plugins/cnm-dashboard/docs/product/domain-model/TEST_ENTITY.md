# Test Entity

The **Test Entity** represents an academic assessment event (such as a school exam, class quiz, or prep exercise) that contains performance records and question metadata mapped to specific topics and sub-topics.

---

## 1. Purpose
To model academic milestones and evaluations, providing raw performance metrics (scores, incorrect answer tags, difficulty ratios) that feed into the student's academic profile and diagnostics.

---

## 2. Ownership
The entity is owned by the course or school curriculum manager. When a student completes a test, they own the individual *Attempt* or *Score Log* instance generated.

---

## 3. Visibility Rules
- **Student**: Full visibility of the test questions (once taken), detailed score percentages, and topic-level breakdowns.
- **Parent**: Visibility of the overall test score, subject classification, and trajectory trends. Question-level details are generally hidden to focus on high-level topic review.
- **Admin**: Full control.

---

## 4. Lifecycle
- **Draft**: The test structure and questions are being compiled by the content manager.
- **Active**: The test is published and available for students to take.
- **Completed**: The student has submitted their answers, and scores have been locked.
- **Archived**: The test is retired from the active syllabus. Historical scores are preserved, but no new attempts are allowed.

---

## 5. Relationships
- **Student**: Has a *Many-to-Many* relationship through attempts (many Students take many Tests).
- **Weakness**: Has a *One-to-Many* relationship (incorrect answers on specific tagged questions in a Test generate or escalate active Weakness Nodes for a Student).
- **Scorecard**: Has a *Many-to-One* relationship (multiple test results are summarized in a weekly/monthly Scorecard).
- **Missions**: Indirect relationship (upcoming Test dates trigger the generation of daily preparation missions).

---

## 6. Creation Events
- **Curriculum Sync**: Instantiated when external school syllabi are imported.
- **Quiz Builder Event**: Created when an admin publishes a custom assessment within the platform.

---

## 7. Update Events
- **Attempt Submission**: Triggered when a student finishes and submits an active quiz.
- **Grading Update**: Triggered when scores are adjusted or graded by an instructor.

---

## 8. Deletion Rules
- **Archive Isolation**: A Test Entity that has active student attempts linked to it cannot be deleted from the database. It must be archived to preserve the integrity of student historical records.
- **Draft Deletion**: Unused draft tests can be deleted freely.

---

## 9. Privacy Rules
- **Access Control**: Test scores are protected, visible only to the individual student, their linked parents, and course administrators.
- **Anonymized Aggregation**: Test scores may be aggregated to calculate cohort averages without exposing the student's identity.

---

## 10. Future Expansion Opportunities
- **Adaptive Testing**: Allow tests to automatically adjust question difficulty in real time based on the student's ongoing correct/incorrect answer ratio during the session.
