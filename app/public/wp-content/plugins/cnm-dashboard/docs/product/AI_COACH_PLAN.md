# AI Coach Module Product Plan

This document serves as the UX and product blueprint for the **AI Study Coach Chatbot** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: An interactive, growth-mindset AI chatbot helping students organize study plans, manage stress, and receive guidance on routines.
* **Target User**: Students (Tutors/Parents have read-only audit log visibility).
* **Required Permissions**: `cnm_view_student_dashboard` capability.

---

## 2. Layout & Wireframe Grid
The layout uses a split-screen design:
* **Section A (Conversation Threads Sidebar)**: Left column containing previous chat dates list allowing students to select historical logs.
* **Section B (Chat Window Container)**: Right column:
  * **Chat History Stream**: Chronological list of message bubbles:
    * *Student Bubbles:* Aligned right, Electric Indigo background.
    * *AI Coach Bubbles:* Aligned left, Slate Coal glassmorphic background with custom coaching avatar icon.
  * **Quick Prompts Cards Carousel**: Floating cards above the text box containing pre-defined prompts (e.g. "Create a study plan for biology", "I'm feeling stressed about an exam").
  * **Input Bar**: Centered footer box containing input textarea, file attachment clip (optional), and the send icon.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "AI Coach" as active.
* **Primary Actions**:
  * **Send Button**: Appends student query message, clears textarea, and triggers typing animation status.
  * **Quick Prompt Selection**: Tapping a prompt auto-populates the chat stream and triggers the query immediately.
  * **Clear Conversation Option**: Wipes active chat streams, archiving logs.

---

## 4. UI States

### Empty States
* **First Chat Session**: If no message logs exist:
  * *Visual:* Coaching robot avatar doing a soft hover animation.
  * *Text:* "Hi! I am your CNM AI Coach. I'm here to help you build great focus habits. What are we studying today?"
  * *Action:* Carousel of suggested quick prompts.

### Loading States
* **Typing Indicator**: When waiting for API responses, a message bubble with three pulsing dots is shown (`.cnm-typing-indicator`).

### Error States
* **API Offline Alert**: If the OpenAI/Claude gateway fails:
  * *Text:* "The AI Coach is currently offline. Rest assured, your message is queued."

---

## 5. Future Integrations
* **System Prompt Safety Filters**: Filters out toxic inputs, and auto-forwards emergency flags to parents/counselors if self-harm or unsafe intent is parsed.
* **Progress Reports Synergy**: The AI reads the student's study planner database to offer hyper-targeted tips (e.g. "I notice your algebra test is in 3 days. Shall we run a focus timer?").
