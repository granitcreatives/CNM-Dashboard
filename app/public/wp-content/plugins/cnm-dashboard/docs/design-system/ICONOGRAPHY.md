# CNM Design System: Iconography Architecture

This document defines the structural parameters, integration standards, and visual behaviors of the iconography system within CNM applications.

> [!IMPORTANT]
> **No icon library is selected in this phase.** The visual system defines size hooks, alignment mechanics, and accessibility structures. The final SVGs and icon pack will be selected after the visual UI design review.

---

## Icon Size Architecture

Icons must scale using the following token hooks to maintain vertical rhythm in buttons, forms, and layouts:

| Token Hook | Visual Role | Component Context |
| :--- | :--- | :--- |
| `--cnm-icon-size-xs` | Micro Marker | Inline text markers, status dots, nested tags. |
| `--cnm-icon-size-sm` | Interface Detail | Buttons, input fields, breadcrumbs, card headings. |
| `--cnm-icon-size-md` | Primary Navigation | Main menu links, stat widget headers. |
| `--cnm-icon-size-lg` | Section Accent | Empty state graphic centers, file dropzones. |
| `--cnm-icon-size-xl` | Dashboard Banner | Success screens, system errors, milestone alerts. |

```css
:root {
  /* Sizes scale to be defined during the visual styling phase */
  --cnm-icon-size-xs: [TBD]
  --cnm-icon-size-sm: [TBD]
  --cnm-icon-size-md: [TBD]
  --cnm-icon-size-lg: [TBD]
  --cnm-icon-size-xl: [TBD]
}
```

---

## Icon Stroke and Geometry Rules

To ensure a cohesive visual feel, any icon set loaded into the CNM Design System must obey the following geometric rules:

* **Stroke Width Uniformity:** Stroke weights must match across the interface (e.g., standard outlines map to `--cnm-icon-stroke-normal`, large outlines map to `--cnm-icon-stroke-thick`).
* **Corner Rounding:** Stroke joints (`stroke-linejoin`) and ends (`stroke-linecap`) must be defined as `round`.
* **Outline vs. Filled States:**
  * **Outline (Default):** Standard icons (navigation list items, form details) must use outline forms to prevent visual clutter.
  * **Filled (Active):** Solid icon styles are used exclusively to indicate active select states (e.g. an active toggle, a marked habit task, or active focus).

---

## Accessibility (A11y) Integration Standards

Every icon element added to the dashboard must align with WCAG standards using one of the following two markup structures:

### 1. Decorative Icons (Companion Graphics)
If an icon is placed directly next to an explicit text label (e.g., inside a button that also contains text):
* The icon must be hidden from screen readers.
* **Requirements:** `aria-hidden="true"`, `role="img"`.

```html
<button class="cnm-btn">
  <svg class="cnm-icon-sm" aria-hidden="true" role="img">
    <use href="#icon-arrow-right"></use>
  </svg>
  <span>Proceed</span>
</button>
```

### 2. Standalone Interactive Icons (Icon Buttons)
If the icon is the *only* element inside an interactive button (e.g., a header profile link, settings wheel, or modal close trigger):
* The button itself must carry a clear semantic label.
* **Requirements:** Button has `aria-label`, icon has `role="img"` and a `<title>` tag.

```html
<button class="cnm-btn-icon" aria-label="Close panel">
  <svg class="cnm-icon-md" role="img">
    <title>Close</title>
    <use href="#icon-close"></use>
  </svg>
</button>
```

---

## Icon Animations Guidelines

Motion curves applied to icons must use the design system's duration tokens (`Fast`) and deceleration curves:

```css
/* Animation classes definition (Theme Agnostic) */
.cnm-icon-animate-spin-hover:hover {
  transform: rotate(var(--cnm-icon-rotate-angle, 45deg));
  transition: transform var(--cnm-motion-fast) var(--cnm-ease-out);
}

.cnm-icon-animate-scale-hover:hover {
  transform: scale(var(--cnm-icon-scale-hover, 1.15));
  transition: transform var(--cnm-motion-fast) var(--cnm-ease-out);
}
```
