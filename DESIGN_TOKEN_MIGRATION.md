# DESIGN TOKEN MIGRATION — TERNAKVERSE BANYUMAS
## Semantic Token Architecture, WCAG 2.2 AA Calibration & Component Usage Guide

> **Document ID:** TOKEN-MIGRATION-2026-FINAL  
> **Source Files:** `tailwind.config.js`, `resources/css/app.css`  
> **Target Identity:** `EXACT. INSTITUTIONAL. GROUNDED. VIGILANT.`  
> **Compatibility Policy:** Additive consolidation — all legacy CSS variables and Tailwind keys are preserved to guarantee zero regression in `UiUxTransformationVerificationTest` and `OverhaulConsolidationVerificationTest`.

---

## 1. Previous Tokens vs. New Consolidated Architecture

Prior to Pass 01, `tailwind.config.js` and `resources/css/app.css` accumulated five overlapping token layers (`bg`/`panel`/`neon`, `gis.*`, `obsidian.*`, `color-*`, and shadcn HSL variables), with dark-mode muted text (`#737373` / `#525854`) failing WCAG 2.2 AA contrast ratios against `#080808` and `#111111` surfaces.

Pass 01 established the **`tv.*` Unified Semantic Namespace** in `tailwind.config.js` backed by calibrated CSS custom properties in `resources/css/app.css`, alongside semantic surface utility classes (`.tv-surface`, `.tv-surface-raised`, `.tv-card`, `.tv-header`, `.tv-hairline`, `.tv-focus-ring`).

| Architectural Dimension | Previous State (Pre-Refinement) | New Consolidated State (Pass 01+) |
| :--- | :--- | :--- |
| **Canonical Tailwind Namespace** | Fragmented across `color-*`, `obsidian.*`, `surface.*`, `gis.*` | Unified under **`tv.*`** (`bg-tv-bg`, `bg-tv-surface`, `bg-tv-raised`, `text-tv-text`, `text-tv-muted`, `border-tv-border`) |
| **Dark Mode Muted Text (`--color-text-muted`)** | `#737373` / `#525854` (~2.6:1 – 3.4:1 contrast — **FAIL**) | **`#8A948E`** (**5.6:1** on `#080808`, **4.9:1** on `#111111` — **WCAG 2.2 AA PASS**) |
| **Dark Mode Secondary Text (`--color-text-secondary`)** | `#B3B3B3` | **`#B8C0BC`** (**10.1:1** on `#080808`, **8.8:1** on `#111111` — **WCAG 2.2 AAA PASS**) |
| **Light Mode Muted Text (`--color-text-muted`)** | `#737B71` / `#6E776D` | **`#5F675D`** (**5.7:1** on `#FFFFFF` — **WCAG 2.2 AA PASS**) |
| **Light Mode Secondary Text (`--color-text-secondary`)** | `#4A5248` | **`#444C43`** (**8.6:1** on `#FFFFFF` — **WCAG 2.2 AAA PASS**) |
| **Minimum Font Size Token** | Unbounded arbitrary `text-[8px]`..`text-[11px]` | **`2xs` and `xs` locked to `0.75rem` (`12px`)** floor in `tailwind.config.js` |
| **Elevation & Box Shadows** | Ad-hoc `shadow-2xl` and neon radial glows | Semantic **`shadow-tv-sm`**, **`shadow-tv-card`**, **`shadow-tv-floating`**, **`shadow-tv-inset`** |
| **Motion Timing Curve** | `transition-all` with default browser easing | **`ease-unslop`** (`cubic-bezier(0.22, 1, 0.36, 1)`) on explicit CSS properties + `prefers-reduced-motion: reduce` |

---

## 2. Color Mapping Table

### 2.1 Core Semantic Surface, Text & Control Tokens (`resources/css/app.css` & `tailwind.config.js`)

| Semantic Role | CSS Custom Property | Tailwind Utility (`tv.*`) | Dark Mode Value (`.dark`) | Light Mode Value (`:root`) | Contrast / Usage Notes |
| :--- | :--- | :--- | :---: | :---: | :--- |
| **Primary Canvas Background** | `--color-bg` | `bg-tv-bg` | `#080808` | `#FFFFFF` | Root viewport & application shell background |
| **Secondary Canvas Background** | `--color-bg-secondary` | `bg-tv-bg-secondary` | `#0C0C0C` | `#F4F5F2` | Recessed canvas / secondary layout wells |
| **Primary Panel / HUD Surface** | `--color-surface` | `bg-tv-surface` | `#111111` (`#111513` GIS HUD) | `#FFFFFF` (`#F4F5F2` secondary) | Headers, sidebars, solid map HUD overlays |
| **Raised Card Surface** | `--color-surface-raised` | `bg-tv-raised` | `#181818` (`#141A17` GIS card) | `#E8EBE5` | Elevated KPI cards, modal dialogs, active blocks |
| **Interactive Hover Surface** | `--color-surface-hover` | `bg-tv-hover` | `#1E1E1E` | `#EDEFEB` | Row hover, secondary button hover, chip hover |
| **Interactive Active Surface** | `--color-surface-active` | `bg-tv-active` | `#242424` | `#171B17` | Pressed state / active selection surface |
| **Precision Hairline Border** | `--color-border` | `border-tv-border` | `#1E1E1E` (`#242D28` GIS HUD) | `#E0E4DD` | Default 1px structural divider & card border |
| **Strong Emphasis Border** | `--color-border-strong` | `border-tv-border-strong` | `#282828` | `#C8CEC4` | Hovered card border, active input outline |
| **Primary Brand / Action Accent** | `--color-primary` | `bg-tv-primary` / `text-tv-primary` | `#00D084` (Electric Emerald) | `#171B17` (Institutional Charcoal) | Primary CTAs, active indicators, focus rings |
| **Primary Accent Hover** | `--color-primary-hover` | `bg-tv-primary-hover` | `#00F0A0` | `#262D26` | Hover state for primary tactile buttons |
| **Primary Accent Active** | `--color-primary-active` | `bg-tv-primary-active` | `#00A86B` | `#090909` | Depressed (`translateY(1px)`) active state |
| **Primary Soft Tint** | `--color-primary-soft` | `bg-tv-primary-soft` | `#063D2D` | `#E4E8E1` | Subtle badge fills and focus ring halos |
| **Primary Foreground Text** | `--color-primary-text` | `text-tv-primary-text` | `#062117` | `#FFFFFF` | High-contrast label text on primary buttons |
| **Primary Body & Heading Text** | `--color-text` / `--color-text-primary` | `text-tv-text` | `#F5F5F5` | `#171B17` | **18.1:1** (Dark) / **17.4:1** (Light) primary copy |
| **Secondary Supporting Text** | `--color-text-secondary` | `text-tv-secondary` | `#B8C0BC` | `#444C43` | **10.1:1** (Dark) / **8.6:1** (Light) descriptions |
| **Muted Metadata & Sublabels** | `--color-text-muted` | `text-tv-muted` | `#8A948E` | `#5F675D` | **≥ 4.8:1** WCAG 2.2 AA calibrated metadata & captions |
| **Disabled Control Text** | `--color-text-disabled` | `text-tv-disabled` | `#5C645F` | `#959C92` | Non-interactive disabled controls only |

---

### 2.2 Preserved Geospatial Visualization & Disease Zoning Tokens

To protect the scientific integrity of the WebGIS choropleth layers and pass all PHPUnit regression checks, the following domain visualization tokens are strictly preserved:

| Domain Scale / Token | CSS Variable(s) | Tailwind Key(s) | Hex Value | Operational Meaning |
| :--- | :--- | :--- | :---: | :--- |
| **Quantile Class 1 (Emerald Ramp)** | `--kelas-1` | `kelas-1` | `#134E4A` | Sangat Rendah (0–20th percentile livestock density) |
| **Quantile Class 2 (Emerald Ramp)** | `--kelas-2` | `kelas-2` | `#0F766E` | Rendah (20–40th percentile livestock density) |
| **Quantile Class 3 (Emerald Ramp)** | `--kelas-3` | `kelas-3` | `#059669` | Sedang (40–60th percentile livestock density) |
| **Quantile Class 4 (Emerald Ramp)** | `--kelas-4` | `kelas-4` | `#10B981` | Tinggi (60–80th percentile livestock density) |
| **Quantile Class 5 (Emerald Ramp)** | `--kelas-5` | `kelas-5` | `#34D399` | Sangat Tinggi / Sentra (80–100th percentile density) |
| **Multicolor Choropleth 1–5** | `--color-choro-1..5` | `choro.1..5` | `#3B82A0`, `#38A69A`, `#86A65A`, `#D4A34E`, `#D9784D` | Multicolor thematic choropleth progression |
| **GeoJSON Polygon Boundary** | N/A (Leaflet style) | N/A | `#00B98B` | Active kecamatan boundary stroke (`weight: 3.5`, `fillOpacity: 0.45–0.55`) |
| **Status: Aman (Safe Zone)** | `--color-aman` / `--aman` | `tv.aman` / `status.aman` | `#20B88A` | Zero active PMK/LSD outbreak cases |
| **Status: Waspada (Surveillance)** | `--color-waspada` / `--waspada` | `tv.waspada` / `status.waspada` | `#E8B84C` | Elevated risk / active veterinary monitoring |
| **Status: Bahaya (Outbreak Alert)** | `--color-bahaya` / `--bahaya` | `tv.bahaya` / `status.bahaya` | `#DC625F` | Confirmed active outbreak zone |

---

## 3. Typography Scale Table

### 3.1 Font Family Stacks (`tailwind.config.js:14-19`)
- **`font-sans` / `font-ui`**: `'Plus Jakarta Sans', ui-sans-serif, system-ui, sans-serif` — Primary interface, table, and control typography.
- **`font-display`**: `'Plus Jakarta Sans', 'Bricolage Grotesque', sans-serif` (`letter-spacing: -0.025em`) — Executive KPI numerals and portal titles.
- **`font-mono`**: `'JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace'` — Geographic coordinates (`EPSG:4326`), scale bars, and tabular telemetry.
- **Global Numeric Discipline**: `font-variant-numeric: tabular-nums` enforced globally on `body, html` (`resources/css/app.css:8`) and explicitly on all statistical counters.

### 3.2 Calibrated Type Scale (`tailwind.config.js:20-29`)

| Tailwind Class | REM Size | Pixel Equivalent | Line Height | Letter Spacing | Mandatory Usage Rule |
| :--- | :---: | :---: | :---: | :---: | :--- |
| **`text-2xs`** | `0.75rem` | **`12px` (Hard Floor)** | `1rem` (`16px`) | `+0.01em` | Compact status badges, coordinate chips, kbd hints (never `< 12px`) |
| **`text-xs`** | `0.75rem` | **`12px` (Hard Floor)** | `1.125rem` (`18px`) | `0em` | Table column headers, KPI sublabels, timestamps, filter metadata |
| **`text-sm`** | `0.875rem` | **`14px`** | `1.25rem` (`20px`) | `0em` | Default UI control labels, sidebar items, chat messages, table cells |
| **`text-base`** | `0.9375rem` | **`15px`** | `1.375rem` (`22px`) | `0em` | Primary long-form body copy and executive summaries |
| **`text-lg`** | `1.125rem` | **`18px`** | `1.625rem` (`26px`) | `-0.01em` | Section headers, modal titles, drawer headers |
| **`text-xl`** | `1.25rem` | **`20px`** | `1.75rem` (`28px`) | `-0.015em` | Panel titles and secondary KPI values |
| **`text-2xl`** | `1.5rem` | **`24px`** | `1.95rem` (`31px`) | `-0.02em` | Page titles and primary regional population counters |
| **`text-3xl`** | `1.875rem` | **`30px`** | `2.25rem` (`36px`) | `-0.025em` | Executive dashboard hero KPIs |

---

## 4. Spacing, Elevation & Radius Rules

### 4.1 8-Point Spatial System & Fixed Shell Geometry
- **Application Header Height**: Strictly **`56px` (`h-14` / `.tv-header`)** across `WebGisHeader.vue`, `Dinas/Dashboard.vue`, `AdminTopBar.vue`, and `DesignRule.vue`.
- **WebGIS Viewport Canvas**: `h-[calc(100vh-56px)]` with `overflow-hidden` on the root shell to prevent nested scrollbars.
- **Interactive Touch & Click Targets**:
  - Standard desktop buttons & inputs: **`40px` (`h-10`)**.
  - Map floating zoom/recenter buttons: **`40×40px` (`w-10 h-10`)**.
  - Mobile floating `Filter & Layer` trigger button: **`44px` (`h-11`)**.

### 4.2 Nested Border Radius Formula (`tailwind.config.js:30-43`)
To prevent concentric corner distortion, nested containers follow `R_inner ≤ R_outer - Padding`:
- **Outer Cards / Floating Panels / Modals**: `rounded-xl` (`12px`) or `rounded-12` (`12px`).
- **Inner Controls / Buttons / Inputs / Action Bars**: `rounded-lg` (`8px` / `var(--radius)`).
- **Compact Status Badges / Icon Boxes**: `rounded-md` (`6px`) or `rounded-sm` (`4px`).

### 4.3 Semantic Elevation Shadows (`tailwind.config.js:44-49`)
- **`shadow-tv-sm`**: `0 1px 2px 0 rgba(0, 0, 0, 0.05)` — Subtle button & input depth.
- **`shadow-tv-card`**: `0 4px 20px -2px rgba(0, 0, 0, 0.14)` (Dark mode `.tv-card`: `0 4px 20px -2px rgba(0, 0, 0, 0.45)`) — Raised cards & floating HUD panels.
- **`shadow-tv-floating`**: `0 8px 24px -4px rgba(0, 0, 0, 0.28)` — Drawers, dropdown menus, and modal dialogs.
- **`shadow-tv-inset`**: `inset 0 1px 0 0 rgba(255, 255, 255, 0.06)` — Subtle top-edge specular hairline on dark surfaces.

---

## 5. Component Token Usage (`resources/css/app.css:160-353`)

| CSS Component Class | Target Element | Key Properties & Behavior |
| :--- | :--- | :--- |
| **`.tv-surface`** (alias `.glass-panel`, `.dark-gis-panel`) | Sidebars, structural panels, map HUD bars | `background: var(--color-surface); border: 1px solid var(--color-border);` (Opaque solid surface, zero backdrop blur). |
| **`.tv-card` / `.tv-surface-raised`** (alias `.glass-card`, `.dark-gis-card`) | KPI cards, inspector blocks, floating widgets | `background: var(--color-surface-raised); border: 1px solid var(--color-border); border-radius: 12px; box-shadow: 0 4px 20px -2px rgba(0,0,0,0.14);` (`.dark`: `0.45` shadow alpha). |
| **`.tv-header`** | Top application navigation bars | `height: 56px; background: var(--color-surface); border-bottom: 1px solid var(--color-border);` |
| **`.tv-hairline`** | Section dividers, table borders | `border-color: var(--color-border);` |
| **`.tv-focus-ring`** | Custom interactive controls | `:focus-visible { outline: none; box-shadow: 0 0 0 2px var(--color-bg), 0 0 0 4px var(--color-primary); }` |
| **`.btn-primary-tactile`** | Primary action buttons | `height: 40px; border-radius: 8px; font-weight: 600; font-size: 0.875rem;` Dark mode: `#00D084` fill with `#062117` text; Light mode: `#171B17` fill with `#FFFFFF` text. Explicit 150ms `cubic-bezier(0.22, 1, 0.36, 1)` transitions on `background-color, border-color, color, box-shadow, transform`; `:active` `translateY(1px)`. |
| **`.btn-secondary-tactile`** | Secondary / neutral action buttons | `height: 40px; border-radius: 8px; background: var(--color-surface); color: var(--color-text); border: 1px solid var(--color-border);` Hover shifts to `var(--color-surface-hover)` and `var(--color-border-strong)`. |
| **`.btn-danger-tactile`** | Destructive / reset actions | `height: 40px; border-radius: 8px; background: rgba(220, 98, 95, 0.12); color: #DC625F; border: 1px solid rgba(220, 98, 95, 0.35);` |
| **`.input-tactile`** | Text inputs, search bars, selects | `height: 40px; border-radius: 8px; border: 1px solid var(--color-border); background: var(--color-bg); color: var(--color-text); padding: 0 12px; font-size: 0.875rem;` Focus border `var(--color-primary)` with `2px` soft ring. |
