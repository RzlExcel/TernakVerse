<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue';
import { Head, router, Link, usePage } from '@inertiajs/vue3';
import ThemeToggle from '@/components/ternakverse/ThemeToggle.vue';
import VetaLogo from '@/components/ternakverse/VetaLogo.vue';
import {
    CheckCircle2,
    AlertCircle,
    AlertTriangle,
    XCircle,
    ArrowLeft,
    ArrowRight,
    Send,
    RotateCcw,
    Check,
    HelpCircle,
    ShieldCheck,
    Smartphone,
    Laptop,
    Monitor,
    Tablet,
    Globe,
    Award,
    User,
    Building2,
    Compass,
    SlidersHorizontal,
    Info,
    Calendar,
    Save
} from 'lucide-vue-next';

type CanonicalRole = 'publik' | 'staff' | 'admin' | 'superadmin';
type TestResultStatus = 'passed' | 'passed_with_notes' | 'failed' | 'blocked';

interface TestCaseItem {
    code: string;
    title: string;
    steps: string[];
    expected: string;
}

interface TestResultState {
    code: string;
    result: TestResultStatus | null;
    notes: string;
}

interface RoleConfigItem {
    value: string;
    label: string;
    short_label: string;
    description: string;
    applicable_test_cases: string[];
    tc_count: number;
}

interface PortalUrls {
    prefix?: string;
    login?: string;
    dinas?: string;
    dashboard?: string;
    admin?: string;
    uat?: string;
}

interface Props {
    testCases?: Record<string, string>;
    susQuestions?: Record<string | number, string>;
    roleConfigs?: RoleConfigItem[];
    portalPrefix?: string;
}

const props = defineProps<Props>();
const page = usePage();

const ALL_TEST_CASE_CODES = [
    'TC-001',
    'TC-002',
    'TC-003',
    'TC-004',
    'TC-005',
    'TC-006',
    'TC-007',
    'TC-008',
    'TC-009',
    'TC-010'
] as const;

const VALID_TEST_STATUSES = new Set<TestResultStatus>([
    'passed',
    'passed_with_notes',
    'failed',
    'blocked'
]);

// Pemetaan peran lama (draf tersimpan sebelumnya) ke 4 peran kanonik terbaru
const LEGACY_ROLE_MAP: Record<string, CanonicalRole> = {
    publik: 'publik',
    peternak: 'publik',
    umum: 'publik',
    akademisi: 'publik',
    peneliti: 'publik',
    lainnya: 'publik',
    staff: 'staff',
    petugas_lapangan: 'staff',
    dokter_hewan: 'staff',
    penyuluh: 'staff',
    stakeholder: 'staff',
    pimpinan: 'staff',
    kepala_dinas: 'staff',
    kabid: 'staff',
    dinas: 'staff',
    admin: 'admin',
    admin_dinas: 'admin',
    superadmin: 'superadmin'
};

const resolvedPortalPrefix = computed<string>(() => {
    const portalUrls = (page.props as { portal_urls?: PortalUrls }).portal_urls;
    const raw = props.portalPrefix || portalUrls?.prefix || 'p/tv-8f4a2c';
    return raw.replace(/^\/+|\/+$/g, '') || 'p/tv-8f4a2c';
});

// Fallback Konfigurasi 4 Peran Kanonik (selaras dengan UatService::getRoleConfigs() & generate_uat_google_form.gs)
const DEFAULT_ROLE_CONFIGS: RoleConfigItem[] = [
    {
        value: 'publik',
        label: 'Publik / Peternak / Masyarakat Umum',
        short_label: 'Publik / Peternak',
        description: 'Pengujian Portal Publik (/) tanpa login: WebGIS publik, sebaran penyakit (PMK/LSD), VETA AI & CS Puskeswan, keamanan akses, dan responsivitas.',
        applicable_test_cases: ['TC-002', 'TC-003', 'TC-005', 'TC-009', 'TC-010'],
        tc_count: 5
    },
    {
        value: 'staff',
        label: 'Staff Dinas (Baca-Saja & Ekspor)',
        short_label: 'Staff Dinas',
        description: 'Pengujian akun Staff Dinas (Read-Only + Ekspor): Peta WebGIS Dinas, Dashboard Eksekutif, VETA AI, 6 tombol ekspor CSV analitik, dan batasan baca-saja.',
        applicable_test_cases: ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-008', 'TC-009', 'TC-010'],
        tc_count: 8
    },
    {
        value: 'admin',
        label: 'Admin Dinas (Operasional Panel Dinas)',
        short_label: 'Admin Dinas',
        description: 'Pengujian akun Admin Dinas di Panel Operasional: survei triwulanan, data peternakan/produksi/EWS/RPH, ekspor PDF/Excel/KUGI/ISO, dan isolasi menu Super Admin.',
        applicable_test_cases: ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
        tc_count: 9
    },
    {
        value: 'superadmin',
        label: 'Super Admin (Tata Kelola & RBAC Lengkap)',
        short_label: 'Super Admin',
        description: 'Pengujian penuh seluruh 10 skenario sistem: seluruh fitur operasional ditambah Master Data, CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan, serta Audit Trail.',
        applicable_test_cases: ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
        tc_count: 10
    }
];

// Pilihan Peran Penguji (4 peran kanonik dari backend props.roleConfigs dengan fallback)
const ROLE_OPTIONS = computed<RoleConfigItem[]>(() => {
    const source = props.roleConfigs && props.roleConfigs.length > 0 ? props.roleConfigs : DEFAULT_ROLE_CONFIGS;
    return source.map((role) => ({
        ...role,
        applicable_test_cases: Array.isArray(role.applicable_test_cases) && role.applicable_test_cases.length > 0
            ? role.applicable_test_cases
            : [...ALL_TEST_CASE_CODES],
        tc_count: typeof role.tc_count === 'number' && role.tc_count > 0
            ? role.tc_count
            : (Array.isArray(role.applicable_test_cases) ? role.applicable_test_cases.length : ALL_TEST_CASE_CODES.length)
    }));
});

// 1. Skenario Kasus Uji Fungsional yang Disesuaikan per Peran & Fitur Aktif TernakVerse
function buildTestCaseForRole(code: string, role: string, prefix: string): TestCaseItem {
    const portalBase = `/${prefix}`;
    const petaUrl = `${portalBase}/peta`;
    const eksekutifUrl = `${portalBase}/eksekutif`;
    const ruangUrl = `${portalBase}/ruang`;
    const evaluasiUrl = `${portalBase}/evaluasi`;
    const auditUrl = `${portalBase}/audit`;
    const fallbackTitle = props.testCases?.[code] || code;

    switch (code) {
        case 'TC-001':
            if (role === 'staff') {
                return {
                    code,
                    title: 'Autentikasi Staff Dinas & Isolasi Hak Akses RBAC',
                    steps: [
                        `Masuk melalui portal internal (${portalBase}) atau Stealth Login (Ctrl+Shift+L / klik 3x logo VETA) menggunakan akun Staff Dinas`,
                        `Verifikasi pengalihan sesi otomatis ke Peta WebGIS Dinas (${petaUrl}) dan akses Dashboard Eksekutif (${eksekutifUrl})`,
                        'Pastikan hanya menu baca-saja & ekspor yang tampil, tanpa menu ubah/input data maupun Panel Admin'
                    ],
                    expected: 'Login berhasil, sesi diarahkan ke Peta WebGIS Dinas & Dashboard Eksekutif dengan menu baca-saja & ekspor terisolasi aman.'
                };
            }
            if (role === 'admin') {
                return {
                    code,
                    title: 'Autentikasi Admin Dinas & Isolasi Menu Operasional RBAC',
                    steps: [
                        `Masuk melalui portal internal (${portalBase}) atau Stealth Login (Ctrl+Shift+L / klik 3x logo VETA) menggunakan akun Admin Dinas`,
                        `Verifikasi pengalihan sesi ke Panel Admin Operasional (${ruangUrl})`,
                        'Pastikan menu operasional & Evaluasi UAT muncul, sedangkan menu Super Admin berlabel [SA] (CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan), Master Data, dan Audit Trail TIDAK muncul'
                    ],
                    expected: 'Login berhasil ke Panel Operasional dan menu sidebar terfilter akurat sesuai kewenangan Admin Dinas.'
                };
            }
            if (role === 'superadmin') {
                return {
                    code,
                    title: 'Autentikasi Super Admin & Verifikasi Akses Penuh RBAC',
                    steps: [
                        `Masuk melalui portal internal (${portalBase}) atau Stealth Login (Ctrl+Shift+L / klik 3x logo VETA) menggunakan akun Super Admin`,
                        `Periksa seluruh menu navigasi di Panel Operasional (${ruangUrl}): fitur operasional PLUS menu berlabel [SA] (CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan), Master Data, dan Audit Trail (${auditUrl})`
                    ],
                    expected: 'Login berhasil dengan seluruh modul operasional dan menu [SA] Super Admin aktif tanpa kendala otorisasi.'
                };
            }
            return {
                code,
                title: fallbackTitle,
                steps: [
                    `Buka portal internal (${portalBase}) atau gunakan Stealth Login (Ctrl+Shift+L / klik 3x logo VETA)`,
                    'Masuk menggunakan kredensial sesuai peran Anda (Staff Dinas, Admin Dinas, atau Super Admin)',
                    'Verifikasi pengalihan halaman awal dan isolasi menu sesuai tingkat kewenangan peran'
                ],
                expected: 'Pengguna berhasil masuk dan diarahkan ke halaman peran terkait dengan batasan menu RBAC yang akurat.'
            };

        case 'TC-002':
            if (role === 'publik') {
                return {
                    code,
                    title: 'Eksplorasi Peta WebGIS Publik, Basemap & Filter Layer Tematik',
                    steps: [
                        'Buka Portal Publik TernakVerse (/) dan uji pergantian basemap (Peta Standar, Satelit, dan Hybrid)',
                        'Aktifkan/nonaktifkan layer tematik (Batas Wilayah, Heatmap Populasi, Titik Fasilitas) serta filter komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam)',
                        'Klik salah satu poligon dari 27 kecamatan Kabupaten Banyumas untuk membuka popup ringkasan statistik publik'
                    ],
                    expected: 'Peta, basemap, poligon 27 kecamatan, dan detail popup responsif serta bebas dari data pribadi/sensitif (nol PII).'
                };
            }
            if (role === 'staff') {
                return {
                    code,
                    title: 'Eksplorasi Peta WebGIS Dinas, Basemap & Filter Layer Tematik',
                    steps: [
                        `Pada Peta WebGIS Dinas (${petaUrl}), uji pergantian basemap (Peta Standar, Satelit, dan Hybrid)`,
                        'Aktifkan/nonaktifkan layer tematik (Populasi, Penyakit, Fasilitas RPH/Puskeswan) serta filter komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam)',
                        'Klik poligon dari 27 kecamatan Kabupaten Banyumas untuk membuka panel drill-down kuantil & detail popup'
                    ],
                    expected: 'Poligon 27 kecamatan, basemap, dan panel drill-down menampilkan angka kuantil serta detail kecamatan secara akurat.'
                };
            }
            if (role === 'admin') {
                return {
                    code,
                    title: 'Eksplorasi Peta WebGIS, Monitoring EWS & Fasilitas RPH',
                    steps: [
                        `Periksa tab Monitoring EWS dan tab Fasilitas RPH di Panel Admin (${ruangUrl})`,
                        `Buka Peta WebGIS (${petaUrl}), uji pergantian basemap (Peta Standar, Satelit, Hybrid) dan filter komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam)`,
                        'Klik poligon dari 27 kecamatan Banyumas dan pastikan titik Fasilitas RPH serta detail popup tampil selaras'
                    ],
                    expected: 'Data Fasilitas RPH, EWS, basemap, dan visualisasi poligon 27 kecamatan tersinkronisasi lancar.'
                };
            }
            return {
                code,
                title: role === 'superadmin'
                    ? 'Eksplorasi Peta WebGIS, Drill-Down 27 Kecamatan & Layer Fasilitas'
                    : fallbackTitle,
                steps: [
                    `Periksa Peta WebGIS Dinas (${petaUrl}) dan Portal Publik (/?preview=1) beserta pergantian basemap (Peta Standar, Satelit, Hybrid)`,
                    'Uji filter komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam) dan layer tematik populasi serta fasilitas RPH & Puskeswan',
                    'Klik poligon dari 27 kecamatan Banyumas untuk memverifikasi akurasi detail popup & statistik kuantil'
                ],
                expected: 'Layer peta, basemap, poligon 27 kecamatan, detail popup, dan titik fasilitas berjalan presisi.'
            };

        case 'TC-003':
            if (role === 'publik') {
                return {
                    code,
                    title: 'Visualisasi Sebaran Penyakit Hewan (PMK/LSD) & Zonasi Risiko EWS',
                    steps: [
                        'Aktifkan layer sebaran penyakit hewan publik pada peta WebGIS (/)',
                        'Terapkan filter jenis penyakit (Semua Penyakit, PMK, dan LSD) beserta filter komoditas',
                        'Periksa zona risiko choropleth (Bahaya / Waspada / Aman), status EWS tingkat desa, dan penanda khusus PMK (lingkaran) serta LSD (belah ketupat)'
                    ],
                    expected: 'Zona risiko choropleth (Bahaya/Waspada/Aman), status EWS desa, dan penanda PMK/LSD tampil presisi dan mudah dipahami.'
                };
            }
            if (role === 'admin') {
                return {
                    code,
                    title: 'Visualisasi Sebaran Penyakit (PMK/LSD), Pencatatan Kasus & Zonasi Risiko EWS',
                    steps: [
                        `Buka data kasus penyakit pada tab Data Peternakan / Monitoring EWS di Panel Admin (${ruangUrl})`,
                        'Uji filter Semua Penyakit, PMK, dan LSD, lalu catat atau perbarui status kasus penyakit hewan',
                        'Verifikasi pembaruan zona risiko choropleth (Bahaya / Waspada / Aman), status EWS desa, dan penanda khusus PMK (lingkaran) serta LSD (belah ketupat)'
                    ],
                    expected: 'Perubahan status kasus tersimpan dan indikator zona risiko choropleth, status EWS desa, serta penanda PMK/LSD diperbarui akurat.'
                };
            }
            return {
                code,
                title: role === 'superadmin'
                    ? 'Visualisasi Sebaran Penyakit Hewan (PMK/LSD), Monitoring EWS & Zonasi Risiko'
                    : (role === 'staff' ? 'Visualisasi Sebaran Penyakit Hewan (PMK/LSD) & Zonasi Risiko EWS' : fallbackTitle),
                steps: [
                    `Tinjau layer surveilans penyakit hewan pada Portal WebGIS Dinas (${petaUrl})${role === 'superadmin' ? ' dan tab Monitoring EWS' : ''}`,
                    'Gunakan filter jenis penyakit (Semua Penyakit, PMK, dan LSD) beserta filter komoditas',
                    'Periksa akurasi zona risiko choropleth (Bahaya / Waspada / Aman), ringkasan status EWS tingkat desa, dan penanda khusus PMK (lingkaran) serta LSD (belah ketupat)'
                ],
                expected: 'Deteksi dini EWS, zona risiko choropleth (Bahaya/Waspada/Aman), dan penanda kasus PMK/LSD tergambar presisi dan konsisten.'
            };

        case 'TC-004':
            if (role === 'staff') {
                return {
                    code,
                    title: 'Rekapitulasi Statistik Populasi, Produksi & Dashboard Eksekutif',
                    steps: [
                        `Buka Dashboard Eksekutif (${eksekutifUrl})`,
                        'Ubah filter tahun, triwulan, komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam), dan kecamatan',
                        'Periksa keselarasan kartu KPI populasi, produksi, dan grafik tren/perbandingan antarwilayah'
                    ],
                    expected: 'Angka KPI populasi, produksi, dan grafik analitik terbarui secara reaktif dan konsisten.'
                };
            }
            if (role === 'admin') {
                return {
                    code,
                    title: 'Rekapitulasi Statistik Populasi, Data Peternakan & Produksi Komoditas',
                    steps: [
                        `Tinjau tab Dashboard, Data Peternakan, dan Produksi Komoditas di Panel Admin (${ruangUrl})`,
                        'Uji filter lintas komoditas dan lakukan tambah/ubah entri populasi atau produksi komoditas',
                        'Bandingkan ringkasan statistik dengan tampilan tabel dan paginasi'
                    ],
                    expected: 'Tabel, paginasi, dan ringkasan rekapitulasi populasi serta produksi komoditas konsisten.'
                };
            }
            return {
                code,
                title: role === 'superadmin'
                    ? 'Rekapitulasi Statistik Populasi, Produksi Komoditas & Dashboard Eksekutif'
                    : fallbackTitle,
                steps: [
                    `Bandingkan metrik pada tab Dashboard, Data Peternakan, dan Produksi Komoditas (${ruangUrl}) dengan Dashboard Eksekutif (${eksekutifUrl})`,
                    'Uji filter dinamis lintas komoditas (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam), tahun, dan triwulan'
                ],
                expected: 'Agregasi data antar modul identik dan grafik diperbarui cepat berkat cache serta partial reload.'
            };

        case 'TC-005':
            if (role === 'publik') {
                return {
                    code,
                    title: 'Interaksi Asisten AI Veteriner VETA & Kontak CS Puskeswan Banyumas',
                    steps: [
                        'Buka drawer Asisten AI Veteriner VETA di sudut kanan bawah portal publik (/)',
                        'Ajukan pertanyaan tentang populasi ternak Banyumas atau gejala penyakit hewan beserta kontak CS Puskeswan terdekat',
                        'Verifikasi respons streaming real-time serta kelengkapan daftar kontak CS dari 5 unit Puskeswan Banyumas yang aktif'
                    ],
                    expected: 'VETA merespons secara streaming dengan rujukan data akurat serta menampilkan informasi kontak CS Puskeswan Banyumas yang aktif.'
                };
            }
            if (role === 'superadmin') {
                return {
                    code,
                    title: 'Interaksi Asisten AI Veteriner VETA & Integrasi Data CS Puskeswan',
                    steps: [
                        'Buka drawer Asisten AI Veteriner VETA dan ajukan pertanyaan tentang populasi ternak serta kontak layanan CS Puskeswan Banyumas',
                        'Pastikan nomor/kontak CS dari 5 unit Puskeswan aktif yang ditampilkan VETA selaras dengan data pada menu CS Puskeswan'
                    ],
                    expected: 'Jawaban streaming VETA akurat, cepat, dan langsung merujuk data live CS Puskeswan terbaru.'
                };
            }
            return {
                code,
                title: role === 'staff'
                    ? 'Interaksi Asisten AI Veteriner VETA & Rujukan Data Internal'
                    : (role === 'admin' ? 'Interaksi Asisten AI Veteriner VETA & Verifikasi Jawaban Operasional' : fallbackTitle),
                steps: [
                    'Buka drawer Asisten AI Veteriner VETA dari antarmuka portal dinas/operasional',
                    'Ajukan pertanyaan teknis terkait data populasi, kasus penyakit hewan, maupun kontak CS Puskeswan Banyumas (5 unit Puskeswan aktif)',
                    'Periksa kecepatan respons streaming dan validitas rujukan sumber data geospasial'
                ],
                expected: 'VETA menjawab relevan secara streaming real-time dengan kutipan data geospasial dan kontak CS Puskeswan yang valid.'
            };

        case 'TC-006':
            return {
                code,
                title: role === 'superadmin'
                    ? 'Pengelolaan Master Data (Kecamatan/Desa/Komoditas/Fasilitas) & CS Puskeswan'
                    : fallbackTitle,
                steps: [
                    `Buka menu Master Data di Panel Super Admin (${ruangUrl}): uji pengelolaan master Kecamatan/Desa, Komoditas, Penyakit, dan Fasilitas RPH`,
                    'Buka menu [SA] CS Puskeswan: uji tambah, ubah, atau aktif/nonaktifkan kontak layanan dari 5 unit Puskeswan Banyumas',
                    'Simpan perubahan dan verifikasi sinkronisasi data pada daftar master serta respons Asisten AI VETA'
                ],
                expected: 'Perubahan Master Data dan kontak CS Puskeswan tersimpan bersih di basis data serta langsung terefleksi ke modul terkait dan VETA AI.'
            };

        case 'TC-007':
            return {
                code,
                title: role === 'admin'
                    ? 'Pencatatan Survei Triwulanan, Input Data Baru & Data Fasilitas RPH'
                    : (role === 'superadmin' ? 'Pencatatan Survei Triwulanan & Pembaruan Populasi/Penyakit' : fallbackTitle),
                steps: [
                    `Buka tab Input Data Baru (Survei Triwulanan) di Panel Admin (${ruangUrl})`,
                    'Lakukan input/upsert data jumlah populasi dan kasus penyakit pada kecamatan terpilih, termasuk pengujian input nilai 0 untuk reset data',
                    'Verifikasi pembaruan angka populasi/penyakit, kelas interval kuantil WebGIS, serta pembaruan operasional Fasilitas RPH'
                ],
                expected: 'Data survei triwulanan tersimpan bersih (termasuk nilai 0) dan langsung memperbarui populasi, kasus penyakit, serta kuantil WebGIS.'
            };

        case 'TC-008':
            if (role === 'staff') {
                return {
                    code,
                    title: 'Ekspor Laporan Analitik & 6 Tombol Ekspor CSV di Dashboard Eksekutif',
                    steps: [
                        `Buka Dashboard Eksekutif (${eksekutifUrl})`,
                        'Uji 6 tombol Ekspor CSV yang tersedia (Ekspor Ringkasan Analitik CSV, Ekspor Matriks CSV, serta Ekspor CSV pada panel Tren Penyakit, Komparasi Produksi, Peringkat Wilayah, dan Proporsi Komoditas)',
                        'Buka berkas hasil unduhan dan pastikan format kolom serta angka konsisten dengan dashboard'
                    ],
                    expected: 'Seluruh 6 berkas CSV terunduh utuh dengan format rapi dan angka selaras dengan data Dashboard Eksekutif.'
                };
            }
            if (role === 'superadmin') {
                return {
                    code,
                    title: 'Ekspor Laporan Resmi (PDF, Excel, KUGI, ISO 19115 XML) & Manajemen UAT',
                    steps: [
                        `Buka tab Ekspor Laporan di Panel Admin (${ruangUrl}) dan unduh format PDF, Excel Multi-Sheet, KUGI, serta ISO 19115 XML`,
                        `Buka tab Evaluasi UAT (${evaluasiUrl}) dan uji pratinjau metrik, impor spreadsheet UAT, serta unduh laporan UAT`
                    ],
                    expected: 'Seluruh format ekspor (PDF, Excel, KUGI, ISO 19115 XML) dan manajemen evaluasi UAT berjalan lancar tanpa error.'
                };
            }
            return {
                code,
                title: role === 'admin'
                    ? 'Ekspor Laporan Resmi (PDF, Excel, KUGI, ISO 19115 XML) & Evaluasi UAT'
                    : fallbackTitle,
                steps: [
                    `Buka tab Ekspor Laporan di Panel Admin (${ruangUrl}) dan unduh format PDF, Excel Multi-Sheet, KUGI, serta ISO 19115 XML`,
                    `Buka tab Evaluasi UAT (${evaluasiUrl}) untuk meninjau dasbor metrik dan ekspor laporan UAT`,
                    'Periksa kelengkapan struktur tabel, metadata geospasial, dan keselarasan angka pada berkas unduhan'
                ],
                expected: 'Seluruh berkas ekspor PDF, Excel, KUGI, dan ISO 19115 XML terunduh lengkap dengan format rapi dan data akurat.'
            };

        case 'TC-009':
            if (role === 'publik') {
                return {
                    code,
                    title: 'Keamanan Akses Publik, Proteksi Rute Internal (403/404) & Nol PII',
                    steps: [
                        'Pastikan tidak ada tombol login maupun tautan portal admin/internal yang terekspos di tampilan publik (/) dan tidak ada data pribadi (PII) yang bocor',
                        `Uji akses paksa tanpa login ke URL internal/admin (seperti ${ruangUrl} dan ${auditUrl})`
                    ],
                    expected: 'Tidak ada tombol login publik, nol PII terekspos, dan seluruh rute internal/admin tertolak aman (403/404/redirect).'
                };
            }
            if (role === 'staff') {
                return {
                    code,
                    title: 'Keamanan Batasan Mode Baca-Saja (Read-Only) & Proteksi Panel Admin',
                    steps: [
                        'Pastikan akun Staff Dinas beroperasi dalam mode baca-saja tanpa tombol tambah, ubah, atau hapus data',
                        `Uji akses paksa ke Panel Admin (${ruangUrl}), Audit Trail (${auditUrl}), atau aksi mutasi data`
                    ],
                    expected: 'Seluruh akses ke panel admin maupun permintaan mutasi ditolak aman (403 Forbidden) sesuai prinsip Read-Only Staff Dinas.'
                };
            }
            if (role === 'admin') {
                return {
                    code,
                    title: 'Keamanan & Isolasi Menu [SA] Super Admin pada Panel Dinas',
                    steps: [
                        'Pastikan Admin Dinas tidak dapat melihat maupun mengakses menu [SA] Super Admin (Master Data, CS Puskeswan, Manajemen Akun, Role & Permission, Tata Kelola & Keamanan)',
                        `Uji akses paksa langsung ke rute khusus Super Admin seperti Audit Trail (${auditUrl})`
                    ],
                    expected: 'Akses ke fitur dan rute khusus Super Admin ditolak aman (403 Forbidden) tanpa kebocoran konfigurasi sistem.'
                };
            }
            return {
                code,
                title: role === 'superadmin'
                    ? 'Tata Kelola & Keamanan, Maintenance, Firewall IP, RBAC & Audit Trail'
                    : fallbackTitle,
                steps: [
                    `Buka menu [SA] Tata Kelola & Keamanan di Panel Super Admin (${ruangUrl}): uji Konversi Pakan HMT, Firewall IP, Mode Pemeliharaan (pastikan Super Admin tetap bypass), dan Backup/Restore`,
                    'Buka menu [SA] Manajemen Akun serta Role & Permission untuk meninjau matriks izin peran lintas modul (termasuk modul Evaluasi UAT)',
                    `Buka Audit Trail (${auditUrl}) dan verifikasi seluruh aksi konfigurasi serta keamanan tercatat detail`
                ],
                expected: 'Seluruh fitur Tata Kelola & Keamanan, Maintenance, Firewall IP, Manajemen Akun, RBAC, dan Audit Trail bekerja presisi.'
            };

        case 'TC-010':
            if (role === 'publik') {
                return {
                    code,
                    title: 'Responsivitas Mobile, Mode Terang/Gelap & Kinerja Lintas Peramban',
                    steps: [
                        'Akses Portal Publik (/) melalui layar smartphone/tablet atau jendela browser sempit',
                        'Uji interaksi sentuh geser/zoom peta, drawer Asisten AI VETA, dan pergantian mode terang/gelap',
                        'Verifikasi kestabilan tata letak dan kecepatan muat pada peramban yang digunakan'
                    ],
                    expected: 'Tata letak adaptif tanpa overflow horizontal, target sentuh ergonomis (>= 44px), dan kontras mode terang/gelap terbaca tajam.'
                };
            }
            if (role === 'staff') {
                return {
                    code,
                    title: 'Responsivitas Mobile, Mode Terang/Gelap & Kinerja Lintas Peramban',
                    steps: [
                        `Uji tampilan Peta WebGIS Dinas (${petaUrl}) dan Dashboard Eksekutif (${eksekutifUrl}) di desktop serta perangkat mobile`,
                        'Uji pergantian mode terang/gelap, panel filter, dan keterbacaan grafik saat layar diperkecil'
                    ],
                    expected: 'Peta, grafik, dan panel filter beradaptasi mulus tanpa overflow horizontal atau elemen tumpang tindih.'
                };
            }
            if (role === 'admin') {
                return {
                    code,
                    title: 'Responsivitas Mobile, Mode Terang/Gelap & Kinerja Lintas Peramban',
                    steps: [
                        `Uji navigasi sidebar Panel Admin (${ruangUrl}), formulir Survei Triwulanan, dan tabel Fasilitas RPH di layar desktop maupun mobile`,
                        'Uji pergantian mode terang/gelap, Pengaturan Akun, dan kecepatan interaksi lintas tab'
                    ],
                    expected: 'Antarmuka operasional responsif tanpa elemen terpotong, kontras jelas, dan nyaman dioperasikan di berbagai perangkat.'
                };
            }
            return {
                code,
                title: 'Responsivitas Mobile, Mode Terang/Gelap & Kinerja Lintas Peramban',
                steps: [
                    `Uji seluruh tampilan Super Admin (Master Data, CS Puskeswan, Role & Permission, Tata Kelola & Keamanan, Audit Trail ${auditUrl}) di layar desktop dan mobile`,
                    'Uji pergantian mode terang/gelap, keterbacaan tabel lebar, serta kinerja muat halaman lintas peramban'
                ],
                expected: 'Tata letak konsisten bebas overflow horizontal, target sentuh ergonomis, dan kinerja tetap responsif.'
            };

        default:
            return {
                code,
                title: fallbackTitle,
                steps: ['Lakukan verifikasi fungsi sesuai skenario pengujian yang berlaku.'],
                expected: 'Fungsi bekerja sesuai ekspektasi tanpa kendala.'
            };
    }
}

// 2. Definisikan 10 Instrumen Pertanyaan SUS (System Usability Scale)
const DEFAULT_SUS_QUESTIONS = [
    { id: 1, text: props.susQuestions?.[1] || 'Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse).' },
    { id: 2, text: props.susQuestions?.[2] || 'Saya merasa sistem ini terlalu rumit untuk digunakan.' },
    { id: 3, text: props.susQuestions?.[3] || 'Saya merasa sistem ini mudah digunakan.' },
    { id: 4, text: props.susQuestions?.[4] || 'Saya membutuhkan bantuan teknis dari orang lain untuk dapat menggunakan sistem ini.' },
    { id: 5, text: props.susQuestions?.[5] || 'Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik.' },
    { id: 6, text: props.susQuestions?.[6] || 'Saya merasa ada terlalu banyak hal yang tidak konsisten pada sistem ini.' },
    { id: 7, text: props.susQuestions?.[7] || 'Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat.' },
    { id: 8, text: props.susQuestions?.[8] || 'Saya merasa sistem ini sangat membingungkan / canggung saat digunakan.' },
    { id: 9, text: props.susQuestions?.[9] || 'Saya merasa sangat percaya diri menggunakan sistem ini.' },
    { id: 10, text: props.susQuestions?.[10] || 'Saya perlu mempelajari banyak hal terlebih dahulu sebelum dapat menggunakan sistem ini.' }
];

// Pilihan Perangkat Uji
const DEVICE_OPTIONS = [
    { value: 'desktop', label: 'Laptop / PC Desktop (Windows)', icon: Monitor },
    { value: 'laptop', label: 'Laptop / PC Desktop (macOS / Linux)', icon: Laptop },
    { value: 'smartphone', label: 'Smartphone (Android)', icon: Smartphone },
    { value: 'mobile', label: 'Smartphone (iOS / iPhone)', icon: Smartphone },
    { value: 'tablet', label: 'Tablet / iPad', icon: Tablet }
];

// Pilihan Browser
const BROWSER_OPTIONS = [
    { value: 'chrome', label: 'Google Chrome' },
    { value: 'firefox', label: 'Mozilla Firefox' },
    { value: 'edge', label: 'Microsoft Edge' },
    { value: 'safari', label: 'Safari (Mobile / Desktop)' },
    { value: 'other', label: 'Lainnya' }
];

// Pilihan Hasil Uji Fungsional
const TEST_STATUS_OPTIONS = [
    { value: 'passed', label: 'Lulus (Passed)', colorClass: 'text-emerald-600 dark:text-emerald-400 border-emerald-500/30 bg-emerald-500/10' },
    { value: 'passed_with_notes', label: 'Lulus Catatan (Pass w/ Notes)', colorClass: 'text-amber-600 dark:text-amber-400 border-amber-500/30 bg-amber-500/10' },
    { value: 'failed', label: 'Gagal (Failed)', colorClass: 'text-rose-600 dark:text-rose-400 border-rose-500/30 bg-rose-500/10' },
    { value: 'blocked', label: 'Terblokir (Blocked)', colorClass: 'text-slate-600 dark:text-slate-400 border-slate-500/30 bg-slate-500/10' }
];

// Pilihan Rekomendasi Go-Live
const GO_LIVE_OPTIONS = [
    {
        value: 'go_live_ready',
        title: 'LULUS PENUH (Go-Live Ready)',
        desc: 'Sistem stabil, seluruh fungsionalitas utama berjalan prima tanpa kendala kritis. Siap diluncurkan untuk operasional kedinasan dan publik secara penuh.',
        badge: 'Rekomendasi Utama',
        colorClass: 'border-emerald-500/50 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
    },
    {
        value: 'conditional_pass',
        title: 'LULUS BERSYARAT (Conditional Pass)',
        desc: 'Sistem dapat dirilis terbatas atau program percontohan (pilot project), dengan syarat perbaikan minor atau penyempurnaan sebelum rilis skala besar.',
        badge: 'Rilis Bertahap',
        colorClass: 'border-amber-500/50 bg-amber-500/10 text-amber-700 dark:text-amber-300'
    },
    {
        value: 'hold',
        title: 'BELUM LULUS (Hold / Remediasi)',
        desc: 'Ditemukan kendala teknis atau kebutuhan penyesuaian fungsional mendesak yang memerlukan perbaikan sebelum sistem dapat diluncurkan ke pengguna.',
        badge: 'Perlu Perbaikan',
        colorClass: 'border-rose-500/50 bg-rose-500/10 text-rose-700 dark:text-rose-300'
    }
];

function createEmptyTestResults(): TestResultState[] {
    return ALL_TEST_CASE_CODES.map((code) => ({
        code,
        result: null,
        notes: ''
    }));
}

// State Formulir
const currentStep = ref(1);
const isSubmitting = ref(false);
const submitError = ref('');
const isConfirmed = ref(false);
const draftRestoredNotice = ref(false);
const lastSavedTime = ref<string | null>(null);

interface FormState {
    respondent_name: string;
    organization: string;
    tester_role: string;
    devices: string[];
    browser: string;
    test_results: TestResultState[];
    sus_answers: number[];
    go_live_recommendation: string;
    technical_findings: string;
    development_feedback: string;
}

const form = ref<FormState>({
    respondent_name: '',
    organization: '',
    tester_role: '',
    devices: [],
    browser: '',
    test_results: createEmptyTestResults(),
    sus_answers: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    go_live_recommendation: '',
    technical_findings: '',
    development_feedback: ''
});

// Validation Errors per Step
const stepErrors = ref<Record<string, string>>({});

// Konfigurasi peran terpilih & daftar TC aktif sesuai kewenangan peran
const selectedRoleConfig = computed<RoleConfigItem | null>(() => {
    return ROLE_OPTIONS.value.find((r) => r.value === form.value.tester_role) ?? null;
});

const applicableTestCaseCodes = computed<string[]>(() => {
    if (selectedRoleConfig.value) {
        return selectedRoleConfig.value.applicable_test_cases;
    }
    return [...ALL_TEST_CASE_CODES];
});

const outOfScopeTestCaseCodes = computed<string[]>(() => {
    const activeSet = new Set(applicableTestCaseCodes.value);
    return ALL_TEST_CASE_CODES.filter((code) => !activeSet.has(code));
});

const applicableTestCases = computed<TestCaseItem[]>(() => {
    const role = form.value.tester_role;
    const prefix = resolvedPortalPrefix.value;
    return applicableTestCaseCodes.value.map((code) => buildTestCaseForRole(code, role, prefix));
});

const totalInstrumentItems = computed<number>(() => {
    // 5 item profil + N skenario uji fungsional aktif + 10 item SUS + 3 item rekomendasi/masukan
    return 5 + applicableTestCases.value.length + 10 + 3;
});

function getTestResultByCode(code: string): TestResultState {
    let found = form.value.test_results.find((item) => item.code === code);
    if (!found) {
        found = { code, result: null, notes: '' };
        form.value.test_results.push(found);
    }
    return found;
}

const applicableTestEntries = computed<Array<{ tc: TestCaseItem; state: TestResultState }>>(() => {
    return applicableTestCases.value.map((tc) => ({
        tc,
        state: getTestResultByCode(tc.code)
    }));
});

// Kalkulasi Skor SUS Dinamis
const susCompletedCount = computed(() => {
    return form.value.sus_answers.filter((ans) => ans >= 1 && ans <= 5).length;
});

const susScore = computed<number>(() => {
    if (susCompletedCount.value < 10) return 0;
    let totalContribution = 0;
    for (let i = 0; i < 10; i++) {
        const val = form.value.sus_answers[i];
        if (i % 2 === 0) {
            // Pertanyaan ganjil (1, 3, 5, 7, 9 -> indeks 0, 2, 4, 6, 8)
            totalContribution += (val - 1);
        } else {
            // Pertanyaan genap (2, 4, 6, 8, 10 -> indeks 1, 3, 5, 7, 9)
            totalContribution += (5 - val);
        }
    }
    return Math.round(totalContribution * 2.5 * 100) / 100;
});

const susGrade = computed<string>(() => {
    const score = susScore.value;
    if (score < 50.0) return 'Poor';
    if (score <= 62.0) return 'OK';
    if (score <= 72.0) return 'Good';
    if (score <= 85.0) return 'Excellent';
    return 'Best Imaginable';
});

const susGradeColor = computed(() => {
    switch (susGrade.value) {
        case 'Best Imaginable':
        case 'Excellent':
            return 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border-emerald-500/30';
        case 'Good':
            return 'bg-teal-500/15 text-teal-700 dark:text-teal-400 border-teal-500/30';
        case 'OK':
            return 'bg-amber-500/15 text-amber-700 dark:text-amber-400 border-amber-500/30';
        default:
            return 'bg-rose-500/15 text-rose-700 dark:text-rose-400 border-rose-500/30';
    }
});

// Rekap Status Pengujian Fungsional (hanya menghitung TC aktif sesuai peran)
const testResultsSummary = computed(() => {
    const counts = {
        passed: 0,
        passed_with_notes: 0,
        failed: 0,
        blocked: 0,
        pending: 0,
        total: applicableTestEntries.value.length,
        verified: 0,
        outOfScope: outOfScopeTestCaseCodes.value.length
    };
    applicableTestEntries.value.forEach(({ state }) => {
        if (!state.result) counts.pending++;
        else if (state.result === 'passed') counts.passed++;
        else if (state.result === 'passed_with_notes') counts.passed_with_notes++;
        else if (state.result === 'failed') counts.failed++;
        else if (state.result === 'blocked') counts.blocked++;
    });
    counts.verified = counts.total - counts.pending;
    return counts;
});

// Helper Label Peran
function getRoleLabel(roleValue: string): string {
    const found = ROLE_OPTIONS.value.find((r) => r.value === roleValue);
    return found ? found.label : roleValue;
}

function getBrowserLabel(browserValue: string): string {
    const found = BROWSER_OPTIONS.find((b) => b.value === browserValue);
    return found ? found.label : browserValue;
}

function getDeviceLabels(deviceValues: string[]): string[] {
    return deviceValues.map((v) => {
        const found = DEVICE_OPTIONS.find((d) => d.value === v);
        return found ? found.label : v;
    });
}

function getRecommendationTitle(recValue: string): string {
    const found = GO_LIVE_OPTIONS.find((g) => g.value === recValue);
    return found ? found.title : recValue;
}

function normalizeDraftRole(rawRole: unknown): string {
    if (typeof rawRole !== 'string') return '';
    const key = rawRole.trim().toLowerCase();
    const mapped = LEGACY_ROLE_MAP[key] || key;
    return ROLE_OPTIONS.value.some((r) => r.value === mapped) ? mapped : '';
}

function normalizeDraftTestResults(rawResults: unknown): TestResultState[] {
    const base = createEmptyTestResults();
    if (!Array.isArray(rawResults)) return base;

    const byCode = new Map<string, TestResultState>();
    base.forEach((entry) => byCode.set(entry.code, entry));

    rawResults.forEach((raw) => {
        if (!raw || typeof raw !== 'object') return;
        const candidate = raw as { code?: unknown; result?: unknown; notes?: unknown };
        if (typeof candidate.code !== 'string') return;
        const target = byCode.get(candidate.code.toUpperCase());
        if (!target) return;

        if (typeof candidate.result === 'string' && VALID_TEST_STATUSES.has(candidate.result as TestResultStatus)) {
            target.result = candidate.result as TestResultStatus;
        }
        if (typeof candidate.notes === 'string') {
            target.notes = candidate.notes;
        }
    });

    return base;
}

function normalizeDraftSusAnswers(rawAnswers: unknown): number[] {
    const base = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
    if (!Array.isArray(rawAnswers)) return base;
    for (let i = 0; i < 10; i++) {
        const num = Number(rawAnswers[i]);
        if (Number.isInteger(num) && num >= 1 && num <= 5) {
            base[i] = num;
        }
    }
    return base;
}

// Persistensi Draft ke LocalStorage
const DRAFT_KEY = 'ternakverse_uat_draft';

function saveDraft(): void {
    if (typeof window === 'undefined') return;
    try {
        const payload = {
            form: form.value,
            currentStep: currentStep.value,
            savedAt: new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' })
        };
        localStorage.setItem(DRAFT_KEY, JSON.stringify(payload));
        lastSavedTime.value = payload.savedAt;
    } catch {
        // Abaikan jika storage penuh
    }
}

function restoreDraft(): void {
    if (typeof window === 'undefined') return;
    try {
        const raw = localStorage.getItem(DRAFT_KEY);
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (parsed && parsed.form && typeof parsed.form === 'object') {
            const saved = parsed.form as Partial<FormState>;
            const normalizedRole = normalizeDraftRole(saved.tester_role);
            const normalizedDevices = Array.isArray(saved.devices)
                ? saved.devices.filter((d): d is string => typeof d === 'string' && d.trim().length > 0)
                : [];

            form.value = {
                respondent_name: typeof saved.respondent_name === 'string' ? saved.respondent_name : '',
                organization: typeof saved.organization === 'string' ? saved.organization : '',
                tester_role: normalizedRole,
                devices: normalizedDevices,
                browser: typeof saved.browser === 'string' ? saved.browser : '',
                test_results: normalizeDraftTestResults(saved.test_results),
                sus_answers: normalizeDraftSusAnswers(saved.sus_answers),
                go_live_recommendation: typeof saved.go_live_recommendation === 'string' ? saved.go_live_recommendation : '',
                technical_findings: typeof saved.technical_findings === 'string' ? saved.technical_findings : '',
                development_feedback: typeof saved.development_feedback === 'string' ? saved.development_feedback : ''
            };

            const parsedStep = Number(parsed.currentStep);
            if (Number.isInteger(parsedStep) && parsedStep >= 1 && parsedStep <= 5) {
                currentStep.value = normalizedRole ? parsedStep : 1;
            }
            lastSavedTime.value = typeof parsed.savedAt === 'string' ? parsed.savedAt : null;
            draftRestoredNotice.value = true;
        }
    } catch {
        // Format draf rusak, bersihkan
        localStorage.removeItem(DRAFT_KEY);
    }
}

function resetForm(): void {
    if (typeof window !== 'undefined') {
        const confirmed = window.confirm('Apakah Anda yakin ingin mengosongkan seluruh isian formulir dan memulai dari awal?');
        if (!confirmed) return;
        localStorage.removeItem(DRAFT_KEY);
    }
    form.value = {
        respondent_name: '',
        organization: '',
        tester_role: '',
        devices: [],
        browser: '',
        test_results: createEmptyTestResults(),
        sus_answers: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
        go_live_recommendation: '',
        technical_findings: '',
        development_feedback: ''
    };
    currentStep.value = 1;
    stepErrors.value = {};
    submitError.value = '';
    draftRestoredNotice.value = false;
    lastSavedTime.value = null;
}

// Bersihkan error langkah 2 ketika peran penguji berubah (jawaban TC yang sama tetap dipertahankan)
watch(
    () => form.value.tester_role,
    () => {
        if (stepErrors.value.test_cases) {
            const { test_cases: _ignored, ...rest } = stepErrors.value;
            stepErrors.value = rest;
        }
    }
);

// Pantau perubahan form untuk auto-save draf
let saveTimer: ReturnType<typeof setTimeout> | null = null;
watch(
    form,
    () => {
        if (saveTimer) clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            saveDraft();
        }, 600);
    },
    { deep: true }
);

onMounted(() => {
    restoreDraft();
});

// Navigasi & Validasi Step
function validateStep(step: number): boolean {
    stepErrors.value = {};

    if (step === 1) {
        if (!form.value.respondent_name.trim()) {
            stepErrors.value.respondent_name = 'Nama responden wajib diisi.';
        }
        if (!form.value.organization.trim()) {
            stepErrors.value.organization = 'Instansi / unit kerja wajib diisi.';
        }
        if (!form.value.tester_role || !selectedRoleConfig.value) {
            stepErrors.value.tester_role = 'Silakan pilih peran penguji Anda.';
        }
        if (!form.value.devices || form.value.devices.length === 0) {
            stepErrors.value.devices = 'Pilih minimal 1 perangkat yang digunakan untuk pengujian.';
        }
        if (!form.value.browser) {
            stepErrors.value.browser = 'Silakan pilih peramban web utama yang digunakan.';
        }
    } else if (step === 2) {
        const unverified = applicableTestEntries.value.filter(({ state }) => !state.result);
        if (unverified.length > 0) {
            stepErrors.value.test_cases = `Terdapat ${unverified.length} skenario kasus uji yang belum diberi status hasil (${unverified.map((u) => u.tc.code).join(', ')}). Seluruh ${applicableTestEntries.value.length} kasus uji untuk peran ini wajib diverifikasi.`;
        }
    } else if (step === 3) {
        const unansweredIndices: number[] = [];
        form.value.sus_answers.forEach((ans, idx) => {
            if (ans < 1 || ans > 5) {
                unansweredIndices.push(idx + 1);
            }
        });
        if (unansweredIndices.length > 0) {
            stepErrors.value.sus = `Harap berikan penilaian untuk semua 10 pernyataan SUS. Pertanyaan nomor [${unansweredIndices.join(', ')}] belum dijawab.`;
        }
    } else if (step === 4) {
        if (!form.value.go_live_recommendation) {
            stepErrors.value.go_live_recommendation = 'Silakan pilih rekomendasi kelaikan Go-Live sistem.';
        }
    }

    return Object.keys(stepErrors.value).length === 0;
}

function nextStep(): void {
    if (!validateStep(currentStep.value)) {
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        return;
    }
    if (currentStep.value < 5) {
        currentStep.value++;
        saveDraft();
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }
}

function prevStep(): void {
    stepErrors.value = {};
    if (currentStep.value > 1) {
        currentStep.value--;
        saveDraft();
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }
}

function goToStep(target: number): void {
    if (target === currentStep.value) return;
    if (target < currentStep.value) {
        currentStep.value = target;
        stepErrors.value = {};
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        return;
    }
    // Jika melompat maju, validasi langkah saat ini
    if (validateStep(currentStep.value)) {
        currentStep.value = target;
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    }
}

// Submit UAT ke Backend (hanya kirim TC yang berlaku untuk peran terpilih; backend mencatat TC di luar peran sebagai blocked/N/A)
function handleSubmit(): void {
    if (!validateStep(1) || !validateStep(2) || !validateStep(3) || !validateStep(4)) {
        submitError.value = 'Terdapat data pengujian yang belum lengkap. Silakan periksa kembali setiap langkah.';
        return;
    }

    if (!isConfirmed.value) {
        submitError.value = 'Harap centang konfirmasi pernyataan kejujuran pengujian sebelum mengirimkan.';
        return;
    }

    isSubmitting.value = true;
    submitError.value = '';

    const payload = {
        respondent_name: form.value.respondent_name.trim(),
        organization: form.value.organization.trim(),
        tester_role: form.value.tester_role,
        devices: form.value.devices,
        browser: form.value.browser,
        test_results: applicableTestEntries.value.map(({ state }) => ({
            code: state.code,
            result: state.result,
            notes: state.notes ? state.notes.trim() : null
        })),
        sus_answers: form.value.sus_answers,
        go_live_recommendation: form.value.go_live_recommendation,
        technical_findings: form.value.technical_findings ? form.value.technical_findings.trim() : null,
        development_feedback: form.value.development_feedback ? form.value.development_feedback.trim() : null
    };

    router.post('/uat', payload, {
        onSuccess: () => {
            if (typeof window !== 'undefined') {
                localStorage.removeItem(DRAFT_KEY);
            }
        },
        onError: (errors) => {
            isSubmitting.value = false;
            const messages = Object.values(errors).flat();
            submitError.value = messages.length > 0 ? messages.join(' ') : 'Terjadi kesalahan saat menyimpan formulir UAT. Silakan coba beberapa saat lagi.';
            if (typeof window !== 'undefined') {
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },
        onFinish: () => {
            isSubmitting.value = false;
        }
    });
}
</script>

<template>
    <Head title="Formulir UAT Resmi - TernakVerse Banyumas" />

    <div class="min-h-screen bg-[#F8FAFC] dark:bg-[#090D16] text-[#171B17] dark:text-[#F5F5F5] font-ui transition-colors duration-200">
        <!-- Top Header Navigation -->
        <header class="border-b border-[#E0E4DD] dark:border-[#1E293B] bg-white/80 dark:bg-[#0D1117]/80 backdrop-blur-md sticky top-0 z-40">
            <div class="max-w-5xl mx-auto px-3 sm:px-6 h-16 flex items-center justify-between gap-2">
                <Link href="/" class="flex items-center gap-2 sm:gap-2.5 group min-w-0">
                    <div class="w-9 h-9 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-600 dark:text-[#00D084] group-hover:bg-emerald-500/20 transition-colors shrink-0">
                        <VetaLogo size="sm" />
                    </div>
                    <div class="min-w-0">
                        <div class="text-xs sm:text-sm font-bold tracking-tight text-[#171B17] dark:text-white flex items-center gap-1.5 truncate">
                            <span class="truncate">TERNAKVERSE</span>
                            <span class="text-2xs font-semibold px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-[#00D084] shrink-0">UAT</span>
                        </div>
                        <p class="hidden sm:block text-2xs text-[#5F675D] dark:text-[#94A3B8] truncate">Dinas Pertanian Kabupaten Banyumas</p>
                    </div>
                </Link>

                <div class="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
                    <div v-if="lastSavedTime" class="hidden md:flex items-center gap-1.5 text-2xs text-[#5F675D] dark:text-[#94A3B8]">
                        <Save class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" />
                        <span>Draf tersimpan {{ lastSavedTime }}</span>
                    </div>

                    <button
                        type="button"
                        @click="resetForm"
                        class="h-11 sm:h-9 px-2.5 sm:px-3 min-w-[44px] sm:min-w-0 justify-center text-2xs font-medium rounded-md border border-[#E0E4DD] dark:border-[#2D3748] text-[#5F675D] dark:text-[#94A3B8] hover:text-rose-600 dark:hover:text-rose-400 hover:border-rose-500/30 transition-colors flex items-center gap-1 cursor-pointer"
                        title="Kosongkan seluruh isian formulir"
                        aria-label="Reset Form"
                    >
                        <RotateCcw class="w-3.5 h-3.5 shrink-0" />
                        <span class="hidden sm:inline">Reset Form</span>
                    </button>

                    <Link
                        href="/"
                        class="h-11 sm:h-9 px-2.5 sm:px-3 min-w-[44px] sm:min-w-0 justify-center text-2xs font-semibold rounded-md bg-white dark:bg-[#1E293B] border border-[#E0E4DD] dark:border-[#334155] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#283548] transition-colors flex items-center gap-1 whitespace-nowrap"
                    >
                        <Compass class="w-3.5 h-3.5 shrink-0" />
                        <span class="sm:hidden">WebGIS</span>
                        <span class="hidden sm:inline">Ke WebGIS</span>
                    </Link>

                    <ThemeToggle size="sm" compact touch-friendly />
                </div>
            </div>
        </header>

        <!-- Main Container -->
        <main class="max-w-5xl mx-auto px-4 sm:px-6 py-6 sm:py-8 pb-20">
            <!-- Title & Briefing Banner -->
            <div class="mb-6 sm:mb-8 text-center sm:text-left flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-400 text-2xs font-semibold mb-2">
                        <ShieldCheck class="w-3.5 h-3.5" />
                        <span v-if="selectedRoleConfig">
                            Instrumen Verifikasi & Validasi Resmi ({{ totalInstrumentItems }} Item • {{ selectedRoleConfig.short_label }})
                        </span>
                        <span v-else>
                            Instrumen Verifikasi & Validasi Resmi (4 Peran Adaptif • 5–10 Kasus Uji)
                        </span>
                    </div>
                    <h1 class="text-xl sm:text-2xl font-bold font-display text-[#171B17] dark:text-white tracking-tight">
                        User Acceptance Testing (UAT) TernakVerse
                    </h1>
                    <p class="text-xs sm:text-sm text-[#5F675D] dark:text-[#94A3B8] mt-1 max-w-2xl">
                        Formulir pengujian kelaikan sistem informasi geospasial peternakan Kabupaten Banyumas sebelum rilis produksi penuh.
                    </p>
                </div>

                <div class="self-center sm:self-auto shrink-0 flex items-center gap-2 bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] px-3.5 py-2 rounded-xl shadow-tv-sm text-2xs">
                    <Calendar class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                    <div>
                        <div class="font-semibold text-[#171B17] dark:text-white">Masa Uji Validasi</div>
                        <div class="text-[#5F675D] dark:text-[#94A3B8]">November 2026 • Versi 2.0</div>
                    </div>
                </div>
            </div>

            <!-- Draft Restored Alert -->
            <div
                v-if="draftRestoredNotice"
                class="mb-6 p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-900 dark:text-emerald-300 text-xs flex items-center justify-between gap-3 shadow-tv-sm"
            >
                <div class="flex items-center gap-2">
                    <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" />
                    <span>Draf pengujian sebelumnya berhasil dipulihkan otomatis dari penyimpanan peramban. Anda dapat melanjutkan proses evaluasi.</span>
                </div>
                <button
                    type="button"
                    @click="draftRestoredNotice = false"
                    class="text-2xs font-semibold underline hover:no-underline shrink-0 text-emerald-700 dark:text-emerald-400"
                >
                    Tutup
                </button>
            </div>

            <!-- Global Error Banner -->
            <div
                v-if="submitError || Object.keys(stepErrors).length > 0"
                class="mb-6 p-4 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-800 dark:text-rose-300 text-xs flex items-start gap-3 shadow-tv-sm"
            >
                <AlertCircle class="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                <div class="flex-1 space-y-1">
                    <div class="font-bold">Mohon periksa kembali isian formulir:</div>
                    <div v-if="submitError">{{ submitError }}</div>
                    <ul v-if="Object.keys(stepErrors).length > 0" class="list-disc list-inside space-y-0.5">
                        <li v-for="(msg, field) in stepErrors" :key="field">{{ msg }}</li>
                    </ul>
                </div>
            </div>

            <!-- Step Indicator Bar -->
            <div class="mb-8 bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-3 sm:p-4 shadow-tv-sm">
                <div class="grid grid-cols-5 gap-1 sm:gap-2">
                    <button
                        v-for="stepNum in [1, 2, 3, 4, 5]"
                        :key="stepNum"
                        type="button"
                        @click="goToStep(stepNum)"
                        :aria-label="`Langkah ${stepNum}: ${['Profil Penguji', 'Uji Fungsional', 'Skala SUS', 'Rekomendasi', 'Ringkasan'][stepNum - 1]}`"
                        class="min-h-[44px] text-left p-2 rounded-lg transition-all flex flex-col sm:flex-row items-center sm:items-start justify-center sm:justify-start gap-1.5 sm:gap-2.5 relative cursor-pointer"
                        :class="[
                            currentStep === stepNum
                                ? 'bg-emerald-500/10 border border-emerald-500/30 text-emerald-700 dark:text-emerald-400 font-semibold'
                                : currentStep > stepNum
                                  ? 'text-[#171B17] dark:text-[#E2E8F0] hover:bg-[#F1F5F9] dark:hover:bg-[#1E293B]'
                                  : 'text-[#94A3B8] dark:text-[#64748B] hover:bg-[#F8FAFC] dark:hover:bg-[#161F2E]'
                        ]"
                    >
                        <!-- Step Badge / Number -->
                        <div
                            class="w-6 h-6 sm:w-7 sm:h-7 rounded-full flex items-center justify-center text-xs shrink-0 transition-colors"
                            :class="[
                                currentStep === stepNum
                                    ? 'bg-emerald-600 text-white shadow-tv-sm'
                                    : currentStep > stepNum
                                      ? 'bg-emerald-500/20 text-emerald-700 dark:text-emerald-400 font-bold'
                                      : 'bg-[#E2E8F0] dark:bg-[#1E293B] text-[#64748B]'
                            ]"
                        >
                            <Check v-if="currentStep > stepNum" class="w-3.5 h-3.5 stroke-[3]" />
                            <span v-else>{{ stepNum }}</span>
                        </div>

                        <!-- Step Title -->
                        <div class="hidden sm:block text-center sm:text-left min-w-0">
                            <div class="text-2xs sm:text-xs font-semibold truncate leading-tight">
                                <span v-if="stepNum === 1">Profil Penguji</span>
                                <span v-else-if="stepNum === 2">Uji Fungsional</span>
                                <span v-else-if="stepNum === 3">Skala SUS</span>
                                <span v-else-if="stepNum === 4">Rekomendasi</span>
                                <span v-else-if="stepNum === 5">Ringkasan</span>
                            </div>
                            <div class="hidden sm:block text-2xs text-[#5F675D] dark:text-[#94A3B8] truncate">
                                <span v-if="stepNum === 1">Q1 – Q5</span>
                                <span v-else-if="stepNum === 2">{{ applicableTestCases.length }} Kasus Uji</span>
                                <span v-else-if="stepNum === 3">10 Item SUS</span>
                                <span v-else-if="stepNum === 4">Go-Live & Saran</span>
                                <span v-else-if="stepNum === 5">Konfirmasi</span>
                            </div>
                        </div>
                    </button>
                </div>
                <div class="sm:hidden mt-2 pt-2 border-t border-[#E0E4DD] dark:border-[#1F2937] text-center text-xs font-semibold text-emerald-700 dark:text-emerald-400">
                    Langkah {{ currentStep }} dari 5:
                    <span v-if="currentStep === 1">Profil Penguji</span>
                    <span v-else-if="currentStep === 2">Uji Fungsional</span>
                    <span v-else-if="currentStep === 3">Skala SUS</span>
                    <span v-else-if="currentStep === 4">Rekomendasi</span>
                    <span v-else-if="currentStep === 5">Ringkasan</span>
                </div>
            </div>

            <!-- STEP 1: Identitas & Profil Penguji (Q1 - Q5) -->
            <div v-show="currentStep === 1" class="space-y-6">
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-5 sm:p-7 shadow-tv-sm">
                    <div class="border-b border-[#E0E4DD] dark:border-[#1F2937] pb-4 mb-6">
                        <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                            Langkah 1 dari 5 • Instrumen Q1 s/d Q5
                        </div>
                        <h2 class="text-lg font-bold font-display text-[#171B17] dark:text-white">
                            Identitas Responden & Profil Lingkungan Pengujian
                        </h2>
                        <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                            Data profil digunakan untuk analisis segmentasi respon serta validasi autentisitas pelaksanaan UAT.
                        </p>
                    </div>

                    <div class="space-y-6">
                        <!-- Q1: Nama Responden -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5" for="respondent_name">
                                1. Nama Lengkap Penguji / Responden <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[#94A3B8]">
                                    <User class="w-4 h-4" />
                                </div>
                                <input
                                    id="respondent_name"
                                    v-model="form.respondent_name"
                                    type="text"
                                    placeholder="Contoh: drh. Anita Wijayanti, M.Sc. / Budi Santoso"
                                    class="w-full h-11 pl-9 pr-3 text-xs sm:text-sm rounded-lg border border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] text-[#171B17] dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all"
                                    :class="{ 'border-rose-500 ring-1 ring-rose-500': stepErrors.respondent_name }"
                                />
                            </div>
                            <p v-if="stepErrors.respondent_name" class="mt-1 text-2xs text-rose-500">{{ stepErrors.respondent_name }}</p>
                        </div>

                        <!-- Q2: Instansi / Organisasi -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5" for="organization">
                                2. Instansi / Asosiasi / Kelompok Tani / Unit Kerja <span class="text-rose-500">*</span>
                            </label>
                            <div class="relative">
                                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-[#94A3B8]">
                                    <Building2 class="w-4 h-4" />
                                </div>
                                <input
                                    id="organization"
                                    v-model="form.organization"
                                    type="text"
                                    placeholder="Contoh: Dinas Pertanian Kabupaten Banyumas / Puskeswan Ajibarang"
                                    class="w-full h-11 pl-9 pr-3 text-xs sm:text-sm rounded-lg border border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] text-[#171B17] dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-transparent transition-all"
                                    :class="{ 'border-rose-500 ring-1 ring-rose-500': stepErrors.organization }"
                                />
                            </div>
                            <p v-if="stepErrors.organization" class="mt-1 text-2xs text-rose-500">{{ stepErrors.organization }}</p>
                        </div>

                        <!-- Q3: Peran Penguji -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5">
                                3. Peran & Kapasitas Penguji dalam Ekosistem TernakVerse <span class="text-rose-500">*</span>
                            </label>
                            <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mb-3">
                                Pilih peran pengujian Anda. Skenario kasus uji pada Langkah 2 akan menyesuaikan otomatis sesuai kewenangan peran (5, 8, 9, atau 10 skenario aktif).
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                <label
                                    v-for="role in ROLE_OPTIONS"
                                    :key="role.value"
                                    class="flex items-start gap-3 p-3.5 rounded-lg border transition-all cursor-pointer select-none"
                                    :class="[
                                        form.tester_role === role.value
                                            ? 'border-emerald-500 bg-emerald-500/10 ring-1 ring-emerald-500 text-emerald-950 dark:text-emerald-100'
                                            : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                    ]"
                                >
                                    <input
                                        type="radio"
                                        name="tester_role"
                                        :value="role.value"
                                        v-model="form.tester_role"
                                        class="mt-1 text-emerald-600 focus:ring-emerald-500 shrink-0"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center justify-between gap-1.5">
                                            <span class="text-xs font-bold">{{ role.label }}</span>
                                            <span class="px-1.5 py-0.5 rounded text-2xs font-semibold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-500/25 shrink-0">
                                                {{ role.tc_count }} Kasus Uji
                                            </span>
                                        </div>
                                        <div class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mt-1 leading-relaxed">{{ role.description }}</div>
                                    </div>
                                </label>
                            </div>
                            <p v-if="stepErrors.tester_role" class="mt-1 text-2xs text-rose-500">{{ stepErrors.tester_role }}</p>
                        </div>

                        <!-- Q4: Perangkat Uji -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5">
                                4. Perangkat yang Digunakan Selama Sesi Pengujian <span class="text-rose-500">*</span>
                            </label>
                            <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mb-3">
                                Dapat memilih lebih dari satu (multi-device) jika Anda menguji di beberapa perangkat.
                            </p>
                            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                <label
                                    v-for="dev in DEVICE_OPTIONS"
                                    :key="dev.value"
                                    class="flex items-center gap-2.5 p-3 rounded-lg border transition-all cursor-pointer select-none"
                                    :class="[
                                        form.devices.includes(dev.value)
                                            ? 'border-emerald-500 bg-emerald-500/10 ring-1 ring-emerald-500 text-emerald-950 dark:text-emerald-100 font-semibold'
                                            : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                    ]"
                                >
                                    <input
                                        type="checkbox"
                                        :value="dev.value"
                                        v-model="form.devices"
                                        class="text-emerald-600 rounded focus:ring-emerald-500 shrink-0"
                                    />
                                    <component :is="dev.icon" class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" />
                                    <span class="text-xs truncate">{{ dev.label }}</span>
                                </label>
                            </div>
                            <p v-if="stepErrors.devices" class="mt-1 text-2xs text-rose-500">{{ stepErrors.devices }}</p>
                        </div>

                        <!-- Q5: Peramban Web -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5">
                                5. Peramban Web (Browser) Utama Pengujian <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5">
                                <label
                                    v-for="brw in BROWSER_OPTIONS"
                                    :key="brw.value"
                                    class="flex items-center gap-2 p-3 rounded-lg border transition-all cursor-pointer select-none"
                                    :class="[
                                        form.browser === brw.value
                                            ? 'border-emerald-500 bg-emerald-500/10 ring-1 ring-emerald-500 text-emerald-950 dark:text-emerald-100 font-semibold'
                                            : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                    ]"
                                >
                                    <input
                                        type="radio"
                                        name="browser"
                                        :value="brw.value"
                                        v-model="form.browser"
                                        class="text-emerald-600 focus:ring-emerald-500 shrink-0"
                                    />
                                    <Globe class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" />
                                    <span class="text-xs truncate">{{ brw.label }}</span>
                                </label>
                            </div>
                            <p v-if="stepErrors.browser" class="mt-1 text-2xs text-rose-500">{{ stepErrors.browser }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 2: Verifikasi Kasus Uji Fungsional Sesuai Peran -->
            <div v-show="currentStep === 2" class="space-y-6">
                <!-- Header Card & Completion Summary -->
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-5 sm:p-7 shadow-tv-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-[#E0E4DD] dark:border-[#1F2937] pb-4 mb-5">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                                Langkah 2 dari 5 • {{ applicableTestCases.length }} Kasus Uji Aktif ({{ selectedRoleConfig?.short_label || 'Semua Peran' }})
                            </div>
                            <h2 class="text-lg font-bold font-display text-[#171B17] dark:text-white">
                                Verifikasi {{ applicableTestCases.length }} Kasus Uji Fungsional Inti
                            </h2>
                            <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                                Uji setiap skenario fungsional yang sesuai dengan peran Anda pada sistem TernakVerse dan tetapkan hasil pengujian sesuai kondisi aktual.
                            </p>
                        </div>

                        <!-- Counter Status -->
                        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-300 text-xs font-semibold self-start sm:self-auto shrink-0">
                            <CheckCircle2 class="w-4 h-4 shrink-0" />
                            <span>{{ testResultsSummary.verified }} / {{ testResultsSummary.total }} Kasus Uji Terverifikasi</span>
                        </div>
                    </div>

                    <!-- Banner Cakupan Peran & Out-of-Scope N/A -->
                    <div
                        v-if="outOfScopeTestCaseCodes.length > 0"
                        class="mb-4 p-3.5 rounded-xl bg-sky-500/10 border border-sky-500/25 text-sky-900 dark:text-sky-200 text-xs flex items-start gap-2.5"
                    >
                        <Info class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0 mt-0.5" />
                        <div class="leading-relaxed">
                            <span class="font-bold">{{ applicableTestCases.length }} dari 10 skenario aktif untuk peran ini</span>
                            — {{ outOfScopeTestCaseCodes.length }} skenario di luar kewenangan peran
                            (<span class="font-mono font-semibold">{{ outOfScopeTestCaseCodes.join(', ') }}</span>)
                            otomatis dicatat sebagai <span class="font-semibold">Out-of-Scope / N/A</span> saat pengiriman.
                        </div>
                    </div>
                    <div
                        v-else-if="selectedRoleConfig"
                        class="mb-4 p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/25 text-emerald-900 dark:text-emerald-200 text-xs flex items-start gap-2.5"
                    >
                        <Info class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0 mt-0.5" />
                        <div class="leading-relaxed">
                            <span class="font-bold">10 dari 10 skenario aktif untuk peran {{ selectedRoleConfig.short_label }}</span>
                            — seluruh modul operasional, Master Data, CS Puskeswan, RBAC, Tata Kelola & Keamanan, dan Audit Trail tercakup dalam sesi ini.
                        </div>
                    </div>

                    <!-- Panduan Status Pengujian -->
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-2xs mb-2">
                        <div class="p-2 rounded-lg bg-emerald-500/10 border border-emerald-500/20 text-emerald-800 dark:text-emerald-300">
                            <div class="font-bold">Passed (Lulus)</div>
                            <div>Fungsi bekerja 100% sesuai ekspektasi tanpa kendala.</div>
                        </div>
                        <div class="p-2 rounded-lg bg-amber-500/10 border border-amber-500/20 text-amber-800 dark:text-amber-300">
                            <div class="font-bold">Pass w/ Notes</div>
                            <div>Fungsi berjalan namun terdapat masukan minor/tata letak.</div>
                        </div>
                        <div class="p-2 rounded-lg bg-rose-500/10 border border-rose-500/20 text-rose-800 dark:text-rose-300">
                            <div class="font-bold">Failed (Gagal)</div>
                            <div>Fitur error, crash, atau hasil perhitungan tidak akurat.</div>
                        </div>
                        <div class="p-2 rounded-lg bg-slate-500/10 border border-slate-500/20 text-slate-800 dark:text-slate-300">
                            <div class="font-bold">Blocked (Terblokir)</div>
                            <div>Tidak dapat diuji akibat prasyarat tidak terpenuhi.</div>
                        </div>
                    </div>
                </div>

                <!-- Applicable Test Cases List -->
                <div class="space-y-4">
                    <div
                        v-for="entry in applicableTestEntries"
                        :key="entry.tc.code"
                        class="bg-white dark:bg-[#111827] border rounded-xl p-5 shadow-tv-sm transition-all"
                        :class="[
                            entry.state.result === 'passed'
                                ? 'border-emerald-500/40 bg-emerald-500/[0.02]'
                                : entry.state.result === 'passed_with_notes'
                                  ? 'border-amber-500/40 bg-amber-500/[0.02]'
                                  : entry.state.result === 'failed'
                                    ? 'border-rose-500/40 bg-rose-500/[0.02]'
                                    : entry.state.result === 'blocked'
                                      ? 'border-slate-500/40 bg-slate-500/[0.02]'
                                      : 'border-[#E0E4DD] dark:border-[#1F2937]'
                        ]"
                    >
                        <!-- Header Test Case -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded font-mono font-bold text-xs bg-slate-900 text-white dark:bg-white dark:text-slate-900 shrink-0">
                                    {{ entry.tc.code }}
                                </span>
                                <h3 class="text-sm font-bold text-[#171B17] dark:text-white">
                                    {{ entry.tc.title }}
                                </h3>
                            </div>

                            <!-- Selected Status Pill -->
                            <div v-if="entry.state.result" class="self-start sm:self-auto shrink-0">
                                <span
                                    v-if="entry.state.result === 'passed'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30"
                                >
                                    <CheckCircle2 class="w-3 h-3" /> Lulus (Passed)
                                </span>
                                <span
                                    v-else-if="entry.state.result === 'passed_with_notes'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-amber-500/15 text-amber-700 dark:text-amber-400 border border-amber-500/30"
                                >
                                    <AlertTriangle class="w-3 h-3" /> Lulus Catatan
                                </span>
                                <span
                                    v-else-if="entry.state.result === 'failed'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-rose-500/15 text-rose-700 dark:text-rose-400 border border-rose-500/30"
                                >
                                    <XCircle class="w-3 h-3" /> Gagal (Failed)
                                </span>
                                <span
                                    v-else-if="entry.state.result === 'blocked'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-slate-500/15 text-slate-700 dark:text-slate-400 border border-slate-500/30"
                                >
                                    <HelpCircle class="w-3 h-3" /> Terblokir
                                </span>
                            </div>
                        </div>

                        <!-- Langkah Pengujian (Steps) -->
                        <div class="mb-3 p-3 rounded-lg bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] text-2xs sm:text-xs">
                            <div class="font-bold text-[#171B17] dark:text-white mb-1.5 flex items-center gap-1.5">
                                <SlidersHorizontal class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400" />
                                <span>Langkah-Langkah Pengujian Operasional:</span>
                            </div>
                            <ol class="list-decimal list-inside space-y-1 text-[#475569] dark:text-[#CBD5E1]">
                                <li v-for="(step, sIdx) in entry.tc.steps" :key="sIdx">
                                    {{ step }}
                                </li>
                            </ol>
                        </div>

                        <!-- Hasil yang Diharapkan (Expected Result) -->
                        <div class="mb-4 p-3 rounded-lg bg-emerald-500/5 dark:bg-emerald-500/10 border border-emerald-500/20 text-2xs sm:text-xs">
                            <span class="font-bold text-emerald-800 dark:text-emerald-300">Hasil yang Diharapkan: </span>
                            <span class="text-emerald-950 dark:text-emerald-100">{{ entry.tc.expected }}</span>
                        </div>

                        <!-- Pilihan Hasil Uji (Radio 4 Status) -->
                        <div class="mb-3">
                            <label class="block text-2xs font-bold uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8] mb-1.5">
                                Hasil Pengujian Anda <span class="text-rose-500">*</span>
                            </label>
                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <label
                                    v-for="st in TEST_STATUS_OPTIONS"
                                    :key="st.value"
                                    class="flex items-center gap-2 p-2.5 rounded-lg border text-2xs sm:text-xs transition-all cursor-pointer select-none"
                                    :class="[
                                        entry.state.result === st.value
                                            ? st.colorClass + ' ring-1 ring-current font-bold'
                                            : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                    ]"
                                >
                                    <input
                                        type="radio"
                                        :name="'result_' + entry.tc.code"
                                        :value="st.value"
                                        v-model="entry.state.result"
                                        class="text-emerald-600 focus:ring-emerald-500 shrink-0"
                                    />
                                    <span class="truncate">{{ st.label }}</span>
                                </label>
                            </div>
                        </div>

                        <!-- Textarea Catatan Tambahan -->
                        <div>
                            <input
                                v-model="entry.state.notes"
                                type="text"
                                placeholder="Catatan temuan / masukan spesifik untuk skenario ini (opsional)..."
                                class="w-full h-9 px-3 text-2xs sm:text-xs rounded-lg border border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] text-[#171B17] dark:text-white focus:outline-none focus:ring-1 focus:ring-emerald-500 transition-all placeholder:text-[#94A3B8]"
                            />
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 3: Evaluasi System Usability Scale (SUS) (Q16 - Q25) -->
            <div v-show="currentStep === 3" class="space-y-6">
                <!-- Header Card & Live SUS Score Indicator -->
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-5 sm:p-7 shadow-tv-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#E0E4DD] dark:border-[#1F2937] pb-5 mb-5">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                                Langkah 3 dari 5 • Instrumen Q16 s/d Q25
                            </div>
                            <h2 class="text-lg font-bold font-display text-[#171B17] dark:text-white">
                                Evaluasi Kelaikan & Kegunaan Sistem (SUS Scale)
                            </h2>
                            <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                                Metrik internasional System Usability Scale (Brooke, 1996) untuk mengukur kemudahan, efektivitas, dan kepuasan pengguna.
                            </p>
                        </div>

                        <!-- Live SUS Preview Card -->
                        <div class="p-3.5 rounded-xl border flex items-center gap-3.5 bg-[#F8FAFC] dark:bg-[#0D1117] border-[#E0E4DD] dark:border-[#1E293B] shadow-tv-sm min-w-[200px]">
                            <div class="w-10 h-10 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-600 dark:text-[#00D084] shrink-0">
                                <Award class="w-5 h-5" />
                            </div>
                            <div>
                                <div class="text-2xs font-semibold text-[#5F675D] dark:text-[#94A3B8]">Skor SUS Terkalkulasi</div>
                                <div class="flex items-baseline gap-2">
                                    <span class="text-xl font-bold font-display text-[#171B17] dark:text-white">
                                        {{ susCompletedCount === 10 ? susScore : '--' }}
                                    </span>
                                    <span class="text-2xs text-[#94A3B8]">/ 100</span>
                                    <span
                                        v-if="susCompletedCount === 10"
                                        class="px-2 py-0.5 rounded text-2xs font-bold border"
                                        :class="susGradeColor"
                                    >
                                        {{ susGrade }}
                                    </span>
                                </div>
                                <div class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                                    {{ susCompletedCount }} dari 10 pertanyaan terjawab
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Keterangan Skala 1 - 5 -->
                    <div class="p-3 rounded-lg bg-emerald-500/5 dark:bg-emerald-500/10 border border-emerald-500/20 text-2xs flex items-center justify-between text-[#475569] dark:text-[#CBD5E1]">
                        <span>Skala Penilaian: <strong>1 = Sangat Tidak Setuju</strong></span>
                        <span><strong>2 = Tidak Setuju</strong></span>
                        <span><strong>3 = Netral</strong></span>
                        <span><strong>4 = Setuju</strong></span>
                        <span><strong>5 = Sangat Setuju</strong></span>
                    </div>
                </div>

                <!-- 10 SUS Instruments -->
                <div class="space-y-4">
                    <div
                        v-for="(sus, idx) in DEFAULT_SUS_QUESTIONS"
                        :key="sus.id"
                        class="bg-white dark:bg-[#111827] border rounded-xl p-4 sm:p-5 shadow-tv-sm transition-all"
                        :class="[
                            form.sus_answers[idx] >= 1 && form.sus_answers[idx] <= 5
                                ? 'border-emerald-500/30 bg-emerald-500/[0.02]'
                                : 'border-[#E0E4DD] dark:border-[#1F2937]'
                        ]"
                    >
                        <div class="flex items-start gap-3 mb-3">
                            <span class="px-2 py-0.5 rounded font-mono font-bold text-xs bg-slate-900 text-white dark:bg-white dark:text-slate-900 shrink-0 mt-0.5">
                                Q{{ 15 + sus.id }}
                            </span>
                            <div class="text-xs sm:text-sm font-semibold text-[#171B17] dark:text-white leading-relaxed">
                                {{ sus.text }}
                            </div>
                        </div>

                        <!-- 5-Point Radio Scale -->
                        <div class="grid grid-cols-5 gap-1.5 sm:gap-2 pt-1">
                            <label
                                v-for="val in [1, 2, 3, 4, 5]"
                                :key="val"
                                class="flex flex-col items-center justify-center p-2 sm:p-3 rounded-lg border text-center transition-all cursor-pointer select-none"
                                :class="[
                                    form.sus_answers[idx] === val
                                        ? 'border-emerald-500 bg-emerald-500/15 text-emerald-950 dark:text-emerald-100 font-bold ring-1 ring-emerald-500'
                                        : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                ]"
                            >
                                <input
                                    type="radio"
                                    :name="'sus_' + sus.id"
                                    :value="val"
                                    v-model="form.sus_answers[idx]"
                                    class="sr-only"
                                />
                                <span class="text-sm sm:text-base font-bold font-display mb-0.5">{{ val }}</span>
                                <span class="text-2xs text-[#5F675D] dark:text-[#94A3B8] hidden sm:block truncate w-full">
                                    <span v-if="val === 1">Sgt Tdk Setuju</span>
                                    <span v-else-if="val === 2">Tdk Setuju</span>
                                    <span v-else-if="val === 3">Netral</span>
                                    <span v-else-if="val === 4">Setuju</span>
                                    <span v-else-if="val === 5">Sgt Setuju</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 4: Rekomendasi Go-Live & Feedback (Q26 - Q28) -->
            <div v-show="currentStep === 4" class="space-y-6">
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-5 sm:p-7 shadow-tv-sm">
                    <div class="border-b border-[#E0E4DD] dark:border-[#1F2937] pb-4 mb-6">
                        <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                            Langkah 4 dari 5 • Instrumen Q26 s/d Q28
                        </div>
                        <h2 class="text-lg font-bold font-display text-[#171B17] dark:text-white">
                            Rekomendasi Go-Live & Masukan Pengembangan
                        </h2>
                        <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                            Tetapkan kesimpulan kelayakan rilis operasional TernakVerse serta berikan saran perbaikan strategis.
                        </p>
                    </div>

                    <div class="space-y-6">
                        <!-- Q26: Rekomendasi Go-Live -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5">
                                26. Rekomendasi Kelaikan Peluncuran Sistem (Go-Live Decision) <span class="text-rose-500">*</span>
                            </label>
                            <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mb-3">
                                Pilih rekomendasi akhir Anda berdasarkan seluruh hasil verifikasi fungsional dan kenyamanan antarmuka.
                            </p>
                            <div class="space-y-3">
                                <label
                                    v-for="rec in GO_LIVE_OPTIONS"
                                    :key="rec.value"
                                    class="flex items-start gap-3.5 p-4 rounded-xl border transition-all cursor-pointer select-none"
                                    :class="[
                                        form.go_live_recommendation === rec.value
                                            ? rec.colorClass + ' ring-1 ring-current'
                                            : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                    ]"
                                >
                                    <input
                                        type="radio"
                                        name="go_live_recommendation"
                                        :value="rec.value"
                                        v-model="form.go_live_recommendation"
                                        class="mt-1 text-emerald-600 focus:ring-emerald-500 shrink-0"
                                    />
                                    <div class="flex-1 min-w-0">
                                        <div class="flex items-center gap-2 mb-1">
                                            <span class="text-xs sm:text-sm font-bold text-[#171B17] dark:text-white">{{ rec.title }}</span>
                                            <span class="px-2 py-0.5 rounded text-2xs font-semibold bg-white/60 dark:bg-black/30 border border-current/20">
                                                {{ rec.badge }}
                                            </span>
                                        </div>
                                        <p class="text-2xs sm:text-xs text-[#5F675D] dark:text-[#CBD5E1] leading-relaxed">
                                            {{ rec.desc }}
                                        </p>
                                    </div>
                                </label>
                            </div>
                            <p v-if="stepErrors.go_live_recommendation" class="mt-1 text-2xs text-rose-500">{{ stepErrors.go_live_recommendation }}</p>
                        </div>

                        <!-- Q27: Temuan Masalah Teknis / Bug -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5" for="technical_findings">
                                27. Catatan Temuan Teknis / Bug / Inkonsistensi UI (Opsional)
                            </label>
                            <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mb-2">
                                Tuliskan jika Anda menemukan pesan kesalahan (error), tata letak patah di peramban tertentu, atau responsivitas lambat.
                            </p>
                            <textarea
                                id="technical_findings"
                                v-model="form.technical_findings"
                                rows="3"
                                placeholder="Contoh: Saat memperbesar peta di kecamatan Baturraden pada peramban Firefox mobile, popup desa sempat tertutup batas layar..."
                                class="w-full p-3 text-xs sm:text-sm rounded-lg border border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] text-[#171B17] dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500 transition-all placeholder:text-[#94A3B8]"
                            ></textarea>
                        </div>

                        <!-- Q28: Masukan Pengembangan Masa Depan -->
                        <div>
                            <label class="block text-xs font-bold text-[#171B17] dark:text-white mb-1.5" for="development_feedback">
                                28. Saran Pengembangan Fitur & Masukan Strategis (Opsional)
                            </label>
                            <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mb-2">
                                Berikan saran fitur tambahan yang bermanfaat bagi operasional puskeswan, integrasi sensor IoT kandang, atau asisten AI Veta.
                            </p>
                            <textarea
                                id="development_feedback"
                                v-model="form.development_feedback"
                                rows="3"
                                placeholder="Contoh: Saran untuk menambahkan notifikasi WhatsApp otomatis bagi peternak rakyat saat zona risiko EWS penyakit terdeteksi aktif..."
                                class="w-full p-3 text-xs sm:text-sm rounded-lg border border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] text-[#171B17] dark:text-white focus:outline-none focus:ring-2 focus:ring-emerald-500 transition-all placeholder:text-[#94A3B8]"
                            ></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- STEP 5: Ringkasan & Konfirmasi Pengiriman (Review Summary) -->
            <div v-show="currentStep === 5" class="space-y-6">
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-5 sm:p-7 shadow-tv-sm">
                    <div class="border-b border-[#E0E4DD] dark:border-[#1F2937] pb-4 mb-6">
                        <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                            Langkah 5 dari 5 • Finalisasi Pengujian
                        </div>
                        <h2 class="text-lg font-bold font-display text-[#171B17] dark:text-white">
                            Ringkasan & Konfirmasi Pengiriman Hasil UAT
                        </h2>
                        <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                            Tinjau kembali ringkasan lembar evaluasi Anda sebelum disimpan permanen ke dalam basis data resmi.
                        </p>
                    </div>

                    <!-- Summary Grid -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-6">
                        <!-- Profil Box -->
                        <div class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] space-y-2.5 text-xs">
                            <div class="font-bold text-sm text-[#171B17] dark:text-white flex items-center justify-between border-b border-[#E0E4DD] dark:border-[#1E293B] pb-2">
                                <span class="flex items-center gap-1.5">
                                    <User class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                    <span>Profil Penguji</span>
                                </span>
                                <button type="button" @click="goToStep(1)" class="text-2xs text-emerald-600 dark:text-emerald-400 hover:underline">
                                    Ubah
                                </button>
                            </div>
                            <div class="grid grid-cols-3 gap-1">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Nama:</span>
                                <span class="col-span-2 font-semibold text-[#171B17] dark:text-white">{{ form.respondent_name || '-' }}</span>
                            </div>
                            <div class="grid grid-cols-3 gap-1">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Instansi:</span>
                                <span class="col-span-2 font-semibold text-[#171B17] dark:text-white">{{ form.organization || '-' }}</span>
                            </div>
                            <div class="grid grid-cols-3 gap-1">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Peran:</span>
                                <span class="col-span-2 font-semibold text-[#171B17] dark:text-white">{{ getRoleLabel(form.tester_role) || '-' }}</span>
                            </div>
                            <div class="grid grid-cols-3 gap-1">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Perangkat:</span>
                                <div class="col-span-2 flex flex-wrap gap-1">
                                    <span v-for="d in getDeviceLabels(form.devices)" :key="d" class="px-1.5 py-0.5 rounded text-2xs bg-white dark:bg-[#1E293B] border border-[#CBD5E1] dark:border-[#334155]">
                                        {{ d }}
                                    </span>
                                </div>
                            </div>
                            <div class="grid grid-cols-3 gap-1">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Peramban:</span>
                                <span class="col-span-2 font-semibold text-[#171B17] dark:text-white">{{ getBrowserLabel(form.browser) || '-' }}</span>
                            </div>
                        </div>

                        <!-- Metrik Hasil Box -->
                        <div class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] space-y-2.5 text-xs">
                            <div class="font-bold text-sm text-[#171B17] dark:text-white flex items-center justify-between border-b border-[#E0E4DD] dark:border-[#1E293B] pb-2">
                                <span class="flex items-center gap-1.5">
                                    <Award class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                    <span>Hasil Uji & Skor SUS</span>
                                </span>
                                <button type="button" @click="goToStep(3)" class="text-2xs text-emerald-600 dark:text-emerald-400 hover:underline">
                                    Ubah
                                </button>
                            </div>
                            <div class="flex items-center justify-between">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Skor SUS:</span>
                                <span class="font-bold text-base text-emerald-600 dark:text-emerald-400">
                                    {{ susScore }} / 100 <span class="text-xs font-normal">({{ susGrade }})</span>
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">
                                    Uji Fungsional ({{ testResultsSummary.total }} aktif):
                                </span>
                                <div class="flex flex-wrap items-center justify-end gap-1 text-2xs">
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 font-bold">
                                        {{ testResultsSummary.passed }} Lulus
                                    </span>
                                    <span v-if="testResultsSummary.passed_with_notes > 0" class="px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-700 dark:text-amber-400 font-bold">
                                        {{ testResultsSummary.passed_with_notes }} Catatan
                                    </span>
                                    <span v-if="testResultsSummary.failed > 0" class="px-1.5 py-0.5 rounded bg-rose-500/15 text-rose-700 dark:text-rose-400 font-bold">
                                        {{ testResultsSummary.failed }} Gagal
                                    </span>
                                    <span v-if="testResultsSummary.blocked > 0" class="px-1.5 py-0.5 rounded bg-slate-500/15 text-slate-700 dark:text-slate-400 font-bold">
                                        {{ testResultsSummary.blocked }} Blokir
                                    </span>
                                    <span v-if="testResultsSummary.outOfScope > 0" class="px-1.5 py-0.5 rounded bg-sky-500/15 text-sky-700 dark:text-sky-300 font-semibold">
                                        {{ testResultsSummary.outOfScope }} Out-of-Scope (N/A)
                                    </span>
                                </div>
                            </div>
                            <div v-if="testResultsSummary.outOfScope > 0" class="text-2xs text-[#5F675D] dark:text-[#94A3B8] flex items-center justify-between">
                                <span>Skenario di luar peran ({{ outOfScopeTestCaseCodes.join(', ') }}) otomatis dicatat N/A.</span>
                                <button type="button" @click="goToStep(2)" class="text-emerald-600 dark:text-emerald-400 hover:underline shrink-0 ml-2">
                                    Tinjau TC
                                </button>
                            </div>
                            <div class="border-t border-[#E0E4DD] dark:border-[#1E293B] pt-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8] block mb-1">Keputusan Go-Live:</span>
                                <span class="inline-block px-2.5 py-1 rounded-lg text-2xs font-bold border" :class="[
                                    form.go_live_recommendation === 'go_live_ready' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' :
                                    form.go_live_recommendation === 'conditional_pass' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30' :
                                    'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30'
                                ]">
                                    {{ getRecommendationTitle(form.go_live_recommendation) || '-' }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <!-- Catatan Feedback Jika Ada -->
                    <div v-if="form.technical_findings || form.development_feedback" class="mb-6 p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] text-xs space-y-2">
                        <div v-if="form.technical_findings">
                            <span class="font-bold text-[#171B17] dark:text-white">Temuan Kendala Teknis: </span>
                            <span class="text-[#475569] dark:text-[#CBD5E1]">{{ form.technical_findings }}</span>
                        </div>
                        <div v-if="form.development_feedback">
                            <span class="font-bold text-[#171B17] dark:text-white">Saran Pengembangan: </span>
                            <span class="text-[#475569] dark:text-[#CBD5E1]">{{ form.development_feedback }}</span>
                        </div>
                    </div>

                    <!-- Pakta Integritas / Konfirmasi Kejujuran -->
                    <div class="mb-6 p-4 rounded-xl border border-emerald-500/30 bg-emerald-500/5 dark:bg-emerald-500/10">
                        <label class="flex items-start gap-3 cursor-pointer select-none">
                            <input
                                type="checkbox"
                                v-model="isConfirmed"
                                class="mt-0.5 text-emerald-600 rounded focus:ring-emerald-500 shrink-0 w-4 h-4"
                            />
                            <div class="text-2xs sm:text-xs text-[#171B17] dark:text-[#E2E8F0] leading-relaxed">
                                <span class="font-bold text-emerald-800 dark:text-emerald-400">Pernyataan Validitas Pengujian:</span>
                                Saya menyatakan dengan sesungguhnya bahwa seluruh penilaian, catatan kasus uji, dan evaluasi kelaikan sistem dalam formulir ini diisi secara objektif berdasarkan hasil interaksi dan pengujian nyata terhadap sistem TernakVerse.
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Navigation Bar (Previous, Next, Submit) -->
            <div class="mt-8 flex items-center justify-between gap-3">
                <button
                    v-if="currentStep > 1"
                    type="button"
                    @click="prevStep"
                    :disabled="isSubmitting"
                    class="h-11 px-4 sm:px-5 rounded-xl border border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#111827] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#1E293B] font-semibold text-xs sm:text-sm flex items-center gap-2 transition-all cursor-pointer disabled:opacity-50"
                >
                    <ArrowLeft class="w-4 h-4" />
                    <span>Sebelumnya</span>
                </button>
                <div v-else></div>

                <div class="flex items-center gap-3">
                    <button
                        v-if="currentStep < 5"
                        type="button"
                        @click="nextStep"
                        class="h-11 px-5 sm:px-6 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs sm:text-sm flex items-center gap-2 shadow-tv-card transition-all cursor-pointer"
                    >
                        <span>Lanjutkan</span>
                        <ArrowRight class="w-4 h-4" />
                    </button>

                    <button
                        v-else
                        type="button"
                        @click="handleSubmit"
                        :disabled="isSubmitting || !isConfirmed"
                        class="h-11 px-6 sm:px-8 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs sm:text-sm flex items-center gap-2 shadow-tv-card transition-all cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <svg
                            v-if="isSubmitting"
                            class="animate-spin -ml-1 mr-2 h-4 w-4 text-white"
                            xmlns="http://www.w3.org/2000/svg"
                            fill="none"
                            viewBox="0 0 24 24"
                        >
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <Send v-else class="w-4 h-4" />
                        <span>{{ isSubmitting ? 'Menyimpan Hasil...' : 'Kirim Hasil Evaluasi UAT' }}</span>
                    </button>
                </div>
            </div>
        </main>
    </div>
</template>
