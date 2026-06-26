# UI Design System

This document outlines the UI Design System for the **CNM Student Dashboard**. 

To deliver a premium, state-of-the-art visual experience, the interface will feature a dark-themed, glassmorphic layout, using rich accent colors and micro-animations.

---

## 1. Color Palette (Obsidian & Neon Accent System)

Our theme uses a dark mode interface with neon accents to create a premium, high-engagement look.

### Base Backgrounds
* **Obsidian Deep (Background)**: `#090a0f` — The main background color.
* **Obsidian Surface (Card base)**: `#11131c` — Elevated container surfaces.
* **Obsidian Border**: `#ffffff0a` — Hairline borders to separate cards.

### Brand & Interactive Accents
* **Electric Indigo (Primary)**: `#6366f1` — Main buttons, active menus, and primary branding.
* **Glow Mint (Success / Complete)**: `#10b981` — Streaks, progress rings, completed tasks.
* **Sunset Coral (Warning / Urgent)**: `#f43f5e` — Urgent due dates, stress alerts (REFOCUS trigger).
* **Cyber Gold (Streak / Achievement)**: `#f59e0b` — Streaks, trophies, and milestone rewards.

---

## 2. Typography
We will load custom Google Fonts to bypass standard browser overrides:
* **Headers & Streaks (Display)**: **Outfit** (Modern, geometric sans-serif for numbers, scores, and page headings).
* **Body, Forms, and Lists**: **Inter** (Highly legible sans-serif optimized for dashboard readability).

### Typography Scale
* **Hero Title (Outfit, Bold)**: `36px` / Line height: `1.2` (Dashboard main greeting).
* **Card Heading (Outfit, Semi-bold)**: `20px` / Line height: `1.3` (Widget titles).
* **Body Text (Inter, Regular)**: `14px` / Line height: `1.5` (Standard list views, descriptions).
* **Label / Caption (Inter, Medium)**: `12px` / Line height: `1.4` (Small tables, secondary descriptions).

---

## 3. UI Components (Visual Theme)

### Glassmorphism Cards
* **Style**: Semi-transparent containers with border outlines and backdrop blurs to overlay background glow shapes.
```css
/* Styling Guideline Reference */
.cnm-card {
    background: rgba(17, 19, 28, 0.7);
    backdrop-filter: blur(16px);
    border: 1px solid rgba(255, 255, 255, 0.06);
    border-radius: 16px;
    box-shadow: 0 8px 32px 0 rgba(0, 0, 0, 0.37);
}
```

### Progress Telemetry Ring
* **Style**: SVG-based animated circles with linear gradients and drop-shadow glows.
* **Colors**: Electric Indigo fading to Glow Mint for incomplete to complete animations.

### Inputs and Fields
* **Style**: Borderless inputs with dark gray backdrops and bottom borders. On focus, the bottom border animates to Electric Indigo with a glowing input-shadow.

---

## 4. Iconography
* **Icon Set**: **Lucide Icons** (Vector-based, lightweight, customizable stroke width).
* **Usage**: Stroke width set to `1.75px` to maintain a modern, elegant aesthetic.
* **Animations**: Hovering over interactive icons triggers micro-animations (e.g. settings icon rotates 45°, bell icon shakes).

---

## 5. Layout & Spacing
A strict 8px grid system ensures consistency across responsive devices:
* **Padding/Margins**: `8px`, `16px`, `24px`, `32px`, `48px`.
* **Grid Spacers**: Main dashboard widgets use `24px` grid gaps on desktop and `16px` gaps on mobile.

---

## 6. Responsive Breakpoints
Our layouts automatically scale fluidly across key screen sizes:
* **Mobile (<768px)**: Single column layouts where the sidebar goes off-canvas (`transform: translateX(-100%)`) and slides in as an overlay when toggled via the header's hamburger button.
* **Tablet (768px to 1024px)**: Compact sidebar column layout (`80px` width) displaying only icons to maximize workspace content area.
* **Desktop (>1024px)**: Full sidebar layout (`260px` width) showing brand logos, navigation link icons, and descriptions. Max workspace container width capped at `1440px`.
