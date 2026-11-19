# DESIGN SYSTEM AUDIT — TERNAKVERSE BANYUMAS
## Architecture, Token Hierarchy, Component Standardization & Cross-Page Consistency

> **Audit Framework:** Design Systems Specialist & Frontend Visual Quality Analysis  
> **Status:** Strictly Read-Only Audit (Zero Modifications Executed)  
> **Target Files:** `tailwind.config.js`, `resources/css/app.css`, `design-rule.md`, `resources/js/components/`  

---

## 1. Executive Design System Architecture

The design system of **TernakVerse** was originally conceived under the concept of **Forest Intelligence GIS**, later evolved into a dual-theme **Obsidian × Electric Emerald × Porcelain × Charcoal** specification (documented in `design-rule.md`).

However, static architectural analysis reveals that the system currently suffers from **token layer accumulation**: successive refactoring waves did not prune earlier design tokens. As a result, **five distinct token vocabularies** currently co-exist in the build configuration:

```
┌────────────────────────────────────────────────────────────────────────┐
│                        COMPETING TOKEN LAYERS                          │
├────────────────────────────────────────────────────────────────────────┤
│ 1. Legacy Neon / Cyan Layer    (e.g., #090D16, #10B981, #0EA5E9)       │
│ 2. Forest Intelligence GIS     (e.g., #0B1420, #101D2B, #159B78)       │
│ 3. Pure Obsidian Stealth Dark  (e.g., #080808, #111111, #00D084)       │
│ 4. Porcelain × Charcoal Light  (e.g., #FFFFFF, #F4F5F2, #171B17)       │
│ 5. Radix / Shadcn HSL Layer    (e.g., hsl(var(--background)))          │
└────────────────────────────────────────────────────────────────────────┘
```

This multi-layer architecture causes severe confusion among contributors, leading directly to the widespread practice of bypassing tokens completely and writing raw arbitrary hex codes (`text-[#171B17]`, `border-[#E0E4DD]`, `bg-[#181818]`).

---

## 2. Color System Audit

### 2.1 The Semantic Color Ramp

Below is the consolidated token mapping comparing documented tokens with actual runtime definitions:

| Role / Concept | CSS Variable | Tailwind Alias | Hex / Value | Actual Usage in Code | Status |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Dark Base Background** | `--color-bg` | `color-bg` / `obsidian.bg` | `#080808` / `#080A09` | Bypassed; `bg-[#090909]` hardcoded | **Fragmented** |
| **Dark Primary Surface** | `--color-surface` | `surface.DEFAULT` | `#111111` / `#111512` | Bypassed; `bg-[#111111]` hardcoded | **Fragmented** |
| **Dark Raised Surface** | `--color-surface-raised`| `surface.raised` | `#181818` / `#1A201A` | Bypassed; `bg-[#181818]` hardcoded | **Fragmented** |
| **Dark Border Precision** | `--color-border` | `border.DEFAULT` | `#1E1E1E` / `#293129` | Bypassed; `border-[#1E1E1E]` (635x) | **Fragmented** |
| **Light Canvas Base** | `--color-bg` (light) | `color-bg` | `#FFFFFF` | Bypassed; `bg-[#FFFFFF]` hardcoded | **Fragmented** |
| **Light Primary Surface**| `--color-surface` (light)| `surface.DEFAULT` | `#F4F5F2` | Bypassed; `bg-[#F4F5F2]` (299x) | **Fragmented** |
| **Light Border Precision**| `--color-border` (light) | `border.DEFAULT` | `#E0E4DD` | Bypassed; `border-[#E0E4DD]` (686x) | **Fragmented** |
| **Dark Primary Accent** | `--color-primary` (dark) | `color-primary` / `neon`| `#00D084` / `#10B981` | Mixed between `#00D084` and `#10B981` | **Conflict** |
| **Light Primary Control**| `--color-primary` (light)| `color-primary` | `#171B17` | Bypassed; `text-[#171B17]` (760x) | **Fragmented** |
| **Primary Text (Dark)** | `--color-text` (dark) | `text.primary` | `#F5F5F5` | Bypassed; `text-[#F5F5F5]` (682x) | **Fragmented** |
| **Secondary Text (Dark)**| `--color-text-secondary`| `text.secondary` | `#B3B3B3` | Bypassed; `text-[#B3B3B3]` (412x) | **Fragmented** |
| **Muted Text (Dark)** | `--color-text-muted` | `text.muted` | `#737373` / `#858585` | Bypassed; `text-[#858585]` (280x) | **Fragmented** |

### 2.2 Thematic Choropleth Palette (5-Class Quantiles)

The choropleth thematic scale is one of the project's **greatest visual successes**:
- **Class 1 (Sangat Rendah):** `#064B50` (Deep Forest Cyan-Teal)
- **Class 2 (Rendah):** `#08736B` (Subdued Sea Green)
- **Class 3 (Sedang):** `#159B78` (Balanced Agri-Green)
- **Class 4 (Tinggi):** `#36C99B` (Vibrant Emerald)
- **Class 5 (Sangat Tinggi / Sentra):** `#75E6C5` (High-Contrast Mint Highlight)

*Audit Finding:* When rendered on Leaflet satellite imagery, semi-transparent polygon fills (opacity 0.45 to 0.55) with `#00B98B` boundary outlines (weight 3.5) preserve terrain visibility while providing high contrast against mountain topography. **This color ramp should be strictly preserved.**

### 2.3 Semantic Status Colors

- **Aman (Low Risk / Healthy):** `#20B88A`
- **Waspada (Warning / Surveillance):** `#E8B84C` (Amber)
- **Bahaya (Danger / Active Outbreak):** `#DC625F` / `#E11D48` (Crimson Rose)

*Audit Finding:* Status colors are well-chosen and achieve WCAG AA contrast against both `#111111` dark surfaces and `#FFFFFF` light surfaces.

---

## 3. Typography System Audit

### 3.1 Typeface Selection
- **Interface Font:** `Plus Jakarta Sans` (`--font-sans: 'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif;`)
- **Display Font:** `Bricolage Grotesque` (`font-display`)
- **Evaluation:** Plus Jakarta Sans is a high-legibility geometric sans-serif with excellent Indonesian orthography support. Bricolage Grotesque provides a distinctive, bold editorial accent.

### 3.2 Typography Scale Violations
The Unslop and WCAG 2.2 AA typography scale specifies:
- Display / Hero: 36px–56px
- Page Title: 24px–32px
- Section Title: 18px–20px
- Body / Nav: 14px–15px
- Small / Meta / Badges: **12px minimum**

**Observed Reality:** The codebase contains **516 occurrences of sub-12px micro-text**:
- `text-[11px]`: 268 occurrences
- `text-[10px]`: 220 occurrences
- `text-[9px]`: 28 occurrences

*Critical Defect:* On standard government laptops (1366×768 or 1920×1080 without scaling), `text-[9px]` measures less than 1.8mm in physical height. Critical information (vaccination status, dosage instructions, cattle count percentages) becomes impossible to read in the field.

### 3.3 Font Weight Discipline
- **Guideline:** Restrict weights to two primary tiers: Regular (400) and Medium (500), with rare Semibold (600) for active emphasis.
- **Observed Reality:** Widespread usage of `font-black` (900) and `font-extrabold` (800) in headings (e.g. `Login.vue:71`, `DesignRuleInspector.vue:67`). Heavy font weights create excessive visual noise on dark backgrounds (letterforms bleed into dark backgrounds).

---

## 4. Spacing System & 8-Point Grid Audit

### 4.1 Grid Scale Compliance
- The 8-point spatial rhythm dictates that margins, padding, gaps, and heights follow multiples of 4px/8px: `4, 8, 12, 16, 20, 24, 32, 40, 48, 64`.
- **Strengths:** Card padding (`p-4`, `p-6`), flex gaps (`gap-2`, `gap-3`, `gap-4`), and primary button heights (`h-10` = 40px) closely respect the 8-point system.
- **Defects:** Arbitrary pixel sizing in fixed elements:
  - `w-[360px]` (Sidebar)
  - `w-[1160px]` (Admin Container)
  - `w-[1600px]` (Dinas Container)
  - `w-[280px]` (Header Subtitle)
  - `h-[380px]` (Mini-map widget)
  - `bottom-[88px]` (Chatbot FAB positioning)

### 4.2 Viewport Shell Geometry
- **Header Height:** 56px (`h-14`) or 64px (`h-16`) across different pages.
- **Main Viewport:** `h-[calc(100vh-56px)]` on `Portal.vue`, but `min-h-screen` on `Dinas/Dashboard.vue` and `AdminPortal.vue`.
- *Inconsistency:* The Public Portal is a fixed, non-scrolling desktop application shell, whereas the Dinas Executive Dashboard is a vertically scrolling multi-section document. Switching between them creates cognitive friction as the scrollbar appears and disappears.

---

## 5. Border Radius & Elevation Hierarchy

### 5.1 Radius Hierarchy
- Documented scale: `sm: 4px`, `md: 6px`, `lg: 8px`, `xl: 12px`, `2xl: 16px`, `full: 9999px`.
- **Nested Radius Rule Violation:**
  Under the formula `Radius_Inner = Radius_Outer - Padding`:
  - A card with `rounded-2xl` (16px) and `p-4` (16px) must have children with radius: `16 - 16 = 0` (or at most `4px-6px` for small controls).
  - In `DesignRuleInspector.vue:16` and `AdminDashboardTab.vue`: Parent cards with `rounded-2xl` wrap child buttons with `rounded-xl` (12px). This creates concentric distortion where corners bulge outward.

### 5.2 Elevation & Shadows
- **CSS Box Shadows:**
  - Modern Tactile Buttons: `box-shadow: 0 1px 2px 0 rgba(0, 0, 0, 0.05);` (Subtle, professional)
  - Glass Cards: `box-shadow: 0 4px 20px -2px rgba(0, 0, 0, 0.5);` (Heavy, acceptable for floating modals)
  - AI Slop Glow: `shadow-[0_0_8px_rgba(52,211,153,0.8)]` (Excessive neon glow in `ChatbotDrawer.vue:733`)

---

## 6. Component Standardization Matrix

| Component | Standard Utility Class | Inline Ad-Hoc Variations Observed | Standardization Status |
| :--- | :--- | :--- | :---: |
| **Primary Button** | `.btn-primary-tactile` | `h-10 px-3.5 rounded-xl bg-[#00D084] font-bold text-xs` | **Partial (50% Standardized)** |
| **Secondary Button** | `.btn-secondary-tactile` | `h-8 px-3 rounded-xl border border-[#E0E4DD] dark:bg-[#111111]` | **Partial (40% Standardized)** |
| **Danger Button** | `.btn-danger-tactile` | `bg-rose-600 hover:bg-rose-500 text-white` | **Poor (25% Standardized)** |
| **Text Input** | `.input-tactile` | `bg-slate-100 dark:bg-[#181818] border border-[#1E1E1E]` | **Partial (35% Standardized)** |
| **Data Cards** | `.glass-card` / `.dark-gis-card` | `bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD]` | **Poor (Token Bypassed)** |
| **Modal Overlays** | Standard Backdrop | `backdrop-blur-xs`, `backdrop-blur-sm`, `backdrop-blur-md` | **Inconsistent** |

---

## 7. Cross-Page Consistency Audit

Comparing the major user-facing and internal views:

| Evaluation Dimension | Public Portal (`/portal`) | Dinas Dashboard (`/internal/dinas`) | Admin Portal (`/internal/admin`) | Login Portal (`/internal/login`) |
| :--- | :--- | :--- | :--- | :--- |
| **Viewport Model** | Fixed 100vh (`overflow-hidden`) | Fluid Scrolling (`min-h-screen`) | Dual-mode Tabbed Canvas | Centered Viewport Card |
| **Container Width** | 100% Fluid Fullscreen | Capped at `max-w-[1600px]` | Capped at `max-w-[1160px]` | Capped at `max-w-md` (448px) |
| **Header Height** | 56px (`h-14`) | 64px (`h-16`) | 56px (`h-14`) | None (Headerless view) |
| **Primary Accent** | Emerald (`#00D084`) | Emerald & Teal (`#159B78`) | Emerald & Amber (`#F59E0B`) | Emerald (`#059669`) |
| **Icon Set** | Lucide Icons (SVG) | Lucide Icons (SVG) | Lucide + Emojis (🔒, ⚠️) | Lucide Icons (SVG) |
| **Chatbot Presence** | Floating FAB bottom-right | None | Floating FAB bottom-right | None |
| **Mobile Navigation** | Floating Filter Button | Standard Hamburger Bar | Collapsible Sidebar Drawer | N/A |

### Key Cross-Page Findings:
1. **Container Width Discrepancy:** Moving from Dinas (`max-w-[1600px]`) to Admin (`max-w-[1160px]`) produces a noticeable 440px horizontal jump in content margins.
2. **Header Inconsistency:** Public Portal uses `h-14` (56px) while Dinas uses `h-16` (64px). This 8px height variance causes the top bar to visibly jump during navigation.
3. **Sidebar Architecture:** Public Portal uses a fixed left sidebar with custom scrollbars; Admin Portal uses an accordion tab sidebar; Dinas Portal relies on top navbar links.

---

## 8. Recommendations for Design System Standardization

1. **Retire Historical Token Layers:** Remove Legacy Neon and Forest GIS definitions from `tailwind.config.js`. Establish Pure Obsidian (`#080808`, `#111111`, `#181818`, `#1E1E1E`, `#00D084`) and Porcelain Light (`#FFFFFF`, `#F4F5F2`, `#E0E4DD`, `#171B17`) as the sole canonical palette.
2. **Execute Token Migration Script:** Replace all inline hex classes (`text-[#171B17]`, `border-[#E0E4DD]`, etc.) with semantic Tailwind classes (`text-foreground`, `border-border`, etc.).
3. **Standardize Header Height:** Set all application headers strictly to 56px (`h-14`).
4. **Enforce 12px Minimum Typography Rule:** Replace all instances of `text-[9px]`, `text-[10px]`, and `text-[11px]` with `text-xs` (12px) or `text-sm` (14px).
5. **Componentize Tactile Controls:** Encapsulate `.btn-primary-tactile`, `.btn-secondary-tactile`, and `.input-tactile` into reusable Vue components (`<TvButton>`, `<TvInput>`, `<TvCard>`).

