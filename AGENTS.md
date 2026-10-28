# Agent Operating Instructions — CNM Student Dashboard

Welcome to the **CNM Student Dashboard** project. All autonomous AI agents and pair programmers working in this repository must strictly adhere to the instructions below.

---

## 1. Mandatory Pre-Implementation Reading

Before inspecting code, planning changes, or editing files:

> [!IMPORTANT]
> **READ THE EXECUTION BASELINE FIRST**:  
> You must read **[`docs/CNM_EXECUTION_BASELINE.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/docs/CNM_EXECUTION_BASELINE.md)** before starting any implementation.
>
> It contains the authoritative:
> 1. Agreed five-program definitions (**RECONNECT**, **REINFORCE**, **REFOCUS**, **REWIRE**, **RISE**).
> 2. One-workspace architecture and canonical persistence rules.
> 3. Step-by-step implementation sequence and bounded delivery roadmap.
> 4. Current accepted, reported, and pending feature status.
> 5. Active commits and baseline milestones.
> 6. Local-site standing execution requirements and database invariant audit rules.
> 7. Open blockers and next bounded build specification.

Also read:
- **[`app/public/wp-content/plugins/cnm-dashboard/docs/DEVELOPMENT_RULES.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/docs/DEVELOPMENT_RULES.md)** for PHP/JS coding standards, RBAC, input sanitization, and output escaping.

---

## 2. Standing Execution Requirements

1. **Active Local Site**:
   - Apply every completed implementation and fix directly to the active local WordPress site:  
     `C:\Users\Preoator\Local Sites\cnm-student-dashboard`
   - Active Plugin: `app/public/wp-content/plugins/cnm-dashboard`
   - Active Local URL: `http://cnm-student-dashboard.local`
2. **Local-Managed Services**:
   - Let Local manage services (MySQL port `10012`, PHP-CGI port `10010`, Nginx port `80`/`10011`).
   - Never launch conflicting background daemons against the same database directory.
3. **Verification**:
   - Verify every user journey on `http://cnm-student-dashboard.local` using disposable test accounts.
   - Run both backend integration suites and real browser tests (Headless Chrome).
4. **Preserve Academic Invariants**:
   - Student 96 score row 167 = `175.00` in `wp_cnm_test_scores`.
   - Student 96 universal tool states count = `17` in `wp_cnm_universal_tool_states`.
   - Student 95 row 24 in `wp_cnm_universal_tool_states` (`power_planner`) untouched.
   - Founder review records untouched.
5. **Site Availability**:
   - Always leave the Local site running after each task. Never declare a build complete if the site is inaccessible.

---

## 3. Post-Delivery Maintenance

After completing any implementation or bug fix:
1. Update **[`docs/CNM_EXECUTION_BASELINE.md`](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/docs/CNM_EXECUTION_BASELINE.md)**:
   - Update current commit hash and branch.
   - Update subsystem delivery status in the matrix.
   - Log verification evidence and test results.
2. **No Implicit Scope Changes**:
   - Never alter product scope or program definitions implicitly.
   - Record any proposed scope adjustments in Section 9 of the baseline document for explicit founder review.
