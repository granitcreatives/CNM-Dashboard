# CNM Student OS: Dashboard Overview

This document establishes the product purpose, user goals, visual layout hierarchy, and user journey flows for the main dashboard of the CNM Student OS.

---

## 1. Purpose of the Dashboard
The CNM Student OS Dashboard is a premium SaaS portal designed to act as the cognitive command center for high-performing students preparing for major competitive exams (e.g., SAT, MCAT). 

Unlike standard dashboards that display flat metrics, the CNM Dashboard focuses on **cognitive orchestration**: it monitors mental state, tracks daily consistency, surfaces weak academic nodes, and coordinates focus-boosting exercises. It is designed to look and feel like a premium command line tool (similar to Linear or Raycast) that minimizes friction and maximizes visual focus.

---

## 2. Primary Student Goals
Every feature of the dashboard aligns to help the student achieve three core goals:
* **High Readiness:** Optimize mental state (sleep, emotional load, stress levels) before starting study blocks.
* **Flawless Consistency:** Maintain daily habit loops (streaks, checklists) to guarantee continuous learning.
* **Node Remediation:** Pinpoint academic weaknesses immediately and schedule active-recall exercises to shore up knowledge decay.

---

## 3. Dashboard Philosophy: Composition over Ownership
The CNM Dashboard is designed strictly as an **Orchestration Layer**, not a business logic layer. 
* **Decoupled Architecture:** The dashboard does not own, calculate, or store raw database metrics for specific widgets. It remains lightweight and visual-only.
* **Component Pipeline:** When a student loads `/dashboard`, the backend runs a composer service (`DashboardService`) that calls independent microservices. Each service queries its own database modules and returns structured payloads.
* **Plug-and-Play:** Future modules (e.g., Study Planner, Weakness Radar) plug directly into the dashboard composition pipeline without requiring modifications to the main dashboard container views.

```mermaid
graph TD
    DashboardController[Dashboard Controller] -->|Requests Summary| DashboardService[Dashboard Service Orchestrator]
    DashboardService -->|Queries| ReadinessService[Readiness Module]
    DashboardService -->|Queries| MissionService[Missions Module]
    DashboardService -->|Queries| BrainDumpService[Brain Dump Module]
    DashboardService -->|Queries| WeaknessService[Weakness Radar Module]
    DashboardService -->|Queries| StreakService[Streak/Habit Module]
    DashboardService -->|Queries| NotificationService[Notification Module]
```

---

## 4. Information Hierarchy

The visual layout of the desktop dashboard organizes widgets according to their urgency and user attention limits:

1. **Top Navbar (System Status & Global Utilities):** Contains search capabilities, active notifications counter, and profile status tags.
2. **Hero Welcoming Area (Immediate Focus Action):** Welcomes the student and displays their next urgent action (e.g., starting an active study session or performing a mental check-in).
3. **Core Performance Analytics Grid (Primary Metrics):**
   * **Cognitive Readiness:** Calculated score (0–100) reflecting focus potential.
   * **Predicted & Potential Rank:** Performance trends based on completed diagnostic tests.
   * **Study Streak:** Gamification indicator tracking continuous daily completions.
4. **Operational Action Grid (Daily Task Run Sheets):**
   * **Daily Missions Checklists:** List of focus objectives.
   * **Brain Dump Terminal:** Mental clarity entry launcher.
   * **Weakness Radar Map:** Node indicators flagging critical study topics.
5. **System Notifications & Quick Actions Drawer:** Real-time updates and quick keys to launch sessions.

---

## 5. Dashboard User Journey

The standard daily path for a student logging into the CNM Student OS is designed to optimize cognitive output:

```mermaid
sequenceDiagram
    participant Student
    participant Dashboard
    participant BrainDump as Brain Dump Module
    participant Focus as REFOCUS Timer
    
    Student->>Dashboard: 1. Logs in (Morning Check-in)
    Dashboard-->>Student: Displays low Readiness Score warning (e.g. 45%)
    Student->>BrainDump: 2. Launches Brain Dump (Clear mind log)
    BrainDump-->>Dashboard: Logs completed dump, calculates stress decay
    Dashboard-->>Student: Readiness updates to 85% (Optimal)
    Student->>Dashboard: 3. Views Daily Missions List
    Student->>Focus: 4. Launches "Study Session" (Primary Mission)
    Focus-->>Dashboard: Records focus telemetry (Success)
    Dashboard-->>Student: Updates Streak, updates Rank prediction
```

---

## 6. Rationale: Why Every Widget Exists

* **Hero Panel:** Gives the student a clear starting point immediately upon login, removing decision fatigue.
* **Readiness Card:** Visualizes cognitive state so students don't waste energy studying when severely fatigued or stressed, and recommends brain-dumping exercises when scores drop.
* **Predicted Rank Card:** Shows estimated exam outcomes to keep students motivated and aligned with their target score.
* **Potential Rank Card:** Encourages students by showing their estimated score limits if they complete all upcoming weaknesses remediation tasks.
* **Study Streak Card:** Uses behavioral psychology loops to encourage consistent daily engagement.
* **Daily Missions Card:** Acts as the actionable to-do list for the day, keeping the student on track.
* **Brain Dump Card:** Provides a mental pressure-release valve before study sessions, converting freeform thoughts into actionable tasks.
* **Weakness Radar Card:** Directs the student to topics requiring urgent review, preventing them from only studying subjects they are already comfortable with.
* **Notifications Card:** Alerts the student to new diagnostic results, parent updates, or habit reminders.
* **Quick Actions Card:** Keyboard-navigable panel to quickly boot timer modules, log cards, or access configurations.
