# CNM Rank Engine™ Overview

The **CNM Rank Engine™** is the cognitive core of the CNM Student OS. It aggregates student learning behaviors, focus telemetry, psychological state reports (Brain Dumps), and academic performance metrics to calculate live diagnostics. These diagnostics power gamified student dashboards, trigger notifications, provide parental visibility, and supply context to the AI Coach.

---

## 1. System Architecture & Boundaries

Consistent with the architectural standards defined in [DEVELOPMENT_RULES.md](file:///c:/Users/Preoator/Local Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/docs/DEVELOPMENT_RULES.md):
- **Calculation Isolation**: All calculations (scores, predicted ranks, streaks, radar logs) are handled strictly by dedicated domain service classes inside their respective modules (e.g. `CNM\Dashboard\Modules\RankEngine\Services\ReadinessService`).
- **Zero Calculations in Dashboard Layer**: The presentation-layer orchestration classes (e.g., `DashboardAggregator`) only gather completed DTO payloads from these services.
- **Unified Telemetry**: A central data collector listens to events across the workspace and feeds them into custom high-performance database tables.

### Orchestration Flow
```mermaid
graph TD
    UserEvent[Student/System Event] --> DataCollector[Data Collection Engine]
    DataCollector --> DB[(Custom Telemetry Tables)]
    DB --> Services[Individual Domain Services]
    
    subgraph Engine Services
        Services --> ReadinessServ[Readiness Service]
        Services --> RankServ[Rank Engine Service]
        Services --> StreakServ[Streak Service]
        Services --> WeaknessServ[Weakness Radar Service]
        Services --> MissionServ[Missions Service]
    end
    
    ReadinessServ --> DTOs[Domain DTOs]
    RankServ --> DTOs
    StreakServ --> DTOs
    WeaknessServ --> DTOs
    MissionServ --> DTOs
    
    DTOs --> Aggregator[Dashboard Aggregator]
    Aggregator --> Assembler[Dashboard DTO Assembler]
    Assembler --> SPA[SPA View Layer]
```

---

## 2. Directory Structure

All engine specifications and related code models are organized within the modular structure of the plugin:
```
wp-content/plugins/cnm-dashboard/
├── docs/
│   └── product/
│       └── rank-engine/
│           ├── RANK_ENGINE_OVERVIEW.md      (This file)
│           ├── READINESS_ENGINE.md
│           ├── PREDICTED_RANK_ENGINE.md
│           ├── POTENTIAL_RANK_ENGINE.md
│           ├── WEAKNESS_RADAR_ENGINE.md
│           ├── MISSION_ENGINE.md
│           ├── STREAK_ENGINE.md
│           ├── BRAIN_DUMP_ENGINE.md
│           ├── AI_INSIGHTS_ENGINE.md
│           └── DATA_COLLECTION_ENGINE.md
└── app/Modules/RankEngine/
    ├── Services/                            (Business logic & heuristics)
    ├── Repositories/                        (Custom table interfaces)
    └── DTO/                                 (Type-safe data transfer objects)
```

---

## 3. High-Level Central DTO Schema

To ensure seamless integration with the Dashboard Aggregator, the Rank Engine module exposes a unified aggregation DTO:

### `RankEngineAggregatedDTO`
- `studentId` (int): Unique identifier of the student.
- `readinessScore` (int: 0-100): Calculated current readiness score.
- `predictedRank` (string): The primary outcome trajectory metric (e.g., "AIR 8500").
- `preparationTier` (string): The secondary gamified motivational tier (e.g., "Gold").
- `potentialRank` (string): The maximum achievable rank based on performance ceiling (e.g., "AIR 500").
- `potentialTier` (string): The maximum achievable Preparation Tier (e.g., "Diamond").
- `streakCount` (int): Number of consecutive days habits were completed.
- `weaknessAreas` (array): List of high-priority weak topics mapped by the radar.
- `dailyMissions` (array): Current active daily missions (and completion status).
- `brainDumpAnalysis` (object): Sentiment summary and cognitive block detection markers.
- `aiInsights` (array): Curated bullet-point actions and contextual feedback snippets.
- `confidenceIndex` (float: 0.0 - 1.0): Unified assessment score representing data reliability.

---

## 4. Security & Role Mapping

Permissions follow the WordPress Role-Based Access Control (RBAC) definitions outlined in the system architecture:

| Role | Allowed Dashboard Views | Required Capabilities |
| :--- | :--- | :--- |
| **Student** | Student SPA Dashboard, AI Advisor interface, Missions list. | `cnm_view_student_dashboard` |
| **Parent** | Parent Summary Portal, weekly PDF reports, configuration. | `cnm_view_parent_dashboard` |
| **Admin** | Full telemetry diagnostics, overrides, database tools. | `manage_options` |

*Security Rule:* Under no circumstance can a student request or query data belonging to another student ID unless authorized as their designated parent/guardian under mapping relationships stored in the settings repository.

---

## 5. Cross-Engine Dependencies

```mermaid
graph TD
    DataCollection[Data Collection] --> Readiness[Readiness Engine]
    DataCollection --> Streak[Streak Engine]
    DataCollection --> BrainDump[Brain Dump Engine]
    
    Streak --> Mission[Mission Engine]
    Readiness --> Predicted[Predicted Rank]
    
    Predicted --> Potential[Potential Rank]
    
    BrainDump --> AI_Insights[AI Insights]
    Readiness --> AI_Insights
    Weakness[Weakness Radar] --> AI_Insights
    
    Weakness --> Mission
```

* **Data Collection** is the foundation. It logs inputs from all modules (REWIRE, REFOCUS, RISE) and writes them to telemetry.
* **Streak Engine** triggers the status of Daily Missions and influences the Confidence Index.
* **Brain Dump Engine** feeds cognitive state indicators into the AI Insights and potential rank modifiers.
* **Weakness Radar** dynamically modifies Daily Missions to target knowledge gaps directly.
* **AI Insights** consumes outputs from all engines to write natural language recommendations.
