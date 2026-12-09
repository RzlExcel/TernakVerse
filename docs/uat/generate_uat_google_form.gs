/**
 * ============================================================================
 * TernakVerse Banyumas — Generator Google Form UAT Resmi (1-Link, 4-Role Branching)
 * ============================================================================
 *
 * Cara pakai:
 * 1. Buka https://script.google.com -> Proyek baru.
 * 2. Hapus seluruh isi Code.gs, lalu salin-tempel seluruh isi berkas ini.
 * 3. Simpan (Ctrl+S) -> pilih fungsi `createTernakVerseUatForm` -> klik Jalankan (Run).
 * 4. Berikan izin akses Google Forms & Google Sheets saat diminta.
 * 5. Cek Execution Log untuk mendapatkan Edit URL, Published URL, dan Google Sheet URL.
 * 6. Buka Edit URL -> ganti item placeholder ⚠️ di Bagian 3 menjadi pertanyaan
 *    "Upload file" (~15 detik), karena Google Apps Script FormApp secara resmi
 *    TIDAK menyediakan method pembuatan item upload file.
 *
 * Seluruh header pertanyaan dan opsi jawaban diselaraskan 100% dengan
 * `App\Services\UatService` (TEST_CASES, SUS_QUESTIONS, dan regex importer).
 */

function createTernakVerseUatForm() {
  var FORM_TITLE = 'UAT & Evaluasi Kepuasan Pengguna — TernakVerse Banyumas';
  var SHEET_TITLE = 'Respons UAT TernakVerse (4 Role)';

  // Pilihan standar hasil TC — cocok 100% dengan regex UatService.php:
  // - /passed with notes|catatan/i -> 'passed_with_notes'
  // - /passed|berhasil/i            -> 'passed'
  // - /failed|gagal|error/i         -> 'failed'
  // - /blocked|terblokir|tidak dapat/i -> 'blocked'
  var TC_STATUS_CHOICES = [
    'Passed (Berhasil Sesuai Ekspektasi)',
    'Passed with Notes (Berhasil dengan Catatan Minor)',
    'Failed (Gagal / Ditemukan Error)',
    'Blocked (Terblokir / Tidak Dapat Diuji)'
  ];

  // Buat Google Form & Google Sheet tujuan respons
  var form = FormApp.create(FORM_TITLE);
  var spreadsheet = SpreadsheetApp.create(SHEET_TITLE);
  form.setDestination(FormApp.DestinationType.SPREADSHEET, spreadsheet.getId());

  form.setTitle(FORM_TITLE);
  form.setDescription(
    'Formulir Pengujian Penerimaan Pengguna (User Acceptance Testing / UAT) dan Survei System Usability Scale (SUS) ' +
    'untuk sistem WebGIS Peternakan Terpadu TernakVerse Kabupaten Banyumas.\n\n' +
    'Formulir ini menggunakan alur cabang otomatis (1 tautan untuk 4 peran): cukup pilih peran Anda pada Bagian 1, ' +
    'lalu sistem akan menampilkan daftar kasus uji (TC) yang relevan dengan hak akses peran tersebut.'
  );
  form.setProgressBar(true);
  form.setShowLinkToRespondAgain(true);
  form.setConfirmationMessage(
    'Terima kasih! Hasil pengujian UAT dan evaluasi kepuasan Anda terhadap TernakVerse Banyumas telah terekam. ' +
    'Masukan Anda menjadi dasar validasi resmi sebelum peluncuran sistem (Go-Live).'
  );

  // ==========================================================================
  // BAGIAN 1: IDENTITAS PENGUJI & PEMILIHAN PERAN (BRANCHING GATE)
  // ==========================================================================
  form.addSectionHeaderItem()
    .setTitle('Bagian 1 — Identitas Penguji & Lingkungan Pengujian')
    .setHelpText(
      'Lengkapi profil penguji dan perangkat yang digunakan. Pemilihan Peran Penguji di bagian akhir halaman ini ' +
      'akan mengarahkan Anda ke skenario pengujian khusus peran tersebut.'
    );

  // Cocok dengan headerMap['respondent_name'] (/nama/i)
  form.addTextItem()
    .setTitle('Nama Lengkap Penguji')
    .setHelpText('Contoh: Drh. Budi Santoso / Ahmad Fauzi')
    .setRequired(true);

  // Cocok dengan headerMap['organization'] (/instansi|unit kerja|kelompok/i)
  form.addTextItem()
    .setTitle('Instansi / Unit Kerja / Kelompok Ternak')
    .setHelpText('Contoh: Dinpertan KP Banyumas / Puskeswan Wangon / Kelompok Ternak Sapi Perah Baturraden')
    .setRequired(true);

  // Cocok dengan headerMap['devices'] (/perangkat/i && !/TC-010/i)
  var deviceItem = form.addCheckboxItem()
    .setTitle('Perangkat Uji yang Digunakan')
    .setHelpText('Pilih satu atau lebih perangkat yang Anda gunakan saat menguji TernakVerse.')
    .setRequired(true);
  deviceItem.setChoices([
    deviceItem.createChoice('Laptop / PC Desktop (Windows)'),
    deviceItem.createChoice('Laptop / PC Desktop (macOS / Linux)'),
    deviceItem.createChoice('Smartphone (Android)'),
    deviceItem.createChoice('Smartphone (iOS / iPhone)'),
    deviceItem.createChoice('Tablet / iPad')
  ]);

  // Cocok dengan headerMap['browser'] (/browser|peramban/i && !/TC-010/i)
  var browserItem = form.addMultipleChoiceItem()
    .setTitle('Peramban (Browser) Utama yang Digunakan')
    .setRequired(true);
  browserItem.setChoices([
    browserItem.createChoice('Google Chrome'),
    browserItem.createChoice('Mozilla Firefox'),
    browserItem.createChoice('Microsoft Edge'),
    browserItem.createChoice('Safari (Mobile / Desktop)'),
    browserItem.createChoice('Lainnya')
  ]);

  // Cocok dengan headerMap['tester_role'] (/peran/i)
  // PENTING: Pilihan disambungkan ke sec2A..sec2D setelah seluruh PageBreakItem dibuat.
  var roleItem = form.addMultipleChoiceItem()
    .setTitle('Peran Penguji (Menentukan Skenario Pengujian)')
    .setHelpText(
      'Pilih peran sesuai akun atau skenario uji yang Anda jalankan. ' +
      'Portal internal dapat diakses melalui rute kanonik /p/tv-8f4a2c atau pintasan Ctrl+Shift+L / klik 3x logo VETA.'
    )
    .setRequired(true);

  // ==========================================================================
  // BAGIAN 2A: PUBLIK / PETERNAK (5 TC: TC-002, TC-003, TC-005, TC-009, TC-010)
  // ==========================================================================
  var sec2A = form.addPageBreakItem()
    .setTitle('Bagian 2A — Skenario Uji Publik / Peternak (5 Kasus Uji)')
    .setHelpText(
      'Pengujian pada Portal Publik (/) tanpa login. Pastikan fitur publik berjalan lancar dan tidak ada ' +
      'kebocoran data sensitif maupun akses internal yang terbuka untuk umum.'
    );

  addTcQuestion(
    form,
    'TC-002',
    'Eksplorasi Peta WebGIS Publik & Filter Layer Tematik Peternakan',
    '1. Buka Portal Publik TernakVerse (/).\n' +
    '2. Aktifkan/nonaktifkan layer umum (Batas Wilayah, Heatmap Populasi, Titik Fasilitas).\n' +
    '3. Klik salah satu poligon kecamatan untuk melihat ringkasan statistik publik.\n' +
    'Ekspektasi: Peta dan tooltip kecamatan responsif tanpa menampilkan data sensitif/pribadi (zero data leakage).',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-003',
    'Visualisasi Sebaran Penyakit Hewan & Zonasi Risiko Penyakit',
    '1. Aktifkan layer sebaran penyakit hewan publik pada peta WebGIS (/).\n' +
    '2. Terapkan filter jenis penyakit (Semua Penyakit, PMK, dan LSD) dan komoditas.\n' +
    '3. Periksa zona risiko choropleth (Bahaya / Merah, Waspada / Kuning, Aman / Hijau), ringkasan status desa, dan penanda kasus proporsional (PMK lingkaran / LSD berlian).\n' +
    'Ekspektasi: Zona risiko choropleth dan penanda kasus tampil presisi di atas peta serta mudah dipahami peternak/masyarakat.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-005',
    'Interaksi Asisten AI Veteriner VETA & Layanan CS Puskeswan',
    '1. Buka drawer Asisten AI VETA di sudut kanan bawah portal publik (/).\n' +
    '2. Ajukan pertanyaan tentang populasi ternak Banyumas atau gejala penyakit + kontak Puskeswan terdekat.\n' +
    'Ekspektasi: VETA merespons secara streaming dengan rujukan data akurat serta menampilkan kontak CS Puskeswan yang aktif.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-009',
    'Uji Keamanan Akses Publik & Penolakan URL Admin/Internal',
    '1. Pastikan tidak ada tombol login atau tautan portal admin yang terekspos di tampilan publik (/).\n' +
    '2. Uji akses paksa ke URL internal/admin (mis. /internal/admin, /p/tv-8f4a2c/ruang, /p/tv-8f4a2c/audit) tanpa login.\n' +
    'Ekspektasi: Tidak ada tombol login publik dan seluruh URL admin/internal tertolak aman (dialihkan/403/404).',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-010',
    'Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',
    '1. Akses portal publik (/) melalui layar smartphone/tablet atau jendela browser sempit.\n' +
    '2. Uji geser/zoom peta sentuh, drawer VETA AI, dan pergantian mode gelap/terang.\n' +
    'Ekspektasi: Tata letak rapi tanpa scroll horizontal dan teks/tombol mudah disentuh.',
    TC_STATUS_CHOICES
  );

  // ==========================================================================
  // BAGIAN 2B: STAFF DINAS READ-ONLY (8 TC: TC-001..TC-005, TC-008..TC-010)
  // ==========================================================================
  var sec2B = form.addPageBreakItem()
    .setTitle('Bagian 2B — Skenario Uji Staff Dinas Mode Baca-Saja (8 Kasus Uji)')
    .setHelpText(
      'Pengujian dengan akun Staff Dinas (Read-Only + Ekspor). Fokus pada Peta WebGIS Dinas (/p/tv-8f4a2c/peta), ' +
      'Dashboard Eksekutif (/p/tv-8f4a2c/eksekutif), VETA AI, dan Ekspor Laporan Analitik & Matriks CSV.'
    );

  addTcQuestion(
    form,
    'TC-001',
    'Autentikasi Staff Dinas & Isolasi Hak Akses RBAC',
    '1. Masuk melalui portal internal (/p/tv-8f4a2c atau Ctrl+Shift+L / klik 3x logo VETA) dengan akun Staff Dinas.\n' +
    '2. Verifikasi pengalihan sesi otomatis ke Peta WebGIS Dinas (/p/tv-8f4a2c/peta).\n' +
    'Ekspektasi: Login berhasil, menu baca-saja & ekspor tampil, dan menu ubah/input/admin tidak tersedia.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-002',
    'Eksplorasi Peta WebGIS Dinas & Filter Layer Tematik',
    '1. Pada /p/tv-8f4a2c/peta, aktifkan/nonaktifkan layer tematik (Populasi, Penyakit, Fasilitas RPH/Puskeswan).\n' +
    '2. Klik poligon kecamatan untuk membuka panel drill-down statistik.\n' +
    'Ekspektasi: Poligon dan drill-down menampilkan angka kuantil serta detail kecamatan dengan akurat.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-003',
    'Visualisasi Sebaran Penyakit Hewan & Zonasi Risiko EWS',
    '1. Tinjau layer surveilans penyakit hewan pada Portal Dinas (/p/tv-8f4a2c/peta).\n' +
    '2. Gunakan opsi filter Semua Penyakit, PMK, atau LSD serta periksa zona risiko choropleth (Bahaya / Merah, Waspada / Kuning, Aman / Hijau), ringkasan EWS tingkat desa, dan penanda kasus (PMK lingkaran / LSD berlian).\n' +
    'Ekspektasi: Zona risiko dan status tingkat keparahan wabah EWS tergambar presisi dan mudah dipantau.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-004',
    'Rekapitulasi Statistik Populasi & Dashboard Eksekutif',
    '1. Buka Dashboard Eksekutif (/p/tv-8f4a2c/eksekutif).\n' +
    '2. Ubah filter tahun, triwulan, komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam), dan kecamatan.\n' +
    'Ekspektasi: Angka KPI dan grafik tren/perbandingan terbarui secara reaktif dan konsisten.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-005',
    'Interaksi Asisten AI Veteriner VETA & Rujukan Data Internal',
    '1. Buka drawer VETA AI dari Portal Dinas / Dashboard Eksekutif.\n' +
    '2. Ajukan pertanyaan teknis (mis. populasi sapi perah kecamatan tertentu atau kontak CS Puskeswan).\n' +
    'Ekspektasi: VETA menjawab relevan secara streaming dengan kutipan sumber data geospasial yang valid.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-008',
    'Ekspor Laporan Analitik & Matriks CSV di Dashboard Eksekutif',
    '1. Buka Dashboard Eksekutif (/p/tv-8f4a2c/eksekutif).\n' +
    '2. Uji 6 tombol Ekspor CSV yang tersedia (Ekspor Ringkasan Analitik (CSV), Ekspor Matriks CSV, serta Ekspor CSV pada panel Tren Penyakit, Komparasi Produksi, Peringkat Wilayah, dan Proporsi Komoditas).\n' +
    'Ekspektasi: Seluruh berkas CSV terunduh utuh dengan format rapi dan angka selaras dengan dashboard. (Catatan: Tombol ekspor PDF, Excel Multi-Sheet, KUGI, dan ISO 19115 XML berada di /p/tv-8f4a2c/ruang untuk Admin Dinas & Super Admin).',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-009',
    'Uji Keamanan Batasan Mode Baca-Saja (Penolakan URL Admin & Audit)',
    '1. Pastikan Staff Dinas tidak memiliki tombol tambah/edit/hapus data.\n' +
    '2. Uji akses paksa ke URL ruang admin (/p/tv-8f4a2c/ruang) atau Audit Trail (/p/tv-8f4a2c/audit).\n' +
    'Ekspektasi: Akses ditolak (403/redirect aman) sesuai prinsip Read-Only Staff Dinas.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-010',
    'Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',
    '1. Uji tampilan Peta WebGIS Dinas dan Dashboard Eksekutif di desktop dan perangkat mobile.\n' +
    '2. Uji pergantian tema gelap/terang dan interaksi filter saat layar diperkecil.\n' +
    'Ekspektasi: Grafik, peta, dan panel filter beradaptasi baik tanpa overflow atau tumpang tindih.',
    TC_STATUS_CHOICES
  );

  // ==========================================================================
  // BAGIAN 2C: ADMIN DINAS OPERASIONAL (9 TC: TC-001..TC-005, TC-007..TC-010)
  // ==========================================================================
  var sec2C = form.addPageBreakItem()
    .setTitle('Bagian 2C — Skenario Uji Admin Dinas Operasional (9 Kasus Uji)')
    .setHelpText(
      'Pengujian dengan akun Admin Dinas di Panel Admin Operasional (/p/tv-8f4a2c/ruang). ' +
      'Menu aktif: Dashboard, Data Peternakan, Produksi Komoditas, Input Data Baru (Survei Triwulanan), ' +
      'Monitoring EWS, Fasilitas RPH, Evaluasi UAT, Ekspor Laporan, Pengaturan Akun. ' +
      'Menu Super Admin (Master Data, CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan, Audit Trail) harus TIDAK tersedia.'
    );

  addTcQuestion(
    form,
    'TC-001',
    'Autentikasi Admin Dinas & Isolasi Menu Operasional RBAC',
    '1. Login menggunakan akun Admin Dinas ke /p/tv-8f4a2c.\n' +
    '2. Verifikasi pengalihan ke Panel Admin Operasional (/p/tv-8f4a2c/ruang).\n' +
    '3. Pastikan menu operasional & Evaluasi UAT muncul, sedangkan Master Data, CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan, dan Audit Trail TIDAK muncul.\n' +
    'Ekspektasi: Menu sidebar terfilter akurat sesuai kewenangan Admin Dinas.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-002',
    'Eksplorasi Peta WebGIS, Monitoring EWS & Fasilitas RPH',
    '1. Periksa tab Monitoring EWS dan tab Fasilitas RPH di Panel Admin.\n' +
    '2. Buka Peta WebGIS (/p/tv-8f4a2c/peta) dan pastikan titik Fasilitas RPH serta layer tematik tampil selaras.\n' +
    'Ekspektasi: Data Fasilitas RPH, EWS, dan visualisasi poligon/titik peta tersinkronisasi lancar.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-003',
    'Visualisasi Sebaran Penyakit Hewan, Pencatatan Kasus & Zonasi Risiko EWS',
    '1. Buka data kasus penyakit di tab Data Peternakan / Monitoring EWS.\n' +
    '2. Uji filter Semua Penyakit, PMK, dan LSD, catat atau perbarui status kasus penyakit hewan, lalu verifikasi zona risiko choropleth (Bahaya / Merah, Waspada / Kuning, Aman / Hijau), ringkasan EWS tingkat desa, dan penanda kasus (PMK lingkaran / LSD berlian).\n' +
    'Ekspektasi: Perubahan status kasus tersimpan dan indikator zonasi risiko EWS diperbarui akurat.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-004',
    'Rekapitulasi Statistik Populasi, Data Peternakan & Produksi Komoditas',
    '1. Tinjau tab Dashboard, Data Peternakan, dan Produksi Komoditas.\n' +
    '2. Uji filter dan tambah/ubah entri produksi komoditas atau populasi.\n' +
    'Ekspektasi: Tabel, paginasi, dan ringkasan statistik rekapitulasi konsisten.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-005',
    'Interaksi Asisten AI Veteriner VETA & Verifikasi Jawaban Operasional',
    '1. Buka drawer Asisten AI VETA dari antarmuka portal.\n' +
    '2. Uji pertanyaan terkait data populasi, kasus penyakit, maupun rujukan CS Puskeswan.\n' +
    'Ekspektasi: Respons AI cepat, relevan, dan selaras dengan data operasional terkini.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-007',
    'Pencatatan Survei Triwulanan, Input Data Baru & Data Fasilitas RPH',
    '1. Buka tab Input Data Baru (Survei Triwulanan) di /p/tv-8f4a2c/ruang.\n' +
    '2. Input data populasi & kasus penyakit pada kecamatan terpilih (termasuk pengujian nilai 0).\n' +
    '3. Periksa pula pembaruan operasional pada tab Fasilitas RPH.\n' +
    'Ekspektasi: Survei triwulanan tersimpan (mendukung reset angka 0) dan interval kuantil WebGIS langsung terbarui.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-008',
    'Ekspor Laporan Resmi Lintas Modul & Evaluasi UAT',
    '1. Buka tab Ekspor Laporan di /p/tv-8f4a2c/ruang dan unduh format PDF, Excel Multi-Sheet, KUGI, serta ISO 19115 XML.\n' +
    '2. Buka tab Evaluasi UAT (/p/tv-8f4a2c/evaluasi) untuk meninjau dasbor metrik & ekspor laporan UAT.\n' +
    'Ekspektasi: Seluruh berkas ekspor terunduh lengkap dan data dasbor Evaluasi UAT tampil normal.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-009',
    'Uji Keamanan Batasan Akses Super Admin (Tata Kelola, Manajemen Akun & Audit)',
    '1. Uji akses langsung ke URL khusus Super Admin seperti /p/tv-8f4a2c/audit.\n' +
    '2. Pastikan Admin Dinas tidak dapat mengakses Master Data, CS Puskeswan, Manajemen Akun, RBAC, dan Tata Kelola & Keamanan.\n' +
    'Ekspektasi: Akses ditolak (403 Forbidden) tanpa kebocoran data konfigurasi sistem.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-010',
    'Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',
    '1. Uji navigasi sidebar Admin Dinas, formulir Input Data Baru, dan tabel Fasilitas RPH di layar desktop/mobile.\n' +
    '2. Uji pergantian tema gelap/terang dan Pengaturan Akun.\n' +
    'Ekspektasi: Antarmuka responsif tanpa elemen terpotong dan tetap nyaman dioperasikan.',
    TC_STATUS_CHOICES
  );

  // ==========================================================================
  // BAGIAN 2D: SUPER ADMIN TATA KELOLA (10 TC LENGKAP: TC-001..TC-010)
  // ==========================================================================
  var sec2D = form.addPageBreakItem()
    .setTitle('Bagian 2D — Skenario Uji Super Admin Tata Kelola Lengkap (10 Kasus Uji)')
    .setHelpText(
      'Pengujian penuh seluruh modul sistem dengan akun Super Admin (/p/tv-8f4a2c/ruang): seluruh fitur Admin Dinas ' +
      'ditambah 4 menu berlabel [SA] di sidebar (CS Puskeswan, Manajemen Akun, Role & Permission dengan matriks 39/39 izin lintas 10 modul serta kontrol modul Evaluasi UAT, dan Tata Kelola & Keamanan: Konversi Pakan HMT, Firewall IP, Mode Pemeliharaan, Backup/Restore), ' +
      'ditambah menu Master Data (Komoditas, Penyakit, RPH) serta tautan Audit Trail (/p/tv-8f4a2c/audit).'
    );

  addTcQuestion(
    form,
    'TC-001',
    'Autentikasi Super Admin & Verifikasi Akses Penuh RBAC',
    '1. Login menggunakan akun Super Admin melalui /p/tv-8f4a2c.\n' +
    '2. Periksa seluruh menu navigasi di /p/tv-8f4a2c/ruang: fitur operasional PLUS 4 menu berlabel [SA] (CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan), Master Data, dan Audit Trail.\n' +
    'Ekspektasi: Seluruh modul Super Admin aktif dan tidak ada error otorisasi.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-002',
    'Eksplorasi Peta WebGIS, Drill-Down Kecamatan & Layer Fasilitas',
    '1. Periksa Peta WebGIS (/p/tv-8f4a2c/peta) dan Portal Publik (/?preview=1).\n' +
    '2. Verifikasi layer tematik, tooltip kuantil, serta sinkronisasi titik fasilitas RPH dan Puskeswan.\n' +
    'Ekspektasi: Layer peta, basemap, dan metadata poligon berjalan presisi.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-003',
    'Visualisasi Sebaran Penyakit Hewan, Monitoring EWS & Zonasi Risiko',
    '1. Buka tab Monitoring EWS dan peta sebaran penyakit.\n' +
    '2. Uji filter Semua Penyakit, PMK, dan LSD serta periksa akurasi zona risiko choropleth (Bahaya / Merah, Waspada / Kuning, Aman / Hijau), ringkasan status desa, dan penanda kasus (PMK lingkaran / LSD berlian).\n' +
    'Ekspektasi: Deteksi dini EWS dan visualisasi zonasi risiko penyakit berfungsi konsisten.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-004',
    'Rekapitulasi Statistik Populasi, Produksi Komoditas & Dashboard Eksekutif',
    '1. Bandingkan metrik pada tab Dashboard / Data Peternakan / Produksi Komoditas dengan /p/tv-8f4a2c/eksekutif.\n' +
    '2. Uji filter dinamis lintas komoditas dan tahun.\n' +
    'Ekspektasi: Agregasi data antar modul identik dan grafik diperbarui cepat (cache & partial reload bekerja baik).',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-005',
    'Interaksi Asisten AI Veteriner VETA & Integrasi CS Puskeswan',
    '1. Buka drawer VETA AI dan ajukan pertanyaan tentang populasi ternak serta kontak layanan Puskeswan Banyumas.\n' +
    '2. Pastikan nomor/kontak CS Puskeswan yang ditampilkan sesuai dengan data di menu CS Puskeswan.\n' +
    'Ekspektasi: Jawaban streaming VETA akurat dan merujuk data CS Puskeswan terbaru.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-006',
    'Pengelolaan Master Data (Komoditas, Penyakit, RPH) & CS Puskeswan',
    '1. Buka menu Master Data: uji pengelolaan master Komoditas, Penyakit, dan RPH.\n' +
    '2. Buka menu CS Puskeswan: uji tambah/ubah/aktifkan kontak CS Puskeswan Banyumas.\n' +
    'Ekspektasi: Perubahan tersimpan di basis data dan langsung terefleksi pada modul terkait serta VETA AI.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-007',
    'Pencatatan Survei Triwulanan & Pembaruan Populasi',
    '1. Buka tab Input Data Baru (Survei Triwulanan) dan lakukan upsert data populasi & kasus penyakit (uji angka 0).\n' +
    '2. Verifikasi pembaruan kuantil pada peta dan catatan aktivitas.\n' +
    'Ekspektasi: Survei triwulanan tersimpan bersih tanpa kendala validasi.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-008',
    'Ekspor Laporan Resmi Lintas Modul & Manajemen Evaluasi UAT',
    '1. Uji ekspor PDF, Excel Multi-Sheet, KUGI, dan ISO 19115 XML.\n' +
    '2. Buka tab Evaluasi UAT (/p/tv-8f4a2c/evaluasi) dan uji fitur pratinjau, impor spreadsheet UAT, maupun unduh laporan UAT.\n' +
    'Ekspektasi: Seluruh ekspor dan manajemen evaluasi UAT berjalan lancar tanpa error.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-009',
    'Tata Kelola Kebijakan Sistem, Firewall IP, RBAC (39/39 Izin / 10 Modul + Evaluasi UAT) & Audit Trail',
    '1. Buka menu Tata Kelola & Keamanan: uji parameter Konversi Pakan HMT, Firewall IP, Mode Pemeliharaan (Super Admin tetap bypass), dan Backup/Restore.\n' +
    '2. Buka Manajemen Akun serta Role & Permission (verifikasi matriks 39/39 izin lintas 10 modul pada UI Role & Permission serta kontrol modul Evaluasi UAT).\n' +
    '3. Buka Audit Trail (/p/tv-8f4a2c/audit) dan pastikan seluruh aksi tercatat lengkap.\n' +
    'Ekspektasi: Seluruh fitur governance, RBAC, keamanan akses, dan audit log berfungsi presisi.',
    TC_STATUS_CHOICES
  );

  addTcQuestion(
    form,
    'TC-010',
    'Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',
    '1. Uji seluruh tampilan Super Admin (termasuk Master Data, Role & Permission, Tata Kelola & Audit Trail) di desktop & mobile.\n' +
    '2. Verifikasi mode gelap/terang, keterbacaan tabel lebar, dan waktu muat halaman.\n' +
    'Ekspektasi: Tata letak konsisten, bebas overflow horizontal, dan kinerja tetap responsif.',
    TC_STATUS_CHOICES
  );

  // ==========================================================================
  // BAGIAN 3: EVALUASI SUS (10 ITEM), REKOMENDASI GO-LIVE, TEMUAN & BUKTI
  // ==========================================================================
  var sec3 = form.addPageBreakItem()
    .setTitle('Bagian 3 — Survei Usability (SUS) & Rekomendasi Kelayakan Sistem')
    .setHelpText(
      'Berikan penilaian Anda terhadap kemudahan penggunaan TernakVerse menggunakan skala 1 (Sangat Tidak Setuju) ' +
      'hingga 5 (Sangat Setuju), lalu isi rekomendasi peluncuran dan lampirkan temuan teknis jika ada.'
    );

  // 10 Pertanyaan Resmi SUS (cocok dengan UatService::SUS_QUESTIONS & susPatterns 1..10)
  var susQuestions = [
    { num: '01', text: 'Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse).' },
    { num: '02', text: 'Saya merasa sistem ini terlalu rumit untuk digunakan.' },
    { num: '03', text: 'Saya merasa sistem ini mudah digunakan.' },
    { num: '04', text: 'Saya membutuhkan bantuan teknis dari orang lain untuk dapat menggunakan sistem ini.' },
    { num: '05', text: 'Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik.' },
    { num: '06', text: 'Saya merasa ada terlalu banyak hal yang tidak konsisten pada sistem ini.' },
    { num: '07', text: 'Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat.' },
    { num: '08', text: 'Saya merasa sistem ini sangat membingungkan / canggung saat digunakan.' },
    { num: '09', text: 'Saya merasa sangat percaya diri menggunakan sistem ini.' },
    { num: '10', text: 'Saya perlu mempelajari banyak hal terlebih dahulu sebelum dapat menggunakan sistem ini.' }
  ];

  for (var i = 0; i < susQuestions.length; i++) {
    var q = susQuestions[i];
    form.addScaleItem()
      .setTitle('[SUS-' + q.num + '] ' + q.text)
      .setBounds(1, 5)
      .setLabels('Sangat Tidak Setuju', 'Sangat Setuju')
      .setRequired(true);
  }

  // Cocok dengan headerMap['go_live_recommendation'] (/rekomendasi|go-live|peluncuran/i)
  var recItem = form.addMultipleChoiceItem()
    .setTitle('Rekomendasi Kelayakan Peluncuran Sistem (Go-Live)')
    .setRequired(true);
  recItem.setChoices([
    recItem.createChoice('LULUS PENUH (Go-Live Ready) — Siap digunakan operasional dinas & publik tanpa kendala kritis'),
    recItem.createChoice('LULUS BERSYARAT (Conditional Pass) — Layak pilot project dengan penyempurnaan minor'),
    recItem.createChoice('BELUM LULUS (Hold / Remediasi) — Ditemukan kendala kritis yang wajib diperbaiki terlebih dahulu')
  ]);

  // Cocok dengan headerMap['technical_findings'] (/temuan|kendala|bug/i)
  form.addParagraphTextItem()
    .setTitle('Temuan Teknis / Kendala / Bug yang Ditemukan (Opsional)')
    .setHelpText(
      'Tuliskan kode TC (mis. TC-007), langkah kejadian, pesan error, atau perilaku tidak sesuai jika ada. ' +
      'Kosongkan atau isi "-" jika seluruh skenario berjalan lancar.'
    )
    .setRequired(false);

  // PLACEHOLDER WAJIB UNTUK FILE UPLOAD (FormApp tidak menyediakan item upload file)
  form.addParagraphTextItem()
    .setTitle('⚠️ [GANTI ITEM INI DENGAN PERTANYAAN UPLOAD FILE BUKTI SCREENSHOT] (Hapus item ini lalu klik \'+\' -> Upload file)')
    .setHelpText(
      'INSTRUKSI PEMBUAT FORM (15 detik): Hapus item placeholder ini di editor Google Form, lalu klik tombol "+" ' +
      'tepat setelah "Temuan Teknis / Kendala / Bug" -> pilih jenis pertanyaan "Upload file" -> atur PNG/JPG/PDF, ' +
      'maks 5 file, maks 10 MB, dan biarkan Opsional (tidak wajib diisi).'
    )
    .setRequired(false);

  // Cocok dengan headerMap['development_feedback'] (/kritik|saran|masukan/i)
  form.addParagraphTextItem()
    .setTitle('Kritik, Saran, dan Masukan Pengembangan TernakVerse')
    .setHelpText('Tuliskan usulan perbaikan tampilan, alur kerja kedinasan, atau kebutuhan fitur lanjutan.')
    .setRequired(false);

  // ==========================================================================
  // PENYAMBUNGAN BRANCHING NAVIGASI (HARUS DIJALANKAN SETELAH SEMUA PAGEBREAK ADA)
  // ==========================================================================
  // PENTING — Semantik PageBreakItem.setGoToPage() pada Google Apps Script:
  // `pageBreakX.setGoToPage(target)` mengatur tujuan navigasi di AKHIR section
  // SEBELUM `pageBreakX` (bukan di akhir section yang dimulai oleh `pageBreakX`!).
  //
  // Urutan halaman fisik Form:
  //   Section 1 (Awal) -> [sec2A] -> Isi 2A -> [sec2B] -> Isi 2B -> [sec2C] -> Isi 2C -> [sec2D] -> Isi 2D -> [sec3] -> Isi 3
  //
  // Karena itu:
  // - Akhir Section 1: dikendalikan oleh `roleItem.setChoices(...)` (lompat ke sec2A / sec2B / sec2C / sec2D).
  // - Akhir Section 2A: berada tepat sebelum `sec2B`, sehingga `sec2B.setGoToPage(sec3)` melompati 2B/2C/2D menuju Bagian 3.
  // - Akhir Section 2B: berada tepat sebelum `sec2C`, sehingga `sec2C.setGoToPage(sec3)` melompati 2C/2D menuju Bagian 3.
  // - Akhir Section 2C: berada tepat sebelum `sec2D`, sehingga `sec2D.setGoToPage(sec3)` melompati 2D menuju Bagian 3.
  // - Akhir Section 2D: secara alami berlanjut ke `sec3` (CONTINUE).
  roleItem.setChoices([
    roleItem.createChoice('Publik / Peternak / Masyarakat Umum (5 Kasus Uji — Tanpa Login)', sec2A),
    roleItem.createChoice('Staff Dinas — Mode Baca-Saja & Ekspor (8 Kasus Uji)', sec2B),
    roleItem.createChoice('Admin Dinas — Operasional Panel Dinas (9 Kasus Uji)', sec2C),
    roleItem.createChoice('Super Admin — Tata Kelola & RBAC Lengkap (10 Kasus Uji)', sec2D)
  ]);

  sec2B.setGoToPage(sec3);
  sec2C.setGoToPage(sec3);
  sec2D.setGoToPage(sec3);
  sec3.setGoToPage(FormApp.PageNavigationType.CONTINUE);

  // ==========================================================================
  // LOG HASIL & PANDUAN 15 DETIK AKTIVASI UPLOAD FILE
  // ==========================================================================
  Logger.log('====================================================================');
  Logger.log('BERHASIL MEMBUAT GOOGLE FORM & GOOGLE SHEET UAT TERNAKVERSE (4 ROLE)');
  Logger.log('====================================================================');
  Logger.log('1. Edit URL (Buka ini dulu untuk aktivasi Upload File):');
  Logger.log('   ' + form.getEditUrl());
  Logger.log('2. Published / Response URL (Bagikan 1 tautan ini ke semua responden):');
  Logger.log('   ' + form.getPublishedUrl());
  Logger.log('3. Google Sheet Respons (Terhubung otomatis):');
  Logger.log('   ' + spreadsheet.getUrl());
  Logger.log('--------------------------------------------------------------------');
  Logger.log('LANGKAH WAJIB 15 DETIK (KARENA APPS SCRIPT TIDAK MENYEDIAKAN UPLOAD FILE OTOMATIS):');
  Logger.log('1) Buka Edit URL di atas.');
  Logger.log('2) Gulir ke Bagian 3 -> cari item "⚠️ [GANTI ITEM INI DENGAN PERTANYAAN UPLOAD FILE BUKTI SCREENSHOT]".');
  Logger.log('3) Klik item tersebut -> klik ikon Tong Sampah (Hapus).');
  Logger.log('4) Pastikan kursor aktif di pertanyaan "Temuan Teknis / Kendala / Bug", klik tombol "+" (Tambah pertanyaan).');
  Logger.log('5) Ubah tipe pertanyaan menjadi "Upload file" -> klik "Lanjutkan".');
  Logger.log('6) Isi judul: "Bukti Screenshot / Dokumentasi Pengujian (Opsional)".');
  Logger.log('7) Aktifkan "Izinkan hanya jenis file tertentu" -> centang Gambar dan PDF; Maks 5 file; Maks 10 MB; biarkan Opsional.');
  Logger.log('8) Uji Pratinjau (ikon Mata) untuk keempat cabang peran sebelum link dibagikan.');
  Logger.log('====================================================================');
}

/**
 * Helper menambahkan pertanyaan Multiple Choice status eksekusi Test Case.
 * Catatan keselarasan regex `UatService.php`:
 * - Jangan menyertakan kata `peran`, `temuan`, `kendala`, `bug`, `kritik`, `saran`,
 *   `masukan`, `rekomendasi`, `go-live`, `peluncuran`, `instansi`, `unit kerja`, `kelompok`
 *   pada judul pertanyaan TC agar parser kolom tidak salah mengenali kolom TC.
 */
function addTcQuestion(form, tcCode, tcTitle, helpText, choices) {
  var item = form.addMultipleChoiceItem()
    .setTitle('[' + tcCode + '] ' + tcTitle)
    .setHelpText(helpText)
    .setRequired(true);

  var choiceObjects = [];
  for (var i = 0; i < choices.length; i++) {
    choiceObjects.push(item.createChoice(choices[i]));
  }
  item.setChoices(choiceObjects);
  return item;
}
