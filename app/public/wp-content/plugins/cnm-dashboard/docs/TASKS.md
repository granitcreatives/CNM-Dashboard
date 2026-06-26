# Project Roadmap & Tasks

This document tracks the milestones and development roadmap for the **CNM Student Dashboard**.

---

## Roadmap Overview

```mermaid
gantt
    title CNM Student Dashboard Milestone Roadmap
    dateFormat  YYYY-MM-DD
    section Core Infrastructure
    Milestone 1 :active, 2026-06-26, 1d
    Milestone 2 :active, 2026-06-26, 1d
    Milestone 3 :active, 2026-06-26, 1d
    Milestone 4 :active, 2026-06-26, 1d
    Milestone 5 :active, 2026-06-26, 1d
    section Features & UI
    Milestone 6 :active, 2026-06-26, 2d
    Milestone 7 : 2026-06-28, 4d
    Milestone 8 : 2026-07-02, 5d
    Milestone 9 : 2026-07-07, 8d
    Milestone 10 : 2026-07-15, 10d
    section Portal & Launch
    Milestone 11 : 2026-07-25, 7d
    Milestone 12 : 2026-08-01, 6d
```

---

## Milestone Status Checklist

### [x] Milestone 1: Project Foundation & Documentation Scaffolding
*Goal: Setup plugin folders, browsing protection files, and establish development blueprints.*
* [x] Establish the root plugin folder structure (`app/`, `assets/`, `config/`, etc.).
* [x] Create directory-browsing protection indexes in all directories.
* [x] Formulate initial design blueprints inside `docs/`.
* [x] Confirm clean detection by WordPress.

---

### [x] Milestone 2: Application Kernel & Core Environment
*Goal: Connect the plugin entry point, autoload namespaces, establish the reflection container, and set configurations.*
* [x] Setup standard PSR-4 autoload mapping without external Composer constraints.
* [x] Create the central `Application.php` kernel and `Container.php` IoC managers.
* [x] Register configuration managers to pull data dynamically from files under `config/`.
* [x] Standardize namespaces to the `CNM\Dashboard` convention.
* [x] Simplify logging to map directly to PHP native `error_log()`.

---

### [x] Milestone 3: Modular Subsystem Foundations
*Goal: Build Module Manager, View render engine, Asset Manager, and Router architecture.*
* [x] Implement the Module system interface, abstract base class, and discovery manager.
* [x] Support DFS topological sorting for module dependencies and graceful error fail-safes.
* [x] Build the View render engine supporting layouts, templates, and scope-safe variables extractions.
* [x] Build the Asset Manager class supporting enqueues, registrations, and cache-busting versioning.
* [x] Implement the Router foundation supporting MVC callbacks resolution and REST parameter conversions.

---

### [x] Milestone 4: Authentication & Dashboard Entry Points
*Goal: Setup authentication services, web route matching, middlewares, and dashboard shells.*
* [x] Build the `AuthenticationManager` wrapping native WordPress session cookie authentication.
* [x] Build the `AuthorizationService` mapping roles (student, parent, admin) to WP capabilities.
* [x] Implement middlewares pipeline (`LoginMiddleware`, `GuestMiddleware`, `StudentRoleMiddleware`, `ParentRoleMiddleware`).
* [x] Extend the `Router` to capture front-facing web page routes (`/dashboard` and `/parent`) and execute middleware pipelines.
* [x] Create the `DashboardController` rendering template views and layouts.
* [x] Implement a configuration-driven Feature Flag system in the `ModuleManager`.

---

### [x] Milestone 5: Dashboard Shell & Frontend Application Foundation
*Goal: Set up responsive HTML/CSS/JS shell layout views, placeholders navigation, and theme asset isolation.*
* [x] Build the master layout container (`templates/layouts/dashboard.php`) implementing style isolation.
* [x] Create sidebar, header, and workspace page layouts inside `student-shell.php` and `parent-shell.php`.
* [x] Craft modern dark glassmorphic CSS styling rules under `assets/css/app.css`.
* [x] Write Vanilla JS routers in `assets/js/app.js` to control hash-routed placeholders page switches.
* [x] Integrate hamburger menus drawer triggers to support tablets and mobile views.
* [x] Add dynamic user initial avatar prints and metadata name/role details in headers.

---

### [x] Milestone 6: CNM Design System Architecture
*Goal: Establish structural design blueprints and token systems for brand, sizing, and accessibility.*
* [x] Create core design system principles documentation (`DESIGN_PRINCIPLES.md`).
* [x] Define color variable hierarchies supporting brand and state colors (`COLOR_SYSTEM.md`).
* [x] Structure typography scales and fluid sizing rules (`TYPOGRAPHY.md`).
* [x] Formulate 8px grid layout variables and radius rules (`SPACING_SYSTEM.md`).
* [x] Establish SVG standards and micro-animation helper classes (`ICONOGRAPHY.md`).
* [x] Detail behavior and state specs for all 20 layout components (`COMPONENT_GUIDELINES.md`).
* [x] Define motion easings, durations, and transitions rules (`ANIMATION_GUIDELINES.md`).
* [x] Specify tablet sidebar collapse and mobile menu media breakpoints (`RESPONSIVE_GUIDELINES.md`).
* [x] Document WCAG contrast, keyboard navigation, and focus standards (`ACCESSIBILITY.md`).
* [x] Implement CSS values and theme overlays (Pending UI references).

---

### [x] Milestone 7: Dashboard Infrastructure (Module 1)
*Goal: Build the backend and frontend infrastructure for the Dashboard Orchestration Layer, separating data aggregation from presentation using strongly typed DTOs and abstract charts.*
* [x] Create DTOs and Domain Value Objects (`app/DTOs/`)
* [x] Create Service Contracts (`app/Contracts/`)
* [x] Create Temporary Services (`app/Services/Temp/`)
* [x] Create Chart Abstraction Infrastructure (`app/Services/Charts/`)
* [x] Create Dashboard Core Classes (Aggregator, Assembler, Service, Repository)
* [x] Register DashboardServiceProvider & update `config/services.php`
* [x] Add `cnm_view` helper in `app/helpers.php`
* [x] Update `DashboardController` to load DTO payloads
* [x] Create Reusable UI Components inside `templates/components/`
* [x] Refactor shells (`student-shell.php` and `parent-shell.php`) to use components
* [x] Update documentation (`docs/SYSTEM_ARCHITECTURE.md` and `docs/product/dashboard/DASHBOARD_IMPLEMENTATION.md`)
* [x] Verify execution in browser

---

### [ ] Milestone 8: Database Schema & Migrations
*Goal: Implement custom table migrations and runners on plugin activation.*
* [ ] Write migration engines and schema runner classes under `database/`.
* [ ] Code tables schemas for students, parents, progress telemetry, logs, and tests.
* [ ] Bind database runner execution to the plugin activation hook.
* [ ] Verify table creations and data constraints.

---

### [ ] Milestone 9: REST API Framework & Authentication
*Goal: Register secure controllers, token configurations, and CSRF protection handlers.*
* [ ] Implement JWT token authentication managers.
* [ ] Bind AJAX referer checking and custom nonce validations.
* [ ] Setup route groups and validation middleware checks.
* [ ] Map standard CRUD controller responses.

---

### [ ] Milestone 10: Core Feature Module Logic (REWIRE, REFOCUS, RISE)
*Goal: Build core backend business services and models for student cognitive/focus exercises.*
* [ ] **REWIRE**: Write journal loggers, telemetry trackers, and mental-framing metrics calculators.
* [ ] **REFOCUS**: Build timer session models and compute focus ratios from distraction logs.
* [ ] **RISE**: Maintain custom habits registries and execute streak count recalculations.

---

### [ ] Milestone 11: AI Coach & Analytics Telemetry
*Goal: Connect the AI chatbot gateway and process telemetry aggregations.*
* [ ] Build chat records database models and encryption layers.
* [ ] Connect chat requests to OpenAI/Claude APIs using security prompt instructions.
* [ ] Query aggregate time ranges for user dashboard progression graphs.

---

### [ ] Milestone 12: Parent Portals & Automated Reports
*Goal: Create guardian interfaces, invite networks, and scheduled dispatches.*
* [ ] Build parent dashboard summaries and invite tokens verification workflows.
* [ ] Write cron schedule event triggers to compile PDF summaries.
* [ ] Send SMTP progress emails to parents.
