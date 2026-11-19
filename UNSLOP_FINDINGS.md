# UNSLOP FINDINGS — DETAILED AI SLOP & UI/UX AUDIT CATALOG
## TernakVerse WebGIS Peternakan Kabupaten Banyumas

> **Audit Framework:** Heydamir Unslop Methodology (`signs.md` inspection checklist)  
> **Target Scope:** All accessible Vue pages, components, stylesheets, and design tokens  
> **Severity Rubric:**  
> - **Critical:** Severe visual defect, broken functionality, WCAG accessibility failure, or overt AI hallucination.  
> - **High:** Glaring AI slop tell, major design inconsistency, or significant cognitive friction.  
> - **Medium:** Noticeable styling defect, token bypass, or redundant visual decoration.  
> - **Low:** Subtle polish defect, micro-spacing variance, or minor wording flaw.  

---

## 1. Summary of Identified Issues

| Issue ID | Severity | Category | Component / Page Reference | Primary Tell / Problem |
| :--- | :---: | :--- | :--- | :--- |
| **SLOP-001** | **High** | Surfaces & Motion | `ChatbotDrawer.vue:733` | Glowing pulsing status indicator (`shadow-[0_0_8px_...] animate-pulse`) |
| **SLOP-002** | **High** | Visuals & Motion | `ChatbotDrawer.vue:773` | Decorative ambient background blur orb (`blur-xl scale-150 animate-pulse`) |
| **SLOP-003** | **Medium** | Icons & Visuals | `ChatbotDrawer.vue:17, 716, 719, 843, 982` | Indiscriminate AI Sparkle icon (`Sparkles`) & continuous `animate-ping` |
| **SLOP-004** | **High** | Icons & Components | `AdminRbacTab.vue:553, 556, 1462` | Structural Unicode emojis (🔒, ⚠️) in enterprise policy labels |
| **SLOP-005** | **Medium** | Icons & Copy | `ChatbotDrawer.vue:800, 811, 822` | Unicode emojis (📊, 🩺, 📍) in quick suggestion chips |
| **SLOP-006** | **Critical** | Typography | 25+ Components across `resources/js/` | 516+ occurrences of sub-12px micro-text (`text-[9px]`, `text-[10px]`, `text-[11px]`) |
| **SLOP-007** | **Critical** | Color & Design Tokens | Whole Frontend (760+ in `text-[#171B17]`, etc.) | 5,000+ hardcoded arbitrary Tailwind hex classes bypassing design tokens |
| **SLOP-008** | **High** | Color System | `tailwind.config.js:30-175`, `app.css:12-149` | 4 conflicting historical color palettes simultaneously active |
| **SLOP-009** | **Medium** | Surfaces & Color | `AdminWebGisTab.vue:110`, `WebGisMap.vue:169` | Unnecessary multi-stop gradient fills on administrative container headers |
| **SLOP-010** | **Medium** | Surfaces & Layout | `Portal.vue:206`, `DinasPortal.vue:217` | Heavy glassmorphism (`backdrop-blur-md`, `backdrop-blur-2xl`) over satellite tiles |
| **SLOP-011** | **Medium** | Layout & Sizing | `WebGisHeader.vue:59`, `Portal.vue:160` | Arbitrary fixed widths (`w-[360px]`, `w-[1160px]`, `w-[1600px]`, `w-[280px]`) |
| **SLOP-012** | **Medium** | Components & Radius | `DesignRuleInspector.vue:16`, `Login.vue:65` | Nested radius math failure (`rounded-2xl` wrapping `rounded-xl` with 4px gap) |
| **SLOP-013** | **High** | UX & Routing | `routes/web.php:67-69` | GET `/login` 302 redirects to `/internal/login`, breaking auth test contract |
| **SLOP-014** | **Low** | Copywriting | `ChatbotDrawer.vue:59` | Wordy, self-aggrandizing AI assistant welcome copy with bold hype text |
| **SLOP-015** | **Medium** | Visuals & Meta | `DesignRuleInspector.vue:81-84` | Mock "100% Kepatuhan aturan" badge masking real token sprawl |
| **SLOP-016** | **Medium** | Components & Buttons | `AdminDashboardTab.vue:75`, `app.css:179-247` | Conflicting button implementations (raw Tailwind classes vs `.btn-primary-tactile`) |
| **SLOP-017** | **Medium** | UX & Accessibility | `LeafletWebGisMap.vue:19` | Missing visible keyboard `:focus-visible` styling on custom Leaflet overlay controls |
| **SLOP-018** | **Low** | Layout & Rhythm | `Welcome.vue:87-105` | Redundant Quick Launcher Strip duplicating header navigation functionality |

---

## 2. Deep-Dive Issue Catalog

---

### SLOP-001: Glowing Pulsing Status Indicator
- **Category:** Surfaces & Motion
- **Affected File:** `resources/js/components/ternakverse/ChatbotDrawer.vue:733`
- **Technical Evidence:**
  ```html
  <div class="w-2 h-2 rounded-full bg-emerald-400 shadow-[0_0_8px_rgba(52,211,153,0.8)] animate-pulse"></div>
  ```
- **Why It Is Problematic:**  
  This is the hallmark tell of generic AI-generated interfaces ("vibecoding"). A radial colored neon glow (`shadow-[0_0_8px_...]`) paired with an infinite breathing animation (`animate-pulse`) draws constant peripheral eye attention without conveying an actionable emergency. The Unslop framework explicitly forbids colored glows and breathing pulses for ambient status indicators.
- **Severity:** High
- **Recommended Improvement:**  
  Replace with a flat, static status dot using the semantic neutral/emerald token without radial shadows:
  ```html
  <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
  ```
- **Expected Impact:** Removes artificial neon distraction; restores professional municipal software authority.

---

### SLOP-002: Ambient Background Blur Orb & Scale Animation
- **Category:** Visuals & Motion
- **Affected File:** `resources/js/components/ternakverse/ChatbotDrawer.vue:773-774`
- **Technical Evidence:**
  ```html
  <div class="absolute inset-0 rounded-full bg-emerald-500/10 blur-xl scale-150 animate-pulse"></div>
  <div class="w-16 h-16 rounded-2xl bg-gradient-to-b from-[#16211A] to-[#0E1511] border border-emerald-500/30 flex items-center justify-center shadow-2xl relative group">
  ```
- **Why It Is Problematic:**  
  Placing a blurry, scaling, pulsing colored orb behind an avatar is a classic template filler used when designers don't have real domain content. It consumes GPU composition cycles, triggers frame drops on lower-end government laptops, and signals AI-generated decorative filler.
- **Severity:** High
- **Recommended Improvement:**  
  Remove the background blur element completely. Render a clean, crisp municipal badge or veterinary vector glyph in a solid raised container without gradients or infinite animations.
- **Expected Impact:** Cleaner layout, zero idle GPU overhead, eliminates consumer-grade AI gimmicks.

---

### SLOP-003: Overused AI Sparkle Icons and Continuous Ping Animation
- **Category:** Icons & Visuals
- **Affected File:** `resources/js/components/ternakverse/ChatbotDrawer.vue:17, 716, 719, 843, 982`
- **Technical Evidence:**
  ```html
  <Sparkles class="w-5 h-5 transition-transform duration-200 text-emerald-400 group-hover:rotate-12" />
  <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
  <Sparkles v-if="msg.role === 'assistant'" class="w-3.5 h-3.5" />
  <Sparkles class="w-2.5 h-2.5 text-emerald-400" />
  ```
- **Why It Is Problematic:**  
  The 4-pointed sparkle icon (`✨` / `Sparkles`) has become the universal badge of low-effort AI slop. In TernakVerse, it is applied to the floating launcher button, rotated on hover, stamped on every assistant response message, and embedded into model badge pills. The continuous `animate-ping` effect on the launcher button creates false urgency (resembling an incoming missile or critical emergency alert) for an optional helper drawer.
- **Severity:** Medium
- **Recommended Improvement:**  
  Replace `Sparkles` with a purposeful communication icon (`MessageSquareText` or `Bot`). Remove `animate-ping`. If an unread message arrives, use a static 1.5px border highlight or a quiet neutral count badge.
- **Expected Impact:** Removes the "AI hype" aesthetic; prevents operator visual fatigue.

---

### SLOP-004: Structural Unicode Emojis in Enterprise Administrative Tables
- **Category:** Icons & Components
- **Affected File:** `resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue:553, 556, 1462`
- **Technical Evidence:**
  ```typescript
  return { label: '🔒 Wajib Sistem', isAmber: false };
  return { label: '🔒 Terkunci (Read-Only Policy)', isAmber: true };
  ```
  ```html
  {{ hasUnsavedChanges ? '⚠️ Terdapat perubahan izin yang belum disimpan ke database sistem.' : 'Konfigurasi tersimpan' }}
  ```
- **Why It Is Problematic:**  
  Emojis (🔒, ⚠️) render differently on every operating system: a brightly colored cartoon lock on iOS, a flat yellow padlock on Android, and a jagged bitmap on older Windows installations. The Unslop methodology dictates: "Every emoji used as an icon or as decoration in a label becomes a line icon from one set."
- **Severity:** High
- **Recommended Improvement:**  
  Replace emojis with Lucide Vue icons (`Lock`, `AlertTriangle`) sized at 14px or 16px with `stroke-[1.5]` to match the rest of the application icon set.
- **Expected Impact:** Platform-independent visual consistency; institutional credibility.

---

### SLOP-005: Unicode Emojis in Chatbot Quick Suggestion Chips
- **Category:** Icons & Copy
- **Affected File:** `resources/js/components/ternakverse/ChatbotDrawer.vue:800, 811, 822`
- **Technical Evidence:**
  ```html
  <span class="text-emerald-400/80 text-[11px]">📊</span>
  <span class="text-emerald-400/80 text-[11px]">🩺</span>
  <span class="text-emerald-400/80 text-[11px]">📍</span>
  ```
- **Why It Is Problematic:**  
  Using emojis as category prefixes inside chips (Chart, Stethoscope, Pin) breaks alignment because emoji glyphs have irregular bounding box metrics compared to vector icons.
- **Severity:** Medium
- **Recommended Improvement:**  
  Use Lucide icons (`BarChart3`, `Stethoscope`, `MapPin`) rendered at 12×12px inside fixed-width icon wrappers, or remove category icons entirely so the chip label leads cleanly.
- **Expected Impact:** Consistent horizontal optical baseline; aligned text labels.

---

### SLOP-006: Proliferation of Sub-12px Micro-Typography (< 12px)
- **Category:** Typography & Accessibility
- **Affected Files:** 25+ files across `resources/js/components/ternakverse/` and `resources/js/Pages/`
- **Technical Evidence:**
  - `text-[11px]`: **268 occurrences** (e.g. `WebGisHeader.vue:59`, `MapSidebar.vue:575`, `AdminCreateTab.vue:227`)
  - `text-[10px]`: **220 occurrences** (e.g. `SelectedRegionPanel.vue:379`, `AdminKpiCards.vue:296`, `AdminTopBar.vue:306`)
  - `text-[9px]`: **28 occurrences** (e.g. `ChatbotDrawer.vue:736`)
  - Total instances below 12px: **516 occurrences**.
- **Why It Is Problematic:**  
  Text smaller than 12px is considered illegible under modern web accessibility guidelines (WCAG 2.2 AA). On standard field laptops, government monitors, and mobile displays, 9px and 10px text forces users to squint or zoom. Furthermore, small text in TernakVerse is frequently combined with muted gray colors (`text-[#737B71]`, `text-[#6E776D]`), causing contrast ratios to drop below 3:1.
- **Severity:** Critical
- **Recommended Improvement:**  
  Enforce the Unslop type scale:
  - Absolute minimum for metadata/badges: `12px` (`text-xs`).
  - Minimum for captions/secondary text: `13px`–`14px`.
  - Minimum for body text: `14px`–`15px`.
  - Discard all `text-[9px]`, `text-[10px]`, and `text-[11px]` utility overrides.
- **Expected Impact:** Immediate, dramatic boost in readability and accessibility across all user personas.

---

### SLOP-007: Proliferation of Hardcoded Arbitrary Tailwind Hex Classes
- **Category:** Color & Design Tokens
- **Affected Files:** Every single Vue component in `resources/js/`
- **Technical Evidence:**
  - `text-[#171B17]`: 760 instances
  - `border-[#E0E4DD]`: 686 instances
  - `text-[#F5F5F5]`: 682 instances
  - `border-[#1E1E1E]`: 635 instances
  - `bg-[#181818]`: 496 instances
  - `text-[#B3B3B3]`: 412 instances
  - `bg-[#F4F5F2]`: 299 instances
  - `text-[#00D084]`: 293 instances
  - `text-[#858585]`: 280 instances
  - `text-[#737B71]`: 248 instances
  - Total hardcoded hex declarations: **Over 5,000 instances**.
- **Why It Is Problematic:**  
  Developers wrote arbitrary hex classes directly in Vue markup instead of referencing configured Tailwind design tokens (`bg-background`, `bg-card`, `text-primary`, `border-border`). This completely defeats the purpose of having a design token file or CSS variables. If an institutional brand color changes or light mode contrast requires tuning, 5,000 individual template strings must be updated.
- **Severity:** Critical
- **Recommended Improvement:**  
  Refactor template classes to use semantic Tailwind tokens:
  - `bg-[#090909]` / `bg-[#FFFFFF]` → `bg-background`
  - `bg-[#111111]` / `bg-[#F4F5F2]` → `bg-card`
  - `border-[#1E1E1E]` / `border-[#E0E4DD]` → `border-border`
  - `text-[#F5F5F5]` / `text-[#171B17]` → `text-foreground`
  - `text-[#B3B3B3]` / `text-[#6E776D]` → `text-muted-foreground`
- **Expected Impact:** Re-establishes a single source of truth; shrinks compiled CSS bundle; enables seamless theme refactoring.

---

### SLOP-008: Multiple Conflicting Historical Color Palettes
- **Category:** Color System Architecture
- **Affected Files:** `tailwind.config.js:30-175`, `resources/css/app.css:12-149`
- **Technical Evidence:**
  The configuration declares:
  1. *Legacy Tokens:* `bg: '#090D16'`, `panel: '#0F172A'`, `neon: '#10B981'`, `cyan: '#0EA5E9'`.
  2. *Forest Intelligence GIS:* `gis.bg: '#0B1420'`, `gis.surface: '#101D2B'`, `gis.primary: '#159B78'`.
  3. *Pure Obsidian Palette:* `obsidian.bg: '#080808'`, `obsidian.surface: '#111111'`, `color-primary: '#00D084'`.
  4. *Porcelain Light Palette:* `var(--color-bg: #FFFFFF)`, `var(--color-surface: #F4F5F2)`, `var(--color-primary: #171B17)`.
  5. *Shadcn/Radix HSL Palette:* `background: hsl(var(--background))`, `primary: hsl(var(--primary))`.
- **Why It Is Problematic:**  
  Having five overlapping color namespaces in active code leads to visual incoherence. One component uses `#090D16` (slate navy), another uses `#080808` (obsidian pitch black), and a third uses `#0B1420` (forest deep teal). This visual fragmentation reveals multiple refactoring passes that were abandoned without cleaning up legacy tokens.
- **Severity:** High
- **Recommended Improvement:**  
  Consolidate into ONE single neutral ramp with dark and light definitions (Graphite/Ink scale from Unslop tokens) and ONE primary accent (Emerald `#00D084` on dark, Charcoal `#171B17` on light).
- **Expected Impact:** Eliminates visual friction and tonal clashes across pages.

---

### SLOP-009: Unnecessary Gradient Overlays on Header Surfaces
- **Category:** Surfaces & Color
- **Affected Files:**  
  - `resources/js/components/ternakverse/admin/webgis/AdminWebGisTab.vue:110`  
  - `resources/js/components/ternakverse/WebGisMap.vue:169`
- **Technical Evidence:**
  ```html
  <div class="w-7 h-7 rounded-lg bg-gradient-to-br from-[#103F3A] to-[#0D1D30] border border-emerald-500/40 ...">
  <div class="p-4 sm:p-5 pb-2 z-10 bg-gradient-to-b from-[#090D16] via-[#090D16]/90 to-transparent ...">
  ```
- **Why It Is Problematic:**  
  Multi-hue gradients (`from-[#103F3A] to-[#0D1D30]`) on small icon boxes and chrome headers violate the core Unslop rule: "Chrome stays neutral. Gradients are allowed only as a small tone shift inside one neutral. Never from one hue to another."
- **Severity:** Medium
- **Recommended Improvement:**  
  Use solid raised surfaces with a crisp 1px hairline border (`border-border`) at 8% opacity.
- **Expected Impact:** Cleaner chrome; removes cheap gradient sheen.

---

### SLOP-010: Excessive Backdrop Blur Glassmorphism over Satellite Tiles
- **Category:** Surfaces & Layout
- **Affected Files:** `Portal.vue:206`, `DinasPortal.vue:217`, `ChatbotDrawer.vue:728`
- **Technical Evidence:**
  ```html
  class="... shadow-xl backdrop-blur-md cursor-pointer transition-colors"
  class="... backdrop-blur-2xl animate-in zoom-in-95 duration-150 select-none ring-1 ring-white/[0.03]"
  ```
- **Why It Is Problematic:**  
  Applying heavy backdrop blurs (`backdrop-blur-md`, `backdrop-blur-2xl`) directly over dynamic, actively panning Leaflet satellite tile layers forces the browser compositor to continuously recalculate multi-pass Gaussian blurs on every map pan and zoom event. This causes noticeable micro-stuttering on integrated GPUs.
- **Severity:** Medium
- **Recommended Improvement:**  
  Replace semi-transparent glass with solid, opaque raised surfaces (`bg-surface-raised` or `bg-[#111111]` with a 1px solid hairline). Solid surfaces do not trigger continuous GPU blur re-renders.
- **Expected Impact:** Smoother map panning (60fps); sharper text contrast.

---

### SLOP-011: Arbitrary Hardcoded Container Sizing
- **Category:** Layout & Sizing
- **Affected Files:** `WebGisHeader.vue:59`, `Portal.vue:160`, `AdminPortal.vue:57`
- **Technical Evidence:**
  - `w-[360px]` (Sidebar)
  - `w-[1160px]` (Admin Container)
  - `w-[1600px]` (Dinas Container)
  - `w-[280px]` (Subtitle max-width)
  - `h-[380px]` (Mini-map height)
- **Why It Is Problematic:**  
  Arbitrary bracket sizing breaks standard responsive grid systems. The Admin portal abruptly caps at 1160px, while the Dinas dashboard abruptly caps at 1600px, causing the navigation layout to feel like two completely different applications.
- **Severity:** Medium
- **Recommended Improvement:**  
  Standardize on standard Tailwind max-width scales (`max-w-7xl` or fluid `max-w-screen-2xl`) across both internal portals.
- **Expected Impact:** Unified horizontal alignment and visual consistency between roles.

---

### SLOP-012: Nested Radius Math Violations
- **Category:** Components & Details
- **Affected Files:** `DesignRuleInspector.vue:16`, `Login.vue:65, 80`
- **Technical Evidence:**
  - Parent container: `rounded-2xl` (16px) with `p-6`.
  - Child elements: `rounded-xl` (12px) or `rounded-lg` (8px).
- **Why It Is Problematic:**  
  The Unslop geometric rule for nested radius states: `inner_radius = outer_radius - padding`. When a card with 24px padding (`p-6`) has an outer radius of 16px (`rounded-2xl`), its inner elements should have a radius of at most 4px to 8px, not 12px. Unmatched nested radii create concentric corner distortion (the "clashing bubbles" effect).
- **Severity:** Medium
- **Recommended Improvement:**  
  Calibrate radius tokens: Panels `14px-16px`, Cards `10px-12px`, Inner controls/buttons `6px-8px`.
- **Expected Impact:** Geometrically harmonious corners and borders.

---

### SLOP-013: Authentication Route Redirect Test Contract Mismatch
- **Category:** UX & Architecture
- **Affected File:** `routes/web.php:67-69`
- **Technical Evidence:**
  ```php
  Route::get('/login', function () {
      return redirect()->route('internal.login');
  })->name('login');
  ```
  Test failure in `UiUxTransformationVerificationTest.php:57`:
  ```
  Expected response status code [200] but received 302.
  Failed asserting that 302 is identical to 200.
  ```
- **Why It Is Problematic:**  
  The application has two separate login interfaces: `resources/js/Pages/auth/Login.vue` (Laravel standard auth) and `resources/js/Pages/Internal/Login.vue` (custom role-based portal login). Redirecting `/login` breaks test suite expectations and creates user confusion when bookmarks point to `/login`.
- **Severity:** High
- **Recommended Improvement:**  
  Align route handling so the designated authentication entrypoint consistently renders its Inertia view without intermediate redirect loops, or update the test contract to assert the redirected route explicitly.
- **Expected Impact:** Green test suite; predictable authentication navigation.

---

### SLOP-014: Wordy, Hype-Filled AI Chatbot Welcome Message
- **Category:** Copywriting
- **Affected File:** `resources/js/components/ternakverse/ChatbotDrawer.vue:59`
- **Technical Evidence:**
  ```typescript
  content: 'Halo! Saya **TERNAKVERSE AI**, asisten kecerdasan spasial dan kesehatan ternak Kabupaten Banyumas.\n\nSaya siap membantu Anda menganalisis zonasi PMK, populasi ternak, triage klinis, dan fasilitas peternakan resmi.'
  ```
- **Why It Is Problematic:**  
  The Unslop copywriting pass warns against greeting headlines, self-referential AI hype, and excessive bolding (`**TERNAKVERSE AI**`). In professional field software, assistant tools should state their operational scope plainly without shouting or introducing themselves like a novelty character.
- **Severity:** Low
- **Recommended Improvement:**  
  Shorten to a plain, quiet operational greeting:
  ```text
  Asisten data spasial dan kesehatan hewan TernakVerse. Pilih topik cepat di bawah atau ketik nomor pertanyaan.
  ```
- **Expected Impact:** Direct, professional, non-condescending interface voice.

---

### SLOP-015: Artificial 100% Design Compliance Badge
- **Category:** Visuals & Meta
- **Affected File:** `resources/js/components/ternakverse/DesignRuleInspector.vue:81-84`
- **Technical Evidence:**
  ```html
  <div class="text-xs font-bold text-[#171B17] dark:text-[#F5F5F5] tabular-nums">12/12 Terverifikasi</div>
  <div class="text-[11px] text-[#6E776D] dark:text-[#B3B3B3] tabular-nums">Kepatuhan aturan 100%</div>
  ```
- **Why It Is Problematic:**  
  The inspector displays a hardcoded "12/12 Terverifikasi — Kepatuhan aturan 100%" badge, while in reality the codebase contains over 5,000 hardcoded hex violations, 516 sub-12px micro-text instances, and glowing pulse animations. Fake compliance badges create a false sense of polish that masks serious architectural debt.
- **Severity:** Medium
- **Recommended Improvement:**  
  Connect the inspector to automated linter scripts (e.g. stylelint / vue-tsc) to display genuine verification status, or replace the claim with a neutral title ("Spesifikasi Komponen").
- **Expected Impact:** Honest design documentation.

---

### SLOP-016: Inconsistent Button Craft Across Modules
- **Category:** Components & States
- **Affected Files:** `app.css:179-247`, `AdminDashboardTab.vue:75`, `MapSidebar.vue:150`
- **Technical Evidence:**
  Some buttons use the carefully calibrated tactile utility:
  ```html
  <button class="btn-primary-tactile">Simpan</button>
  ```
  While dozens of sibling buttons use ad-hoc inline classes:
  ```html
  <button class="h-10 px-3.5 rounded-xl bg-[#00D084] hover:bg-[#00B975] text-[#090909] font-bold text-xs flex items-center gap-1.5 transition-colors shadow-xs">
  ```
- **Why It Is Problematic:**  
  Having two competing ways to style buttons means buttons on different tabs have different heights (36px vs 40px vs 44px), different font weights, and different active feedback (one depresses by 1px, the other doesn't move).
- **Severity:** Medium
- **Recommended Improvement:**  
  Enforce `.btn-primary-tactile` and `.btn-secondary-tactile` across all interactive buttons.
- **Expected Impact:** Consistent button height, touch target, and tactile feedback.

---

### SLOP-017: Missing Visible Keyboard Focus States on Map Controls
- **Category:** UX & Accessibility
- **Affected File:** `resources/js/components/ternakverse/LeafletWebGisMap.vue:19`
- **Technical Evidence:**
  Custom zoom in/out, basemap switchers, and layer checkboxes lack explicit `:focus-visible` styling with contrast rings.
- **Why It Is Problematic:**  
  Power users and mobility-impaired operators navigating via `Tab` key cannot see which map overlay button is currently focused. WCAG 2.2 AA Criterion 2.4.7 requires a visible focus indicator with at least 3:1 contrast against adjacent colors.
- **Severity:** Medium
- **Recommended Improvement:**  
  Add `focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2` to all interactive map overlay buttons.
- **Expected Impact:** Keyboard accessibility compliance.

---

### SLOP-018: Redundant Navigation Strip on Landing Page
- **Category:** Layout & Rhythm
- **Affected File:** `resources/js/Pages/Welcome.vue:87-105`
- **Technical Evidence:**
  ```html
  <!-- 2. QUICK LAUNCHER STRIP (Direct Links to Dedicated Standalone Portals) -->
  <div class="border-b border-[#1E1E1E] bg-[#111111] px-4 md:px-6 py-2 shrink-0">
  ```
- **Why It Is Problematic:**  
  `Welcome.vue` renders a full navbar, and immediately beneath it renders a secondary horizontal banner with identical links to the Public Portal, Dinas Portal, and Admin Portal. This wastes 48px of vertical viewport height on redundant navigation.
- **Severity:** Low
- **Recommended Improvement:**  
  Consolidate navigation into the primary top header.
- **Expected Impact:** Frees up vertical real estate for map rendering.

