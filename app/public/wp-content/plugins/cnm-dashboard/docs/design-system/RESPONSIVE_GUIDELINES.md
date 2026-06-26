# CNM Design System: Responsive Guidelines

This document details the responsive design standards, scaling matrices, breakpoint layouts, and adaptive navigation behaviors required to support desktop, tablet, and mobile browsers.

---

## Responsive Breakpoint Matrix

The application uses three primary responsive widths:

| Device Category | Breakpoint Width | Base Grid Columns | Sidebar State | Canvas Outer Gutter |
| :--- | :--- | :--- | :--- | :--- |
| **Desktop** | `>= 1024px` | 12 Columns / Grid Flex | Fully Expanded (Visible) | `var(--cnm-space-4)` (32px) |
| **Tablet** | `640px` to `1023px` | Grid Flex (Wrap enabled) | Compact / Icons Only | `var(--cnm-space-3)` (24px) |
| **Mobile** | `< 640px` | 1 Column Stack | Hidden (Overlay Drawer) | `var(--cnm-space-2)` (16px) |

---

## Layout and Spacing Scaling Rules

To prevent layouts from feeling crowded on mobile, spacing tokens and padding sizes scale down dynamically.

### 1. Spacing Scaling Matrix
For global page layouts and content blocks, use custom CSS media overrides to swap spacing values:
```css
/* Layout Wrapper Padding Adjustment */
.cnm-page-container {
  padding: var(--cnm-space-2); /* Mobile base */
}

@media (min-width: 640px) {
  .cnm-page-container {
    padding: var(--cnm-space-3); /* Tablet override */
  }
}

@media (min-width: 1024px) {
  .cnm-page-container {
    padding: var(--cnm-space-4); /* Desktop override */
  }
}
```

### 2. Component Scaling Rules
* **Cards & Widgets:** On mobile, margins drop to zero, and border-radii shrink slightly (e.g., from `var(--cnm-radius-lg)` to `var(--cnm-radius-md)`) to maximize usable canvas area.
* **Buttons:** Button heights expand slightly on mobile (minimum touch target height of `48px` to satisfy WCAG touch requirements) but drop in font sizing.
* **Tables:** Data tables must scale using horizontal overflow scrolling, with indicators showing that more column details exist off-screen.

---

## Responsive Navigation System

The primary application navigation adapts dynamically depending on viewport sizing:

```mermaid
graph TD
    V_Width[Viewport Width] -->|>= 1024px| DesktopNav[Desktop Sidebar: <br> Expanded Navigation with text labels]
    V_Width -->|640px to 1023px| TabletNav[Tablet Sidebar: <br> Icons-only compact strip or slide Drawer]
    V_Width -->|< 640px| MobileNav[Mobile Navigation: <br> Drawer hidden completely behind Header hamburger menu]
```

### 1. Desktop Mode (`>= 1024px`)
* **Behavior:** Sidebar is fixed on the left, taking up a static width of `260px`.
* **Content:** Displays branding logo, user preview, and vertical navigation list with icons and labels side-by-side.
* **Main Area:** Main view margins are offset by `260px` to prevent overlapping.

### 2. Tablet Mode (`640px` to `1023px`)
* **Behavior:** Sidebar collapses to an icons-only vertical panel strip of `80px` width.
* **Hover Interaction:** Hovering over icons triggers a CSS tooltip overlay displaying the label.
* **Main Area:** Main view margins shrink to offset by `80px`.

### 3. Mobile Mode (`< 640px`)
* **Behavior:** Sidebar is removed from document flow (`position: fixed; left: -100%;`).
* **Trigger:** Top header bar displays a hamburger menu icon trigger.
* **Interaction:** Tapping the hamburger slides out the navigation sidebar as a full screen width overlay drawer. Clicking outside the drawer or tapping the "close" symbol closes it.
* **Main Area:** Spans the entire screen width with zero sidebar offsets.
