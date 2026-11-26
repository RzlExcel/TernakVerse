<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue';
import { Head, router, Link } from '@inertiajs/vue3';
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
    FileText,
    Check,
    HelpCircle,
    ShieldCheck,
    Smartphone,
    Laptop,
    Monitor,
    Tablet,
    Globe,
    Award,
    Sparkles,
    User,
    Building2,
    Briefcase,
    Compass,
    SlidersHorizontal,
    ThumbsUp,
    Info,
    Calendar,
    Save
} from 'lucide-vue-next';

interface TestCaseItem {
    code: string;
    title: string;
    steps: string[];
    expected: string;
}

interface TestResultState {
    code: string;
    result: 'passed' | 'passed_with_notes' | 'failed' | 'blocked' | null;
    notes: string;
}

interface Props {
    testCases?: Record<string, string>;
    susQuestions?: Record<string | number, string>;
}

const props = defineProps<Props>();

// 1. Definisikan 10 Skenario Kasus Uji Fungsional Resmi
const DEFAULT_TEST_CASES: TestCaseItem[] = [
    {
        code: 'TC-001',
        title: props.testCases?.['TC-001'] || 'Autentikasi Pengguna & Kontrol Akses Berbasis Peran (RBAC)',
        steps: [
            'Buka portal otorisasi petugas di rute /internal/login',
            'Pilih kartu peran (Petugas Dinas atau Admin Pengelola) dan masukkan kredensial terverifikasi',
            'Verifikasi pengalihan sesi ke dashboard masing-masing peran sesuai batasan otorisasi'
        ],
        expected: 'Pengguna berhasil login dan diarahkan ke dashboard peran terkait dengan hak akses menu yang terisolasi aman.'
    },
    {
        code: 'TC-002',
        title: props.testCases?.['TC-002'] || 'Eksplorasi Peta WebGIS & Filter Layer Tematik Peternakan',
        steps: [
            'Akses portal publik WebGIS di beranda utama /',
            'Aktifkan dan nonaktifkan layer tematik (Batas Wilayah, Heatmap Populasi, Titik Fasilitas)',
            'Klik salah satu poligon kecamatan pada peta interaktif untuk melihat statistik kuantil'
        ],
        expected: 'Poligon kecamatan merespons interaksi klik, tooltip menyajikan metadata akurat, dan layer peta ter-render lancar.'
    },
    {
        code: 'TC-003',
        title: props.testCases?.['TC-003'] || 'Visualisasi Sebaran Penyakit Hewan & Analisis Radius Zonasi',
        steps: [
            'Buka layer tematik persebaran penyakit hewan dan peringatan dini EWS',
            'Terapkan filter kasus berdasarkan komoditas dan jenis penyakit (PMK, LSD, Anthrax)',
            'Periksa kalkulasi visualisasi radius lingkaran zona merah (3 km) dan kuning (10 km)'
        ],
        expected: 'Buffer zona isolasi digambar presisi di atas peta dengan indikator tingkat keparahan risiko wabah yang jelas.'
    },
    {
        code: 'TC-004',
        title: props.testCases?.['TC-004'] || 'Rekapitulasi Statistik Populasi & Produksi Peternakan',
        steps: [
            'Masuk ke panel agregasi data komoditas ternak pada portal WebGIS atau dashboard',
            'Ganti pilihan jenis komoditas ternak (Sapi Potong, Sapi Perah, Kambing, Domba, Ayam)',
            'Periksa keselarasan angka rekapitulasi total populasi dan diagram visualisasi tren'
        ],
        expected: 'Angka agregasi populasi terhitung konsisten dan grafik diagram terbarukan secara reaktif.'
    },
    {
        code: 'TC-005',
        title: props.testCases?.['TC-005'] || 'Interaksi Asisten AI Veteriner Pintar & Handshake RAG Query',
        steps: [
            'Buka drawer asisten virtual AI Veta di sudut kanan bawah antarmuka',
            'Ketikkan pertanyaan teknis spesifik peternakan Banyumas (contoh: Populasi sapi perah Baturraden)',
            'Verifikasi respons streaming cerdas beserta kartu rujukan sumber data geospasial'
        ],
        expected: 'Asisten AI merespons relevan secara streaming real-time dengan kutipan basis pengetahuan yang valid.'
    },
    {
        code: 'TC-006',
        title: props.testCases?.['TC-006'] || 'Pengelolaan Master Data Komoditas & Fasilitas RPH',
        steps: [
            'Buka modul Master Data di portal internal admin pengelola',
            'Lakukan pencarian, penambahan, atau pembaruan entri komoditas dan fasilitas RPH',
            'Simpan entri dan periksa pembaruan data pada tabel master secara langsung'
        ],
        expected: 'Data tersimpan di basis data tanpa kendala validasi dan tersinkronisasi ke daftar master data.'
    },
    {
        code: 'TC-007',
        title: props.testCases?.['TC-007'] || 'Pencatatan Survei Triwulanan & Pembaruan Populasi',
        steps: [
            'Akses formulir pengisian data survei berkala triwulan pada modul dinas/admin',
            'Input data jumlah populasi dan pencatatan kasus penyakit pada kecamatan terpilih',
            'Kirim data survei dan verifikasi penyesuaian kelas interval kuantil WebGIS'
        ],
        expected: 'Data survei tersimpan (mendukung input nilai 0) dan memicu pembaruan kuantil secara instan.'
    },
    {
        code: 'TC-008',
        title: props.testCases?.['TC-008'] || 'Ekspor Laporan Resmi Eksekutif Lintas Modul (PDF & Excel)',
        steps: [
            'Navigasi ke panel ekspor laporan resmi pada portal admin / dinas',
            'Pilih format unduhan Berkas Laporan Eksekutif PDF atau Rekapitulasi Excel Multi-Sheet',
            'Buka dokumen unduhan dan periksa kelengkapan kop surat dinas, tabel, dan tanda tangan'
        ],
        expected: 'Dokumen PDF dan Excel terunduh lengkap dengan format rapi dan data angka yang selaras.'
    },
    {
        code: 'TC-009',
        title: props.testCases?.['TC-009'] || 'Tata Kelola Kebijakan Sistem, Firewall IP & Audit Trail',
        steps: [
            'Masuk ke konsol tata kelola sistem (Governance) menggunakan akun Super Admin',
            'Tinjau status mode pemeliharaan, emergency broadcast banner, atau audit log aktivitas',
            'Lakukan pengujian perubahan parameter interval tematik dan bersihkan cache granular'
        ],
        expected: 'Konfigurasi tersimpan terenkripsi, log tercatat detail, dan pembatasan peran bekerja tanpa kebocoran.'
    },
    {
        code: 'TC-010',
        title: props.testCases?.['TC-010'] || 'Responsivitas Mobile, Tata Letak UI & Kinerja Lintas Peramban',
        steps: [
            'Akses antarmuka TernakVerse menggunakan peramban mobile (smartphone / tablet)',
            'Uji navigasi menu, interaksi geser peta sentuh (touch pan/zoom), dan drawer analitik',
            'Beralih antara mode gelap (dark obsidian) dan terang (light porcelain)'
        ],
        expected: 'Tata letak adaptif tanpa overflow horizontal, target sentuh ergonomis (>= 44px), dan kontras teks terbaca tajam.'
    }
];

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
    { id: 10, text: props.susQuestions?.[10] || 'Saya perlu mempelajari banyak hal terlebih dahulu sebelum dapat menggunakan sistem ini.' },
];

// Pilihan Peran Penguji
const ROLE_OPTIONS = [
    {
        value: 'admin_dinas',
        label: 'Perwakilan Pimpinan / Staf Teknis Dinas Pertanian',
        desc: 'Pejabat struktural, perencana, atau staf teknis Dinas Pertanian Kabupaten Banyumas'
    },
    {
        value: 'petugas_lapangan',
        label: 'Petugas Medik Veteriner / Mantri Puskeswan Lapangan',
        desc: 'Dokter hewan, paramedik veteriner, dan petugas surveilans puskeswan'
    },
    {
        value: 'peternak',
        label: 'Perwakilan Peternak Rakyat / Mitra Komunitas',
        desc: 'Pelaku usaha ternak, kelompok tani/ternak, atau asosiasi peternak'
    },
    {
        value: 'admin',
        label: 'Tim QA Internal / Pengembang Sistem',
        desc: 'Quality assurance, perekayasa perangkat lunak, dan administrator sistem'
    }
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
    test_results: DEFAULT_TEST_CASES.map((tc) => ({
        code: tc.code,
        result: null,
        notes: ''
    })),
    sus_answers: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
    go_live_recommendation: '',
    technical_findings: '',
    development_feedback: ''
});

// Validation Errors per Step
const stepErrors = ref<Record<string, string>>({});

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

// Rekap Status Pengujian Fungsional
const testResultsSummary = computed(() => {
    const counts = { passed: 0, passed_with_notes: 0, failed: 0, blocked: 0, pending: 0 };
    form.value.test_results.forEach((item) => {
        if (!item.result) counts.pending++;
        else if (item.result === 'passed') counts.passed++;
        else if (item.result === 'passed_with_notes') counts.passed_with_notes++;
        else if (item.result === 'failed') counts.failed++;
        else if (item.result === 'blocked') counts.blocked++;
    });
    return counts;
});

// Helper Label Peran
function getRoleLabel(roleValue: string): string {
    const found = ROLE_OPTIONS.find((r) => r.value === roleValue);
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
        if (parsed && parsed.form) {
            form.value = {
                ...form.value,
                ...parsed.form
            };
            if (parsed.currentStep && parsed.currentStep >= 1 && parsed.currentStep <= 5) {
                currentStep.value = parsed.currentStep;
            }
            lastSavedTime.value = parsed.savedAt || null;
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
        test_results: DEFAULT_TEST_CASES.map((tc) => ({
            code: tc.code,
            result: null,
            notes: ''
        })),
        sus_answers: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0],
        go_live_recommendation: '',
        technical_findings: '',
        development_feedback: ''
    };
    currentStep.value = 1;
    stepErrors.value = {};
    draftRestoredNotice.value = false;
    lastSavedTime.value = null;
}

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
        if (!form.value.tester_role) {
            stepErrors.value.tester_role = 'Silakan pilih peran penguji Anda.';
        }
        if (!form.value.devices || form.value.devices.length === 0) {
            stepErrors.value.devices = 'Pilih minimal 1 perangkat yang digunakan untuk pengujian.';
        }
        if (!form.value.browser) {
            stepErrors.value.browser = 'Silakan pilih peramban web utama yang digunakan.';
        }
    } else if (step === 2) {
        const unverified = form.value.test_results.filter((tr) => !tr.result);
        if (unverified.length > 0) {
            stepErrors.value.test_cases = `Terdapat ${unverified.length} skenario kasus uji yang belum diberi status hasil (${unverified.map((u) => u.code).join(', ')}). Seluruh 10 kasus uji wajib diverifikasi.`;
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

// Submit UAT ke Backend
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
        test_results: form.value.test_results.map((tr) => ({
            code: tr.code,
            result: tr.result,
            notes: tr.notes ? tr.notes.trim() : null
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
                        <span>Instrumen Verifikasi & Validasi Resmi (28 Item)</span>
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
                                <span v-else-if="stepNum === 2">TC-001 – TC-010</span>
                                <span v-else-if="stepNum === 3">Q16 – Q25</span>
                                <span v-else-if="stepNum === 4">Q26 – Q28</span>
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
                                3. Peran & Kapasitas Penguji dalam Ekosistem Peternakan <span class="text-rose-500">*</span>
                            </label>
                            <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mb-3">
                                Pilih kategori peran yang paling merepresentasikan fungsi Anda dalam penggunaan TernakVerse.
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
                                    <div class="min-w-0">
                                        <div class="text-xs font-bold">{{ role.label }}</div>
                                        <div class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5 leading-relaxed">{{ role.desc }}</div>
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

            <!-- STEP 2: Verifikasi 10 Kasus Uji Fungsional (TC-001 s/d TC-010) -->
            <div v-show="currentStep === 2" class="space-y-6">
                <!-- Header Card & Completion Summary -->
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl p-5 sm:p-7 shadow-tv-sm">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-[#E0E4DD] dark:border-[#1F2937] pb-4 mb-5">
                        <div>
                            <div class="text-xs font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400 mb-1">
                                Langkah 2 dari 5 • Instrumen TC-001 s/d TC-010
                            </div>
                            <h2 class="text-lg font-bold font-display text-[#171B17] dark:text-white">
                                Verifikasi 10 Kasus Uji Fungsional Inti
                            </h2>
                            <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                                Uji setiap skenario fungsional pada sistem TernakVerse dan tetapkan hasil pengujian sesuai kondisi aktual.
                            </p>
                        </div>

                        <!-- Counter Status -->
                        <div class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-300 text-xs font-semibold self-start sm:self-auto">
                            <CheckCircle2 class="w-4 h-4" />
                            <span>{{ 10 - testResultsSummary.pending }} / 10 Kasus Uji Terverifikasi</span>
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

                <!-- 10 Test Cases Accordion / List -->
                <div class="space-y-4">
                    <div
                        v-for="(tc, idx) in DEFAULT_TEST_CASES"
                        :key="tc.code"
                        class="bg-white dark:bg-[#111827] border rounded-xl p-5 shadow-tv-sm transition-all"
                        :class="[
                            form.test_results[idx].result === 'passed'
                                ? 'border-emerald-500/40 bg-emerald-500/[0.02]'
                                : form.test_results[idx].result === 'passed_with_notes'
                                  ? 'border-amber-500/40 bg-amber-500/[0.02]'
                                  : form.test_results[idx].result === 'failed'
                                    ? 'border-rose-500/40 bg-rose-500/[0.02]'
                                    : form.test_results[idx].result === 'blocked'
                                      ? 'border-slate-500/40 bg-slate-500/[0.02]'
                                      : 'border-[#E0E4DD] dark:border-[#1F2937]'
                        ]"
                    >
                        <!-- Header Test Case -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                            <div class="flex items-center gap-2">
                                <span class="px-2 py-0.5 rounded font-mono font-bold text-xs bg-slate-900 text-white dark:bg-white dark:text-slate-900">
                                    {{ tc.code }}
                                </span>
                                <h3 class="text-sm font-bold text-[#171B17] dark:text-white">
                                    {{ tc.title }}
                                </h3>
                            </div>

                            <!-- Selected Status Pill -->
                            <div v-if="form.test_results[idx].result" class="self-start sm:self-auto">
                                <span
                                    v-if="form.test_results[idx].result === 'passed'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30"
                                >
                                    <CheckCircle2 class="w-3 h-3" /> Lulus (Passed)
                                </span>
                                <span
                                    v-else-if="form.test_results[idx].result === 'passed_with_notes'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-amber-500/15 text-amber-700 dark:text-amber-400 border border-amber-500/30"
                                >
                                    <AlertTriangle class="w-3 h-3" /> Lulus Catatan
                                </span>
                                <span
                                    v-else-if="form.test_results[idx].result === 'failed'"
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-2xs font-bold bg-rose-500/15 text-rose-700 dark:text-rose-400 border border-rose-500/30"
                                >
                                    <XCircle class="w-3 h-3" /> Gagal (Failed)
                                </span>
                                <span
                                    v-else-if="form.test_results[idx].result === 'blocked'"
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
                                <li v-for="(step, sIdx) in tc.steps" :key="sIdx">
                                    {{ step }}
                                </li>
                            </ol>
                        </div>

                        <!-- Hasil yang Diharapkan (Expected Result) -->
                        <div class="mb-4 p-3 rounded-lg bg-emerald-500/5 dark:bg-emerald-500/10 border border-emerald-500/20 text-2xs sm:text-xs">
                            <span class="font-bold text-emerald-800 dark:text-emerald-300">Hasil yang Diharapkan: </span>
                            <span class="text-emerald-950 dark:text-emerald-100">{{ tc.expected }}</span>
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
                                        form.test_results[idx].result === st.value
                                            ? st.colorClass + ' ring-1 ring-current font-bold'
                                            : 'border-[#E0E4DD] dark:border-[#2D3748] bg-white dark:bg-[#0D1117] hover:border-[#CBD5E1] dark:hover:border-[#4B5563]'
                                    ]"
                                >
                                    <input
                                        type="radio"
                                        :name="'result_' + tc.code"
                                        :value="st.value"
                                        v-model="form.test_results[idx].result"
                                        class="text-emerald-600 focus:ring-emerald-500 shrink-0"
                                    />
                                    <span class="truncate">{{ st.label }}</span>
                                </label>
                            </div>
                        </div>

                        <!-- Textarea Catatan Tambahan -->
                        <div>
                            <input
                                v-model="form.test_results[idx].notes"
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
                                placeholder="Contoh: Saran untuk menambahkan notifikasi WhatsApp otomatis bagi peternak rakyat saat radius EWS penyakit terdeteksi aktif..."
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
                            <div class="flex items-center justify-between">
                                <span class="text-[#5F675D] dark:text-[#94A3B8]">Uji Fungsional:</span>
                                <div class="flex items-center gap-1 text-2xs">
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
                                </div>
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
