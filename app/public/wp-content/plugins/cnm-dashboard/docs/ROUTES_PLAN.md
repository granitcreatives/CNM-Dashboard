# Routes Plan

This document details the routing design and path maps for the **CNM Student Dashboard** platform.

To maintain a clean MVC structure, all URL paths are mapped through a dedicated routing registration engine under the [routes/](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/routes/index.php) folder.

---

## 1. Routing Categories
The application handles routing on two separate layers:
1. **REST API Routing (Backend)**: Custom REST API endpoints registered inside WordPress. These handle all data fetching and mutation requests.
2. **Page/Client-Side Routing (Frontend)**: Intercepting page requests to load the Single Page Application (SPA), letting client-side router (e.g., React Router, Vue Router) handle navigation pathing.

```
Request ──> [WordPress Router]
                  │
        ┌─────────┴─────────┐
        ▼                   ▼
  [/wp-json/cnm/v1/*]   [/dashboard/*]
        │                   │
  [REST Controller]     [SPA Template / Shortcode]
        │                   │
  [Database Query]      [Client-Side Router (SPA)]
```

---

## 2. Backend REST Routing Registration
All API endpoints are defined in the [routes/api.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/routes/index.php) file using a routing registrar wrapper class. 

### API Registration Pattern (Conceptual Example)
```php
// Decoupled Route Registry
$router->group('/student', [
    'middleware' => [AuthMiddleware::class, StudentRoleMiddleware::class]
], function($r) {
    $r->get('/overview', 'StudentController@getOverview');
    $r->post('/rewire', 'RewireController@logRewire');
    $r->post('/refocus', 'RefocusController@logRefocus');
    $r->get('/planner', 'PlannerController@getTasks');
});
```
This decoupling keeps route mapping visible in a single routes file rather than scattered inside multiple controllers' hook calls.

---

## 3. Web Page Routing & Dashboard Entry Points
The student and parent dashboards use direct web page routing mapped via [routes/web.php](file:///c:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/routes/web.php).

### Entry Routes Mapping
* **Student Portal Endpoint**: `/dashboard`
  * *Target Action:* `CNM\Dashboard\App\Controllers\DashboardController@studentIndex`
  * *Middlewares Enforced:* `LoginMiddleware` (validates active user), `StudentRoleMiddleware` (checks student role/capability).
* **Parent Portal Endpoint**: `/parent`
  * *Target Action:* `CNM\Dashboard\App\Controllers\DashboardController@parentIndex`
  * *Middlewares Enforced:* `LoginMiddleware` (validates active user), `ParentRoleMiddleware` (checks parent role/capability).

Both endpoints render layout templates through our MVC layout wrapper:
```html
<!-- cnm-dashboard/templates/layouts/dashboard.php -->
<!DOCTYPE html>
<html>
<head>
    <title><?php echo esc_html($title); ?></title>
</head>
<body class="cnm-dashboard-body">
    <div id="cnm-dashboard-app">
        <!-- Render current view template content inside layout -->
        <?php echo $content; ?>
    </div>
</body>
</html>
```

### Route Interception & Subdirectory Support
The `Router` handles path interception dynamically inside the `template_redirect` hook. It resolves nested subdirectory installations by removing home url path prefixes. If a route matches (e.g. `/dashboard`), the Router triggers the controller action and terminates the request using `exit`, bypassing the theme template loading loop.

