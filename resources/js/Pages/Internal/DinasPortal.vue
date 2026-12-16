<script setup lang="ts">
import { ref, computed, watch, onMounted } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import type { SharedData, User } from '../../types';
import { KECAMATAN_LIST, METRIC_LIST, KecamatanData, MetricDefinition, calculateQuantiles, formatAngka } from '../../data/banyumasData';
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
const availableTahunOptions = computed<number[]>(() => {
    const endYear = Math.max(2026, currentYear);
    const years: number[] = [];
    for (let y = 2024; y <= endYear; y++) {
        years.push(y);
    }
    return years;
});
let dinasMapFetchSequence = 0;
const kecamatanList = ref<KecamatanData[]>([...KECAMATAN_LIST]);
const selectedKecamatanId = ref<string | undefined>(undefined);
const selectedDesaId = ref<string | null>(null);
const mapEngine = ref<'real' | 'vector'>('real');
const leafletMapRef = ref<any>(null);
const isMobileFilterOpen = ref(false);
const isHelpOpen = ref(false);
const isRegionDetailOpen = ref(false);
const selectedKecamatanForDetail = ref<KecamatanData | null>(null);
const facilityCounts = ref<{ puskeswan: number | null; rph: number | null; pasarHewan: number | null }>({
    puskeswan: null,
    rph: null,
    pasarHewan: null,
});

function handleOpenRegionDetail(kec?: KecamatanData | null) {
    selectedKecamatanForDetail.value = kec ?? selectedKecamatan.value;
    isRegionDetailOpen.value = true;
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

async function syncDinasMapFromDb(): Promise<void> {
    const requestSeq = ++dinasMapFetchSequence;
    try {
        const params = new URLSearchParams();
        params.set('tahun', String(selectedTahun.value));
        if (selectedTriwulan.value !== 'all') {
            params.set('triwulan', String(selectedTriwulan.value));
        }
        const res = await fetch(`/api/v1/internal/peta/kabupaten?${params.toString()}`, {
            credentials: 'include',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        if (!res.ok || requestSeq !== dinasMapFetchSequence) return;

        const data = (await res.json().catch(() => null)) as {
            metadata?: { updated_at?: string; tahun?: number | string };
            features?: Array<{
                properties?: {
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
                        total?: number;
                    };
                    produksi?: {
                        daging_kg?: number;
                        susu_liter?: number;
                        telur_butir?: number;
                    };
                    kesehatan_hewan?: {
                        kasus_pmk?: number;
                        kasus_lsd?: number;
                        total_kasus?: number;
                        kasus_aktif?: number;
                        kasus_tahun?: number | string;
                    };
                };
            }>;
        } | null;

        if (requestSeq !== dinasMapFetchSequence) return;

        const features = Array.isArray(data?.features) ? data.features : [];
        if (features.length === 0) return;

        const updatedDate = data?.metadata?.updated_at?.slice(0, 10);
        kecamatanList.value = kecamatanList.value.map(k => {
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
            if (!p) return k;

            const pop = p.populasi;
            const prod = p.produksi;
            const kes = p.kesehatan_hewan;

            const ayamPotong = typeof pop?.ayam_potong === 'number' ? pop.ayam_potong : k.ayam_potong;
            const ayamPetelur = typeof pop?.ayam_telur === 'number' ? pop.ayam_telur : k.ayam_petelur;
            const sapiPotong = typeof pop?.sapi_potong === 'number' ? pop.sapi_potong : k.sapi_potong;
            const sapiPerah = typeof pop?.sapi_perah === 'number' ? pop.sapi_perah : k.sapi_perah;
            const kambing = typeof pop?.kambing === 'number' ? pop.kambing : k.kambing;
            const domba = typeof pop?.domba === 'number' ? pop.domba : k.domba;
            const populasiTotal =
                typeof pop?.total === 'number'
                    ? pop.total
                    : typeof p.total_populasi === 'number'
                      ? p.total_populasi
                      : k.populasi_total;

            const dagingKg =
                typeof prod?.daging_kg === 'number'
                    ? prod.daging_kg
                    : typeof p.produksi_daging_kg === 'number'
                      ? p.produksi_daging_kg
                      : k.daging_sapi;
            const susuLiter =
                typeof prod?.susu_liter === 'number'
                    ? prod.susu_liter
                    : typeof p.produksi_susu_liter === 'number'
                      ? p.produksi_susu_liter
                      : k.susu_sapi;
            const telurButir =
                typeof prod?.telur_butir === 'number'
                    ? prod.telur_butir
                    : typeof p.produksi_telur_butir === 'number'
                      ? p.produksi_telur_butir
                      : k.telur_ayam;

            const pmk = typeof kes?.kasus_pmk === 'number' ? kes.kasus_pmk : k.pmk;
            const lsd = typeof kes?.kasus_lsd === 'number' ? kes.kasus_lsd : k.lsd;
            const kasusTotal =
                typeof kes?.kasus_aktif === 'number'
                    ? kes.kasus_aktif
                    : typeof kes?.total_kasus === 'number'
                      ? kes.total_kasus
                      : pmk + lsd;

            const rawYear = Number(p.kasus_tahun ?? kes?.kasus_tahun ?? p.tahun ?? data?.metadata?.tahun);

            return {
                ...k,
                sapi_potong: sapiPotong,
                sapi_perah: sapiPerah,
                kambing,
                domba,
                ayam_potong: ayamPotong,
                ayam_broiler: ayamPotong,
                ayam_petelur: ayamPetelur,
                populasi_total: populasiTotal,
                daging_sapi: dagingKg,
                susu_sapi: susuLiter,
                susu_liter: susuLiter,
                telur_ayam: telurButir,
                produksi_total: prod ? Math.round(dagingKg + susuLiter + telurButir) : k.produksi_total,
                pmk,
                lsd,
                kasus_total: kasusTotal,
                kasus_tahun: Number.isFinite(rawYear) && rawYear > 2000 ? rawYear : (k.kasus_tahun ?? 2026),
                zona: mapDinasZona(p.status_zonasi_ews ?? p.status_zonasi),
                last_updated: updatedDate || k.last_updated,
            };
        });
    } catch {
        // Pertahankan KECAMATAN_LIST sebagai fallback offline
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
    void syncDinasMapFromDb();
});

onMounted(() => {
    void syncDinasMapFromDb();
    void syncFacilityKpisFromDb();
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
                        Populasi Banyumas: <strong class="dark:text-white text-[#171B17] font-mono tabular-nums">{{ formatAngka(totalPopulasiBanyumas) }} ekor</strong>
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
                        Surveilans: Bebas Antraks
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
            <!-- Sidebar Kiri Desktop (Pinned pada lg:flex, Mode Dinas: Kuantitatif) -->
            <div class="hidden lg:flex w-[300px] xl:w-[360px] h-full min-h-0 shrink-0 flex-col overflow-y-auto overflow-x-hidden dark:bg-[#090909] bg-[#FFFFFF] border-r dark:border-[#1E1E1E] border-[#E0E4DD] p-3 custom-sidebar-scroll transition-colors">
                <MapSidebar
                    :selected-metric="selectedMetric"
                    :active-kategori="activeKategori"
                    :kecamatan-list="kecamatanList"
                    :quantiles="quantiles"
                    :current-role="currentRole"
                    :selected-kecamatan-id="selectedKecamatanId"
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

