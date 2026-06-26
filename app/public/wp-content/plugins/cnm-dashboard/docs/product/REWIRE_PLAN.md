# REWIRE Module Product Plan

This document serves as the UX and product blueprint for the **REWIRE Cognitive Workout** module screen.

---

## 1. Core Profile & Metadata
* **Purpose**: An interactive step-by-step cognitive training wizard. Guides students to evaluate their emotional state, record a academic challenge, and reframe it into positive, actionable statements (building grit and growth mindsets).
* **Target User**: Students.
* **Required Permissions**: `cnm_view_student_dashboard` capability.

---

## 2. Layout & Wireframe Grid (Wizard Flow)
The interface is centered in a single-column container:
* **Progress Stepper Header**: Horizontal line showing step numbers (1 to 4) dynamically updating active states.
* **Main Wizard Container**: A glassmorphic card wrapping the active step forms:
  * **Step 1 (Pre-Mood Evaluation)**: Vertical sliders querying "How are you feeling right now?" (Scale 1–10).
  * **Step 2 (The Challenge Log)**: A text area asking "What is a challenging situation you faced today?" (e.g. failing a chemistry quiz).
  * **Step 3 (The Positive Reframe)**: Side-by-side text blocks showing:
    * *Left:* "The Fixed Mindset thought" (Auto-suggested based on Step 2).
    * *Right:* "The Growth Mindset Reframe" (Student edits this block, with placeholder examples).
  * **Step 4 (Post-Mood Evaluation)**: Sliders querying mood scales after the positive reframing exercise, accompanied by a final text area for free-form journaling.

---

## 3. Navigation & Actions
* **Sidebar Selection**: Highlights "REWIRE" as active.
* **Primary Actions**:
  * **Next Step Button**: Moves wizard forward, validating input fields first.
  * **Previous Step Button**: Moves wizard back, preserving entered text.
  * **Save & Complete Button (Step 4)**: Encrypts inputs, dispatches the REST API request, updates active streaks, and loads success dialog overlays.

---

## 4. UI States

### Empty States
* **Daily Completion State**: If a student visits the REWIRE tab after already completing their daily exercise:
  * *Visual:* Golden circular trophy icon.
  * *Text:* "You have completed your REWIRE workout for today! Current Streak: 12 days."
  * *Action:* "Review Today's Reframe" text action.

### Loading States
* **Wizard Skeletons**: Centered card skeleton showing layout boxes representing step headers and text input boxes.

### Error States
* **Input Validation Alerts**: Floating warnings beneath empty fields if user clicks "Next" without typing:
  * *Visual:* Soft red tooltip borders.
  * *Text:* "Please share a challenge you faced today. Even small logs count!"

---

## 5. Future Integrations
* **Text Cryptography**: Encrypts text entry logs inside the database using industry-standard AES-256 protocols to guarantee privacy.
* **AI Sentiment Suggestions**: Connects with the AI Coach to suggest growth-mindset reframings if a student struggles to write their own.
