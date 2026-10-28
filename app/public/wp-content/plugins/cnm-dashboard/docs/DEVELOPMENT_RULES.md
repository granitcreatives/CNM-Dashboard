# Development Rules

> [!IMPORTANT]
> **SYSTEM EXECUTION BASELINE**:  
> All developers and agents must first read and adhere to **[`docs/CNM_EXECUTION_BASELINE.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/docs/CNM_EXECUTION_BASELINE.md)** before designing or implementing features. It defines the authoritative five-program taxonomy, one-workspace architecture, bounded delivery sequence, and Local-site execution requirements.

This document establishes the mandatory conventions and standards for all developers contributing to the **CNM Student Dashboard** project.

---

## 1. Coding Standards
* **PHP Language Standard**: Minimum PHP 8.1. Utilize modern type declarations, union types, promoted constructor properties, and readonly classes/properties where appropriate.
* **WordPress Hook Conventions**: 
  * Use the standard WordPress coding guidelines for files located within `includes/` and files directly interfacing with WordPress hooks.
  * For OOP and domain-logic directories (`app/`, `modules/`), strictly adhere to **PSR-12** styling guidelines.
* **PHP Namespacing**: All custom classes must reside under the root namespace `CNM\Dashboard\`.
  * `app/` files map to `CNM\Dashboard\App\`.
  * `includes/` files map to `CNM\Dashboard\Includes\`.
  * `modules/` files map to `CNM\Dashboard\Modules\`.
* **Javascript/Typescript**: Standard ESLint rule set (Airbnb configuration). Standardize on TypeScript for all client-side files to enforce type safety.

---

## 2. Naming Conventions
* **Directories & Files**:
  * Keep directory names lowercase (e.g., `controllers`, `models`).
  * Class files must match their class name exactly (PascalCase) and follow PSR-4 autoload rules (e.g., `class-bootstrap.php` is deprecated in favor of `Bootstrap.php` for namespaces, except for core WordPress hook templates in `includes/`).
* **Classes, Interfaces, and Traits**:
  * Classes: PascalCase (e.g., `StudentController`, `RewireModule`).
  * Interfaces: End with `Interface` (e.g., `RepositoryInterface`).
  * Traits: End with `Trait` (e.g., `HelperTrait`).
* **Methods and Properties**:
  * Method Names: camelCase (e.g., `getStudentProgress()`).
  * Properties: camelCase (e.g., `studentId`).
  * Database Table Fields: snake_case (e.g., `test_score`, `created_at`).

---

## 3. Security Practices
Security is paramount in a multi-tenant SaaS. WordPress security functions must be used strictly:
* **Input Sanitization**: Always sanitize all input data before database storage or evaluation.
  * Use `sanitize_text_field()`, `sanitize_email()`, `absint()`, or custom validation rules.
* **Output Escaping**: Escape all variables before printing or returning them in HTML or JSON.
  * Use `esc_html()`, `esc_attr()`, `esc_url()`, or `wp_json_encode()`.
* **CSRF Protection**: All REST API endpoints and admin forms must validate **Nonces** (`wp_create_nonce` and `check_ajax_referer` / `wp_verify_nonce`).
* **Role and Access Controls (RBAC)**:
  * Restrict REST endpoints and dashboard controllers using `current_user_can()`.
  * Define specific custom capabilities: `cnm_view_student_dashboard`, `cnm_view_parent_dashboard`, `cnm_manage_settings`.
* **Direct Database Queries**:
  * Avoid raw SQL queries. Utilize `$wpdb->prepare()` for all custom queries to prevent SQL injection.

---

## 4. Error Handling & Telemetry
* **Do Not Expose Raw Errors**: Never output raw error messages, stack traces, or database exceptions to the frontend.
* **Exceptions Strategy**:
  * Wrap external integrations, JSON parses, and database writes in `try/catch` blocks.
  * Throw custom domain exceptions (e.g., `CNM\Dashboard\App\Exceptions\DatabaseQueryException`).
* **Logging System**:
  * Use PHP's native `error_log()` function for simplified logging during development.
* **REST Failures**: Return formal standard errors using `WP_Error` objects mapped to proper HTTP status codes (e.g., `401 Unauthorized`, `422 Unprocessable Entity`).

---

## 5. Documentation Rules
* **Docblocks**: Document all classes, methods, and interface definitions using **PHPDoc** standard syntax.
* **Inline Comments**: Use comments to explain the *why* of complex algorithms, not the *what*.
* **Commit Messages**: Follow standard Conventional Commits specification (e.g., `feat(rewire): add progress calculation controller`, `fix(auth): correct nonce validation key`).

---

## 6. Development Workflow
```
[Feature Branch: feat/Rise-Tracker] ──> [Tests Pass] ──> [PR to dev] ──> [Code Review] ──> [Deploy to Staging/Prod]
```
1. **Branching**: Branch off the master/main codebase using `feat/` (feature), `fix/` (bug fix), or `docs/` (documentation).
2. **Testing**: Run local PHPUnit suites before submitting code. Any build failures will auto-reject pull requests.
3. **Review**: Every PR requires a minimum of one approval from the Lead Architect.

---

## 7. Architectural Integrity Rules
* **No Business Calculations in Dashboard Layer**: The Dashboard module (including `DashboardService`, `DashboardAggregator`, `DashboardAssembler`, and its controllers) must never perform business calculations or metrics processing. All metrics (such as Readiness score, predicted rank, streaks, dump statistics, and weakness scores) must be calculated exclusively by their respective modular domain services. The Dashboard layer's sole purpose is orchestrating calls to these services and assembling the resulting domain DTOs into the presentation DTO.
