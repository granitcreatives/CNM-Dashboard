# Module Plan

This document outlines the design and responsibilities of the feature modules for the **CNM Student Dashboard**. 

To maintain clean architecture and scalable code, features are organized into isolated modules under the [modules/](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/modules/index.php) directory.

---

## 1. Modular Architecture & Lifecycle
Every feature acts as an independent sub-application. A module directory must follow a standard structure:
```
modules/
└── {ModuleName}/
    ├── Controllers/         # REST API controllers
    ├── Models/              # Database access models
    ├── Services/            # Core business logic handlers
    ├── Views/               # PHP rendering templates (if applicable)
    └── {ModuleName}Module.php # Main bootstrapper class for the module
```
* **Class Namespace**: Modules live under the root namespace `CNM\Dashboard\Modules\{ModuleName}`. For example, the class file `/modules/AiCoach/AiCoachModule.php` maps to `CNM\Dashboard\Modules\AiCoach\AiCoachModule`.
* **Inter-Module Communication**: Modules must never instantiate other modules' classes directly. They communicate exclusively via standard WordPress filters and hooks or PHP event dispatches, keeping modules decoupled.

### Boot sequence & Lifecycle
```mermaid
graph TD
    A[Discover Config Active Keys] --> B[Map to CNM Module Classes]
    B --> C[DFS Dependency Sorting]
    C --> D[Run register on all modules]
    D --> E[Run boot on all modules]
```
1. **Discovery**: The `ModuleManager` reads active module keys and their corresponding boolean values from `config/modules.php` (e.g. `'ai-coach' => false`). If a module is mapped to `false`, it acts as a disabled feature flag, bypassing instantiation and registration completely.
2. **Namespace Conversion**: If the module flag is `true`, the manager dynamically converts its key to PascalCase (e.g. `AiCoachModule`) inside namespace `CNM\Dashboard\Modules\AiCoach`.
3. **Dependency Check & Topological Sorting**: The bootstrapper resolves the dependency tree by reading each module's `getDependencies()` method. It sorts modules topologically to ensure base services load first, failing gracefully with a log warning if a module is missing, and throwing a fatal exception if circular loops are detected.
4. **Registration (`register()`)**: Iterates through the sorted modules, executing service container bindings and settings registrations.
5. **Booting (`boot()`)**: Runs on sorted modules to wire actions, hooks, and register API endpoints.

---

## 2. Module Specifications

### A. Core Platform Modules

#### 1. Dashboard Module
Provides the main application frame, manages global states, sidebar navigations, and embeds the interactive frontend SPA scripts into WordPress admin pages or public shortcodes.
* **Key Tasks**: SPA assets enqueueing, global page rendering, dashboard initialization payloads.

#### 2. Student Module
Manages student-specific accounts, levels, streaks, profile details, and preferences.
* **Key Tasks**: Calculating streak updates (checking consecutive daily logs), handling grade thresholds, onboarding steps.

#### 3. Parent Module
Controls parent accounts, handles connecting parents to students, verification requests, invitations, and access controls.
* **Key Tasks**: Inviting student accounts via tokenized URLs, managing permissions (toggling what telemetry parents can view).

---

### B. Cognitive and Focus Tools

#### 4. REWIRE Module
An interactive mental framing tool. Guiding students to log their mental state, reframe challenges positively, and write journal entries.
* **Key Tasks**: Formatting journal entry logging, tracking mood improvement metrics, saving encrypted logs.

#### 5. REFOCUS Module
A study timer (e.g. Pomodoro tracker) that logs focus intervals, records study habits, and allows users to input distraction events to calculate a "focus ratio".
* **Key Tasks**: Timing logic API, analytics log entries for focus intervals, distraction levels reporting.

#### 6. RISE Module
A daily habit-building system. Students define and track habits related to sleep, study prep, and exercise.
* **Key Tasks**: CRUD operations for goals/habits, weekly compliance reporting, integration with streak engines.

---

### C. Intelligence and Reporting

#### 7. Analytics Module
Processes raw log events (REWIRE, REFOCUS, RISE) into metrics like daily usage time, completion rates, and average focus ratios.
* **Key Tasks**: Relational database queries for aggregate metrics, data payload formatting for charts.

#### 8. Reports Module
Formats student analytics into clean, user-friendly reports. Automatically emails parents/tutors reports at regular intervals.
* **Key Tasks**: Generating PDF progress reports, scheduling cron jobs for weekly report emails.

#### 9. AI Coach Module
An interactive AI chatbot. It uses a secure gateway (e.g. OpenAI API, Claude) to provide students with feedback, motivation, and study advice.
* **Key Tasks**: Call OpenAI API with custom safety prompts, encrypt chat history, parse answers, manage tokens.

---

### D. Utility Modules

#### 10. Notifications Module
Sends real-time notifications to users. Channels include dashboard alerts, emails, push notifications, and SMS alerts.
* **Key Tasks**: Email formatting (`wp_mail`), browser push integration, SMS API triggers (e.g. Twilio), managing read/unread states.

#### 11. Settings Module
Manages application-wide configurations, billing tier checks, licensing, and API integrations keys.
* **Key Tasks**: System settings UI panels, Stripe checkout endpoints validation, billing tier limits enforcement.
