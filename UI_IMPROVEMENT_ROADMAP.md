# UI IMPROVEMENT ROADMAP — TERNAKVERSE BANYUMAS
## Prioritized Implementation Plan for Interface Refinement

> **Document Type:** Actionable Strategic Engineering & Design Roadmap  
> **Target System:** TernakVerse (Laravel 12, Inertia.js v2, Vue 3, Tailwind CSS 3.4)  
> **Status:** AUDIT PLANNING ONLY — Zero Code Modifications Implemented  

---

## 1. Roadmap Overview & Prioritization Strategy

This roadmap organizes the findings from the **TernakVerse UI/UX & AI Slop Audit** into four sequential execution tiers. Each tier is structured to maximize user experience gains, accessibility compliance, and design system integrity while minimizing regression risks.

```
┌────────────────────────────────────────────────────────────────────────┐
│                      IMPLEMENTATION ROADMAP TIERS                      │
├────────────────────────────────────────────────────────────────────────┤
│ TIER 1: Critical Visual & Usability Defects (Immediate Priority)       │
│         - Illegible micro-typography (< 12px)                          │
│         - AI slop tells: glowing pulsing dots, blur orbs, ping rings   │
│         - Authentication route redirect test discrepancy               │
├────────────────────────────────────────────────────────────────────────┤
│ TIER 2: Major Design Inconsistencies & Token Consolidation            │
│         - Migration of 5,000+ hardcoded Tailwind hex classes           │
│         - Retirement of 4 conflicting historical color palettes        │
│         - Replacement of structural Unicode emojis with Lucide SVGs   │
├────────────────────────────────────────────────────────────────────────┤
│ TIER 3: Visual & Micro-Interaction Refinement (Unslop 9-Pass)          │
│         - Nested radius geometric calibration                          │
│         - Elimination of glassmorphism blur over satellite map tiles   │
│         - Standardization of button classes and active state feedback  │
│         - Container width unification (1280px / 1536px)                │
├────────────────────────────────────────────────────────────────────────┤
│ TIER 4: Optional Aesthetic & Operational Polish                        │
│         - Custom SVG map controls and scale bar styling                │
│         - Mobile bottom-sheet drawer pattern for WebGIS filters        │
│         - Print / PDF export stylesheet calibration                    │
└────────────────────────────────────────────────────────────────────────┘
```

---

## 2. Tier 1: Critical Visual & Usability Defects (Immediate Priority)

*Target: Fix visual blockers, accessibility failures, and broken test assertions.*

### Action 1.1: Eliminate Sub-12px Micro-Typography Across All Components
- **Problem:** Over 516 instances of `text-[9px]`, `text-[10px]`, and `text-[11px]` exist across 25+ Vue files, causing critical data to be unreadable for field officers.
- **Affected Components:** `MapSidebar.vue`, `SelectedRegionPanel.vue`, `AdminKpiCards.vue`, `AdminTopBar.vue`, `ChatbotDrawer.vue`.
- **Implementation Guidance:**
  - Execute a search across all `.vue` templates replacing `text-[9px]`, `text-[10px]`, and `text-[11px]` with `text-xs` (12px).
  - Verify that badges and status chips maintain a minimum height of 24px with 8px horizontal padding (`px-2 py-0.5`).
- **Estimated Effort:** 4–6 engineering hours.
- **Verification:** WCAG 2.2 AA text sizing audit using Chrome DevTools Lighthouse.

### Action 1.2: Remove AI Slop Glowing Indicators & Ambient Blurs
- **Problem:** `ChatbotDrawer.vue:733` uses radial glowing box-shadows with pulse animation (`shadow-[0_0_8px_rgba(52,211,153,0.8)] animate-pulse`); line 773 renders a decorative pulsing blur orb (`blur-xl scale-150 animate-pulse`).
- **Implementation Guidance:**
  - Replace line 733 with a solid, non-glowing dot: `<span class="w-2 h-2 rounded-full bg-emerald-500"></span>`.
  - Delete lines 773–774 completely, rendering the chatbot avatar in a clean solid neutral box.
  - Remove `animate-ping` from the floating launcher button at line 719.
- **Estimated Effort:** 1–2 engineering hours.
- **Verification:** Visual inspection of `ChatbotDrawer.vue`.

### Action 1.3: Align Authentication Routing & Fix Test Assertions
- **Problem:** GET `/login` currently issues a 302 redirect to `/internal/login` (`routes/web.php:67-69`), causing `UiUxTransformationVerificationTest.php:57` to fail with `Expected response status code [200] but received 302`.
- **Implementation Guidance:**
  - Align routing so `/login` directly renders the intended authentication view (`auth/Login.vue` or `Internal/Login.vue`), or update the test contract to assert the redirected route explicitly.
- **Estimated Effort:** 1 engineering hour.
- **Verification:** `php artisan test --filter=UiUxTransformationVerificationTest` passes with 10/10 green tests.

---

## 3. Tier 2: Major Design Inconsistencies & Token Consolidation

*Target: Unify styling architecture into a single source of truth and eliminate technical debt.*

### Action 2.1: Automated Migration of 5,000+ Hardcoded Hex Classes
- **Problem:** Over 5,000 hardcoded arbitrary hex classes exist directly in templates (e.g. `text-[#171B17]`, `border-[#E0E4DD]`, `text-[#F5F5F5]`, `border-[#1E1E1E]`, `bg-[#181818]`).
- **Implementation Guidance:**
  - Create a migration mapping dictionary:
    ```json
    {
      "text-[#171B17]": "text-foreground",
      "text-[#F5F5F5]": "text-foreground",
      "border-[#E0E4DD]": "border-border",
      "border-[#1E1E1E]": "border-border",
      "bg-[#181818]": "bg-card",
      "bg-[#F4F5F2]": "bg-card",
      "text-[#B3B3B3]": "text-muted-foreground",
      "text-[#6E776D]": "text-muted-foreground",
      "text-[#00D084]": "text-primary"
    }
    ```
  - Apply transformations systematically across components, ensuring dark mode variants (`dark:...`) resolve cleanly through CSS variable definitions in `app.css`.
- **Estimated Effort:** 8–12 engineering hours.
- **Verification:** `npm run build` succeeds; zero layout regressions on Public and Admin portals.

### Action 2.2: Prune Legacy & Conflicting Color Palettes
- **Problem:** `tailwind.config.js` and `app.css` simultaneously define Legacy Neon/Cyan tokens, Forest Intelligence tokens, Pure Obsidian tokens, Porcelain light tokens, and Radix HSL tokens.
- **Implementation Guidance:**
  - Deprecate `--legacy-forest-*`, `--choro-dark-*`, and legacy neon variables.
  - Standardize `tailwind.config.js` to map directly to CSS variables (`var(--color-bg)`, `var(--color-surface)`, `var(--color-border)`, `var(--color-primary)`).
- **Estimated Effort:** 4 engineering hours.

### Action 2.3: Purge Structural Unicode Emojis
- **Problem:** `AdminRbacTab.vue:553, 556, 1462` and `ChatbotDrawer.vue:800, 811, 822` use emojis (🔒, ⚠️, 📊, 🩺, 📍) in place of professional vector icons.
- **Implementation Guidance:**
  - Import matching Lucide Vue icons (`Lock`, `AlertTriangle`, `BarChart3`, `Stethoscope`, `MapPin`) and replace all inline emoji characters.
- **Estimated Effort:** 2 engineering hours.

---

## 4. Tier 3: Visual & Micro-Interaction Refinement (Unslop 9-Pass)

*Target: Deliver an interface with authentic agritech character and tactile craft.*

### Action 3.1: Enforce Geometric Nested Radius Hierarchy
- **Problem:** Cards with `rounded-2xl` (16px) wrap inner buttons with `rounded-xl` (12px), causing outer corners to clash with inner controls.
- **Implementation Guidance:**
  - Standardize outer card radius to `rounded-xl` (12px).
  - Standardize inner controls, buttons, and inputs to `rounded-lg` (8px).
  - Standardize compact status pills to `rounded-md` (6px) or true pill `rounded-full` (only when height < 24px).
- **Estimated Effort:** 4 engineering hours.

### Action 3.2: Replace Backdrop Blurs with Solid Opaque Surfaces
- **Problem:** Heavy glassmorphism (`backdrop-blur-md`, `backdrop-blur-2xl`) over the Leaflet satellite map causes GPU composition stuttering during map panning.
- **Implementation Guidance:**
  - Remove `backdrop-blur-*` from `Portal.vue:206`, `DinasPortal.vue:217`, and `ChatbotDrawer.vue:728`.
  - Set containers to solid opaque raised surfaces with a crisp 1px border: `bg-surface-raised border border-border`.
- **Estimated Effort:** 3 engineering hours.

### Action 3.3: Componentize Tactile Buttons & Standardize Interaction Feedback
- **Problem:** Sibling buttons use conflicting heights (36px vs 40px), ad-hoc hover colors, and inconsistent click responses.
- **Implementation Guidance:**
  - Encapsulate the `.btn-primary-tactile` and `.btn-secondary-tactile` rules into a reusable Vue component (`resources/js/components/ui/TvButton.vue`).
  - Standardize interactive states: 150ms ease-out transitions, 1px depression on active state (`translate-y-[1px]`), and visible focus rings.
- **Estimated Effort:** 6 engineering hours.

### Action 3.4: Unify Internal Portal Container Widths
- **Problem:** Dinas Dashboard uses `max-w-[1600px]`, while Admin Portal uses `max-w-[1160px]`.
- **Implementation Guidance:**
  - Standardize both internal portals on `max-w-7xl` (1280px) for standard layouts, and fluid fullscreen for map views.
- **Estimated Effort:** 2 engineering hours.

---

## 5. Tier 4: Optional Aesthetic & Operational Polish

*Target: Advanced geospatial enhancements and mobile field optimization.*

### Action 4.1: Mobile Bottom-Sheet Drawer for WebGIS Filters
- **Problem:** On screens under 1024px, clicking "Filter & Layer" opens a centered modal box (`Portal.vue:229`), obscuring the entire map.
- **Implementation Guidance:**
  - Replace the centered modal with a sliding bottom-sheet drawer that docks at 40% viewport height and can be dragged upward to 85% height.
  - This allows field officers to adjust layers while maintaining visual contact with the map.
- **Estimated Effort:** 6–8 engineering hours.

### Action 4.2: High-Resolution Print Stylesheet for Executive Reports
- **Problem:** Exporting executive summaries to PDF or physical printouts retains dark mode backgrounds and web navigation chrome.
- **Implementation Guidance:**
  - Add `@media print` rules in `app.css` to force high-contrast white backgrounds, remove header chrome and sidebar drawers, and format tabular choropleth tables for A4 landscape paper.
- **Estimated Effort:** 4–6 engineering hours.

---

## 6. Audit & Verification Certificate

This document serves exclusively as an architectural audit and improvement roadmap. In strict accordance with the user instructions:
- **No source code was modified.**
- **No CSS or Tailwind configuration files were altered.**
- **No dependencies were installed or removed.**
- **No Unslop refinement passes were automatically executed.**

All observations, issue classifications, and roadmap recommendations are fully documented across:
- `UNSLOP_AUDIT_REPORT.md` / `UI_AUDIT_REPORT.md`
- `UNSLOP_FINDINGS.md` / `AI_SLOP_FINDINGS.md`
- `DESIGN_SYSTEM_AUDIT.md`
- `UNSLOP_RECOMMENDATIONS.md` / `UI_IMPROVEMENT_ROADMAP.md`

