<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import type { SharedData, User } from '../../types';
import {
    KECAMATAN_LIST,
    METRIC_LIST,
    KecamatanData,
    MetricDefinition,
    ThematicIntervalItem,
    ConversionFactorsPolicy,
    EwsThresholdPolicy,
    calculateQuantiles,
    formatAngka,
} from '../../data/banyumasData';
import { BANYUMAS_DESA_LIST, getDesaByKecamatan, type DesaData } from '../../data/banyumasDesaData';
import WebGisHeader from '../../components/ternakverse/WebGisHeader.vue';
import EmergencyBanner from '../../components/ternakverse/EmergencyBanner.vue';
import MapSidebar from '../../components/ternakverse/MapSidebar.vue';
import LeafletWebGisMap from '../../components/ternakverse/LeafletWebGisMap.vue';
import SelectedRegionPanel from '../../components/ternakverse/SelectedRegionPanel.vue';
import RegionDetailAnalyticsModal from '../../components/ternakverse/RegionDetailAnalyticsModal.vue';
import DiagnosticBox from '../../components/ternakverse/DiagnosticBox.vue';
import ChatbotDrawer from '../../components/ternakverse/ChatbotDrawer.vue';
import { LogOut, SlidersHorizontal, X, BarChart3, HelpCircle, Database } from 'lucide-vue-next';
import { usePermissions } from '../../composables/ternakverse/usePermissions';

// Autentikasi & Role Pengguna Dinamis
const page = usePage<SharedData>();
const authUser = computed<User | null>(() => page.props.auth?.user ?? null);
const { can } = usePermissions();

const portalUrls = computed(() => {
    const urls = (page.props as Record<string, any>)?.portal_urls ?? {};
    return {
        admin: typeof urls.admin === 'string' && urls.admin.trim() !== '' ? urls.admin : '/internal/admin',
        dashboard: typeof urls.dashboard === 'string' && urls.dashboard.trim() !== '' ? urls.dashboard : '/dinas/dashboard',
        logout_post: typeof urls.logout_post === 'string' && urls.logout_post.trim() !== '' ? urls.logout_post : '/internal/logout',
    };
});

const isAdmin = computed(() => {
    const role = (authUser.value?.role || '').toLowerCase();
    return (
        role === 'superadmin' ||
        role === 'admin' ||
        role === 'admin_dinas' ||
        Boolean(authUser.value?.is_admin) ||
        Boolean(authUser.value?.is_superadmin)
    );
});

const currentRole = computed<'dinas' | 'admin'>(() => {
    return isAdmin.value ? 'admin' : 'dinas';
});

const userName = computed(() => {
    return authUser.value?.nama || authUser.value?.name || 'Petugas Dinas';
});

const userRoleTitle = computed(() => {
    const role = (authUser.value?.role || '').toLowerCase();
    if (role === 'superadmin' || authUser.value?.is_superadmin) return 'Super Admin';
    if (role === 'admin' || role === 'admin_dinas' || authUser.value?.is_admin) return 'Admin Dinas';
    if (
        role === 'staff' ||
        role === 'stakeholder' ||
        authUser.value?.is_staff ||
        authUser.value?.is_stakeholder
    ) {
        return 'Staff Dinas';
    }
    return 'Pengguna';
});

const activeKategori = ref<'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas'>('Populasi');
const selectedMetric = ref<MetricDefinition>(METRIC_LIST[0]);
const currentYear = new Date().getFullYear();
const selectedTahun = ref<number | 'all'>(currentYear);
const selectedTriwulan = ref<'all' | 1 | 2 | 3 | 4>('all');
const availableYears = ref<number[]>([]);
const availableTahunOptions = computed<number[]>(() => {
    const merged = new Set<number>(availableYears.value);
    merged.add(currentYear);
    if (typeof selectedTahun.value === 'number') {
        merged.add(selectedTahun.value);
    }
    return Array.from(merged).sort((a, b) => a - b);
});
let dinasMapFetchSequence = 0;
let desaFetchSequence = 0;
let desaAbortController: AbortController | null = null;
const isDinasMapLoading = ref(false);
const kecamatanList = ref<KecamatanData[]>([]);
const liveDesaByKecamatan = ref<Record<string, DesaData[]>>({});
const thematicIntervals = ref<ThematicIntervalItem[] | undefined>(undefined);
const conversionFactors = ref<ConversionFactorsPolicy | undefined>(undefined);
const ewsThresholds = ref<EwsThresholdPolicy | undefined>(undefined);
const surveilansAntraks = ref<string>('Surveilans Antraks: Belum ada data');
const selectedKecamatanId = ref<string | undefined>(undefined);
const selectedDesaId = ref<string | null>(null);
const mapEngine = ref<'real' | 'vector'>('real');
const leafletMapRef = ref<any>(null);
const isMobileFilterOpen = ref(false);
const isHelpOpen = ref(false);
const isRegionDetailOpen = ref(false);
const selectedKecamatanForDetailId = ref<string | null>(null);
const selectedKecamatanForDetail = computed<KecamatanData | null>(() => {
    if (!selectedKecamatanForDetailId.value) return null;
    return kecamatanList.value.find(k => k.id === selectedKecamatanForDetailId.value) ?? null;
});
const facilityCounts = ref<{ puskeswan: number | null; rph: number | null; pasarHewan: number | null }>({
    puskeswan: null,
    rph: null,
    pasarHewan: null,
});

function handleOpenRegionDetail(kec?: KecamatanData | null) {
    const targetKec = kec ?? selectedKecamatan.value;
    selectedKecamatanForDetailId.value = targetKec?.id ?? null;
    isRegionDetailOpen.value = true;
    if (targetKec?.id && !liveDesaByKecamatan.value[targetKec.id]) {
        void syncDesaDrilldownFromDb(targetKec.id);
    }
}

const layerStates = ref<Record<string, boolean>>({
    batasKabupaten: true,
    batasKecamatan: true,
    batasDesa: false,
    heatmapPopulasi: false,
    fasilitasPeternakan: false,
    jalurTransportasi: false,
});

const quantiles = computed(() => {
    return calculateQuantiles(kecamatanList.value, selectedMetric.value.id as keyof KecamatanData);
});

const selectedKecamatan = computed(() => {
    if (!selectedKecamatanId.value) return null;
    return kecamatanList.value.find(k => k.id === selectedKecamatanId.value) || null;
});

const activeKecamatanDesaList = computed<DesaData[] | undefined>(() => {
    if (!selectedKecamatanId.value) return undefined;
    return liveDesaByKecamatan.value[selectedKecamatanId.value];
});

const activeDetailDesaList = computed<DesaData[] | undefined>(() => {
    const id = selectedKecamatanForDetail.value?.id;
    if (!id) return undefined;
    return liveDesaByKecamatan.value[id];
});

const allLiveDesaList = computed<DesaData[] | undefined>(() => {
    const lists = Object.values(liveDesaByKecamatan.value);
    if (lists.length === 0) return undefined;
    return lists.flat();
});

const totalPopulasiBanyumas = computed(() => {
    return kecamatanList.value.reduce((acc, k) => acc + (k.populasi_total ?? (k.sapi_potong + k.sapi_perah + k.kambing + k.domba + (k.ayam_broiler ?? k.ayam_potong ?? 0))), 0);
});

function handleLogout() {
    if (typeof window !== 'undefined') {
        localStorage.removeItem('ternakverse_role');
        localStorage.removeItem('ternakverse_name');
        localStorage.removeItem('ternakverse_chatbot_conv_id');
        localStorage.removeItem('ternakverse_chatbot_session_token');
        localStorage.removeItem('ternakverse_chatbot_messages');
    }
    router.post(portalUrls.value.logout_post);
}

function resetFilter() {
    selectedMetric.value = METRIC_LIST[0];
    activeKategori.value = 'Populasi';
    selectedTahun.value = currentYear;
    selectedTriwulan.value = 'all';
    selectedKecamatanId.value = undefined;
    selectedDesaId.value = null;
    layerStates.value = {
        batasKabupaten: true,
        batasKecamatan: true,
        batasDesa: false,
        heatmapPopulasi: false,
        fasilitasPeternakan: false,
        jalurTransportasi: false,
    };
}

function handleSelectDesa(desa: any) {
    if (!desa) return;
    if (selectedDesaId.value === desa.id) return;
    selectedDesaId.value = desa.id;
    if (selectedKecamatanId.value !== desa.kecamatan_id) {
        selectedKecamatanId.value = desa.kecamatan_id;
    }
    leafletMapRef.value?.focusDesa(desa);
}

function mapDinasZona(status?: string | null): 'bahaya' | 'waspada' | 'aman' {
    const normalized = String(status ?? '').toUpperCase().trim();
    if (normalized === 'MERAH' || normalized === 'BAHAYA') return 'bahaya';
    if (normalized === 'KUNING' || normalized === 'WASPADA') return 'waspada';
    return 'aman';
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

function normalizeNamaDesa(nama?: string | null): string {
    return String(nama ?? '')
        .toLowerCase()
        .replace(/^(desa|kelurahan)\s+/i, '')
        .replace(/\s+/g, '')
        .trim();
}

function normalizePendingFlag(value: boolean | Record<string, boolean> | undefined | null): boolean | undefined {
    if (typeof value === 'boolean') return value;
    if (value && typeof value === 'object') return Object.values(value).some(Boolean);
    return undefined;
}

async function syncDesaDrilldownFromDb(kecId: string): Promise<void> {
    if (!kecId) return;
    const requestSeq = ++desaFetchSequence;
    if (desaAbortController) {
        desaAbortController.abort();
    }
    desaAbortController = new AbortController();

    try {
        const params = new URLSearchParams({ mode_populasi: 'terbaru' });
        params.set('tahun', String(selectedTahun.value));
        if (selectedTriwulan.value !== 'all') {
            params.set('triwulan', String(selectedTriwulan.value));
        }

        const kec = KECAMATAN_LIST.find((k) => k.id === kecId);
        const lookupId = kec?.kode_kec || kecId;

        const res = await fetch(
            `/api/v1/internal/peta/kecamatan/${encodeURIComponent(lookupId)}?${params.toString()}`,
            {
                signal: desaAbortController.signal,
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            }
        );
        if (!res.ok || requestSeq !== desaFetchSequence) return;

        const data = (await res.json().catch(() => null)) as {
            metadata?: {
                tahun?: number | string;
                population_source_quarters?: Record<string, Record<string, number>>;
                population_pending_desa?: Record<string, boolean | Record<string, boolean>>;
            };
            balai_desa?: {
                features?: Array<{
                    properties?: {
                        id?: number | string;
                        nama_desa?: string;
                        kode_desa?: string;
                        jenis?: string;
                        total_populasi?: number | null;
                        total_kasus_aktif?: number | null;
                        status_zonasi_ews?: string | null;
                        population_pending?: boolean | Record<string, boolean>;
                        populasi?: {
                            sapi_potong?: number;
                            sapi_perah?: number;
                            kambing?: number;
                            kambing_perah?: number;
                            domba?: number;
                            ayam_potong?: number;
                            ayam_telur?: number;
                            total?: number | null;
                        } | null;
                        produksi?: {
                            daging_kg?: number;
                            susu_liter?: number;
                            telur_butir?: number;
                        } | null;
                        kesehatan_hewan?: {
                            kasus_pmk?: number;
                            kasus_lsd?: number;
                            kasus_pmk_aktif?: number;
                            kasus_lsd_aktif?: number;
                            total_kasus?: number;
                            kasus_aktif?: number;
                            kasus_tahun?: number | string | null;
                        } | null;
                    };
                }>;
            };
        } | null;

        if (requestSeq !== desaFetchSequence || !data?.balai_desa) return;

        const features = Array.isArray(data.balai_desa.features) ? data.balai_desa.features : [];
        const staticDesas = getDesaByKecamatan(kecId);
        const fallbackYear =
            typeof selectedTahun.value === 'number'
                ? selectedTahun.value
                : Number(data.metadata?.tahun) || undefined;

        const mergedDesas: DesaData[] = staticDesas.flatMap((d) => {
            const dKode = normalizeKodeKec(d.kode_kd);
            const dNama = normalizeNamaDesa(d.nama);
            const match = features.find((f) => {
                const p = f.properties;
                if (!p) return false;
                const fKode = normalizeKodeKec(p.kode_desa);
                const fNama = normalizeNamaDesa(p.nama_desa);
                return (fKode !== '' && fKode === dKode) || (fNama !== '' && fNama === dNama);
            });

            const p = match?.properties;
            if (!p) {
                return [];
            }

            const pop = p.populasi;
            const prod = p.produksi;
            const kes = p.kesehatan_hewan;

            const dagingKg = prod ? Number(prod.daging_kg ?? 0) : 0;
            const susuLiter = prod ? Number(prod.susu_liter ?? 0) : 0;
            const telurButir = prod ? Number(prod.telur_butir ?? 0) : 0;

            const kasusTahunRaw = kes?.kasus_tahun !== null && kes?.kasus_tahun !== undefined
                ? Number(kes.kasus_tahun)
                : fallbackYear;

            const statusEws = p.status_zonasi_ews ? String(p.status_zonasi_ews).toUpperCase() : undefined;

            const populasiPending = normalizePendingFlag(
                p.population_pending ?? data.metadata?.population_pending_desa?.[String(p.id)]
            );
            const rawPopulasiTotal = pop ? pop.total : p.total_populasi;
            const populasiTotal =
                populasiPending || rawPopulasiTotal === null || rawPopulasiTotal === undefined
                    ? null
                    : Number(rawPopulasiTotal);

            return {
                ...d,
                population_sources: data.metadata?.population_source_quarters?.[String(p.id)] ?? {},
                population_pending: populasiPending,
                sapi_potong: pop ? Number(pop.sapi_potong ?? 0) : 0,
                sapi_perah: pop ? Number(pop.sapi_perah ?? 0) : 0,
                kambing: pop ? Number(pop.kambing ?? 0) : 0,
                kambing_perah: pop ? Number(pop.kambing_perah ?? 0) : 0,
                domba: pop ? Number(pop.domba ?? 0) : 0,
                ayam_potong: pop ? Number(pop.ayam_potong ?? 0) : 0,
                ayam_petelur: pop ? Number(pop.ayam_telur ?? 0) : 0,
                populasi_total: populasiTotal as number,
                daging_sapi: dagingKg,
                daging_ayam: 0,
                daging_kambing: 0,
                daging_domba: 0,
                susu_sapi: susuLiter,
                susu_kambing: 0,
                susu_domba: 0,
                telur_ayam: telurButir,
                produksi_total: prod ? Math.round(dagingKg + susuLiter + telurButir) : 0,
                pmk: kes ? Number(kes.kasus_pmk_aktif ?? kes.kasus_pmk ?? 0) : 0,
                lsd: kes ? Number(kes.kasus_lsd_aktif ?? kes.kasus_lsd ?? 0) : 0,
                kasus_aktif: kes ? Number(kes.kasus_aktif ?? 0) : Number(p.total_kasus_aktif ?? 0),
                kasus_total: kes ? Number(kes.total_kasus ?? 0) : 0,
                kasus_tahun:
                    kasusTahunRaw && Number.isFinite(kasusTahunRaw) && kasusTahunRaw > 2000
                        ? kasusTahunRaw
                        : undefined,
                status_zonasi_ews: statusEws,
                zona: statusEws?.toLowerCase(),
            };
        });

        liveDesaByKecamatan.value = {
            ...liveDesaByKecamatan.value,
            [kecId]: mergedDesas,
        };
    } catch {
        // Pertahankan data yang sudah dimuat saat permintaan dibatalkan atau gagal
    }
}

async function syncDinasMapFromDb(): Promise<void> {
    const requestSeq = ++dinasMapFetchSequence;
    isDinasMapLoading.value = true;
    try {
        const params = new URLSearchParams({ mode_populasi: 'terbaru' });
        params.set('tahun', String(selectedTahun.value));
        if (selectedTriwulan.value !== 'all') {
            params.set('triwulan', String(selectedTriwulan.value));
        }
        params.set('include_desa', '1');
        const res = await fetch(`/api/v1/internal/peta/kabupaten?${params.toString()}`, {
            credentials: 'include',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (!res.ok || requestSeq !== dinasMapFetchSequence) return;

        const data = (await res.json().catch(() => null)) as {
            metadata?: {
                population_source_quarters?: Record<string, Record<string, number>>;
                population_pending_desa?: Record<string, boolean | Record<string, boolean>>;
                updated_at?: string;
                tahun?: number | string;
                available_years?: number[];
                thematic_intervals?: ThematicIntervalItem[];
                conversion_factors?: ConversionFactorsPolicy;
                ews_thresholds?: EwsThresholdPolicy;
                surveilans_antraks?: string | null;
            };
            features?: Array<{
                properties?: {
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
                    srs_id?: string | null;
                    last_updated?: string | null;
                    poskeswan?: number | null;
                    rph?: number | null;
                    pasar_hewan?: number | null;
                    fasilitas?: {
                        poskeswan?: number;
                        rph?: number;
                        pasar_hewan?: number;
                    } | null;
                    total_populasi?: number | null;
                    produksi_daging_kg?: number | null;
                    produksi_susu_liter?: number | null;
                    produksi_telur_butir?: number | null;
                    status_zonasi_ews?: string | null;
                    status_zonasi?: string | null;
                    populasi?: {
                        sapi_potong?: number;
                        sapi_perah?: number;
                        kambing?: number;
                        kambing_perah?: number;
                        domba?: number;
                        ayam_potong?: number;
                        ayam_telur?: number;
                        jantan?: number;
                        betina?: number;
                        total?: number;
                    } | null;
                    produksi?: {
                        daging_kg?: number;
                        susu_liter?: number;
                        telur_butir?: number;
                        daging_sapi?: number;
                        daging_kambing?: number;
                        daging_domba?: number;
                        daging_ayam?: number;
                        susu_sapi?: number;
                        susu_kambing?: number;
                        susu_domba?: number;
                        telur_ayam?: number;
                    } | null;
                    kesehatan_hewan?: {
                        kasus_pmk?: number;
                        kasus_lsd?: number;
                        total_kasus?: number;
                        kasus_aktif?: number;
                        kasus_tahun?: number | string | null;
                    } | null;
                };
            }>;
            desa?: Array<{
                id?: number;
                kecamatan_id?: number;
                kode_kecamatan?: string;
                kode_desa?: string;
                nama_desa?: string;
                status_zonasi_ews?: string | null;
                population_pending?: boolean | Record<string, boolean>;
                populasi?: {
                    sapi_potong?: number;
                    sapi_perah?: number;
                    kambing?: number;
                    kambing_perah?: number;
                    domba?: number;
                    ayam_potong?: number;
                    ayam_telur?: number;
                    jantan?: number;
                    betina?: number;
                    total?: number | null;
                } | null;
                produksi?: {
                    daging_kg?: number;
                    susu_liter?: number;
                    telur_butir?: number;
                } | null;
                kesehatan_hewan?: {
                    kasus_pmk?: number;
                    kasus_lsd?: number;
                    total_kasus?: number;
                    kasus_aktif?: number;
                    kasus_tahun?: number | string | null;
                } | null;
            }>;
        } | null;

        if (requestSeq !== dinasMapFetchSequence) return;

        if (Array.isArray(data?.metadata?.thematic_intervals) && data.metadata.thematic_intervals.length > 0) {
            thematicIntervals.value = data.metadata.thematic_intervals;
        }
        if (data?.metadata?.conversion_factors) {
            conversionFactors.value = data.metadata.conversion_factors;
        }
        if (data?.metadata?.ews_thresholds) {
            ewsThresholds.value = data.metadata.ews_thresholds;
        }
        if (Array.isArray(data?.metadata?.available_years) && data.metadata.available_years.length > 0) {
            availableYears.value = data.metadata.available_years
                .map((y) => Number(y))
                .filter((y) => Number.isFinite(y) && y > 1900);
        }
        if (typeof data?.metadata?.surveilans_antraks === 'string' && data.metadata.surveilans_antraks.trim() !== '') {
            const rawAntraks = data.metadata.surveilans_antraks.trim();
            surveilansAntraks.value = rawAntraks.toLowerCase().startsWith('surveilans')
                ? rawAntraks
                : `Surveilans: ${rawAntraks}`;
        } else {
            surveilansAntraks.value = 'Surveilans Antraks: Belum ada data';
        }

        const features = Array.isArray(data?.features) ? data.features : [];
        if (features.length === 0) {
            kecamatanList.value = [];
            return;
        }

        const updatedDate = data?.metadata?.updated_at?.slice(0, 10);
        const defaultTahun = Number(data?.metadata?.tahun);
        kecamatanList.value = KECAMATAN_LIST.flatMap(k => {
            const kKode = normalizeKodeKec(k.kode_kec);
            const kNama = normalizeNamaKec(k.nama);
            const match = features.find(f => {
                const p = f.properties;
                if (!p) return false;
                const fKode = normalizeKodeKec(p.kode_kecamatan ?? p.kdcpum);
                const fNama = normalizeNamaKec(p.nama_kecamatan ?? p.wadmkc);
                return (fKode !== '' && fKode === kKode) || (fNama !== '' && fNama === kNama);
            });

            const p = match?.properties;
            if (!p) return [];

            const pop = p.populasi;
            const prod = p.produksi;
            const kes = p.kesehatan_hewan;
            const fas = p.fasilitas;

            const ayamPotong = Number(pop?.ayam_potong ?? 0);
            const ayamPetelur = Number(pop?.ayam_telur ?? 0);
            const sapiPotong = Number(pop?.sapi_potong ?? 0);
            const sapiPerah = Number(pop?.sapi_perah ?? 0);
            const kambing = Number(pop?.kambing ?? 0);
            const kambingPerah = Number(pop?.kambing_perah ?? 0);
            const domba = Number(pop?.domba ?? 0);
            const jantan = Number(pop?.jantan ?? 0);
            const betina = Number(pop?.betina ?? 0);
            const populasiTotal = Number(pop?.total ?? p.total_populasi ?? 0);

            const dagingKg = Number(prod?.daging_kg ?? p.produksi_daging_kg ?? 0);
            const susuLiter = Number(prod?.susu_liter ?? p.produksi_susu_liter ?? 0);
            const telurButir = Number(prod?.telur_butir ?? p.produksi_telur_butir ?? 0);

            const pmk = Number(kes?.kasus_pmk ?? 0);
            const lsd = Number(kes?.kasus_lsd ?? 0);
            const kasusTotal = Number(kes?.kasus_aktif ?? kes?.total_kasus ?? pmk + lsd);

            const poskeswanCount = Number(fas?.poskeswan ?? p.poskeswan ?? 0);
            const rphCount = Number(fas?.rph ?? p.rph ?? 0);
            const pasarHewanCount = Number(fas?.pasar_hewan ?? p.pasar_hewan ?? 0);

            const rawYear = Number(p.kasus_tahun ?? kes?.kasus_tahun ?? p.tahun ?? data?.metadata?.tahun);

            return {
                ...k,
                population_classes: p.population_classes,
                population_pending: p.population_pending,
                population_values: p.population_values,
                population_source_quarters: p.population_sources,
                population_multi_quarter: p.population_multi_quarter,
                sapi_potong: sapiPotong,
                sapi_perah: sapiPerah,
                kambing,
                kambing_perah: kambingPerah,
                domba,
                ayam_potong: ayamPotong,
                ayam_broiler: ayamPotong,
                ayam_petelur: ayamPetelur,
                ayam_layer: ayamPetelur,
                jantan,
                betina,
                populasi_total: populasiTotal,
                daging_sapi: Number(prod?.daging_sapi ?? dagingKg),
                daging_kambing: Number(prod?.daging_kambing ?? 0),
                daging_domba: Number(prod?.daging_domba ?? 0),
                daging_ayam: Number(prod?.daging_ayam ?? 0),
                susu_sapi: Number(prod?.susu_sapi ?? susuLiter),
                susu_kambing: Number(prod?.susu_kambing ?? 0),
                susu_domba: Number(prod?.susu_domba ?? 0),
                susu_liter: susuLiter,
                telur_ayam: Number(prod?.telur_ayam ?? telurButir),
                produksi_total: Math.round(dagingKg + susuLiter + telurButir),
                pmk,
                lsd,
                kasus_total: kasusTotal,
                kasus_tahun: Number.isFinite(rawYear) && rawYear > 2000 ? rawYear : (typeof selectedTahun.value === 'number' ? selectedTahun.value : undefined),
                poskeswan: poskeswanCount,
                puskeswan: poskeswanCount,
                rph: rphCount,
                pasar_hewan: pasarHewanCount,
                fasilitas_total: poskeswanCount + rphCount + pasarHewanCount,
                luas_hmt_ha: typeof p.luas_hmt_ha === 'number' ? p.luas_hmt_ha : undefined,
                luas_wilayah_km2: typeof p.luas_wilayah_km2 === 'number' ? p.luas_wilayah_km2 : k.luas_wilayah_km2,
                srs_id: p.srs_id ?? k.srs_id,
                zona: mapDinasZona(p.status_zonasi_ews ?? p.status_zonasi),
                last_updated: p.last_updated?.slice(0, 10) || updatedDate || undefined,
            };
        });

        // Hydrate semua 331 desa dari DB (?include_desa=1) tanpa kebocoran data statis
        const dbDesas = Array.isArray(data?.desa) ? data.desa : [];
        if (dbDesas.length > 0) {
            const byKode = new Map<string, typeof dbDesas[number]>();
            const byNama = new Map<string, typeof dbDesas[number]>();
            for (const item of dbDesas) {
                const kode = normalizeKodeKec(item.kode_desa);
                const kecKey = normalizeKodeKec(item.kode_kecamatan) || (kode.length >= 6 ? kode.slice(0, 6) : '') || String(item.kecamatan_id ?? '').trim().toLowerCase();
                const nama = normalizeNamaDesa(item.nama_desa);
                if (kode) byKode.set(kode, item);
                if (kecKey && nama) byNama.set(`${kecKey}:${nama}`, item);
            }

            const grouped: Record<string, DesaData[]> = {};
            const fallbackYear = typeof selectedTahun.value === 'number'
                ? selectedTahun.value
                : (Number.isFinite(defaultTahun) ? defaultTahun : undefined);

            for (const d of BANYUMAS_DESA_LIST) {
                const dKode = normalizeKodeKec(d.kode_kd);
                const dKecKey = normalizeKodeKec(d.kode_kec) || (dKode.length >= 6 ? dKode.slice(0, 6) : '') || String(d.kecamatan_id ?? '').trim().toLowerCase();
                const dNama = normalizeNamaDesa(d.nama);
                const match = byKode.get(dKode) ?? (dKecKey && dNama ? byNama.get(`${dKecKey}:${dNama}`) : undefined);
                let hydrated: DesaData;
                if (!match) {
                    continue;
                } else {
                    const pop = match.populasi;
                    const prod = match.produksi;
                    const kes = match.kesehatan_hewan;
                    const dagingKg = prod ? Number(prod.daging_kg ?? 0) : 0;
                    const susuLiter = prod ? Number(prod.susu_liter ?? 0) : 0;
                    const telurButir = prod ? Number(prod.telur_butir ?? 0) : 0;
                    const statusEws = match.status_zonasi_ews ? String(match.status_zonasi_ews).toUpperCase() : undefined;
                    const kasusTahunRaw = kes?.kasus_tahun !== null && kes?.kasus_tahun !== undefined
                        ? Number(kes.kasus_tahun)
                        : fallbackYear;

                    const populasiPending = normalizePendingFlag(
                        match.population_pending ?? data?.metadata?.population_pending_desa?.[String(match.id)]
                    );
                    const populasiTotal =
                        populasiPending || !pop || pop.total === null || pop.total === undefined
                            ? null
                            : Number(pop.total);

                    hydrated = {
                        ...d,
                        population_sources: data?.metadata?.population_source_quarters?.[String(match.id)] ?? {},
                        population_pending: populasiPending,
                        sapi_potong: pop ? Number(pop.sapi_potong ?? 0) : 0,
                        sapi_perah: pop ? Number(pop.sapi_perah ?? 0) : 0,
                        kambing: pop ? Number(pop.kambing ?? 0) : 0,
                        kambing_perah: pop ? Number(pop.kambing_perah ?? 0) : 0,
                        domba: pop ? Number(pop.domba ?? 0) : 0,
                        ayam_potong: pop ? Number(pop.ayam_potong ?? 0) : 0,
                        ayam_petelur: pop ? Number(pop.ayam_telur ?? 0) : 0,
                        populasi_total: populasiTotal as number,
                        daging_sapi: dagingKg,
                        daging_ayam: 0,
                        daging_kambing: 0,
                        daging_domba: 0,
                        susu_sapi: susuLiter,
                        susu_kambing: 0,
                        susu_domba: 0,
                        telur_ayam: telurButir,
                        produksi_total: prod ? Math.round(dagingKg + susuLiter + telurButir) : 0,
                        pmk: kes ? Number(kes.kasus_pmk ?? 0) : 0,
                        lsd: kes ? Number(kes.kasus_lsd ?? 0) : 0,
                        kasus_aktif: kes ? Number(kes.kasus_aktif ?? 0) : 0,
                        kasus_total: kes ? Number(kes.total_kasus ?? 0) : 0,
                        kasus_tahun: kasusTahunRaw && Number.isFinite(kasusTahunRaw) && kasusTahunRaw > 2000 ? kasusTahunRaw : undefined,
                        status_zonasi_ews: statusEws,
                        zona: statusEws?.toLowerCase(),
                    };
                }
                if (!grouped[d.kecamatan_id]) {
                    grouped[d.kecamatan_id] = [];
                }
                grouped[d.kecamatan_id].push(hydrated);
            }
            const activeDrilldownId =
                selectedKecamatanId.value ??
                (isRegionDetailOpen.value ? selectedKecamatanForDetailId.value : null);
            if (activeDrilldownId && liveDesaByKecamatan.value[activeDrilldownId]?.length) {
                grouped[activeDrilldownId] = liveDesaByKecamatan.value[activeDrilldownId];
            }
            liveDesaByKecamatan.value = grouped;
        }
    } catch {
        // Pertahankan state terhidrasi/nol saat endpoint gagal
    } finally {
        if (requestSeq === dinasMapFetchSequence) {
            isDinasMapLoading.value = false;
        }
    }
}

function classifyFacilityType(item: Record<string, any>): 'RPH' | 'Puskeswan' | 'Pasar Hewan' {
    const raw = String(
        item.tipe_fasilitas ||
            item.tipe ||
            item.jenis ||
            item.nama ||
            item.nama_rph ||
            item.nama_puskeswan ||
            item.nama_pasar ||
            ''
    ).toLowerCase();
    if (raw.includes('rph') || raw.includes('potong')) return 'RPH';
    if (raw.includes('pasar')) return 'Pasar Hewan';
    return 'Puskeswan';
}

let isFacilityKpiSynced = false;

async function syncFacilityKpisFromDb(): Promise<void> {
    if (isFacilityKpiSynced) return;
    isFacilityKpiSynced = true;
    try {
        const res = await fetch('/api/v1/public/rph', {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;

        const payload = (await res.json().catch(() => null)) as
            | {
                  features?: Array<{ properties?: Record<string, any> }>;
                  data?: Array<Record<string, any>>;
              }
            | Array<Record<string, any>>
            | null;

        const rows: Array<Record<string, any>> =
            payload && !Array.isArray(payload) && Array.isArray(payload.features)
                ? payload.features.map(f => f.properties ?? {})
                : Array.isArray(payload)
                  ? payload
                  : Array.isArray(payload?.data)
                    ? payload.data
                    : [];

        let puskeswan = 0;
        let rph = 0;
        let pasarHewan = 0;

        for (const item of rows) {
            const status = String(item.status_operasional ?? item.status ?? 'Aktif').trim();
            if (status !== '' && !/^aktif/i.test(status)) continue;

            const type = classifyFacilityType(item);
            if (type === 'Puskeswan') puskeswan++;
            else if (type === 'RPH') rph++;
            else if (type === 'Pasar Hewan') pasarHewan++;
        }

        facilityCounts.value = { puskeswan, rph, pasarHewan };
    } catch {
        // Pertahankan indikator default jika endpoint belum tersedia
    }
}

watch([selectedTahun, selectedTriwulan], () => {
    liveDesaByKecamatan.value = {};
    kecamatanList.value = [];
    surveilansAntraks.value = 'Surveilans Antraks: Belum ada data';
    desaFetchSequence++;
    if (desaAbortController) {
        desaAbortController.abort();
        desaAbortController = null;
    }
    void syncDinasMapFromDb();
    const activeKecId =
        selectedKecamatanId.value ??
        (isRegionDetailOpen.value ? selectedKecamatanForDetailId.value : undefined);
    if (activeKecId) {
        void syncDesaDrilldownFromDb(activeKecId);
    }
});

watch(selectedKecamatanId, (newKecId) => {
    if (newKecId) {
        void syncDesaDrilldownFromDb(newKecId);
    }
});

onMounted(() => {
    void syncDinasMapFromDb();
    void syncFacilityKpisFromDb();
});

onUnmounted(() => {
    if (desaAbortController) {
        desaAbortController.abort();
        desaAbortController = null;
    }
});
</script>

<template>
    <Head title="Portal Dinas - WebGIS Kuantitatif Peternakan Banyumas" />

    <!-- 100vh FIXED GEOSPATIAL COMMAND CENTER APPLICATION SHELL (DINAS) -->
    <div class="dinas-viewport-shell w-screen overflow-hidden dark:bg-[#090909] bg-[#FFFFFF] dark:text-[#F5F5F5] text-[#171B17] flex flex-col font-ui antialiased selection:bg-neutral-800 selection:text-white dark:selection:bg-emerald-500 dark:selection:text-slate-950 transition-colors">
        
        <!-- TOP COMMAND BAR (WebGisHeader with Dynamic Role) -->
        <WebGisHeader
            v-model:mapEngine="mapEngine"
            :current-role="currentRole"
            :user-name="userName"
            :user-role-title="userRoleTitle"
            @resetFilter="resetFilter"
            @openHelp="isHelpOpen = true"
        />

        <!-- EXECUTIVE SITUATIONAL KPI & ACTION STRIP -->
        <div class="border-b dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#F4F5F2] px-3 md:px-4 xl:px-6 py-1.5 shrink-0 transition-colors">
            <div class="w-full flex items-center justify-between gap-2 text-xs min-w-0">
                <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar min-w-0 flex-1 py-0.5">
                    <span class="hidden xl:inline text-xs font-semibold tracking-normal text-[#6E776D] dark:text-[#B8C0BC] shrink-0 whitespace-nowrap">Ringkasan eksekutif:</span>
                    <div class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-lg dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] shrink-0">
                        <label for="dinas-tahun-filter" class="sr-only">Filter Tahun</label>
                        <select
                            id="dinas-tahun-filter"
                            v-model="selectedTahun"
                            aria-label="Filter Tahun Peta Dinas"
                            class="bg-transparent text-xs font-mono font-semibold dark:text-[#F5F5F5] text-[#171B17] focus:outline-none cursor-pointer"
                        >
                            <option v-for="yr in availableTahunOptions" :key="yr" :value="yr" class="dark:bg-[#111111] bg-white">
                                {{ yr }}
                            </option>
                            <option value="all" class="dark:bg-[#111111] bg-white">Semua Tahun</option>
                        </select>
                        <span class="text-[#6E776D] dark:text-[#555555]">|</span>
                        <label for="dinas-triwulan-filter" class="sr-only">Filter Triwulan</label>
                        <select
                            id="dinas-triwulan-filter"
                            v-model="selectedTriwulan"
                            aria-label="Filter Triwulan Peta Dinas"
                            class="bg-transparent text-xs font-mono font-semibold dark:text-[#00D084] text-emerald-700 focus:outline-none cursor-pointer"
                        >
                            <option value="all" class="dark:bg-[#111111] bg-white">Semua TW</option>
                            <option :value="1" class="dark:bg-[#111111] bg-white">TW 1</option>
                            <option :value="2" class="dark:bg-[#111111] bg-white">TW 2</option>
                            <option :value="3" class="dark:bg-[#111111] bg-white">TW 3</option>
                            <option :value="4" class="dark:bg-[#111111] bg-white">TW 4</option>
                        </select>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums whitespace-nowrap shrink-0">
                        <span class="w-2 h-2 rounded-sm dark:bg-emerald-500 bg-[#171B17] shrink-0"></span>
                        {{ kecamatanList.some(k => k.population_pending?.populasi_total) ? 'Total sementara Banyumas' : 'Populasi Banyumas' }}: <strong class="dark:text-white text-[#171B17] font-mono tabular-nums">{{ kecamatanList.some(k => k.population_values?.populasi_total != null) ? `${formatAngka(totalPopulasiBanyumas)} ekor` : '—' }}</strong>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums whitespace-nowrap shrink-0">
                        <span class="w-2 h-2 rounded-sm dark:bg-teal-400 bg-[#171B17] shrink-0"></span>
                        Puskeswan: <strong class="dark:text-white text-[#171B17] font-mono tabular-nums">{{ facilityCounts.puskeswan !== null ? `${facilityCounts.puskeswan} Unit` : '-' }}</strong>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums whitespace-nowrap shrink-0">
                        <span class="w-2 h-2 rounded-sm dark:bg-amber-400 bg-[#171B17] shrink-0"></span>
                        RPH Aktif: <strong class="dark:text-white text-[#171B17] font-mono tabular-nums">{{ facilityCounts.rph !== null ? `${facilityCounts.rph} Fasilitas` : '-' }}</strong>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums whitespace-nowrap shrink-0">
                        <span class="w-2 h-2 rounded-sm dark:bg-sky-400 bg-[#171B17] shrink-0"></span>
                        Pasar Hewan: <strong class="dark:text-white text-[#171B17] font-mono tabular-nums">{{ facilityCounts.pasarHewan !== null ? `${facilityCounts.pasarHewan} Lokasi` : '-' }}</strong>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] text-xs font-semibold whitespace-nowrap shrink-0">
                        <span class="w-2 h-2 rounded-full dark:bg-emerald-400 bg-[#171B17] shrink-0"></span>
                        {{ surveilansAntraks }}
                    </span>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <Link
                        v-if="isAdmin"
                        :href="portalUrls.admin"
                        class="min-w-[44px] min-h-[44px] h-11 sm:min-w-0 sm:min-h-0 sm:h-8 px-2.5 rounded-xl dark:bg-emerald-500/10 bg-emerald-50 dark:hover:bg-emerald-500/20 hover:bg-emerald-100 border dark:border-emerald-500/30 border-emerald-300 dark:text-[#00D084] text-emerald-800 text-xs font-semibold inline-flex items-center justify-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        title="Kembali ke Panel Admin"
                        aria-label="Kembali ke Panel Admin"
                    >
                        <Database class="w-3.5 h-3.5 dark:text-[#00D084] text-emerald-700 shrink-0" />
                        <span class="hidden xl:inline">&larr; Kembali ke Panel Admin</span>
                        <span class="hidden sm:inline xl:hidden">&larr; Admin</span>
                    </Link>
                    <Link
                        v-if="can('dashboard.view')"
                        :href="portalUrls.dashboard"
                        class="min-h-[44px] h-11 sm:min-h-0 sm:h-8 px-2.5 sm:px-3 rounded-xl dark:bg-[#181818] bg-white hover:dark:bg-[#1E1E1E] hover:bg-[#E8EBE5] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/40 hover:border-[#171B17] dark:text-[#F5F5F5] text-[#171B17] hover:dark:text-[#00D084] hover:text-[#171B17] text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        title="Buka Dashboard Eksekutif Bento Dinas"
                        aria-label="Dashboard Analitik"
                    >
                        <BarChart3 class="w-3.5 h-3.5 dark:text-[#00D084] text-[#171B17] shrink-0" />
                        <span class="hidden md:inline">Dashboard Analitik</span>
                        <span class="md:hidden">Analitik</span>
                    </Link>
                    <button
                        type="button"
                        @click="handleLogout"
                        class="min-w-[44px] min-h-[44px] h-11 sm:min-w-0 sm:min-h-0 sm:h-8 px-2.5 sm:px-3 rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#181818] bg-white text-xs gap-1.5 text-rose-500 hover:text-rose-600 hover:border-rose-500/50 inline-flex items-center justify-center whitespace-nowrap transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500 cursor-pointer"
                        title="Keluar dari sesi Dinas"
                        aria-label="Keluar dari sesi Dinas"
                    >
                        <LogOut class="w-3.5 h-3.5 shrink-0" />
                        <span class="hidden sm:inline">Keluar</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- EMERGENCY BROADCAST BANNER -->
        <EmergencyBanner class="mx-3 mt-2 sm:mx-4 shrink-0" />

        <!-- MAIN CONTAINER (Fixed 100vh) -->
        <main class="flex-1 min-h-0 flex overflow-hidden relative w-full">
            <div
                v-if="isDinasMapLoading"
                class="pointer-events-none absolute top-3 right-3 z-[450] inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-[#090909]/85 px-3 py-1 text-[11px] font-medium text-emerald-300 shadow-sm backdrop-blur"
            >
                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-[#00D084]" />
                Memuat data wilayah...
            </div>
            <!-- Sidebar Kiri Desktop (Pinned pada lg:flex, Mode Dinas: Kuantitatif) -->
            <div class="hidden lg:flex w-[300px] xl:w-[360px] h-full min-h-0 shrink-0 flex-col overflow-y-auto overflow-x-hidden dark:bg-[#090909] bg-[#FFFFFF] border-r dark:border-[#1E1E1E] border-[#E0E4DD] p-3 custom-sidebar-scroll transition-colors">
                <MapSidebar
                    :selected-metric="selectedMetric"
                    :active-kategori="activeKategori"
                    :kecamatan-list="kecamatanList"
                    :quantiles="quantiles"
                    :current-role="currentRole"
                    :selected-kecamatan-id="selectedKecamatanId"
                    :desa-list="activeKecamatanDesaList"
                    :thematic-intervals="thematicIntervals"
                    :ews-thresholds="ewsThresholds"
                    :can-manage-layers="can('webgis.manage_layers')"
                    v-model:layerStates="layerStates"
                    @update:active-kategori="activeKategori = $event"
                    @update:selected-metric="selectedMetric = $event"
                    @select-kecamatan="selectedKecamatanId = $event"
                />
            </div>

            <!-- Area Peta Tengah (Peta Asli Leaflet dengan Angka Kuantitatif) -->
            <div class="flex-1 min-w-0 min-h-0 h-full relative overflow-hidden">
                <LeafletWebGisMap
                    ref="leafletMapRef"
                    :selected-metric="selectedMetric"
                    :quantiles="quantiles"
                    :current-role="currentRole"
                    :selected-kecamatan-id="selectedKecamatanId"
                    :layer-states="layerStates"
                    :kecamatan-list="kecamatanList"
                    :desa-list="allLiveDesaList"
                    :ews-thresholds="ewsThresholds"
                    :thematic-intervals="thematicIntervals"
                    @select-kecamatan="selectedKecamatanId = $event"
                    @select-desa="handleSelectDesa"
                />

                <!-- Floating Contextual Panels (Top-Right) -->
                <SelectedRegionPanel
                    v-if="selectedKecamatan"
                    :kecamatan="selectedKecamatan"
                    :selected-metric="selectedMetric"
                    :current-role="currentRole"
                    :selected-desa-id="selectedDesaId"
                    :desa-list="activeKecamatanDesaList"
                    :thematic-intervals="thematicIntervals"
                    :conversion-factors="conversionFactors"
                    :ews-thresholds="ewsThresholds"
                    :kecamatan-list="kecamatanList"
                    @close="selectedKecamatanId = undefined; selectedDesaId = null"
                    @drill-down="handleOpenRegionDetail"
                    @focus-desa="handleSelectDesa"
                />

                <!-- Floating Mobile Sidebar Trigger Button (< 1024px) -->
                <button
                    type="button"
                    @click="isMobileFilterOpen = true"
                    class="lg:hidden absolute bottom-3 left-[64px] sm:bottom-[68px] sm:left-4 z-30 h-11 px-3 sm:px-4 rounded-xl max-w-[calc(100%-9.75rem)] sm:max-w-[calc(100%-2rem)] dark:bg-[#111513] bg-white hover:dark:bg-[#181818] hover:bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] text-xs font-semibold flex items-center gap-2 shadow-tv-floating cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    aria-label="Buka Filter Data & Layer Peta Dinas"
                >
                    <SlidersHorizontal class="w-4 h-4 dark:text-[#00D084] text-[#171B17] shrink-0" />
                    <span class="whitespace-nowrap">Filter &amp; Layer</span>
                    <span class="px-1.5 py-0.5 rounded-md dark:bg-[#063D2D] bg-[#F4F5F2] dark:text-[#00D084] text-[#171B17] border dark:border-[#00D084]/30 border-[#171B17]/20 text-xs font-bold truncate max-w-[68px] sm:max-w-[100px]">
                        {{ selectedMetric.label }}
                    </span>
                </button>
            </div>
        </main>

        <!-- MOBILE FILTER MODAL (< 1024px Centered Modal Dialog) -->
        <div
            v-if="isMobileFilterOpen"
            class="fixed inset-0 z-50 lg:hidden bg-black/60 dark:bg-black/80 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 select-none"
            @click.self="isMobileFilterOpen = false"
        >
            <div class="w-full max-w-[92vw] sm:max-w-md max-h-[82vh] sm:max-h-[88vh] dark:bg-[#111111] bg-[#FFFFFF] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl shadow-2xl flex flex-col min-h-0 overflow-hidden animate-in zoom-in-95 duration-150">
                <!-- Header -->
                <div class="flex items-center justify-between px-4 py-3 border-b dark:border-[#1E1E1E] border-[#E0E4DD] shrink-0">
                    <div class="flex items-center gap-2">
                        <SlidersHorizontal class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                        <h2 class="font-display font-bold text-sm dark:text-[#F5F5F5] text-[#171B17]">Kontrol WebGIS Dinas</h2>
                    </div>
                    <button
                        type="button"
                        @click="isMobileFilterOpen = false"
                        class="w-11 h-11 sm:w-9 sm:h-9 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#F5F5F5] hover:text-[#171B17] flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        aria-label="Tutup Panel Filter Dinas"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Body -->
                <div class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden p-3 custom-sidebar-scroll">
                    <MapSidebar
                        :selected-metric="selectedMetric"
                        :active-kategori="activeKategori"
                        :kecamatan-list="kecamatanList"
                        :quantiles="quantiles"
                        :current-role="currentRole"
                        :selected-kecamatan-id="selectedKecamatanId"
                        :desa-list="activeKecamatanDesaList"
                        :thematic-intervals="thematicIntervals"
                        :ews-thresholds="ewsThresholds"
                        :can-manage-layers="can('webgis.manage_layers')"
                        v-model:layerStates="layerStates"
                        @update:active-kategori="activeKategori = $event"
                        @update:selected-metric="selectedMetric = $event; isMobileFilterOpen = false"
                        @select-kecamatan="selectedKecamatanId = $event; isMobileFilterOpen = false"
                    />
                </div>
            </div>
        </div>

        <!-- Help Modal Dialog -->
        <div
            v-if="isHelpOpen"
            class="fixed inset-0 z-50 bg-black/60 dark:bg-black/80 backdrop-blur-xs flex items-center justify-center p-3 sm:p-4 select-none"
            @click.self="isHelpOpen = false"
        >
            <div class="dark:bg-[#111111] bg-[#FFFFFF] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 sm:p-6 w-full max-w-[92vw] sm:max-w-lg max-h-[82vh] sm:max-h-[88vh] overflow-y-auto shadow-2xl animate-in zoom-in-95 duration-150">
                <div class="flex items-center justify-between pb-3 sm:pb-4 border-b dark:border-[#1E1E1E] border-[#E0E4DD] mb-4">
                    <h3 class="font-display font-bold text-base sm:text-lg dark:text-[#F5F5F5] text-[#171B17] flex items-center gap-2">
                        <HelpCircle class="w-5 h-5 dark:text-[#00D084] text-[#171B17] shrink-0" />
                        Panduan WebGIS Petugas Dinas
                    </h3>
                    <button
                        type="button"
                        @click="isHelpOpen = false"
                        class="w-11 h-11 sm:w-9 sm:h-9 rounded-xl dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#F5F5F5] hover:text-[#171B17] flex items-center justify-center shrink-0 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        aria-label="Tutup Panduan"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <div class="space-y-3 text-xs dark:text-[#B3B3B3] text-[#444C43] leading-relaxed">
                    <p>
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">1. Analisis Kuantitatif:</strong> Mode dinas menampilkan data numerik riil dan rentang kuantil angka per kecamatan dan desa.
                    </p>
                    <p>
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">2. Dashboard Analitik:</strong> Akses ringkasan eksekutif dan bento analitik melalui tombol "Dashboard Analitik".
                    </p>
                    <p>
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">3. Tindakan Kewaspadaan:</strong> Klik pada poligon kecamatan manapun untuk membuka rincian wilayah dan tombol investigasi admin balai.
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t dark:border-[#1E1E1E] border-[#E0E4DD] flex justify-end">
                    <button
                        type="button"
                        @click="isHelpOpen = false"
                        class="h-10 px-5 rounded-xl dark:bg-[#00D084] dark:text-[#062117] hover:dark:bg-[#00F0A0] bg-[#171B17] text-white hover:bg-[#2A312A] font-semibold text-xs transition-colors cursor-pointer shadow-xs"
                    >
                        Mengerti
                    </button>
                </div>
            </div>
        </div>

        <!-- Region Detail Analytics Modal (Dinas Mode) -->
        <RegionDetailAnalyticsModal
            :is-open="isRegionDetailOpen"
            :kecamatan="selectedKecamatanForDetail"
            :selected-metric="selectedMetric"
            :current-role="currentRole"
            :desa-list="activeDetailDesaList"
            :thematic-intervals="thematicIntervals"
            :conversion-factors="conversionFactors"
            :ews-thresholds="ewsThresholds"
            :kecamatan-list="kecamatanList"
            @close="isRegionDetailOpen = false"
            @focus-desa="handleSelectDesa"
        />

        <DiagnosticBox />

        <!-- Floating Chatbot FAB -->
        <ChatbotDrawer :kecamatan-list="kecamatanList" />
    </div>
</template>

<style scoped>
.dinas-viewport-shell {
    height: 100vh;
}
@supports (height: 100dvh) {
    .dinas-viewport-shell {
        height: 100dvh;
    }
}
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.custom-sidebar-scroll::-webkit-scrollbar {
    width: 6px;
}
.custom-sidebar-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.custom-sidebar-scroll::-webkit-scrollbar-thumb {
    background: #1E1E1E;
    border-radius: 4px;
}
:root:not(.dark) .custom-sidebar-scroll::-webkit-scrollbar-thumb {
    background: #E0E4DD;
}
.custom-sidebar-scroll::-webkit-scrollbar-thumb:hover {
    background: #00D084;
}
</style>

