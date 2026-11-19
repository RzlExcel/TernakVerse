# UI AUDIT REPORT — TERNAKVERSE BANYUMAS
## Executive Interface Quality & Design Systems Audit

> **Document ID:** UI-AUDIT-2026-REV1  
> **System Scope:** Public WebGIS Portal, Dinas Executive Analytics, Admin Panel, RBAC & Chatbot  
> **Target Framework:** Inertia.js v2, Vue 3, Tailwind CSS 3.4, Leaflet 1.9.4, Laravel 12  
> **Operating Mode:** READ-ONLY COMPREHENSIVE AUDIT (Strictly zero code modifications)  

---

## 1. Executive Summary

This report provides a rigorous product design evaluation of the **TernakVerse** web application. TernakVerse serves as the official geospatial intelligence and veterinary monitoring portal for Kabupaten Banyumas, Indonesia.

The platform succeeds in delivering a **dense, information-rich spatial command interface**. It avoids many traditional web layout failures by committing to a dedicated 100vh canvas model, implementing real-time geospatial quantile choropleth rendering, and providing role-based data partitioning.

However, from a **Design Systems, Visual Craft, and AI Slop perspective**, the application shows severe symptoms of rapid, vibecoded iteration:
- Developers systematically bypassed CSS variable design tokens by inlining **over 5,000 hardcoded Tailwind arbitrary hex color classes** directly into Vue template markup.
- Over **516 instances of unreadable sub-12px micro-text** (`text-[9px]`, `text-[10px]`, `text-[11px]`) violate accessibility benchmarks.
- The interface carries multiple **classic AI Slop signatures**: glowing pulsing notification badges, artificial ambient blur orbs, decorative sparkles, and structural emojis.
- The styling codebase contains **four competing generational color schemes** co-existing in configuration files without a single unified source of truth.

---

## 2. Quantitative Scoring Matrix

### 2.1 Overall System Scores

| Score Metric | Value | Rating | Summary Judgment |
| :--- | :---: | :---: | :--- |
| **UI Design Quality Score** | **74 / 100** | **Acceptable** | Robust GIS tool with high domain utility; downgraded due to token bypass and micro-text legibility failures. |
| **AI Slop Risk Score** | **68 / 100** | **Moderate-High** | Prominent artificial decoration, floating pulse dots, and vibecoded ad-hoc utility classes throughout secondary widgets. |

### 2.2 Category Quality Breakdown

```
Visual Design & Aesthetics    [ 66 / 100 ]  =====> Needs Improvement
Typography & Readability      [ 62 / 100 ]  =====> Needs Improvement
Layout & Spatial Rhythm       [ 82 / 100 ]  =====> Good
Component Architecture        [ 72 / 100 ]  =====> Acceptable
Color System & Tokens         [ 68 / 100 ]  =====> Needs Improvement
UX & Accessibility (WCAG)     [ 70 / 100 ]  =====> Acceptable
```

### 2.3 Detailed Category Evaluation

#### A. Visual Design & Aesthetics (Score: 66/100)
- **Strengths:** High-contrast palette in dark mode provides good separation between geographic vector borders and background satellite tiles. Discrete quantile coloring prevents garish rainbow gradients.
- **Defects:**
  - `ChatbotDrawer.vue:733`: Glowing pulsing status dot using `shadow-[0_0_8px_rgba(52,211,153,0.8)] animate-pulse`.
  - `ChatbotDrawer.vue:773`: Ambient decorative background blur orb `blur-xl scale-150 bg-emerald-500/10 animate-pulse`.
  - `AdminWebGisTab.vue:110` and `WebGisMap.vue:169`: Unnecessary linear and radial gradients over administrative panels.

#### B. Typography & Text Hierarchy (Score: 62/100)
- **Strengths:** Plus Jakarta Sans is well-suited for Indonesian technical and administrative terminology; widespread application of `tabular-nums` prevents numerical jumping in data tables.
- **Defects:**
  - 268 occurrences of `text-[11px]`, 220 occurrences of `text-[10px]`, and 28 occurrences of `text-[9px]`.
  - Excessive font weight variance: arbitrary jumps from 400 regular directly to 800/900 extrabold in headings.
  - Tracking inconsistency: negative letter spacing (`tracking-tight`) applied inappropriately to small metadata badges.

#### C. Layout & Composition (Score: 82/100)
- **Strengths:** True fixed 100vh application shell (`h-[calc(100vh-56px)]`) eliminates nested window double scrollbars; the 360px sidebar allows rich filtering while preserving 70%+ of the screen for the Leaflet canvas.
- **Defects:**
  - Hardcoded non-fluid container widths (`w-[1160px]` in Admin Portal, `w-[1600px]` in Dinas Dashboard) create jarring horizontal breakpoint shifts.
  - The mobile filter modal (`Portal.vue:229`) relies on centered dialog overlays rather than an ergonomic bottom-sheet drawer pattern.

#### D. Component Architecture & State Craft (Score: 72/100)
- **Strengths:** The `.btn-primary-tactile` and `.btn-secondary-tactile` button classes offer purposeful 150ms micro-transitions with tactile 1px depression on active state.
- **Defects:**
  - Breakage of the nested radius rule: `rounded-2xl` containers contain children with `rounded-xl` and `rounded-lg` without subtracting padding offsets.
  - Presence of structural emojis (🔒, ⚠️, 📊, 🩺, 📍) in `AdminRbacTab.vue` and `ChatbotDrawer.vue` instead of official Lucide SVG vector icons.

#### E. Color System & Semantic Discipline (Score: 68/100)
- **Strengths:** 5-class choropleth scale (`#064B50`, `#08736B`, `#159B78`, `#36C99B`, `#75E6C5`) provides clear perceptual steps.
- **Defects:**
  - 4 competing palette generations exist in configuration files: Legacy Neon, Forest Intelligence, Pure Obsidian, and Porcelain Light.
  - 5,000+ hardcoded arbitrary hex classes in template code render theme customization and refactoring extremely difficult.

#### F. UX & Accessibility (WCAG 2.2 AA) (Score: 70/100)
- **Strengths:** Full keyboard `Escape` handler in `Portal.vue:121` closes active panels, modals, and chatbot drawer simultaneously.
- **Defects:**
  - Micro-text violates minimum font size guidelines for government and public services.
  - Map control buttons lack visible `:focus-visible` ring treatments for keyboard-only navigation.
  - Missing route compatibility: GET `/login` redirects with 302 to `/internal/login`, breaking standard Laravel authentication test contracts.

---

## 3. Main Design Strengths to Preserve

1. **The Map-First Geospatial Viewport:** The full-canvas interactive Leaflet map must remain the undisputed visual anchor of the public portal.
2. **Quantile Data Classification Engine:** The dynamic statistical quantile distribution logic must remain the core mathematical driver of choropleth coloring.
3. **Discrete Disease Zoning Status Architecture:** The three-state classification (Aman, Waspada, Bahaya) must be preserved as the foundation of executive reporting.
4. **Separation of Concerns Across Portals:** The clean separation between Public Citizens, Dinas Field Officers, and System Administrators is well-architected and must not be merged.

---

## 4. Main Design Weaknesses to Eliminate

1. **All Pulsing Glow Elements & Decorative AI Blobs:** Remove `animate-pulse`, `animate-ping`, and `shadow-[0_0_*]` glows from all non-emergency elements.
2. **Hardcoded Hex Proliferation:** Refactor the 5,000+ inline hex declarations into standard semantic Tailwind utility tokens.
3. **Sub-12px Micro-Typography:** Enforce an absolute minimum font size of 12px for metadata and 14px for body text across all components.
4. **Structural Emojis:** Replace all inline Unicode emojis with Lucide SVG line icons.

---

## 5. Audit Metadata & Verification

- **Audit Execution:** Pure Inspection & Static Analysis
- **Code Modifications:** 0 Files Changed
- **Dependencies Affected:** None
- **Cross-Reference Documents:**
  - Detailed Issues & Line Numbers: `AI_SLOP_FINDINGS.md` & `UNSLOP_FINDINGS.md`
  - Design Tokens & Systems Analysis: `DESIGN_SYSTEM_AUDIT.md`
  - Implementation Roadmap: `UI_IMPROVEMENT_ROADMAP.md` & `UNSLOP_RECOMMENDATIONS.md`

