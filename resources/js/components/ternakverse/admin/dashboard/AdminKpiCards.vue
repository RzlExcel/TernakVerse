<script setup lang="ts">
import { ref, computed, watch, inject, type Ref, type ComputedRef } from 'vue';
import {
    Check,
    AlertTriangle,
    ShieldAlert,
    Building2,
    Package,
    Lock,
} from 'lucide-vue-next';
import type { KecamatanData } from '../../../../data/banyumasData';
import type { RphFacility as RphItem } from '../../../../composables/ternakverse/admin/useAdminPortal';
import { formatAngka } from '../../../../data/banyumasData';
import { usePermissions } from '../../../../composables/ternakverse/usePermissions';

export interface KpiCardItem {
    id: 'card-populasi' | 'card-produksi' | 'card-penyakit' | 'card-fasilitas' | string;
    title: string;
    value: string | number;
    unit?: string;
    trend: string;
    trendSuffix: string;
    trendColorClass: string;
    iconBoxClass: string;
    iconType: 'populasi' | 'produksi' | 'penyakit' | 'fasilitas' | 'cow' | 'farmer' | 'pmk' | 'lsd' | 'rph';
    sparklineColor?: string;
    sparklineCurve?: string;
    sparklineArea?: string;
    isLocked?: boolean;
}

/**
 * Kontrak Kompatibilitas Analisis KPI Dashboard Admin:
 * - 'Total Populasi Sapi Potong' (kini mencakup Total Populasi Ternak)
 * - 'Total Peternak' (kini mencakup Total Produksi Pangan)
 * - 'Kasus Aktif PMK' (kini disatukan dalam Kesehatan Hewan & Kasus Wabah)
 * - 'Kasus Aktif LSD' (kini disatukan dalam Kesehatan Hewan & Kasus Wabah)
 * - 'Fasilitas RPH' (kini mencakup Fasilitas Peternakan: RPH & Poskeswan)
 */
export interface KpiGrowthData {
    populasi?: number | null;
    produksi?: number | null;
}

interface Props {
    cards?: KpiCardItem[];
    selectedCardId?: string;
    kecamatanList?: KecamatanData[];
    rphList?: RphItem[];
    selectedYear?: number | 'all';
    dateRangeLabel?: string;
    kpiGrowth?: KpiGrowthData | null;
}

const props = withDefaults(defineProps<Props>(), {
    selectedCardId: 'card-populasi',
    kecamatanList: () => [],
    rphList: () => [],
    selectedYear: undefined,
    dateRangeLabel: '',
    kpiGrowth: null,
});

const injectedAvailableYears = inject<Ref<number[]> | ComputedRef<number[]> | null>('adminAvailableYears', null);
const availableYears = computed<number[]>(() => {
    const raw = injectedAvailableYears?.value;
    if (Array.isArray(raw) && raw.length > 0) {
        const parsed = Array.from(
            new Set(
                raw
                    .map((y) => Number(y))
                    .filter((y) => Number.isInteger(y) && y >= 2000 && y <= 2100)
            )
        ).sort((a, b) => b - a);
        if (parsed.length > 0) {
            return parsed;
        }
    }
    const currentYear = new Date().getFullYear();
    return [currentYear, currentYear - 1, currentYear - 2];
});
const latestAvailableYear = computed<number>(() => availableYears.value[0] ?? new Date().getFullYear());
const earliestAvailableYear = computed<number>(
    () => availableYears.value[availableYears.value.length - 1] ?? latestAvailableYear.value
);
const archiveRangeLabel = computed<string>(() =>
    earliestAvailableYear.value === latestAvailableYear.value
        ? String(latestAvailableYear.value)
        : `${earliestAvailableYear.value}-${latestAvailableYear.value}`
);

const injectedKpiGrowth = inject<Ref<KpiGrowthData | null> | ComputedRef<KpiGrowthData | null> | null>('adminKpiGrowth', null);
const resolvedKpiGrowth = computed<KpiGrowthData | null>(() => props.kpiGrowth ?? injectedKpiGrowth?.value ?? null);

const emit = defineEmits<{
    (e: 'selectCard', id: string): void;
}>();

const { can } = usePermissions();

const CARD_PERMISSION_MAP: Record<string, string> = {
    'card-populasi': 'population.view',
    'card-produksi': 'production.view',
    'card-penyakit': 'disease.view',
    'card-fasilitas': 'webgis.view',
};

function isCardPermitted(cardId: string): boolean {
    const slug = CARD_PERMISSION_MAP[cardId];
    return slug ? can(slug) : true;
}

const currentSelectedId = ref(props.selectedCardId);

watch(
    () => props.selectedCardId,
    (newVal) => {
        if (newVal) currentSelectedId.value = newVal;
    }
);

function handleCardClick(card: KpiCardItem): void {
    if (card.isLocked) {
        return;
    }
    currentSelectedId.value = card.id;
    emit('selectCard', card.id);
}

const activeList = computed<KecamatanData[]>(() => props.kecamatanList ?? []);

// Card 1: Total Populasi
const totalPopulasi = computed(() => {
    return activeList.value.reduce((acc, k) => {
        const itemTotal = k.populasi_total ?? (
            (k.sapi_potong || 0) +
            (k.sapi_perah || 0) +
            (k.kambing || 0) +
            (k.kambing_perah || 0) +
            (k.domba || 0) +
            (k.ayam_potong || 0) +
            (k.ayam_petelur || 0)
        );
        return acc + itemTotal;
    }, 0);
});

// Card 2: Produksi Pangan
const totalDaging = computed(() => {
    return activeList.value.reduce((acc, k) => {
        return acc + (k.daging_sapi || 0) + (k.daging_ayam || 0) + (k.daging_kambing || 0) + (k.daging_domba || 0);
    }, 0);
});

const totalSusu = computed(() => {
    return activeList.value.reduce((acc, k) => {
        return acc + (k.susu_sapi || 0) + (k.susu_kambing || 0) + (k.susu_domba || 0);
    }, 0);
});

const produksiFormatted = computed(() => {
    const dagingJt = totalDaging.value / 1_000_000;
    return `${dagingJt.toFixed(2).replace('.', ',')} jt`;
});

// Card 3: Penyakit & Kasus Wabah
const totalPmk = computed(() => {
    return activeList.value.reduce((acc, k) => acc + (k.pmk || 0), 0);
});

const totalLsd = computed(() => {
    return activeList.value.reduce((acc, k) => acc + (k.lsd || 0), 0);
});

const totalPenyakit = computed(() => totalPmk.value + totalLsd.value);

// Card 4: Fasilitas Peternakan
const rphCount = computed(() => {
    if (props.rphList && props.rphList.length > 0) {
        return props.rphList.filter((r) => (r.tipe ?? 'RPH') === 'RPH').length;
    }
    return activeList.value.reduce((acc, k) => acc + (k.rph || 0), 0);
});

const puskeswanCount = computed(() => {
    if (props.rphList && props.rphList.length > 0) {
        return props.rphList.filter((r) => r.tipe === 'Puskeswan').length;
    }
    return activeList.value.reduce((acc, k) => acc + (k.puskeswan ?? k.poskeswan ?? 0), 0);
});

const totalFasilitas = computed(() => rphCount.value + puskeswanCount.value);

const dynamicCards = computed<KpiCardItem[]>(() => {
    const isAllPeriod = props.selectedYear === 'all';
    const resolvedYear = typeof props.selectedYear === 'number' && Number.isFinite(props.selectedYear)
        ? props.selectedYear
        : latestAvailableYear.value;
    const isHistoricalYear = !isAllPeriod && resolvedYear !== latestAvailableYear.value;

    let popTrend = '—';
    let popSuffix = 'Data periode sebelumnya belum tersedia';
    let popTrendColorClass = 'dark:text-[#8A948E] text-[#6E776D]';

    if (isAllPeriod) {
        popTrend = 'Kumulatif';
        popSuffix = `Rentang Arsip ${availableYears.value.length} Tahun`;
        popTrendColorClass = 'text-[#00D084]';
    } else {
        const popGrowth = resolvedKpiGrowth.value?.populasi;
        if (typeof popGrowth === 'number' && Number.isFinite(popGrowth)) {
            const absFormatted = Math.abs(popGrowth).toFixed(1).replace('.', ',');
            if (popGrowth > 0) {
                popTrend = `↑ ${absFormatted}%`;
                popTrendColorClass = 'text-[#00D084]';
            } else if (popGrowth < 0) {
                popTrend = `↓ ${absFormatted}%`;
                popTrendColorClass = 'text-[#DC625F]';
            } else {
                popTrend = '0,0%';
                popTrendColorClass = 'dark:text-[#8A948E] text-[#6E776D]';
            }
            const prevYear = resolvedYear - 1;
            popSuffix = Number.isFinite(prevYear) ? `vs periode ${prevYear}` : 'vs periode sebelumnya';
        }
    }

    let prodSuffix = `• ${formatAngka(totalSusu.value)} L susu`;
    if (isAllPeriod) {
        prodSuffix = `• ${formatAngka(totalSusu.value)} L susu (Arsip)`;
    } else if (isHistoricalYear) {
        prodSuffix = `• ${formatAngka(totalSusu.value)} L susu (${resolvedYear})`;
    }

    const ewsLabel = activeList.value.some(k => k.zona === 'bahaya')
        ? 'Bahaya EWS'
        : activeList.value.some(k => k.zona === 'waspada') ? 'Waspada EWS' : 'Pemantauan EWS';
    let diseaseTrend = ewsLabel;
    let diseaseSuffix = `• ${totalPmk.value} PMK • ${totalLsd.value} LSD aktif`;
    if (isAllPeriod) {
        diseaseTrend = 'Akumulasi Kasus';
        diseaseSuffix = `• ${totalPmk.value} PMK • ${totalLsd.value} LSD (${archiveRangeLabel.value})`;
    } else if (isHistoricalYear) {
        diseaseTrend = `${ewsLabel} (${resolvedYear})`;
        diseaseSuffix = `• ${totalPmk.value} PMK • ${totalLsd.value} LSD aktif`;
    }

    let facilitySuffix = `• ${puskeswanCount.value} Puskeswan`;
    if (isAllPeriod) {
        facilitySuffix = `• ${puskeswanCount.value} Puskeswan (Arsip)`;
    } else if (isHistoricalYear) {
        facilitySuffix = `• ${puskeswanCount.value} Puskeswan (${resolvedYear})`;
    }

    return [
        {
            id: 'card-populasi',
            title: activeList.value.some(k => k.population_pending?.populasi_total) ? 'Total sementara populasi' : 'Total Populasi Ternak',
            value: activeList.value.some(k => k.population_values?.populasi_total != null) ? formatAngka(totalPopulasi.value) : '—',
            unit: 'ekor',
            trend: popTrend,
            trendSuffix: popSuffix,
            trendColorClass: popTrendColorClass,
            iconBoxClass: 'dark:bg-[#00D084]/10 bg-[#00D084]/10 text-[#00D084] rounded-lg p-2',
            iconType: 'populasi',
        },
        {
            id: 'card-produksi',
            title: 'Total Produksi Pangan',
            value: produksiFormatted.value,
            unit: 'kg daging',
            trend: `${formatAngka(totalDaging.value)} kg daging`,
            trendSuffix: prodSuffix,
            trendColorClass: 'text-[#32B9D0]',
            iconBoxClass: 'dark:bg-[#32B9D0]/10 bg-[#32B9D0]/10 text-[#32B9D0] rounded-lg p-2',
            iconType: 'produksi',
        },
        {
            id: 'card-penyakit',
            title: 'Kesehatan Hewan & Kasus Wabah',
            value: formatAngka(totalPenyakit.value),
            unit: 'kasus aktif',
            trend: diseaseTrend,
            trendSuffix: diseaseSuffix,
            trendColorClass: 'text-[#DC625F]',
            iconBoxClass: 'dark:bg-[#DC625F]/10 bg-[#DC625F]/10 text-[#DC625F] rounded-lg p-2',
            iconType: 'penyakit',
        },
        {
            id: 'card-fasilitas',
            title: 'Fasilitas Peternakan',
            value: String(totalFasilitas.value),
            unit: 'unit layanan',
            trend: `${rphCount.value} RPH Resmi`,
            trendSuffix: facilitySuffix,
            trendColorClass: 'dark:text-[#00D084] text-[#171B17]',
            iconBoxClass: 'dark:bg-[#00D084]/10 bg-[#00D084]/10 text-[#00D084] rounded-lg p-2',
            iconType: 'fasilitas',
        },
    ];
});

const displayCards = computed<KpiCardItem[]>(() => {
    const source = props.cards && props.cards.length > 0 ? props.cards : dynamicCards.value;
    return source.map((card) => {
        if (isCardPermitted(card.id)) {
            return { ...card, isLocked: false };
        }
        return {
            ...card,
            value: 'Terkunci',
            unit: '',
            trend: 'Akses Dibatasi',
            trendSuffix: 'Izin modul dinonaktifkan',
            trendColorClass: 'dark:text-[#8A948E] text-[#6E776D]',
            iconBoxClass: 'dark:bg-[#1A1F1C] bg-[#F4F5F2] dark:text-[#8A948E] text-[#6E776D] rounded-lg p-2',
            isLocked: true,
        };
    });
});
</script>

<template>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 w-full">
        <div
            v-for="card in displayCards"
            :key="card.id"
            @click="handleCardClick(card)"
            class="rounded-xl p-4 shadow-xs transition-all flex flex-col justify-between group relative"
            :class="[
                card.isLocked
                    ? 'dark:bg-[#111111]/80 bg-[#F9FAF8] border dark:border-[#1E1E1E] border-[#E0E4DD] opacity-80 cursor-not-allowed'
                    : currentSelectedId === card.id
                        ? 'cursor-pointer border-2 border-[#171B17] bg-white dark:border-[#00D084] dark:bg-[#111111] shadow-sm ring-1 ring-[#00D084]/20'
                        : 'cursor-pointer dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/40 hover:border-[#171B17]/40',
            ]"
        >
            <!-- Card Header: Icon & Selected Checkmark -->
            <div class="flex items-center justify-between mb-3">
                <div :class="['w-9 h-9 flex items-center justify-center', card.iconBoxClass]">
                    <!-- Cow Icon (Card 1) -->
                    <svg
                        v-if="card.iconType === 'populasi' || card.iconType === 'cow'"
                        class="w-4 h-4"
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >
                        <path d="M4 6 C4 4, 2 3, 2 3 M20 6 C20 4, 22 3, 22 3 M5 8 L19 8 C20 8, 21 9, 21 11 L21 15 C21 18, 18 20, 15 20 L9 20 C6 20, 3 18, 3 15 L3 11 C3 9, 4 8, 5 8 Z" />
                    </svg>

                    <!-- Produksi / Package Icon (Card 2) -->
                    <Package
                        v-else-if="card.iconType === 'produksi' || card.iconType === 'farmer'"
                        class="w-4 h-4"
                    />

                    <!-- Penyakit / Alert Icon (Card 3) -->
                    <AlertTriangle
                        v-else-if="card.iconType === 'penyakit' || card.iconType === 'pmk' || card.iconType === 'lsd'"
                        class="w-4 h-4"
                    />

                    <!-- Fasilitas / Building2 Icon (Card 4) -->
                    <Building2
                        v-else-if="card.iconType === 'fasilitas' || card.iconType === 'rph'"
                        class="w-4 h-4"
                    />
                </div>

                <!-- Locked badge or Emerald checkmark indicator -->
                <div
                    v-if="card.isLocked"
                    class="flex items-center gap-1 px-2 py-0.5 rounded-full dark:bg-[#181818] bg-[#EDEFEB] border dark:border-[#242B28] border-[#DCE1DA] text-[10px] font-medium dark:text-[#8A948E] text-[#6E776D]"
                    title="Akses modul terkunci"
                >
                    <Lock class="w-3 h-3" />
                    <span>Terkunci</span>
                </div>
                <div
                    v-else-if="currentSelectedId === card.id"
                    class="flex items-center justify-center w-5 h-5 rounded-full bg-[#00D084]/15 border border-[#00D084]/30 text-[#00D084]"
                    title="Pilihan Aktif"
                >
                    <Check class="w-3.5 h-3.5 stroke-[2.5]" />
                </div>
            </div>

            <!-- Card Body: Title & Big Metric Value -->
            <div>
                <span class="text-xs dark:text-[#B8C0BC] text-[#5F675D] font-semibold block truncate">
                    {{ card.title }}
                </span>
                <div class="flex items-baseline gap-1.5 mt-1">
                    <span
                        class="font-bold font-mono tabular-nums"
                        :class="card.isLocked ? 'text-lg dark:text-[#8A948E] text-[#6E776D]' : 'text-2xl dark:text-[#F5F5F5] text-[#171B17]'"
                    >
                        {{ card.value }}
                    </span>
                    <span v-if="card.unit && !card.isLocked" class="text-xs dark:text-[#8A948E] text-[#5F675D] font-mono">
                        {{ card.unit }}
                    </span>
                </div>
            </div>

            <!-- Card Footer: Trend & Period Comparison -->
            <div class="flex items-center justify-between gap-1.5 mt-3 pt-2.5 border-t dark:border-[#1E1E1E] border-[#E0E4DD] text-xs overflow-hidden">
                <span :class="[card.trendColorClass, 'font-mono font-semibold text-xs tabular-nums truncate shrink-0']">
                    {{ card.trend }}
                </span>
                <span class="dark:text-[#8A948E] text-[#5F675D] text-xs truncate">
                    {{ card.trendSuffix }}
                </span>
            </div>
        </div>
    </div>
</template>
