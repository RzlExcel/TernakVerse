---
trigger: always_on
description: "Curated, verified lessons for this workspace (platform, project, tooling), promoted from .agents/memory/lessons.md. Owner: the scribe (LEARN phase)."
---
# Curated lessons

Promoted from `.agents/memory/lessons.md` (helpful >= 2 and harmful 0, or a verified high-severity fact). Keep this file at most 4,500 B. Only the scribe changes it (LEARN phase, via `/reflect`).

## Platform (Antigravity)
- None recorded yet.

## Project
- Define new CSS variables and Tailwind keys additively alongside legacy tokens when evolving design systems, preventing regressions in existing component styles and test assertions. (L-0004)
- Check pg_available_extensions and fallback to jsonb or text when introducing vector columns, preserving SQLite test suite and non-vector PostgreSQL compatibility. (L-0069)
- Sanitize SSE streaming chunks in real time or redact at ingestion boundaries, because deferred sanitization after generation leaves streamed tokens unmasked to clients. (L-0071)
- In Laravel 12 bootstrap/app.php withMiddleware, check app()->bound('config') before reading config() to prevent fatal Target class [config] does not exist errors. (L-0073)
- Exempt Super Admin and auth routes when attaching maintenance and firewall middleware, preventing operator lockout during emergency maintenance. (L-0067)
- Use DatabaseTransactions and dynamic email generators in Eloquent factory tests against PostgreSQL to prevent duplicate key constraint violations on repeated runs. (L-0072)
- Wrap CSRF tokens in Inertia::always() and sync to document meta on navigation, preventing 419 errors from client navigation skipping head reloads and raw encrypted XSRF cookie mismatches. (L-0091)
- Verify SQL, Eloquent, and PostGIS column identifiers, constraint casing, and spatial casts directly against existing migrations before writing specs or schema docs. (L-0033)
- Audit static ES dataset imports and fallback arrays alongside runtime sanitization for Zero Data Leakage, because Vite compiles imported TS/JS datasets into public bundles. (L-0152)

## Tooling (this machine)
- Explicitly bind server.host to '127.0.0.1' in vite.config.ts on Windows, because default IPv6 loopback ([::1]) causes connection timeouts and asset loading freezes. (L-0049)
- Isolate heavy vendor libraries (Leaflet, Lucide, Inertia) using manualChunks and dynamic imports in Vite to avoid bundle size warnings and keep reactive sync intact. (L-0074)
- Start Laragon PostgreSQL via detached Node pg_ctl (stdio ignore) and poll pg_isready.exe, because postgres.exe inherits PowerShell pipes and pg_ctl status returns 0 in recovery. (L-0153)

## User preferences
- None recorded yet.
