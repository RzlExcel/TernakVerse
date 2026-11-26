# Audit Sistem & Rencana Perbaikan 4-Batch — TERNAKVERSE Banyumas

Dokumen ini merangkum temuan audit menyeluruh lintas empat sumbu (RBAC, hardcode global, logika bisnis, dan modul Super Admin), keputusan arsitektur terkunci, data koordinat fasilitas terverifikasi, serta rencana eksekusi 4 batch lengkap dengan *verification gate* untuk pengembang dan peninjau sistem **TERNAKVERSE Banyumas**.

- **Tanggal Audit:** 2026-11-24
- **Branch:** `BE-Dinas-Admin`
- **Knowledge Graph Baseline:** `4,553 nodes · 8,484 edges · 196 communities · 556 source files` ([`graphify-out/graph.json`](../graphify-out/graph.json))
- **Knowledge Graph Terkini (2026-11-25):** `4,866 nodes · 9,294 edges · 211 communities · 575 files` (commit `5af30bbb`, `.agents/` excluded via `.graphifyignore`, [`graphify-out/GRAPH_REPORT.md`](../graphify-out/GRAPH_REPORT.md))
- **Status Eksekusi:** **REMEDIATION COMPLETED (Batch 1-4) & VERIFIED** *(Batch 1–4 terimplementasi & terverifikasi pada kode, uji regresi, Playwright, dan PostgreSQL 14; item minor `SEC-8..10` dan `REV-5` ditangguhkan secara eksplisit)*

---

## 1. Keputusan Terkunci (Locked Decisions)

1. **Arsitektur 4 Level Akses:**
   - `superadmin` (login DB) — Kontrol penuh sistem (RBAC, Master Data, Governance, Maintenance, Backup/Restore, Audit Trail, Manajemen Akun, Manajemen CS Puskeswan).
   - `admin` (login DB) — Operasional Panel Admin Dinas (input/edit data peternakan, kasus penyakit, survei triwulan, EWS, fasilitas, ekspor laporan, evaluasi UAT, pengaturan akun pribadi). Ditolak (`HTTP 403`) pada modul eksklusif Super Admin.
   - `staff` (login DB) — Akses Portal Dinas (`/internal/dinas`, `/dinas/dashboard`), WebGIS kuantitatif, pemantauan EWS, dan unduh laporan resmi PDF/Excel. **Mutlak Read-Only + Ekspor Laporan** (ditolak `HTTP 403` pada `/internal/admin` dan seluruh operasi tulis `POST/PUT/PATCH/DELETE`).
   - `publik` (Guest — **tanpa akun / tanpa login**) — Akses `/` (Portal WebGIS Publik): peta zona risiko kualitatif beserta tahun data, lokasi fasilitas resmi, dan chatbot VETA + CS Petugas Puskeswan.

2. **Tepat 4 Akun Final (Semua Akun Lama Dihapus dari Seeder & DB):**

   | Role | Nama | Email | Peran & Cakupan Akses |
   |---|---|---|---|
   | `superadmin` | `Super Admin` | `superadmin@banyumaskab.go.id` | Kontrol Penuh Sistem |
   | `admin` | `Faiz Pratama` | `faiz.admin@banyumaskab.go.id` | Admin Operasional Dinas |
   | `staff` | `Kusbiono Jumadi Rahman` | `kusbiono.staff@banyumaskab.go.id` | Staff Dinas (Read-Only + Ekspor) |
   | `staff` | `Utami Idha Pangesti` | `utami.staff@banyumaskab.go.id` | Staff Dinas (Read-Only + Ekspor) |

3. **2 Fitur Baru Khusus Super Admin:**
   - **Manajemen Akun Pengguna:** CRUD User oleh Super Admin dengan guardrail anti-lockout diri sendiri dan perlindungan Super Admin terakhir.
   - **Manajemen Kontak CS Petugas Puskeswan:** CRUD kontak berbasis database oleh Super Admin yang tampil otomatis di drawer chatbot VETA dan prompt AI.

4. **Strategi Eksekusi:**
   - 4 Batch bertahap dengan *verification gate* di akhir tiap batch serta pembaruan Knowledge Graph ([`graphify-out/GRAPH_REPORT.md`](../graphify-out/GRAPH_REPORT.md) & [`graphify-out/graph.json`](../graphify-out/graph.json)) di Batch 4.

---

## 2. Katalog Temuan Audit Lengkap

### 2.1 RBAC (`RBAC-1` s/d `RBAC-7`)

- [x] **RBAC-1 (CRITICAL):** [`routes/internal.php:47-135`](../routes/internal.php#L47-L135), [`routes/web.php:276-316`](../routes/web.php#L276-L316), [`resources/js/components/ternakverse/admin/AdminSidebarNav.vue:69`](../resources/js/components/ternakverse/admin/AdminSidebarNav.vue#L69) — Frontend menyembunyikan tab `Master Data`, `Role & Permission`, `Tata Kelola & Keamanan`, dan `Maintenance`, tetapi backend `/admin/rbac/*`, `/admin/master-data/*`, `/admin/api/master-data`, `/admin/api/commodities/*`, `/admin/api/diseases/*`, `/admin/api/production-categories/*`, dan `/admin/api/maintenance/*` masih mengizinkan `admin` dan `admin_dinas`.
- [x] **RBAC-2 (HIGH):** [`app/Services/PermissionService.php:24-280`](../app/Services/PermissionService.php#L24-L280), [`app/Services/Chatbot/ToolExecutionService.php:197`](../app/Services/Chatbot/ToolExecutionService.php#L197) — 39 permission dinamis belum ditegakkan oleh middleware route/controller; [`ToolExecutionService.php:197`](../app/Services/Chatbot/ToolExecutionService.php#L197) memanggil `cases.view_pii` / `cases.view` yang tidak ada di katalog (`disease.view`).
- [x] **RBAC-3 (HIGH):** [`app/Http/Middleware/EnsureUserRole.php:155-170`](../app/Http/Middleware/EnsureUserRole.php#L155-L170), [`app/Models/User.php:78-91`](../app/Models/User.php#L78-L91) — Fragmentasi 5+ slug tumpang tindih (`superadmin`, `admin`, `admin_dinas`, `stakeholder`, `dinas`), belum ada role kanonis `staff`.
- [x] **RBAC-4 (HIGH):** [`resources/js/Pages/Internal/DinasPortal.vue:25-41`](../resources/js/Pages/Internal/DinasPortal.vue#L25-L41), [`resources/js/Pages/Public/Portal.vue:20-43`](../resources/js/Pages/Public/Portal.vue#L20-L43) — [`DinasPortal.vue:27`](../resources/js/Pages/Internal/DinasPortal.vue#L27) hanya mengecek `role === 'admin'` (`superadmin` & `admin_dinas` terdeteksi `'dinas'` / `Kabid Peternakan`); [`Public/Portal.vue:22`](../resources/js/Pages/Public/Portal.vue#L22) lupa mengecek `admin_dinas`.
- [x] **RBAC-5 (HIGH):** [`resources/js/Pages/Internal/Login.vue:27-43`](../resources/js/Pages/Internal/Login.vue#L27-L43), [`resources/js/composables/ternakverse/admin/useAdminPortal.ts:872-886`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L872-L886) — Racun `localStorage` (`ternakverse_role`, `ternakverse_name`) menimpa identitas akun dengan `'Satrio Wibowo'` / `'drh. Sulistyo'`.
- [x] **RBAC-6 (MEDIUM):** [`resources/js/Pages/Internal/Login.vue:7-22`](../resources/js/Pages/Internal/Login.vue#L7-L22), [`routes/web.php:80-106`](../routes/web.php#L80-L106) — Tab pilih peran manual + pre-fill email lama + auto-seed list 5 akun lama.
- [x] **RBAC-7 (MEDIUM):** [`resources/js/components/ternakverse/admin/NotificationPopover.vue:86`](../resources/js/components/ternakverse/admin/NotificationPopover.vue#L86) — Notifikasi *Master Data HMT* mengarahkan non-Super Admin ke tab `master_data`.

### 2.2 Hardcode Global (`HC-1` s/d `HC-7`)

- [x] **HC-1:** [`resources/js/composables/ternakverse/admin/useAdminPortal.ts:844-855`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L844-L855), [`resources/js/components/ternakverse/admin/AdminProfileTab.vue:22-37`](../resources/js/components/ternakverse/admin/AdminProfileTab.vue#L22-L37) — Bug Profil Admin hardcode `nama: 'Satrio'`, `nip: '19850412 201001 1 008'`, `role: 'ROLE: SUPER_ADMIN'`, `email: 'admin.diskanak@banyumaskab.go.id'`, avatar `'S'`, subjudul `"Akun Super Administrator"`.
- [x] **HC-2:** [`resources/js/composables/ternakverse/admin/useAdminPortal.ts`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L149-L152) (`:149-152, 274, 285, 521, 655, 701, 754, 817, 831`) — Hardcode aktor `'Satrio (Super Admin)'` & `'Dr. Hendra (Medik Vet)'` di `auditLogs`.
- [x] **HC-3:** [`resources/js/components/ternakverse/WebGisHeader.vue:18`](../resources/js/components/ternakverse/WebGisHeader.vue#L18), [`resources/js/components/ternakverse/admin/AdminTopBar.vue:29`](../resources/js/components/ternakverse/admin/AdminTopBar.vue#L29), [`resources/js/components/ternakverse/admin/dashboard/AdminWelcomeBanner.vue:10`](../resources/js/components/ternakverse/admin/dashboard/AdminWelcomeBanner.vue#L10), [`resources/js/Pages/Dinas/Dashboard.vue:710-719`](../resources/js/Pages/Dinas/Dashboard.vue#L710-L719) — Fallback `'Satrio Wibowo'`, `'drh. Sulistyo'`, `'admin.diskanak@banyumaskab.go.id'`.
- [x] **HC-4:** [`database/seeders/RealDataPeternakanSeeder.php:239-322`](../database/seeders/RealDataPeternakanSeeder.php#L239-L322), [`resources/js/components/ternakverse/LeafletWebGisMap.vue:978-1045`](../resources/js/components/ternakverse/LeafletWebGisMap.vue#L978-L1045), [`resources/js/composables/ternakverse/admin/useAdminPortal.ts:769-781`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L769-L781), [`resources/js/components/ternakverse/admin/AdminRphTab.vue:53`](../resources/js/components/ternakverse/admin/AdminRphTab.vue#L53), [`database/data/fasilitas/fasilitas_puskeswan_banyumas.csv`](../database/data/fasilitas/fasilitas_puskeswan_banyumas.csv), [`database/data/fasilitas/fasilitas_pasar_hewan_banyumas.csv`](../database/data/fasilitas/fasilitas_pasar_hewan_banyumas.csv) — Duplikasi 5 sumber, `Pasar Hewan Cilongok` masih ada, alamat & koordinat Puskeswan/Pasar Hewan Sokaraja salah.
- [x] **HC-5:** [`resources/js/Pages/Internal/DinasPortal.vue:143-147`](../resources/js/Pages/Internal/DinasPortal.vue#L143-L147) — KPI strip hardcode `Poskeswan: 12 Unit` & `RPH Aktif: 5 Fasilitas`.
- [x] **HC-6:** [`resources/js/components/ternakverse/admin/dashboard/AdminOperationalRow.vue:44-100`](../resources/js/components/ternakverse/admin/dashboard/AdminOperationalRow.vue#L44-L100), [`resources/js/components/ternakverse/admin/NotificationPopover.vue:54-100`](../resources/js/components/ternakverse/admin/NotificationPopover.vue#L54-L100), [`resources/js/components/ternakverse/AdminDashboard.vue:45`](../resources/js/components/ternakverse/AdminDashboard.vue#L45) — Data dummy statis & nama petugas fiktif (`Dr. Hendrat`, `Siti Aminah`, `Agus Setiawan`, `drh. Rina`, `Budi Santoso`, `14 Okt 2026`).
- [x] **HC-7:** Istilah `Poskeswan` (*case-sensitive*, 20 file di `app/`, `resources/js/`, `database/`; pencarian *case-insensitive* `poskeswan` termasuk prosa/regex dan *data key* mencakup 25 file untuk ditriase di Batch 3) + inkonsistensi nama instansi → seragamkan ke **Puskeswan** & **Dinas Pertanian Kabupaten Banyumas**.

### 2.3 Logika Bisnis (`BL-1` s/d `BL-7`)

- [x] **BL-1 (HIGH):** [`resources/js/Pages/Internal/AdminPortal.vue:160-239`](../resources/js/Pages/Internal/AdminPortal.vue#L160-L239) — `scaleKecamatan` memalsukan data 2024/2025 dengan multiplier hardcode & lupa 2025 pada mode `'all'`.
- [x] **BL-2 (HIGH):** [`resources/js/composables/ternakverse/admin/useAdminPortal.ts:748-859`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L748-L859), [`useAdminPortal.ts:200-294`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L200-L294) (`handleImportSuccess`) — 5 aksi admin (`saveProfileSettings`, `toggleRphStatus`, `recalculateZonasi`, `deleteKecamatan`, `handleImportSuccess`) hanya simulasi RAM browser.
- [x] **BL-3 (HIGH):** [`app/Http/Controllers/Internal/MasterDataManagementController.php:754-850`](../app/Http/Controllers/Internal/MasterDataManagementController.php#L754-L850) — `storeSurveyQuarterly()` mengarang `suspek * 0.3` & `sembuh * 0.1`, tidak memanggil `ZoningEngineService::recalculateZoning()`, dan memakai `Cache::flush()` global.
- [x] **BL-4 (MEDIUM):** [`app/Services/ZoningEngineService.php:66-76`](../app/Services/ZoningEngineService.php#L66-L76) vs [`resources/js/composables/ternakverse/admin/useAdminPortal.ts:260`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L260) vs [`useAdminPortal.ts:808`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L808) — 3 ambang batas EWS berbeda.
- [x] **BL-5 (MEDIUM):** [`resources/js/Pages/Public/Portal.vue:48`](../resources/js/Pages/Public/Portal.vue#L48), [`resources/js/Pages/Internal/DinasPortal.vue:45`](../resources/js/Pages/Internal/DinasPortal.vue#L45) — Menginisialisasi peta dari array statis `KECAMATAN_LIST` tanpa sinkronisasi DB.
- [x] **BL-6 (MEDIUM):** [`resources/js/components/ternakverse/LeafletWebGisMap.vue`](../resources/js/components/ternakverse/LeafletWebGisMap.vue#L531) (`:531, 687-694, 1331-1353`) — Kontras tooltip Mode Terang rusak (inline teks putih di atas `#FFFFFF`) & tahun kasus penyakit tidak ditampilkan.
- [x] **BL-7 (MEDIUM):** [`resources/js/components/ternakverse/WebGisHeader.vue:110-115`](../resources/js/components/ternakverse/WebGisHeader.vue#L110-L115), [`resources/js/components/ternakverse/admin/AdminTopBar.vue:296-320`](../resources/js/components/ternakverse/admin/AdminTopBar.vue#L296-L320), [`resources/js/Pages/Public/Portal.vue:148`](../resources/js/Pages/Public/Portal.vue#L148) — Menu hilang di HP (`hidden sm/md/xl:flex`) & panel terpotong di laptop 1366×768 scaling 125%.

### 2.4 Fitur Super Admin (`SA-01` s/d `SA-10`)

- [x] **SA-01 (CRITICAL):** [`app/Http/Middleware/CheckIpAccessAndMaintenance.php:27-38`](../app/Http/Middleware/CheckIpAccessAndMaintenance.php#L27-L38) — IP Firewall check sebelum pengecualian Super Admin (risiko lockout) + `storeIpAccessRule()` tidak menolak blacklist IP aktif Super Admin.
- [x] **SA-02 (HIGH):** [`resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue:660-671`](../resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue#L660-L671) — `toggleRoleActiveStatus()` tidak mengirim `PUT` ke server.
- [x] **SA-03 (HIGH):** [`resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue`](../resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue#L388) (`:388, 478, 528-559, 903`), [`app/Http/Controllers/Internal/RbacManagementController.php`](../app/Http/Controllers/Internal/RbacManagementController.php#L47) (`:47, 240`) — Slug `'admin'` dianggap Super Admin, role fiktif `'operator'`/`'auditor'`, belum mengenal `'superadmin'` & `'staff'`.
- [x] **SA-04 (HIGH):** [`app/Services/CarryingCapacityService.php`](../app/Services/CarryingCapacityService.php#L21-L31) (`:21-31, 73, 152`), [`resources/js/components/ternakverse/admin/AdminMasterDataTab.vue:589`](../resources/js/components/ternakverse/admin/AdminMasterDataTab.vue#L589), [`routes/web.php:359`](../routes/web.php#L359) — Faktor ST/HMT dihardcode (tidak baca Governance `policy.*`); tidak ada `GET /admin/api/governance/security-policies` & `max_login_attempts`/`password_min_length` belum ditegakkan.
- [x] **SA-05 (HIGH):** [`app/Http/Controllers/Internal/SystemGovernanceController.php:1376-1414`](../app/Http/Controllers/Internal/SystemGovernanceController.php#L1376-L1414) — `testIntegrationConnection()` mengembalikan `connected: true` dengan latency palsu hardcode (`12.4ms`, `7.8ms`, `19.5ms`, `15.2ms`).
- [x] **SA-06 (HIGH):** [`app/Services/DatabaseBackupService.php`](../app/Services/DatabaseBackupService.php#L412-L455) (`:412-455, 516-524`) — Fallback PHP SQL dump tanpa `session_replication_role = 'replica'`, ikut `TRUNCATE` `system_backups`/`sessions`, & tidak reset sequence PostgreSQL (`setval`).
- [x] **SA-07 (MEDIUM):** [`resources/js/components/ternakverse/admin/AdminMasterDataTab.vue:371-377`](../resources/js/components/ternakverse/admin/AdminMasterDataTab.vue#L371-L377) — Fallback pembacaan cookie `XSRF-TOKEN` terenkripsi (rawan error 419, migrasi ke `@/lib/csrf` pada [`resources/js/lib/csrf.ts`](../resources/js/lib/csrf.ts)).
- [x] **SA-08 (MEDIUM):** [`resources/js/components/ternakverse/admin/AdminMasterDataTab.vue:940-941`](../resources/js/components/ternakverse/admin/AdminMasterDataTab.vue#L940-L941) (`ambang_merah = ambang_kuning_maks`), wrapper orphan [`resources/js/components/ternakverse/admin/AdminMaintenanceTab.vue`](../resources/js/components/ternakverse/admin/AdminMaintenanceTab.vue), [`routes/web.php:287`](../routes/web.php#L287) (`/admin/audit-logs` & `/admin/api/master-data` belum dikunci `:superadmin`).
- [x] **SA-09 (MEDIUM):** [`app/Http/Controllers/Internal/SystemGovernanceController.php:1246`](../app/Http/Controllers/Internal/SystemGovernanceController.php#L1246), [`database/seeders/SystemGovernanceSeeder.php:534`](../database/seeders/SystemGovernanceSeeder.php#L534), [`resources/js/composables/ternakverse/admin/useAdminGovernance.ts:320`](../resources/js/composables/ternakverse/admin/useAdminGovernance.ts#L320) — Default SMTP `from_address` masih `diskanak@banyumaskab.go.id`.
- [x] **SA-10 (MISSING FEATURE):** [`app/Services/PermissionService.php:221-251`](../app/Services/PermissionService.php#L221-L251) — Belum ada `UserManagementController` dan UI CRUD Manajemen Akun bagi Super Admin.

---

## 3. Data Fasilitas & Koordinat Resmi Terverifikasi

Referensi batas administrasi desa dan kecamatan diambil dari [`database/data/banyumas_desa_web.geojson`](../database/data/banyumas_desa_web.geojson). Perubahan data fasilitas resmi berikut berlaku di seeder, CSV, peta WebGIS, dan panel admin (`HC-4`):

| Fasilitas | Aksi | Alamat Terverifikasi | Koordinat (`lat, lng`) | Keterangan |
|---|---|---|---|---|
| **UPT Puskeswan Cilongok** | Perbarui | Jl. Nasional 9 (Jl. Raya Cilongok–Ajibarang), Desa Cikidang, Kec. Cilongok, Kab. Banyumas | `-7.40444, 109.12119` | Pembaruan alamat & koordinat resmi |
| **UPT Puskeswan Banyumas** | Perbarui | Jl. Pemotongan No. 3, Desa Kedunguter, Kec. Banyumas, Kab. Banyumas | `-7.51860, 109.29830` | Pembaruan alamat & koordinat resmi |
| **Pasar Hewan Ajibarang** | Perbarui & Verifikasi | Jl. Pasar Wage, Ajibarang Kulon / Wetan, Kec. Ajibarang, Kab. Banyumas | `-7.40690, 109.07420` | Verifikasi lokasi & koordinat |
| **Pasar Hewan Sokaraja** | Perbarui | Sokaraja Kidul / Tengah, Kec. Sokaraja, Kab. Banyumas | `-7.45810, 109.28810` | Koreksi dari `109.2612` (sebelumnya meleset ~3 km ke barat) |
| **Pasar Hewan Cilongok** | **HAPUS** | — | — | Bukan kewenangan Dinas Pertanian Kabupaten Banyumas |

Sumber data fasilitas yang disinkronkan agar tunggal (menghilangkan duplikasi 5 sumber):
- [`database/seeders/RealDataPeternakanSeeder.php:239-322`](../database/seeders/RealDataPeternakanSeeder.php#L239-L322)
- [`resources/js/components/ternakverse/LeafletWebGisMap.vue:978-1045`](../resources/js/components/ternakverse/LeafletWebGisMap.vue#L978-L1045)
- [`resources/js/composables/ternakverse/admin/useAdminPortal.ts:769-781`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts#L769-L781)
- [`resources/js/components/ternakverse/admin/AdminRphTab.vue:53`](../resources/js/components/ternakverse/admin/AdminRphTab.vue#L53)
- [`database/data/fasilitas/fasilitas_puskeswan_banyumas.csv`](../database/data/fasilitas/fasilitas_puskeswan_banyumas.csv)
- [`database/data/fasilitas/fasilitas_pasar_hewan_banyumas.csv`](../database/data/fasilitas/fasilitas_pasar_hewan_banyumas.csv)

---

## 4. Rencana Eksekusi Bertahap (4 Batch)

### Batch 1 — Reformasi RBAC 4-Level, 4 Akun Final, Profil & CRUD Manajemen Akun

**Cakupan Temuan:** `RBAC-1..7`, `HC-1..3`, `SA-10`

- [x] **1.1 Kanonisasi Role & Middleware RBAC (`RBAC-1`, `RBAC-2`, `RBAC-3`):**
  - Satukan slug role kanonis menjadi `superadmin`, `admin`, `staff` (hapus fragmentasi `admin_dinas`, `stakeholder`, `dinas` di [`EnsureUserRole.php`](../app/Http/Middleware/EnsureUserRole.php) dan [`User.php`](../app/Models/User.php)).
  - Kunci endpoint `/admin/rbac/*`, `/admin/master-data/*`, `/admin/api/master-data`, `/admin/api/commodities/*`, `/admin/api/diseases/*`, `/admin/api/production-categories/*`, dan `/admin/api/maintenance/*` hanya untuk `superadmin` ([`routes/internal.php`](../routes/internal.php), [`routes/web.php`](../routes/web.php)).
  - Tegakkan permission dinamis pada route/controller via [`PermissionService.php`](../app/Services/PermissionService.php) dan selaraskan [`ToolExecutionService.php:197`](../app/Services/Chatbot/ToolExecutionService.php#L197) ke permission katalog `disease.view`.
  - Pastikan `staff` dapat mengakses `/internal/dinas`, `/dinas/dashboard`, dan ekspor PDF/Excel, serta ditolak `HTTP 403` pada `/internal/admin` dan seluruh operasi tulis `POST/PUT/PATCH/DELETE`.
- [x] **1.2 Sinkronisasi 4 Akun Final & Penghapusan Akun Lama (`RBAC-6`, Locked Decision #2):**
  - Hapus seluruh akun lama dari seeder, auto-seed list [`routes/web.php:80-106`](../routes/web.php#L80-L106), dan database; seed tepat 4 akun final (`superadmin@banyumaskab.go.id`, `faiz.admin@banyumaskab.go.id`, `kusbiono.staff@banyumaskab.go.id`, `utami.staff@banyumaskab.go.id`).
  - Hapus tab pemilih peran manual dan pre-fill email lama di [`Login.vue`](../resources/js/Pages/Internal/Login.vue).
- [x] **1.3 Penghapusan `localStorage` Identitas & Hardcode Nama/Profil (`RBAC-4`, `RBAC-5`, `RBAC-7`, `HC-1`, `HC-2`, `HC-3`):**
  - Hapus pembacaan/penulisan `localStorage` (`ternakverse_role`, `ternakverse_name`) di [`Login.vue`](../resources/js/Pages/Internal/Login.vue) dan [`useAdminPortal.ts`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts); gunakan props Inertia user aktif dari server sebagai sumber kebenaran tunggal.
  - Perbaiki deteksi role di [`DinasPortal.vue`](../resources/js/Pages/Internal/DinasPortal.vue) dan [`Public/Portal.vue`](../resources/js/Pages/Public/Portal.vue).
  - Hapus hardcode profil `'Satrio'`, `'Satrio Wibowo'`, `'drh. Sulistyo'`, `'admin.diskanak@banyumaskab.go.id'`, `'Dr. Hendra (Medik Vet)'` di [`AdminProfileTab.vue`](../resources/js/components/ternakverse/admin/AdminProfileTab.vue), [`useAdminPortal.ts`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts), [`WebGisHeader.vue`](../resources/js/components/ternakverse/WebGisHeader.vue), [`AdminTopBar.vue`](../resources/js/components/ternakverse/admin/AdminTopBar.vue), [`AdminWelcomeBanner.vue`](../resources/js/components/ternakverse/admin/dashboard/AdminWelcomeBanner.vue), dan [`Dinas/Dashboard.vue`](../resources/js/Pages/Dinas/Dashboard.vue).
  - Perbaiki routing notifikasi di [`NotificationPopover.vue:86`](../resources/js/components/ternakverse/admin/NotificationPopover.vue#L86) agar tidak mengarahkan non-Super Admin ke `master_data`.
- [x] **1.4 Fitur Baru — CRUD Manajemen Akun Pengguna Super Admin (`SA-10`):**
  - Buat controller backend `UserManagementController`, route khusus `superadmin`, validasi, dan UI tab Manajemen Akun di Panel Admin.
  - Terapkan guardrail anti-lockout: melarang Super Admin menonaktifkan/menghapus akun sendiri, menurunkan role sendiri, atau menghapus/menonaktifkan Super Admin terakhir yang aktif.
- [x] **Gate Verifikasi Batch 1:**
  - [x] [`ComprehensiveRbacAuditTest`](../tests/Feature/ComprehensiveRbacAuditTest.php) lulus (`php artisan test --filter=ComprehensiveRbacAuditTest`).
  - [x] [`SecurityHardeningAndDynamicRbacTest`](../tests/Feature/SecurityHardeningAndDynamicRbacTest.php) lulus (`php artisan test --filter=SecurityHardeningAndDynamicRbacTest`).
  - [x] `UserManagementAndBatchRemediationTest` (test baru untuk CRUD akun & guardrail anti-lockout) lulus (`php artisan test --filter=UserManagementAndBatchRemediationTest`) *(diimplementasikan di [`UserManagementAndBatchRemediationTest.php`](../tests/Feature/UserManagementAndBatchRemediationTest.php))*.
  - [x] `npm run types:check` dan `npm run build` lulus tanpa error.

---

### Batch 2 — Perbaikan 9 Cacat Super Admin & Logika Bisnis Inti

**Cakupan Temuan:** `SA-01..09`, `BL-1..5`, `HC-6`

- [x] **2.1 Keamanan & Tata Kelola Super Admin (`SA-01..09`):**
  - **SA-01:** Pindahkan pengecualian Super Admin sebelum pemeriksaan IP Firewall di [`CheckIpAccessAndMaintenance.php`](../app/Http/Middleware/CheckIpAccessAndMaintenance.php) dan blokir penambahan blacklist IP aktif milik Super Admin pada `storeIpAccessRule()`.
  - **SA-02 & SA-03:** Hubungkan `toggleRoleActiveStatus()` di [`AdminRbacTab.vue`](../resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue) ke endpoint `PUT` server; selaraskan slug kanonis `superadmin`, `admin`, `staff` serta hapus role fiktif `'operator'`/`'auditor'` di [`AdminRbacTab.vue`](../resources/js/components/ternakverse/admin/rbac/AdminRbacTab.vue) dan [`RbacManagementController.php`](../app/Http/Controllers/Internal/RbacManagementController.php).
  - **SA-04:** Baca faktor ST/HMT dinamis dari pengaturan Governance (`policy.*`) pada [`CarryingCapacityService.php`](../app/Services/CarryingCapacityService.php), tambahkan endpoint `GET /admin/api/governance/security-policies` di [`routes/web.php`](../routes/web.php), dan tegakkan kebijakan `max_login_attempts` serta `password_min_length`.
  - **SA-05:** Ubah `testIntegrationConnection()` di [`SystemGovernanceController.php`](../app/Http/Controllers/Internal/SystemGovernanceController.php) agar melakukan uji koneksi nyata dan mengukur latency aktual (hapus angka hardcode `12.4ms`, `7.8ms`, `19.5ms`, `15.2ms`).
  - **SA-06:** Perbaiki [`DatabaseBackupService.php`](../app/Services/DatabaseBackupService.php) agar SQL dump/restore menerapkan `session_replication_role = 'replica'`, mengecualikan tabel `system_backups` & `sessions` dari `TRUNCATE`, serta melakukan reset sequence PostgreSQL (`setval`).
  - **SA-07:** Ganti pembacaan cookie `XSRF-TOKEN` manual di [`AdminMasterDataTab.vue`](../resources/js/components/ternakverse/admin/AdminMasterDataTab.vue) dengan helper [`resources/js/lib/csrf.ts`](../resources/js/lib/csrf.ts) (`@/lib/csrf`).
  - **SA-08:** Perbaiki validasi ambang kuning/merah di [`AdminMasterDataTab.vue`](../resources/js/components/ternakverse/admin/AdminMasterDataTab.vue), hapus/integrasikan wrapper orphan [`AdminMaintenanceTab.vue`](../resources/js/components/ternakverse/admin/AdminMaintenanceTab.vue), dan kunci `/admin/audit-logs` serta `/admin/api/master-data` pada [`routes/web.php`](../routes/web.php) untuk `superadmin`.
  - **SA-09:** Ubah default SMTP `from_address` dari `diskanak@banyumaskab.go.id` ke alamat resmi baru di [`SystemGovernanceController.php`](../app/Http/Controllers/Internal/SystemGovernanceController.php), [`SystemGovernanceSeeder.php`](../database/seeders/SystemGovernanceSeeder.php), dan [`useAdminGovernance.ts`](../resources/js/composables/ternakverse/admin/useAdminGovernance.ts).
- [x] **2.2 Perbaikan Logika Bisnis Inti & Data Dummy (`BL-1..5`, `HC-6`):**
  - **BL-1:** Hapus `scaleKecamatan` multiplier fiktif di [`AdminPortal.vue`](../resources/js/Pages/Internal/AdminPortal.vue) dan gunakan agregasi riil multi-tahun (termasuk 2025 pada mode `'all'`) dari backend.
  - **BL-2:** Sambungkan `saveProfileSettings`, `toggleRphStatus`, `recalculateZonasi`, `deleteKecamatan`, dan `handleImportSuccess` di [`useAdminPortal.ts`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts) ke endpoint persistensi database nyata.
  - **BL-3:** Hapus perkiraan sintetis `suspek * 0.3` & `sembuh * 0.1` pada `storeSurveyQuarterly()` di [`MasterDataManagementController.php`](../app/Http/Controllers/Internal/MasterDataManagementController.php), panggil `ZoningEngineService::recalculateZoning()`, dan ganti `Cache::flush()` global dengan invalidasi kunci spesifik.
  - **BL-4:** Satukan ambang batas EWS antara [`ZoningEngineService.php`](../app/Services/ZoningEngineService.php) dan [`useAdminPortal.ts`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts) dari satu sumber konfigurasi DB.
  - **BL-5:** Muat daftar wilayah kecamatan peta di [`Public/Portal.vue`](../resources/js/Pages/Public/Portal.vue) dan [`DinasPortal.vue`](../resources/js/Pages/Internal/DinasPortal.vue) secara sinkron dari database (bukan hanya `KECAMATAN_LIST` statis).
  - **HC-6:** Ganti data dummy dan nama petugas fiktif (`Dr. Hendrat`, `Siti Aminah`, `Agus Setiawan`, `drh. Rina`, `Budi Santoso`, `14 Okt 2026`) di [`AdminOperationalRow.vue`](../resources/js/components/ternakverse/admin/dashboard/AdminOperationalRow.vue), [`NotificationPopover.vue`](../resources/js/components/ternakverse/admin/NotificationPopover.vue), dan [`AdminDashboard.vue`](../resources/js/components/ternakverse/AdminDashboard.vue) dengan data operasional aktual dari API/DB.
- [x] **Gate Verifikasi Batch 2:**
  - [x] [`SystemGovernanceModuleTest`](../tests/Feature/SystemGovernanceModuleTest.php) lulus (`php artisan test --filter=SystemGovernanceModuleTest`).
  - [x] [`WebGisAnalyticsAndExportTest`](../tests/Feature/WebGisAnalyticsAndExportTest.php) lulus (`php artisan test --filter=WebGisAnalyticsAndExportTest`).
  - [x] [`UatModuleTest`](../tests/Feature/UatModuleTest.php) lulus (`php artisan test --filter=UatModuleTest`).
  - [x] `npm run types:check` dan `npm run build` lulus tanpa error.

---

### Batch 3 — Data Fasilitas, Rename Global `Poskeswan` → `Puskeswan`, Peta & Fitur CS VETA

**Cakupan Temuan:** `HC-4`, `HC-5`, `HC-7`, `BL-6`, Fitur Baru CS Petugas Puskeswan

- [x] **3.1 Pembaruan Data & Koordinat Fasilitas Resmi (`HC-4`, `HC-5`):**
  - Terapkan seluruh pembaruan alamat & koordinat terverifikasi pada Bagian 3 ke [`RealDataPeternakanSeeder.php`](../database/seeders/RealDataPeternakanSeeder.php), [`LeafletWebGisMap.vue`](../resources/js/components/ternakverse/LeafletWebGisMap.vue), [`useAdminPortal.ts`](../resources/js/composables/ternakverse/admin/useAdminPortal.ts), [`AdminRphTab.vue`](../resources/js/components/ternakverse/admin/AdminRphTab.vue), [`fasilitas_puskeswan_banyumas.csv`](../database/data/fasilitas/fasilitas_puskeswan_banyumas.csv), dan [`fasilitas_pasar_hewan_banyumas.csv`](../database/data/fasilitas/fasilitas_pasar_hewan_banyumas.csv).
  - Hapus **Pasar Hewan Cilongok** dari seluruh seeder, CSV, peta, dan basis data.
  - Hilangkan KPI strip hardcode `Poskeswan: 12 Unit` & `RPH Aktif: 5 Fasilitas` di [`DinasPortal.vue:143-147`](../resources/js/Pages/Internal/DinasPortal.vue#L143-L147) agar menghitung jumlah fasilitas aktif dari DB.
- [x] **3.2 Rename Global `Poskeswan` → `Puskeswan` & Penyeragaman Nama Instansi (`HC-7`):**
  - Ganti istilah `Poskeswan` menjadi `Puskeswan` di seluruh 20 file pada `app/`, `resources/js/`, dan `database/` (termasuk knowledge dataset & UI).
  - Seragamkan penyebutan nama instansi ke **Dinas Pertanian Kabupaten Banyumas** di seluruh UI, seeder, laporan, dan prompt AI.
- [x] **3.3 Kontras Label Peta Mode Terang & Gelap + Tahun Kasus Penyakit (`BL-6`):**
  - Perbaiki kontras tooltip/label pada [`LeafletWebGisMap.vue`](../resources/js/components/ternakverse/LeafletWebGisMap.vue) untuk Mode Terang (`#FFFFFF` background dengan teks kontras tinggi) dan Mode Gelap.
  - Tampilkan tahun data kasus penyakit pada zona risiko dan tooltip peta WebGIS publik maupun dinas.
- [x] **3.4 Fitur Baru — CRUD Kontak CS Petugas Puskeswan + Integrasi VETA & Knowledge Base:**
  - Buat tabel/model, controller, dan UI CRUD Kontak CS Petugas Puskeswan khusus Super Admin.
  - Tampilkan daftar kontak CS Puskeswan secara dinamis di drawer [`ChatbotDrawer.vue`](../resources/js/components/ternakverse/ChatbotDrawer.vue) dan injeksikan ke system prompt AI VETA.
  - Jalankan `php artisan ternakverse:ingest-knowledge` setelah pembaruan data fasilitas, istilah Puskeswan, dan kontak CS agar vector/RAG knowledge base sinkron.
- [x] **Gate Verifikasi Batch 3:**
  - [x] Seluruh test chatbot (`Chatbot*Test`: [`ChatbotApiTest`](../tests/Feature/Chatbot/ChatbotApiTest.php), [`ChatbotClinicalDomainAdaptationTest`](../tests/Feature/Chatbot/ChatbotClinicalDomainAdaptationTest.php), [`ChatbotMultiCommodityAggregationTest`](../tests/Feature/Chatbot/ChatbotMultiCommodityAggregationTest.php), [`ChatbotToolExecutionTest`](../tests/Feature/Chatbot/ChatbotToolExecutionTest.php)) lulus.
  - [x] [`UiUxTransformationVerificationTest`](../tests/Feature/UiUxTransformationVerificationTest.php) lulus (`php artisan test --filter=UiUxTransformationVerificationTest`).
  - [x] `php artisan ternakverse:ingest-knowledge` berjalan bersih tanpa error.
  - [x] `npm run types:check` dan `npm run build` lulus tanpa error.

---

### Batch 4 — Responsivitas Multi-Device, Uji Visual Playwright & Update Knowledge Graph

**Cakupan Temuan:** `BL-7`, Regresi End-to-End, Pembaruan Knowledge Graph

- [x] **4.1 Perbaikan Responsivitas Multi-Laptop & Mobile (`BL-7`):**
  - Perbaiki [`WebGisHeader.vue:110-115`](../resources/js/components/ternakverse/WebGisHeader.vue#L110-L115), [`AdminTopBar.vue:296-320`](../resources/js/components/ternakverse/admin/AdminTopBar.vue#L296-L320), dan [`Portal.vue:148`](../resources/js/Pages/Public/Portal.vue#L148) agar navigasi tetap tersedia melalui drawer/menu responsif pada mobile HP (`360px–430px`, tanpa menu hilang akibat `hidden sm/md/xl:flex`).
  - Sesuaikan layout panel dan header agar tidak terpotong pada viewport laptop `1366×768` dengan Windows display scaling `125%` (viewport efektif ~`1093×614`).
- [x] **4.2 Uji Visual Playwright Mode Terang & Gelap:**
  - Verifikasi visual halaman publik (`/`), halaman login (`/internal/login`), Portal Dinas (`/internal/dinas`, `/dinas/dashboard`), dan Panel Admin/Super Admin (`/internal/admin`) pada Mode Terang & Mode Gelap di ukuran mobile (`360×800`) dan laptop scaling 125% (`1093×614` / `1366×768`).
- [x] **4.3 Full Regression Verification & Update Knowledge Graph:**
  - Jalankan full suite `php artisan test`, `npm run types:check`, `npm run build`, dan `node .agents/scripts/verify.mjs`.
  - Perbarui Knowledge Graph di [`graphify-out/graph.json`](../graphify-out/graph.json) & [`graphify-out/GRAPH_REPORT.md`](../graphify-out/GRAPH_REPORT.md) agar merefleksikan struktur kode terbaru pasca Batch 1–4.
- [x] **Gate Verifikasi Batch 4:**
  - [x] Uji Playwright Mode Terang & Gelap + viewport `360px–430px` dan `1366×768` (125% scaling) lulus tanpa overflow atau elemen terpotong.
  - [x] Full suite `php artisan test` (`256 passed`, `2793 assertions`, 0 failures — termasuk `OverhaulConsolidationVerificationTest` pasca penyelarasan 10 fasilitas resmi Batch 3 HC-4 dan `Tests\Feature\Settings\SecurityTest`), `npm run types:check`, `npm run build`, dan `node .agents/scripts/verify.mjs --quick` berstatus PASS *(run unfiltered `node .agents/scripts/verify.mjs` hanya menyisakan 1 kegagalan pre-existing di luar cakupan pada `kit-install.test.mjs:192` akibat custom skills di `.agents/skills/` — lihat Bagian 5)*.
  - [x] Knowledge Graph `graphify-out/` diperbarui dan tervalidasi.

---

## 5. Hasil Eksekusi & Verifikasi Akhir (Batch 1-4)

### 5.1 Ringkasan Cakupan Implementasi & Migrasi PostgreSQL 14

| Batch | Cakupan Terimplementasi | Artefak Kunci & Migrasi Live PostgreSQL 14 | Status |
|---|---|---|---|
| **Batch 1** | Reformasi RBAC 4-level (`superadmin`, `admin`, `staff`, `publik`), auth hardening, profil dinamis, penghapusan `localStorage` identitas, modularitas Vue/TS, CRUD User + guardrail anti-lockout | [`EnsureUserRole.php`](../app/Http/Middleware/EnsureUserRole.php), [`EnsurePermission.php`](../app/Http/Middleware/EnsurePermission.php), [`UserManagementController.php`](../app/Http/Controllers/Internal/UserManagementController.php), [`AdminUsersTab.vue`](../resources/js/components/ternakverse/admin/users/AdminUsersTab.vue), [`2026_11_24_000001_update_users_role_constraint_and_preferences.php`](../database/migrations/2026_11_24_000001_update_users_role_constraint_and_preferences.php) | **VERIFIED** |
| **Batch 2** | Modul Super Admin `SA-01..SA-09`, kebijakan keamanan (`max_login_attempts`, `password_min_length`, faktor ST/HMT), SSRF hardening (`SEC-6`), persistensi DB `BL-1..5`, penyatuan ambang snapshot/zonasi, notifikasi & audit dinamis, konsolidasi ke [`AdminGovernanceTab.vue`](../resources/js/components/ternakverse/admin/governance/AdminGovernanceTab.vue) (0 import tersisa untuk [`AdminMaintenanceTab.vue`](../resources/js/components/ternakverse/admin/AdminMaintenanceTab.vue) di `resources/js`) | [`SystemGovernanceController.php`](../app/Http/Controllers/Internal/SystemGovernanceController.php), [`CarryingCapacityService.php`](../app/Services/CarryingCapacityService.php), [`DatabaseBackupService.php`](../app/Services/DatabaseBackupService.php), [`ZoningEngineService.php`](../app/Services/ZoningEngineService.php), [`2026_11_24_000003_add_ambang_merah_min_to_parameter_zonasi_table.php`](../database/migrations/2026_11_24_000003_add_ambang_merah_min_to_parameter_zonasi_table.php) | **VERIFIED** |
| **Batch 3** | Koordinat resmi `HC-4` + penghapusan `Pasar Hewan Cilongok` dari DB/CSV/Seeder/UI, KPI Dinas live & ranking zonasi terburuk sadar-tahun (`HC-5`), rename global `Poskeswan` → `Puskeswan` & `Dinas Pertanian Kabupaten Banyumas` (`HC-7`), kontras peta Light/Dark (`BL-6`), CRUD CS Puskeswan + panel CS VETA + whitelist hotline resmi | [`PuskeswanCsContact.php`](../app/Models/PuskeswanCsContact.php), [`PuskeswanCsContactController.php`](../app/Http/Controllers/Internal/PuskeswanCsContactController.php), [`AdminPuskeswanCsTab.vue`](../resources/js/components/ternakverse/admin/cs/AdminPuskeswanCsTab.vue), [`ChatbotDrawer.vue`](../resources/js/components/ternakverse/ChatbotDrawer.vue), [`2026_11_24_000002_create_puskeswan_cs_contacts_table.php`](../database/migrations/2026_11_24_000002_create_puskeswan_cs_contacts_table.php) | **VERIFIED** |
| **Batch 4** | Responsivitas mobile (`360×800`) & laptop scaling 125% (`1093×614`), menu mobile Publik & Admin, verifikasi Playwright Chromium headless Light/Dark, pembaruan Knowledge Graph | [`WebGisHeader.vue`](../resources/js/components/ternakverse/WebGisHeader.vue), [`AdminTopBar.vue`](../resources/js/components/ternakverse/admin/AdminTopBar.vue), [`Portal.vue`](../resources/js/Pages/Public/Portal.vue), [`graphify-out/GRAPH_REPORT.md`](../graphify-out/GRAPH_REPORT.md) | **VERIFIED** |

### 5.2 4 Akun Final Ter-seed (PostgreSQL 14)

Seluruh akun dummy/Faker dan legacy dibersihkan melalui [`UserRoleSeeder.php`](../database/seeders/UserRoleSeeder.php); hanya 4 akun kanonik berikut yang aktif:

| Role | Nama | Email | Status |
|---|---|---|---|
| `superadmin` | `Super Admin` | `superadmin@banyumaskab.go.id` | Aktif & Ter-seed |
| `admin` | `Faiz Pratama` | `faiz.admin@banyumaskab.go.id` | Aktif & Ter-seed |
| `staff` | `Kusbiono Jumadi Rahman` | `kusbiono.staff@banyumaskab.go.id` | Aktif & Ter-seed (Read-Only + Ekspor) |
| `staff` | `Utami Idha Pangesti` | `utami.staff@banyumaskab.go.id` | Aktif & Ter-seed (Read-Only + Ekspor) |

### 5.3 Status Verifikasi Terobservasi

- **Full PHP Test Suite (`php artisan test`):** **256 passed (2793 assertions), 0 failures** — seluruh suite lulus penuh termasuk [`OverhaulConsolidationVerificationTest`](../tests/Feature/OverhaulConsolidationVerificationTest.php) (`21 passed`, diselaraskan ke 10 fasilitas resmi Batch 3 HC-4), `Tests\Feature\Settings\SecurityTest`, `ComprehensiveRbacAuditTest`, `SecurityHardeningAndDynamicRbacTest`, [`UserManagementAndBatchRemediationTest`](../tests/Feature/UserManagementAndBatchRemediationTest.php), `SystemGovernanceModuleTest`, `WebGisAnalyticsAndExportTest`, `UatModuleTest`, `UatImportTest`, `Chatbot*Test`, `AgentOrchestratorTest`, dan `UiUxTransformationVerificationTest`.
- **Typecheck & Build:** `npm run types:check` dan `npm run build` — **PASS**.
- **Uji Visual & Responsivitas Playwright (Chromium Headless):** **16/16 checks PASS** pada viewport mobile `360×800` & laptop scaling 125% `1093×614` (Mode Terang & Gelap, 0 error console/page/HTTP 5xx, kontras OK).
- **Quick Verification Gate:** `node .agents/scripts/verify.mjs --quick` — **VERIFY: PASS**.
- **Knowledge Graph:** [`graphify-out/graph.json`](../graphify-out/graph.json) & [`graphify-out/GRAPH_REPORT.md`](../graphify-out/GRAPH_REPORT.md) diperbarui pada `2026-11-25` (`4,866 nodes · 9,294 edges · 211 communities · 575 files`, commit `5af30bbb`, `.agents/` excluded via `.graphifyignore`).
- **Catatan Suite Unfiltered (Pre-Existing Unrelated):** Full `php artisan test` kini **PASS 100%** (0 failures); run unfiltered `node .agents/scripts/verify.mjs` hanya menyisakan 1 kegagalan pre-existing di luar cakupan pada `kit-install.test.mjs:192` (disebabkan oleh custom skills di `.agents/skills/`).

### 5.4 Item Minor Ditangguhkan (`DEFERRED`)

- [ ] **(DEFERRED)** **SEC-8..10:** Catatan hardening minor/prioritas rendah ditunda di luar cakupan remedi Batch 1–4.
- [ ] **(DEFERRED)** **REV-5:** Alias kompatibilitas method `ParameterZonasi::hitungStatusZona()` ([`app/Models/ParameterZonasi.php:46-57`](../app/Models/ParameterZonasi.php#L46-L57)) dipertahankan secara sengaja untuk menjaga kompatibilitas mundur.
