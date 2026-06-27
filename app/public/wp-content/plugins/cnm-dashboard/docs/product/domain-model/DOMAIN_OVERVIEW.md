# CNM Student OS Domain Overview

This document provides a conceptual overview of the **CNM Student OS Domain Model**. It establishes the logical boundaries, vocabulary, and core business goals that define the platform's educational intelligence environment.

---

## 1. Domain Context & Vision

The CNM Student OS is designed as a learning orchestration framework. Rather than acting as a static progress dashboard, the system centers on tracking student habits, cognitive readiness, real-time trajectory predictions, and precise learning gaps. 

By modeling students as multi-dimensional learners with distinct academic performance thresholds, focus capacities, and emotional workloads, the platform serves as an interactive feedback loop that bridges the gap between students, parents, and support resources (such as tutors or AI coaches).

---

## 2. Core Entities

The CNM Student OS domain comprises the following core logical entities:

| Entity | Domain Role |
| :--- | :--- |
| **Student** | The primary learning participant, owner of streaks, missions, and telemetry logs. |
| **Parent** | An authorized guardian linked to one or more students, providing guidance and monitoring. |
| **Test** | An academic assessment event covering specific topics and sub-topics. |
| **Scorecard** | The historical record aggregating academic and behavioral metrics. |
| **Readiness** | A real-time diagnostic of a student's mental and physical capacity to study. |
| **Weakness** | A granular tracking node marking unmastered topics or sub-topics. |
| **Mission** | An actionable daily micro-task targeting habits, review, or preparation. |
| **Streak** | A record of consecutive active learning days with built-in grace protections. |
| **Brain Dump** | A qualitative reflection block capturing mood, stress, and self-reported blocks. |
| **Focus Session** | A timed study session tracking duration, focus, and distractions. |
| **Notification** | An alert or recommendation dispatched to students or parents. |
| **Goal** | An aspirational academic target that the student actively works to achieve. |

---

## 3. High-Level Domain Boundaries

```mermaid
graph TD
    subgraph Core User Domain
        Student[Student Entity]
        Parent[Parent Entity]
    end
    
    subgraph Activity & Habits Domain
        Focus[Focus Session Entity]
        Streak[Streak Entity]
        BrainDump[Brain Dump Entity]
    end
    
    subgraph Academic Diagnostics Domain
        Test[Test Entity]
        Weakness[Weakness Entity]
        Scorecard[Scorecard Entity]
    end
    
    subgraph Action & Guidance Domain
        Mission[Mission Entity]
        Goal[Goal Entity]
        Notification[Notification Entity]
        Readiness[Readiness Entity]
    end
    
    Student --> Parent
    Student --> Activity
    Student --> Academic
    Student --> Guidance
```

---

## 4. Key Security & Privacy Axioms

- **Student Trust Boundary**: Qualitative reflections and raw text inputs are strictly private to the student. They are processed to generate high-level aggregated indicators for parents, ensuring parent visibility does not break student trust.
- **Granular Precision**: Learning gaps (Weaknesses) must be mapped to specific sub-topics (not broad subjects) to provide precise, actionable review paths.
- **Zero Raw SQL/DB Assumptions**: The specifications describe logical entities and their relationships. Data persistence mechanisms are completely decoupled.
