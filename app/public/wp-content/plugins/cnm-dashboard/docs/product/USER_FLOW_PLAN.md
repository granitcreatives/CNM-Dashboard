# User Flow Product Plan

This document details the step-by-step user interaction flows, navigation paths, and error scenarios for the **CNM Student Dashboard**.

---

## 1. Guest Flow (Unauthenticated)

### A. Dashboard Entry Attempt
1. Guest attempts to visit `https://yourdomain.local/dashboard` or `/parent`.
2. The `Router` matches the path and executes `LoginMiddleware`.
3. `LoginMiddleware` checks `AuthenticationManager::check()`, which returns `false`.
4. User is redirected to `https://yourdomain.local/wp-login.php?redirect_to=/dashboard` (or `/parent` accordingly).

### B. Standard Login Flow
1. Guest enters credentials on the login screen.
2. WordPress validates password credentials.
3. On success, the user is redirected to the `redirect_to` URL.
4. The request hits `/dashboard` (or `/parent`) again. `LoginMiddleware` passes, and the user enters the active flow below.

---

## 2. Student Flow (Authenticated Student)

```
[Login] ──> [/dashboard] ──> [StudentRoleMiddleware (Passes)] ──> [Render Student Shell]
                                                                          │
                                       ┌──────────────────────────────────┴──────────────────┐
                                       ▼                                                     ▼
                             [Click Sidebar Item]                                      [Visit /parent]
                                       │                                                     │
                             [Hash Router Swaps Page]                                  [Blocked (403)]
```

### A. Dashboard Entry
1. Student enters the `/dashboard` route.
2. `LoginMiddleware` runs, verifies authentication, and returns `true`.
3. `StudentRoleMiddleware` checks `AuthorizationService::hasRole('student')`, which returns `true`.
4. `DashboardController@studentIndex` loads:
   * Resolves the student's display name.
   * Fetches isolated style and script URLs from `AssetManager`.
   * Renders `dashboard/student-shell` inside layout wrapper `layouts/dashboard`.
5. The browser loads the theme-isolated SPA shell.

### B. Workspace Navigation
1. Student clicks a sidebar link (e.g. "REWIRE").
2. The client-side JS router intercepts the click, updates the URL hash to `#/rewire`, and updates the header title to "REWIRE".
3. The JS router hides the active panel and displays the `#page-rewire` container.

### C. Permission Exception Flow
1. Student attempts to manually visit `/parent`.
2. `ParentRoleMiddleware` checks `AuthorizationService::hasRole('parent')`, which returns `false`.
3. Access is blocked. The request is halted, rendering a `403 Access Denied` page.

### D. Logout Flow
1. Student clicks the "Logout" link in the sidebar.
2. The browser navigates to the WordPress logout URL.
3. The session is cleared, and the user is redirected back to the home page.

---

## 3. Parent Flow (Authenticated Parent)

### A. Dashboard Entry
1. Parent enters the `/parent` route.
2. `LoginMiddleware` runs, verifies authentication, and returns `true`.
3. `ParentRoleMiddleware` checks `AuthorizationService::hasRole('parent')`, which returns `true`.
4. `DashboardController@parentIndex` loads, rendering `dashboard/parent-shell` inside layout wrapper `layouts/dashboard`.
5. The browser loads the theme-isolated Parent Portal view.

### B. Student Selection & Oversight Navigation
1. Parent toggles the Active Student Selector list in the header.
2. The client-side JS router triggers an API reload, updating the charts and statistics cards with the selected student's telemetry.

### C. Permission Exception Flow
1. Parent attempts to visit `/dashboard`.
2. `StudentRoleMiddleware` checks `AuthorizationService::hasRole('student')`, which returns `false`.
3. Access is blocked, rendering a `403 Access Denied` page.

---

## 4. Administrator Flow (WordPress Admin)

### A. Core Entry Flow
1. Administrator logs into `wp-admin` as normal.
2. Accesses standard WordPress plugin configuration settings.

### B. Portal Oversight Access
1. Administrator visits `/dashboard` or `/parent`.
2. `LoginMiddleware` passes.
3. The role middlewares check `AuthorizationService::hasRole()`. Since administrators have the `manage_options` capability, the role checks return `true` for both roles.
4. Administrator can access both student and parent views for system monitoring and support.
