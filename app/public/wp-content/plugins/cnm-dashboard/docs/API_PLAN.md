# API Plan

This document details the REST API specifications and architecture for the **CNM Student Dashboard**. 

The frontend SPA communicates with the WordPress backend strictly via a structured REST API layer. We will integrate into the core WordPress REST API engine using custom controllers.

---

## 1. REST API Architecture
All API endpoints will register through the standard `rest_api_init` hook.
* **Base Namespace**: `cnm-dashboard/`
* **Current Version**: `v1`
* **Root Endpoint URL**: `https://yourdomain.local/wp-json/cnm-dashboard/v1/`
* **Controller Pattern**: Every main feature maps to a dedicated controller subclass of `WP_REST_Controller` containing standard CRUD methods:
  * `get_items( $request )` (Read collection)
  * `get_item( $request )` (Read single record)
  * `create_item( $request )` (Create record)
  * `update_item( $request )` (Update record)
  * `delete_item( $request )` (Delete record)
  * `get_item_schema()` (API schema validation definitions)

---

## 2. Authentication & Authorization Strategy
All requests undergo rigorous security validation checks inside the `permissions_callback` of each registered route.

### Session Authentication (SPA Frontend)
* When the student or parent uses the dashboard directly inside the browser session, request authentication relies on standard WordPress Session Cookies.
* To prevent Cross-Site Request Forgery (CSRF), every mutable HTTP request (POST, PUT, DELETE) must provide a valid `X-WP-Nonce` header. The nonce is validated backend using `wp_verify_nonce()`.

### Token Authentication (Mobile Apps / External Sync)
* A JWT (JSON Web Token) auth handler will be integrated for external integrations, validation, and mobile application access.
* The header `Authorization: Bearer <Token>` verifies token signatures and resolves the active WordPress User object before processing the route handler.

### Capability Checking
* Standard capability verification is run for every category:
  * Student routes: `current_user_can( 'cnm_view_student_dashboard' )`
  * Parent routes: `current_user_can( 'cnm_view_parent_dashboard' )`
  * Admin settings: `current_user_can( 'cnm_manage_settings' )`

---

## 3. Versioning Strategy
* **API Routing Namespace**: Versions are embedded directly in the namespace: `/wp-json/cnm-dashboard/v1/`, `/wp-json/cnm-dashboard/v2/`.
* **Deprecation Policy**: When a breaking change is released:
  1. A new controller is registered under the next version namespace (e.g., `v2`).
  2. The legacy endpoint controller (`v1`) remains active but is decorated with a `Deprecated` header.
  3. Legacy versions are retired after a designated deprecation period.

---

## 4. Proposed Endpoint Index (High-Level REST Design)

### A. Authentication & User Status
* `POST /auth/login` (Create token)
* `GET /user/me` (Retrieve current profile details, roles, permissions)

### B. Student Dashboard & Modules
* `GET /student/overview` (Retrieve combined streak status, daily goals, recent stats)
* `POST | GET /student/rewire` (Log a daily REWIRE event / retrieve history)
* `POST | GET /student/refocus` (Submit focus breathing data / retrieve trends)
* `POST | GET /student/rise` (Mark RISE habits completed / get tracker)

### C. Study Planner
* `GET /planner/tasks` (List tasks, support filtration by tags, date ranges)
* `POST /planner/tasks` (Create new study task)
* `PUT /planner/tasks/{id}` (Update task details, mark as complete)
* `DELETE /planner/tasks/{id}` (Remove task)

### D. AI Coach
* `POST /ai/chat` (Send query to AI coach backend, returns generated response)
* `GET /ai/history` (Retrieve encrypted conversation log)

### E. Parent Panel
* `GET /parent/students` (List linked students under the parent's billing account)
* `GET /parent/student/{id}/telemetry` (Retrieve specific student telemetry, streaks, and scores)
* `POST /parent/invite` (Send student access invitation/linking request)
