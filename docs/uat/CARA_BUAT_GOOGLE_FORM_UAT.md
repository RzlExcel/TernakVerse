# Panduan Pembuatan Google Form UAT TernakVerse (1 Tautan, 4 Peran Otomatis)

Panduan ini menjelaskan cara membuat **1 tautan Google Form UAT resmi** untuk seluruh 4 kelompok penguji TernakVerse Banyumas (`Publik / Peternak`, `Staff Dinas`, `Admin Dinas`, dan `Super Admin`) beserta **Google Sheet respons terhubung otomatis** menggunakan skrip `docs/uat/generate_uat_google_form.gs`.

Seluruh judul pertanyaan, skala SUS (1–5), pilihan perangkat, peramban, status eksekusi TC (`Passed`, `Passed with Notes`, `Failed`, `Blocked`), dan rekomendasi *Go-Live* pada skrip ini telah diselaraskan dengan pola parser importer di `app/Services/UatService.php`.

---

## Ringkasan Alur Cabang (*Branching*) 4 Peran

Responden cukup membuka **1 tautan formulir yang sama**:

1. **Bagian 1 — Identitas Penguji & Lingkungan**: Nama lengkap, instansi/kelompok ternak, perangkat uji, peramban, dan **Peran Penguji**.
2. **Bagian 2 — Skenario Kasus Uji (Otomatis sesuai peran yang dipilih)**:
   - **Bagian 2A (`Publik / Peternak`) — 5 TC**: `TC-002`, `TC-003`, `TC-005`, `TC-009`, `TC-010` *(Portal Publik `/`, VETA AI + CS Puskeswan, verifikasi zero data leakage & penolakan URL admin)*.
   - **Bagian 2B (`Staff Dinas` Read-Only) — 8 TC**: `TC-001`, `TC-002`, `TC-003`, `TC-004`, `TC-005`, `TC-008`, `TC-009`, `TC-010` *(Peta WebGIS `/p/tv-8f4a2c/peta`, Dashboard Eksekutif `/p/tv-8f4a2c/eksekutif`, VETA AI, 6 Ekspor Laporan Analitik & Matriks CSV, mode Baca-Saja)*.
   - **Bagian 2C (`Admin Dinas` Operasional) — 9 TC**: `TC-001`, `TC-002`, `TC-003`, `TC-004`, `TC-005`, `TC-007`, `TC-008`, `TC-009`, `TC-010` *(Panel Admin `/p/tv-8f4a2c/ruang`: Dashboard, Data Peternakan, Produksi Komoditas, Survei Triwulanan, Monitoring EWS, Fasilitas RPH, Evaluasi UAT, Ekspor Laporan PDF/Excel/KUGI/ISO XML, Pengaturan Akun — tanpa menu Super Admin)*.
   - **Bagian 2D (`Super Admin` Tata Kelola Lengkap) — 10 TC**: `TC-001` s.d. `TC-010` *(Seluruh fitur Admin Dinas ditambah 4 menu berlabel `[SA]` di sidebar: `Tata Kelola & Keamanan`, `CS Puskeswan`, `Manajemen Akun`, `Role & Permission` dengan matriks 39/39 izin lintas 10 modul pada UI Role & Permission serta kontrol modul Evaluasi UAT, ditambah menu `Master Data` dan tautan `Audit Trail` `/p/tv-8f4a2c/audit`)*.
3. **Bagian 3 — Survei SUS (10 Pertanyaan), Rekomendasi Go-Live & Temuan**: Setelah menyelesaikan bagian 2A/2B/2C/2D, seluruh penguji otomatis diarahkan ke Bagian 3 lalu tombol **Kirim**.

---

## Langkah 1 — Generate Form & Sheet via Google Apps Script (1 Klik)

1. Buka **[https://script.google.com](https://script.google.com)** menggunakan akun Google yang akan menjadi pemilik formulir & folder Google Drive bukti screenshot.
2. Klik **Proyek baru** (*New project*).
3. Hapus seluruh kode bawaan (`function myFunction() {}`) di file `Code.gs`.
4. Buka berkas [`generate_uat_google_form.gs`](./generate_uat_google_form.gs) dari repositori ini, salin seluruh isinya, lalu tempel ke `Code.gs`.
5. Tekan **Ctrl+S** (atau ikon Simpan) dan beri nama proyek, misalnya `Generator Form UAT TernakVerse`.
6. Pada bilah atas editor, pastikan fungsi terpilih adalah **`createTernakVerseUatForm`**, lalu klik **Jalankan** (*Run*).
7. Saat diminta otorisasi Google (*Authorization required*):
   - Klik **Tinjau izin** (*Review permissions*) -> pilih akun Google Anda.
   - Jika muncul peringatan *"Google hasn't verified this app"*, klik **Lanjutan** (*Advanced*) -> **Buka ... (tidak aman)** -> **Izinkan** (*Allow*).
8. Tunggu beberapa detik hingga eksekusi selesai, lalu lihat **Log Eksekusi** (*Execution log*) di bagian bawah layar. Anda akan memperoleh 3 tautan:
   - **Edit URL** *(untuk menyelesaikan Langkah 2 di bawah)*
   - **Published / Response URL** *(1 tautan yang dibagikan ke seluruh penguji)*
   - **Google Sheet URL** *(tempat respons masuk otomatis)*

---

## Langkah 2 — Aktivasi Pertanyaan Upload File Screenshot (~15 Detik)

> **Mengapa harus ditambahkan manual?**  
> API resmi Google Apps Script (`FormApp`) **tidak menyediakan** method `.addFileUploadItem()` (memanggilnya akan melempar `TypeError`). Oleh karena itu, skrip menyiapkan item placeholder tepat di Bagian 3 agar Anda dapat menggantinya dalam 15 detik melalui UI Google Form.

Lakukan langkah berikut pada **Edit URL**:

1. Buka **Edit URL** dari Execution Log.
2. Gulir ke **Bagian 3 — Survei Usability (SUS) & Rekomendasi Kelayakan Sistem**, tepat di bawah pertanyaan `Temuan Teknis / Kendala / Bug yang Ditemukan (Opsional)`.
3. Klik item placeholder bertuliskan:  
   `⚠️ [GANTI ITEM INI DENGAN PERTANYAAN UPLOAD FILE BUKTI SCREENSHOT] (Hapus item ini lalu klik '+' -> Upload file)`
4. Klik ikon **Tong Sampah (Hapus)** pada item placeholder tersebut.
5. Klik kembali pertanyaan `Temuan Teknis / Kendala / Bug yang Ditemukan (Opsional)`, lalu klik tombol **`+` (Tambahkan pertanyaan)** di bilah kanan.
6. Ubah tipe pertanyaan dari *Pilihan ganda* menjadi **Upload file** (*File upload*).
7. Jika muncul dialog *"Izinkan responden mengupload file ke Drive"*, klik **Lanjutkan** (*Continue*).
8. Atur properti pertanyaan sebagai berikut:
   - **Judul pertanyaan**: `Bukti Screenshot / Dokumentasi Pengujian (Opsional)`
   - **Izinkan hanya jenis file tertentu**: **Aktif (ON)** -> centang **Gambar** (`PNG/JPG`) dan **PDF**
   - **Jumlah file maksimal**: `5`
   - **Ukuran file maksimal**: `10 MB`
   - **Wajib diisi (*Required*)**: **MATI (OFF / Opsional)** agar responden yang tidak menemui bug tetap dapat mengirim formulir.

### Catatan Penting Login Akun Google/Gmail bagi Responden Dinas & Penguji

- Ketika pertanyaan **Upload file** aktif di Google Form, Google **mewajibkan setiap responden login ke akun Google / Gmail** sebelum dapat membuka dan mengisi formulir (demi keamanan penyimpanan lampiran di Google Drive pemilik form).
- Informasikan kepada penguji Dinas Pertanian, staf Puskeswan, dan peternak untuk membuka tautan formulir menggunakan peramban yang sudah masuk ke akun Google/Gmail masing-masing.
- **Alternatif tanpa login Google**: Apabila ada penguji lapangan yang tidak memiliki akun Google, Anda dapat menghapus pertanyaan *Upload file* tersebut dan menggantinya dengan pertanyaan *Paragraf* bertajuk `Tautan Bukti Screenshot (Google Drive / Imgur, Opsional)`.

---

## Langkah 3 — Dry-Run 4 Cabang Peran Sebelum Tautan Dibagikan

Sebelum membagikan **Published / Response URL** ke tim Dinas atau responden, lakukan uji coba cepat melalui tombol **Pratinjau** (ikon mata `👁️` di kanan atas editor Google Form):

| Cabang Peran di Bagian 1 | Tujuan Bagian | Jumlah TC | Tujuan Setelah Bagian 2 |
| --- | --- | --- | --- |
| `Publik / Peternak / Masyarakat Umum` | Bagian 2A | 5 TC (`TC-002, TC-003, TC-005, TC-009, TC-010`) | Langsung ke Bagian 3 (SUS & Rekomendasi) |
| `Staff Dinas — Mode Baca-Saja & Ekspor` | Bagian 2B | 8 TC (`TC-001..005, TC-008..010`) | Langsung ke Bagian 3 (SUS & Rekomendasi) |
| `Admin Dinas — Operasional Panel Dinas` | Bagian 2C | 9 TC (`TC-001..005, TC-007..010`) | Langsung ke Bagian 3 (SUS & Rekomendasi) |
| `Super Admin — Tata Kelola & RBAC Lengkap` | Bagian 2D | 10 TC (`TC-001..TC-010`) | Langsung ke Bagian 3 (SUS & Rekomendasi) |

Pastikan setiap cabang:
1. Tidak menampilkan bagian peran lain setelah memilih peran di Bagian 1.
2. Langsung melompat ke **Bagian 3 (SUS & Rekomendasi)** setelah klik **Berikutnya** di akhir Bagian 2A/2B/2C/2D.
3. Pertanyaan **Upload file** muncul di Bagian 3 dalam status opsional.

---

## Langkah 4 — Ekspor & Impor Hasil ke Dasbor UAT TernakVerse

> [!WARNING]
> **Catatan Penting Impor Cabang 4 Role (Pra-Impor ke Dasbor Evaluasi UAT):**
> Karena Google Form ini menggunakan percabangan otomatis 4 peran (`Bagian 2A`..`2D`), Google Sheet respons menghasilkan kolom `TC-001..010` yang **terpisah per cabang**. Parser `UatService` saat ini membaca **kolom terakhir yang cocok** per kode TC serta **menyamakan label `"Staff Dinas"` dan `"Admin Dinas"`** menjadi `admin_dinas`.
>
> Oleh karena itu, sebelum peningkatan importer `UatService` diterapkan pada tahap berikutnya:
> 1. Buat **tab gabungan (*merge*)** di Google Sheet: satukan ke dalam **1 baris per responden = 1 set kolom `TC-001..010`** yang terisi sesuai perannya (sedangkan kode TC yang tidak diujikan pada peran tersebut dapat dibiarkan `Blocked` atau disesuaikan sebelum impor), **atau**
> 2. Jadikan **Google Sheets sebagai master backup evaluasi** resmi sebelum melakukan impor ke `/p/tv-8f4a2c/evaluasi`.

1. Buka **Google Sheet Respons** dari tautan ketiga di Execution Log.
2. Siapkan tab gabungan sesuai catatan penting di atas, lalu unduh respons sebagai **Microsoft Excel (`.xlsx`)** atau **Comma-Separated Values (`.csv`)** melalui menu **File -> Download**.
3. Masuk ke panel admin TernakVerse (`/p/tv-8f4a2c/evaluasi` atau tab **Evaluasi UAT** di `/p/tv-8f4a2c/ruang`), lalu gunakan tombol **Import Hasil UAT dari Google Form**, atau jalankan melalui CLI:
   ```powershell
   php artisan uat:import-google-form path\ke\Respons_UAT_TernakVerse.xlsx
   ```
