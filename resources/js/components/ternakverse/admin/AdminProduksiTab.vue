<script setup lang="ts">
import { ref, computed, inject, type Ref, watch, onMounted, onBeforeUnmount } from 'vue';
import {
    Package,
    Plus,
    Search,
    Edit2,
    Trash2,
    Download,
    RefreshCw,
    X,
    AlertTriangle,
    Lock,
    Info,
    ChevronLeft,
    ChevronRight,
    Filter,
} from 'lucide-vue-next';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';
import { getCsrfToken, refreshCsrfToken } from '../../../lib/csrf';

// -----------------------------------------------------------------------------
// TYPES & INTERFACES
// -----------------------------------------------------------------------------
export interface KecamatanRef {
    id: number;
    nama_kecamatan: string;
    kode_kecamatan?: string;
}

export interface DesaOption {
    id: number;
    nama_desa: string;
    kecamatan_id?: number;
    nama_kecamatan?: string | null;
    kecamatan?: KecamatanRef | null;
}

export interface KomoditasOption {
    id: number;
    kode: string;
    nama: string;
    kelompok?: string;
}

export interface KategoriProduksiOption {
    id: number;
    kode?: string;
    nama: string;
    satuan: string;
}

export interface ProduksiRecord {
    id: number;
    desa_id: number;
    komoditas_id: number;
    kategori_produksi_id: number;
    tahun: number;
    triwulan: number;
    jumlah_produksi: number | string;
    desa?: DesaOption | null;
    komoditas?: KomoditasOption | null;
    kategori_produksi?: KategoriProduksiOption | null;
    kategoriProduksi?: KategoriProduksiOption | null;
    updated_at?: string;
}

interface PaginatedProduksiResponse {
    data: ProduksiRecord[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface ProduksiSummary {
    daging: number;
    susu: number;
    telur: number;
    total_records: number;
}

interface ProduksiFormState {
    id?: number;
    desa_id: number | '';
    komoditas_id: number | '';
    kategori_produksi_id: number | '';
    tahun: number;
    triwulan: number;
    jumlah_produksi: number | string;
}

// -----------------------------------------------------------------------------
// EMITS & RBAC PERMISSIONS
// -----------------------------------------------------------------------------
const emit = defineEmits<{
    (e: 'showToast', msg: string): void;
}>();

const { can } = usePermissions();

const canView = computed<boolean>(() => can('production.view'));
const canCreate = computed<boolean>(() => can('production.create'));
const canUpdate = computed<boolean>(() => can('production.update'));
const canDelete = computed<boolean>(() => can('production.delete'));
const canExport = computed<boolean>(() => can('production.export'));
const isReadOnly = computed<boolean>(() => !canUpdate.value && !canDelete.value);

// -----------------------------------------------------------------------------
// STATE
// -----------------------------------------------------------------------------
const records = ref<ProduksiRecord[]>([]);
const isLoading = ref<boolean>(false);
const loadError = ref<string>('');

const currentPage = ref<number>(1);
const lastPage = ref<number>(1);
const totalRecords = ref<number>(0);
const pageFrom = ref<number | null>(null);
const pageTo = ref<number | null>(null);

const desaOptions = ref<DesaOption[]>([]);
const komoditasOptions = ref<KomoditasOption[]>([]);
const kategoriOptions = ref<KategoriProduksiOption[]>([]);
const isLoadingOptions = ref<boolean>(false);
const optionsLoadError = ref<string>('');

const searchQuery = ref<string>('');
const selectedKategoriFilter = ref<'all' | 'daging' | 'susu' | 'telur'>('all');
const selectedTahunFilter = ref<number | 'all'>('all');
const selectedTriwulanFilter = ref<'all' | 1 | 2 | 3 | 4>('all');
const serverSummary = ref<ProduksiSummary>({
    daging: 0,
    susu: 0,
    telur: 0,
    total_records: 0,
});

// Create / Edit Modal
const isFormModalOpen = ref<boolean>(false);
const isEditing = ref<boolean>(false);
const isSaving = ref<boolean>(false);
const formErrorSummary = ref<string>('');
const formFieldErrors = ref<Record<string, string[]>>({});
const currentYear = new Date().getFullYear();
const adminYears = inject<Ref<number[]> | null>('adminAvailableYears', null);
const availableTahunOptions = computed<number[]>(() => {
    const years = new Set([currentYear, ...(adminYears?.value ?? [])]);
    for (const record of records.value) years.add(Number(record.tahun));
    if (selectedTahunFilter.value !== 'all') years.add(selectedTahunFilter.value);
    return [...years].filter(year => Number.isInteger(year) && year >= 2020 && year <= 2100).sort((a, b) => a - b);
});

const form = ref<ProduksiFormState>({
    desa_id: '',
    komoditas_id: '',
    kategori_produksi_id: '',
    tahun: currentYear,
    triwulan: 1,
    jumlah_produksi: '',
});

// Delete Confirmation Modal
const isDeleteModalOpen = ref<boolean>(false);
const recordToDelete = ref<ProduksiRecord | null>(null);
const isDeleting = ref<boolean>(false);

// -----------------------------------------------------------------------------
// CSRF & HTTP CLIENT HELPER
// -----------------------------------------------------------------------------
async function csrfFetch(url: string, init: RequestInit = {}): Promise<Response> {
    const buildHeaders = (csrfToken: string): Record<string, string> => ({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...((init.headers as Record<string, string> | undefined) ?? {}),
        'X-CSRF-TOKEN': csrfToken,
    });

    let response = await fetch(url, {
        ...init,
        credentials: 'include',
        headers: buildHeaders(getCsrfToken()),
    });

    if (response.status === 419) {
        const freshToken = await refreshCsrfToken();
        if (freshToken) {
            response = await fetch(url, {
                ...init,
                credentials: 'include',
                headers: buildHeaders(freshToken),
            });
        }
    }

    return response;
}

function notify(message: string): void {
    emit('showToast', message);
}

// -----------------------------------------------------------------------------
// HELPERS
// -----------------------------------------------------------------------------
function getKategori(record: ProduksiRecord | null | undefined): KategoriProduksiOption | null {
    if (!record) {
        return null;
    }
    return record.kategori_produksi ?? record.kategoriProduksi ?? null;
}

function formatNumber(val: number | string): string {
    const num = Number(val);
    if (!Number.isFinite(num)) {
        return '0';
    }
    return num.toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    });
}

function getKategoriBadgeClass(nama: string | undefined): string {
    const normalized = (nama ?? '').toLowerCase();
    if (normalized.includes('daging')) {
        return 'bg-rose-500/10 text-rose-600 dark:text-rose-400 border-rose-500/20';
    }
    if (normalized.includes('susu')) {
        return 'bg-sky-500/10 text-sky-600 dark:text-sky-400 border-sky-500/20';
    }
    if (normalized.includes('telur')) {
        return 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/20';
    }
    return 'bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border-emerald-500/20';
}

function getFieldError(field: string): string {
    const errs = formFieldErrors.value[field];
    return Array.isArray(errs) && errs.length > 0 ? errs[0] : '';
}

function formatDesaLabel(desa: DesaOption): string {
    const kec = desa.kecamatan?.nama_kecamatan ?? desa.nama_kecamatan;
    return kec ? `${desa.nama_desa} — Kec. ${kec}` : desa.nama_desa;
}

function hydrateFallbackOptionsFromRecords(rows: ProduksiRecord[]): void {
    if (desaOptions.value.length === 0) {
        const desaMap = new Map<number, DesaOption>();
        for (const row of rows) {
            if (row.desa && !desaMap.has(row.desa.id)) {
                desaMap.set(row.desa.id, row.desa);
            }
        }
        if (desaMap.size > 0) {
            desaOptions.value = Array.from(desaMap.values());
        }
    }

    if (komoditasOptions.value.length === 0) {
        const komMap = new Map<number, KomoditasOption>();
        for (const row of rows) {
            if (row.komoditas && !komMap.has(row.komoditas.id)) {
                komMap.set(row.komoditas.id, row.komoditas);
            }
        }
        if (komMap.size > 0) {
            komoditasOptions.value = Array.from(komMap.values());
        }
    }

    if (kategoriOptions.value.length === 0) {
        const katMap = new Map<number, KategoriProduksiOption>();
        for (const row of rows) {
            const kat = getKategori(row);
            if (kat && !katMap.has(kat.id)) {
                katMap.set(kat.id, kat);
            }
        }
        if (katMap.size > 0) {
            kategoriOptions.value = Array.from(katMap.values());
        }
    }
}

// -----------------------------------------------------------------------------
// DATA FETCHING
// -----------------------------------------------------------------------------
const selectedKategoriId = computed<number | null>(() => {
    if (selectedKategoriFilter.value === 'all') {
        return null;
    }
    const match = kategoriOptions.value.find((k) =>
        k.nama.toLowerCase().includes(selectedKategoriFilter.value)
    );
    return match ? match.id : null;
});

const telurUnit = computed<string>(() => {
    const match = kategoriOptions.value.find((k) => k.nama.toLowerCase().includes('telur'));
    return match?.satuan || 'kg';
});

let fetchSequence = 0;
let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;

async function fetchProduksi(page: number = 1): Promise<void> {
    if (!canView.value) {
        return;
    }

    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }

    const requestSeq = ++fetchSequence;
    isLoading.value = true;
    loadError.value = '';
    try {
        const params = new URLSearchParams();
        params.set('page', String(page));
        if (selectedKategoriId.value !== null) {
            params.set('kategori_produksi_id', String(selectedKategoriId.value));
        }
        if (selectedTahunFilter.value !== 'all') {
            params.set('tahun', String(selectedTahunFilter.value));
        }
        if (selectedTriwulanFilter.value !== 'all') {
            params.set('triwulan', String(selectedTriwulanFilter.value));
        }
        const trimmedSearch = searchQuery.value.trim();
        if (trimmedSearch !== '') {
            params.set('search', trimmedSearch);
        }

        const response = await csrfFetch(`/api/v1/internal/admin/produksi?${params.toString()}`, {
            method: 'GET',
        });

        if (requestSeq !== fetchSequence) {
            return;
        }

        if (response.status === 403) {
            loadError.value = 'Anda tidak memiliki izin (production.view) untuk mengakses data produksi.';
            records.value = [];
            serverSummary.value = { daging: 0, susu: 0, telur: 0, total_records: 0 };
            return;
        }

        if (!response.ok) {
            const errPayload = await response.json().catch(() => null);
            if (requestSeq !== fetchSequence) {
                return;
            }
            throw new Error(errPayload?.message || `Gagal memuat data produksi (HTTP ${response.status}).`);
        }

        const payload = await response.json();
        if (requestSeq !== fetchSequence) {
            return;
        }

        const paginated: PaginatedProduksiResponse =
            Array.isArray(payload?.data)
                ? (payload as PaginatedProduksiResponse)
                : ((payload?.data ?? {}) as PaginatedProduksiResponse);

        records.value = Array.isArray(paginated.data) ? paginated.data : [];
        currentPage.value = Number(paginated.current_page) || page;
        lastPage.value = Number(paginated.last_page) || 1;
        totalRecords.value = Number(paginated.total) || records.value.length;
        pageFrom.value = paginated.from ?? (records.value.length > 0 ? 1 : null);
        pageTo.value = paginated.to ?? (records.value.length > 0 ? records.value.length : null);

        const rawSummary = payload?.summary;
        if (rawSummary && typeof rawSummary === 'object') {
            serverSummary.value = {
                daging: Number(rawSummary.daging) || 0,
                susu: Number(rawSummary.susu) || 0,
                telur: Number(rawSummary.telur) || 0,
                total_records: Number(rawSummary.total_records) || totalRecords.value,
            };
        } else {
            serverSummary.value = {
                daging: 0,
                susu: 0,
                telur: 0,
                total_records: totalRecords.value,
            };
        }

        hydrateFallbackOptionsFromRecords(records.value);
    } catch (err: unknown) {
        if (requestSeq !== fetchSequence) {
            return;
        }
        loadError.value = err instanceof Error ? err.message : 'Gagal memuat data produksi ternak.';
    } finally {
        if (requestSeq === fetchSequence) {
            isLoading.value = false;
        }
    }
}

async function fetchOptions(): Promise<void> {
    if (!canView.value) {
        return;
    }

    isLoadingOptions.value = true;
    optionsLoadError.value = '';
    try {
        const response = await csrfFetch('/api/v1/internal/admin/produksi/options', {
            method: 'GET',
        });

        if (!response.ok) {
            throw new Error(`Opsi referensi produksi tidak tersedia (HTTP ${response.status}).`);
        }

        const payload = await response.json();
        const source = payload?.desa || payload?.komoditas || payload?.kategori_produksi
            ? payload
            : (payload?.data ?? {});

        if (Array.isArray(source.desa)) {
            desaOptions.value = source.desa;
        }
        if (Array.isArray(source.komoditas)) {
            komoditasOptions.value = source.komoditas;
        }
        if (Array.isArray(source.kategori_produksi)) {
            kategoriOptions.value = source.kategori_produksi;
        }
    } catch (err: unknown) {
        optionsLoadError.value =
            err instanceof Error
                ? err.message
                : 'Gagal memuat daftar opsi desa/komoditas/kategori produksi.';
    } finally {
        isLoadingOptions.value = false;
    }
}

async function refreshAll(): Promise<void> {
    await Promise.all([fetchProduksi(currentPage.value), fetchOptions()]);
}

// -----------------------------------------------------------------------------
// FILTERING & KPI SUMMARY
// -----------------------------------------------------------------------------
const filteredRecords = computed<ProduksiRecord[]>(() => records.value);

// -----------------------------------------------------------------------------
// BIOLOGICAL COMPATIBILITY HINTS (MODAL)
// -----------------------------------------------------------------------------
const selectedKategoriOption = computed<KategoriProduksiOption | null>(() => {
    if (form.value.kategori_produksi_id === '') {
        return null;
    }
    return kategoriOptions.value.find((k) => k.id === Number(form.value.kategori_produksi_id)) ?? null;
});

const selectedKomoditasOption = computed<KomoditasOption | null>(() => {
    if (form.value.komoditas_id === '') {
        return null;
    }
    return komoditasOptions.value.find((k) => k.id === Number(form.value.komoditas_id)) ?? null;
});

const biologicalHint = computed<string>(() => {
    const katNama = (selectedKategoriOption.value?.nama ?? '').toUpperCase().trim();
    if (katNama === 'SUSU') {
        return 'Kompatibilitas Susu: hanya berlaku untuk Sapi Perah, Kambing / Kambing Perah, dan Domba.';
    }
    if (katNama === 'TELUR') {
        return 'Kompatibilitas Telur: hanya berlaku untuk Ayam Petelur / Layer (AYAM_TELUR).';
    }
    if (katNama === 'DAGING') {
        return 'Kompatibilitas Daging: berlaku untuk Sapi Potong, Sapi Perah, Kambing, Domba, Ayam Broiler/Potong, dan Ayam Petelur.';
    }
    return 'Panduan Biologis: Susu → Sapi Perah / Kambing / Kambing Perah / Domba; Telur → Ayam Petelur / Layer; Daging → Ruminansia & Unggas.';
});

const biologicalWarning = computed<string>(() => {
    const katNama = (selectedKategoriOption.value?.nama ?? '').toUpperCase().trim();
    const kom = selectedKomoditasOption.value;
    if (!katNama || !kom) {
        return '';
    }

    const kode = (kom.kode ?? '').toUpperCase().trim();
    const nama = (kom.nama ?? '').toLowerCase();

    if (katNama === 'SUSU') {
        const validCodes = ['SAPI_PERAH', 'KAMBING', 'KAMBING_PERAH', 'DOMBA'];
        const isMatch =
            validCodes.includes(kode) ||
            nama.includes('sapi perah') ||
            nama.includes('kambing') ||
            nama.includes('domba');
        if (!isMatch) {
            return `Peringatan: "${kom.nama}" umumnya tidak kompatibel dengan kategori Susu. Server akan memvalidasi aturan biologis.`;
        }
    }

    if (katNama === 'TELUR') {
        const isMatch =
            kode === 'AYAM_TELUR' ||
            kode === 'AYAM_LAYER' ||
            nama.includes('petelur') ||
            nama.includes('layer');
        if (!isMatch) {
            return `Peringatan: "${kom.nama}" umumnya tidak kompatibel dengan kategori Telur (khusus Ayam Petelur/Layer).`;
        }
    }

    return '';
});

// -----------------------------------------------------------------------------
// CRUD HANDLERS
// -----------------------------------------------------------------------------
function resetFormErrors(): void {
    formErrorSummary.value = '';
    formFieldErrors.value = {};
}

function openCreateModal(): void {
    if (!canCreate.value) {
        notify('Anda tidak memiliki izin (production.create) untuk menambah data produksi.');
        return;
    }

    isEditing.value = false;
    resetFormErrors();
    form.value = {
        desa_id: desaOptions.value[0]?.id ?? '',
        komoditas_id: komoditasOptions.value[0]?.id ?? '',
        kategori_produksi_id: kategoriOptions.value[0]?.id ?? '',
        tahun: currentYear,
        triwulan: Math.min(4, Math.max(1, Math.ceil((new Date().getMonth() + 1) / 3))),
        jumlah_produksi: '',
    };
    isFormModalOpen.value = true;
}

function openEditModal(record: ProduksiRecord): void {
    if (!canUpdate.value) {
        notify('Anda tidak memiliki izin (production.update) untuk mengubah data produksi.');
        return;
    }

    isEditing.value = true;
    resetFormErrors();
    form.value = {
        id: record.id,
        desa_id: record.desa_id,
        komoditas_id: record.komoditas_id,
        kategori_produksi_id: record.kategori_produksi_id,
        tahun: Number(record.tahun),
        triwulan: Number(record.triwulan),
        jumlah_produksi: Number(record.jumlah_produksi),
    };
    isFormModalOpen.value = true;
}

function closeFormModal(): void {
    isFormModalOpen.value = false;
    resetFormErrors();
}

async function saveProduksi(): Promise<void> {
    if (isEditing.value && !canUpdate.value) {
        notify('Anda tidak memiliki izin untuk memperbarui data produksi.');
        return;
    }
    if (!isEditing.value && !canCreate.value) {
        notify('Anda tidak memiliki izin untuk menambah data produksi.');
        return;
    }

    resetFormErrors();

    const payload = {
        desa_id: Number(form.value.desa_id),
        komoditas_id: Number(form.value.komoditas_id),
        kategori_produksi_id: Number(form.value.kategori_produksi_id),
        tahun: Number(form.value.tahun),
        triwulan: Number(form.value.triwulan),
        jumlah_produksi: Number(form.value.jumlah_produksi),
    };

    if (!payload.desa_id || !payload.komoditas_id || !payload.kategori_produksi_id) {
        formErrorSummary.value = 'Desa, Kategori Produksi, dan Komoditas wajib dipilih.';
        return;
    }

    if (Number.isNaN(payload.jumlah_produksi) || payload.jumlah_produksi < 0) {
        formErrorSummary.value = 'Jumlah produksi harus berupa angka non-negatif (>= 0).';
        return;
    }

    isSaving.value = true;
    try {
        const url =
            isEditing.value && form.value.id
                ? `/api/v1/internal/admin/produksi/${form.value.id}`
                : '/api/v1/internal/admin/produksi';
        const method = isEditing.value ? 'PUT' : 'POST';

        const response = await csrfFetch(url, {
            method,
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify(payload),
        });

        const resData = await response.json().catch(() => ({}));

        if (response.status === 422) {
            const errors = (resData?.errors ?? {}) as Record<string, string[]>;
            formFieldErrors.value = errors;
            const firstFieldMsg = Object.values(errors).flat()[0];
            formErrorSummary.value =
                firstFieldMsg || resData?.message || 'Validasi gagal. Periksa kembali isian formulir.';
            return;
        }

        if (!response.ok) {
            throw new Error(resData?.message || 'Gagal menyimpan catatan produksi ternak.');
        }

        isFormModalOpen.value = false;
        notify(
            resData?.message ||
                (isEditing.value
                    ? 'Catatan hasil produksi berhasil diperbarui.'
                    : 'Catatan hasil produksi berhasil disimpan.')
        );
        await fetchProduksi(currentPage.value);
    } catch (err: unknown) {
        const message = err instanceof Error ? err.message : 'Gagal menyimpan data produksi.';
        formErrorSummary.value = message;
        notify(message);
    } finally {
        isSaving.value = false;
    }
}

function confirmDelete(record: ProduksiRecord): void {
    if (!canDelete.value) {
        notify('Anda tidak memiliki izin (production.delete) untuk menghapus data produksi.');
        return;
    }
    recordToDelete.value = record;
    isDeleteModalOpen.value = true;
}

async function executeDelete(): Promise<void> {
    if (!canDelete.value || !recordToDelete.value) {
        return;
    }

    isDeleting.value = true;
    try {
        const response = await csrfFetch(`/api/v1/internal/admin/produksi/${recordToDelete.value.id}`, {
            method: 'DELETE',
        });

        const resData = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(resData?.message || 'Gagal menghapus catatan produksi.');
        }

        isDeleteModalOpen.value = false;
        recordToDelete.value = null;
        notify(resData?.message || 'Catatan hasil produksi berhasil dihapus.');

        const targetPage =
            records.value.length === 1 && currentPage.value > 1
                ? currentPage.value - 1
                : currentPage.value;
        await fetchProduksi(targetPage);
    } catch (err: unknown) {
        const message = err instanceof Error ? err.message : 'Gagal menghapus catatan produksi.';
        notify(message);
    } finally {
        isDeleting.value = false;
    }
}

// -----------------------------------------------------------------------------
// CSV EXPORT WITH FORMULA INJECTION SANITIZATION (UTF-8 BOM)
// -----------------------------------------------------------------------------
function sanitizeCsvCell(value: unknown): string {
    const raw = value === null || value === undefined ? '' : String(value);
    const trimmedLeading = raw.replace(/^\s+/, '');
    const neutralized = /^[=+\-@\t\r]/.test(trimmedLeading) ? `'${raw}` : raw;
    const escaped = neutralized.replace(/"/g, '""');
    return `"${escaped}"`;
}

function exportCsv(): void {
    if (!canExport.value) {
        notify('Anda tidak memiliki izin (production.export) untuk mengekspor CSV.');
        return;
    }

    if (filteredRecords.value.length === 0) {
        notify('Tidak ada baris data produksi yang tampil untuk diekspor.');
        return;
    }

    const headers = [
        'ID',
        'Desa',
        'Kecamatan',
        'Komoditas',
        'Kode Komoditas',
        'Kategori Produksi',
        'Tahun',
        'Triwulan',
        'Jumlah Produksi',
        'Satuan',
    ];

    const rows = filteredRecords.value.map((item) => {
        const kat = getKategori(item);
        return [
            item.id,
            item.desa?.nama_desa ?? '-',
            item.desa?.kecamatan?.nama_kecamatan ?? '-',
            item.komoditas?.nama ?? '-',
            item.komoditas?.kode ?? '-',
            kat?.nama ?? '-',
            item.tahun,
            `TW ${item.triwulan}`,
            Number(item.jumlah_produksi) || 0,
            kat?.satuan ?? '-',
        ].map(sanitizeCsvCell);
    });

    const csvBody = [headers.map(sanitizeCsvCell).join(','), ...rows.map((r) => r.join(','))].join('\r\n');
    const bomCsv = `\uFEFF${csvBody}`;

    const blob = new Blob([bomCsv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = `produksi-ternak-banyumas-hal-${currentPage.value}.csv`;
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);

    notify(`Berhasil mengekspor ${filteredRecords.value.length} baris data produksi ke CSV.`);
}

// -----------------------------------------------------------------------------
// PAGINATION
// -----------------------------------------------------------------------------
function clearPendingSearchDebounce(): void {
    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }
}

function goToPage(page: number): void {
    if (page < 1 || page > lastPage.value || page === currentPage.value || isLoading.value) {
        return;
    }
    clearPendingSearchDebounce();
    void fetchProduksi(page);
}

// -----------------------------------------------------------------------------
// LIFECYCLE & FILTER WATCHERS
// -----------------------------------------------------------------------------
watch(selectedKategoriFilter, () => {
    clearPendingSearchDebounce();
    currentPage.value = 1;
    void fetchProduksi(1);
});

watch([selectedTahunFilter, selectedTriwulanFilter], () => {
    clearPendingSearchDebounce();
    currentPage.value = 1;
    void fetchProduksi(1);
});

watch(kategoriOptions, () => {
    if (selectedKategoriFilter.value !== 'all' && selectedKategoriId.value !== null) {
        currentPage.value = 1;
        void fetchProduksi(1);
    }
});

watch(searchQuery, () => {
    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
    }
    searchDebounceTimer = setTimeout(() => {
        searchDebounceTimer = null;
        currentPage.value = 1;
        void fetchProduksi(1);
    }, 300);
});

onMounted(async () => {
    if (!canView.value) {
        return;
    }
    await Promise.all([fetchOptions(), fetchProduksi(1)]);
    if (selectedKategoriFilter.value !== 'all' && selectedKategoriId.value !== null) {
        await fetchProduksi(1);
    }
});

onBeforeUnmount(() => {
    if (searchDebounceTimer !== null) {
        clearTimeout(searchDebounceTimer);
        searchDebounceTimer = null;
    }
});
</script>

<template>
    <div class="w-full space-y-5">
        <!-- LOCKED STATE: production.view == false -->
        <div
            v-if="!canView"
            class="rounded-2xl border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#111111] p-10 text-center space-y-3 shadow-xs"
        >
            <div class="w-12 h-12 mx-auto rounded-2xl bg-rose-500/10 border border-rose-500/20 text-rose-500 flex items-center justify-center">
                <Lock class="w-6 h-6" />
            </div>
            <h2 class="font-display font-bold text-lg text-[#171B17] dark:text-[#F5F5F5]">
                Akses Dibatasi
            </h2>
            <p class="text-xs text-[#737B71] dark:text-[#858585] max-w-md mx-auto leading-relaxed">
                Akses Dibatasi — Anda tidak memiliki izin melihat data produksi komoditas
                (<span class="font-mono text-[#171B17] dark:text-[#F5F5F5]">production.view</span>).
                Hubungi Super Admin untuk penyesuaian hak akses RBAC.
            </p>
        </div>

        <!-- MAIN CONTENT: production.view == true -->
        <template v-else>
            <!-- Header & Action Buttons -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <div class="text-xs font-semibold text-[#6E776D] dark:text-[#858585] mb-1">
                        Beranda &gt; Operasional Data &gt; Produksi Komoditas
                    </div>
                    <h1 class="font-display font-extrabold text-2xl tracking-tight text-[#171B17] dark:text-[#F5F5F5] flex items-center gap-2.5">
                        <Package class="w-6 h-6 text-[#00D084]" />
                        <span>Manajemen Produksi Komoditas Ternak</span>
                    </h1>
                    <p class="text-xs text-[#6E776D] dark:text-[#858585] mt-0.5">
                        Pencatatan produksi Daging (kg), Susu (liter), dan Telur ({{ telurUnit }}) per desa dan triwulan dengan validasi kompatibilitas biologis.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                    <button
                        type="button"
                        @click="refreshAll"
                        :disabled="isLoading"
                        class="h-9 px-3 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#111111] hover:bg-[#F4F5F2] dark:hover:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5] text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors disabled:opacity-50"
                        title="Muat ulang data produksi"
                    >
                        <RefreshCw class="w-3.5 h-3.5" :class="isLoading ? 'animate-spin text-[#00D084]' : ''" />
                        <span>Muat Ulang</span>
                    </button>

                    <button
                        v-if="canExport"
                        type="button"
                        @click="exportCsv"
                        :disabled="filteredRecords.length === 0"
                        class="h-9 px-3.5 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#111111] hover:border-[#00D084] text-[#171B17] dark:text-[#F5F5F5] text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                    >
                        <Download class="w-3.5 h-3.5 text-[#00D084]" />
                        <span>Ekspor CSV</span>
                    </button>

                    <button
                        v-if="canCreate"
                        type="button"
                        @click="openCreateModal"
                        class="h-9 px-4 rounded-lg bg-[#00D084] hover:bg-[#00F0A0] text-[#062117] text-xs font-bold inline-flex items-center gap-1.5 shadow-xs cursor-pointer transition-colors"
                    >
                        <Plus class="w-4 h-4 stroke-[2.5]" />
                        <span>Tambah Data Produksi</span>
                    </button>
                </div>
            </div>

            <!-- Summary KPI Strip (Visible Rows) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="p-4 rounded-xl bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] shadow-xs">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]">
                        Total Catatan
                    </div>
                    <div class="mt-1 font-display font-extrabold text-xl text-[#171B17] dark:text-[#F5F5F5]">
                        {{ totalRecords.toLocaleString('id-ID') }}
                    </div>
                    <div class="text-[11px] text-[#737B71] dark:text-[#858585] mt-0.5">
                        Menampilkan {{ filteredRecords.length }} baris terfilter
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] shadow-xs">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-rose-600 dark:text-rose-400">
                        Daging (Total Terfilter)
                    </div>
                    <div class="mt-1 font-display font-extrabold text-xl text-[#171B17] dark:text-[#F5F5F5]">
                        {{ formatNumber(serverSummary.daging) }}
                        <span class="text-xs font-medium text-[#737B71] dark:text-[#858585]">kg</span>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] shadow-xs">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-sky-600 dark:text-sky-400">
                        Susu (Total Terfilter)
                    </div>
                    <div class="mt-1 font-display font-extrabold text-xl text-[#171B17] dark:text-[#F5F5F5]">
                        {{ formatNumber(serverSummary.susu) }}
                        <span class="text-xs font-medium text-[#737B71] dark:text-[#858585]">liter</span>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] shadow-xs">
                    <div class="text-[11px] font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400">
                        Telur (Total Terfilter)
                    </div>
                    <div class="mt-1 font-display font-extrabold text-xl text-[#171B17] dark:text-[#F5F5F5]">
                        {{ formatNumber(serverSummary.telur) }}
                        <span class="text-xs font-medium text-[#737B71] dark:text-[#858585]">{{ telurUnit }}</span>
                    </div>
                </div>
            </div>

            <!-- Options Fallback Notice -->
            <div
                v-if="optionsLoadError"
                class="flex items-center justify-between gap-3 p-3 rounded-xl bg-amber-500/10 border border-amber-500/25 text-xs text-amber-700 dark:text-amber-300"
            >
                <div class="flex items-center gap-2">
                    <AlertTriangle class="w-4 h-4 shrink-0" />
                    <span>{{ optionsLoadError }} Opsi formulir menggunakan data cadangan yang tersedia.</span>
                </div>
                <button
                    type="button"
                    @click="fetchOptions"
                    :disabled="isLoadingOptions"
                    class="px-2.5 py-1 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 font-semibold cursor-pointer shrink-0"
                >
                    Coba Lagi
                </button>
            </div>

            <!-- Table Container -->
            <div class="rounded-xl border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#111111] overflow-hidden shadow-xs">
                <!-- Controls Bar -->
                <div class="p-3.5 border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#141414] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="relative flex-1 max-w-md">
                        <Search class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[#737B71] dark:text-[#858585] pointer-events-none" />
                        <input
                            v-model="searchQuery"
                            type="text"
                            placeholder="Cari desa, kecamatan, komoditas, atau kategori..."
                            class="w-full h-9 pl-9 pr-8 rounded-lg text-xs bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] placeholder-[#737B71] dark:placeholder-[#858585] focus:outline-none focus:border-[#00D084]"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#737B71] hover:text-rose-500 cursor-pointer"
                            aria-label="Hapus pencarian"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <Filter class="w-3.5 h-3.5 text-[#737B71] dark:text-[#858585] shrink-0" />
                        <select
                            v-model="selectedTahunFilter"
                            aria-label="Filter Tahun Produksi"
                            class="h-9 px-2.5 rounded-lg text-xs font-semibold bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084] cursor-pointer"
                        >
                            <option value="all">Semua Tahun</option>
                            <option v-for="yr in availableTahunOptions" :key="yr" :value="yr">
                                {{ yr }}
                            </option>
                        </select>
                        <select
                            v-model="selectedTriwulanFilter"
                            aria-label="Filter Triwulan Produksi"
                            class="h-9 px-2.5 rounded-lg text-xs font-semibold bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084] cursor-pointer"
                        >
                            <option value="all">Semua TW</option>
                            <option :value="1">TW 1</option>
                            <option :value="2">TW 2</option>
                            <option :value="3">TW 3</option>
                            <option :value="4">TW 4</option>
                        </select>
                        <div class="inline-flex rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] p-0.5 text-xs">
                            <button
                                v-for="tab in (['all', 'daging', 'susu', 'telur'] as const)"
                                :key="tab"
                                type="button"
                                @click="selectedKategoriFilter = tab"
                                class="px-2.5 py-1 rounded-md font-semibold capitalize cursor-pointer transition-colors"
                                :class="
                                    selectedKategoriFilter === tab
                                        ? 'bg-[#00D084] text-[#062117]'
                                        : 'text-[#737B71] dark:text-[#858585] hover:text-[#171B17] dark:hover:text-[#F5F5F5]'
                                "
                            >
                                {{ tab === 'all' ? 'Semua' : tab }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Error State -->
                <div v-if="loadError" class="p-8 text-center space-y-2">
                    <AlertTriangle class="w-6 h-6 text-rose-500 mx-auto" />
                    <p class="text-xs font-semibold text-rose-600 dark:text-rose-400">{{ loadError }}</p>
                    <button
                        type="button"
                        @click="fetchProduksi(currentPage)"
                        class="h-8 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] cursor-pointer"
                    >
                        Muat Ulang
                    </button>
                </div>

                <!-- Loading State -->
                <div v-else-if="isLoading && records.length === 0" class="p-10 text-center text-xs text-[#737B71] dark:text-[#858585]">
                    Memuat data produksi komoditas...
                </div>

                <!-- Data Table -->
                <div v-else class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-[#F4F5F2] dark:bg-[#181818] text-[#737B71] dark:text-[#858585] font-semibold uppercase tracking-wider border-b border-[#E0E4DD] dark:border-[#1E1E1E]">
                            <tr>
                                <th class="py-3 px-4">Desa / Kecamatan</th>
                                <th class="py-3 px-4">Komoditas</th>
                                <th class="py-3 px-4">Kategori</th>
                                <th class="py-3 px-4 text-center">Periode</th>
                                <th class="py-3 px-4 text-right">Jumlah Produksi</th>
                                <th class="py-3 px-4 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E0E4DD] dark:divide-[#1E1E1E]">
                            <tr
                                v-for="item in filteredRecords"
                                :key="item.id"
                                class="hover:bg-[#EDEFEB] dark:hover:bg-[#1A201A] transition-colors"
                            >
                                <td class="py-3 px-4">
                                    <div class="font-bold text-[#171B17] dark:text-[#F5F5F5]">
                                        {{ item.desa?.nama_desa ?? `Desa #${item.desa_id}` }}
                                    </div>
                                    <div class="text-[11px] text-[#737B71] dark:text-[#858585]">
                                        Kec. {{ item.desa?.kecamatan?.nama_kecamatan ?? '-' }}
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">
                                        {{ item.komoditas?.nama ?? `Komoditas #${item.komoditas_id}` }}
                                    </div>
                                    <div class="text-[10px] font-mono text-[#737B71] dark:text-[#858585]">
                                        {{ item.komoditas?.kode ?? '-' }}
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <span
                                        class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold border"
                                        :class="getKategoriBadgeClass(getKategori(item)?.nama)"
                                    >
                                        {{ getKategori(item)?.nama ?? `Kategori #${item.kategori_produksi_id}` }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-center font-mono text-[#171B17] dark:text-[#F5F5F5]">
                                    {{ item.tahun }} · TW {{ item.triwulan }}
                                </td>
                                <td class="py-3 px-4 text-right font-mono font-bold text-emerald-600 dark:text-[#00D084]">
                                    {{ formatNumber(item.jumlah_produksi) }}
                                    <span class="text-[11px] font-normal text-[#737B71] dark:text-[#858585]">
                                        {{ getKategori(item)?.satuan ?? '' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <span
                                        v-if="isReadOnly"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold bg-[#F4F5F2] dark:bg-[#181818] text-[#737B71] dark:text-[#858585] border border-[#E0E4DD] dark:border-[#1E1E1E]"
                                    >
                                        Read-Only
                                    </span>
                                    <div v-else class="inline-flex items-center justify-end gap-1.5">
                                        <button
                                            v-if="canUpdate"
                                            type="button"
                                            @click="openEditModal(item)"
                                            class="h-7 px-2.5 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#181818] hover:bg-[#EDEFEB] dark:hover:bg-[#202820] text-[#171B17] dark:text-[#F5F5F5] text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors"
                                            title="Ubah catatan produksi"
                                        >
                                            <Edit2 class="w-3 h-3 text-[#00D084]" />
                                            <span>Edit</span>
                                        </button>
                                        <button
                                            v-if="canDelete"
                                            type="button"
                                            @click="confirmDelete(item)"
                                            class="h-7 px-2.5 rounded-lg border border-rose-200 dark:border-rose-500/30 bg-rose-50 dark:bg-rose-500/10 hover:bg-rose-100 dark:hover:bg-rose-500/20 text-rose-600 dark:text-rose-400 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer transition-colors"
                                            title="Hapus catatan produksi"
                                        >
                                            <Trash2 class="w-3 h-3" />
                                            <span>Hapus</span>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                            <tr v-if="filteredRecords.length === 0">
                                <td colspan="6" class="py-10 text-center text-[#737B71] dark:text-[#858585]">
                                    Tidak ada data produksi ternak yang sesuai filter.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <div class="px-4 py-3 border-t border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#141414] flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-[#737B71] dark:text-[#858585]">
                    <div>
                        Menampilkan
                        <span class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">{{ pageFrom ?? 0 }}</span>–<span class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">{{ pageTo ?? 0 }}</span>
                        dari
                        <span class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">{{ totalRecords.toLocaleString('id-ID') }}</span>
                        catatan
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="goToPage(currentPage - 1)"
                            :disabled="currentPage <= 1 || isLoading"
                            class="h-8 px-2.5 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5] inline-flex items-center gap-1 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            <ChevronLeft class="w-3.5 h-3.5" />
                            <span>Prev</span>
                        </button>
                        <span class="px-2.5 font-mono font-semibold text-[#171B17] dark:text-[#F5F5F5]">
                            {{ currentPage }} / {{ lastPage }}
                        </span>
                        <button
                            type="button"
                            @click="goToPage(currentPage + 1)"
                            :disabled="currentPage >= lastPage || isLoading"
                            class="h-8 px-2.5 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5] inline-flex items-center gap-1 cursor-pointer disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            <span>Next</span>
                            <ChevronRight class="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>
            </div>
        </template>

        <!-- =================================================================== -->
        <!-- MODAL FORM: TAMBAH / EDIT PRODUKSI TERNAK                           -->
        <!-- =================================================================== -->
        <div
            v-if="isFormModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
        >
            <div class="relative w-full max-w-lg rounded-2xl bg-white dark:bg-[#141414] border border-[#E0E4DD] dark:border-[#1E1E1E] shadow-2xl p-6 space-y-5 max-h-[90vh] overflow-y-auto">
                <div class="flex items-center justify-between pb-3 border-b border-[#E0E4DD] dark:border-[#1E1E1E]">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-lg bg-emerald-500/10 text-[#00D084] flex items-center justify-center">
                            <Package class="w-4 h-4" />
                        </div>
                        <div>
                            <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">
                                {{ isEditing ? 'Ubah Data Produksi Ternak' : 'Tambah Data Produksi Ternak' }}
                            </h3>
                            <p class="text-[11px] text-[#737B71] dark:text-[#858585]">
                                Catat hasil produksi per desa, komoditas, kategori, dan triwulan
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="closeFormModal"
                        class="w-7 h-7 rounded-lg text-[#737B71] dark:text-[#858585] hover:text-[#171B17] dark:hover:text-[#F5F5F5] flex items-center justify-center cursor-pointer"
                        aria-label="Tutup modal produksi"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Backend 422 / Form Error Summary -->
                <div
                    v-if="formErrorSummary"
                    class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/25 text-xs text-rose-600 dark:text-rose-400 flex items-start gap-2"
                >
                    <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5" />
                    <div class="space-y-1">
                        <div class="font-semibold">{{ formErrorSummary }}</div>
                        <ul
                            v-if="Object.keys(formFieldErrors).length > 1"
                            class="list-disc pl-4 text-[11px] space-y-0.5"
                        >
                            <li v-for="(msgs, field) in formFieldErrors" :key="field">
                                {{ msgs[0] }}
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Biological Compatibility Hint -->
                <div class="p-3 rounded-xl bg-emerald-500/5 dark:bg-[#00D084]/5 border border-emerald-500/20 text-[11px] text-[#171B17] dark:text-[#D5DBD5] flex items-start gap-2">
                    <Info class="w-4 h-4 text-emerald-600 dark:text-[#00D084] shrink-0 mt-0.5" />
                    <span>{{ biologicalHint }}</span>
                </div>

                <!-- Live Compatibility Warning -->
                <div
                    v-if="biologicalWarning"
                    class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/25 text-[11px] text-amber-700 dark:text-amber-300 flex items-start gap-2"
                >
                    <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5" />
                    <span>{{ biologicalWarning }}</span>
                </div>

                <div class="space-y-4 text-xs">
                    <!-- Desa -->
                    <div>
                        <label class="block font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                            Desa / Wilayah <span class="text-rose-500">*</span>
                        </label>
                        <select
                            v-model="form.desa_id"
                            class="w-full h-10 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#293129] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084]"
                        >
                            <option value="" disabled>Pilih Desa...</option>
                            <option v-for="d in desaOptions" :key="d.id" :value="d.id">
                                {{ formatDesaLabel(d) }}
                            </option>
                        </select>
                        <p v-if="getFieldError('desa_id')" class="mt-1 text-[11px] text-rose-500">
                            {{ getFieldError('desa_id') }}
                        </p>
                    </div>

                    <!-- Kategori Produksi & Komoditas -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                                Kategori Produksi <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.kategori_produksi_id"
                                class="w-full h-10 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#293129] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084]"
                            >
                                <option value="" disabled>Pilih Kategori...</option>
                                <option v-for="k in kategoriOptions" :key="k.id" :value="k.id">
                                    {{ k.nama }} ({{ k.satuan }})
                                </option>
                            </select>
                            <p v-if="getFieldError('kategori_produksi_id')" class="mt-1 text-[11px] text-rose-500">
                                {{ getFieldError('kategori_produksi_id') }}
                            </p>
                        </div>

                        <div>
                            <label class="block font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                                Komoditas Ternak <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model="form.komoditas_id"
                                class="w-full h-10 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#293129] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084]"
                            >
                                <option value="" disabled>Pilih Komoditas...</option>
                                <option v-for="c in komoditasOptions" :key="c.id" :value="c.id">
                                    {{ c.nama }} ({{ c.kode }})
                                </option>
                            </select>
                            <p v-if="getFieldError('komoditas_id')" class="mt-1 text-[11px] text-rose-500">
                                {{ getFieldError('komoditas_id') }}
                            </p>
                        </div>
                    </div>

                    <!-- Tahun & Triwulan -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                                Tahun <span class="text-rose-500">*</span>
                            </label>
                            <input
                                v-model.number="form.tahun"
                                type="number"
                                min="2020"
                                max="2035"
                                class="w-full h-10 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#293129] text-[#171B17] dark:text-[#F5F5F5] font-mono focus:outline-none focus:border-[#00D084]"
                            />
                            <p v-if="getFieldError('tahun')" class="mt-1 text-[11px] text-rose-500">
                                {{ getFieldError('tahun') }}
                            </p>
                        </div>

                        <div>
                            <label class="block font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                                Triwulan <span class="text-rose-500">*</span>
                            </label>
                            <select
                                v-model.number="form.triwulan"
                                class="w-full h-10 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#293129] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084]"
                            >
                                <option :value="1">Triwulan 1 (Jan–Mar)</option>
                                <option :value="2">Triwulan 2 (Apr–Jun)</option>
                                <option :value="3">Triwulan 3 (Jul–Sep)</option>
                                <option :value="4">Triwulan 4 (Okt–Des)</option>
                            </select>
                            <p v-if="getFieldError('triwulan')" class="mt-1 text-[11px] text-rose-500">
                                {{ getFieldError('triwulan') }}
                            </p>
                        </div>
                    </div>

                    <!-- Jumlah Produksi -->
                    <div>
                        <label class="block font-semibold text-[#171B17] dark:text-[#F5F5F5] mb-1">
                            Jumlah Produksi <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                v-model="form.jumlah_produksi"
                                type="number"
                                step="0.01"
                                min="0"
                                placeholder="0.00"
                                class="w-full h-10 px-3 pr-16 rounded-lg bg-[#F4F5F2] dark:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#293129] text-[#171B17] dark:text-[#F5F5F5] font-mono font-bold focus:outline-none focus:border-[#00D084]"
                            />
                            <span class="absolute right-3 top-1/2 -translate-y-1/2 text-xs font-bold text-[#737B71] dark:text-[#858585]">
                                {{ selectedKategoriOption?.satuan ?? 'unit' }}
                            </span>
                        </div>
                        <p v-if="getFieldError('jumlah_produksi')" class="mt-1 text-[11px] text-rose-500">
                            {{ getFieldError('jumlah_produksi') }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-[#E0E4DD] dark:border-[#1E1E1E]">
                    <button
                        type="button"
                        @click="closeFormModal"
                        class="h-9 px-4 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5] text-xs font-semibold hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="saveProduksi"
                        :disabled="isSaving"
                        class="h-9 px-4 rounded-lg bg-[#00D084] hover:bg-[#00F0A0] text-[#062117] text-xs font-bold cursor-pointer transition-colors disabled:opacity-50"
                    >
                        {{ isSaving ? 'Menyimpan...' : isEditing ? 'Simpan Perubahan' : 'Simpan Produksi' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- =================================================================== -->
        <!-- MODAL KONFIRMASI HAPUS CATATAN PRODUKSI                             -->
        <!-- =================================================================== -->
        <div
            v-if="isDeleteModalOpen"
            class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
        >
            <div class="relative w-full max-w-sm rounded-2xl bg-white dark:bg-[#141414] border border-rose-200 dark:border-rose-500/20 shadow-2xl p-6 space-y-4">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-rose-500/10 text-rose-500 flex items-center justify-center shrink-0">
                        <AlertTriangle class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">
                            Hapus Data Produksi?
                        </h3>
                        <p class="text-xs text-[#737B71] dark:text-[#858585]">
                            {{ recordToDelete?.desa?.nama_desa ?? `ID #${recordToDelete?.id}` }} ·
                            {{ recordToDelete?.komoditas?.nama ?? '-' }}
                        </p>
                    </div>
                </div>

                <p class="text-xs text-[#737B71] dark:text-[#858585] leading-relaxed">
                    Catatan produksi
                    <span class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">
                        {{ getKategori(recordToDelete)?.nama ?? 'Komoditas' }}
                    </span>
                    sebesar
                    <span class="font-mono font-bold text-rose-600 dark:text-rose-400">
                        {{ formatNumber(recordToDelete?.jumlah_produksi ?? 0) }} {{ getKategori(recordToDelete)?.satuan ?? '' }}
                    </span>
                    ({{ recordToDelete?.tahun }} TW {{ recordToDelete?.triwulan }}) akan dihapus permanen.
                </p>

                <div class="flex items-center justify-end gap-2.5 pt-2">
                    <button
                        type="button"
                        @click="isDeleteModalOpen = false; recordToDelete = null"
                        class="h-9 px-4 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5] text-xs font-semibold hover:bg-[#EDEFEB] dark:hover:bg-[#1E1E1E] cursor-pointer"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        @click="executeDelete"
                        :disabled="isDeleting"
                        class="h-9 px-4 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer transition-colors disabled:opacity-50"
                    >
                        {{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Data' }}
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
