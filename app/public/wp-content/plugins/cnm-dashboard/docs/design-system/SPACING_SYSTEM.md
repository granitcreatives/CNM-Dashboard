# CNM Design System: Spacing & Surface Depth System

This document outlines the design token architecture for spacing, container rounded corners (radius), and elevation shadows within CNM applications.

> [!IMPORTANT]
> **No layout sizes, corner radiuses, or shadows are finalized in this phase.** The system uses abstract variable hooks. The actual dimensions, shadows, and spacing scales will be defined during the visual design assets review.

---

## 1. Spacing System Architecture

All component gaps, margins, paddings, and flex/grid gaps must use abstract spacing tokens. Developers should not use ad-hoc layout spacing.

### Spacing Tokens Blueprint
```css
:root {
  /* Spacing values are defined as variable overrides to be filled by the visual stylesheet */
  --cnm-space-0-5: [TBD] /* Micro alignment gaps */
  --cnm-space-1:   [TBD] /* Compact list gaps, small labels gaps */
  --cnm-space-1-5: [TBD]
  --cnm-space-2:   [TBD] /* Base card internal paddings */
  --cnm-space-3:   [TBD] /* Standard grid margins */
  --cnm-space-4:   [TBD] /* Main page layout gutters */
  --cnm-space-6:   [TBD]
  --cnm-space-8:   [TBD]
  --cnm-space-12:  [TBD]
  --cnm-space-16:  [TBD]
}
```

---

## 2. Corner Radius Token System

Rounded corners soften the UI and help group related contents inside cards or buttons. The system enforces the following radius slots:

* **Radius XS:** Primary use for checkboxes, indicator tags, and micro badges.
* **Radius SM:** Primary use for buttons, text inputs, selects, and small tooltips.
* **Radius MD:** Primary use for dropdown lists overlays, sub-tab pill indicators.
* **Radius LG:** Primary use for cards, table boxes, and main sidebar blocks.
* **Radius XL:** Primary use for dialog overlays, modal drawers, and main settings dashboards.

```css
:root {
  /* Dynamic corner radius hooks */
  --cnm-radius-xs:   [TBD]
  --cnm-radius-sm:   [TBD]
  --cnm-radius-md:   [TBD]
  --cnm-radius-lg:   [TBD]
  --cnm-radius-xl:   [TBD]
  --cnm-radius-full: 9999px; /* Absolute circle/pill shape */
}
```

---

## 3. Elevation Shadow Token System

Depth is communicated visually using shadows. Rather than writing custom shadows, layouts must refer to the following elevation hooks:

* **Shadow XS:** Soft border glows, thin card boundaries.
* **Shadow SM:** Default level for card layouts, buttons, and inline widgets.
* **Shadow MD:** Floating indicators, dropdown lists, navigation panels.
* **Shadow LG:** Critical overlays, dialog modals, sliding drawers.

```css
:root {
  /* Dynamic box-shadow hooks */
  --cnm-shadow-xs: [TBD]
  --cnm-shadow-sm: [TBD]
  --cnm-shadow-md: [TBD]
  --cnm-shadow-lg: [TBD]
}
```

---

## CSS Layout Guidelines (Usage Blueprint)

Component styles map layout parameters to these abstract tokens, allowing the look and feel to be swapped in a single action:

```css
/* Styling layout structures (Theme Agnostic) */
.cnm-widget-card {
  padding: var(--cnm-space-3);
  border-radius: var(--cnm-radius-lg);
  box-shadow: var(--cnm-shadow-sm);
  margin-bottom: var(--cnm-space-2);
}

.cnm-alert-box {
  padding: var(--cnm-space-2) var(--cnm-space-3);
  border-radius: var(--cnm-radius-md);
  box-shadow: var(--cnm-shadow-xs);
}
```
