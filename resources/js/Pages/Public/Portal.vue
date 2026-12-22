<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import type { SharedData, User } from '../../types';
import {
    KECAMATAN_LIST,
    METRIC_LIST,
    KecamatanData,
    MetricDefinition,
    ThematicIntervalItem,
    EwsThresholdPolicy,
    calculateQuantiles,
} from '../../data/banyumasData';
import { BANYUMAS_DESA_LIST, type DesaData } from '../../data/banyumasDesaData';
import WebGisHeader from '../../components/ternakverse/WebGisHeader.vue';
import EmergencyBanner from '../../components/ternakverse/EmergencyBanner.vue';
import MapSidebar from '../../components/ternakverse/MapSidebar.vue';
import LeafletWebGisMap from '../../components/ternakverse/LeafletWebGisMap.vue';
import SelectedRegionPanel from '../../components/ternakverse/SelectedRegionPanel.vue';
import RegionDetailAnalyticsModal from '../../components/ternakverse/RegionDetailAnalyticsModal.vue';
import ChatbotDrawer from '../../components/ternakverse/ChatbotDrawer.vue';
import DiagnosticBox from '../../components/ternakverse/DiagnosticBox.vue';
import StealthLoginModal from '../../components/ternakverse/StealthLoginModal.vue';
import { HelpCircle, X, SlidersHorizontal } from 'lucide-vue-next';

// Autentikasi & Role Pengguna Dinamis
const page = usePage<SharedData>();
const authUser = computed<User | null>(() => page.props.auth?.user ?? null);
const isAuthenticated = computed(() => Boolean(authUser.value));

const currentRole = computed<'publik' | 'dinas' | 'admin'>(() => {
    const role = (authUser.value?.role || '').toLowerCase();
    if (
        role === 'superadmin' ||
        role === 'admin' ||
        role === 'admin_dinas' ||
        Boolean(authUser.value?.is_superadmin) ||
        Boolean(authUser.value?.is_admin)
    ) {
        return 'admin';
    }
    if (
        role === 'staff' ||
        role === 'stakeholder' ||
        role === 'dinas' ||
        Boolean(authUser.value?.is_staff) ||
        Boolean(authUser.value?.is_stakeholder)
    ) {
        return 'dinas';
    }
    return 'publik';
});

const userName = computed(() => {
    return authUser.value?.nama || authUser.value?.name || 'Warga Banyumas';
});

const userRoleTitle = computed(() => {
    const role = (authUser.value?.role || '').toLowerCase();
    if (role === 'superadmin' || authUser.value?.is_superadmin) return 'Super Admin';
    if (role === 'admin' || role === 'admin_dinas' || authUser.value?.is_admin) return 'Admin Dinas';
    if (
        role === 'staff' ||
        role === 'stakeholder' ||
        role === 'dinas' ||
        authUser.value?.is_staff ||
        authUser.value?.is_stakeholder
    ) {
        return 'Staff Dinas';
    }
    return 'Publik';
});

function sanitizePublicKecamatan(k: KecamatanData): KecamatanData {
    return {
        ...k,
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
        kasus_tahun: 0,
        poskeswan: 0,
        puskeswan: 0,
        rph: 0,
        pasar_hewan: 0,
        luas_hmt_ha: 0,
        fasilitas_total: 0,
        is_qualitative_only: true,
    };
}

type PublicDesaEntry = DesaData & {
    heatmap_weight?: number;
    status_zonasi_ews?: string;
    is_qualitative_only?: boolean;
};

function sanitizePublicDesa(d: DesaData): PublicDesaEntry {
    return {
        ...d,
        ayam_potong: 0,
        ayam_petelur: 0,
        kambing: 0,
        kambing_perah: 0,
        domba: 0,
        sapi_perah: 0,
        sapi_potong: 0,
        populasi_total: 0,
        telur_ayam: 0,
        daging_ayam: 0,
        daging_sapi: 0,
        daging_kambing: 0,
        daging_domba: 0,
        susu_sapi: 0,
        susu_kambing: 0,
        susu_domba: 0,
        produksi_total: 0,
        pmk: 0,
        lsd: 0,
        kasus_aktif: 0,
        kasus_total: 0,
        kasus_tahun: 0,
        poskeswan: 0,
        puskeswan: 0,
        rph: 0,
        is_qualitative_only: true,
    };
}

// State Metrik & Wilayah Aktif
const activeKategori = ref<'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas'>('Populasi');
const selectedMetric = ref<MetricDefinition>(METRIC_LIST[0]);
const kecamatanList = ref<KecamatanData[]>([]);
const publicDesaList = ref<PublicDesaEntry[]>([]);
const thematicIntervals = ref<ThematicIntervalItem[] | undefined>(undefined);
const ewsThresholds = ref<EwsThresholdPolicy | undefined>(undefined);
const facilities = ref<Array<Record<string, any> & { id: string | number; lat: number; lng: number }>>([]);
const selectedKecamatanId = ref<string | undefined>(undefined);
const selectedDesaId = ref<string | null>(null);

// Pilihan Mesin Peta: Peta Asli Leaflet vs Peta Vektor SVG
const mapEngine = ref<'real' | 'vector'>('real');
const leafletMapRef = ref<any>(null);

// Layer States
const layerStates = ref<Record<string, boolean>>({
    batasKabupaten: true,
    batasKecamatan: true,
    batasDesa: false,
    heatmapPopulasi: false,
    fasilitasPeternakan: false,
    jalurTransportasi: false,
});

// Modals & Drawer State
const isChatOpen = ref(false);
const isHelpOpen = ref(false);
const isMobileFilterOpen = ref(false);
const isRegionDetailOpen = ref(false);
const selectedKecamatanForDetailId = ref<string | null>(null);
const selectedKecamatanForDetail = computed<KecamatanData | null>(() => {
    if (!selectedKecamatanForDetailId.value) return null;
    return kecamatanList.value.find(k => k.id === selectedKecamatanForDetailId.value) ?? null;
});
const showStealthLogin = ref(false);

function openStealthLogin() {
    if (!isAuthenticated.value) {
        showStealthLogin.value = true;
    }
}

function handleOpenRegionDetail(kec?: KecamatanData | null) {
    const targetKec = kec ?? selectedKecamatan.value;
    selectedKecamatanForDetailId.value = targetKec?.id ?? null;
    isRegionDetailOpen.value = true;
}

// Perhitungan Kuantil 5 Kelas
const quantiles = computed(() => {
    return calculateQuantiles(kecamatanList.value, selectedMetric.value.id as keyof KecamatanData);
});

// Kecamatan yang dipilih untuk popup & panel kontekstual
const selectedKecamatan = computed(() => {
    if (!selectedKecamatanId.value) return null;
    return kecamatanList.value.find(k => k.id === selectedKecamatanId.value) || null;
});

const selectedKecamatanDesaList = computed<PublicDesaEntry[] | undefined>(() => {
    if (!selectedKecamatanId.value) return undefined;
    return publicDesaList.value.filter(d => d.kecamatan_id === selectedKecamatanId.value);
});

const selectedDetailDesaList = computed<PublicDesaEntry[] | undefined>(() => {
    const id = selectedKecamatanForDetail.value?.id;
    if (!id) return undefined;
    return publicDesaList.value.filter(d => d.kecamatan_id === id);
});

function handleSelectKecamatan(id: string) {
    if (!id || selectedKecamatanId.value === id) {
        selectedKecamatanId.value = undefined;
        selectedDesaId.value = null;
    } else {
        selectedKecamatanId.value = id;
        selectedDesaId.value = null;
    }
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

function resetFilter() {
    selectedMetric.value = METRIC_LIST[0];
    activeKategori.value = 'Populasi';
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

function handleKeyDown(e: KeyboardEvent) {
    if (e.ctrlKey && e.shiftKey && e.key.toLowerCase() === 'l') {
        if (!isAuthenticated.value) {
            e.preventDefault();
            showStealthLogin.value = true;
        }
        return;
    }
    if (e.key === 'Escape') {
        selectedKecamatanId.value = undefined;
        selectedDesaId.value = null;
        isChatOpen.value = false;
        isHelpOpen.value = false;
        isMobileFilterOpen.value = false;
        isRegionDetailOpen.value = false;
        showStealthLogin.value = false;
    }
}

function mapPublicZona(status?: string | null): 'bahaya' | 'waspada' | 'aman' {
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
        .replace(/^(desa|kelurahan|kel\.?)\s+/i, '')
        .replace(/\s+/g, '')
        .trim();
}

function buildPublicQualitativeUrl(): string {
    const incoming = typeof window !== 'undefined' ? new URLSearchParams(window.location.search) : new URLSearchParams();
    const params = new URLSearchParams();

    const tahun = incoming.get('tahun')?.trim();
    if (tahun && /^\d{4}$/.test(tahun)) {
        params.set('tahun', tahun);
    }

    const triwulan = incoming.get('triwulan')?.trim().toLowerCase();
    if (triwulan && ['1', '2', '3', '4', 'all'].includes(triwulan)) {
        params.set('triwulan', triwulan);
    }

    const komoditas = incoming.get('komoditas')?.trim().toLowerCase();
    if (komoditas && komoditas !== 'all' && komoditas !== 'semua' && /^[a-z0-9_-]{1,64}$/.test(komoditas)) {
        params.set('komoditas', komoditas);
    }

    const qs = params.toString();
    return qs ? `/api/v1/public/peta-kualitatif?${qs}` : '/api/v1/public/peta-kualitatif';
}

function sanitizeSourceQuarters(raw: unknown): Record<string, number[]> | undefined {
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const result: Record<string, number[]> = {};
    for (const [metric, quarters] of Object.entries(raw as Record<string, unknown>)) {
        if (!Array.isArray(quarters)) continue;
        const validQuarters = quarters.filter(
            (q): q is number => typeof q === 'number' && Number.isInteger(q) && q >= 1 && q <= 4,
        );
        if (validQuarters.length > 0) {
            result[metric] = validQuarters;
        }
    }
    return Object.keys(result).length > 0 ? result : undefined;
}

function sanitizeMultiQuarter(raw: unknown): Record<string, boolean> | undefined {
    if (!raw || typeof raw !== 'object' || Array.isArray(raw)) return undefined;
    const result: Record<string, boolean> = {};
    for (const [metric, flag] of Object.entries(raw as Record<string, unknown>)) {
        if (typeof flag === 'boolean') {
            result[metric] = flag;
        }
    }
    return Object.keys(result).length > 0 ? result : undefined;
}

async function syncPublicPortalFromDb(): Promise<void> {
    const [zonasiRes, kualitatifRes, rphRes] = await Promise.allSettled([
        fetch('/api/v1/public/zonasi', { headers: { Accept: 'application/json' } }),
        fetch(buildPublicQualitativeUrl(), { headers: { Accept: 'application/json' } }),
        fetch('/api/v1/public/rph', { headers: { Accept: 'application/json' } }),
    ]);

    let zonasiData: {
        metadata?: { updated_at?: string; tahun?: number };
        features?: Array<{
            properties?: {
                kode_kecamatan?: string;
                nama_kecamatan?: string;
                luas_wilayah_km2?: number;
                status_zona?: string;
                tahun?: number;
            };
        }>;
    } | null = null;

    if (zonasiRes.status === 'fulfilled' && zonasiRes.value.ok) {
        zonasiData = await zonasiRes.value.json().catch(() => null);
    }

    let kualitatifData: {
        metadata?: { updated_at?: string };
        thematic_intervals?: ThematicIntervalItem[];
        ews_thresholds?: Record<string, unknown>;
        kecamatan?: Array<{
            kode_kecamatan?: string;
            nama_kecamatan?: string;
            population_classes?: Record<string, Pick<ThematicIntervalItem, 'tier' | 'label' | 'color_hex'>>;
            source_quarters?: Record<string, number[]>;
            multi_quarter?: Record<string, boolean>;
            qualitative_tiers?: Record<string, number>;
            category_tiers?: Record<string, string>;
            carrying_capacity_status?: string | null;
            carrying_capacity_available?: boolean;
            status_zonasi_ews?: string;
        }>;
        desa?: Array<{
            id?: number;
            kode_desa?: string;
            kecamatan_id?: number;
            kode_kecamatan?: string;
            nama_desa?: string;
            status_zonasi_ews?: string;
            heatmap_weight?: number;
        }>;
    } | null = null;

    if (kualitatifRes.status === 'fulfilled' && kualitatifRes.value.ok) {
        kualitatifData = await kualitatifRes.value.json().catch(() => null);
    }

    if (rphRes.status === 'fulfilled' && rphRes.value.ok) {
        const rphData = (await rphRes.value.json().catch(() => null)) as {
            features?: Array<{
                id?: string | number;
                geometry?: { coordinates?: [number, number] };
                properties?: Record<string, any>;
            }>;
        } | null;

        if (Array.isArray(rphData?.features)) {
            facilities.value = rphData.features
                .map((f, idx) => {
                    const coords = f.geometry?.coordinates;
                    const lng = Array.isArray(coords) ? Number(coords[0]) : NaN;
                    const lat = Array.isArray(coords) ? Number(coords[1]) : NaN;
                    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return null;
                    return {
                        ...(f.properties ?? {}),
                        id: f.id ?? `rph-${idx}`,
                        lat,
                        lng,
                    };
                })
                .filter((item): item is Record<string, any> & { id: string | number; lat: number; lng: number } => item !== null);
        }
    }

    if (Array.isArray(kualitatifData?.thematic_intervals) && kualitatifData.thematic_intervals.length > 0) {
        thematicIntervals.value = kualitatifData.thematic_intervals;
    }

    const rawEws = kualitatifData?.ews_thresholds as Record<string, unknown> | undefined;
    if (rawEws) {
        const hasNumericPolicy =
            rawEws.ambang_kuning_maks !== undefined &&
            rawEws.ambang_kuning_maks !== null &&
            rawEws.ambang_merah_min !== undefined &&
            rawEws.ambang_merah_min !== null;
        const kuningMaks = Number(rawEws.ambang_kuning_maks);
        const merahMin = Number(rawEws.ambang_merah_min);

        if (hasNumericPolicy && Number.isFinite(kuningMaks) && Number.isFinite(merahMin)) {
            const jendelaRaw = rawEws.jendela_hari_aktif;
            const jendelaHari =
                jendelaRaw !== undefined && jendelaRaw !== null && Number.isFinite(Number(jendelaRaw))
                    ? Number(jendelaRaw)
                    : undefined;
            ewsThresholds.value = {
                ambang_kuning_min: Number(rawEws.ambang_kuning_min ?? 1),
                ambang_kuning_maks: kuningMaks,
                ambang_merah_min: merahMin,
                ...(jendelaHari !== undefined ? { jendela_hari_aktif: jendelaHari } : {}),
                ...(typeof rawEws.penyakit_kode === 'string' ? { penyakit_kode: rawEws.penyakit_kode } : {}),
            };
        } else if ('HIJAU' in rawEws || 'KUNING' in rawEws || 'MERAH' in rawEws) {
            // Tolerate qualitative { HIJAU, KUNING, MERAH } payload without breaking numeric EwsThresholdPolicy
            ewsThresholds.value = undefined;
        }
    }

    const zonasiFeatures = Array.isArray(zonasiData?.features) ? zonasiData.features : [];
    const qualKecList = Array.isArray(kualitatifData?.kecamatan) ? kualitatifData.kecamatan : [];
    const updatedDate =
        kualitatifData?.metadata?.updated_at?.slice(0, 10) ??
        zonasiData?.metadata?.updated_at?.slice(0, 10);

    kecamatanList.value = KECAMATAN_LIST.flatMap(base => {
        const k = sanitizePublicKecamatan(base);
        const kKode = normalizeKodeKec(k.kode_kec);
        const kNama = normalizeNamaKec(k.nama);

        const zMatch = zonasiFeatures.find(f => {
            const p = f.properties;
            if (!p) return false;
            return (
                (p.kode_kecamatan && normalizeKodeKec(p.kode_kecamatan) === kKode) ||
                (p.nama_kecamatan && normalizeNamaKec(p.nama_kecamatan) === kNama)
            );
        });

        const qMatch = qualKecList.find(q => {
            return (
                (q.kode_kecamatan && normalizeKodeKec(q.kode_kecamatan) === kKode) ||
                (q.nama_kecamatan && normalizeNamaKec(q.nama_kecamatan) === kNama)
            );
        });

        const statusZona = qMatch?.status_zonasi_ews ?? zMatch?.properties?.status_zona;
        if (!statusZona) return [];
        const dbArea = zMatch?.properties?.luas_wilayah_km2;

        const rawPopClasses = qMatch?.population_classes;
        const mappedPopClasses = rawPopClasses && typeof rawPopClasses === 'object'
            ? Object.fromEntries(
                Object.entries(rawPopClasses).map(([key, item]) => [
                    key,
                    { tier: item.tier, label: item.label, color_hex: item.color_hex, min_value: 0, max_value: null, satuan: '', kategori: 'populasi' },
                ]),
            )
            : undefined;
        const hasPopulationClasses = mappedPopClasses !== undefined;
        const populationSourceQuarters = sanitizeSourceQuarters(qMatch?.source_quarters);
        const populationMultiQuarter = sanitizeMultiQuarter(qMatch?.multi_quarter);

        return {
            ...k,
            zona: mapPublicZona(statusZona),
            luas_wilayah_km2: typeof dbArea === 'number' && dbArea > 0 ? dbArea : k.luas_wilayah_km2,
            kasus_tahun: Number(zMatch?.properties?.tahun ?? zonasiData?.metadata?.tahun ?? 0),
            ...(hasPopulationClasses ? { population_classes: mappedPopClasses } : {}),
            ...(populationSourceQuarters ? { population_source_quarters: populationSourceQuarters } : {}),
            ...(populationMultiQuarter ? { population_multi_quarter: populationMultiQuarter } : {}),
            qualitative_tiers: qMatch?.qualitative_tiers ?? k.qualitative_tiers,
            category_tiers: qMatch?.category_tiers ?? k.category_tiers,
            carrying_capacity_status: qMatch?.carrying_capacity_available === false
                ? undefined
                : qMatch?.carrying_capacity_status ?? undefined,
            last_updated: updatedDate || k.last_updated,
            is_qualitative_only: true,
        };
    });

    const qualDesaList = Array.isArray(kualitatifData?.desa) ? kualitatifData.desa : [];
    if (qualDesaList.length > 0) {
        const byKode = new Map<string, typeof qualDesaList[number]>();
        const byNama = new Map<string, typeof qualDesaList[number]>();
        for (const item of qualDesaList) {
            const kode = normalizeKodeKec(item.kode_desa);
            const kecKey = normalizeKodeKec(item.kode_kecamatan) || (kode.length >= 6 ? kode.slice(0, 6) : '') || String(item.kecamatan_id ?? '').trim().toLowerCase();
            const nama = normalizeNamaDesa(item.nama_desa);
            if (kode) byKode.set(kode, item);
            if (kecKey && nama) byNama.set(`${kecKey}:${nama}`, item);
        }

        publicDesaList.value = BANYUMAS_DESA_LIST.flatMap(base => {
            const d = sanitizePublicDesa(base);
            const dKode = normalizeKodeKec(d.kode_kd);
            const dKecKey = normalizeKodeKec(d.kode_kec) || (dKode.length >= 6 ? dKode.slice(0, 6) : '') || String(d.kecamatan_id ?? '').trim().toLowerCase();
            const dNama = normalizeNamaDesa(d.nama);
            const match = byKode.get(dKode) ?? (dKecKey && dNama ? byNama.get(`${dKecKey}:${dNama}`) : undefined);
            if (!match?.status_zonasi_ews) return [];
            const statusEws = match.status_zonasi_ews.toUpperCase();
            return {
                ...d,
                status_zonasi_ews: statusEws,
                zona: statusEws.toLowerCase(),
                heatmap_weight: typeof match.heatmap_weight === 'number' ? match.heatmap_weight : undefined,
                is_qualitative_only: true,
            };
        });
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
    void syncPublicPortalFromDb();
});

onBeforeUnmount(() => {
    window.removeEventListener('keydown', handleKeyDown);
});
</script>

<template>
    <Head title="Ternakverse - Portal Publik WebGIS Peternakan Kab. Banyumas" />

    <!-- 100vh FIXED GEOSPATIAL COMMAND CENTER APPLICATION SHELL -->
    <div class="portal-viewport-shell h-screen w-screen overflow-hidden dark:bg-[#090909] bg-[#FFFFFF] dark:text-[#F5F5F5] text-[#171B17] flex flex-col font-ui antialiased selection:bg-neutral-800 selection:text-white dark:selection:bg-emerald-500 dark:selection:text-slate-950 transition-colors">
        
        <slot />
        <!-- TOP COMMAND BAR (WebGisHeader) -->
        <WebGisHeader
            v-model:mapEngine="mapEngine"
            :current-role="currentRole"
            :user-name="userName"
            :user-role-title="userRoleTitle"
            @resetFilter="resetFilter"
            @openHelp="isHelpOpen = true"
            @openStealthLogin="openStealthLogin"
        />

        <!-- EMERGENCY BROADCAST BANNER -->
        <EmergencyBanner class="mx-3 mt-2 sm:mx-4 shrink-0" />

        <!-- MAIN CONTAINER (Fills remaining viewport height cleanly) -->
        <main class="flex-1 min-h-0 flex overflow-hidden relative w-full">
            <!-- Left Sidebar Desktop (300px on lg, 360px on xl) -->
            <div class="hidden lg:flex w-[300px] xl:w-[360px] h-full min-h-0 shrink-0 flex-col overflow-y-auto overflow-x-hidden dark:bg-[#090909] bg-[#FFFFFF] border-r dark:border-[#1E1E1E] border-[#E0E4DD] p-3 custom-sidebar-scroll transition-colors">
                <MapSidebar
                    :selected-metric="selectedMetric"
                    :active-kategori="activeKategori"
                    :kecamatan-list="kecamatanList"
                    :quantiles="quantiles"
                    current-role="publik"
                    :selected-kecamatan-id="selectedKecamatanId"
                    :desa-list="selectedKecamatanDesaList"
                    :thematic-intervals="thematicIntervals"
                    :ews-thresholds="ewsThresholds"
                    v-model:layerStates="layerStates"
                    @update:active-kategori="activeKategori = $event"
                    @update:selected-metric="selectedMetric = $event"
                    @select-kecamatan="handleSelectKecamatan"
                />
            </div>

            <!-- Map Area (Fills Remaining Space) -->
            <div class="flex-1 min-w-0 min-h-0 h-full relative overflow-hidden">
                <!-- Peta Asli Leaflet Banyumas -->
                <LeafletWebGisMap
                    ref="leafletMapRef"
                    :selected-metric="selectedMetric"
                    :quantiles="quantiles"
                    current-role="publik"
                    :selected-kecamatan-id="selectedKecamatanId"
                    :layer-states="layerStates"
                    :facilities="facilities"
                    :kecamatan-list="kecamatanList"
                    :desa-list="publicDesaList"
                    :ews-thresholds="ewsThresholds"
                    :thematic-intervals="thematicIntervals"
                    @select-kecamatan="handleSelectKecamatan"
                    @select-desa="handleSelectDesa"
                />

                <!-- Floating Contextual Panels (Top-Right) -->
                <SelectedRegionPanel
                    v-if="selectedKecamatan"
                    :kecamatan="selectedKecamatan"
                    :selected-metric="selectedMetric"
                    current-role="publik"
                    :selected-desa-id="selectedDesaId"
                    :desa-list="selectedKecamatanDesaList"
                    :thematic-intervals="thematicIntervals"
                    :ews-thresholds="ewsThresholds"
                    :kecamatan-list="kecamatanList"
                    @close="selectedKecamatanId = undefined; selectedDesaId = null"
                    @drill-down="handleOpenRegionDetail"
                    @open-rules="handleOpenRegionDetail"
                    @focus-desa="handleSelectDesa"
                />

                <!-- Floating Mobile Sidebar Trigger Button (< 1024px) -->
                <button
                    type="button"
                    @click="isMobileFilterOpen = true"
                    class="lg:hidden absolute bottom-3 left-[64px] sm:bottom-[68px] sm:left-4 z-30 h-11 px-3 sm:px-4 rounded-xl max-w-[calc(100%-9.75rem)] sm:max-w-[calc(100%-2rem)] dark:bg-[#111513] bg-white hover:dark:bg-[#181818] hover:bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] text-xs font-semibold flex items-center gap-2 shadow-tv-floating cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    aria-label="Buka Filter Data & Layer Peta"
                >
                    <SlidersHorizontal class="w-4 h-4 dark:text-[#00D084] text-[#171B17] shrink-0" />
                    <span class="whitespace-nowrap">Filter &amp; Layer</span>
                    <span class="px-1.5 py-0.5 rounded-md dark:bg-[#063D2D] bg-[#F4F5F2] dark:text-[#00D084] text-[#171B17] border dark:border-[#00D084]/30 border-[#171B17]/20 text-xs font-bold truncate max-w-[68px] sm:max-w-[100px]">
                        {{ selectedMetric.label }}
                    </span>
                </button>
            </div>

            <!-- Floating Chatbot (Bottom-Right) -->
            <ChatbotDrawer
                :kecamatan-list="kecamatanList"
                :is-open="isChatOpen"
                :current-role="'publik'"
                @open="isChatOpen = true"
                @close="isChatOpen = false"
            />
        </main>

        <!-- Mobile Filter Modal (< 1024px Centered Modal Dialog) -->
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
                        <h2 class="font-display font-bold text-sm dark:text-[#F5F5F5] text-[#171B17]">Kontrol WebGIS</h2>
                    </div>
                    <button
                        type="button"
                        @click="isMobileFilterOpen = false"
                        class="w-11 h-11 sm:w-9 sm:h-9 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#F5F5F5] hover:text-[#171B17] flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        aria-label="Tutup Kontrol WebGIS"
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
                        current-role="publik"
                        :selected-kecamatan-id="selectedKecamatanId"
                        :desa-list="selectedKecamatanDesaList"
                        :thematic-intervals="thematicIntervals"
                        :ews-thresholds="ewsThresholds"
                        v-model:layerStates="layerStates"
                        @update:active-kategori="activeKategori = $event"
                        @update:selected-metric="selectedMetric = $event; isMobileFilterOpen = false"
                        @select-kecamatan="handleSelectKecamatan($event); isMobileFilterOpen = false"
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
                        Panduan Peta Publik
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
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">1. Peta Asli Banyumas:</strong> Peta menampilkan batas geografis riil 27 kecamatan dan 331 desa/kelurahan di Kabupaten Banyumas dengan basemap resmi Esri Dark Canvas atau Citra Satelit.
                    </p>
                    <p>
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">2. Kategori Kualitatif:</strong> Portal Publik menyajikan informasi dalam kategori visual (Sangat Tinggi, Tinggi, Sedang, Rendah, Sangat Rendah) untuk kenyamanan masyarakat umum.
                    </p>
                    <p>
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">3. Interaktivitas:</strong> Klik pada poligon kecamatan manapun untuk memunculkan ringkasan status wilayah dan kesehatan hewan di panel kanan atas.
                    </p>
                    <p>
                        <strong class="dark:text-[#F5F5F5] text-[#171B17]">4. Layer Geospasial:</strong> Gunakan menu switch layer pada sidebar kiri untuk mengaktifkan batas desa, heatmap populasi, atau titik fasilitas peternakan.
                    </p>
                </div>

                <div class="mt-6 pt-4 border-t dark:border-[#1E1E1E] border-[#E0E4DD] flex justify-end">
                    <button
                        type="button"
                        @click="isHelpOpen = false"
                        class="h-10 px-5 rounded-xl dark:bg-[#00D084] dark:text-[#062117] hover:dark:bg-[#00F0A0] bg-[#171B17] text-white hover:bg-[#2A312A] font-semibold text-xs transition-colors cursor-pointer shadow-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        Mengerti
                    </button>
                </div>
            </div>
        </div>

        <!-- Region Detail Analytics Modal -->
        <RegionDetailAnalyticsModal
            :is-open="isRegionDetailOpen"
            :kecamatan="selectedKecamatanForDetail"
            :selected-metric="selectedMetric"
            current-role="publik"
            :desa-list="selectedDetailDesaList"
            :thematic-intervals="thematicIntervals"
            :ews-thresholds="ewsThresholds"
            :kecamatan-list="kecamatanList"
            @close="isRegionDetailOpen = false"
            @focus-desa="handleSelectDesa"
        />

        <!-- Stealth Login Modal (Guest Only: Ctrl+Shift+L or Triple-Click VETA Logo) -->
        <StealthLoginModal :open="showStealthLogin" @close="showStealthLogin = false" />

        <!-- Diagnostic Box -->
        <DiagnosticBox />
    </div>
</template>

<style scoped>
@supports (height: 100dvh) {
    .portal-viewport-shell {
        height: 100dvh;
    }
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
