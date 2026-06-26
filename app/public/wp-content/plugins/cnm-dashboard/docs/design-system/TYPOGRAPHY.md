# CNM Design System: Typography System Architecture

This document defines the structural architecture of the CNM Typography System.

> [!IMPORTANT]
> **No font families or text sizes are finalized in this phase.** All typography decisions are abstracted as CSS Custom Properties. The final font stack choices and fluid scale parameters will be selected once the reference dashboard UI assets are reviewed.

---

## Typography Family Tokens

The system separates typography into two distinct visual categories:
1. **Brand Display Family:** Used for displays, large headings, and emphasis text.
2. **Interface Family:** Used for body content, forms, table values, alerts, and navigation links.

```css
:root {
  /* Dynamic font family slots to be defined by the final visual stylesheet */
  --cnm-font-family-display:   [TBD - Font Family]
  --cnm-font-family-interface: [TBD - Font Family]
}
```

---

## Typography Scale Categories

The design system enforces the following hierarchy. Component stylesheets must use these abstract categories:

### 1. Display
* **Description:** Used for extreme visual emphasis.
* **Typical Elements:** Countdown timer numbers, primary achievement numbers, massive statistics blocks.
* **Token Hook:** `--cnm-font-size-display` | `--cnm-font-weight-display` | `--cnm-line-height-display`

### 2. Heading
* **Description:** Primary page section titles.
* **Typical Elements:** Main dashboard headings, title bars.
* **Token Hook:** `--cnm-font-size-heading` | `--cnm-font-weight-heading` | `--cnm-line-height-heading`

### 3. Title
* **Description:** Mid-level section blocks.
* **Typical Elements:** Card widget titles, modal panel headings.
* **Token Hook:** `--cnm-font-size-title` | `--cnm-font-weight-title` | `--cnm-line-height-title`

### 4. Subtitle
* **Description:** Contextual subheadings or lead descriptors.
* **Typical Elements:** Explanations immediately beneath main page titles.
* **Token Hook:** `--cnm-font-size-subtitle` | `--cnm-font-weight-subtitle` | `--cnm-line-height-subtitle`

### 5. Body
* **Description:** Main readable text.
* **Typical Elements:** Diary entries, user reviews, descriptions.
* **Token Hook:** `--cnm-font-size-body` | `--cnm-font-weight-body` | `--cnm-line-height-body`

### 6. Caption
* **Description:** Helper text.
* **Typical Elements:** Timestamps, legends, input validation prompts.
* **Token Hook:** `--cnm-font-size-caption` | `--cnm-font-weight-caption` | `--cnm-line-height-caption`

### 7. Label
* **Description:** Form markers and indicators.
* **Typical Elements:** Input labels, table headings, tags.
* **Token Hook:** `--cnm-font-size-label` | `--cnm-font-weight-label` | `--cnm-line-height-label`

### 8. Button
* **Description:** Interactive text controls.
* **Typical Elements:** Buttons, tab controls, primary action links.
* **Token Hook:** `--cnm-font-size-button` | `--cnm-font-weight-button` | `--cnm-line-height-button`

---

## Typography CSS Blueprint

All typography styles are declared using variable hooks:

```css
:root {
  /* Size Scale Hooks (To be defined in the visual design phase) */
  --cnm-font-size-display:  [TBD]
  --cnm-font-size-heading:  [TBD]
  --cnm-font-size-title:    [TBD]
  --cnm-font-size-subtitle: [TBD]
  --cnm-font-size-body:     [TBD]
  --cnm-font-size-caption:  [TBD]
  --cnm-font-size-label:    [TBD]
  --cnm-font-size-button:   [TBD]

  /* Weight Hooks */
  --cnm-font-weight-light:    [TBD]
  --cnm-font-weight-regular:  [TBD]
  --cnm-font-weight-medium:   [TBD]
  --cnm-font-weight-semibold: [TBD]
  --cnm-font-weight-bold:     [TBD]

  /* Line Height Hooks */
  --cnm-line-height-none:     [TBD]
  --cnm-line-height-tight:    [TBD]
  --cnm-line-height-normal:   [TBD]
  --cnm-line-height-relaxed:  [TBD]
}
```

---

## CSS Application Guidelines

Component stylesheets map component classes to token hooks without specifying fixed sizes or fonts:

```css
/* Typography class structure (Theme Agnostic) */
.cnm-typography-heading {
  font-family: var(--cnm-font-family-display);
  font-size: var(--cnm-font-size-heading);
  font-weight: var(--cnm-font-weight-bold);
  line-height: var(--cnm-line-height-tight);
}

.cnm-typography-body {
  font-family: var(--cnm-font-family-interface);
  font-size: var(--cnm-font-size-body);
  font-weight: var(--cnm-font-weight-regular);
  line-height: var(--cnm-line-height-normal);
}

.cnm-typography-button {
  font-family: var(--cnm-font-family-interface);
  font-size: var(--cnm-font-size-button);
  font-weight: var(--cnm-font-weight-semibold);
  line-height: var(--cnm-line-height-none);
}
```
