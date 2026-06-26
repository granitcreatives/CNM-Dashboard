# Dashboard Infrastructure Implementation

This document provides a detailed breakdown of the **Dashboard Infrastructure Layer** (Module 1), detailing the class mappings, orchestration flow, domain/view model separations, repository specifications, and UI component usage guidelines.

---

## 1. Architectural Overview

The dashboard does not collect or query database records directly inside controllers or central repositories. Instead, it utilizes a decoupled pipeline built on a service-aggregator-assembler pattern:

```mermaid
graph TD
    Controller[DashboardController] -->|Resolves| Service[DashboardService]
    Service -->|1. Aggregates| Aggregator[DashboardAggregator]
    Service -->|2. Queries Config| Repository[DashboardRepository]
    Service -->|3. Translates| Assembler[DashboardAssembler]
    
    Aggregator -->|Readiness Summary| S1[ReadinessService]
    Aggregator -->|Missions Summary| S2[MissionService]
    Aggregator -->|Brain Dump Summary| S3[BrainDumpService]
    Aggregator -->|Weakness Radar| S4[WeaknessRadarService]
    Aggregator -->|Notifications Summary| S5[NotificationService]
    
    S1 -->|Returns| D1[ReadinessDTO]
    S2 -->|Returns| D2[MissionsSummaryDTO & StreakDTO]
    S3 -->|Returns| D3[BrainDumpDTO]
    S4 -->|Returns| D4[WeaknessRadarDTO]
    S5 -->|Returns| D5[NotificationsSummaryDTO]
    
    Aggregator -->|Bundles| AggData[DashboardAggregatedData]
    Assembler -->|Maps AggregatedData| FinalDTO[DashboardDTO]
    Controller -->|Passes DTO| View[Student/Parent Shell View]
```

---

## 2. Core Pipelines & Responsibilities

> [!IMPORTANT]
> **Business Metrics Calculation Boundary**: The Dashboard module (including `DashboardService`, `DashboardAggregator`, `DashboardAssembler`, and its controllers) must never perform business calculations or metrics processing. All metrics (such as Readiness score, predicted rank, streaks, dump statistics, and weakness scores) must be calculated exclusively by their respective modular domain services. The Dashboard layer's sole purpose is orchestrating calls to these services and assembling the resulting domain DTOs into the presentation DTO.

### A. DashboardAggregator
* **Namespace**: `CNM\Dashboard\Services`
* **Purpose**: Coordinates calls to individual feature services to collect telemetry data.
* **Outputs**: Returns a strongly typed `DashboardAggregatedData` wrapping domain DTOs.
* **Refinement**: No database queries, no arrays returned.

### B. DashboardAssembler
* **Namespace**: `CNM\Dashboard\Services`
* **Purpose**: Acts as the presentation mapper. It transforms raw domain data into a view-ready `DashboardDTO`.
* **Refinement**: Performs formatting tasks (e.g., generating user greetings, wrapping badges, or preparing status flags) to keep templates clean of logic checks.

### C. DashboardService
* **Namespace**: `CNM\Dashboard\Services`
* **Purpose**: Central orchestrator. Runs the pipeline: resolves configuration details from the repository, queries the aggregator, translates via the assembler, and delivers the finalized `DashboardDTO`.

### D. Repository Isolation
* **DashboardRepository**: Manages *only* dashboard-specific configurations, user widget layout positions, or active state overrides.
* **Feature Repositories**: Sub-features (e.g., `Missions`, `Readiness`) must write and query their own separate database tables via independent repositories. The `DashboardRepository` must never access feature-specific data directly.

---

## 3. Data Transfer Objects (DTOs)

The system enforces strict type safety using class-based DTOs under `app/DTOs/`:

| DTO Class | Properties | Source |
| :--- | :--- | :--- |
| `ReadinessDTO` | `int $score`, `string $status`, `int $timestamp` | `ReadinessServiceInterface` |
| `MissionsSummaryDTO` | `int $completedCount`, `int $totalCount`, `array $missionsList` | `MissionServiceInterface` |
| `StreakDTO` | `int $streakCount`, `bool $isFrozen`, `int $freezeCardsLeft` | `MissionServiceInterface` |
| `BrainDumpDTO` | `int $countToday`, `int $lastCompletedAt` | `BrainDumpServiceInterface` |
| `WeaknessRadarDTO` | `array $weaknesses` | `WeaknessRadarServiceInterface` |
| `NotificationsSummaryDTO`| `int $unreadCount`, `array $alertsList` | `NotificationServiceInterface` |
| `DashboardAggregatedData`| Combines all sub-feature DTOs. | `DashboardAggregator` |
| `DashboardDTO` | Mapped variables (e.g., `$greeting`, `$userName`, `$missionsList`) ready for templates. | `DashboardAssembler` |

---

## 4. Reusable Frontend UI Components

To maintain consistent styling under the **CNM Design System** (matte black background, primary gold accents, sans-serif Inter typography), all widgets must be assembled using reusable templates in `templates/components/`:

### A. Component Registry

* **`hero-card`**: Dynamic welcome header widget displaying the personalized greeting, current streak, active target exams, and quick action redirects.
* **`progress-ring-card`**: Custom SVG circular rings detailing status metrics (e.g. Cognitive Readiness percentage) alongside context details.
* **`statistic-card`**: Flat data cards emphasizing numeric progress (e.g. Streak counts) and subtitle flags.
* **`chart-card`**: Wrapper registering chart instances dynamically without tying template logic to vendor graphing libraries.
* **`cta-button`**: Standard gold-filled (`primary`) or dark-gray bordered (`secondary`) button triggers.
* **`empty-state`**: Placeholders for modules lacking content logs.
* **`loading-state` & `error-state`**: Status placeholders for focus panels or widget sections.

### B. View Invocation Example

```php
// Call standard view renderers using the cnm_view helper:
echo cnm_view('components/statistic-card', [
    'title' => 'Study Streak',
    'value' => $streakCount,
    'unit' => 'Days',
    'badge' => "{$freezeCardsLeft} Freezes Left",
    'footer_text' => 'Streak freezes safeguard midnight resets.'
]);
```

---

## 5. Chart Abstraction Architecture

To facilitate switching charting libraries (e.g. from Canvas-based to SVG engines) in the future:

1. **`ChartConfig`**: Encapsulates chart types, datasets, labels, and theme settings.
2. **`ChartContainer`**: Renders container elements (`<canvas>` and wrappers) injecting configurations via HTML `data-chart-config` attributes.
3. **`ChartRenderer`**: Instantiated via IoC container to handle actual canvas-mounting triggers.
