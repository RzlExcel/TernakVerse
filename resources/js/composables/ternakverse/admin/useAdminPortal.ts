import { ref, computed, watch, onMounted, provide, type Ref, type ComputedRef } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { KECAMATAN_LIST, type ConversionFactorsPolicy, type KecamatanData } from '../../../data/banyumasData';
import { getCsrfToken, refreshCsrfToken } from '../../../lib/csrf';
import { usePermissions } from '../usePermissions';
import type { User } from '../../../types/auth';

export type KecamatanDataSource = Ref<KecamatanData[]> | ComputedRef<KecamatanData[]> | (() => KecamatanData[]);

export interface AdminKecamatanData extends KecamatanData {
    produksi_daging_kg: number;
    produksi_susu_liter: number;
    produksi_telur_butir: number;
    is_unhydrated?: boolean;
}

function zeroKecamatanBase(k: KecamatanData): KecamatanData {
    return {
        ...k,
        zona: 'aman',
        ayam_potong: 0,
        ayam_petelur: 0,
        ayam_broiler: 0,
        ayam_layer: 0,
        kambing: 0,
        kambing_perah: 0,
        domba: 0,
        sapi_perah: 0,
        sapi_potong: 0,
        jantan: 0,
        betina: 0,
        populasi_total: 0,
        telur_ayam: 0,
        daging_ayam: 0,
        daging_sapi: 0,
        daging_kambing: 0,
        daging_domba: 0,
        susu_sapi: 0,
        susu_kambing: 0,
        susu_domba: 0,
        susu_liter: 0,
        produksi_total: 0,
        pmk: 0,
        lsd: 0,
        kasus_total: 0,
        poskeswan: 0,
        puskeswan: 0,
        rph: 0,
        pasar_hewan: 0,
        fasilitas_total: 0,
        luas_hmt_ha: 0,
        last_updated: undefined,
    };
}

function zeroAdminKecamatan(k: KecamatanData): AdminKecamatanData {
    return {
        ...zeroKecamatanBase(k),
        produksi_daging_kg: 0,
        produksi_susu_liter: 0,
        produksi_telur_butir: 0,
        is_unhydrated: true,
    };
}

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
    populationFields?: string[];
    nama: string;
    kode_kec: string;
    desa_id?: number | null;
    desa_nama?: string;
    desa_has_population_record?: boolean | null;
    desa_has_disease_record?: boolean | null;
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

export interface EwsParameterRow {
    id: number;
    penyakit_id: number;
    penyakit_kode: string;
    penyakit_nama: string;
    jendelaHari: number;
    ambangKuningMin: number;
    ambangKuningMaks: number;
    ambangMerahMin: number;
}

export interface AdminEwsThresholds {
    ambang_kuning_min: number;
    ambang_kuning_maks: number;
    ambang_merah_min: number;
    jendela_hari_aktif?: number;
    penyakit_kode?: string;
}

export interface AdminEwsControls {
    ewsParameterRows: Ref<EwsParameterRow[]>;
    selectedEwsParameterId: Ref<number | null>;
    selectEwsParameter: (id: number) => void;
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
    population_classes?: KecamatanData['population_classes'];
    population_pending?: KecamatanData['population_pending'];
    population_values?: KecamatanData['population_values'];
    population_sources?: KecamatanData['population_source_quarters'];
    population_multi_quarter?: KecamatanData['population_multi_quarter'];
    kode_kecamatan?: string;
    kdcpum?: string;
    nama_kecamatan?: string;
    wadmkc?: string;
    tahun?: number | string;
    kasus_tahun?: number | string;
    luas_hmt_ha?: number | null;
    luas_wilayah_km2?: number | null;
    last_updated?: string | null;
    poskeswan?: number;
    rph?: number;
    pasar_hewan?: number;
    fasilitas?: {
        poskeswan?: number;
        rph?: number;
        pasar_hewan?: number;
    };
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
        kambing_perah?: number;
        domba?: number;
        ayam_potong?: number;
        ayam_telur?: number;
        ayam_petelur?: number;
        jantan?: number;
        betina?: number;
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

    interface PortalUrls {
        prefix: string;
        login: string;
        login_post: string;
        logout_post: string;
        dinas: string;
        dashboard: string;
        admin: string;
        audit: string;
    }

    const portalUrls = computed<PortalUrls>(() => {
        const raw = (page?.props as { portal_urls?: Partial<PortalUrls> } | undefined)?.portal_urls;
        return {
            prefix: raw?.prefix || '/internal',
            login: raw?.login || '/internal/login',
            login_post: raw?.login_post || '/internal/login',
            logout_post: raw?.logout_post || '/internal/logout',
            dinas: raw?.dinas || '/internal/dinas',
            dashboard: raw?.dashboard || '/dinas/dashboard',
            admin: raw?.admin || '/internal/admin',
            audit: raw?.audit || '/admin/audit-logs',
        };
    });

    const isSuperAdmin = computed<boolean>(() => {
        const u = authUser.value;
        return u?.role === 'superadmin' || u?.is_superadmin === true;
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
    const selectedTahun = ref<number>(new Date().getFullYear());
    const selectedTriwulan = ref<string>(`TW${Math.floor(new Date().getMonth() / 3) + 1}`);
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
    const kecamatanList = ref<KecamatanData[]>(KECAMATAN_LIST.map(zeroKecamatanBase));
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

    const activeYearFilter = ref<number | 'all'>('all');
    const dashboardTriwulan = ref<'all' | 1 | 2 | 3 | 4>('all');
    const yearGeoFeatures = ref<PetaKecamatanFeature[] | null>(null);
    const yearGeoMetadata = ref<{
        tahun?: number | string;
        available_years?: number[];
        updated_at?: string;
        conversion_factors?: ConversionFactorsPolicy;
        ews_thresholds?: {
            ambang_kuning_min?: number;
            ambang_kuning_maks?: number;
            ambang_merah_min?: number;
            jendela_hari_aktif?: number;
            penyakit_kode?: string;
        } | null;
        kpi_growth?: { populasi?: number | null; produksi?: number | null } | null;
    } | null>(null);
    const availableYears = computed<number[]>(() => {
        const raw = yearGeoMetadata.value?.available_years;
        if (Array.isArray(raw) && raw.length > 0) {
            const parsed = Array.from(
                new Set(
                    raw
                        .map(y => Number(y))
                        .filter(y => Number.isInteger(y) && y >= 2000 && y <= 2100)
                )
            ).sort((a, b) => b - a);
            if (parsed.length > 0) {
                return parsed;
            }
        }
        const currentYear = new Date().getFullYear();
        return [currentYear, currentYear - 1, currentYear - 2];
    });
    const mapUpdatedAt = computed(() => yearGeoMetadata.value?.updated_at);
    provide('adminConversionFactors', computed(() => yearGeoMetadata.value?.conversion_factors));
    provide('adminAvailableYears', availableYears);
    provide('adminActiveYearFilter', activeYearFilter);
    const kpiGrowth = computed(() => yearGeoMetadata.value?.kpi_growth ?? null);
    provide('adminKpiGrowth', kpiGrowth);
    provide('adminRefreshPopulationData', () => {
        dataVersion.value++;
    });
    const isFetchingYearGeo = ref(false);
    let yearFetchSequence = 0;

    function handleYearFilter(year: number | 'all'): void {
        activeYearFilter.value = year;
        selectedTahun.value = typeof year === 'number' ? year : new Date().getFullYear();
    }

    async function fetchKecamatanByYear(
        year: number | 'all',
        triwulan: string | number = dashboardTriwulan.value
    ): Promise<void> {
        const requestSeq = ++yearFetchSequence;
        isFetchingYearGeo.value = true;
        try {
            const params = new URLSearchParams({ mode_populasi: 'terbaru' });
            params.set('tahun', String(year));
            const trimmedTriwulan = String(triwulan ?? '').trim().toLowerCase();
            if (trimmedTriwulan !== '' && trimmedTriwulan !== 'all' && trimmedTriwulan !== 'semua') {
                params.set('triwulan', String(parseTriwulanNumber(triwulan)));
            }

            const response = await fetch(
                `/api/v1/internal/peta/kabupaten?${params.toString()}`,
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

    watch([activeYearFilter, dashboardTriwulan, dataVersion], ([year, tw], [, , prevVersion]) => {
        void fetchKecamatanByYear(year, tw);
        if (dataVersion.value !== prevVersion) {
            void loadRphFacilities();
            void loadAuditLogs();
        }
    });

    onMounted(() => {
        void fetchKecamatanByYear(activeYearFilter.value, dashboardTriwulan.value);
        void loadRphFacilities();
        void loadAuditLogs();
    });

    const activeKecamatanList = computed<AdminKecamatanData[]>(() => {
        const base = kecamatanList.value;
        const features = yearGeoFeatures.value;
        if (!features || features.length === 0) {
            return base.map(zeroAdminKecamatan);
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

        return base.map((k): AdminKecamatanData => {
            const props =
                byCode.get(normalizeKecamatanCode(k.kode_kec)) ??
                byName.get(normalizeKecamatanName(k.nama));
            if (!props) {
                return zeroAdminKecamatan(k);
            }

            const pop = props.populasi;
            const prod = props.produksi;
            const keswan = props.kesehatan_hewan;

            const sapiPotong = toFiniteNumber(pop?.sapi_potong, 0);
            const sapiPerah = toFiniteNumber(pop?.sapi_perah, 0);
            const kambing = toFiniteNumber(pop?.kambing, 0);
            const kambingPerah = toFiniteNumber(pop?.kambing_perah, 0);
            const domba = toFiniteNumber(pop?.domba, 0);
            const ayamPotong = toFiniteNumber(pop?.ayam_potong, 0);
            const ayamPetelur = toFiniteNumber(pop?.ayam_telur ?? pop?.ayam_petelur, 0);
            const jantan = toFiniteNumber(pop?.jantan, 0);
            const betina = toFiniteNumber(pop?.betina, 0);
            const populasiTotal = toFiniteNumber(
                pop?.total ?? props.total_populasi,
                sapiPotong + sapiPerah + kambing + kambingPerah + domba + ayamPotong + ayamPetelur
            );

            const dagingSapi = toFiniteNumber(prod?.daging_sapi, 0);
            const dagingAyam = toFiniteNumber(prod?.daging_ayam, 0);
            const dagingKambing = toFiniteNumber(prod?.daging_kambing, 0);
            const dagingDomba = toFiniteNumber(prod?.daging_domba, 0);
            const susuSapi = toFiniteNumber(prod?.susu_sapi, 0);
            const susuKambing = toFiniteNumber(prod?.susu_kambing, 0);
            const susuDomba = toFiniteNumber(prod?.susu_domba, 0);
            const susuLiter = toFiniteNumber(
                prod?.susu_liter ?? props.produksi_susu_liter,
                susuSapi + susuKambing + susuDomba
            );
            const telurAyam = toFiniteNumber(
                prod?.telur_ayam ?? prod?.telur_butir ?? props.produksi_telur_butir,
                0
            );
            const dagingTotal = toFiniteNumber(
                prod?.daging_kg ?? props.produksi_daging_kg,
                dagingSapi + dagingAyam + dagingKambing + dagingDomba
            );
            const produksiTotal = toFiniteNumber(
                prod?.total,
                dagingTotal + susuLiter + telurAyam
            );

            const pmk = toFiniteNumber(keswan?.kasus_pmk, 0);
            const lsd = toFiniteNumber(keswan?.kasus_lsd, 0);
            const kasusTotal = toFiniteNumber(keswan?.kasus_aktif ?? keswan?.total_kasus, pmk + lsd);
            const poskeswan = toFiniteNumber(props.poskeswan ?? props.fasilitas?.poskeswan, 0);
            const rph = toFiniteNumber(props.rph ?? props.fasilitas?.rph, 0);
            const pasarHewan = toFiniteNumber(props.pasar_hewan ?? props.fasilitas?.pasar_hewan, 0);
            const rawYear = Number(props.kasus_tahun ?? keswan?.kasus_tahun ?? props.tahun ?? yearGeoMetadata.value?.tahun);

            return {
                ...k,
                population_classes: props.population_classes,
                population_pending: props.population_pending,
                population_values: props.population_values,
                population_source_quarters: props.population_sources,
                population_multi_quarter: props.population_multi_quarter,
                zona: normalizeZonaStatus(props.status_zonasi_ews ?? props.status_zonasi, 'aman'),
                sapi_potong: sapiPotong,
                sapi_perah: sapiPerah,
                kambing,
                kambing_perah: kambingPerah,
                domba,
                ayam_potong: ayamPotong,
                ayam_petelur: ayamPetelur,
                ayam_broiler: ayamPotong,
                ayam_layer: ayamPetelur,
                jantan,
                betina,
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
                produksi_daging_kg: dagingTotal,
                produksi_susu_liter: susuLiter,
                produksi_telur_butir: telurAyam,
                produksi_total: produksiTotal,
                pmk,
                lsd,
                kasus_total: kasusTotal,
                poskeswan,
                puskeswan: poskeswan,
                rph,
                pasar_hewan: pasarHewan,
                fasilitas_total: poskeswan + rph + pasarHewan,
                luas_hmt_ha: props.luas_hmt_ha !== undefined && props.luas_hmt_ha !== null
                    ? toFiniteNumber(props.luas_hmt_ha, 0)
                    : undefined,
                luas_wilayah_km2: props.luas_wilayah_km2 !== undefined && props.luas_wilayah_km2 !== null
                    ? toFiniteNumber(props.luas_wilayah_km2, k.luas_wilayah_km2 ?? 0)
                    : k.luas_wilayah_km2,
                last_updated: props.last_updated ?? undefined,
                kasus_tahun: Number.isFinite(rawYear) && rawYear > 2000 ? rawYear : (activeYearFilter.value === 'all' ? undefined : activeYearFilter.value),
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
    const importErrors = ref<string[]>([]);
    const importSummary = ref<string | null>(null);
    const isImporting = ref(false);

    function clearImportErrors(): void {
        importErrors.value = [];
        importSummary.value = null;
    }

    provide('adminImportState', {
        errors: importErrors,
        summary: importSummary,
        isImporting,
        clearErrors: clearImportErrors,
    });

    // ----------------------------------------------------
    // AUDIT TRAIL LOG FEED (PRD FR-SYS-01)
    // ----------------------------------------------------
    const auditLogs = ref<AuditLogItem[]>([]);

    function mapServerAuditAction(rawAction?: string | null): AuditLogItem['action'] {
        const action = String(rawAction ?? '').toUpperCase().trim();
        if (action === 'CREATE' || action === 'INSERT') return 'INSERT';
        if (action === 'DELETE') return 'DELETE';
        if (action === 'CONFIG_CHANGE' || action === 'CALCULATE') return 'CALCULATE';
        if (action === 'EXPORT') return 'EXPORT';
        if (action === 'BROADCAST') return 'BROADCAST';
        return 'UPDATE';
    }

    function formatAuditTime(rawDate?: string | null): string {
        if (!rawDate) return 'Baru saja';
        const parsed = new Date(rawDate);
        if (Number.isNaN(parsed.getTime())) return rawDate;
        return parsed.toLocaleString('id-ID', {
            day: '2-digit',
            month: 'short',
            hour: '2-digit',
            minute: '2-digit',
        });
    }

    async function loadAuditLogs(): Promise<void> {
        if (typeof window === 'undefined' || !can('audit.view') || !isSuperAdmin.value) {
            return;
        }
        try {
            const response = await fetch('/api/v1/internal/admin/audit-logs?per_page=10', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) return;

            const payload = (await response.json().catch(() => null)) as {
                data?: Array<{
                    id?: number;
                    action?: string;
                    table_name?: string;
                    record_id?: number | string | null;
                    created_at?: string;
                    user?: { nama?: string; name?: string } | null;
                }>;
            } | null;

            const rows = Array.isArray(payload?.data) ? payload.data.slice(0, 10) : [];
            auditLogs.value = rows.map((row, index) => {
                const action = mapServerAuditAction(row.action);
                const tableName = row.table_name || 'sistem';
                const recordSuffix =
                    row.record_id !== null && row.record_id !== undefined && String(row.record_id) !== ''
                        ? ` #${row.record_id}`
                        : '';
                return {
                    id: toFiniteNumber(row.id, index + 1),
                    user: row.user?.nama || row.user?.name || 'Sistem',
                    action,
                    table: tableName,
                    detail: `${String(row.action || action).toUpperCase()} pada ${tableName}${recordSuffix}`,
                    time: formatAuditTime(row.created_at),
                    status: action === 'DELETE' ? 'WARNING' : 'SUCCESS',
                };
            });
        } catch {
            // Biarkan feed kosong jika jaringan tidak tersedia
        }
    }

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

    function normalizeKodeDesa(kode?: string | null): string {
        return String(kode ?? '')
            .toLowerCase()
            .replace(/[^a-z0-9]/g, '')
            .trim();
    }

    function normalizeNamaDesa(nama?: string | null): string {
        return String(nama ?? '')
            .toLowerCase()
            .replace(/^(desa|kelurahan|kel\.?)\s+/i, '')
            .replace(/\s+/g, ' ')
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
        clearImportErrors();
        if (!importedRows || importedRows.length === 0) {
            importErrors.value = ['Tidak ada baris data yang valid untuk diimpor.'];
            importSummary.value = 'Impor dibatalkan';
            showToast('Tidak ada baris data yang valid untuk diimpor.');
            return;
        }

        interface ImportDesaOption {
            id: number;
            kode_desa: string;
            nama_desa: string;
            jenis: string;
        }

        const desaListCache = new Map<string, ImportDesaOption[]>();

        async function fetchDesaListForDistrict(district: KecamatanData): Promise<ImportDesaOption[]> {
            const cacheKey = normalizeKodeKec(district.kode_kec) || normalizeNamaKec(district.nama);
            const cached = desaListCache.get(cacheKey);
            if (cached) return cached;

            const params = new URLSearchParams();
            if (district.kode_kec) params.set('kode_kec', district.kode_kec);
            if (district.nama) params.set('nama', district.nama);

            const response = await fetch(`/admin/api/survey-quarterly/desa?${params.toString()}`, {
                method: 'GET',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const body = (await response.json().catch(() => null)) as {
                status?: string;
                message?: string;
                data?: { desa_list?: ImportDesaOption[] };
            } | null;

            if (!response.ok || body?.status !== 'success' || !Array.isArray(body.data?.desa_list)) {
                throw new Error(body?.message || `Gagal memuat daftar desa untuk Kecamatan ${district.nama}`);
            }

            desaListCache.set(cacheKey, body.data.desa_list);
            return body.data.desa_list;
        }

        isImporting.value = true;
        try {
            const canWritePop = canAny(['population.create', 'population.update']);
            const canWriteDisease = canAny(['disease.create', 'disease.update']);
            const aliases: Record<string, string> = { ayam_potong: 'ayam_broiler', ayam_layer: 'ayam_petelur' };
            const population = ['sapi_potong', 'sapi_perah', 'kambing', 'kambing_perah', 'domba', 'ayam_potong', 'ayam_layer'];
            let saved = 0;
            const errors: string[] = [];

            for (const [index, row] of importedRows.entries()) {
                try {
                    const district = activeKecamatanList.value.find(
                        k =>
                            (row.kode_kec && normalizeKodeKec(String(row.kode_kec)) === normalizeKodeKec(k.kode_kec)) ||
                            (row.nama && normalizeNamaKec(String(row.nama)) === normalizeNamaKec(k.nama))
                    );
                    if (!district) {
                        throw new Error('Kecamatan tidak ditemukan');
                    }

                    const payload: Record<string, unknown> = {
                        nama: district.nama,
                        kode_kec: district.kode_kec,
                        tahun: typeof activeYearFilter.value === 'number' ? activeYearFilter.value : selectedTahun.value,
                        triwulan: parseTriwulanNumber(selectedTriwulan.value),
                    };

                    const fields = population.filter(key => row[key] != null && row[key] !== '');
                    const rawDesaId = row.desa_id;
                    const hasDesaId = rawDesaId !== null && rawDesaId !== undefined && rawDesaId !== '';
                    const rawKodeDesa =
                        row.kode_desa !== null && row.kode_desa !== undefined ? String(row.kode_desa).trim() : '';
                    const rawNamaDesa =
                        row.nama_desa !== null && row.nama_desa !== undefined ? String(row.nama_desa).trim() : '';
                    const hasAnyDesaRef = hasDesaId || Boolean(rawKodeDesa) || Boolean(rawNamaDesa);

                    if (fields.length > 0 && !canWritePop) {
                        throw new Error('Anda tidak memiliki izin input populasi');
                    }
                    if (fields.length > 0 && !hasAnyDesaRef) {
                        throw new Error('Desa wajib diisi (desa_id, kode_desa, atau nama_desa) untuk data populasi');
                    }

                    if (hasAnyDesaRef) {
                        const desaList = await fetchDesaListForDistrict(district);
                        let matchedDesa: ImportDesaOption | undefined;

                        if (hasDesaId) {
                            const parsedId = Number(rawDesaId);
                            if (!Number.isInteger(parsedId) || parsedId < 1) {
                                throw new Error(`desa_id '${String(rawDesaId)}' tidak valid`);
                            }
                            matchedDesa = desaList.find(d => d.id === parsedId);
                            if (!matchedDesa) {
                                throw new Error(`desa_id ${parsedId} tidak ditemukan pada Kecamatan ${district.nama}`);
                            }
                        } else if (rawKodeDesa) {
                            const targetKode = normalizeKodeDesa(rawKodeDesa);
                            const matches = desaList.filter(d => normalizeKodeDesa(d.kode_desa) === targetKode);
                            if (matches.length === 0) {
                                throw new Error(`kode_desa '${rawKodeDesa}' tidak ditemukan pada Kecamatan ${district.nama}`);
                            }
                            if (matches.length > 1) {
                                throw new Error(`kode_desa '${rawKodeDesa}' ambigu pada Kecamatan ${district.nama}`);
                            }
                            matchedDesa = matches[0];
                        } else if (rawNamaDesa) {
                            const targetNama = normalizeNamaDesa(rawNamaDesa);
                            const matches = desaList.filter(d => normalizeNamaDesa(d.nama_desa) === targetNama);
                            if (matches.length === 0) {
                                throw new Error(`nama_desa '${rawNamaDesa}' tidak ditemukan pada Kecamatan ${district.nama}`);
                            }
                            if (matches.length > 1) {
                                throw new Error(
                                    `nama_desa '${rawNamaDesa}' ambigu pada Kecamatan ${district.nama}; gunakan desa_id atau kode_desa`
                                );
                            }
                            matchedDesa = matches[0];
                        }

                        if (!matchedDesa) {
                            throw new Error(`Desa tidak ditemukan pada Kecamatan ${district.nama}`);
                        }

                        if (
                            hasDesaId &&
                            rawKodeDesa &&
                            normalizeKodeDesa(matchedDesa.kode_desa) !== normalizeKodeDesa(rawKodeDesa)
                        ) {
                            throw new Error(
                                `kode_desa '${rawKodeDesa}' tidak cocok dengan desa_id ${matchedDesa.id} (${matchedDesa.nama_desa})`
                            );
                        }
                        if (
                            (hasDesaId || rawKodeDesa) &&
                            rawNamaDesa &&
                            normalizeNamaDesa(matchedDesa.nama_desa) !== normalizeNamaDesa(rawNamaDesa)
                        ) {
                            throw new Error(
                                `nama_desa '${rawNamaDesa}' tidak cocok dengan ${matchedDesa.nama_desa} (Kecamatan ${district.nama})`
                            );
                        }

                        payload.desa_id = matchedDesa.id;
                    }

                    const diseaseFields = canWriteDisease
                        ? ['pmk', 'lsd'].filter(key => row[key] != null && row[key] !== '')
                        : [];
                    if (fields.length === 0 && diseaseFields.length === 0) {
                        throw new Error('Tidak ada kolom survei yang dapat disimpan');
                    }

                    for (const key of [...fields, ...diseaseFields]) {
                        const value = row[key];
                        if (typeof value !== 'number' || !Number.isInteger(value) || value < 0) {
                            throw new Error(`Nilai tidak valid untuk ${key}`);
                        }
                        payload[aliases[key] ?? key] = value;
                    }

                    const response = await fetchWithCsrf('/admin/api/survey-quarterly', {
                        method: 'POST',
                        body: JSON.stringify(payload),
                    });
                    if (!response.ok) {
                        const errBody = (await response.json().catch(() => null)) as { message?: string } | null;
                        throw new Error(errBody?.message ?? 'Penyimpanan gagal');
                    }
                    saved++;
                } catch (error) {
                    errors.push(`Baris ${index + 2}: ${error instanceof Error ? error.message : 'Penyimpanan gagal'}`);
                }
            }

            if (saved > 0) {
                await fetchKecamatanByYear(activeYearFilter.value);
            }

            if (errors.length > 0) {
                importErrors.value = errors;
                importSummary.value = `${saved} baris tersimpan, ${errors.length} baris gagal.`;
                isImportModalOpen.value = true;
                showToast(`${saved} baris tersimpan, ${errors.length} baris gagal. Periksa daftar error di modal impor.`);
            } else {
                isImportModalOpen.value = false;
                showToast(`${saved} baris berhasil diimpor dan disinkronkan.`);
            }
        } finally {
            isImporting.value = false;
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
            const ayamPetelur = k.ayam_petelur ?? k.ayam_layer ?? 0;
            const kambingPerah = k.kambing_perah ?? 0;
            const susuLiter = k.susu_liter ?? k.susu_sapi ?? 0;
            const total =
                k.populasi_total ??
                ((k.sapi_potong || 0) +
                    (k.sapi_perah || 0) +
                    (k.kambing || 0) +
                    kambingPerah +
                    (k.domba || 0) +
                    ayamBroiler +
                    ayamPetelur);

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
                escapeSpreadsheetCell(k.last_updated || '-', isExcel),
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
        populationFields: [],
        nama: '',
        kode_kec: '',
        desa_id: null,
        desa_nama: '',
        desa_has_population_record: null,
        desa_has_disease_record: null,
        zona: 'aman',
        kategori_utama: 'Sapi Potong',
        tahun: selectedTahun.value,
        triwulan: parseTriwulanNumber(selectedTriwulan.value),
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
        catatan: '',
    });

    function startCreateNew(): void {
        isEditing.value = false;
        formKecamatanId.value = '';
        const defaultYear =
            typeof activeYearFilter.value === 'number'
                ? activeYearFilter.value
                : selectedTahun.value || new Date().getFullYear();
        formData.value = {
            populationFields: [],
            nama: '',
            kode_kec: '',
            desa_id: null,
            desa_nama: '',
            desa_has_population_record: null,
            desa_has_disease_record: null,
            zona: 'aman',
            kategori_utama: 'Sapi Potong',
            tahun: defaultYear,
            triwulan: parseTriwulanNumber(selectedTriwulan.value),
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
            catatan: '',
        };
        selectTab('create');
    }

    function startEditKecamatan(kec: KecamatanData): void {
        isEditing.value = true;
        formKecamatanId.value = kec.id;
        formData.value = {
            populationFields: [],
            nama: kec.nama,
            kode_kec: kec.kode_kec,
            desa_id: null,
            desa_nama: '',
            desa_has_population_record: null,
            desa_has_disease_record: null,
            zona: kec.zona,
            kategori_utama: kec.sapi_perah > kec.sapi_potong ? 'Sapi Perah' : 'Sapi Potong',
            tahun: kec.tahun ?? selectedTahun.value,
            triwulan: kec.triwulan ?? parseTriwulanNumber(selectedTriwulan.value),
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

    async function handleSaveForm(createAnother: boolean = false): Promise<void> {
        if (!formData.value.nama.trim()) {
            showToast('Nama Kecamatan wajib diisi!');
            return;
        }

        const existingRecord = kecamatanList.value.find(
            k =>
                (formKecamatanId.value && k.id === formKecamatanId.value) ||
                (formData.value.kode_kec &&
                    normalizeKodeKec(k.kode_kec) === normalizeKodeKec(formData.value.kode_kec)) ||
                normalizeNamaKec(k.nama) === normalizeNamaKec(formData.value.nama)
        );

        const thn = Number(
            formData.value.tahun ||
                (typeof activeYearFilter.value === 'number' ? activeYearFilter.value : selectedTahun.value) ||
                new Date().getFullYear()
        );
        const tw = Number(formData.value.triwulan || parseTriwulanNumber(selectedTriwulan.value));
        const isEdit = isEditing.value || Boolean(formKecamatanId.value);
        const hasSelectedDesa =
            typeof formData.value.desa_id === 'number' &&
            Number.isInteger(formData.value.desa_id) &&
            formData.value.desa_id > 0;
        let canWritePop = isEdit ? can('population.update') : can('population.create');
        let canWriteDisease = isEdit ? can('disease.update') : can('disease.create');
        if (hasSelectedDesa) {
            const popExistsForDesa = formData.value.desa_has_population_record;
            const disExistsForDesa = formData.value.desa_has_disease_record;
            canWritePop =
                typeof popExistsForDesa === 'boolean'
                    ? popExistsForDesa
                        ? can('population.update')
                        : can('population.create')
                    : isEdit
                      ? can('population.update')
                      : can('population.create');
            canWriteDisease =
                typeof disExistsForDesa === 'boolean'
                    ? disExistsForDesa
                        ? can('disease.update')
                        : can('disease.create')
                    : isEdit
                      ? can('disease.update')
                      : can('disease.create');
        }

        // Sinkronisasi data survei triwulanan ke API backend (scoped ke domain izin aktif)
        const payload: Record<string, unknown> = {
            ...(formKecamatanId.value
                ? { kecamatan_id: formKecamatanId.value }
                : existingRecord?.kode_kec
                  ? { kecamatan_id: existingRecord.kode_kec }
                  : {}),
            ...(hasSelectedDesa ? { desa_id: formData.value.desa_id } : {}),
            nama: formData.value.nama,
            kode_kec: formData.value.kode_kec || existingRecord?.kode_kec || '',
            tahun: thn,
            triwulan: tw,
        };
        if (canWritePop && hasSelectedDesa) {
            for (const field of new Set(formData.value.populationFields ?? [])) {
                const value = formData.value[field as keyof AdminFormData];
                if (typeof value === 'number' && Number.isFinite(value)) {
                    if (value < 0) {
                        showToast(`Nilai populasi untuk ${field} tidak boleh negatif.`);
                        return;
                    }
                    payload[field] = value;
                } else {
                    showToast(`Nilai populasi untuk ${field} harus berupa angka (gunakan 0 jika tidak ada).`);
                    return;
                }
            }
        }
        if (!hasSelectedDesa && (can('population.update') || can('webgis.manage_layers'))) {
            if (typeof formData.value.luas_hmt_ha === 'number' && Number.isFinite(formData.value.luas_hmt_ha)) {
                payload.luas_hmt_ha = formData.value.luas_hmt_ha;
            }
        }
        if (canWriteDisease) {
            payload.pmk = formData.value.pmk;
            payload.lsd = formData.value.lsd;
            payload.zona = formData.value.zona;
        }

        try {
            const response = await fetchWithCsrf('/admin/api/survey-quarterly', {
                method: 'POST',
                body: JSON.stringify(payload),
            });

            const result = (await response.json().catch(() => null)) as {
                status?: string;
                message?: string;
                errors?: Record<string, string[] | string>;
            } | null;

            if (!response.ok) {
                let serverError = result?.message || '';
                if (result?.errors && typeof result.errors === 'object') {
                    const firstErrors = Object.values(result.errors)
                        .flatMap(v => (Array.isArray(v) ? v : [v]))
                        .filter((v): v is string => typeof v === 'string' && v.trim() !== '');
                    if (firstErrors.length > 0) {
                        serverError = firstErrors[0];
                    }
                }
                if (!serverError) {
                    serverError =
                        response.status === 403
                            ? 'Akses ditolak (403): Anda tidak memiliki izin untuk menyimpan data ini.'
                            : response.status === 422
                              ? 'Validasi gagal (422): Periksa kembali isian formulir Anda.'
                              : 'Gagal menyinkronkan data ke basis data.';
                }
                showToast(serverError);
                return;
            }

            const desaName = formData.value.desa_nama?.trim();
            const desaTargetLabel = desaName
                ? `Desa ${desaName} (${formData.value.nama})`
                : `Desa #${formData.value.desa_id} (${formData.value.nama})`;

            auditLogs.value.unshift({
                id: Date.now(),
                user: actorLabel.value,
                action: isEdit ? 'UPDATE' : 'INSERT',
                table: 'populasi_ternak',
                detail: hasSelectedDesa
                    ? `${isEdit ? 'Pembaruan' : 'Pencatatan'} data ${desaTargetLabel} (Tahun ${thn} TW ${tw})`
                    : `${isEdit ? 'Pembaruan' : 'Pencatatan'} data Kecamatan ${formData.value.nama} (Tahun ${thn} TW ${tw})`,
                time: 'Baru saja',
                status: 'SUCCESS',
            });

            dataVersion.value++;
            await fetchKecamatanByYear(activeYearFilter.value);

            showToast(
                result?.message ||
                    (hasSelectedDesa
                        ? isEdit
                            ? `Data ${desaTargetLabel} berhasil diperbarui.`
                            : `Data ${desaTargetLabel} berhasil disimpan.`
                        : isEdit
                          ? `Data ${formData.value.nama} berhasil diperbarui.`
                          : `Data Kecamatan ${formData.value.nama} berhasil disimpan.`)
            );

            if (createAnother && canAny(['population.create', 'disease.create'])) {
                startCreateNew();
            } else {
                selectTab('data');
            }
        } catch {
            showToast('Gagal menghubungi server saat menyimpan data. Perubahan belum tersimpan.');
        }
    }

    async function deleteKecamatan(kec: KecamatanData): Promise<void> {
        if (activeYearFilter.value === 'all') {
            showToast('Pilih tahun spesifik terlebih dahulu sebelum mereset data kecamatan (filter aktif: Semua Periode).');
            return;
        }
        const tahun =
            typeof activeYearFilter.value === 'number'
                ? activeYearFilter.value
                : selectedTahun.value || new Date().getFullYear();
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
    // Live Sync dari /api/v1/public/rph
    // ----------------------------------------------------
    const rphList = ref<RphFacility[]>([]);

    function normalizeFacilityType(raw?: string | null): RphFacility['tipe'] {
        const val = String(raw ?? '').toLowerCase().trim();
        if (val.includes('puskeswan') || val.includes('poskeswan')) return 'Puskeswan';
        if (val.includes('pasar')) return 'Pasar Hewan';
        return 'RPH';
    }

    function normalizeFacilityStatus(
        statusOperasional?: string | null,
        statusAktif?: boolean | number | null
    ): RphFacility['status'] {
        if (typeof statusAktif === 'boolean') {
            return statusAktif ? 'Aktif Operasional' : 'Pemeliharaan Terjadwal';
        }
        const val = String(statusOperasional ?? '').toLowerCase().trim();
        if (val === 'aktif' || val === 'aktif operasional' || val === 'operasional' || val === 'active') {
            return 'Aktif Operasional';
        }
        return 'Pemeliharaan Terjadwal';
    }

    async function loadRphFacilities(): Promise<void> {
        if (typeof window === 'undefined') return;
        try {
            const response = await fetch('/api/v1/internal/admin/rph', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            if (!response.ok) return;

            const payload = (await response.json().catch(() => null)) as {
                features?: Array<{
                    id?: number | string;
                    geometry?: { coordinates?: [number, number] } | null;
                    properties?: {
                        id?: number | string;
                        kecamatan_id?: number | string;
                        kecamatan?: string | { nama_kecamatan?: string; nama?: string };
                        nama_rph?: string;
                        nama?: string;
                        tipe_fasilitas?: string;
                        tipe?: string;
                        alamat_lengkap?: string;
                        wilayah_binaan?: string;
                        hari_pasaran?: string;
                        jenis_pengelola?: string;
                        pengelola?: string;
                        jenis_hewan_potong?: string;
                        jenis?: string;
                        kapasitas_potong_ekor_hari?: number;
                        kapasitas?: number;
                        status_operasional?: string;
                        status_aktif?: boolean | number;
                        aktif?: boolean | number;
                        lat?: number;
                        lng?: number;
                    };
                }>;
                data?: Array<Record<string, unknown>>;
            } | null;

            const rawFeatures = Array.isArray(payload?.features) ? payload.features : [];
            if (rawFeatures.length > 0) {
                rphList.value = rawFeatures.map((feature, index): RphFacility => {
                    const p = feature.properties ?? {};
                    const coords = Array.isArray(feature.geometry?.coordinates)
                        ? feature.geometry.coordinates
                        : null;
                    const tipe = normalizeFacilityType(p.tipe_fasilitas ?? p.tipe);
                    const kecName =
                        typeof p.kecamatan === 'string'
                            ? p.kecamatan
                            : p.kecamatan?.nama_kecamatan ||
                              p.kecamatan?.nama ||
                              p.alamat_lengkap ||
                              (p.kecamatan_id ? `Kecamatan #${p.kecamatan_id}` : 'Kab. Banyumas');

                    return {
                        id: toFiniteNumber(feature.id ?? p.id, index + 1),
                        nama: String(p.nama_rph ?? p.nama ?? `Fasilitas #${index + 1}`),
                        kecamatan: kecName,
                        pengelola: String(p.jenis_pengelola ?? p.pengelola ?? 'Dinas Pertanian Kabupaten Banyumas'),
                        kapasitas: toFiniteNumber(p.kapasitas_potong_ekor_hari ?? p.kapasitas, 0),
                        jenis: String(p.jenis_hewan_potong ?? p.jenis ?? (tipe === 'Puskeswan' ? 'Pelayanan Kesehatan Hewan' : 'Sapi & Kambing')),
                        status: normalizeFacilityStatus(
                            p.status_operasional,
                            typeof p.status_aktif === 'boolean'
                                ? p.status_aktif
                                : typeof p.aktif === 'boolean'
                                  ? p.aktif
                                  : null
                        ),
                        lat: toFiniteNumber(coords ? coords[1] : p.lat, -7.45),
                        lng: toFiniteNumber(coords ? coords[0] : p.lng, 109.24),
                        tipe,
                        alamat_lengkap: p.alamat_lengkap || undefined,
                        hari_pasaran: p.hari_pasaran || undefined,
                        wilayah_binaan: p.wilayah_binaan || undefined,
                    };
                });
            } else if (Array.isArray(payload?.data)) {
                rphList.value = payload.data.map((row, index): RphFacility => {
                    const tipe = normalizeFacilityType(String(row.tipe_fasilitas ?? row.tipe ?? 'RPH'));
                    const kecObj = row.kecamatan as { nama_kecamatan?: string; nama?: string } | string | null | undefined;
                    const kecName =
                        typeof kecObj === 'string'
                            ? kecObj
                            : kecObj?.nama_kecamatan ||
                              kecObj?.nama ||
                              (row.alamat_lengkap ? String(row.alamat_lengkap) : null) ||
                              (row.kecamatan_id ? `Kecamatan #${row.kecamatan_id}` : 'Kab. Banyumas');
                    const geomObj = (row.geom_titik ?? row.geojson) as { coordinates?: [number, number] } | null | undefined;
                    const coords = Array.isArray(geomObj?.coordinates) ? geomObj.coordinates : null;

                    return {
                        id: toFiniteNumber(row.id, index + 1),
                        nama: String(row.nama_rph ?? row.nama ?? `Fasilitas #${index + 1}`),
                        kecamatan: kecName,
                        pengelola: String(row.jenis_pengelola ?? row.pengelola ?? 'Dinas Pertanian Kabupaten Banyumas'),
                        kapasitas: toFiniteNumber(row.kapasitas_potong_ekor_hari ?? row.kapasitas, 0),
                        jenis: String(row.jenis_hewan_potong ?? row.jenis ?? (tipe === 'Puskeswan' ? 'Pelayanan Kesehatan Hewan' : 'Sapi & Kambing')),
                        status: normalizeFacilityStatus(
                            row.status_operasional as string | undefined,
                            typeof row.status_aktif === 'boolean'
                                ? row.status_aktif
                                : typeof row.aktif === 'boolean'
                                  ? row.aktif
                                  : null
                        ),
                        lat: toFiniteNumber(coords ? coords[1] : row.lat, -7.45),
                        lng: toFiniteNumber(coords ? coords[0] : row.lng, 109.24),
                        tipe,
                        alamat_lengkap: row.alamat_lengkap ? String(row.alamat_lengkap) : undefined,
                        hari_pasaran: row.hari_pasaran ? String(row.hari_pasaran) : undefined,
                        wilayah_binaan: row.wilayah_binaan ? String(row.wilayah_binaan) : undefined,
                    };
                });
            }
        } catch {
            // Abaikan error jaringan sementara; rphList akan tetap mempertahankan state terakhir
        }
    }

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
    const ewsParameterRows = ref<EwsParameterRow[]>([]);
    const selectedEwsParameterId = ref<number | null>(null);
    const ewsParameterIds = ref<number[]>([]);
    const loadedEwsSnapshot = ref<EwsParameters | null>(null);

    const resolvedEwsThresholds = computed<AdminEwsThresholds>(() => {
        const meta = yearGeoMetadata.value?.ews_thresholds;
        if (meta && typeof meta.ambang_kuning_maks === 'number' && typeof meta.ambang_merah_min === 'number') {
            return {
                ambang_kuning_min: Math.max(1, Number(meta.ambang_kuning_min ?? 1)),
                ambang_kuning_maks: Math.max(1, Number(meta.ambang_kuning_maks)),
                ambang_merah_min: Math.max(2, Number(meta.ambang_merah_min)),
                jendela_hari_aktif: meta.jendela_hari_aktif,
                penyakit_kode: meta.penyakit_kode,
            };
        }
        const kuningMaks = Math.max(1, Number(ewsParams.value.ambangKuningMaks) || 5);
        const merahMin = Math.max(kuningMaks + 1, Number(ewsParams.value.ambangMerahMin) || 6);
        return {
            ambang_kuning_min: Math.max(1, Number(ewsParams.value.ambangKuningMin ?? 1)),
            ambang_kuning_maks: kuningMaks,
            ambang_merah_min: merahMin,
            jendela_hari_aktif: Math.max(1, Number(ewsParams.value.jendelaHari) || 14),
        };
    });
    provide('adminEwsThresholds', resolvedEwsThresholds);

    function selectEwsParameter(id: number): void {
        const target = ewsParameterRows.value.find(r => r.id === id);
        if (!target) return;
        selectedEwsParameterId.value = target.id;
        ewsParams.value = {
            jendelaHari: target.jendelaHari,
            ambangKuningMin: target.ambangKuningMin,
            ambangKuningMaks: target.ambangKuningMaks,
            ambangMerahMin: target.ambangMerahMin,
        };
        loadedEwsSnapshot.value = { ...ewsParams.value };
    }

    provide('adminEwsControls', {
        ewsParameterRows,
        selectedEwsParameterId,
        selectEwsParameter,
    } satisfies AdminEwsControls);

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
        if (typeof window === 'undefined' || !can('ews.view')) return;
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
                data?: Array<{
                    id?: number;
                    penyakit_id?: number;
                    penyakit_kode?: string;
                    penyakit_nama?: string;
                    penyakit?: {
                        id?: number;
                        kode?: string;
                        nama?: string;
                    } | null;
                    ambang_kuning_min?: number;
                    ambang_kuning_maks?: number;
                    ambang_merah_min?: number;
                    jendela_hari_aktif?: number;
                }>;
            } | null;
            const rows = Array.isArray(result?.data) ? result.data : [];
            if (rows.length === 0) return;

            const mappedRows: EwsParameterRow[] = rows
                .map(r => {
                    const id = Number(r.id);
                    if (!Number.isFinite(id) || id <= 0) return null;
                    const kuningMin = Math.max(1, Number(r.ambang_kuning_min ?? 1));
                    const kuningMaks = Math.max(1, Number(r.ambang_kuning_maks ?? 5));
                    const rawMerahMin = Number(r.ambang_merah_min);
                    const merahMin =
                        Number.isFinite(rawMerahMin) && rawMerahMin > kuningMaks
                            ? rawMerahMin
                            : kuningMaks + 1;
                    const jendelaHari = Math.max(1, Number(r.jendela_hari_aktif ?? 14));
                    const kode = String(r.penyakit?.kode ?? r.penyakit_kode ?? `P-${id}`).toUpperCase();
                    const nama = String(r.penyakit?.nama ?? r.penyakit_nama ?? kode);
                    return {
                        id,
                        penyakit_id: Number(r.penyakit_id ?? r.penyakit?.id ?? 0),
                        penyakit_kode: kode,
                        penyakit_nama: nama,
                        jendelaHari,
                        ambangKuningMin: kuningMin,
                        ambangKuningMaks: kuningMaks,
                        ambangMerahMin: merahMin,
                    };
                })
                .filter((row): row is EwsParameterRow => row !== null);

            if (mappedRows.length === 0) return;

            ewsParameterRows.value = mappedRows;
            ewsParameterIds.value = mappedRows.map(r => r.id);

            const currentSelected = mappedRows.find(r => r.id === selectedEwsParameterId.value);
            const pmkRow = mappedRows.find(r => r.penyakit_kode === 'PMK');
            const targetRow = currentSelected ?? pmkRow ?? mappedRows[0];

            selectedEwsParameterId.value = targetRow.id;
            ewsParams.value = {
                jendelaHari: targetRow.jendelaHari,
                ambangKuningMin: targetRow.ambangKuningMin,
                ambangKuningMaks: targetRow.ambangKuningMaks,
                ambangMerahMin: targetRow.ambangMerahMin,
            };
            loadedEwsSnapshot.value = { ...ewsParams.value };
        } catch {
            // Gunakan ambang batas baku ZoningEngineService jika offline
        }
    }

    if (typeof window !== 'undefined' && can('ews.view')) {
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
        effectiveMerahMin: number;
        effectiveJendelaHari: number;
        isParamModified: boolean;
    } {
        const snap = loadedEwsSnapshot.value;
        const effectiveKuningMaks = Math.max(1, Number(ewsParams.value.ambangKuningMaks) || 5);
        const rawMerahMin = Number(ewsParams.value.ambangMerahMin);
        const effectiveMerahMin =
            Number.isFinite(rawMerahMin) && rawMerahMin > effectiveKuningMaks
                ? rawMerahMin
                : effectiveKuningMaks + 1;
        const effectiveJendelaHari = Math.min(90, Math.max(1, Number(ewsParams.value.jendelaHari) || 14));

        ewsParams.value = {
            jendelaHari: effectiveJendelaHari,
            ambangKuningMin: Math.max(1, Number(ewsParams.value.ambangKuningMin ?? 1)),
            ambangKuningMaks: effectiveKuningMaks,
            ambangMerahMin: effectiveMerahMin,
        };

        const isParamModified =
            snap !== null &&
            (snap.ambangKuningMaks !== ewsParams.value.ambangKuningMaks ||
                snap.ambangMerahMin !== ewsParams.value.ambangMerahMin ||
                snap.jendelaHari !== ewsParams.value.jendelaHari);

        return { effectiveKuningMaks, effectiveMerahMin, effectiveJendelaHari, isParamModified };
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
        const { effectiveKuningMaks, effectiveMerahMin, effectiveJendelaHari } = normalizeEwsParams();

        try {
            const targetId = selectedEwsParameterId.value ?? ewsParameterIds.value[0] ?? null;
            const paramPayload =
                targetId !== null
                    ? {
                          parameters: [
                              {
                                  id: targetId,
                                  ambang_kuning_maks: effectiveKuningMaks,
                                  ambang_merah_min: effectiveMerahMin,
                                  jendela_hari_aktif: effectiveJendelaHari,
                              },
                          ],
                      }
                    : {
                          ambang_kuning_maks: effectiveKuningMaks,
                          ambang_merah_min: effectiveMerahMin,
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
            if (targetId !== null) {
                ewsParameterRows.value = ewsParameterRows.value.map(row =>
                    row.id === targetId
                        ? {
                              ...row,
                              jendelaHari: ewsParams.value.jendelaHari,
                              ambangKuningMin: ewsParams.value.ambangKuningMin ?? 1,
                              ambangKuningMaks: ewsParams.value.ambangKuningMaks,
                              ambangMerahMin: ewsParams.value.ambangMerahMin,
                          }
                        : row
                );
            }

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
            } else {
                if (yearGeoMetadata.value) {
                    yearGeoMetadata.value = {
                        ...yearGeoMetadata.value,
                        ews_thresholds: {
                            ...yearGeoMetadata.value.ews_thresholds,
                            ambang_kuning_min: ewsParams.value.ambangKuningMin ?? 1,
                            ambang_kuning_maks: ewsParams.value.ambangKuningMaks,
                            ambang_merah_min: ewsParams.value.ambangMerahMin,
                            jendela_hari_aktif: ewsParams.value.jendelaHari,
                        },
                    };
                }
                void fetchKecamatanByYear(activeYearFilter.value, dashboardTriwulan.value);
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
        const bahayaList = activeKecamatanList.value.filter(k => k.zona === 'bahaya');
        const bahayaCount = bahayaList.length;
        if (bahayaCount === 0) {
            showToast('Tidak ada kecamatan berstatus Zona Merah pada periode aktif saat ini.');
            return;
        }
        const previewNames = bahayaList.slice(0, 3).map(k => k.nama).join(', ');
        const moreSuffix = bahayaCount > 3 ? `, dan ${bahayaCount - 3} wilayah lainnya` : '';
        auditLogs.value.unshift({
            id: Date.now(),
            user: actorLabel.value,
            action: 'BROADCAST',
            table: 'notifikasi_ews',
            detail: `Pencatatan siaran peringatan dini lokal untuk ${bahayaCount} kecamatan Zona Merah (${previewNames}${moreSuffix})`,
            time: 'Baru saja',
            status: 'SUCCESS',
        });
        showToast(
            `Notifikasi siaga lokal dicatat untuk ${bahayaCount} kecamatan Zona Merah (${previewNames}${moreSuffix}). Gateway SMS/WhatsApp eksternal belum terkonfigurasi.`
        );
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
            localStorage.removeItem('ternakverse_chatbot_conv_id');
            localStorage.removeItem('ternakverse_chatbot_session_token');
            localStorage.removeItem('ternakverse_chatbot_messages');
        }
        router.post(portalUrls.value.logout_post);
    }

    function goToPublicPortal(): void {
        router.visit('/?preview=1');
    }

    function goToDinasMap(): void {
        const dinasUrl = (page?.props as { portal_urls?: { dinas?: string } } | undefined)?.portal_urls?.dinas;
        if (dinasUrl) {
            router.visit(dinasUrl);
            return;
        }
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
        dashboardTriwulan,
        selectedMetric,
        activeKategori,
        selectedKecamatanId,
        mapEngine,

        // Data & Logs
        kecamatanList,
        activeKecamatanList,
        activeYearFilter,
        availableYears,
        isFetchingYearGeo,
        mapUpdatedAt,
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
        importErrors,
        importSummary,
        isImporting,
        clearImportErrors,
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
        ewsParameterRows,
        selectedEwsParameterId,
        selectEwsParameter,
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
