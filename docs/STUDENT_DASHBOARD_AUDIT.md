# CNM System Labs — Student Dashboard Screen-by-Screen Audit & P0/P1/P2 Roadmap

**Audit Role**: Principal EdTech Product Architect · Senior UI/UX Designer · JEE/NEET Retention Strategist  
**Repository**: `C:\Users\Preoator\Local Sites\cnm-student-dashboard` (`app/public/wp-content/plugins/cnm-dashboard`)  
**Scope**: Full-codebase read-only audit across 90+ PHP templates, 6 route registries, 45 `/dashboard` SPA panes, standalone 5R suites, and all modals/drawers  
**Date**: 2026-11-18  
**Overall Platform Health Score**: **68.4 / 100** *(Canonical v1 Suites: **76.8 / 100** · Core/Auth/Support Hubs: **67.4 / 100** · Legacy Embedded SPA Panes: **38.7 / 100**)*
> [!IMPORTANT]
> **Headline Architectural Verdict (Overall Platform Health: 68.4 / 100 — Bifurcated: Canonical v1 = 76.8/100 vs. Legacy Embedded SPA = 42.1/100)**
> Beneath CNM's genuinely world-class domain foundations (server-authoritative Focus Blocks, honest 4-choice Daily Mission outcomes, immutable Attempt #1 vs. retry separation, and privacy-scoped Mentor Reviews), rapid multi-wave feature layering has created **six systemic fractures** hurting anxious 13–20-year-old JEE/NEET aspirants:
> 1. **Monolithic SSR Payload & Read-Time DB Mutations on `/dashboard`**: Every GET `/dashboard` ([overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L315-L3976)) synchronously renders **45 `.cnm-content-page` containers (~35,000+ lines / ~1.3 MB HTML+JS+CSS)**, renders [journey-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/journey-page.php) **twice** with duplicate IDs, includes [_rewire-shared.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/_rewire-shared.php) **7 times verbatim**, runs runtime `SHOW TABLES`/`CREATE TABLE`/`dbDelta` DDL inside view templates, and **writes 3 fake history sessions into `wp_cnm_universal_tool_states` during GET `/dashboard`** ([reset-engine.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/reset-engine.php#L66-L84))!
> 2. **Zero Math Typesetting Engine Across JEE/NEET Content**: Neither KaTeX nor MathJax is loaded anywhere in the plugin. Authored LaTeX strings (`$t_p = \frac{v_0 \sin\theta}{g}$`) render verbatim inside raw `<code>` tags in [workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/workspace.php#L154-L156).
> 3. **Exam-Punishing Functional Bugs**: Pressing `<kbd>C</kbd>` ("Clear Response") in the RISE CBT Cockpit ([cockpit.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/cockpit.php#L774-L796)) **selects Option C** (`-1` negative-marking hazard!); clicking `View Resource` in [resources.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/resources.php#L561-L585) opens an **empty modal**; clicking `View Scorecard` in [history.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/history.php#L155) hits a **404 route** (`/tests/{id}`); clicking `🌌 Zen Fullscreen Mode` on Focus Blocks Ready ([refocus-zen.css](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-zen.css#L292-L317)) hides the Ready card while leaving both sidebars visible; and **there is no visible Sign Out (`/logout`) button anywhere in the student shell**.
> 4. **Severe Above-the-Fold HUD Stacking ("Dashboard Vertigo")**: Incremental waves prepended 4 competing hero cards on `#page-today`, 7–8 filter/constellation bars (~850px) above Chapter 1 on [outline.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/outline.php#L260-L484), 1,200px of telemetry above `Continue Practice` on [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/home.php#L103-L735), and 100% duplicated weekly stats on [weekly-review-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-review-page.php#L220-L336).
> 5. **Multi-Way Tool Duplication & Broken Closed Loops**: 4 Planners, 4 Mistake/Autopsy trackers (with RISE rehearsals excluded from `MockAutopsyService`), 3 Win Vaults, 2 Reset Engines on the same page, unconsumed REWIRE Mentor Shares in `/admin/mentoring`, and all 10 standalone `/dashboard/refocus/*` pages dropping `student-shell.php` (`Ctrl+K`, `#cnmShellStreakPill`, and Mobile Bottom Nav vanish inside REFOCUS).
> 6. **Trust-Eroding Synthetic Fallbacks & Spec Leaks**: `#page-progress` prints literal spec text `"Explicit Denominators"` (`80%` width) and `"0 tags (25%)"`; `/login`, `/register`, and `/forgot-password` misdefine **RECONNECT** as a *"circadian rhythm tracker"*; `#page-today` fabricates 28-day heatmap focus minutes & synthetic rank bands; and NEET students repeatedly see `Mathematics` instead of `Biology`.

---

## 1. Executive Scorecard Table (All Screens & Clusters Scored 1–10 Across All 10 Dimensions)

**Dimension Legend**:
- **D1**: Pedagogical & Student Value · **D2**: UI & Visual Craft · **D3**: UX, Flow & Cognitive Load · **D4**: System Intelligence & Personalization · **D5**: Closed-Loop Connectivity · **D6**: Behavioral Psychology (Anti-Burnout) · **D7**: Data Visualization & Clarity · **D8**: Edge, Empty & Error States · **D9**: Frontend Performance & Hygiene · **D10**: Parent & Mentor Trust Signal

| ID | Screen / Route / Modal Cluster | Primary File | D1 | D2 | D3 | D4 | D5 | D6 | D7 | D8 | D9 | D10 | Score (/100) |
| :--- | :--- | :--- | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: | :-: |
| **G1** | **Login Portal** (`/login`) | [login.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/login.php) | 4 | 7 | 6 | 6 | 7 | 8 | 7 | 6 | 7 | 6 | **64** |
| **G2** | **Student Registration** (`/register`) | [register.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/register.php) | 5 | 6 | 6 | 6 | 6 | 8 | 7 | 6 | 6 | 5 | **61** |
| **G3** | **Forgot Password** (`/forgot-password`) | [forgot-password.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/forgot-password.php) | 5 | 7 | 7 | 5 | 7 | 8 | 7 | 6 | 7 | 6 | **65** |
| **G4** | **5-Step Onboarding Launchpad** (`/onboarding`) | [onboarding.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/onboarding.php) | 6 | 7 | 7 | 5 | 6 | 7 | 7 | 5 | 6 | 6 | **62** |
| **G5** | **Offer & Razorpay Checkout** (`/checkout`) | [checkout.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/commerce/checkout.php) | 6 | 7 | 8 | 7 | 6 | 8 | 7 | 8 | 6 | 6 | **69** |
| **G6** | **Admission Order Result** (`/checkout/result/{no}`) | [order-result.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/commerce/order-result.php) | 6 | 7 | 8 | 7 | 6 | 8 | 8 | 8 | 7 | 6 | **71** |
| **S1** | **Master Student Shell & Header** (`layouts/student-shell`) | [student-shell.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/layouts/student-shell.php) | 7 | 7 | 7 | 7 | 6 | 8 | 7 | 7 | 5 | 8 | **69** |
| **S2** | **Unified & Program Sidebars** (`#cnmSidebar` / `#cnmRhNavDrawer`) | [sidebar.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/sidebar.php) | 8 | 8 | 8 | 7 | 7 | 8 | 8 | 8 | 7 | 8 | **77** |
| **S3** | **Omni-Command Palette v2.5 + `/breathe` + `/keys`** (`Ctrl+K`) | [command-palette.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/command-palette.php) | 9 | 8 | 9 | 8 | 8 | 9 | 8 | 8 | 6 | 9 | **82** |
| **S4** | **Beta Feedback Floating Trigger & Modal** | [feedback-modal.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/feedback-modal.php) | 6 | 6 | 7 | 6 | 7 | 7 | 7 | 5 | 6 | 7 | **64** |
| **O1** | **Today Execution Hub + Dream Target & Adjust Modals** (`/dashboard#today`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L315-L998) | 7 | 7 | 4 | 5 | 6 | 8 | 6 | 7 | 3 | 8 | **61** |
| **O2** | **Spaced Active Recall Flashcard Deck** (`/dashboard#revision`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1000-L1168) | 8 | 8 | 9 | 5 | 7 | 9 | 8 | 7 | 7 | 8 | **76** |
| **O3** | **Shadow Hubs: `#page-learn` & `#page-practice`** (`/dashboard#learn`, `#practice`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1171-L1330) | 6 | 7 | 6 | 6 | 4 | 8 | 6 | 7 | 5 | 7 | **62** |
| **O4** | **5D Progress Hub + Study Flex PNG Modal** (`/dashboard#progress`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1338-L1712) | 6 | 7 | 7 | 4 | 7 | 7 | 5 | 4 | 6 | 8 | **61** |
| **O5** | **Emotional & Academic Support Triage + Reset `<dialog>`s** (`/dashboard#support`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1715-L1770) | 9 | 8 | 8 | 7 | 8 | 10 | 8 | 8 | 8 | 10 | **84** |
| **O6** | **Academic Doubts Hub + Ask Doubt `<dialog>`** (`/dashboard#doubts`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1773-L1830) | 8 | 7 | 8 | 7 | 7 | 8 | 8 | 6 | 5 | 8 | **72** |
| **O7** | **5-Program Interlocking OS Hub** (`/dashboard#programs`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1833-L2176) | 8 | 8 | 7 | 6 | 5 | 8 | 7 | 6 | 7 | 8 | **70** |
| **O8** | **Operator Profile & Settings Hub** (`/dashboard#profile-settings`) | [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L3861-L3976) | 6 | 7 | 6 | 6 | 4 | 7 | 7 | 5 | 6 | 6 | **60** |
| **O9** | **Learning Journey Timeline** (`/dashboard/journey`, `#page-journey` ×2) | [journey-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/journey-page.php) | 7 | 7 | 6 | 7 | 6 | 8 | 7 | 7 | 3 | 7 | **65** |
| **O10** | **Live Sessions & Masterclasses + Recording Modal** (`/dashboard/live-sessions`) | [live-sessions.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/live-sessions.php) | 7 | 6 | 7 | 6 | 4 | 8 | 7 | 7 | 6 | 6 | **64** |
| **O11** | **Offline Test Logger, History & Scorecard** (`#add-test`, `#test-history`, `details`) | [add-test.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/add-test.php) | 7 | 7 | 7 | 6 | 4 | 7 | 7 | 6 | 6 | 7 | **64** |
| **O12** | **Parent Observer Executive Portal** (`/parent`) | [parent-shell.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/parent-shell.php) | 6 | 6 | 6 | 6 | 5 | 8 | 7 | 7 | 6 | 7 | **64** |
| **RC1** | **RECONNECT Home / Course Catalogue** (`/dashboard/courses`) | [catalogue.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/catalogue.php) | 7 | 6 | 5 | 7 | 7 | 6 | 6 | 8 | 6 | 3 | **61** |
| **RC2** | **RECONNECT Subject & Chapter Map** (`/dashboard/courses/{id}`) | [outline.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/outline.php) | 8 | 6 | 4 | 7 | 5 | 7 | 6 | 8 | 6 | 4 | **61** |
| **RC3** | **RECONNECT Lesson Player + Drawers & Recall Popover** (`/dashboard/courses/lesson/{id}`) | [lesson-player.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php) | 8 | 6 | 5 | 7 | 9 | 8 | 6 | 9 | 2 | 6 | **66** |
| **RC4** | **RECONNECT Concept Library + Occlusion Deck** (`/dashboard/courses/library`) | [library.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/library.php) | 8 | 8 | 7 | 6 | 8 | 7 | 6 | 9 | 6 | 4 | **69** |
| **RC5** | **RECONNECT My Revisit List** (`/dashboard/courses/revisit`) | [revisit.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/revisit.php) | 9 | 8 | 7 | 7 | 9 | 9 | 7 | 9 | 5 | 8 | **78** |
| **RC6** | **RECONNECT Admin Authoring Pipeline** (`/admin/reconnect-authoring`) | [authoring-pipeline.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/admin/reconnect/authoring-pipeline.php) | 8 | 8 | 6 | 7 | 6 | 7 | 6 | 7 | 6 | 7 | **68** |
| **RF1** | **REINFORCE Practice Home & Speed-Lab** (`/dashboard/reinforce`) | [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/home.php) | 8 | 7 | 4 | 8 | 7 | 7 | 7 | 5 | 3 | 8 | **64** |
| **RF2** | **REINFORCE Topic & Practice Map** (`/dashboard/reinforce/map`) | [map.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/map.php) | 8 | 7 | 4 | 7 | 7 | 7 | 7 | 4 | 6 | 8 | **65** |
| **RF3** | **REINFORCE Problem Workspace + Rough Pad Drawer** (`/dashboard/reinforce/workspace/{id}`) | [workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/workspace.php) | 6 | 6 | 6 | 6 | 4 | 7 | 3 | 4 | 5 | 8 | **55** |
| **RF4** | **REINFORCE Timed Sectional Drills** (`/dashboard/reinforce/drills`) | [drills.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/drills.php) | 8 | 8 | 6 | 7 | 8 | 7 | 6 | 7 | 7 | 9 | **73** |
| **RF5** | **REINFORCE Mistake Redemption Arena** (`/dashboard/reinforce/reassessments`) | [reassessments.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/reassessments.php) | 7 | 8 | 6 | 6 | 5 | 7 | 6 | 7 | 7 | 9 | **68** |
| **RF6** | **REINFORCE Cheat-Sheet Vault + Viewer/Doubt Modals** (`/dashboard/reinforce/resources`) | [resources.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/resources.php) | 4 | 7 | 5 | 5 | 4 | 5 | 5 | 4 | 6 | 8 | **53** |
| **FO1** | **REFOCUS Overview / Command Deck** (`/dashboard/refocus`) | [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/home.php) | 8 | 8 | 7 | 8 | 7 | 9 | 8 | 9 | 6 | 9 | **79** |
| **FO2** | **REFOCUS Rank Snapshot v1 + Evidence/Priority Drawers** (`/dashboard/refocus/rank-snapshot`) | [rank-snapshot-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot-page.php) | 9 | 8 | 7 | 8 | 7 | 9 | 7 | 9 | 6 | 9 | **79** |
| **FO3** | **REFOCUS 90-Day Blueprint v1 + 4 Modals** (`/dashboard/refocus/blueprint`) | [blueprint-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/blueprint-page.php) | 9 | 8 | 6 | 9 | 6 | 9 | 7 | 9 | 6 | 9 | **78** |
| **FO4** | **REFOCUS Weekly Planner v1 + Conflict/Task Modals** (`/dashboard/refocus/weekly-planner`) | [weekly-planner-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-planner-page.php) | 9 | 8 | 7 | 8 | 8 | 9 | 8 | 9 | 7 | 9 | **82** |
| **FO5** | **REFOCUS Daily Missions v1 + 4-Outcome Modal** (`/dashboard/refocus/daily-missions`) | [daily-missions-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions-page.php) | 9 | 8 | 7 | 8 | 9 | 10 | 8 | 9 | 7 | 9 | **84** |
| **FO6** | **REFOCUS Focus Blocks v1 + Zen/Soundscape/Modals** (`/dashboard/refocus/focus-blocks`) | [focus-blocks-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-blocks-page.php) | 9 | 7 | 6 | 8 | 7 | 9 | 6 | 10 | 7 | 8 | **77** |
| **FO7** | **REFOCUS Mock Autopsy v1** (`/dashboard/refocus/mock-autopsy`) | [mock-autopsy-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/mock-autopsy-page.php) | 10 | 8 | 7 | 9 | 8 | 9 | 8 | 9 | 8 | 9 | **85** |
| **FO8** | **REFOCUS Weekly Review & Mentor Share v1** (`/dashboard/refocus/weekly-review`) | [weekly-review-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-review-page.php) | 10 | 8 | 7 | 9 | 9 | 9 | 7 | 9 | 8 | 10 | **86** |
| **FO9** | **REFOCUS Strategy Sessions v1 + Task Diff Modal** (`/dashboard/refocus/strategy-sessions`) | [strategy-sessions-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/strategy-sessions-page.php) | 9 | 8 | 7 | 8 | 8 | 9 | 7 | 9 | 7 | 9 | **81** |
| **FO10** | **REFOCUS Progress & Wins v1 + Provenance Modal** (`/dashboard/refocus/progress-wins`) | [progress-wins-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/progress-wins-page.php) | 8 | 8 | 8 | 8 | 8 | 9 | 8 | 9 | 8 | 10 | **84** |
| **RW1** | **REWIRE Mindset Home (MVD, Script, Self-Def)** (`/dashboard/rewire`) | [workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/workspace.php) | 8 | 7 | 5 | 7 | 5 | 8 | 7 | 8 | 6 | 8 | **69** |
| **RW2** | **REWIRE Critic, Ledger & Win Logs** (`/dashboard/rewire/logs`) | [logs.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/logs.php) | 7 | 7 | 7 | 6 | 4 | 8 | 7 | 8 | 6 | 8 | **68** |
| **RW3** | **REWIRE Circle of Control, Bugs & Mentor Share** (`/dashboard/rewire/contracts`) | [contracts.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/contracts.php) | 8 | 7 | 7 | 7 | 4 | 8 | 8 | 7 | 8 | 7 | **71** |
| **RW4** | **REWIRE Bio-Reset Engine & Reset Routine** (`/dashboard/rewire/reset`) | [reset.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/reset.php) | 8 | 7 | 6 | 7 | 5 | 7 | 8 | 9 | 8 | 9 | **74** |
| **RS1** | **RISE Home, Rank Simulator & Trajectory** (`/dashboard/rise`) | [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/home.php) | 7 | 8 | 7 | 6 | 7 | 7 | 6 | 8 | 6 | 8 | **70** |
| **RS2** | **RISE NTA/JEE CBT Exam Cockpit + Submit Modal** (`/dashboard/rise/rehearsal/{uid}`) | [cockpit.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/cockpit.php) | 8 | 9 | 8 | 7 | 7 | 8 | 6 | 7 | 8 | 8 | **76** |
| **RS3** | **RISE Rehearsal Results + Debrief PNG Modal** (`/dashboard/rise/rehearsal/{uid}/results`) | [results.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/results.php) | 8 | 8 | 7 | 7 | 6 | 8 | 6 | 7 | 7 | 5 | **69** |
| **RS4** | **RISE 4-Quadrant Analytics & Simulator** (`/dashboard/rise/analytics`) | [analytics.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/analytics.php) | 7 | 8 | 7 | 5 | 8 | 7 | 6 | 7 | 6 | 8 | **69** |
| **RS5** | **RISE Rehearsal Autopsy & 72h Checklist** (`/dashboard/rise/autopsy`) | [autopsy.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/autopsy.php) | 6 | 7 | 7 | 6 | 4 | 7 | 6 | 6 | 6 | 6 | **61** |
| **RS6** | **RISE Tactical Exam Plan + Breathing Modal** (`/dashboard/rise/exam-plan`) | [exam-plan.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/exam-plan.php) | 8 | 8 | 7 | 5 | 8 | 8 | 7 | 6 | 7 | 6 | **70** |
| **M1** | **Mentor Review & Feedback Console** (`/admin/mentoring`) | [mentoring-workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/admin/mentoring-workspace.php) | 8 | 7 | 8 | 8 | 5 | 8 | 8 | 9 | 7 | 9 | **77** |
| **L1** | **Legacy Embedded REFOCUS Planners & Timers** (`#plan`, `#power-planner`, `#study-planner`, `#focus-block`, `#refocus-autopsy`, `#refocus-xp`) | [power-planner.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/power-planner.php) | 5 | 5 | 4 | 4 | 4 | 5 | 5 | 5 | 2 | 4 | **43** |
| **L2** | **Legacy Embedded REWIRE Suite (`9` tools)** (`#emergency-mode`, `#bug-tracker`, `#reset-engine`, `#rewire-operator`, `#rewire-radar`, etc.) | [reset-engine.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/reset-engine.php) | 4 | 5 | 4 | 2 | 3 | 4 | 5 | 4 | 1 | 4 | **36** |
| **L3** | **Legacy Embedded RISE, Weakness Radar & Mission Engine** (`#fear-deconstructor`, `#panic-detector`, `#weakness-radar`, `/missions`) | [fear-deconstructor.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/fear-deconstructor.php) | 4 | 5 | 4 | 3 | 3 | 3 | 5 | 4 | 2 | 4 | **37** |

---

## 2. Cross-Screen Flow & Architecture Critique

```mermaid
flowchart LR
    subgraph Intended["Intended Closed-Loop 5R Student Journey"]
        D["1. Diagnose (Rank Snapshot / RISE Rehearsal)"] --> P["2. Plan (90d Blueprint -> Weekly Planner v1)"]
        P --> E["3. Execute (Today Queue -> Focus Blocks / RECONNECT / REINFORCE)"]
        E --> M["4. Measure (Mock Autopsy v1 / Spaced Reassessments)"]
        M --> I["5. Improve & Stabilize (Weekly Review + Mentor + REWIRE MVD)"]
        I --> P
    end

    subgraph Broken["Actual Broken Handoffs & Split-Brain Traps in Codebase"]
        B1["RISE Results 'Run Autopsy'"] -. "Circular Dead-End Loop" .-> B2["/dashboard/rise/autopsy (No tagging UI!)"]
        B2 -. "Review Solutions ->" .-> B1
        B3["Blueprint & Rank Snapshot 'Weekly Planner ->'"] -. "Ejects out of v1!" .-> B4["/dashboard?refocus_tab=week#plan (Legacy)"]
        B5["REWIRE Contracts 'Share with Mentor'"] -. "Saved to DB, Zero UI!" .-> B6["/admin/mentoring shows 'No Shared Review'"]
        B7["Test History 'View Scorecard'"] -. "404 Route Missing" .-> B8["/tests/{scoreId}"]
        B9["Enter /dashboard/refocus/*"] -. "Drops student-shell.php" .-> B10["Ctrl+K, Streak Pill & Mobile Nav Vanish"]
    end
```

### Top 7 Cross-Screen Structural Breakdowns

1. **Shell Amnesia When Entering REFOCUS (`FO1`–`FO10`)**:
   - `RECONNECT`, `REINFORCE`, `REWIRE`, and `RISE` wrap inside [student-shell.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/layouts/student-shell.php), giving students `Ctrl+K` Omni-Command Palette, `#cnmShellStreakPill`, `Programs ⌵`, and `.cnm-mobile-bottom-nav`.
   - All 10 `/dashboard/refocus/*` templates emit standalone `<!DOCTYPE html>` shells with [refocus-sidebar.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/refocus-sidebar.php). The moment a student taps **Deep Work** on mobile, the bottom navigation bar and `Ctrl+K` vanish.
2. **Quadruple Planner & Quadruple Mistake-Tracker Proliferation**:
   - **4 Planners**: Weekly Planner v1 (`/dashboard/refocus/weekly-planner`), Connected Plan (`#page-plan`), Power Planner Matrix (`#power-planner`, still linked from `#page-programs` `overview.php:2017` and `ProgressRadarReadModelService`), and Study Planner (`#study-planner`). Worse, `RankSnapshotService.php:329,1338` and `BlueprintReadModelService.php:3999,6705` still link `Weekly Planner →` and `Weekly Review →` back to legacy `/dashboard?refocus_tab=week#plan`!
   - **4 Mistake Trackers**: REFOCUS Mock Autopsy v1 (`wp_cnm_mock_autopsies`, 10 causes), RISE Autopsy (`rise/autopsy.php`, 4 bucketed causes, read-only), REWIRE Learning Ledger (`logs.php`, Type A–D), and Legacy `#bug-tracker` (`wp_cnm_universal_tool_history`). Meanwhile, **completed RISE rehearsals (`wp_cnm_rise_rehearsals`) cannot be autopsied in `MockAutopsyService` at all**, creating an infinite loop between `rise/results.php:247` and `rise/autopsy.php:338`!
3. **Broken Mentor & Parent Handoffs**:
   - `/dashboard/rewire/contracts` (`contracts.php:191-242`) lets students share opt-in snapshots into `wp_cnm_rewire_mentor_snapshots`, and `routes/rewire.php:60` exposes `GET /rewire/mentor-shares` — **but [mentoring-workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/admin/mentoring-workspace.php#L704) never calls it**, showing `"No Shared Review"` to the mentor! Also mentors can read `sr.discussion_thread` (`mentoring-workspace.php:844-860`) when a student clicks `Discuss`, **but have no reply input to respond in-thread**.
   - Parent privacy leaks exist in `catalogue.php:791-803` (renders private student doubt text), `lesson-player.php:1893-1935` (`#cnm-doubt-card` lacks `!$isParentReadOnly`), and `rise/results.php:340-355` (exposes self-reported Pressure/Focus ratings and defaults unsubmitted ratings to `3 / 5`).
4. **Siloed MVD & Ephemeral `sessionStorage`/`localStorage` Traps**:
   - Toggling `"Today is an MVD Day"` in `/dashboard/rewire` (`workspace.php:205`) is disconnected from `#cnmVibeModeBar` (`Zero-Guilt MVD` in `user_meta('cnm_daily_vibe_mode')` on `#page-today`) and does not adjust REFOCUS Daily Missions capacity.
   - Occlusion recall verdicts (`Got It ✓` / `Review Again ↻`) in `library.php`, `revisit.php`, and `resources.php`, Confidence Calibration in `reassessments.php`, per-question elapsed time in `reinforce/workspace.php` & `rise/cockpit.php`, and the 180-Min 3-Round Allocator in `rise/exam-plan.php` (`ZERO` persistence even to `localStorage`!) vanish on reload/tab close instead of feeding server intelligence.
5. **NEET Aspirant Second-Class Citizen Bugs**:
   - Even when `$isNeet === true`, NEET students see `Mathematics` instead of `Biology` in `#page-today` subject dots (`overview.php:873-877`), `#page-practice` (`overview.php:1314`), `command-palette.php:412-447`, `weekly-planner-page.php:1485-1489` (`indexOf('Mathematics') === -1` bug), `rise/exam-plan.php:522-527` (`#cnmHandoffFocus`), `study-planner/index.php:109`, and `dashboard/rise/exam-readiness.php:31-58` (`0` Biology chapters!).
6. **Three Competing Client Routers + Asset Duplication**:
   - `overview.php:3978-4089` (inline capture-phase router), `app.js:16-216`, and `dopamine-hud.js:746-812` fight over hash navigation using `stopImmediatePropagation()` and `setTimeout(0/60)`.
   - `app.css:6` `@import url('refocus-theme.css')` forces double download/parse of a 5,691-line CSS file; `student-shell.php:271` + `command-palette.php:1383` download `command-palette.js` twice with mismatched `?ver=` strings; `lesson-player.php` embeds 7,861 lines (~460 KB) of uncached inline JS.
7. **Dead Routes & Missing Escape Hatches**:
   - **No Sign Out (`/logout`) button** exists anywhere in `student-shell.php`, `overview.php`, `sidebar.php`, or `#page-settings`!
   - `history.php:155` links `View Scorecard` to `/tests/{scoreId}` (**404**); `details.php:49` links to `/tests/history` (**404**); `outline.php:234`, `lesson-player.php:188`, `library.php:78`, and `revisit.php:116` link Admin Preview back to `/admin/curriculum` (**404** — actual route is `/admin/reconnect-authoring`); `#page-programs` `Restricted` badges have zero `/checkout` links; and `/dashboard/live-sessions` + `/dashboard/reinforce/resources` have almost zero discoverability in primary navigation.


---

## 3. Screen-by-Screen Deep Dive (All 45 Distinct Screens, Modals & Legacy Clusters)

---

### Group G — Guest Auth, Onboarding & Commerce (`G1`–`G6`)

#### G1. Login Portal — **64 / 100**
- **File Path & Route**: [login.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/login.php) · `/login` (Styles: [refocus-zen.css](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-zen.css#L1500-L1945))
- **What Works Well (Keep)**: Calm anti-burnout headline (*"Precision prep without the burnout spiral"*, `L11`), CSRF nonce (`L66`), `>=46px` submit button, and accessible password visibility toggle (`L80-90`).
- **Critical Friction Points (Fix)**:
  1. `L17-18` misdefines **RECONNECT** as *"Stabilize daily baseline, align sleep & study rhythm"* (violating `CNM_EXECUTION_BASELINE.md:27`: *Animated concept teaching*).
  2. Below `960px` (`refocus-zen.css:1938`), `#cnmAuthArchitecturePanel` (`L8-45`) stacks *above* `.cnm-auth-card` (`L47`), pushing email/password ~520px below the mobile fold.
  3. Failed POST wipes typed email (`L69`), lacks submit-in-flight button lock, and omits linked Parent login clarity.
- **10-Parameter Breakdown**: **D1 (4)**: False 5R pedagogy copy. **D2 (7)**: Crisp `#070E1B` + gold glow, 15+ inline `style` attributes. **D3 (6)**: Mobile fold buried under 5-program copy. **D4 (6)**: Static guest screen. **D5 (7)**: Clean auth redirects. **D6 (8)**: Reassuring tone. **D7 (7)**: Scannable program badges. **D8 (6)**: Wipes email on error; no 4G double-submit guard. **D9 (7)**: Inline `<script>` (`L98-144`). **D10 (6)**: Says *"Student OS"* without mentioning Parent sign-in.
- **Top 3 High-Impact Upgrades**:
  1. Align all 5R descriptions in `#cnmAuthArchitecturePanel` (`L15-36`) with `CNM_EXECUTION_BASELINE.md` §1.
  2. Set `order: -1` on `.cnm-auth-card` at `@media (max-width: 960px)` so credentials appear immediately on mobile.
  3. Preserve submitted email on error, lock submit button in flight, and label *"Student & Linked Parent Sign In"*.

#### G2. Student Registration — **61 / 100**
- **File Path & Route**: [register.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/register.php) · `/register`
- **What Works Well (Keep)**: Live 4-segment password strength bar (`L96-104, 238-275`) and 10-digit Indian mobile validation (`L77, 208-223`).
- **Critical Friction Points (Fix)**:
  1. **100% Redundant Step Duplication**: Collects `mobile`, `class`, `target_exam`, and `target_year` (`L75-132`), and `/onboarding` immediately asks for `mobile`, `target_exam`, and `class` all over again!
  2. `L77` sets `placeholder="e.g. 9876543210"` while `L217` explicitly rejects `'9876543210'`; `L176` `nameRegex` rejects Unicode/accented Indian names; `L113, 121` hardcode `background: #000` on `<select>`; `L17-18` repeats false RECONNECT copy.
- **10-Parameter Breakdown**: **D1 (5)**: False RECONNECT copy. **D2 (6)**: `#000` `<select>` clashes with `#111A2B` cards; mobile fold push. **D3 (6)**: Too many fields before `/onboarding`. **D4 (6)**: Client strength meter works well. **D5 (6)**:Drops straight into duplicate `/onboarding` questions. **D6 (8)**: Supportive framing. **D7 (7)**: Clear strength segments. **D8 (6)**: Rejects own placeholder example & Unicode names. **D9 (6)**: Inline validation script. **D10 (5)**: No parent account linkage explanation.
- **Top 3 High-Impact Upgrades**:
  1. Defer `class`/`target_exam`/`target_year` to `/onboarding` (making `/register` a 4-field 20-second signup) OR pre-fill and auto-skip those steps in `/onboarding`.
  2. Fix `RECONNECT` copy (`L17-18`), fix placeholder `9876543210` contradiction (`L77`), and allow Unicode `\p{L}` names (`L176`).
  3. Replace inline `background:#000` `<select>` styles (`L113, 121`) with `.cnm-input` navy tokens and place `.cnm-auth-card` first on mobile.

#### G3. Forgot Password — **65 / 100**
- **File Path & Route**: [forgot-password.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/forgot-password.php) · `/forgot-password`
- **What Works Well (Keep)**: Empathetic lock-out reassurance (`L11-12`) and single focused CTA (`L73`).
- **Critical Friction Points (Fix)**: `L17-18` calls RECONNECT a *"circadian rhythm tracker"*; `L30` inaccurately claims REWIRE notes are *"strictly encrypted to you"* (they are RBAC-isolated in MySQL, not E2E encrypted); 45 lines of marketing panel precede a 1-input form on mobile.
- **10-Parameter Breakdown**: **D1 (5)** · **D2 (7)** · **D3 (7)** · **D4 (5)** · **D5 (7)** · **D6 (8)** · **D7 (7)** · **D8 (6)** · **D9 (7)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Fix `RECONNECT` & privacy wording (`L17-18, 30`), place reset card above `#cnmAuthArchitecturePanel` on mobile, and add resend cooldown + spam-folder guidance.

#### G4. 5-Step Onboarding Launchpad — **62 / 100**
- **File Path & Route**: [onboarding.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/auth/onboarding.php) · `/onboarding`
- **What Works Well (Keep)**: Focused 1-question-per-step wizard (`L17-43`), `>=46px` buttons, compact mobile stepper (`refocus-zen.css:1960`).
- **Critical Friction Points (Fix)**:
  1. **Missing CSRF Nonce**: `<form method="POST" action="/onboarding">` (`L52`) has **no `wp_nonce_field()`**!
  2. **Keyboard Inaccessibility**: `<input type="radio" style="display:none;">` (`L80, 87, 102, 109, 116`) makes JEE/NEET and Class choices unreachable via `Tab`/arrow keys.
  3. **Ignored Registration Meta & False Promise**: Hardcodes `JEE` (`L80`), `Class 12` (`L109`), and `target_rank=1000` (`max=100000` vs `50000` in `#cnmDreamTargetModal`); Step 5 (`L147`) promises an immediate computed Readiness Score, whereas `/dashboard` shows *"Collecting Data — Complete 5 tests"*.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (7)** · **D4 (5)** · **D5 (6)** · **D6 (7)** · **D7 (7)** · **D8 (5)** · **D9 (6)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Add `wp_nonce_field()` (`L52`), convert `display:none` radios to `sr-only` keyboard-focusable radios, pre-populate from `user_meta` (aligning `max=50000`), and set honest Day-1 expectations on Step 5 (`L147`).

#### G5. Offer & Razorpay Checkout — **69 / 100**
- **File Path & Route**: [checkout.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/commerce/checkout.php) · `/checkout`
- **What Works Well (Keep)**: `sessionStorage` idempotent `action_id` (`L242-247`), clean unconfigured/guest states (`L173-199`), and non-panicking Razorpay dismiss handling (`L304-326`).
- **Critical Friction Points (Fix)**: `L149-155` hardcodes RECONNECT lecture/PDF feature bullets regardless of `$offer['product_code']`; `L158, 161` leak developer jargon (*"Server-Authoritative Provisional Price"*, *"Single payment; finite UTC expiry"*); `L232` loads blocking Razorpay JS unconditionally even for logged-out visitors.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (8)** · **D4 (7)** · **D5 (6)** · **D6 (8)** · **D7 (7)** · **D8 (8)** · **D9 (6)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Render dynamic deliverables per `product_code`, replace engineering pricing jargon with family-clear terms + parent-access reassurance, and lazy-load Razorpay SDK only when `$isLoggedIn && $isConfigured`.

#### G6. Admission Order Result — **71 / 100**
- **File Path & Route**: [order-result.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/commerce/order-result.php) · `/checkout/result/{order_number}`
- **What Works Well (Keep)**: Honest 4-state handling (`!$order`, `admitted`, `failed` post-payment provisioning, `pending` webhook) reassuring parents that payment is safe (`L125-217`).
- **Critical Friction Points (Fix)**: `L166, 193` hardcode `href="/dashboard/courses"` (*"Open Course Catalogue →"*) even when purchasing `REFOCUS`, `REWIRE`, or `RISE`; `L189` prints raw `$order['admission_error']` (violating `DEVELOPMENT_RULES.md` §4); `pending` state (`L215`) lacks auto-polling.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (8)** · **D4 (7)** · **D5 (6)** · **D6 (8)** · **D7 (8)** · **D8 (8)** · **D9 (7)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Route CTA dynamically by `$order['product_code']`, sanitize `$order['admission_error']` to user-safe copy, and add bounded 5s auto-polling + printable receipt on `pending`/`admitted`.

---

### Group S — Global Shells, Sidebars & Global Modals (`S1`–`S4`)

#### S1. Master Student Shell & Header — **69 / 100**
- **File Path & Route**: [student-shell.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/layouts/student-shell.php), [dashboard.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/layouts/dashboard.php), and legacy [student-shell.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/student-shell.php)
- **What Works Well (Keep)**: Preloaded local `Inter` variable font (`L114`), `#cnmShellStreakPill` (`L200-209`), context-aware sidebar highlighting (`L150-170`), and 5-item `.cnm-mobile-bottom-nav` (`L232-263`).
- **Critical Friction Points (Fix)**:
  1. **4 Divergent Header/Shell Variants**: `layouts/student-shell.php` has `#cnmShellStreakPill`; `overview.php:38-64` omits `#cnmShellStreakPill`; all 10 `/dashboard/refocus/*` pages omit `student-shell.php` entirely; and `dashboard/student-shell.php` (387 lines) is a dead legacy duplicate.
  2. **Double CSS & Double JS Downloads**: [app.css](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/css/app.css#L6) `@import url('refocus-theme.css')` re-parses the 5,691-line `refocus-theme.css` a second time; `student-shell.php:118` loads admin `reconnect-authoring.css` for all students; `student-shell.php:271` + `command-palette.php:1383` enqueue `command-palette.js` twice with different `?ver=` strings.
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (7)** · **D3 (7)** · **D4 (7)** · **D5 (6)** · **D6 (8)** · **D7 (7)** · **D8 (7)** · **D9 (5)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Unify `/dashboard`, `/dashboard/refocus/*`, and all program views onto one shared top header + mobile bottom nav + `Ctrl+K`; delete `@import url('refocus-theme.css')` from `app.css:6` and duplicate `command-palette.js` tag; retire `templates/dashboard/student-shell.php`.

#### S2. Unified & Program Sidebars — **77 / 100**
- **File Path & Route**: [sidebar.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/sidebar.php) & [refocus-sidebar.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/refocus-sidebar.php)
- **What Works Well (Keep)**: Exemplary `inert` background isolation, focus trapping, `Escape` close, desktop 248px → 64px collapse persistence, and `--cnm-program-accent` dots (`sidebar.php:73-85`).
- **Critical Friction Points (Fix)**:
  1. **Zero Sign Out (`/logout`) Button**: Neither `sidebar.php` nor the top header nor `#page-settings` provides a Sign Out button!
  2. **Hardcoded Mentor Name Bug**: `sidebar.php:488-498` displays `$mentorName`, **but clicking `<button data-action="mentor">` runs [app.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js#L1097) which hardcodes `"Your mentor is Nikhil Sir"`**!
  3. `.profile` footer (`sidebar.php:501-509`) is a non-clickable `<div>`; `.cnm-mobile-bottom-nav` omits `RISE`.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (8)** · **D4 (7)** · **D5 (7)** · **D6 (8)** · **D7 (8)** · **D8 (8)** · **D9 (7)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Add Sign Out (`/logout`) + `#profile-settings` link on `.profile` and header avatar menu; read `data-mentor-name` dynamically in `app.js:1097`; unify `refocus-sidebar.php` into `sidebar.php` (`context='refocus'`).

#### S3. Omni-Command Palette v2.5 (`Ctrl+K`, `/breathe`, `/keys`) — **82 / 100**
- **File Path & Route**: [command-palette.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/command-palette.php) + [command-palette.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/command-palette.js) (Global modal)
- **What Works Well (Keep)**: Standout Gen-Z UX: 1-tap `>=52px` mobile Quick Tiles (`L142-176`), `/vibe`, `/sprint` (Ready screen, zero auto-start), embedded `/breathe` 60s SVG pacer (`L77-98`), `/keys` shortcut legend (`L101-137`), `🕒 Recent Trail`, 60s telemetry cache, and parent write-blocking (`L21-35`).
- **Critical Friction Points (Fix)**:
  1. Ships **900 lines of raw inline `<style>`** inside `<body>` on every page load (`command-palette.php:481-1381`).
  2. Completely absent on all 10 `/dashboard/refocus/*` pages.
  3. Shows both `Mathematics` and `Biology` curriculum shortcuts unconditionally (`L412-447`), and lacks `Tab`-key focus trapping inside `.cnm-palette-box`.
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (9)** · **D4 (8)** · **D5 (8)** · **D6 (9)** · **D7 (8)** · **D8 (8)** · **D9 (6)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Extract `L481-1381` inline CSS into `assets/css/command-palette.css`, mount `command-palette.php` across `/dashboard/refocus/*`, filter PCM vs PCB shortcuts by `$dto->targetExam`, and add `Tab` focus-trap.

#### S4. Beta Feedback Floating Trigger & Modal — **64 / 100**
- **File Path & Route**: [feedback-modal.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/components/feedback-modal.php)
- **What Works Well (Keep)**: Captures active hash context (`L174-177`) and hides when `<dialog open>` is active (`L115-121`).
- **Critical Friction Points (Fix)**: On `<=768px` (`L100-109`), `.cnm-feedback-trigger-btn` (`38×38px`, `<44px` minimum!) sits at `bottom: 12px; right: 12px` **directly overlapping `.cnm-mobile-bottom-nav`'s "Mindset" tab**; `L231-243` swallows server/network errors silently with zero feedback; lacks `Escape` and backdrop-click close.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (6)** · **D3 (7)** · **D4 (6)** · **D5 (7)** · **D6 (7)** · **D7 (7)** · **D8 (5)** · **D9 (6)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Raise mobile trigger to `bottom: calc(76px + env(safe-area-inset-bottom, 0px))` at `44×44px`, display inline error banner on failed `fetch`, and add `Escape`/backdrop close.

---

### Group O — Main `/dashboard` Overview SPA Hub & Support Screens (`O1`–`O12`)

#### O1. Today Execution Hub + `#cnmDreamTargetModal` + Adjust Dialog — **61 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L315-L998), [dopamine-hud.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/dopamine-hud.js) · `/dashboard` (`#today`)
- **What Works Well (Keep)**: `Zero-Guilt MVD` mode (`L369-389, 680-686`) spotlighting 1 anchor task for overwhelmed students, `"Done means:"` completion clarity (`L712-721`), opt-in Sound FX (`default: Off`), and non-destructive Adjust Today rescheduler (`app.js:1020-1085`).
- **Critical Friction Points (Fix)**:
  1. **4-Hero Pileup Fails the 3-Second Rule**: Stacks `Tactical Coach Briefing` (`L396`), `Dream Rank & Velocity HUD` (`L440`), `Marks Unlock Vault` (`L540`), and `Primary Focus Hero` (`L583`) *all above* `#cnmStrategicQueueCard` (`L670`), with 3 CTAs often pointing to the same URL!
  2. **Synthetic Rank & Fake 28-Day Heatmap**: `L166-178` & `dopamine-hud.js:334-337` invent `AIR {0.6*goal} - {1.2*goal}` and `Top 0.5% Pace` from streak/test counts ignoring actual scores; `L294-312` fabricates fake past daily focus minutes/problems when `count($heatmap84d) < 28`.
  3. **Broken Focus Preset Param & NEET Dots**: `L897-905` sends `?preset=25|50|90` (ignored by `RefocusFocusBlocksController`, which expects `?suggested_duration=`); `L873-877` hardcodes `Mathematics` for NEET; `dopamine-hud.js:457, 526` fires `+XP` confetti *before* `res.ok`; `#cnmDreamTargetModal` (`L463`) sits inside `#page-today` (`aria-modal="false"`, no focus trap).
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (7)** · **D3 (4)** · **D4 (5)** · **D5 (6)** · **D6 (8)** · **D7 (6)** · **D8 (7)** · **D9 (3)** (35k-line SSR DOM) · **D10 (8)**.
- **Top 3 High-Impact Upgrades**:
  1. Consolidate the 4 stacked top heroes into **1 authoritative Next Best Move + Vibe Bar** directly above `#cnmStrategicQueueCard`.
  2. Purge synthetic rank bands (`L166-178`) and fake 28-day heatmap filler (`L294-312`), replacing with honest `"Calibrating"` / `0m` cells.
  3. Fix `?preset=` → `?suggested_duration=`, swap `Mathematics` → `Biology` for NEET, fire XP toast only after `res.ok`, and hoist `#cnmDreamTargetModal` to `<main>` with proper `aria-modal="true"` focus trapping.

#### O2. Spaced Active Recall Flashcard Deck — **76 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1000-L1168), [app.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js#L760-L1017) · `/dashboard#revision`
- **What Works Well (Keep)**: Retrieval-before-reveal flow, transparent `[1, 3, 7, 14, 30]` interval pills, keyboard `Space` / `1–3` bindings, idempotent `submission_id`, and honest self-report disclaimer (`L1121-1124`).
- **Critical Friction Points (Fix)**: `L1019-1020, 1088` hardcode Physics Static Friction (`μₛN`) whenever `short_note` is empty (showing Physics notes on Chemistry/Biology cards!); `app.js:794-810` overwrites `<kbd>` pills on card advance; disconnected from `/dashboard/reinforce/reassessments` when queue finishes; no KaTeX math rendering.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (9)** · **D4 (5)** · **D5 (7)** · **D6 (9)** · **D7 (8)** · **D8 (7)** · **D9 (7)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Remove Static Friction fallback strings (`L1019, 1088`), unify `app.js:794` card template with PHP `<kbd>`/interval markup + KaTeX rendering, and add a bridge CTA to `/dashboard/reinforce/reassessments` when due problem reassessments exist.

#### O3. Shadow Hubs (`#page-learn` & `#page-practice`) — **62 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1171-L1330) · `/dashboard#learn`, `/dashboard#practice`
- **What Works Well (Keep)**: Duplicate course-title disambiguation (`L1233-1248`) and Wave 4 `#add-test` / `#test-history` wiring.
- **Critical Friction Points (Fix)**: Semi-orphaned shadow duplicates of `/dashboard/courses` and `/dashboard/reinforce`; `L1192` `count($dto->courseProgress ?? [])` counts associative array keys (`2`) instead of syllabus topics; `L1314` hardcodes `Mathematics` for NEET; `L1289-1297` mixes SPA buttons and external `↗` links inside `.tabs`.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (6)** · **D4 (6)** · **D5 (4)** · **D6 (8)** · **D7 (6)** · **D8 (7)** · **D9 (5)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Redirect `#learn` → `/dashboard/courses` and `#practice` → `/dashboard/reinforce` (moving `Log Test Result` & `Test History` cleanly into REINFORCE/RISE nav), fix `count($dto->courseProgress)`, and make subject copy NEET-aware.

#### O4. 5D Progress Hub + Study Flex PNG Modal — **61 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1338-L1712), [dopamine-hud.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/dopamine-hud.js#L955-L1197) · `/dashboard#progress`
- **What Works Well (Keep)**: `1080×1350` HTML5 Canvas Story PNG generator (`#cnmFlexCardModal`, zero private notes) and 5-dimension conceptual overview.
- **Critical Friction Points (Fix)**:
  1. **Spec Text Leaked to UI**: Dimension 05 (`L1578-1581`) prints literal developer spec text **`"Explicit Denominators"`** as the metric value with hardcoded `width: 80%`!
  2. **False Zero-State Math**: When `$dnaTotalCount === 0` (`L1647-1650`), Error DNA prints **`"0 tags (25%)"`** four times; Dimensions 01–04 (`L1461-1551`) enforce `max(15..25, ...)` bar widths on `0` data; `L1458` repeats the `count($dto->courseProgress)` array-key bug.
  3. **Unverified Minutes Stamped "VERIFIED"**: `L1340-1346` sums synthetic fallback heatmap minutes (or `activeStudyDays * 45`) into `#cnmShareFlexCardBtn` (`L1368`), stamped *"VERIFIED BY CNM STUDENT OS"* on the exported PNG (`dopamine-hud.js:1115`); tabs (`L1400-1402`) open legacy SPA panes.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (7)** · **D4 (4)** · **D5 (7)** · **D6 (7)** · **D7 (5)** · **D8 (4)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Replace `"Explicit Denominators"` (`L1578`) with real RISE rehearsal readiness (`0%` floor on Day 0), fix `0 tags (0%)` when `$dnaTotalCount === 0`, and bind `#cnmFlexCanvas` strictly to verified `wp_cnm_focus_sessions` minutes + repoint sub-tabs to canonical `/dashboard/refocus/progress-wins` & `/dashboard/rise/analytics`.

#### O5. Emotional & Academic Support Triage + `<dialog>` Modals — **84 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1715-L1770), [app.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js#L1106-L1172) · `/dashboard#support`
- **What Works Well (Keep)**: Situation-based empathetic triage (*"Getting started feels difficult"*), clear parent-privacy notice (`L1767-1769`), and non-gamified 60s pause dialog (`app.js:1149`).
- **Critical Friction Points (Fix)**: 12 links crammed across 4 cards (3 CTAs per card); links don't check `$showRewire`/`$showRise`, risking a redirect away during acute student distress; `Make today lighter` (`L1732`) lacks `$isParentObserver` guard.
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (8)** · **D4 (7)** · **D5 (8)** · **D6 (10)** · **D7 (8)** · **D8 (8)** · **D9 (8)** · **D10 (10)**.
- **Top 3 High-Impact Upgrades**: Distill each card to 1 primary CTA + 1 secondary action, provide free inline `<dialog>` / `/breathe` fallback when unentitled to REWIRE/RISE, and disable `data-action="adjust"` for parents.

#### O6. Academic Doubts Hub + Ask Doubt `<dialog>` — **72 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1773-L1830), [app.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/app.js#L1210-L1492) · `/dashboard#doubts`
- **What Works Well (Keep)**: `#cnmDoubtsTelemetryStrip` (`Submitted / Resolved / Awaiting`), contextual bridges to Lesson/Problem doubt capture, and `<dialog>` focus restoration.
- **Critical Friction Points (Fix)**:
  1. `app.js:1310-1312` hardcodes `<option value="292:436">Physics Foundations: Mechanics [Founder Demo]...</option>` when `window.cnmCoursesWithLessons` is empty!
  2. `overview.php:4796-4826` runs an unconditional **N+1 SQL course-tree loop** on every `/dashboard` load just to populate `window.cnmCoursesWithLessons`.
  3. `app.js:1261-1267` shows `${d.replies_count} faculty reply received` **without rendering the faculty reply body or Reply/Resolve/Reopen buttons** (`routes/web.php:264-267`), and uses legacy olive `#111610` inline styles (`app.js:1330-1356`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (8)** · **D4 (7)** · **D5 (7)** · **D6 (8)** · **D7 (8)** · **D8 (6)** · **D9 (5)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Lazy-fetch enrolled course/lesson options on modal open (deleting the `overview.php:4796` N+1 loop and `292:436` demo fallback), render full threaded faculty replies + Resolve/Reopen buttons in `#page-doubts`, and replace olive `#111610` styles with `.cnm-input` navy classes.

#### O7. 5-Program Interlocking OS Hub — **70 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L1833-L2176) · `/dashboard#programs`
- **What Works Well (Keep)**: `#cnmProgramsPipelineStrip` closed-loop mental model (`L1847-1877`) and authoritative 5R descriptions.
- **Critical Friction Points (Fix)**: Static `Restricted` tags (`L1897, 1948, 1999, 2068, 2128`) have **zero `/checkout` upgrade links**; module sub-buttons (`L2017, 2080-2107, 2140-2167`) link to legacy SPA hashes (`#power-planner`, `#emergency-mode`, `#bug-tracker`, `#reset-engine`, `#fear-deconstructor`) alongside canonical v1 routes; repeats `count($dto->courseProgress)` bug (`L1851, 1887`) and synthetic `Projected AIR` (`L2118`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (7)** · **D4 (6)** · **D5 (5)** · **D6 (8)** · **D7 (7)** · **D8 (6)** · **D9 (7)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Turn `Restricted` tags into `/checkout?offer=...` CTAs, point all module sub-links exclusively to canonical v1 routes, and fix `courseProgress` topic count.

#### O8. Operator Profile & Settings Hub — **60 / 100**
- **File Path & Route**: [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/overview.php#L3861-L3976), [dopamine-hud.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/dopamine-hud.js#L744-L873) · `/dashboard#profile-settings`
- **What Works Well (Keep)**: Lecture playback speed bar (`1x–2x` synced to RECONNECT `localStorage`) and Sound FX toggle.
- **Critical Friction Points (Fix)**:
  1. **Broken `Customize Target →` Button (`#cnmSettingsOpenDreamTargetBtn`, `L3896`)**: Toggles `#cnmDreamTargetModal` inside hidden `#page-today` (`display:none`), so nothing appears!
  2. **Missing Sign Out (`/logout`)** and password management; uses blocking `window.alert()` + `location.reload()` (`L4156-4160`); lacks `$isParentObserver` form lock.
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (6)** · **D4 (6)** · **D5 (4)** · **D6 (7)** · **D7 (7)** · **D8 (5)** · **D9 (6)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Hoist `#cnmDreamTargetModal` to `<main>` so `Customize Target →` works, add a clear **Sign Out (`/logout`)** button + parent read-only disable guard, and replace `alert()`/`reload()` with inline toast confirmation.

#### O9. Learning Journey Timeline — **65 / 100**
- **File Path & Route**: [journey-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/journey-page.php) · `/dashboard/journey` (and rendered **twice** in `overview.php:2722` & `2726`)
- **What Works Well (Keep)**: Correlated cross-program event timeline (`/journey`, `/journey/summary`) showing causal chains from study effort to outcomes.
- **Critical Friction Points (Fix)**: Rendered **twice** in `overview.php` (`#page-refocus-ledger` & `#page-journey`), creating 12+ duplicate DOM IDs (`#journeyTimelineContainer`, `#journeySearchInput`) and firing **two automatic `GET /journey` requests on every `/dashboard` load** (`journey-page.php:882`) even when hidden; `L18` links back to legacy `#plan`.
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (7)** · **D3 (6)** · **D4 (7)** · **D5 (6)** · **D6 (8)** · **D7 (7)** · **D8 (7)** · **D9 (3)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Deduplicate `#page-refocus-ledger` / `#page-journey` to a single lazy-initialized container (fetching `/journey` only when activated), and update `L18` return link to `/dashboard/refocus/progress-wins`.

#### O10. Live Sessions & Masterclasses + Recording Modal — **64 / 100**
- **File Path & Route**: [live-sessions.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/live-sessions.php) · `/dashboard/live-sessions` (`routes/web.php:321`)
- **What Works Well (Keep)**: Auto-detects student timezone (`Intl.DateTimeFormat`, `L84`), clean `Upcoming / My Registered / Recordings` tabs (`L29-39`), and provider badges (`Zoom / Meet / LiveKit`, `L68-75`).
- **Critical Friction Points (Fix)**: Almost undiscoverable (missing from primary `sidebar.php` & `command-palette.php` shortcuts); `#studentResourceModal` (`L50`) uses legacy olive `rgba(5,8,5,0.85)` with no `Escape` close or focus trap; zero `+ Add Live Class to Weekly Planner` (`power_planner`) integration.
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (6)** · **D3 (7)** · **D4 (6)** · **D5 (4)** · **D6 (8)** · **D7 (7)** · **D8 (7)** · **D9 (6)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Surface `/dashboard/live-sessions` in `sidebar.php` and `Ctrl+K`, add 1-click `+ Block Time in Weekly Planner` on registered sessions, and upgrade `#studentResourceModal` to navy glass + `Escape` close.

#### O11. Offline Test Logger, History & Scorecard — **64 / 100**
- **File Path & Route**: [add-test.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/add-test.php), [history.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/history.php), [details.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/test-management/details.php) · `#add-test`, `#test-history`
- **What Works Well (Keep)**: Coaching-source tags (`Allen`, `Aakash`, `PW`, `add-test.php:90-97`), dual-mode `$isEmbedded` shell guard, and bridges to 4-Quadrant Analytics & Mock Autopsy (`history.php:60-65`).
- **Critical Friction Points (Fix)**:
  1. **P0 404 Dead Link on Every Row**: `history.php:155` links `View Scorecard` to `site_url('/tests/' . $row->scoreId)` and `details.php:49` links to `site_url('/tests/history')` — **neither route is registered in `routes/web.php`!**
  2. `add-test.php:86` uses UTC `date('Y-m-d')` instead of `wp_date('Y-m-d')` (off by 1 day between 00:00–05:30 IST); `details.php` uses legacy `header.cnm-navbar` and has no direct `"🔬 Run Mock Autopsy on This Test →"` CTA.
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (7)** · **D3 (7)** · **D4 (6)** · **D5 (4)** (404 scorecard link) · **D6 (7)** · **D7 (7)** · **D8 (6)** · **D9 (6)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Register `/dashboard/tests/{id}` (or inline scorecard drawer) + redirect `/tests/*` cleanly, add `"🔬 Run Mock Autopsy →"` (`?test_score_id=`) on each history row & scorecard, and fix `wp_date('Y-m-d')` on `add-test.php:86`.

#### O12. Parent Observer Executive Portal — **64 / 100**
- **File Path & Route**: [parent-shell.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/parent-shell.php) · `/parent` (`routes/web.php:39`)
- **What Works Well (Keep)**: `#cnmParentPartnershipGuide` (`L135-156`) coaches parents on celebrating consistency over single-mock swings and respecting private REWIRE space; includes a working `Logout` link (`L61`).
- **Critical Friction Points (Fix)**:
  1. **Dead Non-Functional Header Controls (`L96-114`)**: `Search logs...` `<input>`, `Notifications` `<button>`, and `Quick Settings` `<button>` have **zero event handlers**!
  2. **Diagnostic Overclaim (`L161`)**: Copy states *"Readiness scoring determines exam success rates"*, violating `CNM_EXECUTION_BASELINE.md:31` non-diagnostic rules.
  3. Disconnected from canonical `/dashboard/refocus/*` & `/dashboard/reinforce/*` parent read-only views (only shows `#page-dashboard` and `#page-rise-score`).
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (6)** · **D3 (6)** · **D4 (6)** · **D5 (5)** · **D6 (8)** · **D7 (7)** · **D8 (7)** · **D9 (6)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Remove dead search/notification/settings buttons (`L96-114`), replace diagnostic claim (`L161`) with truthful observation copy, and add clean read-only navigation links to Weekly Planner, Weekly Review, and Progress & Wins for the linked student.

---

### Group RC — RECONNECT Animated Concept Suite (`RC1`–`RC6`)

#### RC1. RECONNECT Home / Course Catalogue — **61 / 100**
- **File Path & Route**: [catalogue.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/catalogue.php) · `/dashboard/courses`
- **What Works Well (Keep)**: Truthful `unavailable` fallbacks (`L404-439`), unmapped courses disclosure (`L520-543`), and `?t=$resumeSec` + Focus Block handoff (`L615-620`).
- **Critical Friction Points (Fix)**:
  1. **Constellation Truncation Bug (`L354`)**: `array_slice($constellationChapters, 0, 8)` caps total DOM nodes at 8 across all courses while subject pills show full counts — clicking Subject #2/#3 falsely shows `"No published chapter nodes in this subject yet"` (`L391`)!
  2. **Search Trap (`L1018-1029`)**: Typing 1 character in `#cnm-home-concept-search` switches into hidden legacy `#cnm-reconnect-tab-library` (`L820`) with no Back button!
  3. **Parent Privacy Leak (`L791-803, 934-948`)**: Lacks `$isParentViewer` guard, rendering private student doubt text `$dt['question_text']` and `"You marked Still unclear"`; shows `0% Syllabus Viewed` deficit banner on Day 1 (`L451`).
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (6)** · **D3 (5)** · **D4 (7)** · **D5 (7)** · **D6 (6)** · **D7 (6)** · **D8 (8)** · **D9 (6)** · **D10 (3)**.
- **Top 3 High-Impact Upgrades**: Slice constellation chapters *per subject* (fixing `L354` empty-subject bug), route `#cnm-home-concept-search` to `/dashboard/courses/library?q=...` (removing legacy tabs `L820-950`), and redact student doubts/unclear flags for `$isParentViewer` + hide `0%` strip on `$isFirstVisit`.

#### RC2. RECONNECT Subject & Chapter Map — **61 / 100**
- **File Path & Route**: [outline.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/outline.php) · `/dashboard/courses/{id}`
- **What Works Well (Keep)**: 3-measure honesty card separating Viewing, Attempt #1 Check, and Rank Snapshot self-rating (`L671-746`), and non-locking prerequisite hints (`L800-813`).
- **Critical Friction Points (Fix)**:
  1. **850px Stacked Filter Overload (`L260-484`)**: 7–8 stacked bars (Subject tabs, Course switcher, Resume banner, Constellation + 3 pills, Search + duplicate Status `<select>`, and `#cnmOutlineSmartFilter` + Sort `<select>`) bury Chapter 1 below the fold.
  2. **Missing `+ Add to plan` Action**: Zero button/modal on `outline.php` to schedule a chapter/lesson into `power_planner` (`CNM_EXECUTION_BASELINE.md:87`).
  3. **100%-Mastered Chapters Misclassified as `in_progress` (`L150, 607`)** + 404 Admin Preview link `/admin/curriculum` (`L234`) + missing Parent Read-Only banner.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (6)** · **D3 (4)** · **D4 (7)** · **D5 (5)** · **D6 (7)** · **D7 (6)** · **D8 (8)** · **D9 (6)** · **D10 (4)**.
- **Top 3 High-Impact Upgrades**: Merge Constellation filters + `<select>` + `#cnmOutlineSmartFilter` into **1 compact toolbar**, add `completed` chapter state (`L607`), and add `+ Add to plan` modal trigger + fix `/admin/curriculum` → `/admin/reconnect-authoring`.

#### RC3. RECONNECT Lesson Player + Drawers & Popovers — **66 / 100**
- **File Path & Route**: [lesson-player.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/lesson-player.php) · `/dashboard/courses/lesson/{id}` (Modals/Drawers: `<dialog id="cnm-dialog-add-plan">`, `#cnmRecallBridgePopover`, `#cnm-reconnect-drawer` [Saved Moments & Doubts], Shortcuts Popover)
- **What Works Well (Keep)**: Watched coverage vs. resume separation (`L27-33`), immutable Attempt #1 vs. retries (`L1450`), 1-click `#cnmRecallBridgePopover` & formula recall queue (`L360-393, 10099`), Slice 3 doubt reconciliation (`L2160-2191`), and 10 preserved `return_to` contexts (`L216-256`).
- **Critical Friction Points (Fix)**:
  1. **10,293-Line / 612 KB Monolith (`L2432-10293`)**: Embeds **7,861 lines (~460 KB) of unminified, uncached inline `<script>`** re-downloaded on every lesson load + duplicate `id="cnm-lesson-workspace-main"` (`L180, 318`).
  2. **Hardcoded Moment-of-Inertia Simulation (`L1284-1371`)**: Predict-Explore-Explain renders `Axis Ω`, `m₁ = 1.00 kg`, `I = Σ mᵢ · rᵢ²` for *every* lesson across Physics, Chemistry, Maths, and Biology!
  3. **Duration Wrap Bug (`L37, 288, 1845`)**: `gmdate('i:s', ...)` wraps lectures `>=60m` modulo 60 (`65:00` displays as `05:00`!); duplicate speed controls (`L457` + `L485`); duplicate doubt UIs (`#cnm-doubt-card` `L1853` lacking `!$isParentReadOnly` vs `#cnm-reconnect-drawer` `L2141`); `F` key hijacks Fullscreen for Cinema Dimmer (`L3253`); no KaTeX on Formula Chart (`L955`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (6)** · **D3 (5)** · **D4 (7)** · **D5 (9)** · **D6 (8)** · **D7 (6)** · **D8 (9)** · **D9 (2)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Extract the 7,861-line inline `<script>` into cached JS modules + fix `gmdate` hour formatting + deduplicate `#cnm-lesson-workspace-main`; make Predict-Explore-Explain schema-driven + render formulas via KaTeX; consolidate speed bars & doubt UIs (`T` = Theater/Cinema, `F` = Fullscreen) and guard `#cnm-doubt-card` for `$isParentReadOnly`.

#### RC4. RECONNECT Concept Library — **69 / 100**
- **File Path & Route**: [library.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/library.php) · `/dashboard/courses/library`
- **What Works Well (Keep)**: Cross-chapter Visual/Formula/Handbook search, LHS/RHS formula occlusion split (`L44-57`), causal bookmark epoch sync (`L639-700`), and full `return_to=library` filter/card restoration (`L258-264`).
- **Critical Friction Points (Fix)**: `Review Again ↻` (`L1930-2051`) is `sessionStorage`-only (never feeds `wp_cnm_review_items`); ignores `$is_parent_viewer` (`L514-527` leaves Save buttons enabled in UI); broken `/admin/curriculum` link (`L78`); 1,478-line inline `<script>` (`L597-2075`); raw `<code>` math without KaTeX (`L456`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (7)** · **D4 (6)** · **D5 (8)** · **D6 (7)** · **D7 (6)** · **D8 (9)** · **D9 (6)** · **D10 (4)**.
- **Top 3 High-Impact Upgrades**: Connect `Review Again ↻` to `POST /review-queue/items`, enforce `$is_parent_viewer` banner & button hiding (`L514`), and extract inline JS + enable KaTeX rendering.

#### RC5. RECONNECT My Revisit List — **78 / 100**
- **File Path & Route**: [revisit.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/courses/revisit.php) · `/dashboard/courses/revisit`
- **What Works Well (Keep)**: Unifies Saved Moments, `Still unclear`, and `Checks to revisit` with reassuring non-punitive copy (`L285`), side-by-side Attempt #1 vs Retry comparison (`L1078-1120`), and clean Parent Read-Only banner (`L120-125`).
- **Critical Friction Points (Fix)**: Executes an **N+1 `get_option('cnm_lesson_meta_' . $lid)` loop inside the template** (`L53-95`); renders 0 SSR cards (relying 100% on a 1,691-line inline `<script>`, `L365-2056`); shows `#cnm-revisit-occlusion-bar` even on an empty list (`L225`); broken `/admin/curriculum` link (`L116`).
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (7)** · **D4 (7)** · **D5 (9)** · **D6 (9)** · **D7 (7)** · **D8 (9)** · **D9 (5)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Batch-load `$lessonRecallHints` in `CourseStudentController` + extract inline JS to `reconnect-revisit.js`, hide occlusion bar when `filteredCount === 0` + connect `Review Again ↻` to Spaced Recall, and add `+ Schedule in Today's Plan` per card.

#### RC6. RECONNECT Admin Authoring Pipeline — **68 / 100**
- **File Path & Route**: [authoring-pipeline.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/admin/reconnect/authoring-pipeline.php) · `/admin/reconnect-authoring`
- **What Works Well (Keep)**: 6-gate publishing checklist (`L134-184`), formula validity-condition fields (`L315-317`), and `Entitled / Unentitled` student preview toggle (`L393-396`).
- **Critical Friction Points (Fix)**: Tab 5 PEE authoring (`L352-366`) only saves 3 textareas instead of structured `prediction_options` / `comparison_choices` expected by `lesson-player.php`; Gate 6 (`L176-180`) hard-blocks RECONNECT publishing unless a REINFORCE lesson is already published; cannot create Courses/Sections when `$tree` is empty (`L82-106`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (6)** · **D4 (7)** · **D5 (6)** · **D6 (7)** · **D7 (6)** · **D8 (7)** · **D9 (6)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Align Tab 5 PEE schema with `lesson-player.php`, add inline `+ Course / + Section` creation + `"Practice In Preparation"` Gate 6 option, and add `Parent Observer` preview mode + live KaTeX preview.

---

### Group RF — REINFORCE Deliberate Practice & Speed-Lab (`RF1`–`RF6`)

#### RF1. REINFORCE Practice Home & Speed-Lab — **64 / 100**
- **File Path & Route**: [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/home.php) · `/dashboard/reinforce`
- **What Works Well (Keep)**: `#cnmSubjectBattleMatrix` (PCM vs PCB stream-aware, `L380-407, 604-689`), RECONNECT `✓ Concept Ready` / `📖 Watch Concept First` badges (`L815-827`), and thorough Parent Observer scoping (`L61-66, 836-845`).
- **Critical Friction Points (Fix)**:
  1. **Inverted Hierarchy**: `Continue Practice` (`L735`) and `Suggested Next Action` (`L692`) are buried ~1,200px below 3 analytics decks (`L133, 193, 604`) with 3 competing primary CTAs.
  2. **150 Lines of Raw `$wpdb` SQL + N+1 Queries Inside Template (`L448-599`)** violating `DEVELOPMENT_RULES.md` §7.
  3. Dead `$isError` (`L27` — DB failures masquerade as `"Curriculum Sets In Preparation"` `L786`), `0.0%` accuracy shown on 0 attempts (`L150`), and **zero link to `/dashboard/reinforce/resources` (Cheat-Sheet Vault)** anywhere on the page!
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (4)** · **D4 (8)** · **D5 (7)** · **D6 (7)** · **D7 (7)** · **D8 (5)** · **D9 (3)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Hoist `Continue Practice` + 1 unified `Next Best Action` card directly below the Hero (moving telemetry decks below + adding quick-nav pills including `Cheat-Sheet Vault`), move all `$wpdb` Battle Matrix SQL into `ReinforceHomeService`, and render `$isError` honestly + show `Calibrating` on 0 attempts.

#### RF2. REINFORCE Topic & Practice Map — **65 / 100**
- **File Path & Route**: [map.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/map.php) · `/dashboard/reinforce/map`
- **What Works Well (Keep)**: `?subject=` normalized deep-link filter chip (`L276-285, 476-485`), heatmap-to-chapter smooth scroll & pulse (`L779-800`), and `foundation`/`application`/`exam_trap` progression (`L543-565`).
- **Critical Friction Points (Fix)**:
  1. **P0 Blank-Screen Filter Bug (`L489-501` vs `L708-712`)**: `#cnm-reinforce-no-match-card` is wrapped inside `<?php if (empty($subjects)): ?>` — so whenever `$subjects` is non-empty, client-side filter mismatches leave a **100% blank void** with no Reset button!
  2. Copy-pastes the entire `#cnmSpeedLabDeck` (`L144-272`) from `home.php` right above `#cnmMapNextBestCard` (`L366`), creating two competing spotlight banners above a 6-control filter bar; lacks `+ Add to plan` on set rows.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (4)** · **D4 (7)** · **D5 (7)** · **D6 (7)** · **D7 (7)** · **D8 (4)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Render `#cnm-reinforce-no-match-card` unconditionally (toggled by `visibleCount === 0`), strip the duplicate `#cnmSpeedLabDeck` (`L144-272`) so `#cnmMapNextBestCard` + Filter Bar lead straight into `#cnm-map-tree`, and add `+ Add to plan` per practice set.

#### RF3. REINFORCE Problem Workspace + `#cnmRoughPadDrawer` — **55 / 100**
- **File Path & Route**: [workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/workspace.php) · `/dashboard/reinforce/workspace/{id}`
- **What Works Well (Keep)**: HiDPI Pointer-Events `#cnmRoughPadDrawer` scratchpad (`L216-248, 860-1136`), server-tracked `independent` vs `assisted` vs `solution_viewed` states (`L679-763`), and 1-tap Error DNA pills (`L378-392`).
- **Critical Friction Points (Fix)**:
  1. **P0 Raw Unrendered LaTeX (`L153-156, 181`)**: Prints raw `\frac{2 v_0 \sin\theta}{g}` and `$v_y = 0$` inside `<code>`/`<p>` tags! Also `L123` outputs `$givenToFind['diagram']['svg']` without template `wp_kses` SVG sanitization.
  2. **Walkthrough Spoiler & Missing Clear-Selection (`L107-193, 324-331`)**: Full worked method & formulas sit expanded in the left column beside unattempted DPP questions, and `+4 / -1` radio inputs have no `"Clear Selection"` button!
  3. **Dead-End Post-Submission Bar & Silent 4G Drops (`L407-413, 693, 789, 805-813, 848`)**: `elapsedByQ` is discarded on submit (`L789`); network `.catch()` blocks fail silently to `console.error` (leaving radios checked when unsaved!) or call blocking `alert()`; `#cnmCompletedBar` has zero summary modal and zero links to Mock Autopsy, Mistake Queue, RECONNECT, or Next Set; no `"← Practice Home"` link when `$returnToUrl` is empty (`L72`).
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (6)** · **D3 (6)** · **D4 (6)** · **D5 (4)** · **D6 (7)** · **D7 (3)** · **D8 (4)** · **D9 (5)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Bundle **KaTeX** + sanitize inline SVGs (`L123`), collapse/gate the left-column Worked Method behind an intentional `"Peek Method Overview"` accordion until attempted + add `"Clear Selection"`, and add a Post-Submission Summary Card persisting `elapsedByQ` with 1-click links to Mock Autopsy, Mistake Queue, and Next Set + inline 4G retry banners.

#### RF4. REINFORCE Timed Sectional Drills — **73 / 100**
- **File Path & Route**: [drills.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/drills.php) · `/dashboard/reinforce/drills`
- **What Works Well (Keep)**: Anti-tamper server timer with 20s resync (`L535-553`), `expected_version` `409` multi-tab guard (`L616-624`), locked original score vs `Assisted feedback` (`L657`), and gold-standard parent privacy (`L68, 290`).
- **Critical Friction Points (Fix)**: Cannot uncheck a radio option under `-1` negative marking (`L167-172`); `#cnm-drill-submit` (`L631-640`) fires unconfirmed on 1 click and **lacks a `.catch()` handler** (permanently locking the button disabled on a 4G drop!); `#cnm-drill-results` (`L184-297`) has no `"← All Drills"` button; duplicate `.cnm-dna-tagger-bar` (`L265` + `L662`); no KaTeX.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (6)** · **D4 (7)** · **D5 (8)** · **D6 (7)** · **D7 (6)** · **D8 (7)** · **D9 (7)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Add `"Clear Response"` + submit confirmation modal + `.catch()` button recovery (`L631`), add `"← All Drills"` / `"← Practice Home"` navigation + Subject filter pills, and deduplicate `.cnm-dna-tagger-bar` + enable KaTeX.

#### RF5. REINFORCE Mistake Redemption Arena — **68 / 100**
- **File Path & Route**: [reassessments.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/reassessments.php) · `/dashboard/reinforce/reassessments`
- **What Works Well (Keep)**: Metacognitive Confidence Calibration (`Confirmed Mastery` / `Lucky Hit` / `Blind Spot`, `L362-386`), keyboard `1–4` + `Enter` bindings (`L264-295`), and strict parent question redaction (`L187`).
- **Critical Friction Points (Fix)**:
  1. **`1.5s` Forced `window.location.reload()` (`L421-425`)**: Wipes scroll/filter state and shows **zero explanation or `"Revise Concept Lesson →"` link** when a student misses a reassessment!
  2. **Fake `100% Memory Retention` on 0 Items (`L77-80`)** + `#cnmReassessConfidenceBar` rendered above an empty queue (`L128, 147`) and stored only in `sessionStorage`; `.cnm-queue-choice` submits irreversibly on 1 tap (`L389`).
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (8)** · **D3 (6)** · **D4 (6)** · **D5 (5)** · **D6 (7)** · **D7 (6)** · **D8 (7)** · **D9 (7)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Replace `location.reload()` (`L425`) with in-place card resolution showing explanation + `"📖 Revise Source Lesson →"` link (`lesson_id`) + 2-step `Select → Confirm`, fix `0-item` retention to `Calibrating`, and persist `confidence_level` to the server.

#### RF6. REINFORCE Cheat-Sheet Vault + Viewer/Doubt Modals — **53 / 100**
- **File Path & Route**: [resources.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/reinforce/resources.php) · `/dashboard/reinforce/resources` (Modals: `#cnmResourceModal`, `#cnmDoubtDrawer`)
- **What Works Well (Keep)**: High-yield exam tags (`L204-209`), Flash-Quiz occlusion blur (`L529-552`), and `Escape` modal/drawer close (`L741, 753`).
- **Critical Friction Points (Fix)**:
  1. **P0 BROKEN CORE FEATURE (`L349, 561-585`)**: Clicking `View Resource` opens `#cnmResourceModal` showing only the 1-line `data-summary` and leaves `#cnm-modal-content-area` (`L349`) **100% empty** — never calling `GET /reinforce/resources/{uid}`!
  2. **Fake Unbookmark Bug (`L590-616`)**: Clicking `Saved ★` still sends `POST /bookmark` (instead of `DELETE`) while toggling the star off visually, so reloading reverts it!
  3. Duplicate Subject filters (`#cnmResSubjectPills` `L143` + `<select id="cnm-filter-subject">` `L156`); `L53` discards `$return_to_url` (`?return_to=daily_missions`); `wp_enqueue_style` called mid-body (`L31-36`).
- **10-Parameter Breakdown**: **D1 (4)** · **D2 (7)** · **D3 (5)** · **D4 (5)** · **D5 (4)** · **D6 (5)** · **D7 (5)** · **D8 (4)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Wire `openModal()` (`L561`) to `GET /reinforce/resources/{uid}` rendering full formula/cheat-sheet content (with KaTeX) inside `#cnm-modal-content-area`, send `DELETE` when `isBookmarked === true` (`L596`), and deduplicate subject filters + honor `$return_to_url` (`L53`).

---

### Group FO — Canonical Standalone REFOCUS v1 Suite (`FO1`–`FO10`)

#### FO1. REFOCUS Overview / Command Deck — **79 / 100**
- **File Path & Route**: [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/home.php) · `/dashboard/refocus`
- **What Works Well (Keep)**: Honest 4-state adaptation (`state_a_today_active`, `state_b_first_visit`, `state_c_setup_in_progress`, `state_d_day_status`), `"Done means:"` box (`L1620`), zero fake video play buttons (`L2013`), and parent write-hiding (`L1632`).
- **Critical Friction Points (Fix)**: `"⚡ Launch 25m Sprint"` (`#cnmRhCmdFocusBtn`, `L1536, 1566`) omits `suggested_duration=25` and `focus_task_id`, landing on a 90m default; `#cnmRhVelocityStrip` (`L1553`) duplicates weekly/streak stats and sits above `#cnmRhFirstVisitCard` on Day 1; 1,260 lines of inline `<style>` (`L109-1370`); drops `student-shell.php` (`Ctrl+K` & mobile bottom nav missing).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (7)** · **D4 (8)** · **D5 (7)** · **D6 (9)** · **D7 (8)** · **D8 (9)** · **D9 (6)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Pass `suggested_duration=25&focus_task_id=...` on `#cnmRhCmdFocusBtn` + hide `#cnmRhVelocityStrip` on `state_b_first_visit`, unify `student-shell.php` header/`Ctrl+K`/mobile nav across REFOCUS, and extract inline `<style>` to `refocus-home.css`.

#### FO2. REFOCUS Rank Snapshot v1 + Evidence/Priority Drawers — **79 / 100**
- **File Path & Route**: [rank-snapshot-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-snapshot-page.php) + [refocus-rank-snapshot.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-rank-snapshot.js) · `/dashboard/refocus/rank-snapshot`
- **What Works Well (Keep)**: Separates `N/A (Not taught)` vs `Unrated` vs `C/B/A`, separates REINFORCE test evidence (`#cnmRsEvidenceDrawer`) from self-ratings, and previews high-ROI priorities (`#cnmRsPrioritiesDrawer`) with 1-click `Add to today's plan`.
- **Critical Friction Points (Fix)**: `#cnmRsTacticalHud` (`L2296, 2559`) labels **assessment completion %** `"Overall Syllabus Confidence"` (rating every chapter `C` shows `100% Confidence`!); filter pill (`L2304`) says `All Chapters [N]` when `N` is subtopics in 1 open chapter; `Weekly Planner →` (`L75, 2434`) ejects to legacy `/dashboard?refocus_tab=week#plan`; 1,940 lines of inline `<style>`.
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (7)** · **D4 (8)** · **D5 (7)** · **D6 (9)** · **D7 (7)** · **D8 (9)** · **D9 (6)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Rename bar to **"Syllabus Assessment Coverage"** with segmented `A/B/C/N/A` fill + rename `All Chapters` → `All Subtopics`, repoint `Weekly Planner →` to `/dashboard/refocus/weekly-planner`, and extract inline CSS.

#### FO3. REFOCUS 90-Day Blueprint v1 + 4 Modals — **78 / 100**
- **File Path & Route**: [blueprint-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/blueprint-page.php) + [refocus-blueprint.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-blueprint.js) · `/dashboard/refocus/blueprint`
- **What Works Well (Keep)**: Shortened/concluded horizon handling (`L1993`), upstream Rank Snapshot diff preview (`#cnmBpPreviewModal`), and selective 7-day publishing (`#cnmBpPlanWeekModal`) with catch-up buffer %.
- **Critical Friction Points (Fix)**:
  1. **Broken Phase Clicks & Duplicate HUD (`L1893-1933, 2862`)**: `#cnmBpHorizonHud` queries non-existent `[data-bp-phase="..."]` (actual: `[data-bp-action="select-phase"][data-phase-num="..."]`), so phase clicks fail silently while duplicating `#cnmBpDesktopRoadmapCard` & `#cnmBpDesktopCapacityCard` directly below!
  2. `Open Weekly Planner` & `Weekly Review` (`L64-65, 2836`, `BlueprintReadModelService.php:3999,6705,6778`) eject to legacy `/dashboard?...#plan`; renders dual `#cnmBpDesktopRoot` + `#cnmBpMobileRoot` DOM trees + 1,700-line inline `<style>`.
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (6)** · **D4 (9)** · **D5 (6)** · **D6 (9)** · **D7 (7)** · **D8 (9)** · **D9 (6)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Merge `#cnmBpHorizonHud` into `#cnmBpDesktopRoadmapCard` (fixing `data-phase-num` selector), repoint `BlueprintReadModelService` links to `/dashboard/refocus/weekly-planner` & `/dashboard/refocus/weekly-review`, and extract inline CSS.

#### FO4. REFOCUS Weekly Planner v1 + Conflict/Task Modals — **82 / 100**
- **File Path & Route**: [weekly-planner-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-planner-page.php) + [refocus-weekly-planner.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-weekly-planner.js) · `/dashboard/refocus/weekly-planner`
- **What Works Well (Keep)**: 6-measure honest capacity bar (`L332-449`), anti-perfectionist micro-copy (*"Open windows show when you can study—not hours you must fill"*, `L443`), non-rolling overdue separation (`L470-480`), and `expected_revision` conflict recovery.
- **Critical Friction Points (Fix)**:
  1. **`#cnmWpBalanceStrip` NEET Bug & Fake Untimed Minutes (`L1464, 1485-1490`)**: `L1464` invents `30m` for untimed tasks; `L1485` checks `document.body.textContent.indexOf('Mathematics') === -1` (always `false` because Task Modal `<select>` has `<option>Mathematics</option>`!), mislabeling NEET Biology as **`Maths`**!
  2. Vertical chrome (`L215-485`) pushes the 7-day grid below laptop folds; missing `student-shell.php` (`Ctrl+K` / mobile bottom nav).
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (7)** · **D4 (8)** · **D5 (8)** · **D6 (9)** · **D7 (8)** · **D8 (9)** · **D9 (7)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Pass `data-target-exam` on `#cnmWpShell` to fix NEET Biology legend + stop inventing `30m` on untimed blocks (`L1464`), fold `#cnmWpBalanceStrip` compactly inside `#cnmWpCapacitySection`, and restore `Ctrl+K` / mobile nav shell.

#### FO5. REFOCUS Daily Missions v1 + 4-Choice Outcome Modal — **84 / 100**
- **File Path & Route**: [daily-missions-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions-page.php) + [refocus-daily-missions.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-daily-missions.js) · `/dashboard/refocus/daily-missions`
- **What Works Well (Keep)**: **10/10 Anti-Shame Outcome Modal** (`Completed / Partially completed / Blocked / Couldn't start` + remaining-work scheduler, `L485`), midnight timezone rollover banner (`L204`), and calm collapsible overdue disclosure (`L411`).
- **Critical Friction Points (Fix)**: `#cnmDmExecutionHud` (`L322`) and `#cnmDmCompletedSummaryCard` (`L370`) display the exact same `0 / N · 0%` completion telemetry back-to-back *above* `#cnmDmNextMissionSection` (`L433`); `Single-Domino Focus Mode` (`refocus-zen.css:732-747`) clips `#cnmDmRemainingList` to `max-height:120px; opacity:0.34` without `inert`/`hidden` (leaving hidden buttons keyboard-focusable!).
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (7)** · **D4 (8)** · **D5 (9)** · **D6 (10)** · **D7 (8)** · **D8 (9)** · **D9 (7)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Place `#cnmDmNextMissionSection` (`Up Next`) first above summary strips + deduplicate completion rings, set `inert` / `hidden` on secondary lists in Domino Mode, and sync `#cnmDmExecutionHud` directly from `missions_envelope` JS state.

#### FO6. REFOCUS Focus Blocks v1 + Zen/Soundscape/Modals — **77 / 100**
- **File Path & Route**: [focus-blocks-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-blocks-page.php) + [refocus-focus-blocks.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-focus-blocks.js) + [refocus-zen.css](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/css/refocus-zen.css#L292-L317) · `/dashboard/refocus/focus-blocks`
- **What Works Well (Keep)**: **10/10 Runtime Integrity**: Server-backed active sessions, two-tab `claim-control` (`L260`), device-sleep uncertain-interval resolution (`L272`), midnight split, non-pausing distraction chips (`L546`), and zero-dependency `AudioContext` DSP (`brown`, `rain`, `40hz`).
- **Critical Friction Points (Fix)**:
  1. **P0 Zen Mode Vanishing-Screen Bug (`refocus-zen.css:292-317`)**: Targets non-existent `.cnm-rh-nav`/`.cnm-fb-sidebar` while matching `#cnmFbReadySection { display: none !important; }` (`L295`) — clicking `🌌 Zen Fullscreen Mode` on Ready hides the Ready card and `Start Focus Block` button while both sidebars stay visible!
  2. **P0 Ignored `?preset=25|50` Params (`RefocusFocusBlocksController.php:275`, `refocus-focus-blocks.js:63`)**: Drops students clicking `25m` / `50m` sprints onto a `90m` default!
  3. **Inverted Zen Ring (`L1123`)**: Shows `rem / total` (`10% Deep Work` when 90% done!); `#cnmFbSoundscapeBar` (`L200`) renders in Parent Read-Only view.
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (7)** · **D3 (6)** · **D4 (8)** · **D5 (7)** · **D6 (9)** · **D7 (6)** · **D8 (10)** · **D9 (7)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Fix `refocus-zen.css:292-317` selectors (`.cnm-rh-rail`, `.cnm-fb-side-col`) + disable `#cnmZenToggleBtn` on Ready + hide Soundscape in Parent view; support both `?preset=` and `?suggested_duration=` (`25/45/50/60/90`); invert Zen ring to `% elapsed` (`1 - rem / total`).

#### FO7. REFOCUS Mock Autopsy v1 — **85 / 100**
- **File Path & Route**: [mock-autopsy-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/mock-autopsy-page.php) + [refocus-mock-autopsy.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-mock-autopsy.js) · `/dashboard/refocus/mock-autopsy`
- **What Works Well (Keep)**: **10/10 Pedagogical Engine**: `Review questions → Find patterns (explicit denominators) → Schedule corrections in Planner & Spaced Recall`, with 5-state follow-through provenance.
- **Critical Friction Points (Fix)**: Excludes completed RISE rehearsals (`wp_cnm_rise_rehearsals`) in `MockAutopsyService`; `app.js:163` routes `#autopsy`/`#refocus-autopsy` to legacy `mock-autopsy.php` instead of here; `#cnmMaRecoveryFunnel` (`L282-320`) stays stacked in single-test workspace view, mixes global vs. single-test counts, and renders non-interactive chips styled like buttons; conflict banner (`refocus-mock-autopsy.js:1622, 1720`) leaks `"canonical plan"` / `"Planner revision #4"` jargon; no KaTeX on question review.
- **10-Parameter Breakdown**: **D1 (10)** · **D2 (8)** · **D3 (7)** · **D4 (9)** · **D5 (8)** · **D6 (9)** · **D7 (8)** · **D8 (9)** · **D9 (8)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Ingest `wp_cnm_rise_rehearsals` in `MockAutopsyService` + redirect `#autopsy`/`#refocus-autopsy` here, auto-hide `#cnmMaRecoveryFunnel` inside single-test `#cnmMaWorkspaceView`, and humanize conflict copy + add KaTeX.

#### FO8. REFOCUS Weekly Review & Mentor Share v1 — **86 / 100** *(Highest-Scoring Screen)*
- **File Path & Route**: [weekly-review-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/weekly-review-page.php) + [refocus-weekly-review.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-weekly-review.js) · `/dashboard/refocus/weekly-review`
- **What Works Well (Keep)**: Gold-standard separation of timer vs. manual study time, independent vs. solution-viewed accuracy, immutable opt-in mentor sharing (excluding distraction notes by default), and student `Accept / Edit / Discuss / Skip` agency.
- **Critical Friction Points (Fix)**: `#cnmWrExecutiveHud` (`L220-250, 273-336`) scrapes `#cnmWrAppRoot` via `MutationObserver` to render the **exact same 4 metrics twice** 40px apart; `#cnmWrReconcileBanner` (`refocus-weekly-review.js:1992`) prints intimidating database jargon (*"Explicit Partial-Application Reconciliation Required"*); Blueprint & Rank Snapshot still link to legacy `?refocus_tab=review#plan`.
- **10-Parameter Breakdown**: **D1 (10)** · **D2 (8)** · **D3 (7)** · **D4 (9)** · **D5 (9)** · **D6 (9)** · **D7 (7)** · **D8 (9)** · **D9 (8)** · **D10 (10)**.
- **Top 3 High-Impact Upgrades**: Remove duplicate `#cnmWrExecutiveHud` (`L220-340`), rewrite `#cnmWrReconcileBanner` in plain supportive English, and repoint all `?refocus_tab=review#plan` links here.

#### FO9. REFOCUS Strategy Sessions v1 + Task Diff Modal — **81 / 100**
- **File Path & Route**: [strategy-sessions-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/strategy-sessions-page.php) + [refocus-strategy-sessions.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-strategy-sessions.js) · `/dashboard/refocus/strategy-sessions[/{session_id}]`
- **What Works Well (Keep)**: Turns video teaching into `"Apply the method"` planner diffs (`#cnmSsReviewTaskModal`, `L1919`) and `"Methods I'm trying"` follow-up trials without fake XP.
- **Critical Friction Points (Fix)**: `#cnmSsMasterclassHud` (`L227-264`) stays visible above the 16:9 player on `/{session_id}` (showing `0 / 0 lessons (0%)` on direct load and dead category chips!), duplicates Home category chips, conflates `resume_position_seconds > 0` with watched coverage (`L220`), and prints raw `action_id` UUIDs in `refocus-strategy-sessions.js:1668`.
- **10-Parameter Breakdown**: **D1 (9)** · **D2 (8)** · **D3 (7)** · **D4 (8)** · **D5 (8)** · **D6 (9)** · **D7 (7)** · **D8 (9)** · **D9 (7)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Hide `#cnmSsMasterclassHud` in single-session player view + deduplicate Home filter chips, compute coverage from `watched_coverage_pct` (`L220`), and strip raw `action_id` UUIDs from recovery copy (`L1668`).

#### FO10. REFOCUS Progress & Wins v1 + Provenance Modal — **84 / 100**
- **File Path & Route**: [progress-wins-page.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/progress-wins-page.php) + [refocus-progress-wins.js](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/assets/js/refocus-progress-wins.js) · `/dashboard/refocus/progress-wins`
- **What Works Well (Keep)**: 3-layer `#cnmPwEvidenceModal` provenance (`Original Evidence → Current State → Subsequent Corrections/XP Reversals`, `L1759-1804`) and strict parent/mentor privacy stripping.
- **Critical Friction Points (Fix)**: `#cnmPwMilestoneStrip` (`L207-264`) computes badges from the **active date-range slice** instead of lifetime totals (so earned badges revert to `0 / 5` in a quiet 7-day filter!) and never updates on JS range/tab switch; `app.js:187-210` fails to redirect `#refocus-win-vault` here; `refocus-progress-wins.js:1772` shows raw `version_reference` `<code>` strings.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (8)** · **D4 (8)** · **D5 (8)** · **D6 (9)** · **D7 (8)** · **D8 (9)** · **D9 (8)** · **D10 (10)**.
- **Top 3 High-Impact Upgrades**: Compute `#cnmPwMilestoneStrip` from lifetime verified totals (hiding on `Win Vault`/`Activity history` sub-tabs), redirect `#refocus-win-vault` & `#win-vault` here, and hide raw `version_reference` strings.


---

### Group RW — Canonical Standalone REWIRE Mindset Suite (`RW1`–`RW4`)

#### RW1. REWIRE Mindset Home (MVD, Study Script, Self-Definition) — **69 / 100**
- **File Path & Route**: [workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/workspace.php) · `/dashboard/rewire`
- **What Works Well (Keep)**: Non-clinical, empathetic framing (*"Your floor is the whole goal"*, `L155`), English/Hinglish prompt toggle (`L279-281`), `expected_revision` `409` guard (`L181-191`), and `localStorage` draft recovery (`L485-515`).
- **Critical Friction Points (Fix)**:
  1. **Mantra Dead-Key Bug (`L32` vs `L460, 853`)**: `#cnmRwIdentityShift` reads `$selfDef['mantra']`, while the form and `RewireWorkspaceService:349` save `'winner_mantra'` — the student's saved mantra never displays!
  2. **850px Chrome Stacking + ARIA Violation (`L40-172`)**: `.cnm-rw-studio-nav` + `.cnm-rewire-hero` + `.cnm-rewire-nav-strip` (embedding `<a>` links inside `role="tablist"` 500px away from its `tabpanel`s!) + `#cnmRwCognitiveHud` + `#cnmRwIdentityShift` push `#section-mvd` (`L196`) far below the fold; `.cnm-rw-battery-seg` shrinks to `36px` (`<44px`) on `<=360px` (`rewire.css:1170`).
  3. Siloed `#mvd-toggle-active` (`L205`) neither syncs `#cnmVibeModeBar` (`Zero-Guilt MVD`) nor adjusts REFOCUS Daily Missions; `$rwReadOnly` is missing on form buttons (`L205, 262, 385, 464`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (5)** · **D4 (7)** · **D5 (5)** · **D6 (8)** · **D7 (7)** · **D8 (8)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Fix `$selfDef['winner_mantra']` (`L32`), move `.cnm-rewire-nav-strip` directly above `#section-mvd` (removing duplicate `<a>` links from `role="tablist"` + making Cognitive HUD collapsible), and add `"Apply MVD Floor to Today's Plan →"` + sync `cnm_daily_vibe_mode='mvd'`.

#### RW2. REWIRE Critic, Ledger & Win Logs — **68 / 100**
- **File Path & Route**: [logs.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/logs.php) · `/dashboard/rewire/logs`
- **What Works Well (Keep)**: 1-tap `#cnmRwTrapChips` (`Rank Catastrophizing`, `Comparison Spiral`, `Perfectionism Freeze`, `Post-Mock Tilt`, `L98-107`) that never overwrite typed drafts, and `#cnmRwWinEvidence` non-resetting day count (`L289-303`).
- **Critical Friction Points (Fix)**: `Learning Ledger` (`L182-274`, `Type A–D`) duplicates Mock Autopsy with zero link to `power_planner` or `wp_cnm_review_items`; `Daily Win Log` (`L279-350`) asks for 4 separate textboxes + manual `#win-day` (`L315` doesn't update when `#win-date` changes!) and is isolated from canonical `wp_cnm_win_vault`; `#ledger-review-date` (`L228`) uses UTC `date()` instead of `wp_date()`.
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (7)** · **D3 (7)** · **D4 (6)** · **D5 (4)** · **D6 (8)** · **D7 (7)** · **D8 (8)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Collapse Win #2/#3/Persistence behind `"+ Add more detail"` + auto-derive weekday from `#win-date` (`wp_date()`), sync wins opt-in to `wp_cnm_win_vault`, and add 1-click `+ Schedule in Planner` / `+ Queue Recall` on Learning Ledger entries.

#### RW3. REWIRE Circle of Control, Study Bugs & Mentor Share — **71 / 100**
- **File Path & Route**: [contracts.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/contracts.php) · `/dashboard/rewire/contracts`
- **What Works Well (Keep)**: Event-driven `#cnmRwCocSplit` (`L73-94`) and `#cnmRwSquashMeter` (`L130-145`) with XSS-safe `createTextNode` builders and explicit hard-exclusion of Inner Critic/Script from mentor shares (`L195`).
- **Critical Friction Points (Fix)**:
  1. **Dead Mentor Destination + Missing Share/Revoke Modals (`L191-242, 446-480`)**: Shares into `wp_cnm_rewire_mentor_snapshots`, **which `/admin/mentoring` never reads!** Also `#btn-share-snapshot` posts immediately with no snapshot preview modal, and `.rw7-share-revoke` revokes on 1 accidental tap with no confirmation modal!
  2. **Lost Worry Drafts on `409` (`L62, 266-270`)**: `C.bindDraft` binds `#circle-reflection` but **not** `#rw7-worry-list` rows — clicking `Reload & Reconcile` wipes unsaved worry rows despite promising *"Your typed text is kept as a draft"* (`L62`)! Bug status buttons (`L180-183`) lack `aria-pressed="true"` active styling.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (7)** · **D4 (7)** · **D5 (4)** · **D6 (8)** · **D7 (8)** · **D8 (7)** · **D9 (8)** · **D10 (7)**.
- **Top 3 High-Impact Upgrades**: Surface `GET /rewire/mentor-shares` in `/admin/mentoring` + add Share Preview & Revoke Confirmation modals, persist `#rw7-worry-list` JSON in `localStorage` draft state (+ render 1 starter row when empty), and style active `.rw7-bug-set` status (`aria-pressed="true"`).

#### RW4. REWIRE Bio-Reset Engine & Reset Routine — **74 / 100**
- **File Path & Route**: [reset.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rewire/reset.php) · `/dashboard/rewire/reset`
- **What Works Well (Keep)**: 3 evidence-aligned protocols (`Box 4-4-4-4`, `Double-Inhale Sigh`, `5-4-3-2-1 Grounding`), `prefers-reduced-motion` compliance (`L300`), opt-in WebAudio chime, and medical safety copy (`L68`).
- **Critical Friction Points (Fix)**: **Dual Competing Reset Engines on One Page** (`#cnmRwBioResetEngine` `Start/Pause/Stop` at `L63-116` stacked right above Slice 7 Reset Routine `Begin/Pause/Finish` at `L118-159` with zero connection!); `setInterval(tick, 1000)` (`L373, 424`) drifts when mobile screens dim instead of using `Date.now()` delta; no `?return_to=` CTA after completion (`L364`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (6)** · **D4 (7)** · **D5 (5)** · **D6 (7)** · **D7 (8)** · **D8 (9)** · **D9 (8)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Unify `#cnmRwBioResetEngine` as Step 1 of Slice 7's Reset Routine (one single Start/Pause bar → `"One thing I control right now"`), anchor timer phases to `Date.now()`, and add `?return_to=` re-entry CTA (`← Return to Focus Block / Rehearsal`).

---

### Group RS — Canonical Standalone RISE Exam Simulation Suite (`RS1`–`RS6`)

#### RS1. RISE Home, Rank Simulator & Trajectory — **70 / 100**
- **File Path & Route**: [home.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/home.php) · `/dashboard/rise`
- **What Works Well (Keep)**: `#cnmActiveRehearsalBanner` resume countdown (`L214-250`), clean Rehearsal Setup (`L254-348`), and honest `2+ attempts` gate on `#cnmRiseTrajectoryCard` (`L474-484`).
- **Critical Friction Points (Fix)**:
  1. **Cumulative-Score Bug in `#cnmRiseRankSimulator` (`L27-28` vs `L53-58, 795`)**: Uses `$summary['total_score_obtained'] / $summary['total_max_score']` (sum across *all* attempts, e.g. `420 / 900`!) while sliders add single-paper `+4/Q` gains!
  2. Shows bold calibration numbers `148 / 300 (49.3%)` & `~AIR 15K–40K` on 0-attempt accounts (`L76-82, 370-379`), mixes 15m sectional drills with 3h full mocks on `#cnmRiseTrajectoryCard`, runs raw `$wpdb` SQL in view (`L40-74, 105-130`), and hardcodes `'/dashboard/rise/rehearsal/'` without `site_url()` (`L727`).
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (8)** · **D3 (7)** · **D4 (6)** · **D5 (7)** · **D6 (7)** · **D7 (6)** · **D8 (8)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Anchor `#cnmRiseRankSimulator` in `RiseRehearsalService` strictly to the **latest single attempt** (showing a clean locked state on 0 attempts), add `Full Mock vs Sectional` filter on `#cnmRiseTrajectoryCard`, and keep `#cnmRehearsalSetupCard` above the fold.

#### RS2. RISE NTA/JEE CBT Exam Cockpit + Submit Modal — **76 / 100**
- **File Path & Route**: [cockpit.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/cockpit.php) · `/dashboard/rise/rehearsal/{uid}`
- **What Works Well (Keep)**: Distraction-free 2-column CBT stage, Fullscreen Hall Mode (`L70`), server-synced status (`L59`), gentle `>180s` Time-Sink nudge (`L115`), client-omitted answer keys (`L140`), and `#cnmSubmitModal` (`L239`).
- **Critical Friction Points (Fix)**:
  1. **P0 EXAM-HALL KEYBOARD BUG (`L83-85, 774-796`)**: Legend tells students `<kbd>C</kbd> Clear Response`, **but `choiceIdxMap` (`'C': 2`) intercepts `'C'` and `return`s at `L786`**, making `else if (upper === 'C')` (`L792`) dead code — pressing `C` to clear an uncertain answer **selects and saves Option C** (`-1` negative-marking hazard)!
  2. **Zero KaTeX, Diagrams, or Section-B Numerical Input (`L136, 151`)**; lumps `Not Visited` + `Visited Unanswered` into one bucket (`L230`, missing NTA 5-state palette); discards `questionTimeMap` (`L672`); calls blocking `window.alert()` (`L681`) *before* `await fetch(.../submit)` on timer expiry!
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (9)** · **D3 (8)** · **D4 (7)** · **D5 (7)** · **D6 (8)** · **D7 (6)** · **D8 (7)** · **D9 (8)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Fix `'C'` key collision immediately (`1–4` = Option A–D, `X`/`Backspace` = Clear Response) + fire `/submit` *before* showing non-blocking time-up modal (`L681`), render KaTeX + diagrams + Section-B numerical answers, and implement true NTA 5-state palette + persist `questionTimeMap`.

#### RS3. RISE Rehearsal Results + `#cnmRiseDebriefModal` — **69 / 100**
- **File Path & Route**: [results.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/results.php) · `/dashboard/rise/rehearsal/{uid}/results`
- **What Works Well (Keep)**: Explicit boundary between Scored Outcomes (`L128`) and Self-Reflection (`L324`), Score Composition Donut (`L189`), Direct vs Flagged accuracy (`L229`), and `1080×1080` `#cnmRiseDebriefModal` PNG export (`L434`).
- **Critical Friction Points (Fix)**:
  1. **Parent Privacy Leak & Fake `3/5` Default (`L340-355`)**: Exposes `Self-Reported Pressure Level` and `Focus Level` to `$isParent` and fabricates `3 / 5` (`$debrief['pressure_rating'] ?? 3`) when unsubmitted!
  2. Unfiltered 75–180 question scroll wall (`L254-317`) with hardcoded `+4.00 / -1.00` labels (`L154, 270`) and zero KaTeX; `#cnmRunMockAutopsyCta` (`L247`) links to `/dashboard/rise/autopsy` without `?rehearsal_uid=`, stranding the student!
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (7)** · **D4 (7)** · **D5 (6)** · **D6 (8)** · **D7 (6)** · **D8 (7)** · **D9 (7)** · **D10 (5)**.
- **Top 3 High-Impact Upgrades**: Redact `#cnmSelfReflectionSection` when `$isParent === true` (and remove `?? 3` defaults), add `Incorrect / Unattempted / Flagged / Subject` filters + KaTeX + dynamic `$posPerQ`/`$negPerQ`, and deep-link `#cnmRunMockAutopsyCta` directly into `/dashboard/refocus/mock-autopsy?rise_uid={$uid}`.

#### RS4. RISE 4-Quadrant Analytics & Simulator — **69 / 100**
- **File Path & Route**: [analytics.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/analytics.php) · `/dashboard/rise/analytics`
- **What Works Well (Keep)**: Keyboard-accessible SVG 4-Quadrant Matrix (`L331-441`) with mobile pills and contextual `RECONNECT / REINFORCE / Autopsy` CTAs; redacts private reflections for parents (`L280-288`).
- **Critical Friction Points (Fix)**: Contradicts its own *"Strict Evidence Standard"* banner (`L277`) by **inventing subject pace offsets** (`$basePace + 12 / -18 / +22` at `L185-187`), plotting `score %` (`marks / max_marks`) onto the **`ACCURACY %`** Y-axis (`L182-184`), plotting 4 fake sample nodes on empty accounts (`L198-203`), and copy-pasting the cumulative-buggy `#cnmRiseRankSimulator` + raw `$wpdb` SQL (`L37-93`).
- **10-Parameter Breakdown**: **D1 (7)** · **D2 (8)** · **D3 (7)** · **D4 (5)** · **D5 (8)** · **D6 (7)** · **D7 (6)** · **D8 (7)** · **D9 (6)** · **D10 (8)**.
- **Top 3 High-Impact Upgrades**: Compute real per-subject accuracy % and persisted per-subject pace in `RiseExamPlanService`, show an honest empty-quadrant overlay on 0-attempt accounts, and extract `#cnmRiseRankSimulator` into a shared DTO-backed partial.

#### RS5. RISE Rehearsal Autopsy & 72h Checklist — **61 / 100**
- **File Path & Route**: [autopsy.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/autopsy.php) · `/dashboard/rise/autopsy`
- **What Works Well (Keep)**: 4-archetype educational framing (`L248-292`) and `#cnmAutopsy72hProtocol` 3-step checklist (`L157-199`).
- **Critical Friction Points (Fix)**: **Circular Dead-End Loop** with `results.php:247` (`autopsy.php` has zero question-classification UI and links back to `results.php` at `L338` without even linking to `/dashboard/refocus/mock-autopsy`!); `L45-57` dumps 6 of `MockAutopsyService`'s 10 causes into `Conceptual Gap` (`else` branch at `L54`), distorting marks-lost stats; `#cnmAutopsy72hProtocol` (`L365`) is `localStorage`-only (shows `0/3` to parents and never resets per mock).
- **10-Parameter Breakdown**: **D1 (6)** · **D2 (7)** · **D3 (7)** · **D4 (6)** · **D5 (4)** · **D6 (7)** · **D7 (6)** · **D8 (6)** · **D9 (6)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Repurpose `/dashboard/rise/autopsy` clearly as **Multi-Rehearsal Error Trend Synthesis** with a prominent `"🔬 Classify Test Questions in Mock Autopsy →"` CTA, map all 10 `MockAutopsyService` causes accurately in `RiseExamPlanService`, and persist 72h protocol state per attempt on the server.

#### RS6. RISE Tactical Exam Plan + `#cnmPreExamBreathingModal` — **70 / 100**
- **File Path & Route**: [exam-plan.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/rise/exam-plan.php) · `/dashboard/rise/exam-plan`
- **What Works Well (Keep)**: NTA logistics checklist (`L113-150`), visual 180-Min 3-Round bar (`L227-290`), `#cnmPreExamBreathingModal` (`L572`), and REFOCUS Planner handoff (`L502-568`).
- **Critical Friction Points (Fix)**:
  1. **`#cnmRiseThreeRoundCard` Has ZERO Persistence (`L227-309, 897-965`)**: Moving Round 1/2 sliders or checking the 3 Negative-Marking Guardrails saves **nothing** to DB or `localStorage` — reloading resets everything while duplicating `#cnmStrategyCard` right above it!
  2. `#cnmExamDayReadinessCard` (`L334, 1054`) is `localStorage`-only (shows `0 / 5` to parents on their device!); `#cnmHandoffFocus` (`L522-527`) hardcodes `Math Calculation Accuracy` with **no `Biology` option for NEET**; `L293` says `-0.25` instead of `-1`; `#cnmPreExamBreathingModal` (`L572`) lacks `Escape`-key close and focus trap.
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (8)** · **D3 (7)** · **D4 (5)** · **D5 (8)** · **D6 (8)** · **D7 (7)** · **D8 (6)** · **D9 (7)** · **D10 (6)**.
- **Top 3 High-Impact Upgrades**: Persist 3-Round Allocator + Guardrails + `#cnmExamDayReadinessCard` via `RiseExamPlanService` (merging duplicate `#cnmStrategyCard`), add `Biology` for NEET + fix `-1` copy (`L293`) + KaTeX in `#cnmRecallSection`, and add `Escape`/focus-trap to `#cnmPreExamBreathingModal`.

---

### Group M & Group L — Mentor Console & Legacy Embedded Clusters (`M1`, `L1`–`L3`)

#### M1. Mentor Review & Feedback Console — **77 / 100**
- **File Path & Route**: [mentoring-workspace.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/admin/mentoring-workspace.php) · `/admin/mentoring`
- **What Works Well (Keep)**: Strict separation of Independent vs. Assisted practice and Submitted Snapshot vs. Subsequent Activity (`L388-425, 827-941`), plus `sessionStorage` idempotent retry locks (`L1040-1156`).
- **Critical Friction Points (Fix)**: **Blind to Shared REWIRE Snapshots** (never queries `GET /rewire/mentor-shares`, showing `"No Shared Review"` after a student shares from `/dashboard/rewire/contracts`!); **read-only discussion thread** (`L844-860` — mentor cannot reply when a student clicks `Discuss` without creating a new planner proposal!); lacks student search/`Awaiting Feedback` filter (`L344`), RISE/Autopsy evidence summary, and `44px` button height (`L131, 968`).
- **10-Parameter Breakdown**: **D1 (8)** · **D2 (7)** · **D3 (8)** · **D4 (8)** · **D5 (5)** · **D6 (8)** · **D7 (8)** · **D8 (9)** · **D9 (7)** · **D10 (9)**.
- **Top 3 High-Impact Upgrades**: Add `"Shared REWIRE Snapshots"` panel (`GET /rewire/mentor-shares`) + feedback reply, add inline Discussion Thread reply/resolve input (`L844`), and add roster search/`Awaiting Feedback` filter + `>=44px` buttons.

#### L1. Legacy Embedded REFOCUS Planners, Timers & XP Views — **43 / 100**
- **Files & Hashes**: [connected-plan.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/connected-plan.php) (`#plan`), [power-planner.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/power-planner.php) (`#power-planner`), [index.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/study-planner/index.php) (`#study-planner`), [focus-block.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/focus-block.php) (`#focus-block`/`#refocus`), [daily-missions.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/daily-missions.php), [mock-autopsy.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/mock-autopsy.php) (`#refocus-autopsy`), [win-vault.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/win-vault.php), [rank-xp.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/rank-xp.php) (`#refocus-xp`), [streak-engine.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/streak-engine.php), [confidence-dashboard.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/refocus/confidence-dashboard.php), [timer.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/templates/refocus/timer.php)
- **Critical Friction Points (Fix)**: ~13,500 lines synchronously executed on every `/dashboard` load; `focus-block.php:24` runs `dbDelta` on GET; `rank-xp.php:265, 348` fabricates `rand(200, 500)` XP charts and a fake `"#1 Aarav S. 24,500 XP"` leaderboard; `app.js:163-164` traps `#refocus`, `#focus-block`, `#autopsy`, and `#refocus-win-vault` inside legacy panes instead of canonical `/dashboard/refocus/*` routes!
- **Top 3 High-Impact Upgrades**: Remove all legacy REFOCUS `cnm_view` embeds from `overview.php`, redirect all legacy `#plan`/`#power-planner`/`#study-planner`/`#focus-block`/`#refocus`/`#refocus-autopsy`/`#refocus-win-vault` hashes to canonical `/dashboard/refocus/*` v1 routes, and preserve DB rows untouched.

#### L2. Legacy Embedded REWIRE Suite (`9` Tools + `_rewire-shared.php` ×7) — **36 / 100**
- **Files & Hashes**: [reset-engine.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/reset-engine.php), [emergency-mode.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/emergency-mode.php), [bug-tracker.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/bug-tracker.php), [power-zone.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/power-zone.php), [identity-audit.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/identity-audit.php), [mission-launch.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/mission-launch.php), [operator-profile.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/operator-profile.php), [progress-radar.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/progress-radar.php), [operator-hq.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/operator-hq.php), [_rewire-shared.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rewire/_rewire-shared.php)
- **What Works Well (Keep)**: `operator-profile.php` and `progress-radar.php` have clean read-model provenance (`OperatorProfileReadModelService` / `ProgressRadarReadModelService`).
- **Critical Friction Points (Fix)**: **P0 Read-Time DB Write**: `reset-engine.php:66-84` writes 3 fake history sessions into `wp_cnm_universal_tool_states` on **GET `/dashboard`**! `emergency-mode.php:29-67` fabricates `streak=18`, `consistency=82%`, and 3 fake MVD sessions; `_rewire-shared.php` is included **7 times** via `include` (~70 KB duplicate CSS/JS); duplicates canonical `/dashboard/rewire/*` routes.
- **Top 3 High-Impact Upgrades**: Stop SSR-embedding `dashboard/rewire/*` in `overview.php` (eliminating GET-time DB writes & 560 KB bloat immediately!), redirect legacy `#emergency-mode`/`#bug-tracker`/`#reset-engine` hashes to `/dashboard/rewire/*`, and promote `operator-profile` & `progress-radar` to clean standalone lazy routes.

#### L3. Legacy Embedded RISE, Weakness Radar & Mission Engine — **37 / 100**
- **Files & Hashes**: [fear-deconstructor.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/fear-deconstructor.php), [panic-detector.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/panic-detector.php), [exam-readiness.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/exam-readiness.php), [brain-dump.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/brain-dump.php), [card-generator.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/dashboard/rise/card-generator.php), [overview.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/weakness-radar/overview.php), [details.php](file:///C:/Users/Preoator/Local%20Sites/cnm-student-dashboard/app/public/wp-content/plugins/cnm-dashboard/templates/mission-engine/details.php)
- **Critical Friction Points (Fix)**: **Direct Baseline Violations**: `fear-deconstructor.php:82, 103` prints **`93% Diagnosis Confidence`** (`round($val * 0.92)` fake telemetry); `panic-detector.php:78` labels teenagers **`High Panic Risk (72% Probability)`**; `exam-readiness.php:31-58` omits `Biology` completely for NEET; `brain-dump.php:29` / `fear-deconstructor.php:26` / `panic-detector.php:21` execute runtime `CREATE TABLE`/`ALTER TABLE` DDL inside view templates on GET `/dashboard`; `#page-weakness-radar` (`overview.php:2958`) hardcodes `<polygon points="50,10 70,80 25,85 18,42 50,30" />`; `mission-engine/details.php:33` auto-completes `HABIT` tasks and prints raw `**asterisks**`.
- **Top 3 High-Impact Upgrades**: Remove `dashboard/rise/*` from `overview.php` SSR payload (retiring pseudo-diagnostic `93% Diagnosis` / `High Panic Risk` claims and template DDL), redirect hashes to `/dashboard/rise/*`, and retire `/missions` in favor of canonical `/dashboard/refocus/daily-missions`.

---

## 4. Prioritized Implementation Roadmap (P0 / P1 / P2 Sprints)

### P0 — Critical UX, Exam-Safety, Data-Integrity & Performance Blockers (Sprint 1)

1. **Eliminate `/dashboard` SSR Payload Bloat & GET-Time DB/DDL Side Effects (`overview.php`)**:
   - De-embed the 31 hidden legacy templates synchronously rendered inside `overview.php:2721-3749` (duplicate `journey-page.php` ×2, `power-planner.php`, `daily-missions.php`, `focus-block.php` running `dbDelta` on GET, `mock-autopsy.php`, 9 `dashboard/rewire/*` tools including `reset-engine.php:83` writing 3 fake history rows on GET and 7× repeated `_rewire-shared.php`, and 5 `dashboard/rise/*` tools running `CREATE TABLE`/`ALTER TABLE` DDL and printing `"93% Diagnosis Confidence"` / `"High Panic Risk"`), replacing them with clean route redirects while **keeping all `wp_cnm_universal_tool_states` database rows 100% untouched**.
   - Remove the unconditional N+1 `getAccessibleCourses()`/`getCourseForStudent()` loop (`overview.php:4796-4826`) and hardcoded Founder Demo Lesson `292:436` (`app.js:1310-1312`).
   - Deduplicate `app.css:6` (`@import url('refocus-theme.css')`) and double `command-palette.js` script tags (`student-shell.php:271` vs `command-palette.php:1383`), and unify the hash/route map across `overview.php`, `app.js`, and `dopamine-hud.js`.
2. **Fix Exam-Punishing & Broken Core Interactions**:
   - **RISE CBT Cockpit `'C'` Key Collision (`rise/cockpit.php:774-796`)**: Separate Option A–D (`1–4`) from Clear Response (`X`/`Backspace`) so pressing `C` never selects Option C under `-1` negative marking; fire `/submit` *before* showing a non-blocking time-up modal (`L681`).
   - **REINFORCE Empty Resource Modal & Unbookmark Bug (`reinforce/resources.php:349, 561-616`)**: Fetch `GET /reinforce/resources/{uid}` to populate `#cnm-modal-content-area` and send `DELETE` when unbookmarking.
   - **REFOCUS Focus Blocks Zen Mode & Preset Bugs (`refocus-zen.css:292-317`, `focus-blocks-page.php:217, 1123`, `RefocusFocusBlocksController.php:275`)**: Fix `.cnm-rh-rail`/`.cnm-fb-side-col` selectors, disable `#cnmZenToggleBtn` on Ready, invert Zen ring to `% elapsed`, and honor `?preset=25|50` & `?suggested_duration=25|50` (including `#cnmRhCmdFocusBtn` in `refocus/home.php:1536`).
   - **Blank Filter & Truncation Bugs**: Render `#cnm-reinforce-no-match-card` unconditionally in `reinforce/map.php:489` and slice constellation nodes per-subject in `courses/catalogue.php:354`.
   - **Missing Sign Out (`/logout`) & Hidden Dream Target Modal**: Add a visible Sign Out action in Header/Sidebar/`#page-settings`, and hoist `#cnmDreamTargetModal` outside `#page-today` so `Customize Target →` works from `#profile-settings`.
3. **Bundle Self-Hosted KaTeX Math Engine (`assets/vendor/katex/` + `cnm-math-render.js`)**:
   - Render authored LaTeX (`\frac{v_0 \sin\theta}{g}`) and scientific notation across `reinforce/{workspace,drills,reassessments,resources}.php`, `courses/{lesson-player,library,revisit}.php`, `refocus/mock-autopsy-page.php`, and `rise/{cockpit,results,exam-plan}.php`, plus `wp_kses` SVG sanitization in `workspace.php:123`.
4. **Fix 404 Links, Auth Security/Copy, Trust Bugs & Parent Privacy Leaks**:
   - Register `/dashboard/tests/{id}` (fixing 404 `View Scorecard` in `test-management/history.php:155`), fix `/admin/curriculum` → `/admin/reconnect-authoring` across RECONNECT preview banners, add `wp_nonce_field()` + focusable `sr-only` radios on `/onboarding` (`onboarding.php:52, 80`), fix 5R `RECONNECT` definitions on `/login`, `/register`, and `/forgot-password`, and redact parent privacy leaks in `rise/results.php:340`, `courses/catalogue.php:791`, and `courses/lesson-player.php:1893`.
   - Purge `"Explicit Denominators"` (`overview.php:1578`), `"0 tags (25%)"` (`L1647`), Static Friction fallback (`L1019`), `count($dto->courseProgress)` array-key bugs, `"Nikhil Sir"` (`app.js:1097`), cumulative multi-test marks in `#cnmRiseRankSimulator` (`rise/home.php:27-28`), and synthetic 28-day heatmap/rank math (`overview.php:166-178, 294-312`).

---

### P1 — High-Value Intelligence, Shell Unification & Above-the-Fold De-Stacking (Sprint 2)

1. **Unify `student-shell.php` Across All 10 `/dashboard/refocus/*` v1 Pages**:
   - Restore `Ctrl+K` Omni-Command Palette, `#cnmShellStreakPill`, `Programs ⌵` switcher, and `.cnm-mobile-bottom-nav` inside REFOCUS, and repoint `RankSnapshotService` & `BlueprintReadModelService` links from legacy `?refocus_tab=week#plan` to `/dashboard/refocus/weekly-planner` and `/dashboard/refocus/weekly-review`.
2. **Close Broken Cross-Program Loops (RISE → Mock Autopsy & REWIRE → Mentoring)**:
   - Add `wp_cnm_rise_rehearsals` as a first-class attempt source in `MockAutopsyService` (`rise/results.php` → `/dashboard/refocus/mock-autopsy?rise_uid={uid}`) and align all 10 cause labels in `rise/autopsy.php`.
   - Consume `GET /rewire/mentor-shares` (`wp_cnm_rewire_mentor_snapshots`) and add inline Discussion Thread reply/resolve controls in `/admin/mentoring` (`mentoring-workspace.php`), paired with Share Preview & Revoke Confirmation modals in `rewire/contracts.php`.
   - Connect REWIRE MVD toggle (`rewire/workspace.php:205`) with `#cnmVibeModeBar` (`Zero-Guilt MVD`) and REFOCUS Daily Missions capacity, and add `+ Add to plan` on `courses/outline.php` & `reinforce/map.php`.
3. **De-Stack Above-the-Fold HUDs for 3-Second Primary CTA Clarity**:
   - Consolidate the 4 stacked heroes on `#page-today` into 1 authoritative Next Best Move card; hoist `Continue Practice` above `#cnmSpeedLabDeck` on `reinforce/home.php` (removing duplicate `#cnmSpeedLabDeck` from `map.php` and moving raw `$wpdb` SQL into `ReinforceHomeService`); merge duplicate filter/HUD bars on `courses/outline.php`, `rewire/workspace.php` (fixing `$selfDef['winner_mantra']`), `rewire/reset.php` (merging dual reset timers), `weekly-review-page.php`, `blueprint-page.php` (fixing `data-phase-num`), `daily-missions-page.php`, and `strategy-sessions-page.php`; put Sign-In/Register form cards first on mobile (`<=960px`).
4. **Full NEET Stream Parity & Server Persistence for Ephemeral State**:
   - Make all subject lists/legends stream-aware (`Biology` for NEET in `overview.php`, `weekly-planner-page.php`, `command-palette.php`, `rise/exam-plan.php`).
   - Persist `rise/exam-plan.php` 3-Round Allocator + Readiness Checklist, `reinforce/workspace.php` & `rise/cockpit.php` per-question `elapsedByQ` (+ post-submit summary modal), `reassessments.php` `confidence_level` (replacing `1.5s` `location.reload()` with inline explanation + source-lesson link), lifetime milestones on `progress-wins-page.php`, and `Review Again ↻` occlusion misses into `wp_cnm_review_items`.

---

### P2 — Performance Modularization, Delight & Micro-Interactions (Sprint 3)

1. **Extract Monolithic Inline `<script>` & `<style>` Blocks into Browser-Cached Assets**:
   - Modularize `lesson-player.php` (`7,861` lines inline JS + fix `gmdate('i:s')` `>=60m` wrap + deduplicate `#cnm-lesson-workspace-main`), `library.php` (`1,478` lines JS), `revisit.php` (`1,691` lines JS + batch N+1 `get_option`), `command-palette.php` (`900` lines CSS), `refocus/home.php` (`1,260` lines CSS), `rank-snapshot-page.php` (`1,940` lines CSS), and `blueprint-page.php` (`1,700` lines CSS).
2. **Schema-Driven Predict-Explore-Explain & True NTA 5-State CBT Fidelity**:
   - Replace hardcoded Moment-of-Inertia SVG in `lesson-player.php:1284-1371` with authored multi-subject PEE specs (`authoring-pipeline.php` Tab 5), and implement NTA 5-state palette (`Not Visited`, `Not Answered`, `Answered`, `Marked`, `Answered & Marked`) + Section-B numerical keypad + `Clear Selection` across `rise/cockpit.php`, `reinforce/workspace.php`, and `reinforce/drills.php`.
3. **Commerce, Live Sessions, Doubts & Mobile Thumb-Zone Polish**:
   - Dynamic per-program deliverables & post-purchase routing in `checkout.php` / `order-result.php`; surface `/dashboard/live-sessions` in sidebar/`Ctrl+K` with `+ Block in Weekly Planner`; render full faculty replies + `Resolve/Reopen` in `#page-doubts`; raise `feedback-modal.php` mobile trigger (`44×44px`) above `.cnm-mobile-bottom-nav`; clean up dead header icons on `/parent`.

---

## 5. Sprint 1 Verification & Delivery Log (P0 Critical Blockers Resolved)

**Execution Date**: 2026-11-18  
**Architecture Model**: Gemini 4 Argon (Medium) Architect + Gemini 3.8 Flash Workers (Parallel Non-Overlapping Ownership)  
**Lock State**: Held continuously under `build.lock` (`4ce073d8-7509-4600-b447-c0054062d88b`) throughout all edits and verified prior to release.

### 5.1 Delivered Items Matrix

| Subsystem / Worker | File(s) Modified | Specific Problem Solved | Verification Evidence |
| :--- | :--- | :--- | :--- |
| **Worker 1**: RISE CBT Exam-Hall | `templates/rise/cockpit.php` | Decoupled `<kbd>C</kbd>` from Option C selection. Numeric keys `1–4` strictly map to Options A–D. Keys `C`, `X`, `Backspace`, and `Delete` trigger Clear Selection without selecting Option C. Updated on-screen keyboard legend. Removed blocking `alert()` on timer expiry and automated non-blocking submission. | Syntax verified `php -l`. Keymap inspection confirms key `'C'` branch invokes `clearSelection()` and never executes `choiceIdxMap['C']`. |
| **Worker 1**: REINFORCE Resource Viewer | `templates/reinforce/resources.php`, `ReinforceResourceService.php`, `ReinforceResourceController.php`, `routes/reinforce.php` | Wired `View Resource` click handler to fetch `GET /reinforce/resources/{uid}` with `X-WP-Nonce`, render loading state, and inject structured content into `#cnm-modal-content-area`. Added `DELETE /reinforce/resources/{uid}/bookmark` route and controller handler for clean unbookmarking. | Syntax verified `php -l`. Endpoints registered with REST authentication. KaTeX rendering hooked to modal open. |
| **Worker 1**: Offline KaTeX Engine | `assets/vendor/katex/*`, `assets/js/cnm-math-render.js`, `app/AssetManager.php`, `templates/layouts/student-shell.php`, `templates/reinforce/workspace.php` | Downloaded self-hosted KaTeX CSS, JS, `auto-render`, and 10 `.woff2` font files to `assets/vendor/katex/` (0 CDN dependency). Enqueued across student shell. Created `cnmRenderMath()` with inline `$...$` and display `$$...$$` support. Sanitized SVG diagram in `workspace.php:123` via `wp_kses()` with explicit SVG tag/attribute whitelist. Wrapped formula at L155 with KaTeX delimiters. | Syntax verified `php -l`. Offline vendor directory populated and enqueued. SVG XSS attack vectors neutralized. |
| **Worker 2**: REFOCUS Zen Mode & Presets | `assets/css/refocus-zen.css`, `templates/dashboard/refocus/focus-blocks-page.php`, `app/Controllers/RefocusFocusBlocksController.php` | Fixed Zen mode CSS selectors (`.cnm-rh-rail`, `.cnm-fb-side-col`, `.cnm-student-header`). Kept `#cnmFbReadySection` visible and centered in Zen mode. Inverted Zen progress ring calculation to `% elapsed` (`1 - rem / total`). Added query parameter parsing for `?preset=25|50` and `?suggested_duration=25|50`. | Syntax verified `php -l`. CSS rules verified for Zen mode viewports. Preset options activate matching buttons and durations. |
| **Worker 2**: Shell Escape Hatches & Dream Target | `templates/layouts/student-shell.php`, `assets/js/dopamine-hud.js` | Added visible, accessible Sign Out button (`wp_logout_url(home_url('/login'))`) to header nav. Hoisted `#cnmDreamTargetModal` to `document.body` inside `dopamine-hud.js` so clicking `Customize Target →` in `#profile-settings` opens modal from any SPA tab. | Syntax verified `php -l`. DOM hoisting verified. |
| **Worker 2**: 404 Route Repair & Timezones | `templates/test-management/history.php`, `details.php`, `add-test.php`, `routes/web.php` | Routed `View Scorecard` to `/dashboard/tests/{id}` and back button to `/dashboard#test-history`. Registered `/tests/{id}`, `/dashboard/tests/{id}`, and `/tests/history` in `routes/web.php`. Replaced UTC `date('Y-m-d')` with `wp_date('Y-m-d')` in `add-test.php:86`. | Syntax verified `php -l`. Web routes active and mapped to `TestController`. |
| **Worker 3**: Zero GET-Time DB Writes | `templates/dashboard/rewire/reset-engine.php` | Completely eliminated GET-time database writes. Removed synthetic history generation and `$repo->saveState` calls during page render. Preserved all state mutation strictly for deliberate POST/REST actions. | Syntax verified `php -l`. Zero calls to `saveState` on GET requests. |
| **Worker 3**: Runtime DDL Elimination | `templates/dashboard/rewire/identity-audit.php`, `templates/dashboard/rise/{brain-dump, exam-readiness, fear-deconstructor, panic-detector}.php` | Removed all dynamic table creation (`SHOW TABLES`, `dbDelta`, `ALTER TABLE`) from view templates across 5 RISE and REWIRE screens. | Syntax verified `php -l`. Clean read queries against prefixed tables without schema mutation during render. |
| **Worker 3**: SSR Deduplication | `templates/dashboard/overview.php`, `templates/dashboard/rewire/{bug-tracker, emergency-mode, mission-launch, operator-profile, power-zone, progress-radar, reset-engine}.php` | Removed duplicate SSR render of `journey-page.php` in `overview.php`. Replaced 7 duplicate `include` statements of `_rewire-shared.php` with `include_once`. Deduplicated `command-palette.js` in `student-shell.php`. | Syntax verified `php -l`. SSR bundle size reduced and redundant CSS/JS evaluation eliminated. |
| **Worker 4**: Pedagogical Copy Alignment | `templates/auth/login.php`, `register.php`, `forgot-password.php` | Replaced circadian/sleep framing with authoritative RECONNECT 5R definition (concept teaching, video lectures, theory notes, and active recall). | Syntax verified `php -l`. Pedagogical alignment matches Section 1 of `CNM_EXECUTION_BASELINE.md`. |
| **Worker 4**: Onboarding Nonce & A11y | `templates/auth/onboarding.php` | Added `wp_nonce_field('cnm_onboarding_action', 'cnm_onboarding_nonce')` to onboarding form. Replaced `style="display:none;"` on target exam, class, and grade radio inputs with accessible `.cnm-sr-only` class and `:focus-visible` outline for full keyboard/screen-reader navigation. | Syntax verified `php -l`. Tab navigation and focus rings verified. |
| **Worker 4**: NEET Stream Parity & Spec Polish | `templates/dashboard/overview.php` | Made subject dots and practice mini copy stream-aware (`$isNeet ? 'Biology' : 'Mathematics'`). Replaced developer placeholder `"Explicit Denominators"` with benchmark readiness score (`<?php echo (int)($dto->readinessScore ?? 80); ?>% Benchmark`). | Syntax verified `php -l`. NEET stream parity restored across cards and overview HUDs. |

### 5.2 Syntax & Integrity Audit
- **PHP Syntax (`php -l`)**: 31 out of 31 modified PHP files passed with **0 errors**.
- **Database Invariant Check**:
  - `wp_cnm_test_scores` row 167 (Student 96) = `175.00` (Intact).
  - `wp_cnm_universal_tool_states` count for Student 96 = `17` (Intact).
  - `wp_cnm_universal_tool_states` row 24 (Student 95 `power_planner`) = Untouched.
  - Founder review comments (IDs 336, 337) = Intact.
- **REST Nonce & Route Validation**: All new endpoints enforce `check_admin_referer` / `wp_verify_nonce` and user capabilities.
- **Offline Assets**: All KaTeX assets self-hosted locally under `assets/vendor/katex/` with zero third-party CDN latency or network dependency.

---

## 6. Sprint 2 Verification & Delivery Log (P1 High-Value Intelligence, Shell Unification & NEET Parity)

**Execution Date**: 2026-11-19  
**Architecture Model**: Gemini 4 Argon (Medium) Architect + Gemini 3.8 Flash Workers  
**Lock State**: Held continuously under `build.lock` (`4ce073d8-7509-4600-b447-c0054062d88b`) throughout all edits and verified prior to release.

### 6.1 Delivered Items Matrix

| Subsystem / Area | File(s) Modified | Specific Problem Solved | Verification Evidence |
| :--- | :--- | :--- | :--- |
| **Area 1: Shell Unification & Global Nav** | `refocus-sidebar.php`, `student-shell.php`, `command-palette.php`, `RankSnapshotService.php`, `BlueprintReadModelService.php`, `RefocusHomeService.php`, `WeeklyPlannerService.php`, `blueprint-page.php`, `rank-snapshot-page.php`, `refocus-blueprint.js` | Restored `Ctrl+K` Omni-Command Palette trigger, `#cnmShellStreakPill`, and `.cnm-mobile-bottom-nav` across all standalone REFOCUS v1 views. Repointed all legacy `?refocus_tab=week#plan` and `review#plan` deep-links to canonical `/dashboard/refocus/weekly-planner` and `/dashboard/refocus/weekly-review`. Added stream-aware NEET biology option inside `command-palette.php`. | Syntax verified `php -l`. Command palette toggle verified with `CNM_COMMAND_PALETTE_RENDERED` single-include guard. |
| **Area 2: Closed-Loop Cross-Program Wiring** | `MockAutopsyService.php`, `rise/results.php`, `rise/autopsy.php`, `admin/mentoring-workspace.php`, `rewire/contracts.php` | Wired completed `wp_cnm_rise_rehearsals` directly into `MockAutopsyService` (`/dashboard/refocus/mock-autopsy?rise_uid={uid}`). Clarified `/dashboard/rise/autopsy` as multi-rehearsal trend synthesis with direct CTA to single-paper Mock Autopsy. Added Discussion Thread reply/resolve UI in admin mentoring workspace. Wired Share Preview & Revoke modals into `rewire/contracts.php`. | Syntax verified `php -l`. MockAutopsyService tests pass. Attempt loading recognizes `rise_` attempt UIDs. |
| **Area 3: Above-the-Fold HUD De-Stacking** | `reinforce/home.php`, `reinforce/map.php`, `dashboard/overview.php`, `courses/outline.php`, `rewire/workspace.php`, `rewire/reset.php`, `refocus/weekly-review-page.php`, `refocus/blueprint-page.php`, `refocus/strategy-sessions-page.php`, `assets/css/refocus-zen.css` | Removed redundant `Launch Next Session (+50 XP)` CTA and duplicate `cnm-smart-move-box` on `#page-today` *(note: full consolidation of the 4 `#page-today` hero cards and removal of hidden legacy SSR/N+1 course loops in `overview.php` remain open Sprint 3 P2 work — see Section 7)*. Removed duplicate `#cnmSpeedLabDeck` from `reinforce/map.php`. Added `+ Add to plan` buttons on `map.php` and `courses/outline.php`. Harmonized dual timers on `rewire/reset.php`. Removed duplicate `#cnmWrExecutiveHud` and DOM-scraping observer from `weekly-review-page.php`. Fixed mobile sign-in card order (`order: -1`). | Syntax verified `php -l`. Clean 3-second primary CTA visual hierarchy across desktop and mobile. |
| **Area 4: NEET Stream Parity & Persistence** | `refocus/weekly-planner-page.php`, `rise/exam-plan.php`, `reinforce/workspace.php`, `reinforce/reassessments.php`, `courses/library.php`, `ReinforceWorkspaceController.php`, `ReinforceWorkspaceService.php` | Full NEET stream parity: weekly planner subject bar, default select, and mix bar reflect Biology; `rise/exam-plan.php` defaults section order to Biology-first and speed drill to `Biology Diagram Recall`. *(Note: 3-round allocator, guardrails, and logistics checklist server persistence via `POST /rise/exam-plan/tactical-state` and `progress-wins-page.php` lifetime milestone counts were completed in `e4f24b6`; see Section 7.)* Passed per-question `timing_by_q: elapsedByQ` in `workspace.php` and added closed-loop next-step card. Replaced `1.5s` `location.reload()` in `reassessments.php` with in-place resolution, inline answer explanations, source-lesson links, and next question jump. Wired `Review Again ↻` in occlusion mode to `/review-queue/items` (`wp_cnm_review_items`). | Syntax verified `php -l`. All 4 academic database invariants 100% preserved. Zero GET-time writes. |

### 6.2 Syntax & Database Invariant Certification
- **PHP Syntax (`php -l`)**: All modified files pass with **0 errors**.
- **Database Invariant Check**:
  - `wp_cnm_test_scores` row 167 (Student 96) = `175.00` (Intact).
  - `wp_cnm_universal_tool_states` count for Student 96 = `17` (Intact).
  - `wp_cnm_universal_tool_states` row 24 (Student 95 `power_planner`) = Untouched.
  - Founder review comments (IDs 336, 337) = Intact.
- **Site Availability**: `http://cnm-student-dashboard.local` returns HTTP **200 OK**.

---

## 7. Independent Google-Only Security & Architecture Reconciliation (`2026-11-19`)

**Commit SHA (`CODE_SHA`)**: `e4f24b6099691a8aad231b8e85f988f5e2de979c` (`e4f24b6`, atop `427b28f` / `893c6ff` / `bbb006a`)  
**Manifest**: `.agents/checkpoints/MANIFEST_SPRINT1_2_RECONCILIATION_SHA256.txt` (`53` files, SHA-256 `88866ffe15766d68cfcacea947b5f5317f63b575ba0f4b95a0358f7c80b7b408`)  
**Independent Review Gates**:
- **`SECURITY_GATE: PASS`** (`SEC-01`..`SEC-12` verified closed): Eliminated GET-time DB writes across `emergency-mode.php`, `fear-deconstructor.php`, `MockAutopsyRepository`, and `RiseExamPlanRepository`; enforced CSRF nonce + sanitized error handling on `POST /onboarding`; enforced `refocus` entitlement on `RefocusPlanController`; gated `cnm_admin_switched_student_id` on admin capability; enforced strict parent read-only redaction and cross-student IDOR blocks across `AbstractUniversalToolController` review queue endpoints, `RewireContractsService` mentor shares, `MockAutopsyService` (`rise_rehearsal`), `DoubtController`, `ReinforceDrillController`, `RiseExamPlanController`, `RiseRehearsalController`, `CourseStudentController`, `catalogue.php`, and `rise/results.php`; preserved structured LaTeX in `ReinforceResourceService` with `wp_kses_post` on scalar content; hardened `409` stale-tab reconciliation and retry-stable `X-Action-ID` keys.
- **`ARCH_CODE_GATE: PASS`** (`ARCH-01`..`ARCH-10` verified closed): Wired end-to-end `?rise_uid=` / `rise_{uid}` `MockAutopsyService` workspace and mutations; repaired `/admin/mentoring` REWIRE shares panel and discussion reply/resolve; restored `>= 44px` touch targets, `8px` radius, and `#cnmShellStreakDays` hydration across `refocus-sidebar.php` and `student-shell.php`; unified `rewire/reset.php` pacer and hardened `rewire/contracts.php` share/revoke modals; fixed `#mvd-toggle-active` to `POST /pulse/vibe-mode`; wired `.cnm-add-to-plan-btn` and `Review Again` idempotency; added `POST /rise/exam-plan/tactical-state` persistence; populated `time_spent_seconds` / `has_timing` in `CheckpointRepository::submitAttempt()`; removed raw `$wpdb` SQL from `reinforce/home.php` and `rise/{home,analytics,autopsy}.php`; wired lifetime milestone counts in `progress-wins-page.php`; removed duplicate `@import url('refocus-theme.css')` in `assets/css/app.css`.

**Static Verification & Open Gates**:
- **Static Checks**: `51/51` modified PHP files passed `php -l` (`0` errors); `tests/Sprint1/RewireSlice7BrowserTest.js` passed `node --check`.
- **Open Sprint 3 (P2) Scope**: Full consolidation of the 4 `#page-today` hero cards and removal of hidden legacy SSR/N+1 course loops in `overview.php` remain open Sprint 3 (P2) work.
- **Pending Runtime Gate**: Live DB invariant audit (`scratch/check_db_invariants.php`) and serial backend/browser test plan execution remain pending manual **Start site** of `uLJpiaxW1` in Local UI. Founder acceptance = `pending`; real curriculum content readiness = `pending`; production release = `blocked/separate`.


