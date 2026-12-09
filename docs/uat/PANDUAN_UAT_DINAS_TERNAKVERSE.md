# Panduan Resmi User Acceptance Testing (UAT) — TernakVerse Kabupaten Banyumas

**Dokumen Operasional Pengujian Sistem WebGIS Peternakan Terpadu**  
**Sasaran Pengguna:** Aparatur Dinas Pertanian & Ketahanan Pangan / Bidang Peternakan & Kesehatan Hewan Kabupaten Banyumas, Staf Puskeswan, serta Perwakilan Kelompok Peternak  
**Format Formulir:** 1 Tautan Google Form Terpadu (Percabangan Otomatis 4 Peran)  

---

## Daftar Isi

1. [Bab 1 — Pendahuluan & Gambaran Umum Pengujian](#bab-1--pendahuluan--gambaran-umum-pengujian)
2. [Bab 2 — Persiapan Akses Portal & Cara Masuk Aparatur (Stealth Login)](#bab-2--persiapan-akses-portal--cara-masuk-aparatur-stealth-login)
3. [Bab 3 — Panduan Uji Peran Publik / Peternak (Bagian 2A: 5 Kasus Uji)](#bab-3--panduan-uji-peran-publik--peternak-bagian-2a-5-kasus-uji)
4. [Bab 4 — Panduan Uji Peran Staff Dinas Baca-Saja (Bagian 2B: 8 Kasus Uji)](#bab-4--panduan-uji-peran-staff-dinas-baca-saja-bagian-2b-8-kasus-uji)
5. [Bab 5 — Panduan Uji Peran Admin Dinas Operasional (Bagian 2C: 9 Kasus Uji)](#bab-5--panduan-uji-peran-admin-dinas-operasional-bagian-2c-9-kasus-uji)
6. [Bab 6 — Panduan Uji Peran Super Admin Tata Kelola Lengkap (Bagian 2D: 10 Kasus Uji)](#bab-6--panduan-uji-peran-super-admin-tata-kelola-lengkap-bagian-2d-10-kasus-uji)
7. [Bab 7 — Cara Mengisi Google Form, Skala SUS (Ganjil vs Genap) & Upload Bukti](#bab-7--cara-mengisi-google-form-skala-sus-ganjil-vs-genap--upload-bukti)
8. [Bab 8 — Matriks Ringkas Kasus Uji & Alur Tindak Lanjut Panitia](#bab-8--matriks-ringkas-kasus-uji--alur-tindak-lanjut-panitia)

---

## Bab 1 — Pendahuluan & Gambaran Umum Pengujian

### 1.1 Tujuan Dokumen
Panduan ini disusun agar Bapak/Ibu aparatur Dinas, petugas Puskeswan, dan perwakilan peternak di Kabupaten Banyumas dapat menguji seluruh layanan sistem **TernakVerse** secara terstruktur sebelum sistem diluncurkan secara resmi (*Go-Live*). Setiap langkah dilengkapi gambar tampilan layar aktual, tanda keberhasilan yang mudah dikenali, serta cara pencatatan ke dalam Google Form resmi UAT.

### 1.2 Alur 1 Tautan untuk 4 Peran Otomatis
Penguji tidak perlu mencari formulir yang berbeda-beda. Panitia hanya membagikan **1 tautan Google Form** (`UAT & Evaluasi Kepuasan Pengguna — TernakVerse Banyumas`) dengan alur otomatis sebagai berikut:

1. **Bagian 1 — Identitas Penguji & Lingkungan Pengujian**: Penguji mengisi Nama Lengkap, Instansi/Unit Kerja/Kelompok Ternak, Perangkat Uji, Peramban (*Browser*), dan memilih **Peran Penguji**.
2. **Bagian 2 — Skenario Kasus Uji (Otomatis sesuai peran)**:
   - **Bagian 2A (`Publik / Peternak`)** — **5 Kasus Uji**: `TC-002`, `TC-003`, `TC-005`, `TC-009`, `TC-010`.
   - **Bagian 2B (`Staff Dinas` — Mode Baca-Saja & Ekspor)** — **8 Kasus Uji**: `TC-001`, `TC-002`, `TC-003`, `TC-004`, `TC-005`, `TC-008`, `TC-009`, `TC-010`.
   - **Bagian 2C (`Admin Dinas` — Operasional Panel Dinas)** — **9 Kasus Uji**: `TC-001`, `TC-002`, `TC-003`, `TC-004`, `TC-005`, `TC-007`, `TC-008`, `TC-009`, `TC-010`.
   - **Bagian 2D (`Super Admin` — Tata Kelola & RBAC Lengkap)** — **10 Kasus Uji**: `TC-001` s.d. `TC-010`.
3. **Bagian 3 — Survei Usability (SUS) & Rekomendasi Kelayakan Sistem**: Seluruh penguji otomatis diarahkan ke halaman akhir ini untuk mengisi 10 penilaian kemudahan penggunaan (SUS), Rekomendasi Peluncuran (*Go-Live*), Temuan Teknis/Kendala, **Upload File Bukti Screenshot (Opsional)**, dan Saran Pengembangan.

### 1.3 Persiapan Wajib Sebelum Menguji (Akun Google & Perangkat)
> **PENTING — Wajib Login Akun Google/Gmail di Peramban:**  
> Google Form UAT TernakVerse dilengkapi fitur **Upload File Bukti Screenshot (Opsional)** agar penguji dapat melampirkan tangkapan layar apabila menemukan kendala atau tampilan kurang tepat. Karena ketentuan keamanan Google Drive, penguji **wajib membuka tautan Google Form dalam keadaan sudah masuk (login) ke akun Google / Gmail** pada peramban (Chrome, Edge, Safari, atau Firefox) yang digunakan.

**Perlengkapan yang perlu disiapkan:**
- Tautan portal TernakVerse dan tautan Google Form UAT dari Panitia.
- Kartu/catatan akun uji (khusus penguji peran Staff Dinas, Admin Dinas, atau Super Admin):

```text
+-------------------------------------------------------------------+
| KOTAK KREDENSIAL PENGUJI (DIISI TERPISAH OLEH PANITIA UAT)        |
| Peran Uji   : [Publik (Tanpa Login) / Staff / Admin / SuperAdmin] |
| Email Uji   : [Email Uji: <diisi panitia sesuai peran>]           |
| Kata Sandi  : [Kata Sandi: dibagikan terpisah saat sesi UAT]      |
+-------------------------------------------------------------------+
```

---

## Bab 2 — Persiapan Akses Portal & Cara Masuk Aparatur (Stealth Login)

### 2.1 Mengapa Halaman Utama Tidak Menampilkan Tombol Login?
Demi keamanan sistem dan perlindungan data internal Dinas Kabupaten Banyumas, halaman utama publik (`/`) **sengaja tidak menampilkan tombol "Masuk / Login"** di bilah menu atas. Pengunjung umum langsung melihat layanan peta peternakan dan asisten virtual VETA tanpa terganggu tombol administrasi, sekaligus mencegah pihak yang tidak berkepentingan mencoba menebak pintu masuk internal.

![Tampilan Portal Publik TernakVerse tanpa tombol Login](assets/01_publik_webgis.png)
*Gambar 1: Tampilan Portal Publik TernakVerse (`/`) yang bersih tanpa tombol login publik.*

### 2.2 Dua Cara Masuk untuk Aparatur Dinas (Staff, Admin, Super Admin)
Aparatur Dinas yang bertugas menguji peran **Staff Dinas**, **Admin Dinas**, atau **Super Admin** dapat masuk melalui salah satu dari **dua cara resmi** berikut:

1. **Cara 1 — Melalui Tautan Portal Khusus Aparatur:**  
   Buka langsung tautan khusus portal aparatur yang dibagikan Panitia (alamat resmi: `/p/tv-8f4a2c` atau alamat khusus/subdomain Dinas yang tertera pada lembar undangan UAT).
2. **Cara 2 — Pintasan Tersembunyi (*Stealth Login*) dari Halaman Utama (`/`):**  
   Saat berada di halaman utama publik (`/`), lakukan salah satu aksi berikut:
   - Tekan tombol papan ketik **`Ctrl + Shift + L`** secara bersamaan, **ATAU**
   - **Klik 3 kali secara cepat pada Logo VETA** (ikon perisai/huruf V berwarna hijau zamrud) di pojok kiri atas layar.

Setelah salah satu cara dilakukan, jendela **Otorisasi Internal** akan muncul di tengah layar seperti gambar berikut:

![Jendela Otorisasi Internal Stealth Login Modal](assets/02_stealth_login_modal.png)
*Gambar 2: Jendela Otorisasi Internal (`Stealth Login`) untuk memasukkan Email Resmi Aparatur dan Kata Sandi.*

- **Tujuan:** Memastikan akses internal hanya terbuka bagi aparatur berwenang melalui pintu masuk khusus atau pintasan tersembunyi.
- **Langkah Pengujian:**
  1. Buka halaman utama `/` dan periksa bagian kanan atas (hanya tampil lencana `Warga Banyumas — Publik`, tanpa tombol Login).
  2. Gunakan tautan `/p/tv-8f4a2c` atau tekan `Ctrl + Shift + L` / klik 3x Logo VETA.
  3. Masukkan `[Email Uji: <diisi panitia>]` dan `[Kata Sandi: dibagikan terpisah saat sesi UAT]`, lalu klik **`Masuk ke Panel Operasional`**.
- **Tanda Berhasil:** Jendela Otorisasi Internal muncul mulus, proses masuk berhasil tanpa kendala, dan sistem otomatis mengarahkan aparatur ke halaman sesuai kewenangannya.
- **Cara Catat di Google Form:** Dicatat pada pertanyaan **`[TC-001]`** (untuk Staff Dinas, Admin Dinas, dan Super Admin) serta **`[TC-009]`** (untuk Publik yang memverifikasi tidak adanya tombol login terbuka).

---

## Bab 3 — Panduan Uji Peran Publik / Peternak (`Bagian 2A`: 5 Kasus Uji)

Peran ini ditujukan bagi peternak, masyarakat umum, atau penguji yang menilai layanan publik TernakVerse **tanpa masuk akun** pada alamat utama (`/`). Kasus uji pada **Bagian 2A** berjumlah **5 Kasus Uji**: `TC-002`, `TC-003`, `TC-005`, `TC-009`, dan `TC-010`.

### 3.1 `[TC-002]` Eksplorasi Peta WebGIS Publik & Filter Layer Tematik Peternakan
- **Tujuan:** Memastikan peta sebaran ternak Kabupaten Banyumas tampil jelas, dapat difilter berdasarkan kategori data maupun lapisan wilayah, dan tidak membocorkan data pribadi atau internal Dinas.
- **Langkah Pengujian:**
  1. Buka Portal Publik TernakVerse (`/`).
  2. Pada panel kiri **Data Peta**, coba klik tab **`Populasi`**, **`Penyakit`**, **`Produksi`**, dan **`Fasilitas`**, lalu pilih komoditas tertentu atau ketik pada kolom **Cari komoditas**.
  3. Pada bagian **Layer Peta**, aktifkan dan nonaktifkan sakelar **Batas Kabupaten**, **Batas Kecamatan (27 kecamatan)**, **Batas Desa (331 desa/kelurahan)**, **Heatmap Kepadatan Populasi**, dan **Fasilitas Peternakan**.
  4. Klik salah satu wilayah kecamatan di peta (misalnya Wangon, Cilongok, atau Sumbang) atau gunakan kolom pencarian **`Cari kecamatan / desa di Banyumas...`**.
- **Tanda Berhasil:** Peta citra satelit dan warna wilayah 27 kecamatan tampil rapi, filter merespons cepat, dan ringkasan statistik publik kecamatan tampil tanpa menampilkan data sensitif/pribadi.
- **Cara Catat di Google Form:** Pada **Bagian 2A**, pilih status untuk **`[TC-002]`** (*Passed* jika lancar sepenuhnya, *Passed with Notes* jika ada catatan minor, *Failed* jika peta macet/angka salah).

### 3.2 `[TC-003]` Visualisasi Sebaran Penyakit Hewan & Zonasi Risiko Penyakit
- **Tujuan:** Memastikan masyarakat dan peternak dapat memantau kondisi kesehatan hewan serta area kewaspadaan wabah melalui zona risiko choropleth dan penanda kasus penyakit.
- **Langkah Pengujian:**
  1. Pada panel **Data Peta**, klik tab **`Penyakit`**.
  2. Gunakan opsi filter jenis penyakit yang tersedia (**`Semua Penyakit`**, **`PMK`**, dan **`LSD`**) serta filter berdasarkan komoditas ternak.
  3. Periksa zona risiko choropleth di atas peta (**`Bahaya / Merah`**, **`Waspada / Kuning`**, **`Aman / Hijau`**), ringkasan status desa, serta penanda kasus proporsional (**PMK** berbentuk lingkaran / **LSD** berbentuk berlian).
- **Tanda Berhasil:** Sebaran zona risiko choropleth, ringkasan status desa, dan penanda kasus `PMK` / `LSD` tampil tepat di wilayah terdampak serta mudah dipahami peternak.
- **Cara Catat di Google Form:** Pilih status **`[TC-003]`** di **Bagian 2A**.

### 3.3 `[TC-005]` Interaksi Asisten AI Veteriner VETA & Layanan CS Puskeswan

![Drawer Asisten AI Veteriner VETA dengan daftar CS Puskeswan](assets/03_chatbot_veta_publik.png)
*Gambar 3: Tampilan layanan tanya-jawab VETA beserta menu CS Petugas Puskeswan (5 unit aktif) di pojok kanan bawah portal.*

- **Tujuan:** Menguji kejelasan informasi yang diberikan Asisten Spasial & Veteriner **VETA**, termasuk kemudahan menghubungi petugas **CS Puskeswan** resmi Banyumas.
- **Langkah Pengujian:**
  1. Klik gelembung **`Tanya Veta`** atau ikon VETA di sudut kanan bawah layar.
  2. Periksa daftar **`CS Petugas Puskeswan`** di bagian atas panel VETA untuk melihat 5 kontak unit Puskeswan aktif.
  3. Klik salah satu saran pertanyaan cepat atau ketik pertanyaan sendiri, misalnya: *"Berapa populasi sapi di Kecamatan Cilongok dan di mana kontak Puskeswan terdekat?"*, lalu kirim.
- **Tanda Berhasil:** Jawaban VETA muncul mengalir kata demi kata dengan bahasa yang santun, data jumlah ternak relevan dengan peta, serta kontak CS Puskeswan dapat dilihat dan dihubungi dengan jelas.
- **Cara Catat di Google Form:** Pilih status **`[TC-005]`** di **Bagian 2A**.

### 3.4 `[TC-009]` Uji Keamanan Akses Publik & Penolakan URL Admin/Internal
- **Tujuan:** Memastikan pengunjung umum tidak melihat tombol masuk aparatur dan tidak dapat membuka halaman internal Dinas secara paksa melalui bilah alamat peramban.
- **Langkah Pengujian:**
  1. Periksa seluruh layar Portal Publik (`/`) dan pastikan tidak ada tombol *Login* atau tautan ke panel admin.
  2. Pada bilah alamat peramban, coba ketik manual tautan internal seperti `/internal/admin`, `/p/tv-8f4a2c/ruang`, atau `/p/tv-8f4a2c/audit`, lalu tekan Enter.
- **Tanda Berhasil:** Sistem menolak akses secara aman (halaman dialihkan atau menampilkan pemberitahuan akses ditolak/tidak ditemukan) dan tidak ada satu pun data internal Dinas yang terbuka.
- **Cara Catat di Google Form:** Pilih status **`[TC-009]`** di **Bagian 2A**.

### 3.5 `[TC-010]` Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban

![Tampilan Portal Publik TernakVerse pada layar ponsel pintar](assets/09_mobile_webgis_responsive.png)
*Gambar 4: Tampilan responsif WebGIS TernakVerse pada layar ponsel pintar (`390x844`) dengan bilah pencarian, tombol filter bawah, dan ikon VETA.*

- **Tujuan:** Memastikan sistem nyaman digunakan melalui ponsel pintar (*smartphone*) peternak di lapangan maupun komputer kantor.
- **Langkah Pengujian:**
  1. Buka Portal Publik (`/`) melalui ponsel pintar atau perkecil ukuran jendela peramban di laptop hingga menyerupai layar ponsel.
  2. Uji geser (*pan*) dan perbesar/perkecil (*zoom*) peta dengan jari atau tetikus, buka tombol **`Filter & Layer`** di bawah layar, buka panel **VETA**, dan coba tombol pengganti **mode terang/gelap** (ikon bulan/matahari di kanan atas).
- **Tanda Berhasil:** Seluruh tombol dan teks terbaca jelas tanpa ada elemen yang terpotong atau memaksa layar digeser ke samping.
- **Cara Catat di Google Form:** Pilih status **`[TC-010]`** di **Bagian 2A**, lalu klik **Berikutnya** untuk langsung masuk ke **Bagian 3 (SUS & Rekomendasi)**.

---

## Bab 4 — Panduan Uji Peran Staff Dinas Baca-Saja (`Bagian 2B`: 8 Kasus Uji)

Peran **Staff Dinas** memiliki hak akses **Baca-Saja (*Read-Only*) dan Ekspor Laporan**. Staf dapat menganalisis peta detail, melihat dasbor eksekutif, bertanya ke VETA, dan mengunduh laporan resmi, namun **tidak diperkenankan mengubah data atau masuk ke menu pengelolaan Admin/Super Admin**. Bagian 2B memuat **8 Kasus Uji**: `TC-001`, `TC-002`, `TC-003`, `TC-004`, `TC-005`, `TC-008`, `TC-009`, dan `TC-010`.

### 4.1 `[TC-001]` Autentikasi Staff Dinas & Isolasi Hak Akses RBAC
- **Tujuan:** Memastikan akun Staff Dinas berhasil masuk dan diarahkan ke Peta WebGIS Dinas tanpa menampilkan menu ubah/hapus data maupun menu Admin.
- **Langkah Pengujian:**
  1. Masuk melalui tautan `/p/tv-8f4a2c` atau pintasan `Ctrl + Shift + L` / klik 3x Logo VETA menggunakan akun **Staff Dinas**.
  2. Amati halaman tujuan setelah berhasil masuk serta nama peran di pojok kanan atas (`Staff Dinas`).
- **Tanda Berhasil:** Pengguna otomatis diarahkan ke **Peta WebGIS Dinas** (`/p/tv-8f4a2c/peta`), muncul bilah **Ringkasan Eksekutif** di bagian atas, tombol **`Dashboard Analitik`**, dan tidak terdapat menu tambah/ubah/hapus data.
- **Cara Catat di Google Form:** Pada **Bagian 2B**, pilih status untuk **`[TC-001]`**.

### 4.2 `[TC-002]` & `[TC-003]` Peta WebGIS Dinas, Drill-Down Kecamatan & Surveilans Penyakit

![Tampilan Peta WebGIS Dinas untuk Staff Dinas dengan panel detail wilayah](assets/04_staff_peta_dinas.png)
*Gambar 5: Tampilan Peta WebGIS Dinas (`/p/tv-8f4a2c/peta`) memperlihatkan ringkasan eksekutif, status kasus tingkat desa, peringkat kecamatan, dan panel Detail Wilayah.*

- **Tujuan:** Menguji kelengkapan peta operasional Dinas (`TC-002`) dan pemantauan sebaran penyakit hewan serta zonasi risiko EWS (`TC-003`).
- **Langkah Pengujian:**
  1. **`TC-002`:** Pada `/p/tv-8f4a2c/peta`, aktifkan layer tematik (Populasi, Fasilitas RPH/Puskeswan/Pasar Hewan), lalu klik poligon salah satu kecamatan (misalnya **Wangon**) untuk membuka kartu **Detail Wilayah** serta melihat **Peringkat Kecamatan**.
  2. **`TC-003`:** Tinjau indikator **Status Kasus per Desa (EWS Tingkat Desa)** dengan zona risiko choropleth (**`Bahaya / Merah`**, **`Waspada / Kuning`**, **`Aman / Hijau`**), uji filter penyakit (**`Semua Penyakit`**, **`PMK`**, **`LSD`**), dan periksa penanda kasus proporsional (**PMK** lingkaran / **LSD** berlian).
- **Tanda Berhasil:** Angka populasi, struktur ternak (Ruminansia & Unggas), daya dukung pakan, peringkat kecamatan, zona risiko choropleth, dan penanda kasus `PMK`/`LSD` tampil konsisten dan presisi.
- **Cara Catat di Google Form:** Catat status masing-masing pada **`[TC-002]`** dan **`[TC-003]`** di **Bagian 2B**.

### 4.3 `[TC-004]` Rekapitulasi Statistik Populasi & Dashboard Eksekutif

![Dashboard Eksekutif Dinas dengan filter tahun, triwulan, komoditas, dan matriks kuantil](assets/05_staff_dashboard_eksekutif.png)
*Gambar 6: Tampilan Dashboard Eksekutif Dinas (`/p/tv-8f4a2c/eksekutif`) lengkap dengan kartu KPI, Matriks Kuantil, dan Peringkat Wilayah.*

- **Tujuan:** Memastikan pimpinan dan staf dinas dapat memantau statistik populasi, produksi pangan asal hewan, serta status kewaspadaan wilayah secara reaktif.
- **Langkah Pengujian:**
  1. Klik **`Dashboard Analitik`** dari Peta WebGIS atau buka alamat `/p/tv-8f4a2c/eksekutif`.
  2. Ubah filter **Tahun**, **Triwulan** (`SEMUA`, `TW 1`, `TW 2`, `TW 3`, `TW 4`), **Komoditas** (`Sapi Potong`, `Sapi Perah`, `Kambing`, `Domba`, `Ayam`), serta filter status zonasi (`SEMUA`, `HIJAU`, `KUNING`, `MERAH`) pada tabel matriks.
- **Tanda Berhasil:** Seluruh kartu indikator utama (Total Populasi, Produksi Daging, Susu Segar, Telur, Kasus Aktif Wabah, Fasilitas RPH Aktif), tabel matriks kuantil, dan daftar peringkat 27 kecamatan langsung diperbarui sesuai filter yang dipilih.
- **Cara Catat di Google Form:** Pilih status **`[TC-004]`** di **Bagian 2B**.

### 4.4 `[TC-005]` Interaksi Asisten AI Veteriner VETA & Rujukan Data Internal
- **Tujuan:** Memastikan VETA dapat diakses dari Portal Dinas / Dashboard Eksekutif dan mampu menjawab pertanyaan teknis kedinasan.
- **Langkah Pengujian:**
  1. Buka jendela **VETA** dari sudut kanan bawah di Peta Dinas atau Dashboard Eksekutif.
  2. Ajukan pertanyaan spesifik, misalnya *"Kecamatan mana dengan populasi sapi perah tertinggi?"* atau *"Tampilkan kontak CS Puskeswan aktif"*.
- **Tanda Berhasil:** VETA merespons cepat secara bertahap dengan data Banyumas yang akurat dan selaras dengan angka pada dasbor.
- **Cara Catat di Google Form:** Pilih status **`[TC-005]`** di **Bagian 2B**.

### 4.5 `[TC-008]` Ekspor Laporan Analitik & Matriks CSV di Dashboard Eksekutif
- **Tujuan:** Memastikan Staff Dinas dapat mengunduh laporan analitik dan matriks data dalam format CSV dari Dashboard Eksekutif dalam mode Baca-Saja.
- **Langkah Pengujian:**
  1. Pada **Dashboard Eksekutif** (`/p/tv-8f4a2c/eksekutif`), uji seluruh **6 tombol Ekspor CSV** yang tersedia: **`Ekspor Ringkasan Analitik (CSV)`**, **`Ekspor Matriks CSV`**, serta tombol **`Ekspor CSV`** pada panel **Tren Penyakit**, **Komparasi Produksi**, **Peringkat Wilayah**, dan **Proporsi Komoditas**. *(Catatan: Tombol ekspor PDF, Excel Multi-Sheet, KUGI, dan ISO 19115 XML berada di tab Ekspor Laporan di `/p/tv-8f4a2c/ruang` untuk peran Admin Dinas & Super Admin).*
  2. Buka berkas `.csv` hasil unduhan di komputer Anda.
- **Tanda Berhasil:** Seluruh 6 berkas CSV terunduh utuh (tidak kosong/rusak), berformat rapi, dan angkanya cocok dengan tampilan Dashboard Eksekutif.
- **Cara Catat di Google Form:** Pilih status **`[TC-008]`** di **Bagian 2B**.

### 4.6 `[TC-009]` Uji Keamanan Batasan Mode Baca-Saja & `[TC-010]` Responsivitas
- **Tujuan:** Memastikan Staff Dinas tidak dapat menerobos halaman pengubahan data admin (`TC-009`) serta seluruh grafik dan peta tetap rapi di berbagai ukuran layar (`TC-010`).
- **Langkah Pengujian:**
  1. **`TC-009`:** Pastikan tidak ada tombol *Tambah/Edit/Hapus*. Lalu ketik langsung alamat `/p/tv-8f4a2c/ruang` atau `/p/tv-8f4a2c/audit` di bilah alamat peramban dan tekan Enter.
  2. **`TC-010`:** Uji Dashboard Eksekutif dan Peta Dinas di laptop maupun ponsel pintar, serta uji sakelar **mode gelap/terang**.
- **Tanda Berhasil:** Akses ke halaman admin/audit ditolak secara aman oleh sistem, sedangkan tampilan tetap nyaman dan terbaca jelas di semua layar.
- **Cara Catat di Google Form:** Isi **`[TC-009]`** dan **`[TC-010]`** di **Bagian 2B**, lalu klik **Berikutnya** menuju **Bagian 3**.

---

## Bab 5 — Panduan Uji Peran Admin Dinas Operasional (`Bagian 2C`: 9 Kasus Uji)

Peran **Admin Dinas** bertanggung jawab atas operasional harian data peternakan Kabupaten Banyumas pada **Panel Admin Operasional** (`/p/tv-8f4a2c/ruang`).

**Daftar 9 Menu yang HARUS TAMPIL untuk Admin Dinas:**
`Dashboard`, `Data Peternakan`, `Produksi Komoditas`, `Input Data Baru (Survei Triwulanan)`, `Monitoring EWS`, `Fasilitas RPH`, `Evaluasi UAT`, `Ekspor Laporan`, dan `Pengaturan Akun`.

**Daftar 6 Menu Khusus Super Admin yang HARUS TIDAK TAMPIL bagi Admin Dinas:**
`Master Data`, `CS Puskeswan`, `Manajemen Akun`, `Role & Permission`, `Tata Kelola & Keamanan`, dan `Audit Trail`.

Bagian 2C memuat **9 Kasus Uji**: `TC-001`, `TC-002`, `TC-003`, `TC-004`, `TC-005`, `TC-007`, `TC-008`, `TC-009`, dan `TC-010`.

### 5.1 `[TC-001]` Autentikasi Admin Dinas & Isolasi Menu Operasional RBAC

![Panel Admin Operasional TernakVerse](assets/06_admin_panel_operasional.png)
*Gambar 7: Tampilan Panel Admin Operasional (`/p/tv-8f4a2c/ruang`) memperlihatkan menu samping operasional tanpa menu khusus Super Admin.*

- **Tujuan:** Memastikan akun Admin Dinas masuk ke Panel Admin Operasional dan hanya melihat 9 menu operasional yang menjadi kewenangannya.
- **Langkah Pengujian:**
  1. Masuk melalui `/p/tv-8f4a2c` (atau `Ctrl + Shift + L` / klik 3x Logo VETA) dengan akun **Admin Dinas**.
  2. Periksa seluruh daftar menu di bilah sisi kiri (*sidebar*).
- **Tanda Berhasil:** Seluruh 9 menu operasional (termasuk **Evaluasi UAT**) tampil normal, sementara 6 menu khusus Super Admin tidak muncul.
- **Cara Catat di Google Form:** Pilih status **`[TC-001]`** di **Bagian 2C**.

### 5.2 `[TC-002]`, `[TC-003]`, `[TC-004]`, `[TC-005]` — Operasional Monitoring, EWS, RPH, Produksi & VETA
- **Tujuan:** Memastikan Admin Dinas dapat memantau peta dan RPH (`TC-002`), mencatat/memperbarui status kasus penyakit serta memeriksa zona risiko choropleth dan penanda kasus (`TC-003`), meninjau rekapitulasi data peternakan & produksi komoditas (`TC-004`), dan berkonsultasi dengan VETA AI (`TC-005`).
- **Langkah Pengujian:**
  1. **`TC-002`:** Buka tab **`Monitoring EWS`** dan **`Fasilitas RPH`**, lalu cek tautan **`WebGIS Dinas`** (`/p/tv-8f4a2c/peta`) untuk memastikan titik fasilitas RPH selaras dengan peta.
  2. **`TC-003`:** Buka daftar kasus penyakit di **`Data Peternakan`** / **`Monitoring EWS`**, uji filter **`Semua Penyakit`**, **`PMK`**, dan **`LSD`**, catat atau perbarui status kasus, lalu cek pembaruan zona risiko choropleth (**`Bahaya / Merah`**, **`Waspada / Kuning`**, **`Aman / Hijau`**), ringkasan status desa, serta penanda kasus (**PMK** lingkaran / **LSD** berlian).
  3. **`TC-004`:** Tinjau tab **`Dashboard`**, **`Data Peternakan`**, dan **`Produksi Komoditas`**, uji pencarian/filter serta penambahan/pembaruan entri produksi komoditas.
  4. **`TC-005`:** Buka panel **VETA AI** dan ajukan pertanyaan tentang data populasi, kasus penyakit, maupun kontak CS Puskeswan.
- **Tanda Berhasil:** Seluruh tabel, grafik (*Top 5 Kecamatan*, *Komposisi Komoditas*), peta fasilitas, pembaruan kasus EWS, dan respons VETA berjalan lancar tanpa pesan error.
- **Cara Catat di Google Form:** Catat status masing-masing pada **`[TC-002]`**, **`[TC-003]`**, **`[TC-004]`**, dan **`[TC-005]`** di **Bagian 2C**.

### 5.3 `[TC-007]` Pencatatan Survei Triwulanan, Input Data Baru & Data Fasilitas RPH

![Formulir Input Data Peternakan Baru / Survei Triwulanan](assets/07_admin_input_data.png)
*Gambar 8: Formulir Input Data Peternakan Baru (Survei Triwulanan) dengan pemilihan 27 kecamatan, triwulan, angka populasi (mendukung angka 0), serta luas lahan HMT.*

- **Tujuan:** Menguji pencatatan survei triwulanan populasi ternak dan kasus penyakit (termasuk pengujian **nilai 0** untuk mereset data bila kasus sudah nihil), serta pembaruan fasilitas RPH.
- **Langkah Pengujian:**
  1. Klik menu **`Input Data Baru`** di bilah sisi kiri.
  2. Pilih **Nama Wilayah / Kecamatan** (Kode Kemendagri otomatis terisi), pilih **Tahun** dan **Triwulan Pencatatan**.
  3. Isi jumlah populasi komoditas dan kasus penyakit (uji juga memasukkan angka **`0`** pada salah satu kolom untuk memastikan sistem menerima nilai nol), lalu simpan.
  4. Buka tab **`Fasilitas RPH`** untuk memeriksa pembaruan data operasional RPH.
- **Tanda Berhasil:** Data survei triwulanan berhasil disimpan (termasuk angka `0`), interval kelas warna pada Peta WebGIS ikut terbarui, dan data RPH tersimpan baik.
- **Cara Catat di Google Form:** Pilih status **`[TC-007]`** di **Bagian 2C**.

### 5.4 `[TC-008]` Ekspor Laporan Resmi Lintas Modul & Evaluasi UAT
- **Tujuan:** Memastikan Admin Dinas dapat mengunduh laporan resmi ber-kop Dinas serta standar geospasial dari `/p/tv-8f4a2c/ruang` dan membuka halaman **Evaluasi UAT** (`/p/tv-8f4a2c/evaluasi`).
- **Langkah Pengujian:**
  1. Buka tab **`Ekspor Laporan`** di `/p/tv-8f4a2c/ruang`, unduh laporan format **PDF**, **Excel Multi-Sheet**, **KUGI**, dan **ISO 19115 XML**.
  2. Buka tab **`Evaluasi UAT`** (atau `/p/tv-8f4a2c/evaluasi`), tinjau ringkasan metrik dan tombol ekspor laporan UAT.
- **Tanda Berhasil:** Berkas PDF, Excel Multi-Sheet, KUGI, dan ISO 19115 XML terunduh rapi tanpa galat, dan halaman Evaluasi UAT terbuka normal.
- **Cara Catat di Google Form:** Pilih status **`[TC-008]`** di **Bagian 2C**.

### 5.5 `[TC-009]` Uji Keamanan Batasan Akses Super Admin & `[TC-010]` Responsivitas
- **Tujuan:** Memastikan Admin Dinas tidak dapat membuka modul khusus Super Admin (`TC-009`) serta seluruh formulir & tabel tetap rapi di desktop maupun ponsel (`TC-010`).
- **Langkah Pengujian:**
  1. **`TC-009`:** Coba akses langsung alamat `/p/tv-8f4a2c/audit` pada bilah alamat peramban dan pastikan menu `Master Data`, `CS Puskeswan`, `Manajemen Akun`, `Role & Permission`, serta `Tata Kelola & Keamanan` tetap tidak dapat diakses.
  2. **`TC-010`:** Uji navigasi menu samping, formulir `Input Data Baru`, tabel `Fasilitas RPH`, `Pengaturan Akun`, serta penggantian **mode gelap/terang** pada layar desktop dan mobile.
- **Tanda Berhasil:** Halaman khusus Super Admin tertolak aman oleh sistem dan antarmuka responsif di berbagai ukuran layar.
- **Cara Catat di Google Form:** Isi **`[TC-009]`** dan **`[TC-010]`** di **Bagian 2C**, lalu klik **Berikutnya** menuju **Bagian 3**.

---

## Bab 6 — Panduan Uji Peran Super Admin Tata Kelola Lengkap (`Bagian 2D`: 10 Kasus Uji)

Peran **Super Admin** memiliki kewenangan penuh atas seluruh modul Admin Dinas **ditambah** 6 fitur khusus: **4 menu berlabel `[SA]` di sidebar** (`Tata Kelola & Keamanan` yang mencakup Konversi Pakan HMT, Firewall IP, Mode Pemeliharaan, Backup/Restore; `CS Puskeswan`; `Manajemen Akun`; dan `Role & Permission` dengan **matriks 39/39 izin lintas 10 modul pada UI Role & Permission serta kontrol modul Evaluasi UAT**), ditambah menu **`Master Data`** dan tautan **`Audit Trail`** (`/p/tv-8f4a2c/audit`). Bagian 2D memuat **10 Kasus Uji lengkap (`TC-001` s.d. `TC-010`)**.

### 6.1 `[TC-001]` s.d. `[TC-005]` — Verifikasi Akses Penuh & Modul Inti
- **Tujuan:** Memastikan seluruh modul operasional, 4 menu berlabel **`SA`**, `Master Data`, dan `Audit Trail` tampil aktif bagi Super Admin (`TC-001`), serta memastikan Peta WebGIS & preview publik (`TC-002`), Monitoring EWS dengan filter `Semua Penyakit`/`PMK`/`LSD` & zona risiko choropleth (`Bahaya`/`Waspada`/`Aman`) (`TC-003`), Dashboard Eksekutif & rekapitulasi konsisten (`TC-004`), serta VETA AI yang merujuk data CS Puskeswan (`TC-005`) berjalan sempurna.
- **Langkah Pengujian:**
  1. Masuk dengan akun **Super Admin** melalui `/p/tv-8f4a2c`.
  2. Periksa kelengkapan 4 menu berlabel **`SA`** di bilah sisi kiri (`Tata Kelola & Keamanan`, `CS Puskeswan`, `Manajemen Akun`, `Role & Permission`), menu **`Master Data`**, dan tautan **`Audit Trail`** di bawah.
  3. Lakukan uji cepat pada Peta WebGIS (`/p/tv-8f4a2c/peta` & `/?preview=1`), Monitoring EWS, Dashboard Eksekutif (`/p/tv-8f4a2c/eksekutif`), dan VETA AI.
- **Tanda Berhasil:** Seluruh modul terbuka tanpa kendala otorisasi, angka antar modul konsisten, dan VETA menampilkan data populasi & kontak CS Puskeswan terbaru.
- **Cara Catat di Google Form:** Catat status pada **`[TC-001]`** hingga **`[TC-005]`** di **Bagian 2D**.

### 6.2 `[TC-006]` Pengelolaan Master Data (Komoditas, Penyakit, RPH) & CS Puskeswan
- **Tujuan:** Memastikan Super Admin dapat mengelola referensi induk sistem serta direktori layanan **CS Puskeswan** yang menjadi rujukan VETA AI.
- **Langkah Pengujian:**
  1. Buka menu **`Master Data`**, uji penambahan atau penyuntingan data referensi **Komoditas**, **Penyakit**, dan **RPH**.
  2. Buka menu **`CS Puskeswan`**, uji tambah/ubah/aktifkan status petugas CS Puskeswan Banyumas.
  3. Buka VETA AI dan tanyakan kontak Puskeswan untuk memastikan perubahan langsung terbaca.
- **Tanda Berhasil:** Perubahan pada Master Data dan CS Puskeswan tersimpan permanen dan langsung tampil pada peta, daftar pilihan, serta jawaban VETA AI.
- **Cara Catat di Google Form:** Pilih status **`[TC-006]`** di **Bagian 2D**.

### 6.3 `[TC-007]` Survei Triwulanan & `[TC-008]` Ekspor Laporan serta Manajemen Evaluasi UAT
- **Tujuan:** Memastikan input survei triwulanan (termasuk nilai `0`) berjalan lancar (`TC-007`), serta seluruh format ekspor (**PDF, Excel Multi-Sheet, KUGI, ISO 19115 XML**) dan menu **`Evaluasi UAT`** (`/p/tv-8f4a2c/evaluasi` — termasuk pratinjau, impor spreadsheet Google Form, dan unduh laporan UAT) berfungsi penuh (`TC-008`).
- **Langkah Pengujian:**
  1. **`TC-007`:** Uji pengisian data baru di tab **`Input Data Baru`** dengan nilai `0` dan periksa pembaruan kuantil peta.
  2. **`TC-008`:** Uji unduhan PDF, Excel Multi-Sheet, KUGI, ISO XML, lalu buka **`Evaluasi UAT`** dan periksa fitur pratinjau, tombol **`Import Hasil UAT dari Google Form`**, dan ekspor laporan.
- **Tanda Berhasil:** Seluruh proses simpan, impor, pratinjau, dan ekspor berkas selesai tanpa galat.
- **Cara Catat di Google Form:** Catat **`[TC-007]`** dan **`[TC-008]`** di **Bagian 2D**.

### 6.4 `[TC-009]` Tata Kelola Kebijakan Sistem, Firewall IP, RBAC (39/39 Izin / 10 Modul + Evaluasi UAT) & Audit Trail

![Halaman Manajemen Role & Hak Akses Dynamic RBAC Super Admin](assets/08_superadmin_rbac_governance.png)
*Gambar 9: Halaman Role & Permission (Dynamic RBAC) pada Panel Super Admin beserta 4 menu berlabel `[SA]`, menu Master Data, dan tautan Audit Trail.*

- **Tujuan:** Memastikan fitur pengamanan sistem tingkat kabupaten berjalan akurat dan seluruh aktivitas tercatat dalam jejak audit.
- **Langkah Pengujian:**
  1. Buka menu **`Tata Kelola & Keamanan`**: tinjau parameter **Konversi Pakan HMT**, **Firewall IP**, **Mode Pemeliharaan** (Super Admin tetap dapat mengakses sistem meski mode pemeliharaan aktif), dan fitur **Backup/Restore**.
  2. Buka **`Manajemen Akun`** dan **`Role & Permission`**: pilih peran yang ada dan verifikasi **matriks 39/39 izin lintas 10 modul pada UI Role & Permission (serta kontrol modul Evaluasi UAT)** serta fungsi sakelar `ON/OFF` dan **`Simpan Perubahan Izin`**.
  3. Buka **`Audit Trail`** (`/p/tv-8f4a2c/audit`): periksa catatan riwayat aktivitas login, perubahan data, dan pengaturan kebijakan.
- **Tanda Berhasil:** Pengaturan tata kelola tersimpan aman, matriks hak akses berjalan dinamis, dan setiap aksi terekam lengkap di Audit Trail.
- **Cara Catat di Google Form:** Pilih status **`[TC-009]`** di **Bagian 2D**.

### 6.5 `[TC-010]` Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban
- **Tujuan:** Memastikan seluruh halaman khusus Super Admin (tabel matriks izin, daftar akun, audit trail, tata kelola) tetap rapi di desktop maupun perangkat mobile.
- **Langkah Pengujian:** Buka modul-modul Super Admin di layar desktop dan mobile, serta uji pergantian mode gelap/terang.
- **Tanda Berhasil:** Tabel lebar dapat digulir rapi dalam wadahnya tanpa merusak tata letak halaman utama.
- **Cara Catat di Google Form:** Pilih status **`[TC-010]`** di **Bagian 2D**, lalu klik **Berikutnya** menuju **Bagian 3**.

---

## Bab 7 — Cara Mengisi Google Form, Skala SUS (Ganjil vs Genap) & Upload Bukti

### 7.1 Arti 4 Pilihan Status Kasus Uji (TC)
Pada setiap pertanyaan `[TC-001]` hingga `[TC-010]`, pilih satu dari 4 status resmi berikut:

| Pilihan di Google Form | Kapan Dipilih |
| :--- | :--- |
| **`Passed (Berhasil Sesuai Ekspektasi)`** | Seluruh langkah berjalan lancar dan hasil sesuai dengan *Tanda Berhasil*. |
| **`Passed with Notes (Berhasil dengan Catatan Minor)`** | Fitur utama berfungsi baik, namun ada hal kecil yang perlu disempurnakan (misalnya istilah atau tata letak sedikit rapat). Tuliskan catatannya di kolom Temuan. |
| **`Failed (Gagal / Ditemukan Error)`** | Fitur tidak bekerja, muncul pesan kesalahan, atau angka/tampilan salah. Wajib tulis kode TC dan kronologi di kolom Temuan (serta unggah screenshot jika ada). |
| **`Blocked (Terblokir / Tidak Dapat Diuji)`** | Skenario tidak dapat dijalankan sama sekali karena kendala jaringan, akun belum aktif, atau ketergantungan pada fitur lain yang gagal. |

### 7.2 Panduan Penting Skala SUS (System Usability Scale) — Jangan Sampai Terbalik!
Pada **Bagian 3**, terdapat **10 pertanyaan standar internasional SUS** (`SUS-01` s.d. `SUS-10`) menggunakan skala angka **1 (Sangat Tidak Setuju)** hingga **5 (Sangat Setuju)**.

> **PERHATIAN KHUSUS — POLA PERNYATAAN BERSELANG-SELING:**  
> Pertanyaan bernomor **GANJIL** bersifat **POSITIF** (semakin puas/mudah = pilih angka besar **4 atau 5**).  
> Pertanyaan bernomor **GENAP** bersifat **NEGATIF** (mengukur kerumitan/kebingungan: jika sistem mudah & tidak membingungkan, pilih angka kecil **1 atau 2**!).

| Kode | Sifat | Pernyataan Resmi di Google Form | Jika Sistem Bagus & Mudah, Pilih: |
| :--- | :---: | :--- | :---: |
| **SUS-01** | Positif (Ganjil) | Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse). | **4 atau 5** (Setuju) |
| **SUS-02** | **Negatif (Genap)** | Saya merasa sistem ini **terlalu rumit** untuk digunakan. | **1 atau 2** (Tidak Setuju) |
| **SUS-03** | Positif (Ganjil) | Saya merasa sistem ini mudah digunakan. | **4 atau 5** (Setuju) |
| **SUS-04** | **Negatif (Genap)** | Saya **membutuhkan bantuan teknis** dari orang lain untuk dapat menggunakan sistem ini. | **1 atau 2** (Tidak Setuju) |
| **SUS-05** | Positif (Ganjil) | Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik. | **4 atau 5** (Setuju) |
| **SUS-06** | **Negatif (Genap)** | Saya merasa ada **terlalu banyak hal yang tidak konsisten** pada sistem ini. | **1 atau 2** (Tidak Setuju) |
| **SUS-07** | Positif (Ganjil) | Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat. | **4 atau 5** (Setuju) |
| **SUS-08** | **Negatif (Genap)** | Saya merasa sistem ini **sangat membingungkan / canggung** saat digunakan. | **1 atau 2** (Tidak Setuju) |
| **SUS-09** | Positif (Ganjil) | Saya merasa sangat percaya diri menggunakan sistem ini. | **4 atau 5** (Setuju) |
| **SUS-10** | **Negatif (Genap)** | Saya **perlu mempelajari banyak hal terlebih dahulu** sebelum dapat menggunakan sistem ini. | **1 atau 2** (Tidak Setuju) |

### 7.3 Rekomendasi Kelayakan Peluncuran Sistem (*Go-Live*)
Pilih satu kesimpulan resmi sesuai pengalaman pengujian Anda:
- **`LULUS PENUH (Go-Live Ready)`** — Siap digunakan operasional dinas & publik tanpa kendala kritis.
- **`LULUS BERSYARAT (Conditional Pass)`** — Layak *pilot project* dengan penyempurnaan minor.
- **`BELUM LULUS (Hold / Remediasi)`** — Ditemukan kendala kritis yang wajib diperbaiki terlebih dahulu.

### 7.4 Temuan Teknis, Upload File Bukti Screenshot & Masukan
1. **Temuan Teknis / Kendala / Bug (Opsional):** Sebutkan kode TC (contoh: `TC-007`), langkah yang dilakukan, dan kejadian di layar. Jika seluruh skenario lancar, isi `-`.
2. **Bukti Screenshot / Dokumentasi Pengujian (Opsional):** Unggah hingga **5 berkas** gambar (`PNG`/`JPG`) atau `PDF` (maksimal `10 MB` per berkas). Pastikan Anda sudah login akun Google/Gmail pada peramban agar tombol **Tambahkan file** aktif.
3. **Kritik, Saran, dan Masukan Pengembangan:** Sampaikan usulan penyempurnaan alur kerja kedinasan maupun tampilan.
4. Klik tombol **`Kirim`** di bagian paling bawah hingga muncul pesan konfirmasi resmi.

---

## Bab 8 — Matriks Ringkas Kasus Uji & Alur Tindak Lanjut Panitia

### 8.1 Matriks Cakupan Kasus Uji per Peran

| Kode TC | Ringkasan Skenario Uji | Publik (`2A`) | Staff Dinas (`2B`) | Admin Dinas (`2C`) | Super Admin (`2D`) |
| :--- | :--- | :---: | :---: | :---: | :---: |
| **TC-001** | Autentikasi & Isolasi Hak Akses RBAC | — | ✓ | ✓ | ✓ |
| **TC-002** | Peta WebGIS, Layer Tematik & Fasilitas | ✓ | ✓ | ✓ | ✓ |
| **TC-003** | Sebaran Penyakit Hewan (`Semua`/`PMK`/`LSD`) & Zonasi Risiko EWS | ✓ | ✓ | ✓ | ✓ |
| **TC-004** | Rekapitulasi Statistik & Dashboard Eksekutif | — | ✓ | ✓ | ✓ |
| **TC-005** | Asisten AI VETA & CS Puskeswan | ✓ | ✓ | ✓ | ✓ |
| **TC-006** | Master Data & Pengelolaan CS Puskeswan | — | — | — | ✓ |
| **TC-007** | Survei Triwulanan (termasuk nilai `0`) & RPH | — | — | ✓ | ✓ |
| **TC-008** | Ekspor Laporan (6 CSV Staff; PDF/Excel/KUGI/ISO Admin) & Evaluasi UAT | — | ✓ | ✓ | ✓ |
| **TC-009** | Keamanan Akses / RBAC (39/39 Izin + UAT) / Governance / Audit | ✓ | ✓ | ✓ | ✓ |
| **TC-010** | Responsivitas Mobile, Tema & Lintas Peramban | ✓ | ✓ | ✓ | ✓ |
| **Total** | **Jumlah Kasus Uji per Peran** | **5 TC** | **8 TC** | **9 TC** | **10 TC** |

### 8.2 Alur Tindak Lanjut Setelah Pengujian
1. Seluruh hasil isian Google Form otomatis terekap ke dalam **Google Sheet Respons UAT** milik Panitia.
2. Panitia mengunduh berkas respons (`.xlsx` / `.csv`) dan mengimpornya ke modul **Evaluasi UAT** (`/p/tv-8f4a2c/evaluasi`) untuk menghitung persentase kelulusan tiap kasus uji serta skor rata-rata **SUS** secara otomatis.
3. Temuan berkategori *Failed* atau *Blocked* beserta lampiran *screenshot* ditindaklanjuti oleh tim pengembang sebelum penetapan berita acara peluncuran (*Go-Live*) TernakVerse Kabupaten Banyumas.
