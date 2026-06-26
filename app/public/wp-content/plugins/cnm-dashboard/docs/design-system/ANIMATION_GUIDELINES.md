# CNM Design System: Animation & Motion System Architecture

This document defines the animation guidelines, transitions structure, and motion token hooks across all CNM platforms.

> [!IMPORTANT]
> **No animation durations or cubic-bezier curves are finalized in this phase.** The system maps abstract motion tokens. The actual timing values and easing behaviors will be configured during the visual design assets review.

---

## Motion Token System

To maintain smooth transitions across all interfaces, developers must use the following pre-defined transition easing variables and duration parameters.

### 1. Duration Tokens
* **Motion Fast:** Used for immediate interactive responses (e.g., button hovers, icon switches, checkmark fades).
* **Motion Normal:** Used for standard layout transitions (e.g., tab panel switches, dropdown lists showing/collapsing).
* **Motion Slow:** Used for major screen overlays (e.g., modal dialog entries, sliding drawer menus).

```css
:root {
  /* Dynamic timing hooks mapping to milliseconds values */
  --cnm-motion-fast:   [TBD]
  --cnm-motion-normal: [TBD]
  --cnm-motion-slow:   [TBD]
}
```

### 2. Easing Curves (Physics Hooks)
* **Ease Out:** Decelerating curves (Ideal for entry transitions, elements sliding into screen view).
* **Ease In:** Accelerating curves (Ideal for dismissals, menus exiting the screen area).
* **Ease In Out:** Symmetrical curves (Ideal for continuous loops, pulsing alerts, status shifts).
* **Ease Bounce:** Elastic response curves (Ideal for achievement rewards, warning alerts).

```css
:root {
  /* Dynamic cubic-bezier easing definitions */
  --cnm-ease-out:    [TBD]
  --cnm-ease-in:     [TBD]
  --cnm-ease-in-out: [TBD]
  --cnm-ease-bounce: [TBD]
}
```

---

## Component Motion Guidelines (Implementation Rules)

When animating layout transitions, components must reference timing tokens directly:

### 1. Hover States
Hover states should be fast and responsive, resolving before the user's focus shifts.
```css
.cnm-interactive-element {
  transition: 
    background-color var(--cnm-motion-fast) var(--cnm-ease-out),
    transform var(--cnm-motion-fast) var(--cnm-ease-out);
}
```

### 2. Page & View Transitions
Transition animations on page swaps fade elements and scale them up slightly.
```css
.cnm-page-active {
  animation: cnm-view-fade var(--cnm-motion-normal) var(--cnm-ease-out) forwards;
}
```

### 3. Dialogs, Modals, and Drawers
Overlays and modals slide or expand using slower motion settings to communicate depth and layer hierarchy.
```css
.cnm-modal-overlay {
  transition: opacity var(--cnm-motion-normal) var(--cnm-ease-out);
}
.cnm-modal-box {
  transition: 
    transform var(--cnm-motion-slow) var(--cnm-ease-bounce),
    opacity var(--cnm-motion-slow) var(--cnm-ease-out);
}
```

### 4. Notifications & Toasts
Toasts slide in and out of the screen. Countdown timers on toasts shrink linearly to signal dismissal limits.
```css
.cnm-toast {
  animation: cnm-toast-slide var(--cnm-motion-normal) var(--cnm-ease-out) forwards;
}
```
