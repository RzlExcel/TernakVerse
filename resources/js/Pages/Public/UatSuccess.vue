<script setup lang="ts">
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import ThemeToggle from '@/components/ternakverse/ThemeToggle.vue';
import VetaLogo from '@/components/ternakverse/VetaLogo.vue';
import {
    CheckCircle2,
    AlertTriangle,
    XCircle,
    HelpCircle,
    Award,
    Download,
    Printer,
    Compass,
    RotateCcw,
    ShieldCheck,
    User,
    Building2,
    Briefcase,
    Calendar,
    Globe,
    Monitor,
    Smartphone,
    FileText,
    ArrowRight
} from 'lucide-vue-next';

interface SubmissionDevice {
    id: number;
    device_type: string;
}

interface SubmissionTestResult {
    id: number;
    test_case_code: string;
    result: string;
    notes: string | null;
}

interface SubmissionSusResponse {
    id: number;
    question_number: number;
    answer: number;
    contribution_score: number;
}

interface Submission {
    id: number;
    respondent_name: string;
    organization: string;
    tester_role: string;
    browser: string;
    go_live_recommendation: string;
    technical_findings: string | null;
    development_feedback: string | null;
    sus_score: number;
    sus_grade: string;
    passed_count: number;
    passed_with_notes_count: number;
    failed_count: number;
    blocked_count: number;
    status: string;
    submitted_at: string;
    devices?: SubmissionDevice[];
    testResults?: SubmissionTestResult[];
    test_results?: SubmissionTestResult[];
    susResponses?: SubmissionSusResponse[];
    sus_responses?: SubmissionSusResponse[];
}

interface Props {
    submission?: Submission | null;
    pdf_download_url?: string | null;
    pdfDownloadUrl?: string | null;
    testCases?: Record<string, string>;
    roleLabel?: string | null;
}

const props = defineProps<Props>();

const resolvedPdfDownloadUrl = computed<string | null>(() => {
    return props.pdf_download_url ?? props.pdfDownloadUrl ?? null;
});

const ROLE_LABELS: Record<string, string> = {
    publik: 'Publik / Peternak / Masyarakat Umum',
    staff: 'Staff Dinas (Baca-Saja & Ekspor)',
    admin: 'Admin Dinas (Operasional Panel Dinas)',
    superadmin: 'Super Admin (Tata Kelola & RBAC Lengkap)',
    admin_dinas: 'Admin / Staf Dinas',
    dinas: 'Perwakilan Dinas Peternakan',
    petugas_lapangan: 'Petugas Lapangan / Medik Veteriner',
    dokter_hewan: 'Dokter Hewan / Medik Veteriner',
    poskeswan: 'Petugas Puskeswan',
    puskeswan: 'Petugas Puskeswan',
    peternak: 'Peternak / Kelompok Ternak',
    stakeholder: 'Stakeholder / Mitra Dinas',
    umum: 'Masyarakat Umum',
    qa_pengembang: 'Tim QA / Pengembang',
    qa: 'Tim QA / Pengembang',
    developer: 'Tim QA / Pengembang',
};

const FALLBACK_TEST_CASES: Record<string, string> = {
    'TC-001': 'Autentikasi Portal Internal, Stealth Login & Kontrol Akses (RBAC)',
    'TC-002': 'Eksplorasi Peta WebGIS, Basemap & Filter Layer Tematik Peternakan',
    'TC-003': 'Visualisasi Sebaran Penyakit Hewan (PMK/LSD) & Peringatan Dini (EWS)',
    'TC-004': 'Rekapitulasi Statistik Populasi, Produksi & Analitik Dinas',
    'TC-005': 'Interaksi Asisten AI Veteriner (VETA) & Kontak CS Puskeswan',
    'TC-006': 'Pengelolaan Master Data Komoditas, Fasilitas & Manajemen CS Puskeswan',
    'TC-007': 'Pencatatan Survei Triwulanan & Pembaruan Data Populasi/Penyakit',
    'TC-008': 'Ekspor Laporan Resmi & Data Peternakan Sesuai Kewenangan Peran',
    'TC-009': 'Keamanan Akses, Batasan RBAC, Tata Kelola Sistem & Audit Trail',
    'TC-010': 'Responsivitas Mobile, Mode Terang/Gelap & Kinerja Lintas Peramban',
};

// Mapping Nama Peran Penguji
function formatRole(role?: string): string {
    const trimmedRole = role?.trim();
    const submissionRole = props.submission?.tester_role?.trim();
    const backendLabel = props.roleLabel?.trim();

    if (
        backendLabel &&
        backendLabel !== '-' &&
        (!trimmedRole || !submissionRole || trimmedRole.toLowerCase() === submissionRole.toLowerCase())
    ) {
        return backendLabel;
    }

    if (!trimmedRole) return '-';

    const normalized = trimmedRole.toLowerCase();
    if (ROLE_LABELS[normalized]) {
        return ROLE_LABELS[normalized];
    }

    return normalized
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (char) => char.toUpperCase());
}

function getTestCaseTitle(code: string): string {
    return props.testCases?.[code] || FALLBACK_TEST_CASES[code] || code;
}

// Mapping Rekomendasi Go-Live
const recommendationConfig = computed(() => {
    const rec = props.submission?.go_live_recommendation;
    switch (rec) {
        case 'go_live_ready':
            return {
                title: 'LULUS PENUH (GO-LIVE READY)',
                desc: 'Sistem dinilai stabil, seluruh fitur fungsional berjalan prima, dan layak rilis produksi secara penuh.',
                pillClass: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30'
            };
        case 'conditional_pass':
            return {
                title: 'LULUS BERSYARAT (CONDITIONAL PASS)',
                desc: 'Sistem layak dirilis terbatas untuk uji operasional dengan catatan perbaikan minor yang sedang ditindaklanjuti.',
                pillClass: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30'
            };
        case 'hold':
            return {
                title: 'BELUM LULUS (HOLD / REMEDIASI)',
                desc: 'Sistem memerlukan perbaikan lanjutan pada modul fungsional sebelum siap diluncurkan ke pengguna akhir.',
                pillClass: 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30'
            };
        default:
            return {
                title: 'TERCATAT DALAM SISTEM',
                desc: 'Hasil pengujian telah tercatat secara resmi dalam basis data audit UAT TernakVerse.',
                pillClass: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30'
            };
    }
});

// Format Tanggal
function formatDate(iso?: string): string {
    if (!iso) return '-';
    try {
        const d = new Date(iso);
        return d.toLocaleDateString('id-ID', {
            day: 'numeric',
            month: 'long',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit'
        }) + ' WIB';
    } catch {
        return iso;
    }
}

// Format Perangkat
const deviceDisplayList = computed<string[]>(() => {
    if (!props.submission?.devices || props.submission.devices.length === 0) return ['-'];
    return props.submission.devices.map((d) => {
        const type = d.device_type.toLowerCase();
        if (type === 'desktop') return 'Laptop / PC Desktop (Windows)';
        if (type === 'laptop') return 'Laptop / PC Desktop (macOS/Linux)';
        if (type === 'smartphone') return 'Smartphone (Android)';
        if (type === 'mobile') return 'Smartphone (iOS/iPhone)';
        if (type === 'tablet') return 'Tablet / iPad';
        return d.device_type;
    });
});

// Hasil Test Cases
const testCaseList = computed(() => {
    return props.submission?.testResults || props.submission?.test_results || [];
});

// Ringkasan Uji Fungsional (memisahkan TC dieksekusi vs Out-of-Scope / N/A)
const functionalSummary = computed(() => {
    const passed = Number(props.submission?.passed_count ?? 0);
    const passedWithNotes = Number(props.submission?.passed_with_notes_count ?? 0);
    const failed = Number(props.submission?.failed_count ?? 0);
    const outOfScope = Number(props.submission?.blocked_count ?? 0);
    const executed = passed + passedWithNotes + failed;
    const totalPassed = passed + passedWithNotes;
    const passRate = executed > 0 ? Math.round((totalPassed / executed) * 100) : 0;

    return {
        passed,
        passedWithNotes,
        failed,
        outOfScope,
        executed,
        totalPassed,
        passRate,
    };
});

// Print Receipt
function printReceipt(): void {
    if (typeof window !== 'undefined') {
        window.print();
    }
}
</script>

<template>
    <Head title="Tanda Terima Pengujian UAT - TernakVerse Banyumas" />

    <div class="min-h-screen bg-[#F8FAFC] dark:bg-[#090D16] text-[#171B17] dark:text-[#F5F5F5] font-ui transition-colors duration-200">
        <!-- Floating ThemeToggle Top Right (Hidden on Print) -->
        <div class="fixed top-4 right-4 z-50 print:hidden">
            <ThemeToggle size="sm" compact />
        </div>

        <!-- Top Header Navigation (Hidden on Print) -->
        <header class="border-b border-[#E0E4DD] dark:border-[#1E293B] bg-white/80 dark:bg-[#0D1117]/80 backdrop-blur-md sticky top-0 z-40 print:hidden">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
                <Link href="/" class="flex items-center gap-2.5 group">
                    <div class="w-9 h-9 rounded-lg bg-emerald-500/10 border border-emerald-500/20 flex items-center justify-center text-emerald-600 dark:text-[#00D084] group-hover:bg-emerald-500/20 transition-colors">
                        <VetaLogo size="sm" />
                    </div>
                    <div>
                        <div class="text-sm font-bold tracking-tight text-[#171B17] dark:text-white flex items-center gap-1.5">
                            TERNAKVERSE <span class="text-2xs font-semibold px-1.5 py-0.5 rounded bg-emerald-500/15 text-emerald-700 dark:text-[#00D084]">UAT</span>
                        </div>
                        <p class="text-2xs text-[#5F675D] dark:text-[#94A3B8]">Tanda Terima Hasil Evaluasi Resmi</p>
                    </div>
                </Link>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        @click="printReceipt"
                        class="h-8 px-3 text-2xs font-semibold rounded-md bg-white dark:bg-[#1E293B] border border-[#E0E4DD] dark:border-[#334155] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#283548] transition-colors flex items-center gap-1.5 cursor-pointer"
                    >
                        <Printer class="w-3.5 h-3.5" />
                        <span>Cetak Bukti</span>
                    </button>

                    <Link
                        href="/"
                        class="h-8 px-3 text-2xs font-semibold rounded-md bg-emerald-600 hover:bg-emerald-500 text-white transition-colors flex items-center gap-1.5 shadow-tv-sm"
                    >
                        <Compass class="w-3.5 h-3.5" />
                        <span>Portal WebGIS</span>
                    </Link>
                </div>
            </div>
        </header>

        <!-- Main Content -->
        <main class="max-w-4xl mx-auto px-4 sm:px-6 py-8 sm:py-12 pb-24">
            <!-- If Submission Not Found -->
            <div v-if="!submission" class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-2xl p-8 text-center shadow-tv-card">
                <div class="w-16 h-16 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 dark:text-amber-400 mx-auto mb-4">
                    <AlertTriangle class="w-8 h-8" />
                </div>
                <h1 class="text-xl font-bold font-display text-[#171B17] dark:text-white mb-2">
                    Tanda Terima Pengujian Tidak Ditemukan
                </h1>
                <p class="text-xs sm:text-sm text-[#5F675D] dark:text-[#94A3B8] max-w-md mx-auto mb-6">
                    Rekaman pengujian UAT spesifik tidak ditemukan atau nomor referensi belum disertakan. Anda dapat kembali ke portal WebGIS atau mengisi pengujian baru.
                </p>
                <div class="flex flex-wrap items-center justify-center gap-3">
                    <Link
                        href="/"
                        class="h-10 px-5 text-xs font-bold rounded-xl bg-white dark:bg-[#1E293B] border border-[#E0E4DD] dark:border-[#334155] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#283548] transition-colors inline-flex items-center gap-2"
                    >
                        <Compass class="w-4 h-4" />
                        <span>Kembali ke Beranda</span>
                    </Link>
                    <Link
                        href="/uat"
                        class="h-10 px-6 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white transition-colors inline-flex items-center gap-2 shadow-tv-sm"
                    >
                        <RotateCcw class="w-4 h-4" />
                        <span>Isi Formulir UAT Baru</span>
                    </Link>
                </div>
            </div>

            <!-- Receipt Card Container -->
            <div v-else class="space-y-6">
                <!-- Success Notification Hero -->
                <div class="bg-white dark:bg-[#111827] border border-[#E0E4DD] dark:border-[#1F2937] rounded-2xl p-6 sm:p-8 shadow-tv-card relative overflow-hidden">
                    <!-- Background Watermark / Accent -->
                    <div class="absolute -right-8 -bottom-8 w-48 h-48 rounded-full bg-emerald-500/5 dark:bg-emerald-500/10 pointer-events-none blur-2xl"></div>

                    <!-- Header Content -->
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-[#E0E4DD] dark:border-[#1F2937] pb-6 mb-6">
                        <div class="flex items-start gap-4">
                            <div class="w-12 h-12 rounded-xl bg-emerald-500/15 border border-emerald-500/30 flex items-center justify-center text-emerald-600 dark:text-[#00D084] shrink-0 shadow-tv-sm">
                                <CheckCircle2 class="w-7 h-7 stroke-[2.5]" />
                            </div>
                            <div>
                                <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-emerald-400 text-2xs font-bold mb-1.5">
                                    <ShieldCheck class="w-3.5 h-3.5" />
                                    <span>Bukti Pengujian UAT Terverifikasi</span>
                                </div>
                                <h1 class="text-xl sm:text-2xl font-bold font-display text-[#171B17] dark:text-white tracking-tight">
                                    Hasil Pengujian Berhasil Disimpan
                                </h1>
                                <p class="text-xs text-[#5F675D] dark:text-[#94A3B8] mt-0.5">
                                    Terima kasih atas kontribusi aktif Anda dalam memvalidasi kelaikan sistem informasi TernakVerse.
                                </p>
                            </div>
                        </div>

                        <!-- Reference Code Badge -->
                        <div class="self-start sm:self-auto p-3 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] text-right">
                            <div class="text-2xs uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8] font-bold">Kode Referensi</div>
                            <div class="font-mono text-sm sm:text-base font-extrabold text-emerald-600 dark:text-emerald-400">
                                UAT-#{{ String(submission.id).padStart(5, '0') }}
                            </div>
                            <div class="text-2xs text-[#94A3B8] mt-0.5">{{ formatDate(submission.submitted_at) }}</div>
                        </div>
                    </div>

                    <!-- Summary KPI Banner (SUS + Go-Live + Functional) -->
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5 mb-6">
                        <!-- Card Skor SUS -->
                        <div class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] shadow-tv-sm">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-2xs font-bold uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8]">Skor SUS (Brooke)</span>
                                <Award class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <div class="flex items-baseline gap-2">
                                <span class="text-2xl font-extrabold font-display text-[#171B17] dark:text-white">
                                    {{ submission.sus_score }}
                                </span>
                                <span class="text-2xs text-[#94A3B8]">/ 100</span>
                                <span class="px-2 py-0.5 rounded text-2xs font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30">
                                    {{ submission.sus_grade }}
                                </span>
                            </div>
                            <div class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mt-1">System Usability Scale</div>
                        </div>

                        <!-- Card Rekomendasi Go-Live -->
                        <div class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] shadow-tv-sm">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-2xs font-bold uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8]">Status Go-Live</span>
                                <ShieldCheck class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <div class="inline-block px-2 py-0.5 rounded text-xs font-bold border" :class="recommendationConfig.pillClass">
                                {{ recommendationConfig.title }}
                            </div>
                            <div class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mt-1 line-clamp-1">
                                Rekomendasi Peluncuran
                            </div>
                        </div>

                        <!-- Card Matriks Kasus Uji -->
                        <div class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] shadow-tv-sm">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="text-2xs font-bold uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8]">Uji Fungsional</span>
                                <FileText class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                            </div>
                            <div class="flex items-baseline gap-2 mb-1">
                                <span class="text-lg font-extrabold font-display text-[#171B17] dark:text-white">
                                    {{ functionalSummary.totalPassed }} / {{ functionalSummary.executed }}
                                </span>
                                <span
                                    v-if="functionalSummary.executed > 0"
                                    class="px-1.5 py-0.5 rounded text-2xs font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30"
                                >
                                    {{ functionalSummary.passRate }}% Lulus
                                </span>
                            </div>
                            <div class="flex flex-wrap items-center gap-x-1.5 gap-y-0.5 text-2xs font-semibold">
                                <span class="text-emerald-600 dark:text-emerald-400">{{ functionalSummary.passed }} Lulus</span>
                                <span v-if="functionalSummary.passedWithNotes > 0" class="text-amber-600 dark:text-amber-400">• {{ functionalSummary.passedWithNotes }} Catatan</span>
                                <span v-if="functionalSummary.failed > 0" class="text-rose-600 dark:text-rose-400">• {{ functionalSummary.failed }} Gagal</span>
                                <span v-if="functionalSummary.outOfScope > 0" class="text-slate-600 dark:text-slate-400">• {{ functionalSummary.outOfScope }} Out-of-Scope / N/A</span>
                            </div>
                            <div class="text-2xs text-[#5F675D] dark:text-[#94A3B8] mt-1">
                                <template v-if="functionalSummary.outOfScope > 0">
                                    {{ functionalSummary.executed }} skenario dieksekusi • {{ functionalSummary.outOfScope }} Out-of-Scope / N/A
                                </template>
                                <template v-else>
                                    {{ functionalSummary.executed }} skenario dieksekusi
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Profil Responden Table -->
                    <div class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] mb-6 text-xs">
                        <div class="font-bold text-xs uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8] mb-3 pb-2 border-b border-[#E0E4DD] dark:border-[#1E293B] flex items-center gap-1.5">
                            <User class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                            <span>Informasi Profil Responden</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-y-3 gap-x-6">
                            <div class="flex items-start gap-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8] w-28 shrink-0">Nama Penguji:</span>
                                <span class="font-semibold text-[#171B17] dark:text-white">{{ submission.respondent_name }}</span>
                            </div>
                            <div class="flex items-start gap-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8] w-28 shrink-0">Instansi / Unit:</span>
                                <span class="font-semibold text-[#171B17] dark:text-white">{{ submission.organization }}</span>
                            </div>
                            <div class="flex items-start gap-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8] w-28 shrink-0">Peran Evaluasi:</span>
                                <span class="font-semibold text-[#171B17] dark:text-white">{{ formatRole(submission.tester_role) }}</span>
                            </div>
                            <div class="flex items-start gap-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8] w-28 shrink-0">Peramban Web:</span>
                                <span class="font-semibold text-[#171B17] dark:text-white capitalize">{{ submission.browser }}</span>
                            </div>
                            <div class="sm:col-span-2 flex items-start gap-2">
                                <span class="text-[#5F675D] dark:text-[#94A3B8] w-28 shrink-0">Perangkat Uji:</span>
                                <div class="flex flex-wrap gap-1.5">
                                    <span
                                        v-for="d in deviceDisplayList"
                                        :key="d"
                                        class="px-2 py-0.5 rounded text-2xs font-medium bg-white dark:bg-[#1E293B] border border-[#CBD5E1] dark:border-[#334155] text-[#171B17] dark:text-[#E2E8F0]"
                                    >
                                        {{ d }}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Matriks Skenario Kasus Uji Fungsional -->
                    <div v-if="testCaseList.length > 0" class="mb-6">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <h2 class="text-xs font-bold uppercase tracking-wider text-[#5F675D] dark:text-[#94A3B8] flex items-center gap-1.5">
                                <FileText class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                <span>Rincian Hasil Pengujian Skenario Fungsional</span>
                            </h2>
                            <div class="flex flex-wrap items-center gap-1.5 text-2xs font-semibold">
                                <span class="px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                                    {{ functionalSummary.executed }} Dieksekusi
                                </span>
                                <span
                                    v-if="functionalSummary.outOfScope > 0"
                                    class="px-2 py-0.5 rounded-full bg-slate-500/10 text-slate-600 dark:text-slate-300 border border-slate-500/20"
                                >
                                    {{ functionalSummary.outOfScope }} Out-of-Scope / N/A
                                </span>
                            </div>
                        </div>
                        <div class="border border-[#E0E4DD] dark:border-[#1F2937] rounded-xl overflow-x-auto print:overflow-visible text-xs">
                            <table class="w-full text-left border-collapse">
                                <thead class="bg-[#F8FAFC] dark:bg-[#0D1117] border-b border-[#E0E4DD] dark:border-[#1F2937] text-2xs uppercase text-[#5F675D] dark:text-[#94A3B8]">
                                    <tr>
                                        <th class="py-2.5 px-3 font-bold w-20">Kode</th>
                                        <th class="py-2.5 px-3 font-bold">Skenario Uji</th>
                                        <th class="py-2.5 px-3 font-bold w-40">Status</th>
                                        <th class="py-2.5 px-3 font-bold">Catatan Temuan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#E0E4DD] dark:divide-[#1F2937]">
                                    <tr
                                        v-for="item in testCaseList"
                                        :key="item.id || item.test_case_code"
                                        :class="item.result === 'blocked'
                                            ? 'bg-slate-50/70 dark:bg-slate-900/30 text-[#64748B] dark:text-[#94A3B8]'
                                            : 'hover:bg-[#F8FAFC] dark:hover:bg-[#0D1117]/50'"
                                    >
                                        <td class="py-2 px-3 font-mono font-bold whitespace-nowrap align-top">{{ item.test_case_code }}</td>
                                        <td class="py-2 px-3 align-top">
                                            <span :class="item.result === 'blocked' ? 'text-[#64748B] dark:text-[#94A3B8]' : 'font-medium text-[#171B17] dark:text-[#F1F5F9]'">
                                                {{ getTestCaseTitle(item.test_case_code) }}
                                            </span>
                                        </td>
                                        <td class="py-2 px-3 whitespace-nowrap align-top">
                                            <span
                                                v-if="item.result === 'passed'"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400"
                                            >
                                                <CheckCircle2 class="w-3 h-3" /> Lulus
                                            </span>
                                            <span
                                                v-else-if="item.result === 'passed_with_notes'"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-bold bg-amber-500/15 text-amber-700 dark:text-amber-400"
                                            >
                                                <AlertTriangle class="w-3 h-3" /> Lulus Catatan
                                            </span>
                                            <span
                                                v-else-if="item.result === 'failed'"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-bold bg-rose-500/15 text-rose-700 dark:text-rose-400"
                                            >
                                                <XCircle class="w-3 h-3" /> Gagal
                                            </span>
                                            <span
                                                v-else-if="item.result === 'blocked'"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-2xs font-semibold bg-slate-500/10 text-slate-600 dark:text-slate-300 border border-slate-500/20"
                                            >
                                                <HelpCircle class="w-3 h-3" /> Out-of-Scope / N/A
                                            </span>
                                            <span v-else class="text-2xs text-[#94A3B8]">-</span>
                                        </td>
                                        <td class="py-2 px-3 align-top text-[#5F675D] dark:text-[#CBD5E1]">
                                            {{ item.notes || (item.result === 'blocked' ? 'Di luar cakupan peran (N/A)' : '-') }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Catatan Temuan & Saran Pengembangan -->
                    <div v-if="submission.technical_findings || submission.development_feedback" class="p-4 rounded-xl bg-[#F8FAFC] dark:bg-[#0D1117] border border-[#E0E4DD] dark:border-[#1E293B] text-xs space-y-2 mb-6">
                        <div v-if="submission.technical_findings">
                            <span class="font-bold text-[#171B17] dark:text-white">Temuan Kendala Teknis: </span>
                            <span class="text-[#475569] dark:text-[#CBD5E1]">{{ submission.technical_findings }}</span>
                        </div>
                        <div v-if="submission.development_feedback">
                            <span class="font-bold text-[#171B17] dark:text-white">Saran Pengembangan: </span>
                            <span class="text-[#475569] dark:text-[#CBD5E1]">{{ submission.development_feedback }}</span>
                        </div>
                    </div>

                    <!-- Action Buttons Footer (Hidden on Print) -->
                    <div class="pt-4 border-t border-[#E0E4DD] dark:border-[#1F2937] flex flex-wrap items-center justify-between gap-3 print:hidden">
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="printReceipt"
                                class="h-10 px-4 text-xs font-bold rounded-xl bg-white dark:bg-[#1E293B] border border-[#E0E4DD] dark:border-[#334155] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#283548] transition-colors inline-flex items-center gap-2 cursor-pointer shadow-tv-sm"
                            >
                                <Printer class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                <span>Cetak Tanda Terima</span>
                            </button>

                            <a
                                v-if="resolvedPdfDownloadUrl"
                                :href="resolvedPdfDownloadUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="h-10 px-4 text-xs font-bold rounded-xl bg-white dark:bg-[#1E293B] border border-[#E0E4DD] dark:border-[#334155] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#283548] transition-colors inline-flex items-center gap-2 shadow-tv-sm"
                                title="Unduh lembar hasil pengujian dalam format PDF resmi"
                            >
                                <Download class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                                <span>Unduh Bukti UAT (PDF)</span>
                            </a>
                        </div>

                        <div class="flex items-center gap-2">
                            <Link
                                href="/uat"
                                class="h-10 px-4 text-xs font-bold rounded-xl bg-white dark:bg-[#1E293B] border border-[#E0E4DD] dark:border-[#334155] text-[#171B17] dark:text-white hover:bg-[#F1F5F9] dark:hover:bg-[#283548] transition-colors inline-flex items-center gap-1.5"
                            >
                                <RotateCcw class="w-4 h-4" />
                                <span>Isi UAT Baru</span>
                            </Link>

                            <Link
                                href="/"
                                class="h-10 px-5 text-xs font-bold rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white transition-colors inline-flex items-center gap-2 shadow-tv-card"
                            >
                                <span>Kembali ke Portal WebGIS</span>
                                <ArrowRight class="w-4 h-4" />
                            </Link>
                        </div>
                    </div>
                </div>

                <!-- Footer Sign-off Note -->
                <div class="text-center text-2xs text-[#94A3B8] print:text-black">
                    Sistem Informasi Geospasial Peternakan TernakVerse • Dinas Pertanian Kabupaten Banyumas
                </div>
            </div>
        </main>
    </div>
</template>
