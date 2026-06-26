# CNM Design System: Color System Architecture

This document defines the structural architecture and design tokens for the CNM Color System.

> [!IMPORTANT]
> **No color values are defined in this phase.** The system uses abstract CSS custom properties (variables) acting as hooks. Actual HEX, HSL, or RGB values will be mapped in the visual styling assets phase once the visual reference design is approved.

---

## Color Token Structure

To support robust theme switching, color properties are split into two conceptual layers:

```mermaid
graph TD
    ScaleTokens[1. Color Scale Tokens <br> Brand & State Scales: 50 to 900] -->
    SemanticTokens[2. Semantic Role Mapping <br> Background, Surface, Active states]
```

### 1. Color Scale Tokens (Palette Grids)
Brand and state color families must support a standard lightness scale from **50 (lightest)** to **900 (darkest)** to ensure sufficient contrast gradients are always available for any layout theme.

* **Primary Scale:** `--cnm-color-primary-50` through `--cnm-color-primary-900`
* **Secondary Scale:** `--cnm-color-secondary-50` through `--cnm-color-secondary-900`
* **Accent Scale:** `--cnm-color-accent-50` through `--cnm-color-accent-900`
* **Success Scale:** `--cnm-color-success-50` through `--cnm-color-success-900`
* **Warning Scale:** `--cnm-color-warning-50` through `--cnm-color-warning-900`
* **Error Scale:** `--cnm-color-error-50` through `--cnm-color-error-900`
* **Neutral Scale:** `--cnm-color-neutral-50` through `--cnm-color-neutral-900`

### 2. Semantic Role Tokens (Usage Mapping)
Semantic roles represent how colors function within components (e.g., surface, background, border, text). These tokens map directly to specific levels on the scales.

---

## Token Scale Blueprint

All stylesheets must reference colors using the following variable names:

### 1. Brand Scales
```css
/* Primary Brand Scale Hooks */
--cnm-color-primary-50:  [TBD - Visual Design Phase]
--cnm-color-primary-100: [TBD - Visual Design Phase]
--cnm-color-primary-200: [TBD - Visual Design Phase]
--cnm-color-primary-300: [TBD - Visual Design Phase]
--cnm-color-primary-400: [TBD - Visual Design Phase]
--cnm-color-primary-500: [TBD - Visual Design Phase] /* Core primary value */
--cnm-color-primary-600: [TBD - Visual Design Phase]
--cnm-color-primary-700: [TBD - Visual Design Phase]
--cnm-color-primary-800: [TBD - Visual Design Phase]
--cnm-color-primary-900: [TBD - Visual Design Phase]

/* Secondary Brand Scale Hooks */
--cnm-color-secondary-50:  [TBD]
--cnm-color-secondary-100: [TBD]
--cnm-color-secondary-200: [TBD]
--cnm-color-secondary-300: [TBD]
--cnm-color-secondary-400: [TBD]
--cnm-color-secondary-500: [TBD]
--cnm-color-secondary-600: [TBD]
--cnm-color-secondary-700: [TBD]
--cnm-color-secondary-800: [TBD]
--cnm-color-secondary-900: [TBD]

/* Accent Brand Scale Hooks */
--cnm-color-accent-50:  [TBD]
--cnm-color-accent-100: [TBD]
--cnm-color-accent-200: [TBD]
--cnm-color-accent-300: [TBD]
--cnm-color-accent-400: [TBD]
--cnm-color-accent-500: [TBD]
--cnm-color-accent-600: [TBD]
--cnm-color-accent-700: [TBD]
--cnm-color-accent-800: [TBD]
--cnm-color-accent-900: [TBD]
```

### 2. State & Feedback Scales
```css
/* Success (Positive Feedback, Streaks) */
--cnm-color-success-50:  [TBD]
--cnm-color-success-100: [TBD]
--cnm-color-success-500: [TBD]
--cnm-color-success-900: [TBD]

/* Warning (Deadlines, Alert Statuses) */
--cnm-color-warning-50:  [TBD]
--cnm-color-warning-100: [TBD]
--cnm-color-warning-500: [TBD]
--cnm-color-warning-900: [TBD]

/* Error (Validation Fails, Destructive Actions) */
--cnm-color-error-50:  [TBD]
--cnm-color-error-100: [TBD]
--cnm-color-error-500: [TBD]
--cnm-color-error-900: [TBD]
```

### 3. Neutral Typography & Surface Scales
```css
/* Neutral Slate/Gray (Borders, Text, Subheadings) */
--cnm-color-neutral-50:  [TBD]
--cnm-color-neutral-100: [TBD]
--cnm-color-neutral-200: [TBD]
--cnm-color-neutral-300: [TBD]
--cnm-color-neutral-400: [TBD]
--cnm-color-neutral-500: [TBD]
--cnm-color-neutral-600: [TBD]
--cnm-color-neutral-700: [TBD]
--cnm-color-neutral-800: [TBD]
--cnm-color-neutral-900: [TBD]

/* Structural Layout Backgrounds */
--cnm-color-background: [TBD] /* Canvas background */

/* Container Surfaces (Cards, Tables, Panels) */
--cnm-color-surface:        [TBD] /* Base surface card container */
--cnm-color-surface-hover:  [TBD]
--cnm-color-surface-active: [TBD]
--cnm-color-surface-nested: [TBD] /* Secondary sub-surface levels */

/* Boundaries & Outline Borders */
--cnm-color-border:       [TBD] /* Default card / component line border */
--cnm-color-border-hover: [TBD]
--cnm-color-border-focus: [TBD] /* Input/button active focused ring border */
```

### 4. Typography Foreground Roles
```css
/* Foregrounds */
--cnm-color-text-primary:   [TBD] /* Base body text and primary titles */
--cnm-color-text-secondary: [TBD] /* Subtitles, meta-tags, helper texts */
--cnm-color-text-tertiary:  [TBD] /* Captions, disabled fields */
--cnm-color-text-inverse:   [TBD] /* Text color used over primary backgrounds */
```

---

## Variable Reference Example (CSS Engine Implementation)

When visual skin assets are loaded, they will resolve the abstract hooks into specific colors without changing component structures.

```css
/* Example component styles (Theme Agnostic) */
.cnm-card {
  background-color: var(--cnm-color-surface);
  border: 1px solid var(--cnm-color-border);
  color: var(--cnm-color-text-primary);
}

.cnm-card:hover {
  background-color: var(--cnm-color-surface-hover);
  border-color: var(--cnm-color-primary-500);
}
```
