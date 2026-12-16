<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import { getCsrfToken, refreshCsrfToken } from '@/lib/csrf';
import { usePermissions } from '@/composables/ternakverse/usePermissions';
import {
    ClipboardCheck,
    CheckCircle2,
    AlertCircle,
    AlertTriangle,
    XCircle,
    Download,
    FileSpreadsheet,
    FileText,
    ExternalLink,
    Copy,
    Check,
    Search,
    Filter,
    RotateCcw,
    Trash2,
    Eye,
    X,
    ChevronLeft,
    ChevronRight,
    Monitor,
    Smartphone,
    Tablet,
    Laptop,
    Globe,
    Building2,
    User,
    Award,
    ShieldCheck,
    BarChart3,
    PieChart,
    Activity,
    Calendar,
    ArrowUpRight,
    HelpCircle,
    RefreshCw,
    SlidersHorizontal,
    ArrowLeft,
    Layers,
    TrendingUp,
    MessageSquare,
    CheckSquare,
    Info,
    Upload,
} from 'lucide-vue-next';

interface RoleConfigItem {
    value: string;
    label: string;
    short_label: string;
    description: string;
    applicable_test_cases: string[];
    tc_count: number;
}

interface Props {
    initialMetrics?: Record<string, any>;
    testCases?: Record<string, string>;
    susQuestions?: Record<string | number, string>;
    roleConfigs?: RoleConfigItem[];
    isEmbedded?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    initialMetrics: undefined,
    testCases: undefined,
    susQuestions: undefined,
    roleConfigs: undefined,
    isEmbedded: false,
});

const emit = defineEmits<{
    (e: 'showToast', message: string): void;
}>();

const page = usePage();
const { can } = usePermissions();
const portalUrls = computed(() => {
    const raw = (page.props as { portal_urls?: Record<string, string> } | undefined)?.portal_urls;
    return {
        admin: raw?.admin || '/internal/admin',
    };
});

async function fetchWithCsrf(url: string, options: RequestInit = {}): Promise<Response> {
    const execute = (token: string) =>
        fetch(url, {
            ...options,
            credentials: 'include',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token,
                ...(options.headers || {}),
            },
        });

    let token = getCsrfToken();
    if (!token) {
        token = await refreshCsrfToken();
    }
    let response = await execute(token || '');
    if (response.status === 419) {
        response = await execute((await refreshCsrfToken()) || '');
    }
    return response;
}

// ==========================================
// 1. DATA MASTER & DEFAULT FALLBACKS
// ==========================================
const DEFAULT_TEST_CASES: Record<string, string> = {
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

const DEFAULT_ROLE_CONFIGS: RoleConfigItem[] = [
    {
        value: 'publik',
        label: 'Publik / Peternak / Masyarakat Umum',
        short_label: 'Publik / Peternak',
        description: 'Pengujian Portal Publik (/) tanpa login.',
        applicable_test_cases: ['TC-002', 'TC-003', 'TC-005', 'TC-009', 'TC-010'],
        tc_count: 5,
    },
    {
        value: 'staff',
        label: 'Staff Dinas (Baca-Saja & Ekspor)',
        short_label: 'Staff Dinas',
        description: 'Pengujian akun Staff Dinas (Read-Only + Ekspor).',
        applicable_test_cases: ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-008', 'TC-009', 'TC-010'],
        tc_count: 8,
    },
    {
        value: 'admin',
        label: 'Admin Dinas (Operasional Panel Dinas)',
        short_label: 'Admin Dinas',
        description: 'Pengujian akun Admin Dinas di Panel Operasional.',
        applicable_test_cases: ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
        tc_count: 9,
    },
    {
        value: 'superadmin',
        label: 'Super Admin (Tata Kelola & RBAC Lengkap)',
        short_label: 'Super Admin',
        description: 'Pengujian penuh seluruh 10 skenario sistem.',
        applicable_test_cases: ['TC-001', 'TC-002', 'TC-003', 'TC-004', 'TC-005', 'TC-006', 'TC-007', 'TC-008', 'TC-009', 'TC-010'],
        tc_count: 10,
    },
];

const DEFAULT_SUS_QUESTIONS: Record<number, string> = {
    1: 'Saya berpikir bahwa saya ingin sering menggunakan sistem ini (TernakVerse).',
    2: 'Saya merasa sistem ini terlalu rumit untuk digunakan.',
    3: 'Saya merasa sistem ini mudah digunakan.',
    4: 'Saya membutuhkan bantuan teknis dari orang lain untuk dapat menggunakan sistem ini.',
    5: 'Saya merasa berbagai fungsi dalam sistem ini terintegrasi dengan sangat baik.',
    6: 'Saya merasa ada terlalu banyak hal yang tidak konsisten pada sistem ini.',
    7: 'Saya membayangkan bahwa kebanyakan orang akan belajar menggunakan sistem ini dengan sangat cepat.',
    8: 'Saya merasa sistem ini sangat membingungkan / canggung saat digunakan.',
    9: 'Saya merasa sangat percaya diri menggunakan sistem ini.',
    10: 'Saya perlu mempelajari banyak hal terlebih dahulu sebelum dapat menggunakan sistem ini.',
};

const resolvedTestCases = computed(() => props.testCases || DEFAULT_TEST_CASES);
const resolvedSusQuestions = computed(() => props.susQuestions || DEFAULT_SUS_QUESTIONS);
const resolvedRoleConfigs = computed(() =>
    props.roleConfigs && props.roleConfigs.length > 0 ? props.roleConfigs : DEFAULT_ROLE_CONFIGS
);

// ==========================================
// 2. STATE MANAGEMENT
// ==========================================
const metrics = ref<any>(props.initialMetrics || null);
const isLoadingMetrics = ref(false);

const submissions = ref<any[]>([]);
const pagination = ref({
    current_page: 1,
    last_page: 1,
    total: 0,
    per_page: 10,
    from: 0,
    to: 0,
});
const isLoadingSubmissions = ref(false);

// Filter State
const searchQuery = ref('');
const selectedRole = ref('');
const selectedGoLive = ref('');
const dateFrom = ref('');
const dateTo = ref('');
let searchDebounceTimeout: ReturnType<typeof setTimeout> | null = null;

// UI Notification & Feedback
const copyFeedback = ref(false);
const localToastMsg = ref('');

function triggerToast(msg: string): void {
    localToastMsg.value = msg;
    emit('showToast', msg);
    setTimeout(() => {
        localToastMsg.value = '';
    }, 4000);
}

// Modal Detail State
const isDetailModalOpen = ref(false);
const isLoadingDetail = ref(false);
const selectedDetailSubmission = ref<any | null>(null);
const activeDetailTab = ref<'functional' | 'sus' | 'feedback'>('functional');

// Modal Delete Confirmation State
const isDeleteModalOpen = ref(false);
const submissionToDelete = ref<any | null>(null);
const isDeleting = ref(false);

// Modal Import Google Form State
interface ImportSummary {
    total_rows?: number;
    imported_count?: number;
    skipped_count?: number;
    errors?: string[];
    [key: string]: any;
}

const isImportModalOpen = ref(false);
const isUploading = ref(false);
const isDragging = ref(false);
const selectedFile = ref<File | null>(null);
const fileInputRef = ref<HTMLInputElement | null>(null);
const uploadError = ref<string | null>(null);
const importSummary = ref<ImportSummary | null>(null);

// ==========================================
// 3. API DATA FETCHERS
// ==========================================
async function fetchMetrics(): Promise<void> {
    isLoadingMetrics.value = true;
    try {
        const res = await fetch('/admin/api/uat/dashboard', {
            credentials: 'include',
            headers: {
                Accept: 'application/json',
            },
        });
        if (!res.ok) throw new Error('Gagal memuat metrik dashboard UAT');
        const json = await res.json();
        if (json.success && json.data) {
            metrics.value = json.data;
        }
    } catch (err: any) {
        console.error('Error fetching metrics:', err);
    } finally {
        isLoadingMetrics.value = false;
    }
}

async function fetchSubmissions(page = 1): Promise<void> {
    isLoadingSubmissions.value = true;
    try {
        const params = new URLSearchParams();
        params.append('page', page.toString());
        params.append('per_page', pagination.value.per_page.toString());
        if (searchQuery.value.trim()) params.append('search', searchQuery.value.trim());
        if (selectedRole.value) params.append('role', selectedRole.value);
        if (selectedGoLive.value) params.append('go_live', selectedGoLive.value);
        if (dateFrom.value) params.append('date_from', dateFrom.value);
        if (dateTo.value) params.append('date_to', dateTo.value);

        const res = await fetch(`/admin/api/uat/submissions?${params.toString()}`, {
            credentials: 'include',
            headers: {
                Accept: 'application/json',
            },
        });
        if (!res.ok) throw new Error('Gagal memuat daftar responden UAT');
        const json = await res.json();
        if (json.success && json.data) {
            submissions.value = json.data.data || [];
            pagination.value = {
                current_page: json.data.current_page || 1,
                last_page: json.data.last_page || 1,
                total: json.data.total || 0,
                per_page: json.data.per_page || 10,
                from: json.data.from || 0,
                to: json.data.to || 0,
            };
        }
    } catch (err: any) {
        console.error('Error fetching submissions:', err);
    } finally {
        isLoadingSubmissions.value = false;
    }
}

function handleSearchInput(): void {
    if (searchDebounceTimeout) clearTimeout(searchDebounceTimeout);
    searchDebounceTimeout = setTimeout(() => {
        fetchSubmissions(1);
    }, 350);
}

function resetFilters(): void {
    searchQuery.value = '';
    selectedRole.value = '';
    selectedGoLive.value = '';
    dateFrom.value = '';
    dateTo.value = '';
    fetchSubmissions(1);
}

const hasActiveFilters = computed(() => {
    return !!(
        searchQuery.value.trim() ||
        selectedRole.value ||
        selectedGoLive.value ||
        dateFrom.value ||
        dateTo.value
    );
});

// ==========================================
// 4. DETAIL MODAL LOGIC
// ==========================================
async function openDetailModal(sub: any): Promise<void> {
    isDetailModalOpen.value = true;
    activeDetailTab.value = 'functional';
    isLoadingDetail.value = true;
    selectedDetailSubmission.value = sub;

    try {
        const res = await fetch(`/admin/api/uat/submissions/${sub.id}`, {
            credentials: 'include',
            headers: { Accept: 'application/json' },
        });
        if (res.ok) {
            const json = await res.json();
            if (json.success && json.data) {
                selectedDetailSubmission.value = json.data;
            }
        }
    } catch (err) {
        console.error('Error loading submission details:', err);
    } finally {
        isLoadingDetail.value = false;
    }
}

function closeDetailModal(): void {
    isDetailModalOpen.value = false;
    selectedDetailSubmission.value = null;
}

// ==========================================
// 5. DELETE MODAL & ACTION
// ==========================================
function openDeleteModal(sub: any): void {
    submissionToDelete.value = sub;
    isDeleteModalOpen.value = true;
}

function closeDeleteModal(): void {
    if (isDeleting.value) return;
    isDeleteModalOpen.value = false;
    submissionToDelete.value = null;
}

async function confirmDelete(): Promise<void> {
    if (!submissionToDelete.value) return;
    isDeleting.value = true;
    try {
        const res = await fetchWithCsrf(`/admin/api/uat/submissions/${submissionToDelete.value.id}`, {
            method: 'DELETE',
        });

        const json = await res.json().catch(() => ({}));
        if (!res.ok || !json.success) {
            throw new Error(json.message || 'Gagal menghapus rekaman data UAT');
        }

        triggerToast('Data hasil pengujian responden berhasil dihapus.');
        closeDeleteModal();
        await Promise.all([fetchMetrics(), fetchSubmissions(pagination.value.current_page)]);
    } catch (err: any) {
        console.error('Error deleting submission:', err);
        triggerToast(err.message || 'Terjadi kesalahan saat menghapus data.');
    } finally {
        isDeleting.value = false;
    }
}

// ==========================================
// 5b. IMPORT GOOGLE FORM LOGIC
// ==========================================
function openImportModal(): void {
    isImportModalOpen.value = true;
    selectedFile.value = null;
    uploadError.value = null;
    importSummary.value = null;
    isDragging.value = false;
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function closeImportModal(): void {
    if (isUploading.value) return;
    isImportModalOpen.value = false;
    selectedFile.value = null;
    uploadError.value = null;
    importSummary.value = null;
    isDragging.value = false;
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function handleFileSelect(event: Event): void {
    const target = event.target as HTMLInputElement;
    if (target && target.files && target.files.length > 0) {
        validateAndSetFile(target.files[0]);
    }
}

function handleFileDrop(event: DragEvent): void {
    isDragging.value = false;
    if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length > 0) {
        validateAndSetFile(event.dataTransfer.files[0]);
    }
}

function validateAndSetFile(file: File): void {
    uploadError.value = null;
    const validExtensions = ['.csv', '.xlsx', '.xls'];
    const lowerName = file.name.toLowerCase();
    const isValidExt = validExtensions.some((ext) => lowerName.endsWith(ext));

    if (!isValidExt) {
        uploadError.value = 'Format berkas tidak didukung. Harap pilih berkas .csv, .xlsx, atau .xls.';
        selectedFile.value = null;
        return;
    }

    const maxSize = 10 * 1024 * 1024; // 10MB
    if (file.size > maxSize) {
        uploadError.value = 'Ukuran berkas melebihi batas maksimal 10MB.';
        selectedFile.value = null;
        return;
    }

    selectedFile.value = file;
}

function removeSelectedFile(): void {
    selectedFile.value = null;
    uploadError.value = null;
    if (fileInputRef.value) {
        fileInputRef.value.value = '';
    }
}

function formatFileSize(bytes: number): string {
    if (bytes < 1024) return bytes + ' B';
    if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(1) + ' KB';
    return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
}

async function submitImport(): Promise<void> {
    if (!selectedFile.value || isUploading.value) return;
    isUploading.value = true;
    uploadError.value = null;

    try {
        const formData = new FormData();
        formData.append('file', selectedFile.value);

        const res = await fetchWithCsrf('/admin/api/uat/import', {
            method: 'POST',
            body: formData,
        });

        const json = await res.json().catch(() => ({}));
        if (!res.ok || json.success === false) {
            throw new Error(json.message || 'Gagal mengimpor berkas UAT Google Form.');
        }

        const data = json.data || json;
        importSummary.value = {
            total_rows: data.total_rows ?? data.total ?? 0,
            imported_count: data.imported_count ?? data.imported ?? 0,
            skipped_count: data.skipped_count ?? data.skipped ?? 0,
            errors: data.errors || [],
        };

        triggerToast('Berkas formulir UAT berhasil diimpor.');
    } catch (err: any) {
        console.error('Error importing UAT data:', err);
        uploadError.value = err.message || 'Terjadi kesalahan saat memproses import berkas.';
    } finally {
        isUploading.value = false;
    }
}

function finishImportAndRefresh(): void {
    closeImportModal();
    refreshAll();
}

// ==========================================
// 6. EXPORT & QUICK ACTIONS
// ==========================================
function copyFormLink(): void {
    const url = `${window.location.origin}/uat`;
    navigator.clipboard.writeText(url).then(() => {
        copyFeedback.value = true;
        triggerToast('Tautan formulir publik UAT disalin ke clipboard.');
        setTimeout(() => {
            copyFeedback.value = false;
        }, 3000);
    });
}

function openPublicForm(): void {
    window.open('/uat', '_blank', 'noopener,noreferrer');
}

function exportPdf(): void {
    window.open('/admin/api/uat/export/pdf', '_blank', 'noopener,noreferrer');
}

function exportExcel(): void {
    window.open('/admin/api/uat/export/excel', '_blank', 'noopener,noreferrer');
}

function exportSinglePdf(id: number): void {
    window.open(`/admin/api/uat/submissions/${id}/export/pdf`, '_blank', 'noopener,noreferrer');
}

function refreshAll(): void {
    fetchMetrics();
    fetchSubmissions(pagination.value.current_page);
    triggerToast('Data dasbor UAT berhasil diperbarui.');
}

// ==========================================
// 7. COMPUTED METRICS & HELPERS
// ==========================================
const summaryTotalRespondents = computed(() => metrics.value?.total_respondents ?? 0);

const functionalCounts = computed(() => {
    return (
        metrics.value?.functional_counts || {
            total_passed: 0,
            total_passed_with_notes: 0,
            total_failed: 0,
            total_blocked: 0,
            total_executed: 0,
            total_tests: 0,
            effective_pass_rate: 0,
            raw_pass_rate: 0,
        }
    );
});

const overallFunctionalPassRate = computed(() => {
    const executed = functionalCounts.value.total_executed || (functionalCounts.value.total_passed + functionalCounts.value.total_passed_with_notes + functionalCounts.value.total_failed);
    if (executed <= 0) return 0;
    const passed = functionalCounts.value.total_passed + functionalCounts.value.total_passed_with_notes;
    return Math.round((passed / executed) * 1000) / 10;
});

const susMetrics = computed(() => {
    return (
        metrics.value?.sus_metrics || {
            average_sus: 0,
            max_sus: 0,
            min_sus: 0,
            sus_distribution: {},
            sus_by_role: [],
        }
    );
});

const averageSusScore = computed(() => susMetrics.value.average_sus ?? 0);

const averageSusGrade = computed(() => {
    const score = averageSusScore.value;
    if (score <= 0) return 'Belum Ada';
    if (score < 50) return 'Poor';
    if (score <= 62) return 'OK';
    if (score <= 72) return 'Good';
    if (score <= 85) return 'Excellent';
    return 'Best Imaginable';
});

const goLiveMetrics = computed(() => {
    return (
        metrics.value?.go_live_metrics || {
            go_live_ready: { count: 0, percentage: 0 },
            conditional_pass: { count: 0, percentage: 0 },
            hold: { count: 0, percentage: 0 },
        }
    );
});

const functionalAnalyticsList = computed(() => {
    const data = metrics.value?.functional_analytics;
    if (!data) {
        return Object.entries(resolvedTestCases.value).map(([code, title]) => ({
            code,
            title,
            total: 0,
            executed: 0,
            passed: 0,
            passed_with_notes: 0,
            failed: 0,
            blocked: 0,
            pass_rate: 0,
            raw_pass_rate: 0,
        }));
    }
    return Object.values(data) as any[];
});

// Highest failure test case
const highestFailureTestCase = computed(() => {
    const list = functionalAnalyticsList.value;
    if (!list || list.length === 0) return null;
    let worst: any = null;
    let maxIssues = 0;

    for (const item of list) {
        const issues = item.failed || 0;
        if (issues > maxIssues) {
            maxIssues = issues;
            worst = item;
        }
    }
    return worst;
});

// Overall Readiness Verdict
const operationalReadiness = computed(() => {
    const total = summaryTotalRespondents.value;
    if (total === 0) {
        return {
            status: 'Belum Teruji',
            color: 'slate',
            headline: 'Menunggu Pengumpulan Data Responden',
            description: 'Belum ada responden penguji yang menyelesaikan formulir evaluasi UAT.',
        };
    }

    const sus = averageSusScore.value;
    const passRate = overallFunctionalPassRate.value;
    const readyPct = goLiveMetrics.value.go_live_ready?.percentage ?? 0;
    const holdPct = goLiveMetrics.value.hold?.percentage ?? 0;

    if (holdPct > 35 || passRate < 75 || sus < 50) {
        return {
            status: 'Hold (Tunda Peluncuran)',
            color: 'rose',
            headline: 'Perlu Perbaikan Kritis Sebelum Go-Live',
            description: 'Ditemukan tingkat hambatan fungsional atau usability yang memerlukan mitigasi mendesak.',
        };
    }

    if (readyPct >= 65 && passRate >= 85 && sus >= 68) {
        return {
            status: 'Go-Live Ready',
            color: 'emerald',
            headline: 'Sistem Terbukti Siap Operasional Skala Penuh',
            description: 'Seluruh instrumen pengujian fungsional dan usability memenuhi standar kepatuhan tinggi.',
        };
    }

    return {
        status: 'Conditional Pass (Rilis Bertahap)',
        color: 'amber',
        headline: 'Siap untuk Program Percontohan Terbatas',
        description: 'Sistem stabil namun disarankan dilakukan pemantauan dan penyempurnaan catatan minor.',
    };
});

// Detail modal execution summary helpers
const selectedDetailExecutedCount = computed(() => {
    const sub = selectedDetailSubmission.value;
    if (!sub) return 0;
    return (sub.passed_count || 0) + (sub.passed_with_notes_count || 0) + (sub.failed_count || 0);
});

const selectedDetailBlockedCount = computed(() => {
    return selectedDetailSubmission.value?.blocked_count || 0;
});

// ==========================================
// 8. FORMATTING & UI BADGES
// ==========================================
function getRoleBadge(role: string): { label: string; class: string } {
    const normalized = (role || '').trim().toLowerCase();
    const canonicalConfig = resolvedRoleConfigs.value.find((rc) => rc.value === normalized);

    switch (normalized) {
        // 4 Canonical Roles
        case 'publik':
            return {
                label: canonicalConfig?.short_label || 'Publik / Peternak',
                class: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30',
            };
        case 'staff':
            return {
                label: canonicalConfig?.short_label || 'Staff Dinas',
                class: 'bg-cyan-500/10 text-cyan-700 dark:text-cyan-300 border-cyan-500/30',
            };
        case 'admin':
            return {
                label: canonicalConfig?.short_label || 'Admin Dinas',
                class: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
            };
        case 'superadmin':
            return {
                label: canonicalConfig?.short_label || 'Super Admin',
                class: 'bg-violet-500/10 text-violet-700 dark:text-violet-300 border-violet-500/30',
            };

        // Legacy Aliases (historical DB rows)
        case 'admin_dinas':
        case 'dinas':
            return {
                label: 'Admin / Staf Dinas (Legacy)',
                class: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
            };
        case 'petugas_lapangan':
        case 'dokter_hewan':
        case 'poskeswan':
        case 'puskeswan':
            return {
                label: 'Medik / Puskeswan (Legacy)',
                class: 'bg-cyan-500/10 text-cyan-700 dark:text-cyan-300 border-cyan-500/30',
            };
        case 'peternak':
            return {
                label: 'Peternak (Legacy)',
                class: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30',
            };
        case 'stakeholder':
            return {
                label: 'Stakeholder / Mitra (Legacy)',
                class: 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/30',
            };
        case 'umum':
            return {
                label: 'Masyarakat Umum (Legacy)',
                class: 'bg-slate-500/10 text-slate-700 dark:text-slate-300 border-slate-500/30',
            };
        case 'qa_pengembang':
        case 'qa':
        case 'developer':
            return {
                label: 'QA / Pengembang (Legacy)',
                class: 'bg-purple-500/10 text-purple-700 dark:text-purple-300 border-purple-500/30',
            };
        default:
            return {
                label: role || 'Penguji',
                class: 'bg-slate-500/10 text-slate-700 dark:text-slate-300 border-slate-500/30',
            };
    }
}

function getGoLiveBadge(rec: string): { label: string; class: string } {
    switch (rec) {
        case 'go_live_ready':
            return {
                label: 'Lulus Penuh (Ready)',
                class: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30 font-semibold',
            };
        case 'conditional_pass':
            return {
                label: 'Lulus Bersyarat',
                class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30 font-semibold',
            };
        case 'hold':
            return {
                label: 'Tunda (Hold)',
                class: 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30 font-semibold',
            };
        default:
            return {
                label: rec || '-',
                class: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30',
            };
    }
}

function getSusGradeBadge(grade: string): { label: string; class: string } {
    switch (grade) {
        case 'Poor':
            return { label: 'Poor (< 50)', class: 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30' };
        case 'OK':
            return { label: 'OK (50-62)', class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30' };
        case 'Good':
            return { label: 'Good (62-72)', class: 'bg-sky-500/15 text-sky-700 dark:text-sky-300 border-sky-500/30' };
        case 'Excellent':
            return { label: 'Excellent (72-85)', class: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' };
        case 'Best Imaginable':
            return { label: 'Best Imaginable (> 85)', class: 'bg-purple-500/15 text-purple-700 dark:text-purple-300 border-purple-500/30' };
        default:
            return { label: grade || '-', class: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30' };
    }
}

function getTestCaseResultBadge(res: string): { label: string; class: string } {
    switch (res) {
        case 'passed':
            return { label: 'Lulus', class: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border-emerald-500/30' };
        case 'passed_with_notes':
            return { label: 'Lulus Catatan', class: 'bg-amber-500/15 text-amber-700 dark:text-amber-300 border-amber-500/30' };
        case 'failed':
            return { label: 'Gagal', class: 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border-rose-500/30' };
        case 'blocked':
            return { label: 'Out-of-Scope / N/A', class: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30' };
        default:
            return { label: res || '-', class: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30' };
    }
}

function formatDate(isoDate: string | null | undefined): string {
    if (!isoDate) return '-';
    try {
        const d = new Date(isoDate);
        return new Intl.DateTimeFormat('id-ID', {
            day: 'numeric',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(d);
    } catch {
        return isoDate;
    }
}

// Lifecycle Init
onMounted(() => {
    if (!props.initialMetrics) {
        fetchMetrics();
    }
    fetchSubmissions(1);
});
</script>

<template>
    <div class="w-full space-y-6 pb-12 font-ui select-text">
        <Head v-if="!isEmbedded" title="Dasbor Evaluasi UAT - TernakVerse Admin" />

        <!-- ==================================================== -->
        <!-- 1. HEADER SECTION & QUICK ACTIONS                   -->
        <!-- ==================================================== -->
        <div class="flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4 p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs">
            <div class="space-y-1.5">
                <div class="flex items-center gap-2.5 flex-wrap">
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase tracking-wider bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border border-emerald-500/20">
                        <ClipboardCheck class="w-3.5 h-3.5" />
                        Evaluasi Kesiapan Operasional TERNAKVERSE
                    </span>
                    <span v-if="summaryTotalRespondents > 0" class="text-xs dark:text-[#8A948E] text-[#737B71]">
                        {{ summaryTotalRespondents }} Responden Terverifikasi
                    </span>
                </div>
                <h1 class="text-xl sm:text-2xl font-black font-display tracking-tight dark:text-[#F5F5F5] text-[#171B17]">
                    Dashboard User Acceptance Testing (UAT)
                </h1>
                <p class="text-xs sm:text-sm dark:text-[#8A948E] text-[#737B71] max-w-2xl leading-relaxed">
                    Pemantauan terpusat hasil pengujian penerimaan pengguna lintas 4 peran kanonik (Publik / Peternak, Staff Dinas, Admin Dinas, dan Super Admin) beserta arsip peran historis.
                </p>
            </div>

            <!-- Quick Action Buttons -->
            <div class="flex flex-wrap items-center gap-2 pt-2 xl:pt-0">
                <button
                    v-if="!isEmbedded"
                    type="button"
                    @click="router.visit(portalUrls.admin)"
                    class="h-9 px-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    title="Kembali ke Panel Utama Admin"
                >
                    <ArrowLeft class="w-4 h-4 text-[#737B71] dark:text-[#8A948E]" />
                    <span>Panel Admin</span>
                </button>

                <button
                    type="button"
                    @click="openPublicForm"
                    class="h-9 px-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    title="Buka formulir pengujian publik di tab baru"
                >
                    <ExternalLink class="w-4 h-4 text-emerald-600 dark:text-[#00D084]" />
                    <span>Buka Form UAT</span>
                </button>

                <button
                    type="button"
                    @click="copyFormLink"
                    class="h-9 px-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    title="Salin tautan formulir pengujian UAT publik"
                >
                    <Check v-if="copyFeedback" class="w-4 h-4 text-emerald-500" />
                    <Copy v-else class="w-4 h-4 text-[#737B71] dark:text-[#8A948E]" />
                    <span>{{ copyFeedback ? 'Tautan Disalin!' : 'Salin Link Form' }}</span>
                </button>

                <!-- Ekspor PDF Resmi -->
                <button
                    v-if="can('uat.export')"
                    type="button"
                    @click="exportPdf"
                    class="h-9 px-3 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                    title="Unduh berkas laporan resmi UAT eksekutif dalam format PDF"
                >
                    <FileText class="w-4 h-4" />
                    <span>Ekspor PDF Resmi</span>
                </button>

                <!-- Ekspor Excel Multi-Sheet -->
                <button
                    v-if="can('uat.export')"
                    type="button"
                    @click="exportExcel"
                    class="h-9 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    title="Unduh rekapitulasi data 6-sheet dalam format Excel"
                >
                    <FileSpreadsheet class="w-4 h-4" />
                    <span>Ekspor Excel (6-Sheet)</span>
                </button>

                <!-- Import Google Form -->
                <button
                    v-if="can('uat.import')"
                    type="button"
                    @click="openImportModal"
                    class="h-9 px-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
                    title="Import hasil pengujian UAT dari Google Form (.csv, .xlsx, .xls)"
                >
                    <Upload class="w-4 h-4" />
                    <span>Import Google Form</span>
                </button>

                <!-- Refresh Data -->
                <button
                    type="button"
                    @click="refreshAll"
                    :disabled="isLoadingMetrics || isLoadingSubmissions"
                    class="h-9 w-9 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] flex items-center justify-center transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    title="Muat ulang seluruh data metrik & responden"
                    aria-label="Muat ulang data"
                >
                    <RefreshCw class="w-4 h-4 text-[#737B71] dark:text-[#8A948E]" :class="{ 'animate-spin': isLoadingMetrics || isLoadingSubmissions }" />
                </button>
            </div>
        </div>

        <!-- Toast Feedback Banner -->
        <div
            v-if="localToastMsg"
            class="p-3.5 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-emerald-800 dark:text-emerald-200 text-xs font-semibold flex items-center justify-between transition-all"
        >
            <div class="flex items-center gap-2">
                <CheckCircle2 class="w-4 h-4 text-emerald-500 shrink-0" />
                <span>{{ localToastMsg }}</span>
            </div>
            <button type="button" @click="localToastMsg = ''" class="text-xs text-emerald-600 hover:text-emerald-800 dark:hover:text-emerald-100" aria-label="Tutup notifikasi">
                <X class="w-4 h-4" />
            </button>
        </div>

        <!-- ==================================================== -->
        <!-- 2. KPI CARDS (SUMMARY EXECUTIVE)                     -->
        <!-- ==================================================== -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- KPI 1: TOTAL RESPONDEN -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between relative overflow-hidden group">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                            Total Responden
                        </div>
                        <div class="text-3xl font-black font-display dark:text-[#F5F5F5] text-[#171B17] mt-1">
                            {{ summaryTotalRespondents }}
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-[#00D084] flex items-center justify-center shrink-0">
                        <User class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t dark:border-[#1E2622] border-[#E0E4DD] flex items-center justify-between text-xs">
                    <span class="dark:text-[#8A948E] text-[#737B71]">Stakeholder Terdaftar</span>
                    <span class="font-bold text-emerald-600 dark:text-[#00D084]">4 Klaster Peran</span>
                </div>
            </div>

            <!-- KPI 2: RATA-RATA SKOR SUS -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between relative overflow-hidden group">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                            Rata-Rata SUS Score
                        </div>
                        <div class="flex items-baseline gap-2 mt-1">
                            <span class="text-3xl font-black font-display dark:text-[#F5F5F5] text-[#171B17]">
                                {{ averageSusScore > 0 ? averageSusScore.toFixed(1) : '0.0' }}
                            </span>
                            <span class="text-xs dark:text-[#8A948E] text-[#737B71]">/ 100</span>
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-sky-500/10 border border-sky-500/20 text-sky-600 dark:text-sky-400 flex items-center justify-center shrink-0">
                        <Award class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t dark:border-[#1E2622] border-[#E0E4DD] flex items-center justify-between text-xs">
                    <span class="dark:text-[#8A948E] text-[#737B71]">Predikat Usability</span>
                    <span :class="['px-2 py-0.5 rounded-full text-xs font-bold border', getSusGradeBadge(averageSusGrade).class]">
                        {{ averageSusGrade }}
                    </span>
                </div>
            </div>

            <!-- KPI 3: FUNCTIONAL PASS RATE -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between relative overflow-hidden group">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                            Tingkat Kelulusan Efektif
                        </div>
                        <div class="flex items-baseline gap-2 mt-1">
                            <span class="text-3xl font-black font-display dark:text-[#F5F5F5] text-[#171B17]">
                                {{ overallFunctionalPassRate }}%
                            </span>
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-purple-500/10 border border-purple-500/20 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                        <CheckSquare class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t dark:border-[#1E2622] border-[#E0E4DD] flex items-center justify-between text-xs">
                    <span class="dark:text-[#8A948E] text-[#737B71]">
                        {{ functionalCounts.total_passed + functionalCounts.total_passed_with_notes }} Lulus / {{ functionalCounts.total_executed || (functionalCounts.total_passed + functionalCounts.total_passed_with_notes + functionalCounts.total_failed) }} Relevan
                    </span>
                    <span
                        :class="functionalCounts.total_failed === 0 ? 'font-medium text-emerald-600 dark:text-[#00D084]' : 'font-bold text-rose-600 dark:text-rose-400'"
                    >
                        <template v-if="functionalCounts.total_failed === 0">
                            0 Gagal ({{ functionalCounts.total_blocked }} Out-of-Scope / N/A)
                        </template>
                        <template v-else>
                            {{ functionalCounts.total_failed }} Gagal ({{ functionalCounts.total_blocked }} Out-of-Scope / N/A)
                        </template>
                    </span>
                </div>
            </div>

            <!-- KPI 4: KEPUTUSAN GO-LIVE -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between relative overflow-hidden group">
                <div class="flex items-start justify-between">
                    <div>
                        <div class="text-xs font-semibold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                            Rekomendasi Go-Live
                        </div>
                        <div class="text-2xl font-black font-display dark:text-[#F5F5F5] text-[#171B17] mt-1.5 truncate">
                            {{ operationalReadiness.status }}
                        </div>
                    </div>
                    <div class="w-10 h-10 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <TrendingUp class="w-5 h-5" />
                    </div>
                </div>
                <div class="mt-4 pt-3 border-t dark:border-[#1E2622] border-[#E0E4DD] flex items-center justify-between text-xs">
                    <span class="dark:text-[#8A948E] text-[#737B71]">Konsensus Responden</span>
                    <span class="font-bold text-emerald-600 dark:text-[#00D084]">
                        {{ goLiveMetrics.go_live_ready?.percentage ?? 0 }}% Lulus Penuh
                    </span>
                </div>
            </div>
        </div>

        <!-- ==================================================== -->
        <!-- 3. ANALYTICS PANELS (3 COLUMNS / CARDS)             -->
        <!-- ==================================================== -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- PANEL A: DISTRIBUSI 10 TEST CASE FUNGSIONAL -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <Layers class="w-5 h-5 text-emerald-600 dark:text-[#00D084]" />
                            <h2 class="text-sm font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                Distribusi 10 Test Case Fungsional
                            </h2>
                        </div>
                        <span class="text-xs px-2 py-0.5 rounded-full bg-slate-500/10 dark:text-[#8A948E] text-[#737B71] border border-slate-500/20">
                            10 Skenario
                        </span>
                    </div>

                    <!-- Alert TC dengan Kegagalan Tertinggi -->
                    <div
                        v-if="highestFailureTestCase && highestFailureTestCase.failed > 0"
                        class="mb-4 p-3 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-start gap-2.5 text-xs text-rose-700 dark:text-rose-300"
                    >
                        <AlertTriangle class="w-4 h-4 shrink-0 text-rose-600 dark:text-rose-400 mt-0.5" />
                        <div>
                            <span class="font-bold uppercase tracking-wider block">Prioritas Evaluasi: {{ highestFailureTestCase.code }}</span>
                            <span class="text-[11px] leading-tight block opacity-90">{{ highestFailureTestCase.title }}</span>
                            <span class="text-[11px] font-semibold mt-1 block">
                                {{ highestFailureTestCase.failed }} Gagal, {{ highestFailureTestCase.blocked }} Out-of-Scope / N/A (Pass Rate: {{ highestFailureTestCase.pass_rate }}%)
                            </span>
                        </div>
                    </div>

                    <!-- Progress Bars List -->
                    <div class="space-y-3.5 max-h-[380px] overflow-y-auto pr-1">
                        <div
                            v-for="tc in functionalAnalyticsList"
                            :key="tc.code"
                            class="p-2.5 rounded-xl dark:bg-[#181818] bg-[#F9FAF8] border dark:border-[#222A26] border-[#E8ECE5] space-y-2"
                        >
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="font-mono font-bold px-1.5 py-0.5 rounded text-[10px] bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border border-emerald-500/20 shrink-0">
                                        {{ tc.code }}
                                    </span>
                                    <span class="font-medium dark:text-[#F5F5F5] text-[#171B17] truncate" :title="tc.title">
                                        {{ tc.title }}
                                    </span>
                                </div>
                                <span class="font-bold text-xs shrink-0" :class="tc.pass_rate >= 80 ? 'text-emerald-600 dark:text-[#00D084]' : 'text-amber-600 dark:text-amber-400'">
                                    {{ tc.executed === 0 ? 'N/A' : `${tc.pass_rate}%` }}
                                </span>
                            </div>

                            <!-- Multi-segment bar -->
                            <div class="w-full h-2 rounded-full overflow-hidden flex bg-slate-200 dark:bg-slate-800">
                                <div
                                    class="bg-emerald-500 h-full transition-all"
                                    :style="{ width: tc.total > 0 ? `${(tc.passed / tc.total) * 100}%` : '0%' }"
                                    :title="`Lulus: ${tc.passed}`"
                                ></div>
                                <div
                                    class="bg-amber-400 h-full transition-all"
                                    :style="{ width: tc.total > 0 ? `${(tc.passed_with_notes / tc.total) * 100}%` : '0%' }"
                                    :title="`Lulus Catatan: ${tc.passed_with_notes}`"
                                ></div>
                                <div
                                    class="bg-rose-500 h-full transition-all"
                                    :style="{ width: tc.total > 0 ? `${(tc.failed / tc.total) * 100}%` : '0%' }"
                                    :title="`Gagal: ${tc.failed}`"
                                ></div>
                                <div
                                    class="bg-slate-500 h-full transition-all"
                                    :style="{ width: tc.total > 0 ? `${(tc.blocked / tc.total) * 100}%` : '0%' }"
                                    :title="`Out-of-Scope / N/A: ${tc.blocked}`"
                                ></div>
                            </div>

                            <div class="flex items-center justify-between text-[10px] dark:text-[#8A948E] text-[#737B71]">
                                <span>{{ tc.passed }} Lulus | {{ tc.passed_with_notes }} Catatan</span>
                                <span>{{ tc.failed }} Gagal | {{ tc.blocked }} Out-of-Scope / N/A</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL B: EVALUASI SYSTEM USABILITY SCALE (SUS) -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <BarChart3 class="w-5 h-5 text-sky-600 dark:text-sky-400" />
                            <h2 class="text-sm font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                Evaluasi Kategori SUS
                            </h2>
                        </div>
                        <span class="text-xs px-2 py-0.5 rounded-full bg-sky-500/10 text-sky-700 dark:text-sky-300 border border-sky-500/20">
                            Skala 0 - 100
                        </span>
                    </div>

                    <!-- Distribusi Skor Kategori SUS -->
                    <div class="space-y-2.5 mb-6">
                        <div
                            v-for="gradeName in ['Best Imaginable', 'Excellent', 'Good', 'OK', 'Poor']"
                            :key="gradeName"
                            class="p-2.5 rounded-xl dark:bg-[#181818] bg-[#F9FAF8] border dark:border-[#222A26] border-[#E8ECE5] space-y-1.5"
                        >
                            <div class="flex items-center justify-between text-xs">
                                <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17]">
                                    {{ gradeName }}
                                </span>
                                <span class="font-bold dark:text-[#F5F5F5] text-[#171B17]">
                                    {{ susMetrics.sus_distribution?.[gradeName]?.count || 0 }} Responden
                                    ({{ susMetrics.sus_distribution?.[gradeName]?.percentage || 0 }}%)
                                </span>
                            </div>
                            <div class="w-full h-2 rounded-full overflow-hidden bg-slate-200 dark:bg-slate-800">
                                <div
                                    class="h-full rounded-full transition-all"
                                    :class="{
                                        'bg-purple-500': gradeName === 'Best Imaginable',
                                        'bg-emerald-500': gradeName === 'Excellent',
                                        'bg-sky-500': gradeName === 'Good',
                                        'bg-amber-400': gradeName === 'OK',
                                        'bg-rose-500': gradeName === 'Poor'
                                    }"
                                    :style="{ width: `${susMetrics.sus_distribution?.[gradeName]?.percentage || 0}%` }"
                                ></div>
                            </div>
                        </div>
                    </div>

                    <!-- Rata-rata Skor Berdasarkan Peran Penguji -->
                    <div class="border-t dark:border-[#1E2622] border-[#E0E4DD] pt-4">
                        <div class="text-xs font-bold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71] mb-2.5">
                            Rata-Rata Skor per Peran Penguji
                        </div>
                        <div class="space-y-2 max-h-[160px] overflow-y-auto pr-1">
                            <div
                                v-for="roleItem in susMetrics.sus_by_role"
                                :key="roleItem.role"
                                class="flex items-center justify-between text-xs p-2 rounded-lg dark:bg-[#181818] bg-[#F9FAF8]"
                            >
                                <div class="flex items-center gap-2">
                                    <span :class="['px-2 py-0.5 rounded-full text-[10px] font-bold border', getRoleBadge(roleItem.role).class]">
                                        {{ getRoleBadge(roleItem.role).label }}
                                    </span>
                                    <span class="text-[11px] dark:text-[#8A948E] text-[#737B71]">({{ roleItem.count }} penguji)</span>
                                </div>
                                <span class="font-bold text-xs dark:text-[#F5F5F5] text-[#171B17]">
                                    {{ roleItem.avg_sus }}
                                </span>
                            </div>
                            <div v-if="!susMetrics.sus_by_role || susMetrics.sus_by_role.length === 0" class="text-xs dark:text-[#8A948E] text-[#737B71] text-center py-2">
                                Belum ada data pengujian tersimpan.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PANEL C: KEPUTUSAN GO-LIVE & KESIMPULAN -->
            <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-4">
                        <div class="flex items-center gap-2">
                            <ShieldCheck class="w-5 h-5 text-emerald-600 dark:text-[#00D084]" />
                            <h2 class="text-sm font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                Keputusan Rekomendasi Go-Live
                            </h2>
                        </div>
                        <span class="text-xs px-2 py-0.5 rounded-full bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20">
                            Konsensus
                        </span>
                    </div>

                    <!-- Visual Segmented Recommendation Distribution -->
                    <div class="space-y-3 mb-6">
                        <div class="p-3 rounded-xl border border-emerald-500/30 bg-emerald-500/10 flex items-center justify-between">
                            <div>
                                <div class="text-xs font-bold text-emerald-800 dark:text-emerald-200">
                                    Lulus Penuh (Go-Live Ready)
                                </div>
                                <div class="text-[11px] text-emerald-700 dark:text-emerald-300 opacity-80">
                                    Siap peluncuran skala penuh tanpa syarat
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-black text-emerald-700 dark:text-emerald-300">
                                    {{ goLiveMetrics.go_live_ready?.count || 0 }}
                                </div>
                                <div class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400">
                                    {{ goLiveMetrics.go_live_ready?.percentage || 0 }}%
                                </div>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl border border-amber-500/30 bg-amber-500/10 flex items-center justify-between">
                            <div>
                                <div class="text-xs font-bold text-amber-800 dark:text-amber-200">
                                    Lulus Bersyarat (Conditional Pass)
                                </div>
                                <div class="text-[11px] text-amber-700 dark:text-amber-300 opacity-80">
                                    Rilis pilot project dengan tindak lanjut minor
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-black text-amber-700 dark:text-amber-300">
                                    {{ goLiveMetrics.conditional_pass?.count || 0 }}
                                </div>
                                <div class="text-[10px] font-semibold text-amber-600 dark:text-amber-400">
                                    {{ goLiveMetrics.conditional_pass?.percentage || 0 }}%
                                </div>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl border border-rose-500/30 bg-rose-500/10 flex items-center justify-between">
                            <div>
                                <div class="text-xs font-bold text-rose-800 dark:text-rose-200">
                                    Tunda Peluncuran (Hold)
                                </div>
                                <div class="text-[11px] text-rose-700 dark:text-rose-300 opacity-80">
                                    Perbaikan arsitektur atau fungsional kritis
                                </div>
                            </div>
                            <div class="text-right">
                                <div class="text-sm font-black text-rose-700 dark:text-rose-300">
                                    {{ goLiveMetrics.hold?.count || 0 }}
                                </div>
                                <div class="text-[10px] font-semibold text-rose-600 dark:text-rose-400">
                                    {{ goLiveMetrics.hold?.percentage || 0 }}%
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Kesimpulan Evaluasi Otomatis -->
                    <div class="p-4 rounded-xl border dark:border-[#222A26] border-[#E8ECE5] dark:bg-[#181818] bg-[#F9FAF8] space-y-2">
                        <div class="flex items-center gap-2">
                            <Sparkles class="w-4 h-4 text-emerald-500 shrink-0" />
                            <span class="text-xs font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                Kesimpulan Audit Kesiapan
                            </span>
                        </div>
                        <div class="text-xs font-bold" :class="{
                            'text-emerald-600 dark:text-[#00D084]': operationalReadiness.color === 'emerald',
                            'text-amber-600 dark:text-amber-400': operationalReadiness.color === 'amber',
                            'text-rose-600 dark:text-rose-400': operationalReadiness.color === 'rose',
                            'text-slate-600 dark:text-slate-400': operationalReadiness.color === 'slate'
                        }">
                            {{ operationalReadiness.headline }}
                        </div>
                        <p class="text-xs dark:text-[#8A948E] text-[#737B71] leading-relaxed">
                            {{ operationalReadiness.description }}
                        </p>
                    </div>
                </div>
            </div>
        </div>

        <!-- ==================================================== -->
        <!-- 4. RESPONDENT MANAGEMENT TABLE                       -->
        <!-- ==================================================== -->
        <div class="p-5 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-xs space-y-4">
            <!-- Table Header & Filters -->
            <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
                <div>
                    <h2 class="text-base font-bold dark:text-[#F5F5F5] text-[#171B17]">
                        Daftar Pengujian Responden UAT
                    </h2>
                    <p class="text-xs dark:text-[#8A948E] text-[#737B71]">
                        Menampilkan rekaman pengujian individual lengkap dengan profil perangkat, nilai SUS, dan temuan teknis.
                    </p>
                </div>

                <!-- Filter Controls -->
                <div class="flex flex-wrap items-center gap-2.5">
                    <!-- Search Input -->
                    <div class="relative min-w-[200px] sm:min-w-[260px]">
                        <Search class="w-4 h-4 absolute left-3 top-2.5 text-[#737B71] dark:text-[#8A948E]" />
                        <input
                            type="text"
                            v-model="searchQuery"
                            @input="handleSearchInput"
                            placeholder="Cari penguji / instansi..."
                            class="w-full h-9 pl-9 pr-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] text-xs placeholder:text-[#737B71] dark:placeholder:text-[#8A948E] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        />
                    </div>

                    <!-- Role Filter -->
                    <select
                        v-model="selectedRole"
                        @change="fetchSubmissions(1)"
                        class="h-9 px-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <option value="">Semua Peran</option>
                        <optgroup label="Peran Kanonik (4 Peran)">
                            <option v-for="rc in resolvedRoleConfigs" :key="rc.value" :value="rc.value">
                                {{ rc.short_label }} ({{ rc.tc_count }} TC)
                            </option>
                        </optgroup>
                        <optgroup label="Peran Historis (Legacy)">
                            <option value="admin_dinas">Admin / Staf Dinas (Legacy)</option>
                            <option value="dinas">Dinas Peternakan (Legacy)</option>
                            <option value="petugas_lapangan">Petugas Lapangan / Medik (Legacy)</option>
                            <option value="poskeswan">Medik / Puskeswan (Legacy)</option>
                            <option value="peternak">Peternak (Legacy)</option>
                        </optgroup>
                    </select>

                    <!-- Go-Live Filter -->
                    <select
                        v-model="selectedGoLive"
                        @change="fetchSubmissions(1)"
                        class="h-9 px-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <option value="">Semua Status Go-Live</option>
                        <option value="go_live_ready">Lulus Penuh (Ready)</option>
                        <option value="conditional_pass">Lulus Bersyarat</option>
                        <option value="hold">Tunda (Hold)</option>
                    </select>

                    <!-- Date Range -->
                    <div class="flex items-center gap-1.5">
                        <input
                            type="date"
                            v-model="dateFrom"
                            @change="fetchSubmissions(1)"
                            class="h-9 px-2.5 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            title="Rentang Tanggal Mulai"
                        />
                        <span class="text-xs dark:text-[#8A948E] text-[#737B71]">-</span>
                        <input
                            type="date"
                            v-model="dateTo"
                            @change="fetchSubmissions(1)"
                            class="h-9 px-2.5 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            title="Rentang Tanggal Selesai"
                        />
                    </div>

                    <!-- Reset Filters Button -->
                    <button
                        v-if="hasActiveFilters"
                        type="button"
                        @click="resetFilters"
                        class="h-9 px-2.5 rounded-xl border border-rose-500/30 bg-rose-500/10 text-rose-600 dark:text-rose-400 hover:bg-rose-500/20 text-xs font-semibold flex items-center gap-1 transition-colors cursor-pointer"
                        title="Atur Ulang Filter"
                    >
                        <RotateCcw class="w-3.5 h-3.5" />
                        <span>Reset</span>
                    </button>
                </div>
            </div>

            <!-- Table Container -->
            <div class="overflow-x-auto border dark:border-[#1E2622] border-[#E0E4DD] rounded-xl">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="dark:bg-[#181818] bg-[#F4F5F2] border-b dark:border-[#1E2622] border-[#E0E4DD] text-[11px] font-bold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                            <th class="py-3 px-3 w-12 text-center">No</th>
                            <th class="py-3 px-3">Penguji & Instansi</th>
                            <th class="py-3 px-3">Peran</th>
                            <th class="py-3 px-3">Perangkat & Browser</th>
                            <th class="py-3 px-3 text-center">Skor SUS</th>
                            <th class="py-3 px-3">Rekomendasi Go-Live</th>
                            <th class="py-3 px-3">Tanggal Submit</th>
                            <th class="py-3 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y dark:divide-[#1E2622] divide-[#E0E4DD]">
                        <!-- Loading State -->
                        <tr v-if="isLoadingSubmissions">
                            <td colspan="8" class="py-12 text-center dark:text-[#8A948E] text-[#737B71]">
                                <RefreshCw class="w-6 h-6 animate-spin mx-auto text-[#00D084] mb-2" />
                                <span>Memuat data pengujian responden...</span>
                            </td>
                        </tr>

                        <!-- Empty State -->
                        <tr v-else-if="submissions.length === 0">
                            <td colspan="8" class="py-12 text-center dark:text-[#8A948E] text-[#737B71]">
                                <AlertCircle class="w-8 h-8 mx-auto text-[#737B71] dark:text-[#8A948E] mb-2" />
                                <div class="font-bold text-sm dark:text-[#F5F5F5] text-[#171B17]">
                                    Belum Ada Rekaman Data Pengujian
                                </div>
                                <div class="text-xs mt-1">
                                    {{ hasActiveFilters ? 'Tidak ada responden yang sesuai dengan filter pencarian.' : 'Belum ada responden yang mengisi kuesioner UAT.' }}
                                </div>
                            </td>
                        </tr>

                        <!-- Rows -->
                        <tr
                            v-else
                            v-for="(sub, index) in submissions"
                            :key="sub.id"
                            class="hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] transition-colors"
                        >
                            <td class="py-3 px-3 text-center font-mono dark:text-[#8A948E] text-[#737B71]">
                                {{ (pagination.current_page - 1) * pagination.per_page + index + 1 }}
                            </td>
                            <td class="py-3 px-3">
                                <div class="font-bold dark:text-[#F5F5F5] text-[#171B17]">
                                    {{ sub.respondent_name }}
                                </div>
                                <div class="text-[11px] dark:text-[#8A948E] text-[#737B71] flex items-center gap-1 mt-0.5">
                                    <Building2 class="w-3 h-3 shrink-0" />
                                    <span>{{ sub.organization }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-3">
                                <span :class="['px-2 py-0.5 rounded-full text-[11px] font-semibold border inline-block', getRoleBadge(sub.tester_role).class]">
                                    {{ getRoleBadge(sub.tester_role).label }}
                                </span>
                            </td>
                            <td class="py-3 px-3">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span v-for="dev in sub.devices" :key="dev.id" class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-slate-500/10 border border-slate-500/20 text-slate-700 dark:text-slate-300">
                                        {{ dev.device_type }}
                                    </span>
                                    <span class="text-[11px] dark:text-[#8A948E] text-[#737B71]">
                                        ({{ sub.browser || 'Browser' }})
                                    </span>
                                </div>
                            </td>
                            <td class="py-3 px-3 text-center">
                                <div class="font-bold text-xs dark:text-[#F5F5F5] text-[#171B17]">
                                    {{ sub.sus_score }}
                                </div>
                                <span :class="['px-1.5 py-0.5 rounded text-[10px] font-bold border inline-block mt-0.5', getSusGradeBadge(sub.sus_grade).class]">
                                    {{ sub.sus_grade }}
                                </span>
                            </td>
                            <td class="py-3 px-3">
                                <span :class="['px-2 py-0.5 rounded-full text-[11px] border inline-block', getGoLiveBadge(sub.go_live_recommendation).class]">
                                    {{ getGoLiveBadge(sub.go_live_recommendation).label }}
                                </span>
                            </td>
                            <td class="py-3 px-3 text-xs dark:text-[#8A948E] text-[#737B71] whitespace-nowrap">
                                {{ formatDate(sub.submitted_at) }}
                            </td>
                            <td class="py-3 px-3 text-right">
                                <div class="flex items-center justify-end gap-1.5">
                                    <!-- Detail Button -->
                                    <button
                                        type="button"
                                        @click="openDetailModal(sub)"
                                        class="h-8 w-8 rounded-lg border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                                        title="Lihat Rincian Jawaban Responden"
                                        aria-label="Lihat detail responden"
                                    >
                                        <Eye class="w-4 h-4 text-emerald-600 dark:text-[#00D084]" />
                                    </button>

                                    <!-- Single PDF Button -->
                                    <button
                                        v-if="can('uat.export')"
                                        type="button"
                                        @click="exportSinglePdf(sub.id)"
                                        class="h-8 w-8 rounded-lg border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                        title="Unduh Berkas Laporan PDF Responden"
                                        aria-label="Unduh PDF responden"
                                    >
                                        <FileText class="w-4 h-4 text-rose-600 dark:text-rose-400" />
                                    </button>

                                    <!-- Delete Button -->
                                    <button
                                        v-if="can('uat.delete')"
                                        type="button"
                                        @click="openDeleteModal(sub)"
                                        class="h-8 w-8 rounded-lg border border-rose-500/20 bg-rose-500/10 text-rose-600 hover:bg-rose-500/20 flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                        title="Hapus Rekaman Pengujian Ini"
                                        aria-label="Hapus pengujian"
                                    >
                                        <Trash2 class="w-4 h-4 text-rose-500" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Pagination Controls -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-2 text-xs dark:text-[#8A948E] text-[#737B71]">
                <div>
                    Menampilkan <span class="font-bold dark:text-[#F5F5F5] text-[#171B17]">{{ pagination.from }}</span>
                    sampai <span class="font-bold dark:text-[#F5F5F5] text-[#171B17]">{{ pagination.to }}</span>
                    dari total <span class="font-bold dark:text-[#F5F5F5] text-[#171B17]">{{ pagination.total }}</span> rekaman
                </div>

                <div class="flex items-center gap-1.5 self-end sm:self-auto">
                    <button
                        type="button"
                        :disabled="pagination.current_page <= 1 || isLoadingSubmissions"
                        @click="fetchSubmissions(pagination.current_page - 1)"
                        class="h-8 px-2.5 rounded-lg border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] disabled:opacity-40 disabled:cursor-not-allowed flex items-center gap-1 cursor-pointer transition-colors"
                        aria-label="Halaman sebelumnya"
                    >
                        <ChevronLeft class="w-4 h-4" />
                        <span>Sebelumnya</span>
                    </button>

                    <span class="px-3 py-1 font-bold dark:text-[#F5F5F5] text-[#171B17]">
                        {{ pagination.current_page }} / {{ pagination.last_page || 1 }}
                    </span>

                    <button
                        type="button"
                        :disabled="pagination.current_page >= pagination.last_page || isLoadingSubmissions"
                        @click="fetchSubmissions(pagination.current_page + 1)"
                        class="h-8 px-2.5 rounded-lg border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] disabled:opacity-40 disabled:cursor-not-allowed flex items-center gap-1 cursor-pointer transition-colors"
                        aria-label="Halaman selanjutnya"
                    >
                        <span>Selanjutnya</span>
                        <ChevronRight class="w-4 h-4" />
                    </button>
                </div>
            </div>
        </div>

        <!-- ==================================================== -->
        <!-- 5. MODAL DETAIL RESPONDEN LENGKAP                   -->
        <!-- ==================================================== -->
        <div
            v-if="isDetailModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-detail-title"
        >
            <!-- Backdrop -->
            <div class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity" @click="closeDetailModal"></div>

            <!-- Modal Panel -->
            <div class="relative w-full max-w-4xl max-h-[90vh] flex flex-col rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-2xl overflow-hidden z-10 animate-in fade-in zoom-in-95 duration-150">
                <!-- Modal Header -->
                <div class="p-5 border-b dark:border-[#1E2622] border-[#E0E4DD] flex items-start justify-between gap-4 shrink-0">
                    <div>
                        <div class="flex items-center gap-2 mb-1 flex-wrap">
                            <span class="text-[11px] font-mono font-bold px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border border-emerald-500/20">
                                RES-{{ selectedDetailSubmission?.id }}
                            </span>
                            <span v-if="selectedDetailSubmission" :class="['px-2 py-0.5 rounded-full text-[11px] font-bold border', getRoleBadge(selectedDetailSubmission.tester_role).class]">
                                {{ getRoleBadge(selectedDetailSubmission.tester_role).label }}
                            </span>
                            <span v-if="selectedDetailSubmission" :class="['px-2 py-0.5 rounded-full text-[11px] font-bold border', getGoLiveBadge(selectedDetailSubmission.go_live_recommendation).class]">
                                {{ getGoLiveBadge(selectedDetailSubmission.go_live_recommendation).label }}
                            </span>
                        </div>
                        <h2 id="modal-detail-title" class="text-lg font-black dark:text-[#F5F5F5] text-[#171B17]">
                            {{ selectedDetailSubmission?.respondent_name }}
                        </h2>
                        <div class="text-xs dark:text-[#8A948E] text-[#737B71] flex items-center gap-3 mt-1 flex-wrap">
                            <span class="flex items-center gap-1">
                                <Building2 class="w-3.5 h-3.5" />
                                {{ selectedDetailSubmission?.organization }}
                            </span>
                            <span class="flex items-center gap-1">
                                <Calendar class="w-3.5 h-3.5" />
                                {{ formatDate(selectedDetailSubmission?.submitted_at) }}
                            </span>
                            <span class="flex items-center gap-1">
                                <Globe class="w-3.5 h-3.5" />
                                {{ selectedDetailSubmission?.browser }}
                            </span>
                        </div>
                    </div>

                    <button
                        type="button"
                        @click="closeDetailModal"
                        class="min-w-[44px] min-h-[44px] rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#8A948E] text-[#737B71] hover:text-[#171B17] dark:hover:text-white flex items-center justify-center cursor-pointer transition-colors"
                        aria-label="Tutup jendela rincian"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Modal Sub-Navbar Tabs -->
                <div class="px-5 pt-3 border-b dark:border-[#1E2622] border-[#E0E4DD] flex items-center gap-2 bg-[#F9FAF8] dark:bg-[#181818] shrink-0">
                    <button
                        type="button"
                        @click="activeDetailTab = 'functional'"
                        class="pb-2.5 px-3 text-xs font-bold border-b-2 transition-colors cursor-pointer"
                        :class="activeDetailTab === 'functional'
                            ? 'border-[#00D084] text-[#00D084]'
                            : 'border-transparent dark:text-[#8A948E] text-[#737B71] hover:dark:text-white hover:text-black'"
                    >
                        Uji Fungsional ({{ selectedDetailExecutedCount }} Relevan<template v-if="selectedDetailBlockedCount > 0">, {{ selectedDetailBlockedCount }} N/A</template>)
                    </button>

                    <button
                        type="button"
                        @click="activeDetailTab = 'sus'"
                        class="pb-2.5 px-3 text-xs font-bold border-b-2 transition-colors cursor-pointer"
                        :class="activeDetailTab === 'sus'
                            ? 'border-[#00D084] text-[#00D084]'
                            : 'border-transparent dark:text-[#8A948E] text-[#737B71] hover:dark:text-white hover:text-black'"
                    >
                        Kuesioner SUS (10 Butir)
                    </button>

                    <button
                        type="button"
                        @click="activeDetailTab = 'feedback'"
                        class="pb-2.5 px-3 text-xs font-bold border-b-2 transition-colors cursor-pointer"
                        :class="activeDetailTab === 'feedback'
                            ? 'border-[#00D084] text-[#00D084]'
                            : 'border-transparent dark:text-[#8A948E] text-[#737B71] hover:dark:text-white hover:text-black'"
                    >
                        Temuan Teknis &amp; Saran
                    </button>
                </div>

                <!-- Modal Body Content -->
                <div class="p-5 overflow-y-auto space-y-4 flex-1">
                    <!-- TAB 1: 10 TEST CASES FUNGSIONAL -->
                    <div v-if="activeDetailTab === 'functional'" class="space-y-3">
                        <div class="p-3 rounded-xl bg-slate-500/10 border border-slate-500/20 text-xs flex flex-wrap items-center justify-between gap-2">
                            <span class="dark:text-[#8A948E] text-[#737B71]">
                                Ringkasan Hasil Uji ({{ selectedDetailExecutedCount }} Dieksekusi<template v-if="selectedDetailBlockedCount > 0"> &middot; {{ selectedDetailBlockedCount }} Out-of-Scope / N/A</template>):
                            </span>
                            <div class="flex flex-wrap items-center gap-2 font-bold">
                                <span class="text-emerald-600 dark:text-[#00D084]">{{ selectedDetailSubmission?.passed_count || 0 }} Lulus</span>
                                <span class="text-amber-600 dark:text-amber-400">{{ selectedDetailSubmission?.passed_with_notes_count || 0 }} Catatan</span>
                                <span class="text-rose-600 dark:text-rose-400">{{ selectedDetailSubmission?.failed_count || 0 }} Gagal</span>
                                <span class="text-slate-500 dark:text-slate-400">{{ selectedDetailBlockedCount }} Out-of-Scope / N/A</span>
                            </div>
                        </div>

                        <div class="space-y-2.5">
                            <div
                                v-for="(tcTitle, code) in resolvedTestCases"
                                :key="code"
                                class="p-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-[#F9FAF8] space-y-1.5"
                            >
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2 min-w-0">
                                        <span class="font-mono font-bold px-1.5 py-0.5 rounded text-[10px] bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border border-emerald-500/20 shrink-0">
                                            {{ code }}
                                        </span>
                                        <span class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17]">
                                            {{ tcTitle }}
                                        </span>
                                    </div>
                                    <span
                                        v-if="selectedDetailSubmission?.test_results?.find((r: any) => r.test_case_code === code)"
                                        :class="['px-2 py-0.5 rounded-full text-[11px] border font-bold shrink-0', getTestCaseResultBadge(selectedDetailSubmission.test_results.find((r: any) => r.test_case_code === code).result).class]"
                                    >
                                        {{ getTestCaseResultBadge(selectedDetailSubmission.test_results.find((r: any) => r.test_case_code === code).result).label }}
                                    </span>
                                    <span v-else class="text-[11px] text-slate-400">-</span>
                                </div>

                                <!-- Catatan Penguji per TC -->
                                <div
                                    v-if="selectedDetailSubmission?.test_results?.find((r: any) => r.test_case_code === code)?.notes"
                                    class="text-xs p-2 rounded-lg bg-amber-500/10 border border-amber-500/20 text-amber-800 dark:text-amber-200 mt-1"
                                >
                                    <span class="font-bold">Catatan Penguji:</span>
                                    {{ selectedDetailSubmission.test_results.find((r: any) => r.test_case_code === code).notes }}
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 2: SUS QUESTIONS & SCORES -->
                    <div v-else-if="activeDetailTab === 'sus'" class="space-y-4">
                        <div class="p-4 rounded-xl border border-sky-500/30 bg-sky-500/10 flex items-center justify-between">
                            <div>
                                <div class="text-xs font-bold uppercase tracking-wider text-sky-800 dark:text-sky-200">
                                    Total Skor SUS Terhitung
                                </div>
                                <div class="text-2xl font-black text-sky-700 dark:text-sky-300 mt-0.5">
                                    {{ selectedDetailSubmission?.sus_score }} / 100
                                </div>
                            </div>
                            <span :class="['px-3 py-1 rounded-full text-xs font-bold border', getSusGradeBadge(selectedDetailSubmission?.sus_grade).class]">
                                Grade: {{ selectedDetailSubmission?.sus_grade }}
                            </span>
                        </div>

                        <div class="space-y-2.5">
                            <div
                                v-for="(qText, qNum) in resolvedSusQuestions"
                                :key="qNum"
                                class="p-3 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-[#F9FAF8] flex items-center justify-between gap-4"
                            >
                                <div class="min-w-0 flex items-start gap-2">
                                    <span class="font-mono font-bold text-xs text-emerald-600 dark:text-[#00D084] shrink-0 mt-0.5">
                                        P{{ qNum }}.
                                    </span>
                                    <span class="text-xs dark:text-[#F5F5F5] text-[#171B17] leading-relaxed">
                                        {{ qText }}
                                    </span>
                                </div>

                                <div class="text-right shrink-0">
                                    <div class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17]">
                                        Nilai: {{ selectedDetailSubmission?.sus_responses?.find((s: any) => s.question_number === Number(qNum))?.answer ?? '-' }}
                                    </div>
                                    <div class="text-[10px] text-emerald-600 dark:text-[#00D084]">
                                        Kontribusi: {{ selectedDetailSubmission?.sus_responses?.find((s: any) => s.question_number === Number(qNum))?.contribution_score ?? 0 }}
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 3: FEEDBACK & TEMUAN TEKNIS -->
                    <div v-else-if="activeDetailTab === 'feedback'" class="space-y-4">
                        <!-- Go-Live Recommendation Box -->
                        <div class="p-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-[#F9FAF8] space-y-2">
                            <div class="text-xs font-bold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                                Rekomendasi Peluncuran Go-Live
                            </div>
                            <span :class="['px-3 py-1 rounded-full text-xs font-bold border inline-block', getGoLiveBadge(selectedDetailSubmission?.go_live_recommendation).class]">
                                {{ getGoLiveBadge(selectedDetailSubmission?.go_live_recommendation).label }}
                            </span>
                        </div>

                        <!-- Temuan Teknis / Bug -->
                        <div class="p-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-[#F9FAF8] space-y-2">
                            <div class="flex items-center gap-2">
                                <AlertCircle class="w-4 h-4 text-rose-500" />
                                <span class="text-xs font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                    Temuan Teknis &amp; Laporan Kendala (Bugs)
                                </span>
                            </div>
                            <p class="text-xs dark:text-[#F5F5F5] text-[#171B17] leading-relaxed whitespace-pre-wrap">
                                {{ selectedDetailSubmission?.technical_findings || 'Tidak ada catatan temuan teknis spesifik.' }}
                            </p>
                        </div>

                        <!-- Saran Pengembangan -->
                        <div class="p-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#181818] bg-[#F9FAF8] space-y-2">
                            <div class="flex items-center gap-2">
                                <MessageSquare class="w-4 h-4 text-sky-500" />
                                <span class="text-xs font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                    Saran &amp; Masukan Penyempurnaan Sistem
                                </span>
                            </div>
                            <p class="text-xs dark:text-[#F5F5F5] text-[#171B17] leading-relaxed whitespace-pre-wrap">
                                {{ selectedDetailSubmission?.development_feedback || 'Tidak ada catatan masukan tambahan.' }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="p-4 border-t dark:border-[#1E2622] border-[#E0E4DD] flex items-center justify-between shrink-0 bg-[#F9FAF8] dark:bg-[#181818]">
                    <button
                        type="button"
                        v-if="selectedDetailSubmission && can('uat.export')"
                        @click="exportSinglePdf(selectedDetailSubmission.id)"
                        class="h-9 px-3 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer"
                    >
                        <FileText class="w-4 h-4" />
                        <span>Unduh PDF Responden</span>
                    </button>

                    <button
                        type="button"
                        @click="closeDetailModal"
                        class="min-h-[44px] px-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] dark:bg-[#121614] bg-white text-xs font-semibold hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] transition-colors cursor-pointer"
                    >
                        Tutup
                    </button>
                </div>
            </div>
        </div>

        <!-- ==================================================== -->
        <!-- 6. MODAL KONFIRMASI HAPUS                           -->
        <!-- ==================================================== -->
        <div
            v-if="isDeleteModalOpen && can('uat.delete')"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-delete-title"
        >
            <div class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity" @click="closeDeleteModal"></div>

            <div class="relative w-full max-w-md p-6 rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-2xl z-10 space-y-4 animate-in fade-in zoom-in-95 duration-150">
                <div class="w-12 h-12 rounded-2xl bg-rose-500/10 border border-rose-500/20 text-rose-600 dark:text-rose-400 flex items-center justify-center">
                    <Trash2 class="w-6 h-6" />
                </div>

                <div class="space-y-1">
                    <h3 id="modal-delete-title" class="text-base font-bold dark:text-[#F5F5F5] text-[#171B17]">
                        Hapus Rekaman Pengujian UAT?
                    </h3>
                    <p class="text-xs dark:text-[#8A948E] text-[#737B71] leading-relaxed">
                        Data pengujian dari responden <strong class="dark:text-white text-black">{{ submissionToDelete?.respondent_name }}</strong> ({{ submissionToDelete?.organization }}) beserta seluruh relasi hasil uji fungsional dan instrumen SUS akan dihapus secara permanen dari basis data.
                    </p>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        type="button"
                        :disabled="isDeleting"
                        @click="closeDeleteModal"
                        class="min-h-[44px] px-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] text-xs font-semibold hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] transition-colors cursor-pointer disabled:opacity-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        :disabled="isDeleting"
                        @click="confirmDelete"
                        class="min-h-[44px] px-4 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-50"
                    >
                        <RefreshCw v-if="isDeleting" class="w-3.5 h-3.5 animate-spin" />
                        <span>{{ isDeleting ? 'Menghapus...' : 'Hapus Permanen' }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- ==================================================== -->
        <!-- 7. MODAL IMPORT GOOGLE FORM                         -->
        <!-- ==================================================== -->
        <div
            v-if="isImportModalOpen && can('uat.import')"
            class="fixed inset-0 z-50 flex items-center justify-center p-4"
            role="dialog"
            aria-modal="true"
            aria-labelledby="modal-import-title"
        >
            <div
                class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity"
                @click="closeImportModal"
            ></div>

            <div
                class="relative max-w-lg w-full rounded-2xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD] shadow-2xl p-6 space-y-5 z-10 animate-in fade-in zoom-in-95 duration-150"
            >
                <!-- Modal Header -->
                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <div class="w-8 h-8 rounded-lg bg-blue-500/10 border border-blue-500/20 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                                <Upload class="w-4 h-4" />
                            </div>
                            <h3 id="modal-import-title" class="text-base font-bold dark:text-[#F5F5F5] text-[#171B17]">
                                Import Hasil UAT dari Google Form
                            </h3>
                        </div>
                        <p class="text-xs dark:text-[#8A948E] text-[#737B71] leading-relaxed">
                            Mendukung unggahan berkas hasil tanggapan formulir pengujian Google Form berformat <strong>.csv</strong>, <strong>.xlsx</strong>, atau <strong>.xls</strong>.
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="closeImportModal"
                        :disabled="isUploading"
                        class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-lg text-[#737B71] dark:text-[#8A948E] hover:text-[#171B17] dark:hover:text-[#F5F5F5] hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] transition-colors disabled:opacity-50"
                        aria-label="Tutup modal"
                    >
                        <X class="w-5 h-5" />
                    </button>
                </div>

                <!-- STATE A: UPLOAD FORM -->
                <div v-if="!importSummary" class="space-y-4">
                    <!-- Dropzone -->
                    <div
                        @dragover.prevent="isDragging = true"
                        @dragleave.prevent="isDragging = false"
                        @drop.prevent="handleFileDrop"
                        @click="fileInputRef?.click()"
                        :class="[
                            'border-2 border-dashed rounded-2xl p-6 text-center cursor-pointer transition-all duration-200',
                            isDragging
                                ? 'border-blue-500 bg-blue-500/10'
                                : 'dark:border-[#1E2622] border-[#E0E4DD] hover:border-blue-500/60 dark:hover:border-blue-500/60 dark:bg-[#181818]/50 bg-[#F9FAF8]'
                        ]"
                    >
                        <input
                            ref="fileInputRef"
                            type="file"
                            accept=".csv, .xlsx, .xls, text/csv, application/vnd.openxmlformats-officedocument.spreadsheetml.sheet, application/vnd.ms-excel"
                            class="hidden"
                            @change="handleFileSelect"
                        />

                        <!-- File Not Selected -->
                        <div v-if="!selectedFile" class="space-y-2">
                            <div class="w-12 h-12 mx-auto rounded-xl bg-blue-500/10 border border-blue-500/20 text-blue-600 dark:text-blue-400 flex items-center justify-center">
                                <Upload class="w-6 h-6" />
                            </div>
                            <div class="space-y-0.5">
                                <p class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17]">
                                    Klik untuk memilih berkas atau seret dan lepas ke sini
                                </p>
                                <p class="text-[11px] dark:text-[#8A948E] text-[#737B71]">
                                    Mendukung format .csv, .xlsx, .xls (maksimal 10MB)
                                </p>
                            </div>
                        </div>

                        <!-- File Selected Preview -->
                        <div v-else class="flex items-center justify-between p-3 rounded-xl dark:bg-[#121614] bg-white border dark:border-[#1E2622] border-[#E0E4DD]" @click.stop>
                            <div class="flex items-center gap-3 min-w-0">
                                <div class="w-10 h-10 rounded-lg bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-[#00D084] flex items-center justify-center shrink-0">
                                    <FileSpreadsheet class="w-5 h-5" />
                                </div>
                                <div class="text-left min-w-0">
                                    <p class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] truncate">
                                        {{ selectedFile.name }}
                                    </p>
                                    <p class="text-[10px] dark:text-[#8A948E] text-[#737B71]">
                                        {{ formatFileSize(selectedFile.size) }}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="removeSelectedFile"
                                :disabled="isUploading"
                                class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-lg text-rose-500 hover:bg-rose-500/10 transition-colors disabled:opacity-50"
                                title="Hapus berkas terpilih"
                                aria-label="Hapus berkas"
                            >
                                <Trash2 class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <!-- Note / Guide Pill -->
                    <div class="p-3.5 rounded-xl bg-blue-500/10 border border-blue-500/20 text-blue-900 dark:text-blue-300 text-xs space-y-1.5">
                        <div class="flex items-center gap-2 font-bold">
                            <Info class="w-4 h-4 text-blue-600 dark:text-blue-400 shrink-0" />
                            <span>Deteksi Otomatis Google Form 1-Link 4-Peran Bercabang</span>
                        </div>
                        <p class="text-[11px] leading-relaxed dark:text-blue-200/80 text-blue-800">
                            Mendukung 32 kolom TC lintas 4 cabang peran (<strong>Publik 5 TC</strong>, <strong>Staff 8 TC</strong>, <strong>Admin 9 TC</strong>, <strong>Super Admin 10 TC</strong>) serta format legacy. Sel cabang yang dilewati otomatis dicatat sebagai <strong>Out-of-Scope / N/A</strong>, skor SUS (Bangor et al.) dihitung otomatis, lampiran tautan bukti screenshot opsional ikut direkam ke <strong>Temuan Teknis</strong>, dan deduplikasi diterapkan per kombinasi <strong>Nama + Instansi + Peran</strong>.
                        </p>
                    </div>

                    <!-- Error Alert -->
                    <div
                        v-if="uploadError"
                        class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs flex items-center gap-2"
                    >
                        <AlertCircle class="w-4 h-4 text-rose-500 shrink-0" />
                        <span class="leading-relaxed">{{ uploadError }}</span>
                    </div>

                    <!-- Modal Actions -->
                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            :disabled="isUploading"
                            @click="closeImportModal"
                            class="min-h-[44px] px-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] text-xs font-semibold hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] transition-colors cursor-pointer disabled:opacity-50"
                        >
                            Batal
                        </button>
                        <button
                            type="button"
                            :disabled="!selectedFile || isUploading"
                            @click="submitImport"
                            class="min-h-[44px] px-4 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-50 shadow-xs"
                        >
                            <RefreshCw v-if="isUploading" class="w-3.5 h-3.5 animate-spin" />
                            <Upload v-else class="w-3.5 h-3.5" />
                            <span>{{ isUploading ? 'Mengimpor...' : 'Mulai Import' }}</span>
                        </button>
                    </div>
                </div>

                <!-- STATE B: RESULT SUMMARY -->
                <div v-else class="space-y-4">
                    <div class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20 flex items-center gap-3">
                        <div class="w-10 h-10 rounded-xl bg-emerald-500/20 text-emerald-600 dark:text-[#00D084] flex items-center justify-center shrink-0">
                            <CheckCircle2 class="w-6 h-6" />
                        </div>
                        <div>
                            <h4 class="text-sm font-bold dark:text-[#F5F5F5] text-[#171B17]">
                                Proses Import Selesai
                            </h4>
                            <p class="text-xs dark:text-[#8A948E] text-[#737B71]">
                                Berkas tanggapan Google Form telah dianalisis dan disimpan ke basis data.
                            </p>
                        </div>
                    </div>

                    <!-- 3 Metric Cards -->
                    <div class="grid grid-cols-3 gap-2.5 text-center">
                        <div class="p-3 rounded-xl dark:bg-[#181818] bg-[#F9FAF8] border dark:border-[#1E2622] border-[#E0E4DD]">
                            <div class="text-[10px] font-semibold uppercase tracking-wider dark:text-[#8A948E] text-[#737B71]">
                                Total Baris
                            </div>
                            <div class="text-xl font-black font-display dark:text-[#F5F5F5] text-[#171B17] mt-0.5">
                                {{ importSummary.total_rows ?? 0 }}
                            </div>
                        </div>

                        <div class="p-3 rounded-xl dark:bg-[#181818] bg-[#F9FAF8] border border-emerald-500/30">
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-emerald-600 dark:text-[#00D084]">
                                Berhasil Diimpor
                            </div>
                            <div class="text-xl font-black font-display text-emerald-600 dark:text-[#00D084] mt-0.5">
                                {{ importSummary.imported_count ?? 0 }}
                            </div>
                        </div>

                        <div class="p-3 rounded-xl dark:bg-[#181818] bg-[#F9FAF8] border border-amber-500/30">
                            <div class="text-[10px] font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400">
                                Dilewati / Duplikat
                            </div>
                            <div class="text-xl font-black font-display text-amber-600 dark:text-amber-400 mt-0.5">
                                {{ importSummary.skipped_count ?? 0 }}
                            </div>
                        </div>
                    </div>

                    <!-- Error details if any -->
                    <div v-if="importSummary.errors && importSummary.errors.length > 0" class="space-y-1.5">
                        <div class="flex items-center gap-1.5 text-xs font-bold text-amber-600 dark:text-amber-400">
                            <AlertTriangle class="w-4 h-4" />
                            <span>Catatan Baris Dilewati ({{ importSummary.errors.length }})</span>
                        </div>
                        <div class="max-h-28 overflow-y-auto p-2.5 rounded-xl dark:bg-[#181818] bg-amber-50/50 border border-amber-500/20 text-[11px] text-amber-700 dark:text-amber-300 space-y-1 font-mono">
                            <div v-for="(err, idx) in importSummary.errors" :key="idx">
                                • {{ err }}
                            </div>
                        </div>
                    </div>

                    <!-- Summary Actions -->
                    <div class="flex items-center justify-end gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="openImportModal"
                            class="min-h-[44px] px-4 rounded-xl border dark:border-[#1E2622] border-[#E0E4DD] text-xs font-semibold hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] transition-colors cursor-pointer"
                        >
                            Import Berkas Lain
                        </button>
                        <button
                            type="button"
                            @click="finishImportAndRefresh"
                            class="min-h-[44px] px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold flex items-center gap-1.5 transition-colors cursor-pointer shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <Check class="w-4 h-4" />
                            <span>Lihat Hasil di Dashboard</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
