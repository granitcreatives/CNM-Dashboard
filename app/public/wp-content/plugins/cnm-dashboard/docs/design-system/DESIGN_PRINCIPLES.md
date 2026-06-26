# CNM Design System: Design Principles

## Core Purpose
The CNM Design System is the visual and experiential foundation of the entire CNM application suite. Its primary objective is to maintain absolute UI/UX consistency across all user touchpoints—including student and parent dashboards, focus tools (REWIRE, REFOCUS, RISE), and secondary utilities (Settings, Notifications, Analytics)—while remaining completely theme-agnostic.

By separating the **visual architecture (token hooks, component blueprints, and structural layouts)** from the **visual identity (specific color values, font families, margins, shadows, and shapes)**, this design system ensures the visual style can be globally updated or skinned without rewriting or modifying the application's codebase.

---

## Core Design Pillars

### 1. Separation of Concerns (Structure vs. Style)
The code defines layout structure, state logic, accessibility tags, and component boundaries. Style sheets reference CSS Custom Properties (Design Tokens) exclusively.
* **Rule:** Hardcoded hexadecimal colors, absolute pixel sizes, specific font names, or custom animation easings are strictly forbidden in component logic or files.
* **Mechanism:** Swapping the application's visual identity involves overriding the token dictionary file, leaving the component HTML and functional styles completely untouched.

### 2. Cognitive Ease & Information Hierarchy
CNM portals deal with critical cognitive parameters—habit building, time logging, exam focus, and emotional reflections. The UI must never cause user overwhelm.
* **Clutter Reduction:** Maximize whitespace using abstract spacing tokens. Only present information relevant to the current user focus.
* **Scannability:** Clear heading hierarchies and distinctive typography tokens must guide the eye naturally.
* **Low Friction:** Complex forms must use step-by-step disclosures, inline validation, and descriptive labels.

### 3. Focus-Centricity (REWIRE, REFOCUS, RISE)
The design system must support focus states. In focus modules (such as the REFOCUS timer), visual noise must drop to zero:
* **Zen States:** Support a "distraction-free" rendering mode where headers, footers, and sidebars fade out, leaving only core metrics or controls visible.
* **Feedback Loops:** Use clear, non-intrusive progress rings and timelines to communicate progress state without audible or sudden visual alarms.

### 4. Customization & Theme Agility
The design system enforces theme flexibility (supporting Light Mode, Dark Mode, and potential parent/student customized variants):
* **No Default Visual Assumptions:** The system does not assume a dark canvas or a light canvas. The layout works with high-contrast surfaces and boundaries defined by semantic tokens.
* **Variable Relationships:** Semantic tokens inherit values from structural scale tokens, ensuring changes propagate consistently.

### 5. Accessibility and Inclusivity
The design system enforces Web Content Accessibility Guidelines (WCAG 2.1 AA) from the root level:
* **Focus States:** Active focus states are never disabled and must be visually striking.
* **Reduced Motion:** Respect system preferences via `@media (prefers-reduced-motion)` queries to disable heavy layout transitions while maintaining basic state visibility.
* **Text Rescaling:** Use relative units (`rem`, `em`) for all layout metrics to ensure standard browser zooming works.

---

## System Architecture

The CNM Design System utilizes an **Atomic Design Philosophy** split into three main layers:

```mermaid
graph TD
    Tokens[Design Tokens: Abstract CSS Variables] -->|Control| Components[Component Guidelines: Atoms & Molecules]
    Components -->|Compose| Layouts[Layout Templates & Shells]
    Layouts -->|Assemble| Modules[Application Modules: Student, Parent, Settings]
```

### 1. The Design Token Layer
All core visual decisions (spacing, color scales, font weights, shadow values) are encoded as CSS custom properties (variables) defined in a root namespace (e.g., `:root`).
* **Example:** `--cnm-space-3`, `--cnm-color-surface`, `--cnm-font-family-display`.
* **Rule:** Developers must *never* reference actual values in stylesheets. They must reference design tokens exclusively.

### 2. The Component Layer
Components are reusable blocks built using design tokens. They are designed as self-contained units that adjust dynamically to their container:
* **Atoms:** Buttons, checkbox toggles, input labels, badge tags, icon boxes.
* **Molecules:** Search bars (input + button), stat cards (number + label + trend), notifications (toast wrapper + text + close button).
* **Organisms:** Sidebar navigation, responsive data tables, dynamic chart wrappers.

### 3. The Layout Layer
The application grid, flex templates, page containers, and route viewports. These structure the page flow and ensure responsive alignment across desktop, tablet, and mobile breakpoints.

---

## Theme & Style Customization Strategy

Visual identities are loaded as structural overrides. By switching the active theme context on the layout frame (e.g., swapping a stylesheet asset or changing a data-theme attribute on `<html>`), all variables resolve to the new system rules instantly:

```css
/* Token Architecture Blueprint (Theme Agnostic) */
:root {
  /* Declared as empty slots or abstract mappings to be configured by the visual skin */
  --cnm-color-background: var(--cnm-theme-bg);
  --cnm-color-surface: var(--cnm-theme-surface);
  --cnm-color-primary-500: var(--cnm-theme-primary-500);
  --cnm-font-family-display: var(--cnm-theme-font-display);
  --cnm-radius-card: var(--cnm-theme-radius-large);
}
```
