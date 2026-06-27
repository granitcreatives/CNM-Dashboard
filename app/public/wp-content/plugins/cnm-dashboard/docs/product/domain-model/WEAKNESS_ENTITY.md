# Weakness Entity

The **Weakness Entity** represents a precise knowledge gap identified at the topic and sub-topic levels (rather than a broad subject level) based on student performance.

---

## 1. Purpose
To target academic struggles with high granularity, allowing the system to direct practice missions and study blocks precisely where the student needs improvement.

---

## 2. Ownership
The entity is generated automatically by the system diagnostics engine and belongs to the Student Entity.

---

## 3. Visibility Rules
- **Student**: Full visibility of their active weakness nodes, sub-topic details, and verification criteria on their study dashboard.
- **Parent**: Visibility of active topics and sub-topics mapped as "Focus Areas" in the Parent Portal.
- **Admin**: Full view access.

---

## 4. Lifecycle
- **Identified**: Created after a student logs incorrect answers on a specific sub-topic.
- **Practicing**: The student completes a focused study session or a daily mission targeting this specific node.
- **Resolved**: The student demonstrates mastery by answering subsequent quiz questions correctly, archiving the node.

---

## 5. Relationships
- **Student**: Has a *Many-to-One* relationship (a Student has many active/resolved Weakness nodes).
- **Test**: Link to the source quiz or exam where the incorrect answers occurred.
- **Missions**: Triggers the generation of daily remediation missions targeting the node's specific sub-topic.

---

## 6. Creation Events
- **Assessment Error**: Fired when a student submits a quiz and answers tagged questions incorrectly, triggering the creation of a weakness node.

---

## 7. Update Events
- **Practice Session Logged**: The student completes a focus block on the topic, reducing the node's gravity/urgency index.
- **Verifying Quiz Passed**: The student answers questions correctly, changing status to Resolved.

---

## 8. Deletion Rules
- **Archiving of Mastery**: A resolved weakness node is never deleted; it is archived as a "Mastery Record" to show progress history.
- **Reset**: Unresolved nodes can be cleared if a student resets their academic track.

---

## 9. Privacy Rules
- **Non-punitive Reporting**: High-level focus areas are visible to parents, but individual incorrect question logs are hidden to prevent parental micromanagement.

---

## 10. Future Expansion Opportunities
- **AI Practice Generation**: Automatically generate customized practice worksheets and flashcards targeting the specific sub-topic represented by the active Weakness Entity.
