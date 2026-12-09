# Kit Briefing, Skrip Walkthrough & Checklist Panitia UAT — TernakVerse Banyumas

Dokumen pendamping ini disiapkan bagi **Panitia UAT / Tim Fasilitator Dinas** untuk memandu jalannya sesi sosialisasi, pelaksanaan pengujian lapangan/ruangan, dan rekapitulasi hasil UAT TernakVerse Kabupaten Banyumas.

---

## 1. Naskah Briefing 5 Menit untuk Kepala Bidang, Staf Dinas & Puskeswan

> **Durasi:** ±5 menit | **Pembawa:** Ketua Tim / Fasilitator UAT  
> **Alat Bantu:** Layar proyektor menampilkan Portal Publik `/` dan Google Form UAT

**Menit 00:00 – 01:00 | Pembukaan & Tujuan Pertemuan**  
*"Assalamu'alaikum warahmatullahi wabarakatuh, selamat pagi Bapak/Ibu pimpinan bidang, rekan-rekan staf Dinas, petugas Puskeswan, serta perwakilan peternak Kabupaten Banyumas. Hari ini kita melaksanakan **User Acceptance Testing (UAT)** untuk sistem WebGIS Peternakan Terpadu **TernakVerse**. Tujuan utama sesi ini bukan menguji Bapak/Ibu, melainkan menguji apakah sistem TernakVerse sudah akurat, mudah dipakai, aman, dan benar-benar mendukung tugas kedinasan sebelum kita luncurkan secara resmi."*

**Menit 01:00 – 02:00 | Cara Kerja 1 Tautan untuk 4 Peran**  
*"Untuk memudahkan pengisian, kita hanya menggunakan **1 tautan Google Form yang sama**. Pada **Bagian 1**, setelah mengisi nama, instansi/Puskeswan/kelompok ternak, perangkat, dan peramban, Bapak/Ibu cukup memilih **Peran Penguji** sesuai tugas yang dibagikan Panitia:*
- ***Publik / Peternak*** *(5 skenario uji tanpa login),*
- ***Staff Dinas*** *(8 skenario mode baca-saja & ekspor laporan),*
- ***Admin Dinas*** *(9 skenario operasional input & survei triwulanan), atau*
- ***Super Admin*** *(10 skenario lengkap tata kelola & audit).*  
*Formulir akan otomatis menampilkan daftar skenario sesuai peran tersebut."*

**Menit 02:00 – 03:15 | Cara Masuk Aparatur Dinas (Stealth Login)**  
*"Satu hal penting yang perlu diperhatikan: saat membuka halaman utama TernakVerse, Bapak/Ibu **tidak akan melihat tombol Login** di menu atas. Itu memang dirancang demi keamanan agar pintu masuk internal tidak terbuka bagi umum.*  
*Untuk masuk sebagai Staff Dinas, Admin Dinas, atau Super Admin, ada dua cara:*
1. *Membuka langsung tautan khusus portal aparatur yang kami bagikan (`/p/tv-8f4a2c`), atau*
2. *Dari halaman utama, tekan **`Ctrl + Shift + L`** atau **klik 3 kali cepat pada Logo VETA** di pojok kiri atas hingga muncul jendela Otorisasi Internal.*  
*Email dan kata sandi uji kami bagikan terpisah secara tertutup per peserta."*

**Menit 03:15 – 04:30 | Dua Hal Wajib Diperhatikan Saat Mengisi Google Form**  
*"Ada dua pengingat penting saat mengisi Google Form:*
1. ***Pastikan sudah login akun Google/Gmail di peramban** sebelum membuka tautan Google Form, karena di Bagian 3 tersedia fitur **Upload File Bukti Screenshot (Opsional)**.*
2. *Pada **Bagian 3 (Survei Kemudahan Penggunaan / SUS)** terdapat 10 pernyataan skala 1 sampai 5 dengan pola **berselang-seling**. Pernyataan **Ganjil** (1, 3, 5, 7, 9) bersifat **positif** (mudah/bagus = pilih 4 atau 5). Pernyataan **Genap** (2, 4, 6, 8, 10) bersifat **negatif** (rumit/membingungkan): jika menurut Bapak/Ibu sistem ini mudah dan tidak rumit, **pilih angka kecil 1 atau 2** agar penilaiannya tidak terbalik."*

**Menit 04:30 – 05:00 | Penutup Briefing & Mulai Uji**  
*"Jika di tengah pengujian menemukan angka janggal, tampilan terpotong, atau tombol gagal berfungsi, silakan pilih status *Failed* atau *Passed with Notes*, catat kode TC-nya, dan ambil tangkapan layar untuk diunggah di Bagian 3. Tim pendamping siap membantu di ruangan. Mari kita mulai sesi pengujian!"*

---

## 2. Skrip Video Walkthrough Layar (3 Menit)

Dapat direkam panitia menggunakan perekam layar (*OBS / Clipchamp / Loom*) dan dibagikan ke grup peserta sebelum sesi UAT.

| Waktu | Adegan Layar | Narasi Suara (*Voiceover*) |
| :--- | :--- | :--- |
| **00:00 – 00:30** | Tampilkan halaman utama `/` (`01_publik_webgis.png`). Gerakkan kursor ke bilah atas, panel Data Peta, Layer Peta, dan klik salah satu kecamatan. | *"Selamat datang di panduan singkat UAT TernakVerse Banyumas. Ini adalah halaman utama publik yang dapat diakses langsung oleh peternak dan masyarakat tanpa login. Perhatikan di sini memang tidak ada tombol login demi keamanan. Anda dapat mencoba filter Populasi, Penyakit (Semua Penyakit, PMK, LSD) beserta zona risiko choropleth dan penanda kasusnya, serta klik wilayah kecamatan."* |
| **00:30 – 00:55** | Klik ikon VETA di kanan bawah (`03_chatbot_veta_publik.png`), buka daftar CS Petugas Puskeswan, lalu ketik satu pertanyaan. | *"Di sudut kanan bawah terdapat asisten virtual VETA. Klik untuk bertanya seputar populasi ternak, gejala penyakit hewan, atau melihat kontak 5 unit CS Puskeswan Kabupaten Banyumas."* |
| **00:55 – 01:25** | Klik 3x Logo VETA di kiri atas (atau tekan `Ctrl+Shift+L`) hingga muncul modal Otorisasi Internal (`02_stealth_login_modal.png`). Masuk sebagai **Staff Dinas** -> tampil `04_staff_peta_dinas.png` dan `05_staff_dashboard_eksekutif.png`. | *"Bagi aparatur Dinas, masuklah melalui tautan portal khusus atau klik 3 kali Logo VETA di kiri atas untuk memunculkan jendela Otorisasi Internal. Untuk Staff Dinas, Anda dapat meninjau Peta WebGIS Dinas, membuka Dashboard Eksekutif, memfilter komoditas per triwulan, dan mengunduh 6 laporan analitik serta matriks CSV dalam mode Baca-Saja."* |
| **01:25 – 02:05** | Tampilkan **Panel Admin Operasional** (`06_admin_panel_operasional.png`) lalu klik tab `Input Data Baru` (`07_admin_input_data.png`). | *"Untuk Admin Dinas, tersedia Panel Admin Operasional dengan 9 menu kerja harian, termasuk pencatatan Survei Triwulanan pada tab Input Data Baru yang mendukung angka nol, Monitoring EWS, Fasilitas RPH, Ekspor Laporan (PDF, Excel Multi-Sheet, KUGI, ISO 19115 XML), hingga Evaluasi UAT. Menu khusus Super Admin sengaja tidak tampil di sini."* |
| **02:05 – 02:30** | Tampilkan tampilan **Super Admin** pada `Role & Permission` (`08_superadmin_rbac_governance.png`) dan tunjukkan menu berlabel `[SA]`, `Master Data`, dan `Audit Trail`. | *"Sedangkan Super Admin dapat menguji pengelolaan Master Data, 4 menu berlabel [SA] (CS Puskeswan, Manajemen Akun, matriks 39/39 izin lintas 10 modul pada UI Role & Permission serta kontrol modul Evaluasi UAT, dan Tata Kelola & Keamanan), serta Audit Trail."* |
| **02:30 – 03:00** | Buka tab **Google Form UAT**: tunjukkan Bagian 1, contoh lompatan Bagian 2, dan Bagian 3 (peringatan SUS ganjil-genap + kotak Upload File opsional). | *"Terakhir, catat hasil pengujian di 1 tautan Google Form UAT. Pastikan peramban sudah login akun Google agar fitur Upload File Bukti Screenshot berfungsi. Perhatikan juga saat mengisi 10 pertanyaan SUS di Bagian 3: pertanyaan ganjil bernada positif, sedangkan pertanyaan genap bernada negatif. Terima kasih atas partisipasi Bapak/Ibu!"* |

---

## 3. Template Pesan Undangan WhatsApp (Grup Dinas & Puskeswan)

Salin dan sesuaikan bagian di dalam tanda kurung siku `[...]` sebelum dikirim ke grup koordinasi:

```text
Yth. Bapak/Ibu Pimpinan, Aparatur Dinas, Staf Puskeswan, dan Perwakilan Peternak Kabupaten Banyumas,

Dalam rangka persiapan peluncuran resmi sistem WebGIS Peternakan Terpadu *TernakVerse Kabupaten Banyumas*, kami mengundang Bapak/Ibu untuk berpartisipasi dalam kegiatan *User Acceptance Testing (UAT)* pada:

Hari/Tanggal : [Hari, Tanggal]
Waktu        : [Jam Mulai – Jam Selesai WIB]
Tempat/Media : [Ruang Rapat Dinas / Daring via Zoom]

*Tautan Penting:*
1. Portal WebGIS TernakVerse : [Tautan Portal Publik]
2. Portal Khusus Aparatur    : [Tautan Portal Aparatur /p/tv-8f4a2c]
   _(Atau dari halaman utama tekan Ctrl+Shift+L / klik 3x Logo VETA di kiri atas)_
3. Formulir UAT (1 Tautan)   : [Tautan Google Form UAT]
4. Buku Panduan & Kartu Cepat: [Tautan Drive / Lampiran PDF]

*Catatan Persiapan Wajib:*
- Mohon membuka tautan Google Form dalam keadaan *sudah login akun Google / Gmail* di browser masing-masing (diperlukan untuk fitur opsional Upload File Bukti Screenshot).
- Email & kata sandi akun uji khusus Aparatur Dinas akan dikirimkan secara *pribadi (japri)* oleh Panitia sesuai pembagian peran (Staff / Admin / Super Admin).
- Pengujian peran Publik / Peternak tidak memerlukan login akun.

Atas perhatian, waktu, dan masukan Bapak/Ibu demi penyempurnaan layanan peternakan Banyumas, kami ucapkan terima kasih.

Hormat kami,
*Panitia UAT TernakVerse Kabupaten Banyumas*
```

---

## 4. Checklist Panitia Pelaksana UAT (H-1, H-0, dan H+1)

### A. Persiapan H-1 (Sehari Sebelum Pengujian)
- [ ] **Verifikasi Portal & Data:** Pastikan portal TernakVerse berjalan normal, peta 27 kecamatan tampil utuh, dan 5 kontak CS Puskeswan aktif di menu VETA AI.
- [ ] **Siapkan Akun Uji & Kredensial Tertutup:** Siapkan daftar pembagian peran peserta (Publik, Staff Dinas, Admin Dinas, Super Admin). Pastikan **kata sandi uji hanya dikirim via jalur pribadi**, tidak ditempel di grup umum atau dokumen PDF panduan.
- [ ] **Aktivasi Google Form & Upload File (15 Detik):**
  - Jalankan `createTernakVerseUatForm` dari `docs/uat/generate_uat_google_form.gs`.
  - Ganti item placeholder `⚠️` di Bagian 3 menjadi pertanyaan **Upload file** (*Gambar PNG/JPG & PDF, maks 5 file, maks 10 MB, status Opsional/Tidak Wajib*).
- [ ] **Dry-Run 4 Cabang Peran:** Uji Pratinjau Google Form untuk keempat pilihan peran (Bagian 2A -> 3, 2B -> 3, 2C -> 3, 2D -> 3) dan pastikan semuanya langsung menuju Bagian 3.
- [ ] **Siapkan Dokumen Cetak/Digital:** Bagikan `PANDUAN_UAT_DINAS_TERNAKVERSE.pdf` dan cetak atau bagikan `KARTU_CEPAT_4_ROLE.pdf` (4 lembar A4) sesuai peran peserta.

### B. Pelaksanaan H-0 (Saat Sesi Pengujian Berlangsung)
- [ ] **Cek Login Google Peserta:** Ingatkan peserta di awal sesi untuk memastikan peramban sudah login ke akun Google/Gmail masing-masing agar tidak tertahan saat membuka Google Form (atau sediakan akun pendamping bagi perwakilan peternak yang belum memiliki akun Google).
- [ ] **Sampaikan Briefing 5 Menit:** Jelaskan fungsi *Stealth Login* (`Ctrl + Shift + L` / klik 3x Logo VETA) dan cara mengisi skala SUS ganjil-genap agar tidak terbalik.
- [ ] **Dampingi Pengujian Lintas Peran:**
  - Pastikan peserta **Admin Dinas** menguji input angka `0` di `Input Data Baru (Survei Triwulanan)`.
  - Pastikan peserta **Staff Dinas** menguji 6 tombol **Ekspor CSV** pada Dashboard Eksekutif (`/p/tv-8f4a2c/eksekutif`) dan memastikan mereka ditolak saat mencoba mengakses `/p/tv-8f4a2c/ruang` (tempat tombol ekspor PDF, Excel Multi-Sheet, KUGI, dan ISO 19115 XML berada untuk Admin Dinas & Super Admin).
  - Pastikan peserta **Super Admin** memeriksa `Master Data`, 4 menu berlabel `[SA]` (`CS Puskeswan`, `Manajemen Akun`, `Role & Permission` dengan matriks **39/39 izin lintas 10 modul pada UI Role & Permission serta kontrol modul Evaluasi UAT**, dan `Tata Kelola & Keamanan`), serta `Audit Trail`.
- [ ] **Pantau Responden Masuk:** Buka **Google Sheet Respons** secara berkala untuk memastikan seluruh peserta berhasil menekan tombol **Kirim**.

### C. Rekapitulasi H+1 (Setelah Pengujian Selesai)

> [!WARNING]
> **Catatan Penting Impor Cabang 4 Role (Pra-Impor ke Dasbor Evaluasi UAT):**
> Google Form bercabang menghasilkan kolom `TC-001..010` yang **terpisah per cabang** (`Bagian 2A`..`2D`), sedangkan parser `UatService` saat ini membaca **kolom terakhir yang cocok** per kode TC serta **menyamakan label `"Staff Dinas"` dan `"Admin Dinas"`** menjadi `admin_dinas`.
>
> Oleh karena itu, sebelum peningkatan importer `UatService` diterapkan pada tahap berikutnya, rekap hasil Google Sheet menggunakan **tab gabungan (*merge*)** (1 baris responden = 1 set kolom `TC-001..010` terisi sesuai perannya, dan kolom kosong dibiarkan `Blocked` / disesuaikan sebelum impor), atau jadikan **Google Sheets sebagai master backup evaluasi** resmi sebelum melakukan impor ke `/p/tv-8f4a2c/evaluasi`.

- [ ] **Unduh Respons Google Sheet:** Buka Google Sheet Respons (atau tab gabungan hasil *merge*) -> pilih **File -> Download -> Microsoft Excel (`.xlsx`)** atau **Comma-Separated Values (`.csv`)**.
- [ ] **Impor ke Dasbor Evaluasi UAT TernakVerse:**
  - Masuk sebagai Admin Dinas atau Super Admin -> buka `/p/tv-8f4a2c/evaluasi` (atau tab **Evaluasi UAT** di `/p/tv-8f4a2c/ruang`) -> unggah berkas `.xlsx`/`.csv` melalui tombol **Import Hasil UAT dari Google Form**, ATAU
  - Jalankan perintah impor melalui terminal server panitia:
    ```powershell
    php artisan uat:import-google-form path\ke\Respons_UAT_TernakVerse.xlsx
    ```
- [ ] **Verifikasi Bukti & Hitung Skor SUS:** Tinjau seluruh lampiran *screenshot* di Google Drive folder respons form, cocokkan temuan *Failed/Blocked* dengan catatan teknis responden, dan cek kalkulasi skor SUS serta tingkat kelulusan TC pada dasbor Evaluasi UAT.
- [ ] **Susun Daftar Perbaikan & Berita Acara:** Rekap temuan prioritas untuk tim pengembang sebelum penetapan status *Go-Live* resmi Dinas Kabupaten Banyumas.
