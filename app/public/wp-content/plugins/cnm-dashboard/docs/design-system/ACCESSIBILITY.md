# CNM Design System: Accessibility (A11y) Standards

The CNM platform is dedicated to providing interfaces that are usable by everyone. This document details the accessibility standards and code patterns that must be built into all components.

---

## 1. Keyboard Navigation Rules

All interactive elements must be accessible via standard keyboard inputs. Developers must not design mouse-only inputs.

### Core Mappings
* **Tab Key:** Focus moves sequentially through focusable elements in logical reading order (left-to-right, top-to-bottom).
* **Enter / Space:** Triggers buttons, opens links, selects tabs, or toggles options (checkboxes/radios).
* **Escape (Esc):** Closes open overlay panels, dialog blocks, drop list overlays, or active slide drawers.
* **Arrow Keys:** Swaps focus inside components like Tabs, custom selects, and radio list configurations.

### Focus Trapping inside Dialogs & Drawers
When an overlay container (Dialog or Drawer) is active, focus must be trapped within that container. Tabbing past the last interactive element in a modal must loop back to the first element (e.g. the close button or first input).
```javascript
/* Standard Focus Trap Pattern */
function trapFocus(modalElement) {
  const focusable = modalElement.querySelectorAll('button, [href], input, select, textarea, [tabindex="0"]');
  const first = focusable[0];
  const last = focusable[focusable.length - 1];

  modalElement.addEventListener('keydown', function(e) {
    if (e.key === 'Tab') {
      if (e.shiftKey) { // Shift + Tab
        if (document.activeElement === first) {
          last.focus();
          e.preventDefault();
        }
      } else { // Tab
        if (document.activeElement === last) {
          first.focus();
          e.preventDefault();
        }
      }
    }
  });
}
```

---

## 2. Focus States Design

Disabled focus indicators (`outline: none` without active overrides) are strictly banned. Focus rings must stand out clearly.

```css
/* Focus Token Definition */
:root {
  --cnm-focus-ring-width:  [TBD]
  --cnm-focus-ring-offset: [TBD]
  --cnm-focus-ring-color:  var(--cnm-color-primary-500);
  --cnm-focus-ring:        var(--cnm-focus-ring-width) solid var(--cnm-focus-ring-color);
}

/* Global Focus Rules */
input:focus,
select:focus,
textarea:focus,
button:focus,
[tabindex="0"]:focus {
  outline: var(--cnm-focus-ring);
  outline-offset: var(--cnm-focus-ring-offset);
}
```

---

## 3. Color Contrast Compliance

Text and graphics must satisfy WCAG 2.1 AA contrast requirements:
* **Normal Text:** Contrast ratio must be at least `4.5:1` against the underlying surface.
* **Large Text (18pt / 24px and up):** Contrast ratio must be at least `3.0:1`.
* **Decorative Graphics:** Icons and interactive states must satisfy at least `3.0:1`.

> [!TIP]
> When designing themes, double-check that light modes do not wash out slate-grey text over light grey backgrounds, and that dark modes maintain adequate contrast on card headers.

---

## 4. ARIA Philosophy & Specifications

We write semantic HTML5 first (`<nav>`, `<header>`, `<main>`, `<article>`, `<button>`) and overlay ARIA attributes only where HTML lacks native support for dynamic states.

* **Dynamic Updates:** Dynamic messages (like Toasts or alert banners) must use `aria-live="polite"` so screen readers speak the content without interrupting the user's immediate action. For critical alerts, use `aria-live="assertive"`.
* **State Mapping:** Always specify:
  * `aria-expanded="true/false"` for collapsible sidebars, accordions, and dropdown select menus.
  * `aria-hidden="true"` on graphic SVGs, decorative separators, and inactive views.
  * `aria-describedby` to link input fields to their respective validation error messages.

---

## 5. Reduced Motion Support

Users with vestibular motion sensitivities can choose to disable transitions system-wide. The CSS system must automatically detect and disable heavy animations when requested:

```css
/* Reduced Motion Overrides */
@media (prefers-reduced-motion: reduce) {
  *,
  ::before,
  ::after {
    animation-delay: -1ms !important;
    animation-duration: 1ms !important;
    animation-iteration-count: 1 !important;
    background-attachment: scroll !important;
    scroll-behavior: auto !important;
    transition-duration: 0s !important;
    transition-delay: 0s !important;
  }
  
  /* Retain basic indicators but remove sliding motion */
  .cnm-modal-content,
  .cnm-drawer {
    transform: none !important;
  }
}
```
