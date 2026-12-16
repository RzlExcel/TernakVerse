# Panduan Uji Coba Operasional — TernakVerse Kabupaten Banyumas

**Dokumen Panduan Pengujian Sistem Peta & Data Peternakan Terpadu**  
**Sasaran Pengguna:** Aparatur Dinas Pertanian & Ketahanan Pangan / Bidang Peternakan & Kesehatan Hewan Kabupaten Banyumas, Petugas Puskeswan, serta Perwakilan Kelompok Peternak  
**Format Formulir:** 1 Tautan Formulir Uji Coba Terpadu (Otomatis menyesuaikan 4 Peran)

---

## Daftar Isi

1. [Bab 1 — Pendahuluan & Gambaran Umum Pengujian](#bab-1--pendahuluan--gambaran-umum-pengujian)
2. [Bab 2 — Persiapan Akses Portal & Cara Masuk Aparatur](#bab-2--persiapan-akses-portal--cara-masuk-aparatur)
3. [Bab 3 — Panduan Uji Peran Warga / Publik (5 Skenario)](#bab-3--panduan-uji-peran-warga--publik-5-skenario)
4. [Bab 4 — Panduan Uji Peran Staf Dinas (Baca & Ekspor) (8 Skenario)](#bab-4--panduan-uji-peran-staf-dinas-baca--ekspor-8-skenario)
5. [Bab 5 — Panduan Uji Peran Admin Dinas (9 Skenario)](#bab-5--panduan-uji-peran-admin-dinas-9-skenario)
6. [Bab 6 — Panduan Uji Peran Super Admin (10 Skenario)](#bab-6--panduan-uji-peran-super-admin-10-skenario)
7. [Bab 7 — Cara Mengisi Formulir Uji Coba & Penilaian Kemudahan Sistem](#bab-7--cara-mengisi-formulir-uji-coba--penilaian-kemudahan-sistem)
8. [Bab 8 — Ringkasan Cakupan Uji & Tindak Lanjut Panitia](#bab-8--ringkasan-cakupan-uji--tindak-lanjut-panitia)

---

## Bab 1 — Pendahuluan & Gambaran Umum Pengujian

### 1.1 Tujuan Dokumen
Panduan ini disusun agar Bapak/Ibu aparatur Dinas, petugas Puskeswan, dan perwakilan peternak di Kabupaten Banyumas dapat menguji seluruh layanan sistem **TernakVerse** secara terarah sebelum sistem diluncurkan secara resmi. Setiap langkah dilengkapi gambar tampilan layar, tanda keberhasilan yang mudah dikenali, serta cara pencatatan ke dalam formulir uji coba resmi.

### 1.2 Alur 1 Tautan untuk 4 Peran Otomatis
Penguji tidak perlu mencari formulir yang berbeda-beda. Panitia hanya membagikan **1 tautan Google Form** dengan alur otomatis sebagai berikut:

1. **Halaman Awal — Identitas Penguji:** Penguji mengisi Nama Lengkap, Instansi/Unit Kerja/Kelompok Ternak, Perangkat yang digunakan, Peramban (*Browser*), lalu memilih **Peran Penguji**.
2. **Halaman Skenario Uji (Otomatis sesuai peran yang dipilih):**
   - **Warga / Publik** — **5 Skenario** (eksplorasi peta publik, pantau penyakit, asisten virtual VETA, keamanan akses, dan tampilan ponsel).
   - **Staf Dinas (Baca & Ekspor)** — **8 Skenario** (masuk akun staf, peta Dinas, pantau penyakit, dasbor ringkasan, asisten virtual VETA, unduh berkas CSV, batasan akses, dan tampilan ponsel).
   - **Admin Dinas** — **9 Skenario** (masuk akun admin, peta & fasilitas RPH, pantau & catat penyakit, data & produksi ternak, asisten virtual VETA, isi survei triwulanan, ekspor laporan & hasil uji coba, batasan akses Super Admin, dan tampilan ponsel).
   - **Super Admin** — **10 Skenario** (seluruh layanan Admin Dinas ditambah pengelolaan Data Referensi, Kontak Puskeswan, Kelola Pengguna, Role & Permission, Keamanan Sistem, dan Riwayat Aktivitas).
3. **Halaman Akhir — Penilaian Kemudahan & Rekomendasi Kelayakan:** Seluruh penguji otomatis diarahkan ke halaman akhir ini untuk mengisi 10 pernyataan kemudahan penggunaan sistem, rekomendasi kelayakan peluncuran resmi, catatan kendala, **unggah gambar bukti tangkapan layar (opsional)**, dan saran pengembangan.

### 1.3 Persiapan Wajib Sebelum Menguji (Akun Google & Perangkat)
> **PENTING — Wajib Masuk Akun Google/Gmail di Peramban:**  
> Formulir uji coba TernakVerse dilengkapi fitur **Unggah Gambar Bukti (Opsional)** agar penguji dapat melampirkan tangkapan layar apabila menemukan kendala atau tampilan kurang tepat. Karena aturan Google, penguji **wajib membuka tautan formulir dalam keadaan sudah masuk ke akun Google / Gmail** pada peramban (Chrome, Edge, Safari, atau Firefox) yang digunakan.

**Perlengkapan yang perlu disiapkan:**
- Tautan portal TernakVerse dan tautan Google Form uji coba dari Panitia.
- Kartu/catatan akun uji (khusus penguji peran Staf Dinas, Admin Dinas, atau Super Admin):

```text
+-------------------------------------------------------------------+
| KOTAK AKUN PENGUJI (DIISI TERPISAH OLEH PANITIA)                  |
| Peran Uji   : [Warga / Publik | Staf Dinas | Admin | Super Admin] |
| Email Uji   : [Email Uji: <diisi panitia sesuai peran>]           |
| Kata Sandi  : [Kata Sandi: dibagikan terpisah saat sesi uji]      |
+-------------------------------------------------------------------+
```

---

## Bab 2 — Persiapan Akses Portal & Cara Masuk Aparatur

### 2.1 Mengapa Halaman Utama Tidak Menampilkan Tombol Masuk?
Demi keamanan sistem dan perlindungan data internal Dinas Kabupaten Banyumas, halaman utama publik (`/`) **sengaja tidak menampilkan tombol "Masuk / Login"** di bagian atas layar. Pengunjung umum langsung melihat layanan peta peternakan dan asisten virtual VETA tanpa terganggu tombol administrasi, sekaligus mencegah pihak yang tidak berkepentingan mencoba menebak pintu masuk internal.

![Tampilan Portal Publik TernakVerse tanpa tombol Login](assets/01_publik_webgis.png)
*Gambar 1: Tampilan Portal Publik TernakVerse (`/`) yang bersih tanpa tombol masuk publik.*

### 2.2 Dua Cara Masuk untuk Aparatur Dinas (Staf Dinas, Admin Dinas, Super Admin)
Aparatur Dinas yang bertugas menguji peran **Staf Dinas**, **Admin Dinas**, atau **Super Admin** dapat masuk melalui salah satu dari **dua cara resmi** berikut:

1. **Cara 1 — Melalui Tautan Portal Khusus Aparatur:**  
   Buka langsung tautan khusus portal aparatur yang dibagikan Panitia (alamat resmi: `/p/tv-8f4a2c` atau alamat khusus Dinas yang tertera pada undangan uji coba).
2. **Cara 2 — Pintasan Tersembunyi dari Halaman Utama (`/`):**  
   Saat berada di halaman utama publik (`/`), lakukan salah satu aksi berikut:
   - Tekan tombol papan ketik **`Ctrl + Shift + L`** secara bersamaan, **ATAU**
   - **Klik 3 kali secara cepat pada Logo VETA** (ikon perisai/huruf V berwarna hijau) di pojok kiri atas layar.

Setelah salah satu cara dilakukan, jendela **Otorisasi Internal** akan muncul di tengah layar seperti gambar berikut:

![Jendela Otorisasi Internal Stealth Login Modal](assets/02_stealth_login_modal.png)
*Gambar 2: Jendela masuk khusus aparatur untuk memasukkan Email Resmi Aparatur dan Kata Sandi.*

- **Tujuan:** Memastikan pintu masuk internal hanya terbuka bagi aparatur berwenang melalui tautan khusus atau pintasan tersembunyi.
- **Langkah Uji:**
  1. Buka halaman utama `/` dan periksa bagian kanan atas (hanya tampil lencana `Warga Banyumas — Publik`, tanpa tombol masuk).
  2. Gunakan tautan `/p/tv-8f4a2c` atau tekan `Ctrl + Shift + L` / klik 3 kali Logo VETA.
  3. Masukkan **Email Uji** dan **Kata Sandi** dari Panitia, lalu klik **`Masuk ke Panel Operasional`**.
- **Tanda Berhasil:** Jendela masuk aparatur muncul mulus, proses masuk berhasil tanpa kendala, dan sistem otomatis mengarahkan aparatur ke halaman sesuai kewenangannya.
- **Cara Catat di Formulir:** Untuk Staf Dinas, Admin Dinas, dan Super Admin, catat pada skenario **Masuk Akun & Pembatasan Akses**. Untuk Warga / Publik, catat pada skenario **Keamanan Akses Publik**.

---

## Bab 3 — Panduan Uji Peran Warga / Publik (5 Skenario)

Peran ini ditujukan bagi peternak, masyarakat umum, atau penguji yang menilai layanan publik TernakVerse **tanpa masuk akun** pada alamat utama (`/`). Terdapat **5 Skenario** yang perlu diuji.

### 3.1 Skenario 1: Jelajah Peta Sebaran Ternak & Filter Lapisan Wilayah
- **Tujuan:** Memastikan peta sebaran ternak Kabupaten Banyumas tampil jelas, dapat disaring berdasarkan jenis data maupun batas wilayah, dan tidak membocorkan data pribadi atau internal Dinas.
- **Langkah Uji:**
  1. **Langkah 1:** Buka Portal Publik TernakVerse (`/`).
  2. **Langkah 2:** Pada panel kiri **Data Peta**, coba klik tab **`Populasi`**, **`Penyakit`**, **`Produksi`**, dan **`Fasilitas`**, lalu pilih jenis ternak tertentu atau ketik pada kolom **Cari komoditas**.
  3. **Langkah 3:** Pada bagian **Layer Peta**, aktifkan dan matikan pilihan **Batas Kabupaten**, **Batas Kecamatan (27 kecamatan)**, **Batas Desa (331 desa/kelurahan)**, **Peta Kepadatan Populasi**, dan **Fasilitas Peternakan**.
  4. **Langkah 4:** Klik salah satu wilayah kecamatan di peta (misalnya Wangon, Cilongok, atau Sumbang) atau gunakan kolom pencarian **`Cari kecamatan / desa di Banyumas...`**.
- **Tanda Berhasil:** Peta satelit dan warna wilayah 27 kecamatan tampil rapi, penyaringan data merespons cepat, dan ringkasan angka publik kecamatan tampil tanpa menampilkan data pribadi.
- **Cara Catat di Formulir:** Pilih **`Berhasil`** jika lancar sepenuhnya, **`Berhasil dengan Catatan`** jika ada hal kecil yang perlu diperbaiki, **`Gagal`** jika peta macet atau angka salah, atau **`Tidak Berlaku`** jika skenario tidak tersedia untuk peran Anda.

### 3.2 Skenario 2: Pantau Sebaran Penyakit Hewan & Warna Tingkat Risiko Wilayah
- **Tujuan:** Memastikan masyarakat dan peternak dapat memantau kondisi kesehatan hewan serta area kewaspadaan wabah melalui peta warna tingkat risiko dan penanda kasus penyakit.
- **Langkah Uji:**
  1. **Langkah 1:** Pada panel **Data Peta**, klik tab **`Penyakit`**.
  2. **Langkah 2:** Gunakan pilihan penyaring jenis penyakit yang tersedia (**`Semua Penyakit`**, **`PMK`**, dan **`LSD`**) serta penyaring berdasarkan jenis ternak.
  3. **Langkah 3:** Periksa peta warna tingkat risiko wilayah (**`Bahaya / Merah`**, **`Waspada / Kuning`**, **`Aman / Hijau`**), ringkasan status desa, serta penanda kasus (**PMK** berbentuk lingkaran / **LSD** berbentuk berlian).
- **Tanda Berhasil:** Sebaran warna tingkat risiko wilayah, ringkasan status desa, dan penanda kasus `PMK` / `LSD` tampil tepat di wilayah terdampak serta mudah dipahami peternak.
- **Cara Catat di Formulir:** Pilih status yang sesuai (**`Berhasil`**, **`Berhasil dengan Catatan`**, **`Gagal`**, atau **`Tidak Berlaku`**).

### 3.3 Skenario 3: Tanya Jawab Asisten Virtual VETA & Daftar Kontak Puskeswan

![Drawer Asisten AI Veteriner VETA dengan daftar CS Puskeswan](assets/03_chatbot_veta_publik.png)
*Gambar 3: Tampilan layanan tanya-jawab VETA beserta daftar Kontak Puskeswan (5 unit aktif) di pojok kanan bawah portal.*

- **Tujuan:** Menguji kejelasan informasi yang diberikan asisten virtual **VETA**, termasuk kemudahan menghubungi petugas **Kontak Puskeswan** resmi Banyumas.
- **Langkah Uji:**
  1. **Langkah 1:** Klik tombol **`Tanya Veta`** atau ikon VETA di sudut kanan bawah layar.
  2. **Langkah 2:** Periksa daftar **`CS Petugas Puskeswan`** (Kontak Puskeswan) di bagian atas panel VETA untuk melihat 5 kontak unit Puskeswan aktif.
  3. **Langkah 3:** Klik salah satu saran pertanyaan cepat atau ketik pertanyaan sendiri, misalnya: *"Berapa populasi sapi di Kecamatan Cilongok dan di mana kontak Puskeswan terdekat?"*, lalu kirim.
- **Tanda Berhasil:** Jawaban VETA muncul mengalir kata demi kata dengan bahasa yang santun, data jumlah ternak sesuai dengan peta, serta kontak petugas Puskeswan dapat dilihat dan dihubungi dengan jelas.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Asisten Virtual VETA & Kontak Puskeswan**.

### 3.4 Skenario 4: Uji Keamanan Akses Publik & Penolakan Halaman Internal
- **Tujuan:** Memastikan pengunjung umum tidak melihat tombol masuk aparatur dan tidak dapat membuka halaman internal Dinas secara paksa melalui alamat peramban.
- **Langkah Uji:**
  1. **Langkah 1:** Periksa seluruh layar Portal Publik (`/`) dan pastikan tidak ada tombol *Masuk / Login* atau tautan ke panel admin.
  2. **Langkah 2:** Pada bilah alamat peramban, coba ketik manual alamat internal seperti `/internal/admin`, `/p/tv-8f4a2c/ruang`, atau `/p/tv-8f4a2c/audit`, lalu tekan Enter.
- **Tanda Berhasil:** Sistem menolak akses secara aman (halaman dialihkan atau menampilkan pemberitahuan akses ditolak/tidak ditemukan) dan tidak ada satu pun data internal Dinas yang terbuka.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Keamanan Akses Publik**.

### 3.5 Skenario 5: Tampilan Ponsel, Tata Letak & Kenyamanan Lintas Peramban

![Tampilan Portal Publik TernakVerse pada layar ponsel pintar](assets/09_mobile_webgis_responsive.png)
*Gambar 4: Tampilan TernakVerse pada layar ponsel pintar (`390x844`) dengan bilah pencarian, tombol filter bawah, dan ikon VETA.*

- **Tujuan:** Memastikan sistem nyaman digunakan melalui ponsel pintar peternak di lapangan maupun komputer kantor.
- **Langkah Uji:**
  1. **Langkah 1:** Buka Portal Publik (`/`) melalui ponsel pintar atau perkecil ukuran jendela peramban di laptop hingga menyerupai layar ponsel.
  2. **Langkah 2:** Uji geser dan perbesar/perkecil peta dengan jari atau tetikus, buka tombol **`Filter & Layer`** di bawah layar, buka panel **VETA**, dan coba tombol pengganti **mode terang/gelap** (ikon bulan/matahari di kanan atas).
- **Tanda Berhasil:** Seluruh tombol dan teks terbaca jelas tanpa ada bagian yang terpotong atau memaksa layar digeser ke samping.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Tampilan Ponsel & Tata Letak**, lalu klik **Berikutnya** untuk langsung menuju **Halaman Penilaian Kemudahan Sistem**.

---

## Bab 4 — Panduan Uji Peran Staf Dinas (Baca & Ekspor) (8 Skenario)

Peran **Staf Dinas (Baca & Ekspor)** memiliki hak akses **hanya membaca data dan mengunduh laporan**. Staf dapat menganalisis peta detail, melihat ringkasan pimpinan, bertanya ke VETA, dan mengunduh laporan resmi, namun **tidak diperkenankan mengubah data atau masuk ke menu pengelolaan Admin/Super Admin**. Terdapat **8 Skenario** yang perlu diuji.

### 4.1 Skenario 1: Masuk Akun Staf Dinas & Pembatasan Menu
- **Tujuan:** Memastikan akun Staf Dinas berhasil masuk dan diarahkan ke Peta WebGIS Dinas tanpa menampilkan menu ubah/hapus data maupun menu Admin.
- **Langkah Uji:**
  1. **Langkah 1:** Masuk melalui tautan `/p/tv-8f4a2c` atau pintasan `Ctrl + Shift + L` / klik 3 kali Logo VETA menggunakan akun **Staf Dinas**.
  2. **Langkah 2:** Amati halaman tujuan setelah berhasil masuk serta nama peran di pojok kanan atas (`Staff Dinas`).
- **Tanda Berhasil:** Pengguna otomatis diarahkan ke **Peta WebGIS Dinas** (`/p/tv-8f4a2c/peta`), muncul bilah **Ringkasan Eksekutif** di bagian atas, tombol **`Dashboard Analitik`**, dan tidak terdapat menu tambah/ubah/hapus data.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Masuk Akun & Pembatasan Menu**.

### 4.2 Skenario 2 & Skenario 3: Peta WebGIS Dinas, Rincian Kecamatan & Pantau Penyakit

![Tampilan Peta WebGIS Dinas untuk Staff Dinas dengan panel detail wilayah](assets/04_staff_peta_dinas.png)
*Gambar 5: Tampilan Peta WebGIS Dinas (`/p/tv-8f4a2c/peta`) memperlihatkan ringkasan pimpinan, status kasus tingkat desa, peringkat kecamatan, dan panel Detail Wilayah.*

- **Tujuan:** Menguji kelengkapan peta operasional Dinas dan pemantauan sebaran penyakit hewan serta **Status Risiko Penyakit**.
- **Langkah Uji:**
  1. **Langkah 1 (Peta & Rincian Wilayah):** Pada `/p/tv-8f4a2c/peta`, aktifkan lapisan Populasi serta Fasilitas (RPH, Puskeswan, Pasar Hewan), lalu klik salah satu wilayah kecamatan (misalnya **Wangon**) untuk membuka kartu **Detail Wilayah** dan melihat **Peringkat Kecamatan**.
  2. **Langkah 2 (Pantau Penyakit & Status Risiko):** Tinjau indikator **Status Risiko Penyakit** per desa dengan peta warna (**`Bahaya / Merah`**, **`Waspada / Kuning`**, **`Aman / Hijau`**), uji penyaring penyakit (**`Semua Penyakit`**, **`PMK`**, **`LSD`**), dan periksa penanda kasus (**PMK** lingkaran / **LSD** berlian).
- **Tanda Berhasil:** Angka populasi, struktur ternak (Ruminansia & Unggas), daya dukung pakan, peringkat kecamatan, warna **Status Risiko Penyakit**, dan penanda kasus `PMK`/`LSD` tampil konsisten dan tepat.
- **Cara Catat di Formulir:** Catat status masing-masing pada skenario **Peta WebGIS Dinas** dan skenario **Pantau Sebaran Penyakit**.

### 4.3 Skenario 4: Rekapitulasi Statistik Populasi & Dashboard Analitik

![Dashboard Eksekutif Dinas dengan filter tahun, triwulan, komoditas, dan matriks kuantil](assets/05_staff_dashboard_eksekutif.png)
*Gambar 6: Tampilan Dashboard Eksekutif Dinas (`/p/tv-8f4a2c/eksekutif`) lengkap dengan kartu ringkasan angka, tabel pengelompokan risiko, dan Peringkat Wilayah.*

- **Tujuan:** Memastikan pimpinan dan staf dinas dapat memantau statistik populasi, produksi pangan asal hewan, serta status kewaspadaan wilayah secara cepat.
- **Langkah Uji:**
  1. **Langkah 1:** Klik **`Dashboard Analitik`** dari Peta WebGIS atau buka alamat `/p/tv-8f4a2c/eksekutif`.
  2. **Langkah 2:** Ubah penyaring **Tahun**, **Triwulan** (`SEMUA`, `TW 1`, `TW 2`, `TW 3`, `TW 4`), **Komoditas** (`Sapi Potong`, `Sapi Perah`, `Kambing`, `Domba`, `Ayam`), serta penyaring status wilayah (`SEMUA`, `HIJAU`, `KUNING`, `MERAH`) pada tabel.
- **Tanda Berhasil:** Seluruh kartu ringkasan utama (Total Populasi, Produksi Daging, Susu Segar, Telur, Kasus Aktif Wabah, Fasilitas RPH Aktif), tabel, dan daftar peringkat 27 kecamatan langsung diperbarui sesuai pilihan penyaring.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Dashboard Analitik & Rekap Statistik**.

### 4.4 Skenario 5: Tanya Jawab Asisten Virtual VETA
- **Tujuan:** Memastikan VETA dapat diakses dari Portal Dinas / Dashboard Analitik dan mampu menjawab pertanyaan teknis kedinasan.
- **Langkah Uji:**
  1. **Langkah 1:** Buka jendela **VETA** dari sudut kanan bawah di Peta Dinas atau Dashboard Analitik.
  2. **Langkah 2:** Ajukan pertanyaan spesifik, misalnya *"Kecamatan mana dengan populasi sapi perah tertinggi?"* atau *"Tampilkan kontak Puskeswan aktif"*.
- **Tanda Berhasil:** VETA merespons cepat secara bertahap dengan data Banyumas yang akurat dan selaras dengan angka pada dasbor.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Asisten Virtual VETA**.

### 4.5 Skenario 6: Unduh Laporan Analitik & Tabel Data (CSV) di Dashboard Analitik
- **Tujuan:** Memastikan Staf Dinas dapat mengunduh laporan analitik dan tabel data dalam format berkas CSV dari Dashboard Analitik.
- **Langkah Uji:**
  1. **Langkah 1:** Pada **Dashboard Analitik** (`/p/tv-8f4a2c/eksekutif`), uji seluruh **6 tombol Ekspor CSV** yang tersedia: **`Ekspor Ringkasan Analitik (CSV)`**, **`Ekspor Matriks CSV`**, serta tombol **`Ekspor CSV`** pada panel **Tren Penyakit**, **Komparasi Produksi**, **Peringkat Wilayah**, dan **Proporsi Komoditas**. *(Catatan: Tombol unduh PDF, Excel, dan **Dokumen Peta** berada di menu `Ekspor Laporan` untuk peran Admin Dinas & Super Admin).*
  2. **Langkah 2:** Buka berkas `.csv` hasil unduhan di komputer Anda.
- **Tanda Berhasil:** Seluruh 6 berkas CSV terunduh utuh (tidak kosong/rusak), berformat rapi, dan angkanya cocok dengan tampilan Dashboard Analitik.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Ekspor Laporan CSV**.

### 4.6 Skenario 7 & Skenario 8: Batasan Akses Mode Baca & Tampilan Ponsel
- **Tujuan:** Memastikan Staf Dinas tidak dapat menerobos halaman pengubahan data admin serta seluruh grafik dan peta tetap rapi di berbagai ukuran layar.
- **Langkah Uji:**
  1. **Langkah 1 (Batasan Akses):** Pastikan tidak ada tombol *Tambah/Edit/Hapus*. Lalu ketik langsung alamat `/p/tv-8f4a2c/ruang` atau `/p/tv-8f4a2c/audit` di bilah alamat peramban dan tekan Enter.
  2. **Langkah 2 (Tampilan Ponsel):** Uji Dashboard Analitik dan Peta Dinas di laptop maupun ponsel pintar, serta uji sakelar **mode gelap/terang**.
- **Tanda Berhasil:** Akses ke halaman admin dan halaman riwayat aktivitas ditolak secara aman oleh sistem, sedangkan tampilan tetap nyaman dan terbaca jelas di semua layar.
- **Cara Catat di Formulir:** Catat status masing-masing pada skenario **Batasan Akses** dan skenario **Tampilan Ponsel & Tata Letak**, lalu klik **Berikutnya** menuju **Halaman Penilaian Kemudahan Sistem**.

---

## Bab 5 — Panduan Uji Peran Admin Dinas (9 Skenario)

Peran **Admin Dinas** bertanggung jawab atas operasional harian data peternakan Kabupaten Banyumas pada **Panel Admin Operasional** (`/p/tv-8f4a2c/ruang`).

**Daftar 9 Menu yang HARUS TAMPIL untuk Admin Dinas:**
`Dashboard`, `Data Peternakan`, `Produksi Ternak`, `Input Data Baru` (Survei Triwulanan), `Monitoring EWS`, `Fasilitas RPH`, `Hasil Uji Coba`, `Ekspor Laporan`, dan `Pengaturan Akun`.

**Daftar 6 Menu Khusus Super Admin yang HARUS TIDAK TAMPIL bagi Admin Dinas:**
`Data Referensi`, `Kontak Puskeswan`, `Kelola Pengguna`, `Role & Permission`, `Keamanan Sistem`, dan `Riwayat Aktivitas`.

Terdapat **9 Skenario** yang perlu diuji oleh Admin Dinas.

### 5.1 Skenario 1: Masuk Akun Admin Dinas & Kelengkapan Menu Operasional

![Panel Admin Operasional TernakVerse](assets/06_admin_panel_operasional.png)
*Gambar 7: Tampilan Panel Admin Operasional (`/p/tv-8f4a2c/ruang`) memperlihatkan menu samping operasional tanpa menu khusus Super Admin.*

- **Tujuan:** Memastikan akun Admin Dinas masuk ke Panel Admin Operasional dan hanya melihat 9 menu operasional yang menjadi kewenangannya.
- **Langkah Uji:**
  1. **Langkah 1:** Masuk melalui `/p/tv-8f4a2c` (atau `Ctrl + Shift + L` / klik 3 kali Logo VETA) dengan akun **Admin Dinas**.
  2. **Langkah 2:** Periksa seluruh daftar menu di bilah sisi kiri.
- **Tanda Berhasil:** Seluruh 9 menu operasional (termasuk **`Hasil Uji Coba`**) tampil normal, sementara 6 menu khusus Super Admin tidak muncul.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Masuk Akun & Kelengkapan Menu**.

### 5.2 Skenario 2, 3, 4, dan 5: Pemantauan Wilayah, Status Risiko Penyakit, Data Ternak & VETA
- **Tujuan:** Memastikan Admin Dinas dapat memantau peta dan RPH, mencatat/memperbarui status kasus penyakit serta memeriksa **Status Risiko Penyakit**, meninjau rekapitulasi data peternakan & produksi ternak, dan berkonsultasi dengan VETA.
- **Langkah Uji:**
  1. **Langkah 1 (Peta & RPH):** Buka menu **`Monitoring EWS`** dan **`Fasilitas RPH`**, lalu cek tautan **`WebGIS Dinas`** (`/p/tv-8f4a2c/peta`) untuk memastikan titik fasilitas RPH selaras dengan peta.
  2. **Langkah 2 (Penyakit & Status Risiko Penyakit):** Buka daftar kasus penyakit di **`Data Peternakan`** / **`Monitoring EWS`**, uji penyaring **`Semua Penyakit`**, **`PMK`**, dan **`LSD`**, catat atau perbarui status kasus, lalu cek pembaruan **`Status Risiko Penyakit`** (**`Bahaya / Merah`**, **`Waspada / Kuning`**, **`Aman / Hijau`**), ringkasan status desa, serta penanda kasus (**PMK** lingkaran / **LSD** berlian).
  3. **Langkah 3 (Data & Produksi Ternak):** Tinjau menu **`Dashboard`**, **`Data Peternakan`**, dan **`Produksi Ternak`**, uji pencarian/penyaring serta penambahan/pembaruan data produksi ternak.
  4. **Langkah 4 (Asisten Virtual VETA):** Buka panel **VETA** dan ajukan pertanyaan tentang data populasi, kasus penyakit, maupun kontak Puskeswan.
- **Tanda Berhasil:** Seluruh tabel, grafik (*Top 5 Kecamatan*, *Komposisi Komoditas*), peta fasilitas, pembaruan kasus, dan jawaban VETA berjalan lancar tanpa pesan kesalahan.
- **Cara Catat di Formulir:** Catat status masing-masing pada skenario **Peta & RPH**, **Pantau & Catat Penyakit**, **Data & Produksi Ternak**, dan **Asisten Virtual VETA**.

### 5.3 Skenario 6: Pencatatan Survei Triwulanan, Input Data Baru & Fasilitas RPH

![Formulir Input Data Peternakan Baru / Survei Triwulanan](assets/07_admin_input_data.png)
*Gambar 8: Formulir Input Data Baru (Survei Triwulanan) dengan pemilihan 27 kecamatan, triwulan, angka populasi (mendukung angka 0), serta luas lahan pakan (HMT).*

- **Tujuan:** Menguji pencatatan survei triwulanan populasi ternak dan kasus penyakit (termasuk pengujian **nilai 0** untuk mengenolkan data bila kasus sudah nihil), serta pembaruan fasilitas RPH.
- **Langkah Uji:**
  1. **Langkah 1:** Klik menu **`Input Data Baru`** di bilah sisi kiri.
  2. **Langkah 2:** Pilih **Nama Wilayah / Kecamatan** (Kode wilayah otomatis terisi), pilih **Tahun** dan **Triwulan Pencatatan**.
  3. **Langkah 3:** Isi jumlah populasi ternak dan kasus penyakit (uji juga memasukkan angka **`0`** pada salah satu kolom untuk memastikan sistem menerima nilai nol), lalu simpan.
  4. **Langkah 4:** Buka menu **`Fasilitas RPH`** untuk memeriksa pembaruan data operasional RPH.
- **Tanda Berhasil:** Data survei triwulanan berhasil disimpan (termasuk angka `0`), warna kepadatan pada Peta WebGIS ikut terbarui, dan data RPH tersimpan baik.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Input Data Baru & Survei Triwulanan**.

### 5.4 Skenario 7: Ekspor Laporan Resmi & Menu Hasil Uji Coba
- **Tujuan:** Memastikan Admin Dinas dapat mengunduh laporan resmi ber-kop Dinas serta **Dokumen Peta** dari `/p/tv-8f4a2c/ruang` dan membuka halaman **`Hasil Uji Coba`** (`/p/tv-8f4a2c/evaluasi`).
- **Langkah Uji:**
  1. **Langkah 1:** Buka menu **`Ekspor Laporan`** di `/p/tv-8f4a2c/ruang`, unduh laporan format **PDF**, **Excel Multi-Sheet**, serta **Dokumen Peta** (standar peta nasional & internasional).
  2. **Langkah 2:** Buka menu **`Hasil Uji Coba`** (atau `/p/tv-8f4a2c/evaluasi`), tinjau ringkasan hasil uji coba dan tombol unduh laporan uji coba.
- **Tanda Berhasil:** Berkas PDF, Excel, dan **Dokumen Peta** terunduh rapi tanpa kesalahan, dan halaman **`Hasil Uji Coba`** terbuka normal.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Ekspor Laporan & Hasil Uji Coba**.

### 5.5 Skenario 8 & Skenario 9: Batasan Akses Super Admin & Tampilan Ponsel
- **Tujuan:** Memastikan Admin Dinas tidak dapat membuka menu khusus Super Admin serta seluruh formulir & tabel tetap rapi di komputer maupun ponsel.
- **Langkah Uji:**
  1. **Langkah 1 (Batasan Akses):** Coba buka langsung alamat `/p/tv-8f4a2c/audit` pada bilah alamat peramban dan pastikan menu `Data Referensi`, `Kontak Puskeswan`, `Kelola Pengguna`, `Role & Permission`, serta `Keamanan Sistem` tetap tidak dapat diakses.
  2. **Langkah 2 (Tampilan Ponsel):** Uji navigasi menu samping, formulir `Input Data Baru`, tabel `Fasilitas RPH`, `Pengaturan Akun`, serta penggantian **mode gelap/terang** pada layar komputer dan ponsel.
- **Tanda Berhasil:** Halaman khusus Super Admin tertolak aman oleh sistem dan tampilan menyesuaikan ukuran layar dengan rapi.
- **Cara Catat di Formulir:** Catat status masing-masing pada skenario **Batasan Akses Super Admin** dan skenario **Tampilan Ponsel & Tata Letak**, lalu klik **Berikutnya** menuju **Halaman Penilaian Kemudahan Sistem**.

---

## Bab 6 — Panduan Uji Peran Super Admin (10 Skenario)

Peran **Super Admin** memiliki kewenangan penuh atas seluruh layanan Admin Dinas **ditambah** 6 menu khusus tata kelola: **`Data Referensi`**, **`Keamanan Sistem`** (pengaturan pakan HMT, pembatasan akses IP, mode pemeliharaan, dan cadangan/pemulihan data), **`Kontak Puskeswan`**, **`Kelola Pengguna`**, **`Role & Permission`** (pengaturan hak akses menu), serta **`Riwayat Aktivitas`** (`/p/tv-8f4a2c/audit`). Terdapat **10 Skenario lengkap** yang perlu diuji.

### 6.1 Skenario 1 sampai 5: Verifikasi Akses Penuh & Layanan Inti
- **Tujuan:** Memastikan seluruh menu operasional dan 6 menu khusus Super Admin tampil aktif, serta memastikan Peta WebGIS, **`Monitoring EWS`** (termasuk tombol **`Hitung Ulang Status Wilayah`** dan **`Status Risiko Penyakit`**), **`Dashboard`**, dan asisten virtual **VETA** berjalan sempurna.
- **Langkah Uji:**
  1. **Langkah 1:** Masuk dengan akun **Super Admin** melalui `/p/tv-8f4a2c`.
  2. **Langkah 2:** Periksa kelengkapan menu khusus Super Admin di bilah sisi kiri (`Data Referensi`, `Keamanan Sistem`, `Kontak Puskeswan`, `Kelola Pengguna`, `Role & Permission`) serta tautan **`Riwayat Aktivitas`** di bagian bawah.
  3. **Langkah 3:** Lakukan uji cepat pada Peta WebGIS (`/p/tv-8f4a2c/peta` & `/?preview=1`), **`Monitoring EWS`** (coba tombol **`Hitung Ulang Status Wilayah`** untuk menyegarkan status risiko seluruh wilayah), **`Dashboard Analitik`** (`/p/tv-8f4a2c/eksekutif`), dan asisten virtual **VETA**.
- **Tanda Berhasil:** Seluruh menu terbuka tanpa kendala, tombol **`Hitung Ulang Status Wilayah`** memperbarui status risiko dengan lancar, angka antar menu konsisten, dan VETA menampilkan data terbaru.
- **Cara Catat di Formulir:** Catat status masing-masing pada skenario 1 hingga 5 (**Masuk Akun**, **Peta WebGIS**, **Pantau Penyakit & Hitung Ulang Status Wilayah**, **Dashboard & Rekapitulasi**, **Asisten Virtual VETA**).

### 6.2 Skenario 6: Pengelolaan Data Referensi & Kontak Puskeswan
- **Tujuan:** Memastikan Super Admin dapat mengelola daftar induk sistem (**`Data Referensi`**) serta direktori layanan **`Kontak Puskeswan`** yang menjadi rujukan VETA.
- **Langkah Uji:**
  1. **Langkah 1:** Buka menu **`Data Referensi`**, uji penambahan atau penyuntingan data referensi **Komoditas**, **Penyakit**, dan **RPH**.
  2. **Langkah 2:** Buka menu **`Kontak Puskeswan`**, uji tambah/ubah/aktifkan status petugas Puskeswan Banyumas.
  3. **Langkah 3:** Buka panel **VETA** dan tanyakan kontak Puskeswan untuk memastikan perubahan langsung terbaca.
- **Tanda Berhasil:** Perubahan pada **`Data Referensi`** dan **`Kontak Puskeswan`** tersimpan permanen dan langsung tampil pada peta, daftar pilihan, serta jawaban VETA.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Data Referensi & Kontak Puskeswan**.

### 6.3 Skenario 7 & Skenario 8: Survei Triwulanan, Ekspor Laporan, Dokumen Peta & Hasil Uji Coba
- **Tujuan:** Memastikan pengisian survei triwulanan (termasuk nilai `0`) berjalan lancar, serta seluruh format unduhan (**PDF, Excel, Dokumen Peta**) dan menu **`Hasil Uji Coba`** (`/p/tv-8f4a2c/evaluasi` — termasuk pratinjau, impor hasil Google Form, dan unduh laporan uji coba) berfungsi penuh.
- **Langkah Uji:**
  1. **Langkah 1 (Survei Triwulanan):** Uji pengisian data baru di menu **`Input Data Baru`** dengan nilai `0` dan periksa pembaruan warna pada peta.
  2. **Langkah 2 (Ekspor & Hasil Uji Coba):** Uji unduhan **PDF**, **Excel**, dan **Dokumen Peta** di menu **`Ekspor Laporan`**, lalu buka **`Hasil Uji Coba`** dan periksa fitur pratinjau, tombol **`Import Hasil UAT dari Google Form`**, dan unduh laporan.
- **Tanda Berhasil:** Seluruh proses simpan, impor, pratinjau, dan unduh berkas selesai tanpa kesalahan.
- **Cara Catat di Formulir:** Catat status masing-masing pada skenario **Survei Triwulanan** dan skenario **Ekspor Laporan & Hasil Uji Coba**.

### 6.4 Skenario 9: Keamanan Sistem, Kelola Pengguna, Pengaturan Hak Akses & Riwayat Aktivitas

![Halaman Manajemen Role & Hak Akses Dynamic RBAC Super Admin](assets/08_superadmin_rbac_governance.png)
*Gambar 9: Halaman Pengaturan Hak Akses (`Role & Permission`) pada Panel Super Admin beserta menu khusus Super Admin dan tautan `Riwayat Aktivitas`.*

- **Tujuan:** Memastikan fitur pengamanan sistem tingkat kabupaten berjalan akurat dan seluruh aktivitas pengguna tercatat rapi.
- **Langkah Uji:**
  1. **Langkah 1 (`Keamanan Sistem`):** Buka menu **`Keamanan Sistem`**: tinjau pengaturan **Konversi Pakan HMT**, **Pembatasan Alamat IP**, **Mode Pemeliharaan** (Super Admin tetap dapat masuk meski mode pemeliharaan aktif), dan fitur **Cadangan & Pemulihan Data**.
  2. **Langkah 2 (`Kelola Pengguna` & `Role & Permission`):** Buka **`Kelola Pengguna`** untuk mengecek daftar akun, lalu buka **`Role & Permission`** untuk memeriksa daftar izin per peran (termasuk kontrol menu **`Hasil Uji Coba`**) serta uji sakelar `ON/OFF` dan **`Simpan Perubahan Izin`**.
  3. **Langkah 3 (`Riwayat Aktivitas`):** Buka **`Riwayat Aktivitas`** (`/p/tv-8f4a2c/audit`): periksa catatan riwayat masuk akun, perubahan data, dan pengaturan sistem.
- **Tanda Berhasil:** Pengaturan keamanan tersimpan aman, pengaturan hak akses berjalan dinamis, dan setiap aksi terekam lengkap di **`Riwayat Aktivitas`**.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Keamanan Sistem, Hak Akses & Riwayat Aktivitas**.

### 6.5 Skenario 10: Tampilan Ponsel, Tata Letak & Kenyamanan Lintas Peramban
- **Tujuan:** Memastikan seluruh halaman khusus Super Admin (tabel hak akses, daftar pengguna, **`Riwayat Aktivitas`**, **`Keamanan Sistem`**) tetap rapi di komputer maupun ponsel.
- **Langkah Uji:** Buka menu-menu Super Admin di layar komputer dan ponsel, serta uji pergantian mode gelap/terang.
- **Tanda Berhasil:** Tabel lebar dapat digeser rapi di dalam kotaknya tanpa merusak tata letak halaman utama.
- **Cara Catat di Formulir:** Pilih status yang sesuai pada skenario **Tampilan Ponsel & Tata Letak**, lalu klik **Berikutnya** menuju **Halaman Penilaian Kemudahan Sistem**.

---

## Bab 7 — Cara Mengisi Formulir Uji Coba & Penilaian Kemudahan Sistem

### 7.1 Arti 4 Pilihan Hasil Uji
Pada setiap pertanyaan skenario uji di formulir, pilih satu dari 4 status resmi berikut:

| Pilihan Hasil Uji | Kapan Dipilih |
| :--- | :--- |
| **`Berhasil`** | Seluruh langkah berjalan lancar dan hasil sesuai dengan *Tanda Berhasil*. |
| **`Berhasil dengan Catatan`** | Fitur utama berfungsi baik, namun ada hal kecil yang perlu disempurnakan (misalnya istilah atau tata letak sedikit rapat). Tuliskan catatannya di kolom Temuan. |
| **`Gagal`** | Fitur tidak bekerja, muncul pesan kesalahan, atau angka/tampilan salah. Wajib tulis nama skenario dan kejadiannya di kolom Temuan (serta unggah tangkapan layar jika ada). |
| **`Tidak Berlaku`** | Skenario tidak dapat dijalankan karena kendala jaringan, akun belum aktif, atau memang tidak termasuk dalam peran Anda. |

### 7.2 Panduan Mengisi 10 Pernyataan Kemudahan Sistem — Jangan Sampai Terbalik!
Pada **Halaman Akhir**, terdapat **10 pernyataan standar internasional** untuk menilai kemudahan penggunaan sistem menggunakan skala angka **1 (Sangat Tidak Setuju)** hingga **5 (Sangat Setuju)**.

> **PERHATIAN KHUSUS — POLA PERNYATAAN BERSELANG-SELING:**  
> Pertanyaan nomor **GANJIL (1, 3, 5, 7, 9)** bersifat **POSITIF** (semakin puas/mudah = pilih angka besar **4 atau 5**).  
> Pertanyaan nomor **GENAP (2, 4, 6, 8, 10)** bersifat **NEGATIF** (mengukur kerumitan/kebingungan: jika sistem mudah & tidak membingungkan, pilih angka kecil **1 atau 2**!).

| Nomor | Sifat | Pernyataan di Formulir | Jika Sistem Bagus & Mudah, Pilih: |
| :---: | :---: | :--- | :---: |
| **No. 1** | Positif (Ganjil) | Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse). | **4 atau 5** (Setuju) |
| **No. 2** | **Negatif (Genap)** | Saya merasa sistem ini **terlalu rumit** untuk digunakan. | **1 atau 2** (Tidak Setuju) |
| **No. 3** | Positif (Ganjil) | Saya merasa sistem ini mudah digunakan. | **4 atau 5** (Setuju) |
| **No. 4** | **Negatif (Genap)** | Saya **membutuhkan bantuan teknis** dari orang lain untuk dapat menggunakan sistem ini. | **1 atau 2** (Tidak Setuju) |
| **No. 5** | Positif (Ganjil) | Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik. | **4 atau 5** (Setuju) |
| **No. 6** | **Negatif (Genap)** | Saya merasa ada **terlalu banyak hal yang tidak konsisten** pada sistem ini. | **1 atau 2** (Tidak Setuju) |
| **No. 7** | Positif (Ganjil) | Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat. | **4 atau 5** (Setuju) |
| **No. 8** | **Negatif (Genap)** | Saya merasa sistem ini **sangat membingungkan / canggung** saat digunakan. | **1 atau 2** (Tidak Setuju) |
| **No. 9** | Positif (Ganjil) | Saya merasa sangat percaya diri menggunakan sistem ini. | **4 atau 5** (Setuju) |
| **No. 10** | **Negatif (Genap)** | Saya **perlu mempelajari banyak hal terlebih dahulu** sebelum dapat menggunakan sistem ini. | **1 atau 2** (Tidak Setuju) |

### 7.3 Rekomendasi Kelayakan Peluncuran Sistem
Pilih satu kesimpulan resmi sesuai pengalaman pengujian Anda:
- **`LULUS PENUH`** — Siap digunakan secara resmi oleh dinas & masyarakat tanpa kendala berat.
- **`LULUS BERSYARAT`** — Layak diuji coba terbatas dengan penyempurnaan ringan.
- **`BELUM LULUS`** — Ditemukan kendala berat yang wajib diperbaiki terlebih dahulu.

### 7.4 Catatan Kendala, Unggah Bukti Gambar & Masukan
1. **Catatan Kendala (Opsional):** Sebutkan nama skenario, langkah yang dilakukan, dan kejadian di layar. Jika seluruh skenario lancar, isi `-`.
2. **Bukti Tangkapan Layar (Opsional):** Unggah hingga **5 berkas** gambar (`PNG`/`JPG`) atau `PDF` (maksimal `10 MB` per berkas). Pastikan Anda sudah masuk akun Google/Gmail pada peramban agar tombol **Tambahkan file** aktif.
3. **Kritik, Saran, dan Masukan:** Sampaikan usulan penyempurnaan alur kerja kedinasan maupun tampilan.
4. Klik tombol **`Kirim`** di bagian paling bawah hingga muncul pesan konfirmasi resmi.

---

## Bab 8 — Ringkasan Cakupan Uji & Tindak Lanjut Panitia

### 8.1 Ringkasan Skenario Uji per Peran

| No | Ringkasan Skenario Uji | Warga / Publik | Staf Dinas | Admin Dinas | Super Admin |
| :---: | :--- | :---: | :---: | :---: | :---: |
| **1** | Masuk Akun Aparatur & Pembatasan Menu | — | ✓ | ✓ | ✓ |
| **2** | Peta Sebaran Ternak, Lapisan Wilayah & Fasilitas | ✓ | ✓ | ✓ | ✓ |
| **3** | Sebaran Penyakit (`Semua`/`PMK`/`LSD`) & Status Risiko Penyakit | ✓ | ✓ | ✓ | ✓ |
| **4** | Rekapitulasi Statistik & Dashboard Analitik | — | ✓ | ✓ | ✓ |
| **5** | Asisten Virtual VETA & Kontak Puskeswan | ✓ | ✓ | ✓ | ✓ |
| **6** | Pengelolaan Data Referensi & Kontak Puskeswan | — | — | — | ✓ |
| **7** | Survei Triwulanan (termasuk nilai `0`) & Fasilitas RPH | — | — | ✓ | ✓ |
| **8** | Ekspor Laporan (CSV, PDF, Excel, Dokumen Peta) & Hasil Uji Coba | — | ✓ | ✓ | ✓ |
| **9** | Keamanan Akses / Hak Akses / Keamanan Sistem / Riwayat Aktivitas | ✓ | ✓ | ✓ | ✓ |
| **10** | Tampilan Ponsel, Mode Gelap/Terang & Lintas Peramban | ✓ | ✓ | ✓ | ✓ |
| **Total** | **Jumlah Skenario per Peran** | **5** | **8** | **9** | **10** |

### 8.2 Alur Tindak Lanjut Setelah Pengujian
1. Seluruh hasil isian Google Form otomatis terekap ke dalam **Google Sheet Respons Uji Coba** milik Panitia.
2. Panitia mengunduh berkas respons (`.xlsx` / `.csv`) dan mengimpornya ke menu **`Hasil Uji Coba`** (`/p/tv-8f4a2c/evaluasi`) untuk menghitung persentase kelulusan tiap skenario serta skor rata-rata kemudahan sistem secara otomatis.
3. Temuan berkategori **`Gagal`** atau **`Tidak Berlaku`** beserta lampiran gambar ditindaklanjuti oleh tim pengembang sebelum penetapan berita acara peluncuran resmi TernakVerse Kabupaten Banyumas.

---

<details>
<summary>Catatan Referensi Panitia (Pemetaan Kode Formulir Otomatis)</summary>

*Bagian ini hanya untuk keperluan administrasi Panitia saat mencocokkan kolom spreadsheet Google Form dengan modul `Hasil Uji Coba` (`UAT`):*
- **Cabang Peran Google Form:** `Bagian 2A` = Warga / Publik (5 skenario), `Bagian 2B` = Staf Dinas (8 skenario), `Bagian 2C` = Admin Dinas (9 skenario), `Bagian 2D` = Super Admin (10 skenario).
- **Pemetaan Nomor Urut ke Kode Kolom:** `1` -> `TC-001`, `2` -> `TC-002`, `3` -> `TC-003`, `4` -> `TC-004`, `5` -> `TC-005`, `6` -> `TC-006`, `7` -> `TC-007`, `8` -> `TC-008`, `9` -> `TC-009`, `10` -> `TC-010`.
- **Pemetaan Hasil Uji:** `Berhasil` = `Passed`, `Berhasil dengan Catatan` = `Passed with Notes`, `Gagal` = `Failed`, `Tidak Berlaku` = `Blocked`.
- **Skala Kemudahan Sistem:** 10 pernyataan pada Halaman Akhir menggunakan standar *System Usability Scale* (`SUS-01` s.d. `SUS-10`).

</details>
