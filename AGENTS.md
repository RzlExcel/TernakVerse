# Project facts: TernakVerse

Facts about this repository, checked 2026-12-17.

## Stack
- Laravel 12 (laravel/framework ^12.0), PHP 8.2+
- Inertia.js v2 (@inertiajs/vue3 ^2.0.3), Vue 3 (^3.5.13)
- Tailwind CSS 3.4 (^3.4.1), Vite 6 (^6.0.3), TypeScript 5.2
- Package manager: npm and composer (package-lock.json, composer.lock)
- Map: Leaflet (^1.9.4) for satellite/hybrid WebGIS, inline SVG vector map

## Layout
- `app/` - Laravel backend: Controllers, Middleware, Models, Requests, Services
- `app/Services/Chatbot/` - RAG + ReAct function calling, multi-engine LLM adapter
- `resources/js/` - Frontend: Pages (Public, Internal, Admin, Dinas, auth), components
- `resources/js/components/ternakverse/` - WebGIS components, ChatbotDrawer, VetaLogo
- `resources/css/app.css` - Stylesheet with Forest Intelligence GIS tokens & dark mode
- `config/chatbot.php` - Multi-engine LLM provider, embedding, and vector search
- `routes/` - `web.php` (views, admin), `public.php` (WebGIS public, Puskeswan CS), `internal.php` (internal API & RBAC), `api.php` (chatbot), `auth.php`, `settings.php`
- `tests/` - Feature tests (`UiUxTransformationVerificationTest.php`, `Chatbot/`)
- `storage/`, `vendor/`, `node_modules/`, `.agents/` - Runtime, dependencies, kit

## Commands (repo root, one per call)
- Install: `composer install` and `npm install`
- Dev / run: `npm run dev` and `php artisan serve`
- Build: `npm run build`
- Typecheck: `npm run types:check`
- Ingest knowledge: `php artisan ternakverse:ingest-knowledge {path?}`
- Test: `php artisan test`
- Everything: `node .agents/scripts/verify.mjs`

## Conventions & Gotchas
- Dark GIS Command Center: portal shells use `h-screen overflow-hidden` upgraded via scoped `@supports (height: 100dvh)` (`height: 100dvh`) with `flex-1 min-h-0` on main/map containers (replacing legacy `h-[calc(100vh-56px)]`) to avoid mobile browser bar clipping and double scrollbars
- GeoJSON layers: semi-transparent choropleth (0.45-0.55 opacity, #00B98B outline, weight 3.5) preserves terrain
- Additive design tokens: variables in `tailwind.config.js` and `app.css` coexist with legacy tokens
- Inertia assertions: pass `false` as second argument (`$page->component('Public/Portal', false)`)
- Session persistence: `HandleInertiaRequests` resolves `Auth` + `authenticated_user_id` session fallback; server Inertia `auth.user` props are single source of truth (legacy `localStorage` identity keys cleared)
- Database seeding: guard pgsql DDL with `DB::getDriverName() === 'pgsql'` for SQLite test compatibility
- Vite on Windows: bind `server.host` to '127.0.0.1' in `vite.config.ts` to avoid IPv6 loopback timeouts
- Multi-role RBAC: 4 canonical levels (`superadmin`, `admin`, `staff` read-only+export, `publik` guest) seeded via 4 accounts in `UserRoleSeeder`; `EnsureUserRole` handles role hierarchy (+ legacy `admin_dinas`/`stakeholder` aliases) and `EnsurePermission` enforces permission slugs
- Analytics performance: Dinas aggregations cached 300s via `Cache::remember`; filter updates use Inertia partial reloads (`only: [...]`)
- Survey sync: `POST /admin/api/survey-quarterly` upserts populasi_ternak and kasus_penyakit (optional `desa_id` scoping preserves `luas_hmt_ha`; `$count >= 0` allows zero resets); `GET /admin/api/survey-quarterly/desa` provides per-desa lookup/prefill
- Governance: /admin/api/governance endpoints require superadmin and CheckIpAccessAndMaintenance; maintenance bypasses Super Admin & auth routes
- Brand vector scaling: Veta SVG uses viewBox '120 250 840 580' cropped to visible bounds, avoiding shrunken renders in favicons and badges
- Chatbot tool calls: Gemini formatter propagates thoughtSignature across peer calls; clone query builders before selectRaw aggregates
- Chatbot domain adaptation: regex word boundaries `\b` isolate root keywords from host words; optional tool parameters omit 'required' in schemas for county queries
- Inertia CSRF sync: share token via `Inertia::always(fn () => csrf_token())` in `HandleInertiaRequests` and sync to meta in `router.on('navigate')` to prevent 419 errors after login
- Puskeswan & CS module: `Puskeswan` (renamed from `Poskeswan`) and `PuskeswanCsContact` (`/admin/api/puskeswan-cs` Super Admin CRUD, `/puskeswan-cs` public endpoint) provide live facility CS contacts for VETA chatbot
- Opaque internal portal: `config/portal.php` (`PORTAL_OPAQUE_PREFIX` default `p/tv-8f4a2c`, `PORTAL_HIDE_LEGACY_PATHS`, `PORTAL_STAFF_SUBDOMAIN`, shared via `portal_urls` Inertia prop), `StealthLoginModal` (`Ctrl+Shift+L` / triple-click VETA logo), and `php artisan ternakverse:rotate-production-passwords`
- RBAC catalog & Puskeswan seed: `PermissionService` defines 39 permissions across 10 modules, and `PuskeswanCsContactSeeder` seeds the 5 active Banyumas Puskeswan CS units
- DinasAnalyticsService: canonical production KPI uses `telur_butir` (with `daging_kg`, `susu_liter`); `getActiveThematicIntervals()` caches 5-tier intervals under `gis_thematic_intervals` (300s), and `DinasAnalyticsService::invalidateDashboardCaches()` clears `STATIC_CACHE_KEYS` (including `gis_thematic_intervals`, `public_peta_kualitatif_v1`) & parameterized dashboard caches without `Cache::tags()`
- Public qualitative GIS: `GET /api/v1/public/peta-kualitatif` (cached 300s as `public_peta_kualitatif_v1`) returns qualitative kecamatan/desa tiers, `thematic_intervals` numeric bounds, EWS thresholds, and `ayam_petelur`/`ayam_telur` aliases; keep `desa.zona` in `'merah' | 'kuning' | 'hijau'` for `getDesaStatus()` and guard static ES dataset imports in public Vite bundles
- CarryingCapacityService: `getPolicyFactors()` resolves dynamic ST & HMT policies via `SystemGovernanceService` (`app()->make()` fallback when unbound); `calculateKecamatan()`/`calculateKabupaten()` check `luas_hmt_ha !== null` so explicit `luas_hmt_ha = 0` is preserved instead of falling back to `100.0`
- Audit log filtering: `AdminAuditLogController::index` (Inertia, up to 2 `*` wildcards in `action`) and `SystemGovernanceController::indexAuditLogs` (API) validate filter params before queries, accept `module` or `table_name`, and escape `LIKE` patterns (`ESCAPE '!'`); `GET /api/v1/internal/admin/audit-logs` clamps `?per_page` to `1..100` (default `50`) with `user:id,nama,email` eager-loading
- Admin portal & governance caching: `AdminPortal.vue` caches up to 4 visited tabs with `<KeepAlive :max="4">` (rendering async `AdminCreateTab` outside `KeepAlive`), and `AdminGovernanceTab` lazily loads subtabs via `loadedSubTabs`
