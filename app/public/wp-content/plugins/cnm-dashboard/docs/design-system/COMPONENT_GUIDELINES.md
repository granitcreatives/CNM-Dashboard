# CNM Design System: Component Guidelines

This document outlines the UX expectations, behaviors, state flows, access compliance, and structural layouts for the 20 core components of the CNM application suite.

> [!NOTE]
> **No component code is implemented in this phase.** These specifications serve as the blueprint that developers and designers will follow once visual assets are approved.

---

## 1. Buttons

### Intended Behavior & Variants
Buttons trigger actions or navigation. They must use the following variants:
* **Primary:** Main call to action. Fully colored background.
* **Secondary:** Alternative actions (e.g. "Cancel", "Back"). Neutral border and text, transparent background.
* **Accent:** Emphasized actions (e.g. "Start Focus Session"). Custom vibrant background color.
* **Danger:** Destructive actions (e.g. "Delete Journal"). Styled using error state color tokens.
* **Text / Icon:** Tertiary actions (e.g. "View Details"). Transparent.

### States
* **Default:** Smooth transition on all hover effects.
* **Hover:** Slight background shade shift + scale boost (1.02x).
* **Active:** Micro-inset shadow or minor scale decrease (0.97x) to simulate click depth.
* **Focus:** Striking high-contrast border ring (`--cnm-color-border-focus`).
* **Disabled:** `opacity: 0.5`, pointer-events disabled, `cursor: not-allowed`.
* **Loading:** Inner text fades out slightly, replaced by a spinning loader icon in the center.

### Reuse Strategy
Defined globally in `base.css` or `buttons.css`. Overridden only for layout adjustments.

---

## 2. Cards

### Intended Behavior & Layout
Cards group related content together (e.g. widgets, diary entries).
* **Styling:** Dynamic background using `--cnm-color-surface`, subtle border highlight, and rounded edges (`--cnm-radius-lg`).
* **Hover:** Elevates using `box-shadow` and shifts vertically.

### Reuse Strategy
Used as the default container block for all dashboard items.

---

## 3. Inputs (Text, Password, Email)

### Intended Behavior & Layout
Text fields for data entry.
* **Styling:** Structured outline with default border. Focus expands border, shifts labels upwards, and glows.
* **Validation:** Error triggers error state borders with captions below. Success triggers success state visual indicators.

### Accessibility
Each input must be programmatically linked to its `<label>` using the `for` attribute, and invalid fields must have `aria-invalid="true"`.

---

## 4. Selects (Dropdown Selectors)

### Intended Behavior & Layout
Custom-styled drop lists.
* **Styling:** Consistent styling with Inputs. Standard arrow replaced with custom SVG.
* **Overlay List:** Glassmorphic container with absolute positioning, slide-down transition, and custom hover state for items.

---

## 5. Checkboxes

### Intended Behavior & Layout
Multi-choice selection indicators.
* **Styling:** Custom SVG checkmark box. Checkbox is visually replaced but native input remains keyboard focusable.
* **States:** Check, uncheck, indeterminate, and hover.

---

## 6. Radio Buttons

### Intended Behavior & Layout
Single-choice selection indicators.
* **Styling:** Custom circular radio indicators, active states fill from the center out.

---

## 7. Tabs

### Intended Behavior & Layout
Navigation grouping.
* **Visuals:** Active tabs have an underline or pill background that slides into place.
* **Transitions:** Fade and slide transition on container swaps.

### Accessibility
Must include `role="tablist"`, `role="tab"`, and `role="tabpanel"`, with keyboard navigation supported (Arrow keys to switch tabs).

---

## 8. Tables

### Intended Behavior & Layout
Multi-row structured details.
* **Styling:** Clean lines, zebra-striped rows, text alignment (numbers aligned right, labels left).
* **Responsiveness:** Horizontal scroll container with gradient indicators.

---

## 9. Charts

### Intended Behavior & Layout
Visual data display.
* **Styling:** Rendered on dark grids. Gradient fills under line charts.
* **Tooltip:** Hover triggers a glassmorphic tooltip with precise data details.

---

## 10. Progress Rings

### Intended Behavior & Layout
Circular completion trackers.
* **Styling:** SVG circles using stroke-dasharray parameters. Inner section displays numeric percentage.
* **Animations:** Progress rings animate from `0` to target percentage on load.

---

## 11. Statistic Cards

### Intended Behavior & Layout
High-level metric views.
* **Structure:** Top label, large Display font metric, status trends (up/down arrow with green/red badges).

---

## 12. Timelines

### Intended Behavior & Layout
Chronological progression lines (e.g. study plan tasks).
* **Structure:** Left line with nodes, right card details.
* **Completed nodes:** Turn primary brand color. In-progress nodes pulse.

---

## 13. Toasts

### Intended Behavior & Layout
Temporary popup alerts.
* **Positioning:** Fixed top-right or bottom-right corner.
* **Animations:** Slide-in from edge, fade-out with progress indicator.
* **Auto-Dismiss:** Dissolves after 4000ms. Hover pauses countdown.

---

## 14. Drawers

### Intended Behavior & Layout
Side panel sliding layers.
* **Positioning:** Sliding in from the right or left.
* **Overlay:** Backdrop layer with blur overlay.
* **Behavior:** Locks body scrolling when active.

---

## 15. Dialogs (Modals)

### Intended Behavior & Layout
Critical confirmation overlays.
* **Visuals:** Centered overlays. Zoom and fade entrance animation.
* **Escape Hatch:** Clicking the backdrop or hitting `Esc` closes the dialog.

### Accessibility
Requires focus trap inside the modal, `aria-modal="true"`, and automatic focus on initial input or primary action.

---

## 16. Skeleton Loaders

### Intended Behavior & Layout
Loading states placeholders.
* **Visuals:** Flat boxes matching the content layout.
* **Animation:** Shimmer gradients sliding from left to right.

---

## 17. Empty States

### Intended Behavior & Layout
Placeholder screens for zero-state data.
* **Visuals:** Centered graphic, bold description, and clear action button.

---

## 18. Navigation

### Intended Behavior & Layout
Module-to-module link routes.
* **Visuals:** Active states highlights background. Hover glows.

---

## 19. Sidebars

### Intended Behavior & Layout
Primary application sidebar.
* **Behaviors:** Collapsible into compact icons on tablets. Fully hidden on mobile behind hamburger triggers.

---

## 20. Headers

### Intended Behavior & Layout
Top application control bar.
* **Structure:** Left side navigation trigger/breadcrumbs, right side notifications bell, settings trigger, and user profile avatar quick menu.
