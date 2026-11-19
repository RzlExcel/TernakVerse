# UNSLOP RECOMMENDATIONS — SYSTEMATIC REDESIGN PLAYBOOK
## The 9-Pass Unslopping Strategy for TernakVerse WebGIS

> **Framework:** Heydamir Unslop 9-Pass Redline Process  
> **Target:** TernakVerse (Laravel 12 + Inertia.js v2 + Vue 3 + Tailwind CSS 3.4)  
> **Status:** AUDIT & PLANNING ONLY (Strict Read-Only Mode — Zero Modifications Executed)  

---

## 1. The Concrete Unslop Direction

Before executing any design changes in a future implementation phase, the team must anchor all decisions in this **5-Line Direction**:

```yaml
Product:   "Sistem intelijen geospasial populasi ternak, surveilans wabah PMK/LSD, dan tata kelola RPH Kabupaten Banyumas untuk aparatur dinas dan masyarakat."
Character: "Exact, institutional, grounded, vigilant." (Tegas, terukur, terkalibrasi, tanpa gimik)
World:     "Topografi vulkanik Gunung Slamet, tanah agraris Banyumas, citra satelit telemetri, dan buku register kedokteran hewan."
Moments:   "Peta tematik kuantil 5-kelas berlatar satelit hibrida, dan matriks zonasi kewaspadaan wabah triwulanan."
Signature: "Indikator koordinat geospasial presisi (7.4560° S 109.2150° E | EPSG:4326) berpadu batang kuantil diskrit tanpa efek glow."
```

---

## 2. The Systematic 9-Pass Unslopping Action Plan

Unslopping must be performed in exact sequence across all screens. Spacing comes first because everything else reads differently once the spatial rhythm is calibrated; copy comes before type and layout; visuals and motion come last.

---

### Pass 1: Spacing & Geometry
*Rhythm, density, alignment, and 4px scale discipline.*

1. **Eliminate All Arbitrary Bracket Spacing:**
   - Search and replace all instances of arbitrary pixel padding/margins (e.g. `p-[11px]`, `m-[7px]`) with standard Tailwind 4px increments (`p-2.5`, `p-3`, `p-4`).
2. **Align Fixed Viewport Heights:**
   - Standardize all top header bars to exactly 56px (`h-14`) across Public Portal, Dinas Dashboard, and Admin Panel.
   - Standardize the main canvas calculation to `h-[calc(100vh-56px)]`.
3. **Calibrate Left Sidebar Hierarchy:**
   - In `MapSidebar.vue`: Set navigation/filter rows to 36px height with 4px gap. Place section headers 20px above their group and 8px below, establishing unmistakable visual proximity.
4. **Standardize Page Margins:**
   - Container padding: 16px on mobile (`p-4`), 24px on tablet (`p-6`), 32px on desktop (`p-8`).

---

### Pass 2: Color & Surfaces
*Neutral ramp, one accent, eliminate hue gradients and glassmorphism.*

1. **Establish One Single Neutral Ramp:**
   - **Dark Mode (Ink/Graphite Base):**
     - Base canvas: `#080808` / `#0B0E14`
     - Card / Surface: `#11141A`
     - Raised Surface: `#171B24`
     - Hairline Border: `rgba(240, 244, 250, 0.08)` (1px solid)
   - **Light Mode (Porcelain Base):**
     - Base canvas: `#FFFFFF`
     - Card / Surface: `#F4F5F2`
     - Raised Surface: `#EDEFEB`
     - Hairline Border: `rgba(23, 27, 23, 0.08)` (1px solid)
2. **Enforce One Accent in Chrome:**
   - In Dark Mode: Electric Emerald (`#00D084`) is used strictly for the primary action button, active navigation indicator, and key numerical figures.
   - In Light Mode: Charcoal (`#171B17`) with pure white text is the primary control; Emerald is reserved for positive environmental and health indicators.
3. **Strip All Gradients from Non-Visual Chrome:**
   - Remove `bg-gradient-to-br from-[#103F3A] to-[#0D1D30]` in `AdminWebGisTab.vue:110`.
   - Remove `bg-gradient-to-b` in `WebGisMap.vue:169`.
   - Surfaces must be flat and opaque.
4. **Eliminate Colored Glows and Neon Shadows:**
   - Remove `shadow-[0_0_8px_rgba(52,211,153,0.8)]` in `ChatbotDrawer.vue:733`.
   - Remove `shadow-2xl` on small badges.

---

### Pass 3: Icons & Controls
*One icon set, one stroke, zero structural emojis.*

1. **Purge All Structural Emojis:**
   - In `AdminRbacTab.vue:553, 556`: Replace `🔒 Wajib Sistem` with `<Lock class="w-3.5 h-3.5 mr-1.5" />`.
   - In `AdminRbacTab.vue:1462`: Replace `⚠️ Terdapat perubahan` with `<AlertTriangle class="w-4 h-4 mr-2 text-amber-500" />`.
   - In `ChatbotDrawer.vue:800, 811, 822`: Replace `📊`, `🩺`, `📍` with Lucide SVG vector equivalents.
2. **Standardize Icon Dimensions:**
   - Set all interface icons strictly to 16×16px (`w-4 h-4`) with a consistent `stroke-[1.5]` or `stroke-[1.75]`.
   - Ensure the icon bounding box is fixed (`w-5 flex justify-center`) so adjacent text labels align perfectly across lists.
3. **Inherit Icon Colors from Text Roles:**
   - Icons must inherit the text color of their parent (`text-muted-foreground` or `text-secondary`). Icons must never have independent decorative multi-color fills.

---

### Pass 4: Copy & Interface Voice
*Plain language, no exclamation marks, quiet institutional authority.*

1. **Rewrite Chatbot Assistant Greeting:**
   - *Current:* `"Halo! Saya **TERNAKVERSE AI**, asisten kecerdasan spasial dan kesehatan ternak Kabupaten Banyumas..."`
   - *Unslopped:* `"Asisten Informasi Peternakan & Kesehatan Hewan Banyumas. Silakan pilih topik analisis atau ajukan pertanyaan."`
2. **Remove All Exclamation Marks:**
   - Audit all validation messages, toast notifications, and modal prompts to ensure zero `!` characters exist in the interface.
3. **Contextual Page Titles:**
   - Ensure page titles reflect the active domain context rather than greetings (e.g. `"Statistik Komoditas Triwulan III 2026"`, not `"Selamat Datang Petugas!"`).
4. **Specific Comparative Metrics:**
   - Stat cards must always cite the comparison period: `"+4.2% vs Triwulan Lalu"`, never arbitrary floating percentages.

---

### Pass 5: Typography & Hierarchy
*Two weights, tabular numerals, minimum 12px font size.*

1. **Enforce the 12px Hard Minimum Rule:**
   - Perform a global refactor to replace all `text-[9px]`, `text-[10px]`, and `text-[11px]` classes with `text-xs` (12px).
   - Reserve 12px for metadata, timestamps, and compact status pills.
   - Body copy and data table cells must use 14px (`text-sm`).
2. **Weight Discipline:**
   - Restrict font weights to **400 (Regular)** for body/metadata and **500 (Medium)** for headings and buttons.
   - Eliminate `font-black` (900) and `font-extrabold` (800) in headings. Create hierarchy through size contrast, not heavy weight.
3. **Sentence Case Everywhere:**
   - Convert uppercase tracked labels (e.g. `NAVIGATION`, `EKSEKUTIF DINAS`, `SPESIFIKASI`) to clean sentence case (`Navigasi`, `Eksekutif Dinas`, `Spesifikasi`).
4. **Universal Tabular Numbers:**
   - Ensure all counters, dates, coordinates, and percentages use `font-mono tabular-nums`.

---

### Pass 6: Layout & Responsive Structure
*Spatial workspace stability and desktop proportions.*

1. **Unify Internal Portal Container Widths:**
   - Standardize `Dinas/Dashboard.vue` (`w-[1600px]`) and `AdminPortal.vue` (`w-[1160px]`) to a shared `max-w-7xl` (1280px) or `max-w-screen-2xl` (1536px) layout.
2. **Elevate Mobile GIS Experience:**
   - Replace the centered modal dialog (`Portal.vue:229`) with a modern bottom-sheet drawer (`reka-ui` or Tailwind sheet) that slides up from the viewport bottom on screens under 1024px.
3. **Preserve the Map as the Unchallenged Hero:**
   - Keep the Leaflet map occupying 100% of available viewport width and height. Do not introduce decorative cards or illustrations that compete with geographic layers.

---

### Pass 7: Details & Geometric Craft
*Nested radii, hairline borders, and tactile state feedback.*

1. **Correct Nested Radius Math:**
   - Container outer radius: `16px` (`rounded-2xl`).
   - Inner card radius: `12px` (`rounded-xl`).
   - Inner button/input radius: `8px` (`rounded-lg`).
2. **Replace Glassmorphism with Solid Raised Surfaces:**
   - Replace `backdrop-blur-md` and `backdrop-blur-2xl` on floating panels with opaque `bg-surface-raised` and a 1px solid hairline border at 8% opacity (`border-border`).
3. **Keyboard Focus Rings:**
   - Add `focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:ring-offset-2 focus-visible:outline-none` to all interactive Leaflet overlays, buttons, and form inputs.

---

### Pass 8: Visuals & Rich Moments
*One rich moment, zero decorative filler.*

1. **The Map is the Only Hero Moment:**
   - The Public Portal requires no generated 3D illustrations, no stock photography, and no floating geometric cubes. The satellite imagery combined with dynamic choropleth polygon fills is the rich moment.
2. **Eliminate Decorative Background Blobs:**
   - In `ChatbotDrawer.vue:773`: Delete the `blur-xl scale-150` pulsing orb.
3. **Crisp Veterinary Vector Imagery:**
   - When animal icons are needed, use flat single-color SVG glyphs (like the custom `CowIcon.vue`) rather than photorealistic renders.

---

### Pass 9: Motion & Animation
*Purposeful micro-transitions, zero infinite loops.*

1. **Purge Continuous Looping Animations:**
   - Remove all instances of `animate-pulse` on non-emergency status badges.
   - Remove `animate-ping` on the chatbot launcher button.
2. **Standardize Micro-Interactions:**
   - Enforce a single easing curve and duration: `transition: all 150ms cubic-bezier(0.16, 1, 0.3, 1)`.
   - Hover state: subtle surface elevation or border-color shift.
   - Active state: 1px physical downward displacement (`transform: translateY(1px)`).
3. **Respect Reduced Motion:**
   - Wrap transitions in `@media (prefers-reduced-motion: reduce)` to disable layout movements for vestibular-sensitive users.

---

## 3. Strict Execution Protocol for Future Implementation

When the user authorizes a dedicated design refinement phase:
1. Create a dedicated git branch (`refactor/unslop-ui-overhaul`).
2. Implement changes pass-by-pass following the exact order (Pass 1 through Pass 9).
3. Run the full test suite (`php artisan test`) and verify that all 10 tests pass without regression.
4. Execute `node .agents/scripts/verify.mjs` to validate TypeScript and CSS build integrity.

