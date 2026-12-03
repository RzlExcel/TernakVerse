import { ref, computed, watch, onMounted, type Ref, type ComputedRef } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { KECAMATAN_LIST, type KecamatanData } from '../../../data/banyumasData';
import { getCsrfToken, refreshCsrfToken } from '../../../lib/csrf';
import { usePermissions } from '../usePermissions';
import type { User } from '../../../types/auth';

export type KecamatanDataSource = Ref<KecamatanData[]> | ComputedRef<KecamatanData[]> | (() => KecamatanData[]);

export type AdminTab =
    | 'dashboard'
    | 'data'
    | 'create'
    | 'produksi'
    | 'ews'
    | 'rph'
    | 'laporan'
    | 'profile'
    | 'rbac'
    | 'master_data'
    | 'maintenance'
    | 'governance'
    | 'uat'
    | 'users'
    | 'puskeswan_cs';

const VALID_ADMIN_TABS: ReadonlySet<string> = new Set<AdminTab>([
    'dashboard',
    'data',
    'create',
    'produksi',
    'ews',
    'rph',
    'laporan',
    'profile',
    'rbac',
    'master_data',
    'maintenance',
    'governance',
    'uat',
    'users',
    'puskeswan_cs',
]);

function resolveInitialAdminTab(): AdminTab {
    if (typeof window === 'undefined') {
        return 'dashboard';
    }
    const rawTab = new URLSearchParams(window.location.search).get('tab')?.trim().toLowerCase();
    if (!rawTab || rawTab === 'webgis') {
        return 'dashboard';
    }
    if (rawTab === 'maintenance') {
        return 'governance';
    }
    return VALID_ADMIN_TABS.has(rawTab) ? (rawTab as AdminTab) : 'dashboard';
}

export interface AuditLogItem {
    id: number;
    user: string;
    action: 'UPDATE' | 'INSERT' | 'DELETE' | 'CALCULATE' | 'EXPORT' | 'BROADCAST';
    table: string;
    detail: string;
    time: string;
    status: 'SUCCESS' | 'WARNING';
}

export interface RphFacility {
    id: number;
    nama: string;
    kecamatan: string;
    pengelola: string;
    kapasitas: number;
    jenis: string;
    status: 'Aktif Operasional' | 'Pemeliharaan Terjadwal';
    lat: number;
    lng: number;
    tipe?: 'RPH' | 'Puskeswan' | 'Pasar Hewan';
    alamat_lengkap?: string;
    hari_pasaran?: string;
    wilayah_binaan?: string;
}

export interface AdminFormData {
    nama: string;
    kode_kec: string;
    zona: 'bahaya' | 'waspada' | 'aman';
    kategori_utama: string;
    sapi_potong: number;
    sapi_perah: number;
    kambing: number;
    kambing_perah?: number;
    domba: number;
    ayam_broiler: number;
    ayam_petelur?: number;
    susu_liter: number;
    daging_sapi: number;
    pmk: number;
    lsd: number;
    poskeswan: number;
    luas_hmt_ha?: number;
    catatan: string;
    tahun?: number;
    triwulan?: number;
}

export interface EwsParameters {
    jendelaHari: number;
    ambangKuningMin?: number;
    ambangKuningMaks: number;
    ambangMerahMin: number;
}

export interface ActiveFilters {
    category: string;
    zona: string;
    wabah: string;
    poskeswan: string;
    minPopulasi: number;
}

export interface AdminProfileSettings {
    nama: string;
    nip: string;
    nomorTelepon?: string;
    role: string;
    email: string;
    unitKerja: string;
    instansi: string;
    statusAkun: string;
    notifEwsEmail: boolean;
    notifWhatsappDarurat: boolean;
    autoSyncGeoportal: boolean;
}

interface PetaKecamatanFeatureProperties {
    kode_kecamatan?: string;
    kdcpum?: string;
    nama_kecamatan?: string;
    wadmkc?: string;
    tahun?: number | string;
    kasus_tahun?: number | string;
    total_populasi?: number;
    produksi_daging_kg?: number;
    produksi_susu_liter?: number;
    produksi_telur_butir?: number;
    status_zonasi_ews?: string;
    status_zonasi?: string;
    populasi?: {
        sapi_potong?: number;
        sapi_perah?: number;
        kambing?: number;
        domba?: number;
        ayam_potong?: number;
        ayam_telur?: number;
        ayam_petelur?: number;
        total?: number;
    };
    produksi?: {
        daging_kg?: number;
        daging_sapi?: number;
        daging_ayam?: number;
        daging_kambing?: number;
        daging_domba?: number;
        susu_liter?: number;
        susu_sapi?: number;
        susu_kambing?: number;
        susu_domba?: number;
        telur_butir?: number;
        telur_ayam?: number;
        total?: number;
    };
    kesehatan_hewan?: {
        kasus_pmk?: number;
        kasus_lsd?: number;
        total_kasus?: number;
        kasus_aktif?: number;
        kasus_tahun?: number | string;
    };
}

interface PetaKecamatanFeature {
    properties?: PetaKecamatanFeatureProperties;
}

function normalizeKecamatanCode(value?: string | null): string {
    return String(value ?? '').replace(/\D/g, '');
}

function normalizeKecamatanName(value?: string | null): string {
    return String(value ?? '')
        .toLowerCase()
        .replace(/^kecamatan\s+/i, '')
        .replace(/[^a-z0-9]/g, '');
}

function normalizeZonaStatus(status: string | undefined, fallback: KecamatanData['zona']): KecamatanData['zona'] {
    const normalized = String(status ?? '').toLowerCase().trim();
    if (normalized === 'bahaya' || normalized === 'merah') return 'bahaya';
    if (normalized === 'waspada' || normalized === 'kuning') return 'waspada';
    if (normalized === 'aman' || normalized === 'hijau') return 'aman';
    return fallback;
}

function toFiniteNumber(value: unknown, fallback: number): number {
    const parsed = Number(value);
    return Number.isFinite(parsed) ? parsed : fallback;
}

function escapeSpreadsheetCell(val: string | number | null | undefined, isExcel: boolean): string {
    if (val === null || val === undefined) return '';
    let s = String(val);
    if (isExcel) {
        s = s.replace(/[\t\r\n]+/g, ' ');
    }
    if (/^[=+\-@\t\r\n]/.test(s.trimStart())) {
        s = `'${s}`;
    }
    if (isExcel) return s;
    if (s.includes(',') || s.includes('"') || s.includes('\n') || s.includes('\r')) {
        return `"${s.replace(/"/g, '""')}"`;
    }
    return s;
}

export function useAdminPortal(customKecamatanSource?: KecamatanDataSource) {
    // ----------------------------------------------------
    // IDENTITAS AUTENTIKASI AKTIF (INERTIA PROPS)
    // ----------------------------------------------------
    const page = usePage();
    const { can, canAny } = usePermissions();
    const authUser = computed<User | null>(() => {
        const props = page?.props as { auth?: { user?: User | null } } | undefined;
        return props?.auth?.user ?? null;
    });

    const actorLabel = computed(() => {
        const u = authUser.value;
        if (!u) return 'Petugas Sistem';
        const role = (u.role || '').toLowerCase();
        const roleTitle =
            role === 'superadmin' || u.is_superadmin
                ? 'Super Admin'
                : role === 'staff' || role === 'stakeholder' || u.is_staff || u.is_stakeholder
                  ? 'Staff Dinas'
                  : 'Admin Dinas';
        return `${u.nama || u.name || 'Pengguna'} (${roleTitle})`;
    });

    // ----------------------------------------------------
    // NAVIGASI TAB & RESPONSIVE DRAWER / SIDEBAR STATE
    // ----------------------------------------------------
    const currentTab = ref<AdminTab>(resolveInitialAdminTab());
    const isMobileMenuOpen = ref(false);
    const isSidebarCollapsed = ref(false);

    // State Analitik & Periode (Sinkron dengan konteks portal)
    const selectedTahun = ref<number>(2026);
    const selectedTriwulan = ref<string>('TW2');
    const selectedMetric = ref<string>('sapi_potong');
    const activeKategori = ref<'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas'>('Populasi');
    const selectedKecamatanId = ref<string | null>(null);
    const mapEngine = ref<'leaflet' | 'svg'>('leaflet');

    function selectTab(tab: AdminTab): void {
        currentTab.value = tab;
        isMobileMenuOpen.value = false;
    }

    // ----------------------------------------------------
    // MASTER DATA 27 KECAMATAN BANYUMAS
    // ----------------------------------------------------
    const kecamatanList = ref<KecamatanData[]>([...KECAMATAN_LIST]);
    const dataVersion = ref<number>(0);
    const dynamicSource = ref<KecamatanDataSource | null>(
        customKecamatanSource ?? null
    ) as Ref<KecamatanDataSource | null>;

    function setKecamatanSource(source: KecamatanDataSource): void {
        dynamicSource.value = source;
    }

    function resolveSourceList(): KecamatanData[] {
        if (!dynamicSource.value) {
            return kecamatanList.value;
        }
        const src = dynamicSource.value;
        if (typeof src === 'function') {
            return src();
        }
        return src.value;
    }

    const activeYearFilter = ref<number | 'all'>(2026);
    const yearGeoFeatures = ref<PetaKecamatanFeature[] | null>(null);
    const yearGeoMetadata = ref<{ tahun?: number | string } | null>(null);
    const isFetchingYearGeo = ref(false);
    let yearFetchSequence = 0;

    function handleYearFilter(year: number | 'all'): void {
        activeYearFilter.value = year;
    }

    async function fetchKecamatanByYear(year: number | 'all'): Promise<void> {
        const requestSeq = ++yearFetchSequence;
        isFetchingYearGeo.value = true;
        try {
            const response = await fetch(
                `/api/v1/internal/peta/kabupaten?tahun=${encodeURIComponent(String(year))}`,
                {
                    method: 'GET',
                    credentials: 'include',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                }
            );

            if (!response.ok) {
                if (requestSeq === yearFetchSequence) {
                    yearGeoFeatures.value = null;
                    yearGeoMetadata.value = null;
                }
                return;
            }

            const payload = await response.json();
            if (requestSeq !== yearFetchSequence) {
                return;
            }

            if (Array.isArray(payload?.features) && payload.features.length > 0) {
                yearGeoFeatures.value = payload.features as PetaKecamatanFeature[];
                yearGeoMetadata.value = payload?.metadata ?? null;
            } else {
                yearGeoFeatures.value = null;
                yearGeoMetadata.value = null;
            }
        } catch {
            if (requestSeq === yearFetchSequence) {
                yearGeoFeatures.value = null;
                yearGeoMetadata.value = null;
            }
        } finally {
            if (requestSeq === yearFetchSequence) {
                isFetchingYearGeo.value = false;
            }
        }
    }

    watch([activeYearFilter, dataVersion], ([year]) => {
        void fetchKecamatanByYear(year);
    });

    onMounted(() => {
        void fetchKecamatanByYear(activeYearFilter.value);
    });

    const activeKecamatanList = computed<KecamatanData[]>(() => {
        const base = kecamatanList.value;
        const features = yearGeoFeatures.value;
        if (!features || features.length === 0) {
            return base;
        }

        const byCode = new Map<string, PetaKecamatanFeatureProperties>();
        const byName = new Map<string, PetaKecamatanFeatureProperties>();

        for (const feature of features) {
            const props = feature.properties;
            if (!props) continue;
            const code = normalizeKecamatanCode(props.kode_kecamatan ?? props.kdcpum);
            const name = normalizeKecamatanName(props.nama_kecamatan ?? props.wadmkc);
            if (code) byCode.set(code, props);
            if (name) byName.set(name, props);
        }

        return base.map((k): KecamatanData => {
            const props =
                byCode.get(normalizeKecamatanCode(k.kode_kec)) ??
                byName.get(normalizeKecamatanName(k.nama));
            if (!props) {
                return k;
            }

            const pop = props.populasi;
            const prod = props.produksi;
            const keswan = props.kesehatan_hewan;

            const sapiPotong = toFiniteNumber(pop?.sapi_potong, k.sapi_potong);
            const sapiPerah = toFiniteNumber(pop?.sapi_perah, k.sapi_perah);
            const kambing = toFiniteNumber(pop?.kambing, k.kambing);
            const domba = toFiniteNumber(pop?.domba, k.domba);
            const ayamPotong = toFiniteNumber(pop?.ayam_potong, k.ayam_potong);
            const ayamPetelur = toFiniteNumber(pop?.ayam_telur ?? pop?.ayam_petelur, k.ayam_petelur);
            const populasiTotal = toFiniteNumber(
                pop?.total ?? props.total_populasi,
                sapiPotong + sapiPerah + kambing + domba + ayamPotong + ayamPetelur
            );

            const dagingSapi = toFiniteNumber(prod?.daging_sapi, k.daging_sapi);
            const dagingAyam = toFiniteNumber(prod?.daging_ayam, k.daging_ayam);
            const dagingKambing = toFiniteNumber(prod?.daging_kambing, k.daging_kambing);
            const dagingDomba = toFiniteNumber(prod?.daging_domba, k.daging_domba);
            const susuSapi = toFiniteNumber(prod?.susu_sapi, k.susu_sapi);
            const susuKambing = toFiniteNumber(prod?.susu_kambing, k.susu_kambing);
            const susuDomba = toFiniteNumber(prod?.susu_domba, k.susu_domba);
            const susuLiter = toFiniteNumber(
                prod?.susu_liter ?? props.produksi_susu_liter,
                k.susu_liter ?? susuSapi + susuKambing + susuDomba
            );
            const telurAyam = toFiniteNumber(
                prod?.telur_ayam ?? prod?.telur_butir ?? props.produksi_telur_butir,
                k.telur_ayam
            );
            const dagingTotal = toFiniteNumber(
                prod?.daging_kg ?? props.produksi_daging_kg,
                dagingSapi + dagingAyam + dagingKambing + dagingDomba
            );
            const produksiTotal = toFiniteNumber(
                prod?.total,
                dagingTotal + susuLiter + telurAyam
            );

            const pmk = toFiniteNumber(keswan?.kasus_pmk, k.pmk);
            const lsd = toFiniteNumber(keswan?.kasus_lsd, k.lsd);
            const kasusTotal = toFiniteNumber(keswan?.total_kasus ?? keswan?.kasus_aktif, pmk + lsd);
            const rawYear = Number(props.kasus_tahun ?? keswan?.kasus_tahun ?? props.tahun ?? yearGeoMetadata.value?.tahun);

            return {
                ...k,
                zona: normalizeZonaStatus(props.status_zonasi_ews ?? props.status_zonasi, k.zona),
                sapi_potong: sapiPotong,
                sapi_perah: sapiPerah,
                kambing,
                domba,
                ayam_potong: ayamPotong,
                ayam_petelur: ayamPetelur,
                ayam_broiler: ayamPotong,
                ayam_layer: ayamPetelur,
                populasi_total: populasiTotal,
                daging_sapi: dagingSapi,
                daging_ayam: dagingAyam,
                daging_kambing: dagingKambing,
                daging_domba: dagingDomba,
                susu_sapi: susuSapi,
                susu_kambing: susuKambing,
                susu_domba: susuDomba,
                susu_liter: susuLiter,
                telur_ayam: telurAyam,
                produksi_total: produksiTotal,
                pmk,
                lsd,
                kasus_total: kasusTotal,
                kasus_tahun: Number.isFinite(rawYear) && rawYear > 2000 ? rawYear : (k.kasus_tahun ?? 2026),
                tahun: activeYearFilter.value === 'all' ? undefined : activeYearFilter.value,
            };
        });
    });

    if (!customKecamatanSource) {
        setKecamatanSource(activeKecamatanList);
    }

    // Search & Modal di Dashboard
    const searchQueryDashboard = ref('');
    const isImportModalOpen = ref(false);

    // ----------------------------------------------------
    // AUDIT TRAIL LOG FEED (PRD FR-SYS-01)
    // ----------------------------------------------------
    const auditLogs = ref<AuditLogItem[]>([
        { id: 1, user: 'Administrator Sistem', action: 'UPDATE', table: 'populasi_ternak', detail: 'Sinkronisasi populasi Sapi Potong Sumbang (+120 ekor)', time: '2 menit lalu', status: 'SUCCESS' },
        { id: 2, user: 'Petugas Medik Veteriner', action: 'INSERT', table: 'kasus_penyakit', detail: 'Pencatatan vaksinasi PMK Baturraden 850 dosis', time: '18 menit lalu', status: 'SUCCESS' },
        { id: 3, user: 'Sistem Sinkron', action: 'CALCULATE', table: 'zona_snapshot_kecamatan', detail: 'Kalkulasi zonasi EWS 27 kecamatan: 14 Merah, 7 Kuning, 6 Aman', time: '1 jam lalu', status: 'SUCCESS' },
        { id: 4, user: 'Administrator Sistem', action: 'EXPORT', table: 'laporan_periodik', detail: 'Generate Laporan Excel Rekapitulasi Triwulan II 2026', time: '3 jam lalu', status: 'SUCCESS' },
    ]);

    // ----------------------------------------------------
    // TOAST NOTIFIKASI & HELPER SINKRONISASI API
    // ----------------------------------------------------
    const toastMsg = ref<string | null>(null);
    function showToast(msg: string): void {
        toastMsg.value = msg;
        setTimeout(() => {
            toastMsg.value = null;
        }, 4000);
    }

    function parseTriwulanNumber(tw: string | number | undefined): number {
        const parsed = typeof tw === 'number' ? tw : parseInt(String(tw ?? '').replace(/\D/g, ''), 10);
        if (parsed >= 1 && parsed <= 4) {
            return parsed;
        }
        return Math.ceil((new Date().getMonth() + 1) / 3);
    }

    function normalizeKodeKec(kode?: string | null): string {
        return String(kode ?? '').replace(/\./g, '').trim().toLowerCase();
    }

    function normalizeNamaKec(nama?: string | null): string {
        return String(nama ?? '')
            .toLowerCase()
            .replace(/^kecamatan\s+/i, '')
            .replace(/\s+/g, '')
            .trim();
    }

    function mapZonaFromServer(status?: string | null): 'bahaya' | 'waspada' | 'aman' {
        const normalized = String(status ?? '').toUpperCase().trim();
        if (normalized === 'MERAH' || normalized === 'BAHAYA') return 'bahaya';
        if (normalized === 'KUNING' || normalized === 'WASPADA') return 'waspada';
        return 'aman';
    }

    async function fetchWithCsrf(url: string, options: RequestInit = {}): Promise<Response> {
        const execute = (token: string) =>
            fetch(url, {
                ...options,
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                    'X-CSRF-TOKEN': token,
                    ...(options.headers || {}),
                },
            });

        let response = await execute(getCsrfToken());
        if (response.status === 419) {
            response = await execute(await refreshCsrfToken());
        }
        return response;
    }

    // ----------------------------------------------------
    // TABLE LIST VIEW & MULTI-CRITERIA FILTER STATE
    // ----------------------------------------------------
    const searchQuery = ref('');
    const selectedCategoryFilter = ref('semua');
    const selectedZonaFilter = ref('semua');
    const selectedWabahFilter = ref('semua');
    const selectedPoskeswanFilter = ref('semua');
    const minPopulasiFilter = ref(0);

    const isFilterDropdownOpen = ref(false);
    const isExportDropdownOpen = ref(false);
    const isFilterModalOpen = ref(false);
    const isExportModalOpen = ref(false);

    const selectedRowIds = ref<string[]>([]);
    const rowsPerPage = ref<number>(10);
    const currentPage = ref<number>(1);

    const activeFilters = computed<ActiveFilters>(() => ({
        category: selectedCategoryFilter.value,
        zona: selectedZonaFilter.value,
        wabah: selectedWabahFilter.value,
        poskeswan: selectedPoskeswanFilter.value,
        minPopulasi: minPopulasiFilter.value,
    }));

    function handleDashboardSearch(): void {
        if (searchQueryDashboard.value.trim()) {
            searchQuery.value = searchQueryDashboard.value.trim();
            selectTab('data');
        }
    }

    async function handleImportSuccess(importedRows?: Record<string, unknown>[]): Promise<void> {
        isImportModalOpen.value = false;
        if (importedRows && importedRows.length > 0) {
            const canWritePop = canAny(['population.create', 'population.update']);
            const canWriteDisease = canAny(['disease.create', 'disease.update']);
            const matchedUpdates: KecamatanData[] = [];

            for (const k of activeKecamatanList.value) {
                const match = importedRows.find(row => {
                    const rKode = row.kode_kec !== undefined && row.kode_kec !== null ? normalizeKodeKec(String(row.kode_kec)) : '';
                    const rNama = row.nama !== undefined && row.nama !== null ? normalizeNamaKec(String(row.nama)) : '';
                    const kNama = normalizeNamaKec(k.nama);
                    const kKode = normalizeKodeKec(k.kode_kec);
                    return (rKode !== '' && kKode === rKode) || (rNama !== '' && kNama === rNama);
                });

                if (!match) continue;

                const updated: KecamatanData = { ...k };

                if (canWritePop) {
                    if (typeof match.sapi_potong === 'number' && !Number.isNaN(match.sapi_potong)) {
                        updated.sapi_potong = match.sapi_potong;
                    }
                    if (typeof match.sapi_perah === 'number' && !Number.isNaN(match.sapi_perah)) {
                        updated.sapi_perah = match.sapi_perah;
                    }
                    if (typeof match.kambing === 'number' && !Number.isNaN(match.kambing)) {
                        updated.kambing = match.kambing;
                    }
                    if (typeof match.domba === 'number' && !Number.isNaN(match.domba)) {
                        updated.domba = match.domba;
                    }
                    if (typeof match.ayam_potong === 'number' && !Number.isNaN(match.ayam_potong)) {
                        updated.ayam_potong = match.ayam_potong;
                        updated.ayam_broiler = match.ayam_potong;
                    }
                    if (typeof match.ayam_layer === 'number' && !Number.isNaN(match.ayam_layer)) {
                        updated.ayam_petelur = match.ayam_layer;
                    }
                    if (typeof match.daging_sapi === 'number' && !Number.isNaN(match.daging_sapi)) {
                        updated.daging_sapi = match.daging_sapi;
                    }
                    if (typeof match.susu_liter === 'number' && !Number.isNaN(match.susu_liter)) {
                        updated.susu_liter = match.susu_liter;
                        updated.susu_sapi = match.susu_liter;
                    }
                }
                if (canWriteDisease) {
                    if (typeof match.pmk === 'number' && !Number.isNaN(match.pmk)) {
                        updated.pmk = match.pmk;
                    }
                    if (typeof match.lsd === 'number' && !Number.isNaN(match.lsd)) {
                        updated.lsd = match.lsd;
                    }
                    // Kalkulasi zonasi EWS terpadu dari parameter ambang batas DB
                    updated.zona = computeZonaFromKasus((updated.pmk || 0) + (updated.lsd || 0));
                }
                if (typeof match.poskeswan === 'number' && !Number.isNaN(match.poskeswan)) {
                    updated.poskeswan = match.poskeswan;
                }

                updated.last_updated = new Date().toISOString().slice(0, 10);
                matchedUpdates.push(updated);
            }

            const tahun = selectedTahun.value || 2026;
            const triwulan = parseTriwulanNumber(selectedTriwulan.value);
            const savedById = new Map<string, KecamatanData>();
            let failedCount = 0;

            for (const row of matchedUpdates) {
                try {
                    const payload: Record<string, unknown> = {
                        nama: row.nama,
                        kode_kec: row.kode_kec,
                        tahun,
                        triwulan,
                    };
                    if (canWritePop) {
                        payload.sapi_potong = row.sapi_potong;
                        payload.sapi_perah = row.sapi_perah;
                        payload.kambing = row.kambing;
                        payload.kambing_perah = row.kambing_perah ?? 0;
                        payload.domba = row.domba;
                        payload.ayam_broiler = row.ayam_broiler ?? row.ayam_potong;
                        payload.ayam_petelur = row.ayam_petelur;
                    }
                    if (canWriteDisease) {
                        payload.pmk = row.pmk;
                        payload.lsd = row.lsd;
                        payload.zona = row.zona;
                    }

                    const response = await fetchWithCsrf('/admin/api/survey-quarterly', {
                        method: 'POST',
                        body: JSON.stringify(payload),
                    });

                    if (response.ok) {
                        savedById.set(row.id, row);
                    } else {
                        failedCount++;
                    }
                } catch {
                    failedCount++;
                }
            }

            if (savedById.size > 0) {
                kecamatanList.value = kecamatanList.value.map(k => savedById.get(k.id) ?? k);
                dataVersion.value++;
            }

            const savedCount = savedById.size;
            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'UPDATE',
                table: 'populasi_ternak',
                detail:
                    failedCount > 0
                        ? `Impor batch survei (TW ${triwulan} ${tahun}): ${savedCount} tersimpan, ${failedCount} gagal disinkronkan`
                        : `Sinkronisasi batch impor survei (TW ${triwulan} ${tahun}): ${savedCount} kecamatan berhasil disimpan ke basis data`,
                time: 'Baru saja',
                status: failedCount > 0 ? 'WARNING' : 'SUCCESS',
            });

            if (failedCount > 0) {
                showToast(`Impor selesai: ${savedCount} kecamatan tersimpan ke basis data, ${failedCount} gagal disinkronkan.`);
            } else {
                showToast(`Berhasil mengimpor & menyimpan ${savedCount} kecamatan ke basis data.`);
            }
        } else {
            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'INSERT',
                table: 'populasi_ternak',
                detail: 'Impor batch berkas CSV/Excel',
                time: 'Baru saja',
                status: 'SUCCESS',
            });
            showToast('Data CSV/Excel berhasil diimpor.');
        }
    }

    const filteredKecamatan = computed<KecamatanData[]>(() => {
        return resolveSourceList().filter(k => {
            const q = searchQuery.value.toLowerCase().trim();
            let matchesQuery =
                !q ||
                k.nama.toLowerCase().includes(q) ||
                k.kode_kec.toLowerCase().includes(q);

            if (!matchesQuery && q) {
                if (q === 'bahaya' || q === 'merah' || q === 'waspada' || q === 'kuning' || q === 'aman' || q === 'hijau') {
                    const targetZona =
                        q === 'bahaya' || q === 'merah'
                            ? 'bahaya'
                            : q === 'waspada' || q === 'kuning'
                              ? 'waspada'
                              : 'aman';
                    matchesQuery = k.zona === targetZona;
                } else if (q.includes('sapi potong')) {
                    matchesQuery = (k.sapi_potong || 0) > 500;
                } else if (q.includes('sapi perah') || q.includes('susu')) {
                    matchesQuery = (k.sapi_perah || 0) > 50;
                } else if (q.includes('sapi')) {
                    matchesQuery = (k.sapi_potong || 0) > 500 || (k.sapi_perah || 0) > 50;
                } else if (q.includes('kambing perah')) {
                    matchesQuery = (k.kambing_perah || 0) > 200;
                } else if (q.includes('kambing')) {
                    matchesQuery = (k.kambing || 0) > 1000;
                } else if (q.includes('domba')) {
                    matchesQuery = (k.domba || 0) > 500;
                } else if (q.includes('petelur') || q.includes('layer') || q.includes('telur')) {
                    matchesQuery = (k.ayam_petelur || 0) > 1000;
                } else if (q.includes('broiler') || q.includes('unggas') || q.includes('ayam')) {
                    matchesQuery = (k.ayam_broiler ?? k.ayam_potong ?? 0) > 5000;
                } else if (q.includes('pmk') || q.includes('lsd') || q.includes('wabah')) {
                    matchesQuery = (k.pmk || 0) + (k.lsd || 0) > 0;
                }
            }

            let matchesCat = true;
            if (selectedCategoryFilter.value === 'sapi_potong') {
                matchesCat = (k.sapi_potong || 0) > 500;
            } else if (selectedCategoryFilter.value === 'sapi_perah') {
                matchesCat = (k.sapi_perah || 0) > 50;
            } else if (selectedCategoryFilter.value === 'kambing') {
                matchesCat = (k.kambing || 0) > 1000;
            } else if (selectedCategoryFilter.value === 'kambing_perah') {
                matchesCat = (k.kambing_perah || 0) > 200;
            } else if (selectedCategoryFilter.value === 'domba') {
                matchesCat = (k.domba || 0) > 500;
            } else if (selectedCategoryFilter.value === 'kambing_domba') {
                matchesCat = (k.kambing || 0) + (k.domba || 0) > 1000;
            } else if (selectedCategoryFilter.value === 'unggas') {
                matchesCat = (k.ayam_broiler ?? k.ayam_potong ?? 0) > 5000;
            } else if (selectedCategoryFilter.value === 'ayam_petelur') {
                matchesCat = (k.ayam_petelur || 0) > 1000;
            }

            let matchesZona = true;
            if (selectedZonaFilter.value !== 'semua') {
                matchesZona = k.zona === selectedZonaFilter.value;
            }

            let matchesWabah = true;
            if (selectedWabahFilter.value === 'ada_kasus') {
                matchesWabah = (k.pmk || 0) + (k.lsd || 0) > 0;
            } else if (selectedWabahFilter.value === 'bebas_kasus') {
                matchesWabah = (k.pmk || 0) + (k.lsd || 0) === 0;
            }

            let matchesPoskeswan = true;
            if (selectedPoskeswanFilter.value === 'ada') {
                matchesPoskeswan = (k.poskeswan || 0) > 0;
            } else if (selectedPoskeswanFilter.value === 'tidak_ada') {
                matchesPoskeswan = (k.poskeswan || 0) === 0;
            }

            let matchesPopulasi = true;
            if (minPopulasiFilter.value > 0) {
                const totalTernak =
                    k.populasi_total ??
                    ((k.sapi_potong || 0) +
                    (k.sapi_perah || 0) +
                    (k.kambing || 0) +
                    (k.domba || 0) +
                    (k.ayam_broiler ?? k.ayam_potong ?? 0));
                matchesPopulasi = totalTernak >= minPopulasiFilter.value;
            }

            return (
                matchesQuery &&
                matchesCat &&
                matchesZona &&
                matchesWabah &&
                matchesPoskeswan &&
                matchesPopulasi
            );
        });
    });

    const paginatedKecamatan = computed<KecamatanData[]>(() => {
        const start = (currentPage.value - 1) * rowsPerPage.value;
        return filteredKecamatan.value.slice(start, start + rowsPerPage.value);
    });

    const totalPages = computed<number>(() => {
        return Math.ceil(filteredKecamatan.value.length / rowsPerPage.value) || 1;
    });

    const hasActiveFilters = computed<boolean>(() => {
        return (
            searchQuery.value.trim() !== '' ||
            selectedCategoryFilter.value !== 'semua' ||
            selectedZonaFilter.value !== 'semua' ||
            selectedWabahFilter.value !== 'semua' ||
            selectedPoskeswanFilter.value !== 'semua' ||
            minPopulasiFilter.value > 0
        );
    });

    const activeFilterCount = computed<number>(() => {
        let count = 0;
        if (searchQuery.value.trim() !== '') count++;
        if (selectedCategoryFilter.value !== 'semua') count++;
        if (selectedZonaFilter.value !== 'semua') count++;
        if (selectedWabahFilter.value !== 'semua') count++;
        if (selectedPoskeswanFilter.value !== 'semua') count++;
        if (minPopulasiFilter.value > 0) count++;
        return count;
    });

    watch(
        [
            searchQuery,
            selectedCategoryFilter,
            selectedZonaFilter,
            selectedWabahFilter,
            selectedPoskeswanFilter,
            minPopulasiFilter,
        ],
        () => {
            currentPage.value = 1;
        }
    );

    function toggleSelectAll(): void {
        if (selectedRowIds.value.length === paginatedKecamatan.value.length) {
            selectedRowIds.value = [];
        } else {
            selectedRowIds.value = paginatedKecamatan.value.map(k => k.id);
        }
    }

    function toggleSelectRow(id: string): void {
        const idx = selectedRowIds.value.indexOf(id);
        if (idx > -1) {
            selectedRowIds.value.splice(idx, 1);
        } else {
            selectedRowIds.value.push(id);
        }
    }

    function resetFilters(): void {
        searchQuery.value = '';
        selectedCategoryFilter.value = 'semua';
        selectedZonaFilter.value = 'semua';
        selectedWabahFilter.value = 'semua';
        selectedPoskeswanFilter.value = 'semua';
        minPopulasiFilter.value = 0;
        currentPage.value = 1;
        isFilterDropdownOpen.value = false;
        isFilterModalOpen.value = false;
        showToast('Semua filter & kata kunci pencarian telah di-reset.');
    }

    function handleExport(format: 'excel' | 'csv'): void {
        isExportDropdownOpen.value = false;
        isExportModalOpen.value = false;
        const currentSource = resolveSourceList();
        const dataToExport =
            selectedRowIds.value.length > 0
                ? currentSource.filter(k => selectedRowIds.value.includes(k.id))
                : filteredKecamatan.value;

        if (dataToExport.length === 0) {
            showToast('Tidak ada data yang tersedia untuk diekspor.');
            return;
        }

        const headers = [
            'No',
            'Kode Wilayah',
            'Nama Kecamatan',
            'Status Zonasi EWS',
            'Sapi Potong (Ekor)',
            'Sapi Perah (Ekor)',
            'Kambing (Ekor)',
            'Domba (Ekor)',
            'Ayam Broiler (Ekor)',
            'Total Ternak (Ekor)',
            'Produksi Susu (Liter/Tahun)',
            'Produksi Daging (Kg/Tahun)',
            'Kasus Aktif PMK',
            'Kasus Aktif LSD',
            'Jumlah Puskeswan',
            'Latitude',
            'Longitude',
            'Terakhir Diperbarui',
        ];

        const isExcel = format === 'excel';
        const delimiter = isExcel ? '\t' : ',';

        const rows = dataToExport.map((k, index) => {
            const ayamBroiler = k.ayam_broiler ?? k.ayam_potong ?? 0;
            const susuLiter = k.susu_liter ?? k.susu_sapi ?? 0;
            const total =
                (k.sapi_potong || 0) +
                (k.sapi_perah || 0) +
                (k.kambing || 0) +
                (k.domba || 0) +
                ayamBroiler;

            return [
                index + 1,
                escapeSpreadsheetCell(k.kode_kec, isExcel),
                escapeSpreadsheetCell(k.nama, isExcel),
                escapeSpreadsheetCell(k.zona.toUpperCase(), isExcel),
                k.sapi_potong || 0,
                k.sapi_perah || 0,
                k.kambing || 0,
                k.domba || 0,
                ayamBroiler,
                total,
                susuLiter,
                k.daging_sapi || 0,
                k.pmk || 0,
                k.lsd || 0,
                k.poskeswan || 0,
                k.lat || 0,
                k.lng || 0,
                escapeSpreadsheetCell(k.last_updated || '2026-10-15', isExcel),
            ].join(delimiter);
        });

        const content = '\uFEFF' + [headers.join(delimiter), ...rows].join('\r\n');
        const mimeType = isExcel
            ? 'application/vnd.ms-excel;charset=utf-8'
            : 'text/csv;charset=utf-8';
        const extension = isExcel ? 'xls' : 'csv';
        const filename = `TERNAKVERSE_Data_Peternakan_${new Date().toISOString().slice(0, 10)}.${extension}`;

        const blob = new Blob([content], { type: mimeType });
        const url = URL.createObjectURL(blob);
        const link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        URL.revokeObjectURL(url);

        auditLogs.value.unshift({
            id: Date.now(),
            user: actorLabel.value,
            action: 'EXPORT',
            table: 'populasi_ternak',
            detail: `Ekspor ${dataToExport.length} data peternakan ke format ${extension.toUpperCase()}`,
            time: 'Baru saja',
            status: 'SUCCESS',
        });

        showToast(`Berhasil mengekspor ${dataToExport.length} baris data ke berkas ${filename}`);
    }

    // ----------------------------------------------------
    // FORM CREATE / EDIT KECAMATAN STATE
    // ----------------------------------------------------
    const isEditing = ref(false);
    const formKecamatanId = ref('');
    const formData = ref<AdminFormData>({
        nama: '',
        kode_kec: '',
        zona: 'aman',
        kategori_utama: 'Sapi Potong',
        tahun: 2026,
        triwulan: 3,
        sapi_potong: 1000,
        sapi_perah: 150,
        kambing: 1200,
        kambing_perah: 0,
        domba: 300,
        ayam_broiler: 5000,
        ayam_petelur: 0,
        susu_liter: 450,
        daging_sapi: 6000,
        pmk: 0,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 0,
        catatan: 'Data telah diverifikasi oleh Petugas Medik Veteriner Dinas Pertanian Banyumas.',
    });

    function startCreateNew(): void {
        isEditing.value = false;
        formKecamatanId.value = '';
        formData.value = {
            nama: '',
            kode_kec: '33.02.',
            zona: 'aman',
            kategori_utama: 'Sapi Potong',
            tahun: 2026,
            triwulan: 3,
            sapi_potong: 0,
            sapi_perah: 0,
            kambing: 0,
            kambing_perah: 0,
            domba: 0,
            ayam_broiler: 0,
            ayam_petelur: 0,
            susu_liter: 0,
            daging_sapi: 0,
            pmk: 0,
            lsd: 0,
            poskeswan: 0,
            luas_hmt_ha: 0,
            catatan: 'Pencatatan data survei lapangan periode Triwulan II 2026.',
        };
        selectTab('create');
    }

    function startEditKecamatan(kec: KecamatanData): void {
        isEditing.value = true;
        formKecamatanId.value = kec.id;
        formData.value = {
            nama: kec.nama,
            kode_kec: kec.kode_kec,
            zona: kec.zona,
            kategori_utama: kec.sapi_perah > 100 ? 'Sapi Perah' : 'Sapi Potong',
            tahun: kec.tahun ?? 2026,
            triwulan: kec.triwulan ?? 3,
            sapi_potong: kec.sapi_potong,
            sapi_perah: kec.sapi_perah,
            kambing: kec.kambing,
            kambing_perah: kec.kambing_perah ?? 0,
            domba: kec.domba,
            ayam_broiler: kec.ayam_broiler ?? kec.ayam_potong ?? 0,
            ayam_petelur: kec.ayam_petelur ?? 0,
            susu_liter: kec.susu_liter ?? kec.susu_sapi ?? 0,
            daging_sapi: kec.daging_sapi,
            pmk: kec.pmk,
            lsd: kec.lsd,
            poskeswan: kec.poskeswan,
            luas_hmt_ha: kec.luas_hmt_ha ?? 0,
            catatan: `Pemutakhiran berkala data statistik Kecamatan ${kec.nama}.`,
        };
        selectTab('create');
    }

    function handleSaveForm(createAnother: boolean = false): void {
        if (!formData.value.nama.trim()) {
            showToast('Nama Kecamatan wajib diisi!');
            return;
        }

        const existingIndex = kecamatanList.value.findIndex(k => k.id === formKecamatanId.value);
        const existingRecord = existingIndex !== -1 ? kecamatanList.value[existingIndex] : undefined;
        const previousKecamatanList = kecamatanList.value.map(k => ({ ...k }));

        const thn = Number(formData.value.tahun || 2026);
        const tw = Number(formData.value.triwulan || 3);
        const isEdit = isEditing.value || Boolean(formKecamatanId.value);
        const canWritePop = isEdit ? can('population.update') : can('population.create');
        const canWriteDisease = isEdit ? can('disease.update') : can('disease.create');

        if (isEditing.value && existingRecord && existingIndex !== -1) {
            kecamatanList.value[existingIndex] = {
                ...existingRecord,
                nama: formData.value.nama,
                kode_kec: formData.value.kode_kec,
                tahun: thn,
                triwulan: tw,
                ...(canWritePop
                    ? {
                          sapi_potong: Number(formData.value.sapi_potong),
                          sapi_perah: Number(formData.value.sapi_perah),
                          kambing: Number(formData.value.kambing),
                          kambing_perah: Number(formData.value.kambing_perah),
                          domba: Number(formData.value.domba),
                          ayam_potong: Number(formData.value.ayam_broiler),
                          ayam_broiler: Number(formData.value.ayam_broiler),
                          ayam_petelur: Number(formData.value.ayam_petelur),
                          susu_sapi: Number(formData.value.susu_liter),
                          susu_liter: Number(formData.value.susu_liter),
                          daging_sapi: Number(formData.value.daging_sapi),
                          luas_hmt_ha: Number(formData.value.luas_hmt_ha),
                      }
                    : {}),
                ...(canWriteDisease
                    ? {
                          zona: formData.value.zona,
                          pmk: Number(formData.value.pmk),
                          lsd: Number(formData.value.lsd),
                      }
                    : {}),
                poskeswan: Number(formData.value.poskeswan),
                last_updated: 'Baru saja',
            };
            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'UPDATE',
                table: 'populasi_ternak',
                detail: `Pembaruan data Kecamatan ${formData.value.nama} (Tahun ${thn} TW ${tw})`,
                time: 'Baru saja',
                status: 'SUCCESS',
            });
            showToast(`Data ${formData.value.nama} berhasil diperbarui.`);
        } else {
            const newId = formData.value.nama.toLowerCase().trim().replace(/\s+/g, '_');
            const broilerCount = canWritePop ? Number(formData.value.ayam_broiler) : 0;
            const susuCount = canWritePop ? Number(formData.value.susu_liter) : 0;
            kecamatanList.value.push({
                id: newId,
                nama: formData.value.nama,
                kode_kec: formData.value.kode_kec,
                zona: canWriteDisease ? formData.value.zona : 'aman',
                tahun: thn,
                triwulan: tw,
                ayam_potong: broilerCount,
                ayam_petelur: canWritePop ? Number(formData.value.ayam_petelur) : 0,
                kambing: canWritePop ? Number(formData.value.kambing) : 0,
                kambing_perah: canWritePop ? Number(formData.value.kambing_perah) : 0,
                domba: canWritePop ? Number(formData.value.domba) : 0,
                sapi_perah: canWritePop ? Number(formData.value.sapi_perah) : 0,
                sapi_potong: canWritePop ? Number(formData.value.sapi_potong) : 0,
                ayam_broiler: broilerCount,
                telur_ayam: 0,
                daging_ayam: 0,
                daging_sapi: canWritePop ? Number(formData.value.daging_sapi) : 0,
                daging_kambing: 0,
                daging_domba: 0,
                susu_sapi: susuCount,
                susu_kambing: 0,
                susu_domba: 0,
                susu_liter: susuCount,
                pmk: canWriteDisease ? Number(formData.value.pmk) : 0,
                lsd: canWriteDisease ? Number(formData.value.lsd) : 0,
                poskeswan: Number(formData.value.poskeswan),
                luas_hmt_ha: canWritePop ? Number(formData.value.luas_hmt_ha) : 0,
                lat: -7.5134,
                lng: 109.1762,
                last_updated: 'Baru saja',
            });
            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'INSERT',
                table: 'populasi_ternak',
                detail: `Penambahan kecamatan baru ${formData.value.nama} (Tahun ${thn} TW ${tw})`,
                time: 'Baru saja',
                status: 'SUCCESS',
            });
            showToast(`Kecamatan ${formData.value.nama} berhasil ditambahkan.`);
        }

        // Sinkronisasi data survei triwulanan ke API backend (scoped ke domain izin aktif)
        const payload: Record<string, unknown> = {
            ...(formKecamatanId.value ? { kecamatan_id: formKecamatanId.value } : {}),
            nama: formData.value.nama,
            kode_kec: formData.value.kode_kec,
            tahun: thn,
            triwulan: tw,
        };
        if (canWritePop) {
            payload.sapi_potong = formData.value.sapi_potong;
            payload.sapi_perah = formData.value.sapi_perah;
            payload.kambing = formData.value.kambing;
            payload.kambing_perah = formData.value.kambing_perah;
            payload.domba = formData.value.domba;
            payload.ayam_broiler = formData.value.ayam_broiler;
            payload.ayam_petelur = formData.value.ayam_petelur;
            payload.luas_hmt_ha = formData.value.luas_hmt_ha;
            payload.susu_liter = formData.value.susu_liter;
            payload.daging_sapi = formData.value.daging_sapi;
        }
        if (canWriteDisease) {
            payload.pmk = formData.value.pmk;
            payload.lsd = formData.value.lsd;
            payload.zona = formData.value.zona;
        }
        void (async () => {
            try {
                const postSurvey = (token: string) =>
                    fetch('/admin/api/survey-quarterly', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': token,
                        },
                        credentials: 'include',
                        body: JSON.stringify(payload),
                    });

                let response = await postSurvey(getCsrfToken());
                if (response.status === 419) {
                    response = await postSurvey(await refreshCsrfToken());
                }
                const result = (await response.json().catch(() => null)) as { status?: string; message?: string } | null;
                if (!response.ok) {
                    kecamatanList.value = previousKecamatanList;
                    await fetchKecamatanByYear(activeYearFilter.value);
                    showToast(result?.message || 'Gagal menyinkronkan data ke basis data.');
                } else {
                    dataVersion.value++;
                    if (result?.message) {
                        showToast(result.message);
                    }
                }
            } catch {
                // Jangan memblokir interaksi antarmuka jika offline
            }
        })();

        if (createAnother) {
            startCreateNew();
        } else {
            selectTab('data');
        }
    }

    async function deleteKecamatan(kec: KecamatanData): Promise<void> {
        const tahun = selectedTahun.value || 2026;
        const triwulan = parseTriwulanNumber(selectedTriwulan.value);
        if (!confirm(`Reset data survei Kecamatan ${kec.nama} (Tahun ${tahun} TW ${triwulan}) ke 0? Aksi ini akan disinkronkan ke basis data dan dicatat ke audit log.`)) {
            return;
        }

        try {
            const response = await fetchWithCsrf('/admin/api/survey-quarterly/reset', {
                method: 'POST',
                body: JSON.stringify({
                    kecamatan_id: kec.kode_kec || kec.nama || kec.id,
                    nama: kec.nama,
                    kode_kec: kec.kode_kec,
                    tahun,
                    triwulan,
                }),
            });

            const result = (await response.json().catch(() => null)) as { status?: string; message?: string } | null;
            if (!response.ok) {
                showToast(result?.message || `Gagal mereset data Kecamatan ${kec.nama} di basis data.`);
                return;
            }

            selectedRowIds.value = selectedRowIds.value.filter(id => id !== kec.id);
            await fetchKecamatanByYear(activeYearFilter.value);
            dataVersion.value++;
            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'DELETE',
                table: 'populasi_ternak',
                detail: `Reset data survei Kecamatan ${kec.nama} (Tahun ${tahun} TW ${triwulan}) menjadi 0 di basis data`,
                time: 'Baru saja',
                status: 'WARNING',
            });
            showToast(result?.message || `Data survei Kecamatan ${kec.nama} berhasil direset ke 0.`);
        } catch {
            showToast(`Gagal menghubungi server saat mereset data Kecamatan ${kec.nama}.`);
        }
    }

    // ----------------------------------------------------
    // DATA FASILITAS PETERNAKAN RESMI BANYUMAS (PRD FR-MAP-05)
    // 6 RPH, 2 Pasar Hewan, 2 UPT Puskeswan
    // ----------------------------------------------------
    const rphList = ref<RphFacility[]>([
        { id: 1, nama: 'RPH Sokaraja', kecamatan: 'Sokaraja Kidul', pengelola: 'Pemkab Banyumas', kapasitas: 20, jenis: 'Sapi & Kambing', status: 'Aktif Operasional', lat: -7.4562, lng: 109.2645, tipe: 'RPH' },
        { id: 2, nama: 'RPH Ajibarang', kecamatan: 'Pancasan', pengelola: 'Pemkab Banyumas', kapasitas: 15, jenis: 'Sapi', status: 'Aktif Operasional', lat: -7.4125, lng: 109.0732, tipe: 'RPH' },
        { id: 3, nama: 'RPH Wangon', kecamatan: 'Jl. Raya Wangon-Ajibarang', pengelola: 'UPTD Dinas Pertanian Kabupaten Banyumas', kapasitas: 15, jenis: 'Sapi & Kambing', status: 'Aktif Operasional', lat: -7.5187, lng: 109.0521, tipe: 'RPH' },
        { id: 4, nama: 'RPH Cilongok', kecamatan: 'Pernasidi', pengelola: 'Pemkab Banyumas', kapasitas: 20, jenis: 'Sapi & Kambing', status: 'Aktif Operasional', lat: -7.4150, lng: 109.1350, tipe: 'RPH' },
        { id: 5, nama: 'RPH Sumpiuh', kecamatan: 'Jl. Stasiun Kradenan', pengelola: 'Pemkab Banyumas', kapasitas: 15, jenis: 'Sapi', status: 'Aktif Operasional', lat: -7.6124, lng: 109.3582, tipe: 'RPH' },
        { id: 6, nama: 'RPH Purwokerto', kecamatan: 'Purwokerto Barat', pengelola: 'Pemkab Banyumas', kapasitas: 30, jenis: 'Sapi & Kerbau', status: 'Aktif Operasional', lat: -7.4225, lng: 109.2215, tipe: 'RPH' },
        { id: 7, nama: 'Pasar Hewan Ajibarang', kecamatan: 'Ajibarang', alamat_lengkap: 'Jl. Pasar Wage, Ajibarang Kulon / Wetan, Kec. Ajibarang, Kab. Banyumas', pengelola: 'Pemkab Banyumas', kapasitas: 1500, jenis: 'Sapi, Kambing, Domba', status: 'Aktif Operasional', lat: -7.40690, lng: 109.07420, tipe: 'Pasar Hewan', hari_pasaran: 'Pon, Wage' },
        { id: 8, nama: 'Pasar Hewan Sokaraja', kecamatan: 'Sokaraja', alamat_lengkap: 'Sokaraja Kidul / Tengah, Kec. Sokaraja, Kab. Banyumas', pengelola: 'Pemkab Banyumas', kapasitas: 1000, jenis: 'Sapi, Kambing, Unggas', status: 'Aktif Operasional', lat: -7.45810, lng: 109.28810, tipe: 'Pasar Hewan', hari_pasaran: 'Pon, Kliwon' },
        { id: 10, nama: 'UPT Puskeswan Banyumas', kecamatan: 'Desa Kedunguter, Kec. Banyumas', alamat_lengkap: 'Jl. Pemotongan No. 3, Desa Kedunguter, Kec. Banyumas, Kab. Banyumas', pengelola: 'Dinas Pertanian Kabupaten Banyumas', kapasitas: 50, jenis: 'Pelayanan Kesehatan Hewan', status: 'Aktif Operasional', lat: -7.51860, lng: 109.29830, tipe: 'Puskeswan', wilayah_binaan: 'Banyumas, Somagede, Kalibagor, Patikraja, Tambak, Sumpiuh, Kemranjen' },
        { id: 11, nama: 'UPT Puskeswan Cilongok', kecamatan: 'Desa Cikidang, Kec. Cilongok', alamat_lengkap: 'Jl. Nasional 9 (Jl. Raya Cilongok–Ajibarang), Desa Cikidang, Kec. Cilongok, Kab. Banyumas', pengelola: 'Dinas Pertanian Kabupaten Banyumas', kapasitas: 50, jenis: 'Pelayanan Kesehatan Hewan', status: 'Aktif Operasional', lat: -7.40444, lng: 109.12119, tipe: 'Puskeswan', wilayah_binaan: 'Cilongok, Ajibarang, Gumelar, Pekuncen, Wangon, Lumbir, Jatilawang' },
    ]);

    async function toggleRphStatus(id: number): Promise<void> {
        const target = rphList.value.find(rph => rph.id === id);
        if (!target) return;

        const previousStatus = target.status;
        const nextStatus: RphFacility['status'] =
            previousStatus === 'Aktif Operasional'
                ? 'Pemeliharaan Terjadwal'
                : 'Aktif Operasional';
        const canonicalStatus: 'Aktif' | 'Renovasi' =
            nextStatus === 'Aktif Operasional' ? 'Aktif' : 'Renovasi';

        rphList.value = rphList.value.map(rph =>
            rph.id === id ? { ...rph, status: nextStatus } : rph
        );

        try {
            const response = await fetchWithCsrf(`/admin/api/facilities/${id}`, {
                method: 'PUT',
                body: JSON.stringify({ status_operasional: canonicalStatus }),
            });
            const result = (await response.json().catch(() => null)) as { status?: string; message?: string } | null;

            if (!response.ok) {
                rphList.value = rphList.value.map(rph =>
                    rph.id === id ? { ...rph, status: previousStatus } : rph
                );
                showToast(result?.message || `Gagal memperbarui status ${target.nama} di basis data.`);
                return;
            }

            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'UPDATE',
                table: 'fasilitas_rph',
                detail: `Status ${target.nama} diubah menjadi ${nextStatus}`,
                time: 'Baru saja',
                status: 'SUCCESS',
            });
            showToast(result?.message || `Status ${target.nama} diubah menjadi ${nextStatus}.`);
        } catch {
            rphList.value = rphList.value.map(rph =>
                rph.id === id ? { ...rph, status: previousStatus } : rph
            );
            showToast(`Gagal menghubungi server saat mengubah status ${target.nama}.`);
        }
    }

    // ----------------------------------------------------
    // PARAMETER ZONASI EWS (PRD FR-SYS-02 & FR-ZON-01)
    // ----------------------------------------------------
    const ewsParams = ref<EwsParameters>({
        jendelaHari: 14,
        ambangKuningMin: 1,
        ambangKuningMaks: 5,
        ambangMerahMin: 6,
    });
    const ewsParameterIds = ref<number[]>([]);
    const loadedEwsSnapshot = ref<EwsParameters | null>(null);

    function computeZonaFromKasus(totalWabah: number): 'bahaya' | 'waspada' | 'aman' {
        const merahMin = Math.max(
            1,
            Number(ewsParams.value.ambangMerahMin) || Number(ewsParams.value.ambangKuningMaks) + 1 || 6
        );
        const kuningMin = Math.max(1, Number(ewsParams.value.ambangKuningMin ?? 1));
        if (totalWabah >= merahMin) {
            return 'bahaya';
        }
        if (totalWabah >= kuningMin) {
            return 'waspada';
        }
        return 'aman';
    }

    async function loadEwsParameters(): Promise<void> {
        if (typeof window === 'undefined') return;
        try {
            const response = await fetch('/api/v1/internal/admin/ews/parameter', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) return;

            const result = (await response.json().catch(() => null)) as {
                data?: Array<{ id?: number; ambang_kuning_maks?: number; jendela_hari_aktif?: number }>;
            } | null;
            const rows = Array.isArray(result?.data) ? result.data : [];
            if (rows.length === 0) return;

            ewsParameterIds.value = rows
                .map(r => Number(r.id))
                .filter(id => Number.isFinite(id) && id > 0);

            const primary = rows[0];
            const kuningMaks = Math.max(1, Number(primary.ambang_kuning_maks ?? 5));
            const jendelaHari = Math.max(1, Number(primary.jendela_hari_aktif ?? ewsParams.value.jendelaHari));
            ewsParams.value = {
                jendelaHari,
                ambangKuningMin: 1,
                ambangKuningMaks: kuningMaks,
                ambangMerahMin: kuningMaks + 1,
            };
            loadedEwsSnapshot.value = { ...ewsParams.value };
        } catch {
            // Gunakan ambang batas baku ZoningEngineService jika offline
        }
    }

    if (typeof window !== 'undefined') {
        void loadEwsParameters();
    }

    interface EwsKecamatanDetailRow {
        kode_kecamatan?: string;
        nama_kecamatan?: string;
        status_final?: string;
        total_kasus_aktif?: number;
    }

    function normalizeEwsParams(): {
        effectiveKuningMaks: number;
        effectiveJendelaHari: number;
        isParamModified: boolean;
    } {
        const snap = loadedEwsSnapshot.value;
        let effectiveKuningMaks = Math.max(1, Number(ewsParams.value.ambangKuningMaks) || 5);
        if (
            snap &&
            ewsParams.value.ambangMerahMin !== snap.ambangMerahMin &&
            ewsParams.value.ambangKuningMaks === snap.ambangKuningMaks
        ) {
            effectiveKuningMaks = Math.max(1, Number(ewsParams.value.ambangMerahMin) - 1);
        }
        const effectiveJendelaHari = Math.min(90, Math.max(1, Number(ewsParams.value.jendelaHari) || 14));

        ewsParams.value = {
            jendelaHari: effectiveJendelaHari,
            ambangKuningMin: Math.max(1, Number(ewsParams.value.ambangKuningMin ?? 1)),
            ambangKuningMaks: effectiveKuningMaks,
            ambangMerahMin: effectiveKuningMaks + 1,
        };

        const isParamModified =
            snap !== null &&
            (snap.ambangKuningMaks !== ewsParams.value.ambangKuningMaks ||
                snap.ambangMerahMin !== ewsParams.value.ambangMerahMin ||
                snap.jendelaHari !== ewsParams.value.jendelaHari);

        return { effectiveKuningMaks, effectiveJendelaHari, isParamModified };
    }

    function applyServerKecamatanZoning(details: EwsKecamatanDetailRow[]): void {
        kecamatanList.value = kecamatanList.value.map(k => {
            const kKode = normalizeKodeKec(k.kode_kec);
            const kNama = normalizeNamaKec(k.nama);
            const serverDetail = details.find(
                d =>
                    (d.kode_kecamatan && normalizeKodeKec(d.kode_kecamatan) === kKode) ||
                    (d.nama_kecamatan && normalizeNamaKec(d.nama_kecamatan) === kNama)
            );

            if (serverDetail) {
                return {
                    ...k,
                    zona: mapZonaFromServer(serverDetail.status_final),
                    kasus_total:
                        typeof serverDetail.total_kasus_aktif === 'number'
                            ? serverDetail.total_kasus_aktif
                            : k.kasus_total,
                };
            }

            return { ...k, zona: computeZonaFromKasus(k.pmk + k.lsd) };
        });
    }

    async function saveEwsThresholdsInternal(): Promise<{ saved: boolean; recalculated: boolean }> {
        const snap = loadedEwsSnapshot.value;
        const { effectiveKuningMaks, effectiveJendelaHari } = normalizeEwsParams();

        try {
            const paramPayload =
                ewsParameterIds.value.length > 0
                    ? {
                          parameters: ewsParameterIds.value.map(id => ({
                              id,
                              ambang_kuning_maks: effectiveKuningMaks,
                              jendela_hari_aktif: effectiveJendelaHari,
                          })),
                      }
                    : {
                          ambang_kuning_maks: effectiveKuningMaks,
                          jendela_hari_aktif: effectiveJendelaHari,
                      };

            const paramRes = await fetchWithCsrf('/api/v1/internal/admin/ews/parameter', {
                method: 'PUT',
                body: JSON.stringify(paramPayload),
            });
            const paramResult = (await paramRes.json().catch(() => null)) as {
                message?: string;
                recalculated?: boolean;
                recalculation_summary?: {
                    kecamatan_detail?: EwsKecamatanDetailRow[];
                };
                kecamatan_detail?: EwsKecamatanDetailRow[];
                data?: {
                    recalculated?: boolean;
                    kecamatan_detail?: EwsKecamatanDetailRow[];
                };
            } | null;

            if (!paramRes.ok) {
                if (snap) {
                    ewsParams.value = { ...snap };
                }
                showToast(paramResult?.message || 'Gagal menyimpan parameter ambang batas EWS ke basis data.');
                return { saved: false, recalculated: false };
            }

            loadedEwsSnapshot.value = { ...ewsParams.value };

            const didRecalculate =
                paramResult?.recalculated === true || paramResult?.data?.recalculated === true;
            const returnedDetails = Array.isArray(paramResult?.recalculation_summary?.kecamatan_detail)
                ? paramResult.recalculation_summary.kecamatan_detail
                : Array.isArray(paramResult?.data?.kecamatan_detail)
                  ? paramResult.data.kecamatan_detail
                  : Array.isArray(paramResult?.kecamatan_detail)
                    ? paramResult.kecamatan_detail
                    : [];

            if (didRecalculate || returnedDetails.length > 0) {
                if (returnedDetails.length > 0) {
                    applyServerKecamatanZoning(returnedDetails);
                }
                dataVersion.value++;
            }

            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'UPDATE',
                table: 'parameter_ews',
                detail: `Pembaruan ambang batas EWS (Kuning 1-${ewsParams.value.ambangKuningMaks}, Merah >= ${ewsParams.value.ambangMerahMin}, Jendela ${ewsParams.value.jendelaHari} hari)`,
                time: 'Baru saja',
                status: 'SUCCESS',
            });
            showToast(paramResult?.message || 'Parameter ambang batas EWS berhasil disimpan.');
            return { saved: true, recalculated: didRecalculate && returnedDetails.length > 0 };
        } catch {
            if (snap) {
                ewsParams.value = { ...snap };
            }
            showToast('Gagal menghubungi server saat menyimpan parameter ambang batas EWS.');
            return { saved: false, recalculated: false };
        }
    }

    async function saveEwsThresholds(): Promise<boolean> {
        const result = await saveEwsThresholdsInternal();
        return result.saved;
    }

    async function recalculateZonasi(): Promise<void> {
        const { isParamModified } = normalizeEwsParams();

        try {
            if (isParamModified) {
                const { saved, recalculated } = await saveEwsThresholdsInternal();
                if (!saved || recalculated) {
                    return;
                }
            }

            const calcRes = await fetchWithCsrf('/api/v1/internal/admin/ews/kalkulasi-ulang', {
                method: 'POST',
            });
            const calcResult = (await calcRes.json().catch(() => null)) as {
                message?: string;
                data?: {
                    kecamatan_detail?: EwsKecamatanDetailRow[];
                };
            } | null;

            if (!calcRes.ok) {
                showToast(calcResult?.message || 'Gagal menjalankan rekalkulasi zonasi EWS di server.');
                return;
            }

            const details = Array.isArray(calcResult?.data?.kecamatan_detail)
                ? calcResult.data.kecamatan_detail
                : [];

            applyServerKecamatanZoning(details);
            dataVersion.value++;

            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: 'CALCULATE',
                table: 'zona_snapshot_kecamatan',
                detail: `Rekalkulasi EWS tersinkronisasi (Ambang Kuning 1-${ewsParams.value.ambangKuningMaks}, Merah >= ${ewsParams.value.ambangMerahMin} kasus)`,
                time: 'Baru saja',
                status: 'SUCCESS',
            });
            showToast('Rekalkulasi zonasi EWS selesai diterapkan dan disinkronkan dengan basis data.');
        } catch {
            showToast('Gagal menghubungi server saat rekalkulasi zonasi EWS.');
        }
    }

    function broadcastEwsAlert(): void {
        const bahayaCount = kecamatanList.value.filter(k => k.zona === 'bahaya').length;
        auditLogs.value.unshift({
            id: Date.now(),
            user: actorLabel.value,
            action: 'BROADCAST',
            table: 'notifikasi_ews',
            detail: `Siaran peringatan dini biosekuriti ke ${bahayaCount} kecamatan Zona Merah`,
            time: 'Baru saja',
            status: 'SUCCESS',
        });
        showToast(`Peringatan dini EWS dikirim ke petugas Puskeswan di ${bahayaCount} kecamatan Zona Merah.`);
    }

    // ----------------------------------------------------
    // PROFIL & PENGATURAN AKUN
    // ----------------------------------------------------
    function formatProfileRole(user: User | null): string {
        const role = (user?.role || '').toLowerCase();
        if (role === 'superadmin' || user?.is_superadmin) return 'ROLE: SUPERADMIN';
        if (role === 'admin' || role === 'admin_dinas' || user?.is_admin) return 'ROLE: ADMIN DINAS';
        if (role === 'staff' || role === 'stakeholder' || user?.is_staff || user?.is_stakeholder) return 'ROLE: STAFF DINAS';
        return 'ROLE: PENGGUNA';
    }

    function formatAccountStatus(user: User | null): string {
        if (user?.aktif === false) return 'Nonaktif';
        return user?.two_factor_enabled ? 'Aktif (2FA Terlindungi)' : 'Aktif';
    }

    function buildProfileSettings(user: User | null): AdminProfileSettings {
        return {
            nama: user?.nama || user?.name || 'Pengguna',
            nip: user?.nip_pegawai || '-',
            nomorTelepon: user?.nomor_telepon || '-',
            role: formatProfileRole(user),
            email: user?.email || '-',
            unitKerja: 'Bidang Peternakan & Keswan',
            instansi: 'Dinas Pertanian Kabupaten Banyumas',
            statusAkun: formatAccountStatus(user),
            notifEwsEmail: Boolean(user?.preferences?.notifEwsEmail ?? true),
            notifWhatsappDarurat: Boolean(user?.preferences?.notifWhatsappDarurat ?? true),
            autoSyncGeoportal: Boolean(user?.preferences?.autoSyncGeoportal ?? true),
        };
    }

    const profileSettings = ref<AdminProfileSettings>(buildProfileSettings(authUser.value));
    const isSavingProfile = ref(false);

    watch(
        authUser,
        (user) => {
            profileSettings.value = buildProfileSettings(user);
        },
        { deep: true }
    );

    async function saveProfileSettings(): Promise<void> {
        if (isSavingProfile.value) return;
        isSavingProfile.value = true;
        try {
            const payload = {
                notifEwsEmail: Boolean(profileSettings.value.notifEwsEmail),
                notifWhatsappDarurat: Boolean(profileSettings.value.notifWhatsappDarurat),
                autoSyncGeoportal: Boolean(profileSettings.value.autoSyncGeoportal),
            };

            let token = getCsrfToken();
            let response = await fetch('/admin/api/profile/preferences', {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': token,
                },
                credentials: 'include',
                body: JSON.stringify(payload),
            });

            if (response.status === 419) {
                token = await refreshCsrfToken();
                response = await fetch('/admin/api/profile/preferences', {
                    method: 'PATCH',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': token,
                    },
                    credentials: 'include',
                    body: JSON.stringify(payload),
                });
            }

            const result = (await response.json().catch(() => null)) as {
                message?: string;
                preferences?: User['preferences'];
            } | null;

            if (!response.ok) {
                showToast(result?.message || 'Gagal menyimpan preferensi profil ke server.');
                return;
            }

            if (result?.preferences) {
                profileSettings.value = {
                    ...profileSettings.value,
                    notifEwsEmail: Boolean(result.preferences.notifEwsEmail ?? payload.notifEwsEmail),
                    notifWhatsappDarurat: Boolean(result.preferences.notifWhatsappDarurat ?? payload.notifWhatsappDarurat),
                    autoSyncGeoportal: Boolean(result.preferences.autoSyncGeoportal ?? payload.autoSyncGeoportal),
                };
            }

            showToast(result?.message || 'Pengaturan profil dan preferensi notifikasi EWS berhasil disimpan.');
        } catch {
            showToast('Terjadi gangguan jaringan saat menyimpan preferensi profil.');
        } finally {
            isSavingProfile.value = false;
        }
    }

    // ----------------------------------------------------
    // LOGOUT & NAVIGASI EKSTERNAL
    // ----------------------------------------------------
    function handleLogout(): void {
        if (typeof window !== 'undefined') {
            localStorage.removeItem('ternakverse_role');
            localStorage.removeItem('ternakverse_name');
        }
        router.post('/internal/logout');
    }

    function goToPublicPortal(): void {
        router.visit('/?preview=1');
    }

    function goToDinasMap(): void {
        router.visit('/internal/dinas');
    }

    return {
        // Navigation & Shell
        currentTab,
        activeTab: currentTab,
        isMobileMenuOpen,
        isSidebarCollapsed,
        selectTab,

        // Analytical Context
        selectedTahun,
        selectedTriwulan,
        selectedMetric,
        activeKategori,
        selectedKecamatanId,
        mapEngine,

        // Data & Logs
        kecamatanList,
        activeKecamatanList,
        activeYearFilter,
        isFetchingYearGeo,
        fetchKecamatanByYear,
        handleYearFilter,
        dataVersion,
        setKecamatanSource,
        auditLogs,
        toastMsg,
        showToast,

        // Dashboard Search & Import
        searchQueryDashboard,
        isImportModalOpen,
        handleDashboardSearch,
        handleImportSuccess,

        // Data Table & Filters
        searchQuery,
        tableSearch: searchQuery,
        selectedCategoryFilter,
        selectedZonaFilter,
        selectedWabahFilter,
        selectedPoskeswanFilter,
        minPopulasiFilter,
        activeFilters,
        isFilterDropdownOpen,
        isExportDropdownOpen,
        isFilterModalOpen,
        isExportModalOpen,
        selectedRowIds,
        rowsPerPage,
        currentPage,
        filteredKecamatan,
        paginatedKecamatan,
        totalPages,
        hasActiveFilters,
        activeFilterCount,
        toggleSelectAll,
        toggleSelectRow,
        resetFilters,
        handleExport,

        // Create / Edit Form
        isEditing,
        formKecamatanId,
        formData,
        startCreateNew,
        startEditKecamatan,
        handleSaveForm,
        deleteKecamatan,

        // RPH & EWS
        rphList,
        toggleRphStatus,
        ewsParams,
        saveEwsThresholds,
        recalculateZonasi,
        broadcastEwsAlert,

        // Profile & Navigation
        profileSettings,
        isSavingProfile,
        saveProfileSettings,
        handleLogout,
        goToPublicPortal,
        goToDinasMap,
    };
}
