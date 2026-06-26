# System Architecture

## 1. Overall Project Vision
The **CNM Student Dashboard** is a premium, production-grade SaaS platform built on top of WordPress. Rather than using WordPress as a traditional monolithic Content Management System, this architecture treats WordPress as a headless application backend framework. 

### Core Division of Labor
* **WordPress Core Provides**:
  * User Authentication (Roles, Capabilities, Session Cookies, JWT).
  * Database Engine (via the `$wpdb` abstraction layer).
  * Security utilities (Nonces, Sanitization, Escaping APIs).
  * REST API routing infrastructure.
  * Plugin lifecycle management (Activation, Deactivation, Updates).
* **CNM Student Dashboard App Provides**:
  * Premium React/Vue-based Single Page Application (SPA) frontend.
  * Custom MVC-like backend structure (`app/` layer).
  * Modular features (REWIRE, REFOCUS, RISE, AI Coach).
  * Custom database tables for high-performance telemetry, analytics, and tracking.
  * Specialized REST API controllers.

---

## 2. Folder Responsibilities
To ensure clean separation of concerns, the directory structure is organized as follows:

| Directory | Responsibility | Architectural Layer |
| :--- | :--- | :--- |
| `app/` | Core business logic (Controllers, Models, Services, Middleware). | Domain / Logic Layer |
| `assets/` | Compiled production-ready client assets (JS, CSS, images, SVGs). | Presentation Layer (Built) |
| `config/` | Application configuration arrays (integrations, feature flags, constants). | Config Layer |
| `database/` | Database migrations, seeds, and schema layout managers. | Persistence Layer |
| `docs/` | System plans, development guidelines, design parameters, and roadmaps. | Documentation Layer |
| `includes/` | WordPress bootstrap classes, low-level hooks, helpers, and wrapper loaders. | Integration / Bridge Layer |
| `modules/` | Self-contained, isolated features (REWIRE, REFOCUS, AI Coach, Analytics). | Domain / Modular Layer |
| `resources/` | Uncompiled frontend assets (React/Vue views, Sass sheets, raw SVGs). | Presentation Layer (Source) |
| `routes/` | Route registries mapping URL paths to core controllers. | Routing Layer |
| `storage/` | Local directory for logs, cache exports, and file uploads. | Local Storage Layer |
| `templates/` | PHP wrappers and layout templates loading the SPA frontend container. | View Shell Layer |
| `tests/` | PHPUnit testing suites and mocks. | Quality Assurance Layer |

---

## 3. Plugin Lifecycle
The plugin lifecycle is strictly hook-driven to prevent race conditions during WordPress initialization:

```mermaid
graph TD
    A[WordPress Load] --> B[Plugin Activation Hook]
    B --> B1[Create Custom DB Tables]
    B --> B2[Initialize Config Default Options]
    B --> B3[Flush Rewrite Rules]
    A --> C[Plugin Deactivation Hook]
    C --> C1[Clear Cron Schedules]
    C --> C2[Flush Rewrite Rules]
    A --> D[Plugin Uninstallation Hook]
    D --> D1[Drop Tables - Optional]
    D --> D2[Purge Options]
```

* **Activation**: Instantiates the database schema engine to run migrations and setup options.
* **Deactivation**: Disables active scheduled events and clean-ups, keeping persistent data intact to prevent accidental loss.
* **Uninstall**: Triggered via `uninstall.php` only when the administrator chooses to delete the plugin. Purges database traces based on settings toggle.

---

## 4. Bootstrap & Autoloading Strategy
The plugin entry file [cnm-dashboard.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/cnm-dashboard.php) initiates the application lifecycle.

1. **Custom PSR-4 Autoloader**:
   * The custom `CNM\Dashboard\App\Autoloader` class is manually required on load.
   * Registers itself via PHP's `spl_autoload_register` to map namespaces:
     * `CNM\Dashboard\App\` is mapped to `/app/` directory.
     * `CNM\Dashboard\Includes\` is mapped to `/includes/` directory.
     * `CNM\Dashboard\Modules\` is mapped to `/modules/` directory.
2. **Helpers**:
   * Global helper functions in `/app/helpers.php` are required on load to provide shortcut accessors:
     * `cnm_app( ?string $abstract )`: Quick access to resolve bindings from the IoC Container.
     * `cnm_config( string $key, $default )`: Dot-notation based accessor for configuration items.
     * `cnm_log()`: Quick accessor to write log statements using PHP's native `error_log()`.
3. **Application Kernel Initialization**:
   * Connected to the WordPress `plugins_loaded` hook to ensure safe loading.
   * Instantiates the central `CNM\Dashboard\App\Application` class which:
     * Initializes the IoC `Container` and registers itself.
     * Loads the `Config` manager targeting the `/config/` directory.
     * Resolves and registers all active `ServiceProvider` classes declared inside [config/services.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/config/services.php).
     * Boots each provider in sequence.

---

## 5. Dependency Injection & Service Container
Our architecture leverages a Reflection-based Inversion of Control (IoC) container inside [app/Container.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/app/Container.php) to enforce SOLID design principles:

* **Binding & Singletons**: Classes are bound using `$container->bind()` or registered as singletons via `$container->singleton()`.
* **Reflection-Based Constructor Resolution**: When a class is resolved using `$container->make()`, the container automatically scans the constructor parameters, instantiates any nested class dependencies, and injects them. This makes classes highly isolated and easily unit-testable via mock overrides.

---

## 6. Future Scalability
* **Read-Write Splitting & Custom Tables**: Bypassing WordPress postmeta limits by keeping student telemetry in indexes-optimized custom database tables managed by the database layer.
* **Asset Optimization**: High performance asset loading using code-splitting, enqueued dynamically with version-hashing to bypass caching issues.

---

## 7. Module Lifecycle & Boot Sequence
The module engine is orchestrated by `CNM\Dashboard\App\Modules\ModuleManager` to ensure modularity and dependency safety:

### Loader Lifecycle
1. **Discovery**: The `ModuleManager` reads enabled module keys from the `config/modules.php` configuration file.
2. **Instantiation**: Active module keys are parsed to fully-qualified class names (e.g., `'ai-coach'` resolves to `CNM\Dashboard\Modules\AiCoach\AiCoachModule`). If the class exists, it is instantiated with the IoC `Container` passed into its constructor.
3. **Dependency Sorting (Topological Sort)**: The manager runs a Depth-First Search (DFS) topological sort on all resolved modules based on the array returned by each module's `getDependencies()` method. This registers and boots foundation modules (like `Student` or `Settings`) before dependent modules (like `Analytics` or `AI Coach`). If a circular dependency is discovered, the manager throws a fatal exception. If a dependent module class is missing, the manager fails gracefully by logging a warning to `error_log()`.
4. **Registration (`register`)**: Runs first on all sorted modules to allow them to bind their specific services and configuration overrides into the IoC container.
5. **Booting (`boot`)**: Runs last on all sorted modules to enqueue hooks, register REST routes, and trigger WordPress hook actions safely.

---

## 8. View System Architecture
A lightweight view template rendering engine is provided by `CNM\Dashboard\App\View`:

* **Layout Wrappers**: The engine supports nested layouts. A view template (e.g., `dashboard-shell`) is rendered first, and its output is passed as a variable (`$content`) to wrap inside a master layout file (e.g., `layouts/app`).
* **Scope Isolation**: Templates are loaded using PHP output buffering (`ob_start()`). Array variables are extracted safely using `extract($data, EXTR_SKIP)`, protecting the template file variables from leaking into global scope.
* **Storage Path**: Views reside inside the `/templates/` directory, separated from execution code.

---

## 9. Asset Management System
Enqueuing scripts and stylesheets is handled centrally by `CNM\Dashboard\App\AssetManager`:

* **WordPress Integration**: Registers styles and scripts using core APIs but abstracts them behind cleaner `registerStyle()`, `registerScript()`, and `enqueue()` methods.
* **Cache-Busting & Versioning**: Automatically injects the active application version (declared in `config/app.php`) to bypass caching issues when enqueuing scripts.
* **Performance**: Enqueues assets only when specific views are loaded, preventing bloated stylesheet loads across unrelated WordPress Admin pages.

---

## 10. Routing Architecture
Custom REST API and Web page routing are managed centrally by the `CNM\Dashboard\Routing\Router` engine:

* **REST API Routing**: Hooks into the WordPress REST API dynamically via `register_rest_route()`. Decouples URI definitions, converts bracket parameters like `/student/{id}` to named regex groups, and resolves controllers from the container on match.
* **Web Page Routing**: Intercepts front-facing page requests using the WordPress `template_redirect` hook. It parses request paths (supporting WordPress subdirectory installations) and matches them against registered routes (e.g. `/dashboard` and `/parent`).
* **Middleware Pipeline**: Both web and REST routes support linear middleware execution chains (e.g. `LoginMiddleware`, `StudentRoleMiddleware`). The Router instantiates middlewares from the DI container, calls their `handle()` method, and terminates the request if a middleware returns `false` (e.g., executing a redirect or throwing a 403 error).

---

## 11. Authentication & Authorization Flow
The platform relies entirely on the native WordPress authentication system to secure workspaces, avoiding parallel databases or custom cookies:

```mermaid
sequenceDiagram
    participant User as Student/Parent User
    participant Router as Router & Middleware
    participant Auth as AuthManager
    participant Authz as AuthzService
    participant Controller as DashboardController
    
    User->>Router: Request /dashboard
    Router->>Auth: check() -> Validate WP Session Cookie
    alt is Guest (Unauthenticated)
        Auth-->>Router: false
        Router-->>User: Redirect to wp-login.php?redirect_to=/dashboard
    else is Logged-In (Authenticated)
        Auth-->>Router: true
        Router->>Authz: hasRole('student') -> Check capabilities
        alt Unauthorized role
            Authz-->>Router: false
            Router-->>User: wp_die() -> 403 Access Denied
        else Authorized student
            Authz-->>Router: true
            Router->>Controller: Dispatch studentIndex()
            Controller-->>User: Render View (templates/dashboard/student-shell)
        end
    end
```

### Components
1. **Authentication Manager (`AuthenticationManager`)**:
   * Reuses the active WordPress cookie session.
   * Exposes methods like `check()`, `user()` (returns active `WP_User` object), `id()`, and `validateSession()`.
2. **Authorization Service (`AuthorizationService`)**:
   * Evaluates user capabilities and roles.
   * Maps roles (`administrator`, `student`, `parent`) to WordPress capabilities (`manage_options`, `cnm_view_student_dashboard`, and `cnm_view_parent_dashboard`).
3. **Authentication/Role Middlewares**:
   * `LoginMiddleware`: Halts requests and redirects guests to the WordPress login page if `check()` returns `false`.
   * `GuestMiddleware`: Redirects already logged-in users away from guest paths to their dashboards.
   * `StudentRoleMiddleware` & `ParentRoleMiddleware`: Block unauthorized roles with a 403 error page.

---

## 12. Feature Flag System
To allow independent development and testing of features, the platform integrates a lightweight configuration-driven Feature Flag system:

* **Toggles Registry**: Module switches are declared inside [config/modules.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/config/modules.php) as key-value boolean states:
  ```php
  return [
      'active' => [
          'dashboard' => true,
          'rewire' => true,
          'refocus' => false, // Disabled
          'ai-coach' => false // Disabled
      ]
  ];
  ```
* **Enabling/Disabling Execution**: The `ModuleManager` reads the toggles registry during the bootstrap phase. If a module's flag is mapped to `false`, it bypasses class loading, services registration, and booting processes entirely, letting us develop, test, and release modules independently.

---

## 13. Dashboard Shell & Theme Isolation Strategy
The frontend dashboard is designed to look like a premium standalone SaaS application, completely separated from WordPress's visual themes:

### A. Theme Isolation Strategy
To prevent active WordPress themes, Elementor page builders, or third-party plugins from injecting styles and scripts:
1. **Bypassing Core Output Hooks**: The master layout template `templates/layouts/dashboard.php` deliberately omits `wp_head()` and `wp_footer()`.
2. **Direct Asset Linkages**: The layout loads only our compiled, clean CSS (`assets/css/app.css`) and JavaScript (`assets/js/app.js`) files, passing down cache-busting version query parameters (`?ver=1.0.0`) from the config layer.
3. **No Pollution**: The document remains completely isolated, preventing external style collisions, CSS overrides, or redundant script execution.

### B. Layout Architecture
The application shell is built on CSS Flexbox and grid layouts:
* **Outer Wrapper (`.cnm-app-wrapper`)**: Flex container stretching the full screen viewport (`100vw`, `min-height: 100vh`).
* **Sidebar Panel (`.cnm-sidebar`)**: Fixed-width navigation sidebar (`260px`) containing placeholding navigation hooks, alignment brand glow bubbles, and a logout action.
* **Workspace Body (`.cnm-workspace`)**: Scrollable container housing the sticky layout header (`.cnm-header`), user avatar letter elements, notification badges, and the dynamic content body (`.cnm-main-content`).

### C. Responsive Layout Strategy
Using modern CSS media queries, the layout reframes dynamically across multiple screen sizes:
1. **Desktop (>1024px)**: Full sidebar is displayed (`260px` width) alongside the workspace panel.
2. **Tablet (768px - 1024px)**: The sidebar contracts to a compact icon-only column (`80px` width) to maximize workspace content area, auto-hiding navigation titles and labels.
3. **Mobile (<768px)**: The sidebar slides off-screen (`transform: translateX(-100%)`). A hamburger toggle button appears in the header. Tapping it adds the class `.sidebar-open` to slide the menu into view as an overlay. Links list interactions automatically trigger slides-out closures.

---

## 14. Dashboard Infrastructure & Orchestration (Module 1)
The Dashboard Orchestration Layer decouples feature services from presentation layout layers:

* **Strongly Typed DTO Domain Aggregations**: The `DashboardAggregator` collects domain DTOs (`ReadinessDTO`, `StreakDTO`, `MissionsSummaryDTO`, etc.) from separate services into `DashboardAggregatedData`.
* **Presentation Assembly**: The `DashboardAssembler` acts as a mapping engine, translating the domain aggregated payload into a view-ready `DashboardDTO`.
* **Repository Separation**: The `DashboardRepository` manages general layout configurations and preferences. Feature data is decoupled entirely and belongs in modular micro-repositories managed by feature-specific domain services.
* **Abstract Charting Infrastructure**: Decoupled using `ChartConfig`, `ChartContainer`, and `ChartRenderer` configurations to separate vendor graphing dependencies from templates.
