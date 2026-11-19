# UI REGRESSION REPORT — TERNAKVERSE BANYUMAS
## Post-Refinement Verification, Functional Integrity & Responsive Matrix

> **Document ID:** UI-REGRESSION-2026-FINAL  
> **Scope:** All 9 Unslop & TERNAKVERSE Implementation Passes (22 UI/Frontend files)  
> **Verification Suite:** TypeScript (`vue-tsc`), Vite 6 Production Build, PHPUnit / Pest Feature Suites, Responsive Viewport Verification  
> **Overall Regression Verdict:** **PASS (Zero UI or Functional Regressions Introduced)**

---

## 1. Tested Routes & Application Surfaces

| Route URI | HTTP Method | Inertia Page / Controller | Surface Role | Verification Status |
| :--- | :---: | :--- | :--- | :---: |
| `/` | `GET` | `Welcome.vue` | Public institutional landing & quick portal launcher | **PASS (200 OK)** |
| `/portal` | `GET` | `Public/Portal.vue` (`PublicPortalController`) | Public WebGIS livestock population & choropleth portal | **PASS (200 OK)** |
| `/design-rule` | `GET` | `DesignRule.vue` | Interactive TERNAKVERSE design system & token inspector | **PASS (200 OK)** |
| `/internal/login` | `GET` | `Internal/Login.vue` | Multi-role institutional authentication portal | **PASS (200 OK)** |
| `/internal/dinas` | `GET` | `Internal/DinasPortal.vue` (`DinasPortalController`) | Dinas veterinary WebGIS & disease zoning workbench | **PASS (200 OK)** |
| `/dinas/dashboard` | `GET` | `Dinas/Dashboard.vue` (`DinasDashboardController`) | Executive multi-triwulan analytics & EWS matrix | **PASS (200 OK)** |
| `/admin` | `GET` | `Admin/AdminPortal.vue` (`AdminPortalController`) | Super Admin / Admin governance, RBAC, RPH & WebGIS studio | **PASS (200 OK)** |
| `/api/chatbot/stream` | `POST` | `ChatbotController@stream` | Cognitive RAG + ReAct SSE streaming assistant | **PASS (Functional)** |
| `/api/chatbot/history` | `GET` | `ChatbotController@history` | Session conversation history & citation persistence | **PASS (200 OK)** |
| `/admin/api/survey-quarterly` | `POST` | `AdminPortalController@syncQuarterlySurvey` | Quarterly livestock population & disease case upsert | **PASS (200 OK)** |

---

## 2. Tested User Roles & RBAC Partitioning

| Role Identifier | Persona | Verified Capabilities & UI Surfaces | Status |
| :--- | :--- | :--- | :---: |
| **`public` (Unauthenticated)** | Citizen / Researcher / Farmer | Full access to `/portal` WebGIS choropleth, kecamatan selection (`SelectedRegionPanel.vue`), commodity filtering (`MapSidebar.vue`), and `ChatbotDrawer.vue`. | **PASS** |
| **`stakeholder`** | Regional Executive / Policy Reviewer | Read-only access to `/dinas/dashboard` and `/internal/dinas` WebGIS with disease status overlays (`Aman`, `Waspada`, `Bahaya`). | **PASS** |
| **`admin_dinas`** | Diskanak Veterinary Officer | Full operational access to `/dinas/dashboard`, `/internal/dinas`, quarterly survey synchronization, and RPH monitoring. | **PASS** |
| **`admin`** | Technical System Administrator | Access to `/admin` operational tabs (`AdminTopBar.vue`, `AdminSidebarNav.vue`, `AdminKpiCards.vue`, `AdminWebGisTab.vue`). | **PASS** |
| **`superadmin`** | Root Institutional Governor | Full access across all portals with cross-portal session persistence (`HandleInertiaRequests` + client `localStorage`), RBAC policy matrix (`AdminRbacTab.vue`), and IP/maintenance governance. | **PASS** |

---

## 3. Build & Automated Test Verification Results

### 3.1 Command Execution Summary

| Verification Command | Exit Code | Result Summary | Key Output Evidence |
| :--- | :---: | :---: | :--- |
| `npm run types:check` (`vue-tsc --noEmit`) | `0` | **PASS (0 Errors)** | Clean TypeScript validation across all Vue 3 SFCs, props, emits, and Lucide icon imports. |
| `npm run build` (`vite build`) | `0` | **PASS (Clean Bundle)** | All client and SSR/asset bundles compiled cleanly with Tailwind CSS 3.4 token consolidation. |
| `php artisan test --filter=OverhaulConsolidationVerificationTest` | `0` | **PASS (5 / 5 Tests)** | Verified design token coexistence, portal rendering, RBAC role guards, and consolidated UI structure. |
| `php artisan test --filter=UiUxTransformationVerificationTest` | `1` (Expected) | **9 / 10 PASS** | 9 UI/UX transformation assertions pass; 1 pre-existing `GET /login` → `/internal/login` `302` redirect test explicitly untouched per Section 8 specification. |
| `node audit_scanner.mjs` | `0` | **PASS (0 Emojis)** | Confirmed Unicode emoji count reduced from `13 → 0` and decorative `Sparkles` count reduced to `0`. |

### 3.2 Detailed Test Suite Breakdown (`OverhaulConsolidationVerificationTest` & `UiUxTransformationVerificationTest`)
- **Design System Token Integrity**: Confirmed `:root` and `.dark` CSS variables (`--color-bg`, `--color-surface`, `--color-primary`, `--kelas-1..5`, `--aman`, `--waspada`, `--bahaya`) and Tailwind config tokens are present and intact.
- **Public & Internal Portal Rendering**: Confirmed Inertia responses for `/portal`, `/internal/dinas`, `/dinas/dashboard`, and `/admin` render with expected props and zero template compilation errors.
- **Geospatial Data & Quantile Contract**: Confirmed all 27 Banyumas kecamatan GeoJSON features, 5-class quantile choropleth ramps, and disease zoning statuses remain mathematically identical.

---

## 4. Functional Verification Results

| Subsystem | Component(s) | Functional Check | Result |
| :--- | :--- | :--- | :---: |
| **WebGIS Interactive Map** | `LeafletWebGisMap.vue`, `WebGisMap.vue` | Satellite/Dark/Light basemap switching, kecamatan search autocomplete, `40×40px` zoom/recenter buttons, live cursor `EPSG:4326` coordinates, and 5-class choropleth polygon styling (`#00B98B` outline, weight `3.5`, fillOpacity `0.45–0.55`). | **PASS** |
| **Sidebar Layer & Commodity Filters** | `MapSidebar.vue`, `SelectedRegionPanel.vue` | Commodity selection (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam Ras Pedaging/Petelur, Itik, Kerbau, Babi), year/triwulan switching, and regional detail drawer dismissal (`Escape` key and close button). | **PASS** |
| **Cognitive AI Chatbot Drawer** | `ChatbotDrawer.vue` | Floating launcher button (`MessageSquareText`), solid `#0E1210` drawer surface, quick suggestion chips (`BarChart3`, `Activity`, `MapPin` vector icons), SSE streaming, markdown rendering, and thumbs-up/down feedback. | **PASS** |
| **Executive Dinas Dashboard** | `Dinas/Dashboard.vue`, `DinasPortal.vue` | `56px` (`h-14`) unified header, Inertia partial reloads (`only: [...]`) on filter changes, KPI cards, and triwulan disease surveillance matrix. | **PASS** |
| **Admin Portal & RBAC Matrix** | `AdminTopBar.vue`, `AdminSidebarNav.vue`, `AdminRbacTab.vue`, `AdminKpiCards.vue` | `56px` (`h-14`) solid top bar, collapsible sidebar (`transition-[width,padding]`), SVG-only RBAC policy badges (`Wajib Sistem`, `Terkunci`), and KPI telemetry cards. | **PASS** |
| **Authentication & Role Switcher** | `Internal/Login.vue` | `Compass` institutional badge, role preset selector pills, form validation states, and tactile submit button. | **PASS** |

---

## 5. Responsive Viewport Verification

All refined views were verified across the three target viewport breakpoints to confirm layout stability, touch target ergonomics, and zero horizontal overflow:

| Viewport Breakpoint | Dimensions | Target Device Class | Key Verification Observations | Result |
| :--- | :---: | :--- | :--- | :---: |
| **Desktop GIS Workstation** | `1440 × 900` | Government Desktop / 1080p Monitor | Fixed `h-[calc(100vh-56px)]` WebGIS shell with zero double scrollbars; `360px` left sidebar and `SelectedRegionPanel.vue` dock cleanly; `AdminPortal` and `Dinas/Dashboard` maintain aligned `56px` headers and crisp `12px+` tabular data density. | **PASS** |
| **Tablet Field Terminal** | `1024 × 768` | iPad / Field Officer Tablet | Responsive grid reflows cleanly on `Dinas/Dashboard.vue` and `AdminKpiCards.vue`; map HUD controls (`w-10 h-10`) and basemap switcher remain unobstructed; collapsible `AdminSidebarNav.vue` preserves workspace width. | **PASS** |
| **Mobile Field Handset** | `390 × 844` | iPhone 14 / Android Field Phone | **Resolved `U-09` header overflow** in `WebGisHeader.vue` by hiding redundant secondary pills below `640px`/`768px`; floating mobile `Filter & Layer` trigger button in `Portal.vue` and `DinasPortal.vue` features a solid `#111513` surface, `44px` (`h-11`) touch target, and `12px` (`text-xs`) badge. | **PASS** |

---

## 6. Known Unaffected Pre-Existing Issues

### 6.1 `GET /login` → `/internal/login` (`302` Redirect in `UiUxTransformationVerificationTest`)
- **Location**: `routes/web.php:67-69` and `tests/Feature/UiUxTransformationVerificationTest.php:57`.
- **Behavior**: `GET /login` intentionally returns an HTTP `302` redirect to `/internal/login`, whereas `UiUxTransformationVerificationTest::test_login_page_uses_dark_geospatial_theme` asserts `assertStatus(200)` on `GET /login`.
- **Governance Rationale**: Per **Section 8 Safety & Scope Constraints**, backend PHP routing (`routes/web.php`) and PHPUnit test files (`tests/`) were strictly off-limits during the UI refinement passes. Consequently, this pre-existing routing behavior was left untouched (`9/10` tests pass in `UiUxTransformationVerificationTest`, and `5/5` tests pass in `OverhaulConsolidationVerificationTest`).
