<script setup lang="ts">
import { ref, computed, watch, type Component } from 'vue';
import {
    METRIC_LIST,
    type MetricDefinition,
    type KecamatanData,
    type ThematicIntervalItem,
    type EwsThresholdPolicy,
    resolveEwsThresholds,
    DEFAULT_5TIER_INTERVALS,
    getIntervalsByCategory,
    resolveThematicTier,
    formatThematicRange,
    formatAngka,
    getClassLevel,
    CHOROPLETH_DARK_CLASSES,
} from '../../data/banyumasData';
import { getDesaByKecamatan, getDesaStatusCounts, type DesaData } from '../../data/banyumasDesaData';
import {
    Search,
    ChevronDown,
    ChevronUp,
    Trophy,
    Layers,
    SlidersHorizontal,
    Activity,
    TrendingUp,
    Building2,
} from 'lucide-vue-next';
import CowIcon from '@/components/icons/CowIcon.vue';

interface LayerDefinition {
    id: string;
    label: string;
    sublabel: string;
    defaultState: boolean;
}

interface CategoryItem {
    id: 'Populasi' | 'Penyakit' | 'Produksi' | 'Fasilitas';
    label: string;
    icon: Component;
}

const props = withDefaults(
    defineProps<{
        selectedMetric: MetricDefinition;
        activeKategori: 'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas';
        kecamatanList: KecamatanData[];
        quantiles: number[];
        currentRole: 'publik' | 'dinas' | 'admin';
        selectedKecamatanId?: string;
        desaList?: DesaData[];
        layerStates?: Record<string, boolean>;
        canManageLayers?: boolean;
        thematicIntervals?: ThematicIntervalItem[];
        ewsThresholds?: EwsThresholdPolicy;
    }>(),
    {
        currentRole: 'publik',
        canManageLayers: true,
    }
);

const emit = defineEmits<{
    (e: 'update:activeKategori', val: 'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas'): void;
    (e: 'update:selectedMetric', val: MetricDefinition): void;
    (e: 'selectKecamatan', id: string): void;
    (e: 'update:layerStates', val: Record<string, boolean>): void;
}>();

// Definisi Kategori Tier 1
const CATEGORY_ITEMS: CategoryItem[] = [
    { id: 'Populasi', label: 'Populasi', icon: CowIcon },
    { id: 'Penyakit', label: 'Penyakit', icon: Activity },
    { id: 'Produksi', label: 'Produksi', icon: TrendingUp },
    { id: 'Fasilitas', label: 'Fasilitas', icon: Building2 },
];
const CATEGORIES = CATEGORY_ITEMS;

// State Combobox Tier 2 & Pencarian
const isComboboxOpen = ref(false);
const commoditySearch = ref('');

// Filter daftar komoditas berdasarkan Kategori Tier 1 dan Search Query
const filteredCommodities = computed(() => {
    return METRIC_LIST.filter(m => {
        const matchesCategory = m.kategori === props.activeKategori;
        const matchesQuery = m.label.toLowerCase().includes(commoditySearch.value.toLowerCase());
        return matchesCategory && matchesQuery;
    });
});

// Definisi Layer Peta (Card B)
const LAYER_DEFINITIONS: LayerDefinition[] = [
    { id: 'batasKabupaten', label: 'Batas Kabupaten', sublabel: 'Garis batas terluar wilayah', defaultState: true },
    { id: 'batasKecamatan', label: 'Batas Kecamatan', sublabel: 'Wilayah 27 kecamatan', defaultState: true },
    { id: 'batasDesa', label: 'Batas Desa', sublabel: 'Detail batas 331 desa/kelurahan', defaultState: false },
    { id: 'heatmapPopulasi', label: 'Heatmap Kepadatan Populasi', sublabel: 'Konsentrasi Spasial Populasi Ternak', defaultState: false },
    { id: 'fasilitasPeternakan', label: 'Fasilitas Peternakan', sublabel: 'Titik RPH, Puskeswan & Pasar Hewan', defaultState: false },
    { id: 'jalurTransportasi', label: 'Jalur Transportasi', sublabel: 'Jaringan jalan utama & arteri', defaultState: false },
];

interface FacilitySubFilter {
    id: string;
    label: string;
    shortLabel: string;
    color: string;
    activeBorder: string;
    activeBg: string;
    activeText: string;
}

const FACILITY_SUB_FILTERS: FacilitySubFilter[] = [
    {
        id: 'fasilitasRph',
        label: 'RPH (Rumah Potong Hewan)',
        shortLabel: 'RPH',
        color: '#EF4444',
        activeBorder: 'border-red-500/40',
        activeBg: 'bg-red-500/10 dark:bg-red-950/30',
        activeText: 'text-red-500 dark:text-red-400',
    },
    {
        id: 'fasilitasPuskeswan',
        label: 'UPT Puskeswan',
        shortLabel: 'Puskeswan',
        color: '#00D084',
        activeBorder: 'border-emerald-500/40',
        activeBg: 'bg-emerald-500/10 dark:bg-emerald-950/30',
        activeText: 'text-emerald-600 dark:text-[#00D084]',
    },
    {
        id: 'fasilitasPasarHewan',
        label: 'Pasar Hewan',
        shortLabel: 'Pasar Hewan',
        color: '#F59E0B',
        activeBorder: 'border-amber-500/40',
        activeBg: 'bg-amber-500/10 dark:bg-amber-950/30',
        activeText: 'text-amber-600 dark:text-amber-400',
    },
];

const defaultLayers: Record<string, boolean> = {
    batasKabupaten: true,
    batasKecamatan: true,
    batasDesa: false,
    heatmapPopulasi: false,
    fasilitasPeternakan: false,
    fasilitasRph: true,
    fasilitasPuskeswan: true,
    fasilitasPasarHewan: true,
    jalurTransportasi: false,
};

const internalLayers = ref<Record<string, boolean>>({
    ...defaultLayers,
    ...(props.layerStates || {}),
});

watch(
    () => props.layerStates,
    (newVal) => {
        if (newVal) {
            internalLayers.value = { ...defaultLayers, ...newVal };
        }
    },
    { deep: true }
);

const LAYER_LOCKED_TOOLTIP = 'Terkunci oleh hak akses Layer Geospasial';

function isLayerLockedByPermission(): boolean {
    return props.canManageLayers === false;
}

function isHeatmapUnavailable(layerId: string): boolean {
    return layerId === 'heatmapPopulasi' && props.activeKategori !== 'Populasi';
}

function isLayerDisabled(layerId: string): boolean {
    return isLayerLockedByPermission() || isHeatmapUnavailable(layerId);
}

function toggleLayer(key: string) {
    if (isLayerDisabled(key)) return;
    const nextVal = !internalLayers.value[key];
    const updated: Record<string, boolean> = {
        ...internalLayers.value,
        [key]: nextVal,
    };

    if (key === 'fasilitasPeternakan' && nextVal) {
        if (updated.fasilitasRph === undefined) updated.fasilitasRph = true;
        if (updated.fasilitasPuskeswan === undefined) updated.fasilitasPuskeswan = true;
        if (updated.fasilitasPasarHewan === undefined) updated.fasilitasPasarHewan = true;
    }

    internalLayers.value = updated;
    emit('update:layerStates', { ...updated });
}

function toggleSubFacility(key: string) {
    if (isLayerLockedByPermission()) return;
    const current = internalLayers.value[key] !== false;
    const nextVal = !current;
    const updated: Record<string, boolean> = {
        ...internalLayers.value,
        [key]: nextVal,
    };

    if (nextVal && !updated.fasilitasPeternakan) {
        updated.fasilitasPeternakan = true;
    }

    internalLayers.value = updated;
    emit('update:layerStates', { ...updated });
}

// State Card C: Legenda Collapsible
const isLegendaCollapsed = ref(false);

const diseaseDataYear = computed(() => {
    return (
        props.kecamatanList.find((k) => k.kasus_tahun)?.kasus_tahun ??
        props.kecamatanList.find((k) => k.tahun)?.tahun ??
        new Date().getFullYear()
    );
});

const activeEwsThresholds = computed(() => resolveEwsThresholds(props.ewsThresholds));

const usesPopulationClasses = computed(() => props.selectedMetric.kategori === 'Populasi' &&
    props.kecamatanList.some(k => k.population_classes != null || k.population_pending != null || k.population_values != null));
const hasCustomIntervals = computed(
    () => usesPopulationClasses.value || (Array.isArray(props.thematicIntervals) && props.thematicIntervals.length > 0)
);

const isQualitativeMode = computed(
    () => props.currentRole === 'publik' || props.kecamatanList.some((k) => k.is_qualitative_only)
);

function isKecamatanPending(kec: KecamatanData, metricId = props.selectedMetric.id): boolean {
    if (props.selectedMetric.kategori !== 'Populasi') return false;
    if (kec.population_pending?.[metricId]) return true;
    const tierKey = metricId === 'populasi_total' ? 'populasi' : metricId;
    return (
        kec.category_tiers?.[tierKey] === 'Menunggu verifikasi' ||
        kec.category_tiers?.[metricId] === 'Menunggu verifikasi'
    );
}

function getKecamatanPopulationValue(kec: KecamatanData): number | null {
    const key = props.selectedMetric.id;
    if (props.selectedMetric.kategori === 'Populasi' && kec.population_values != null) {
        const val = kec.population_values[key];
        return typeof val === 'number' ? val : null;
    }
    const raw = kec[key as keyof KecamatanData];
    if (raw === null || raw === undefined) return null;
    const num = Number(raw);
    return Number.isNaN(num) ? null : num;
}

const activeCategoryIntervals = computed<ThematicIntervalItem[]>(() => {
    if (usesPopulationClasses.value) {
        const classes = new Map<number, ThematicIntervalItem>();
        for (const district of props.kecamatanList) {
            const item = district.population_classes?.[props.selectedMetric.id];
            if (item) classes.set(item.tier, item);
        }
        return [...classes.values()].sort((a, b) => a.tier - b.tier);
    }
    const kat = props.selectedMetric.kategori.toLowerCase();
    const source = hasCustomIntervals.value ? props.thematicIntervals! : DEFAULT_5TIER_INTERVALS;
    return [...getIntervalsByCategory(source, kat)].sort((a, b) => a.tier - b.tier);
});

const isAllSameLegend = computed(() => {
    if (props.selectedMetric.kategori !== 'Populasi') return false;
    if (activeCategoryIntervals.value.length !== 1) return false;
    const only = activeCategoryIntervals.value[0];
    return (
        only.label === 'Semua nilai sama' ||
        (typeof only.min_value === 'number' && typeof only.max_value === 'number' && only.min_value === only.max_value)
    );
});

const hasPendingPopulationDistricts = computed(
    () => usesPopulationClasses.value && props.kecamatanList.some((k) => isKecamatanPending(k))
);

const hasNoDataPopulationDistricts = computed(
    () =>
        usesPopulationClasses.value &&
        props.kecamatanList.some((k) => !k.population_classes?.[props.selectedMetric.id] && !isKecamatanPending(k))
);

const legendBadgeLabel = computed(() => {
    if (props.selectedMetric.kategori === 'Penyakit') {
        return 'Kasus & Zona';
    }
    if (hasCustomIntervals.value) {
        return `${activeCategoryIntervals.value.length} Kelas Interval`;
    }
    return '5 Kelas Kuantil';
});

const legendQuantileRanges = computed(() => {
    const s = props.selectedMetric.satuan;

    if (hasCustomIntervals.value || !props.quantiles || props.quantiles.length < 4) {
        return [...activeCategoryIntervals.value]
            .sort((a, b) => b.tier - a.tier)
            .map((item) => ({
                tier: item.tier,
                color: item.color_hex || CHOROPLETH_DARK_CLASSES[item.tier] || CHOROPLETH_DARK_CLASSES[3],
                label: item.label,
                range: formatThematicRange({ ...item, satuan: s || item.satuan }, true),
            }));
    }

    const [q0, q1, q2, q3] = props.quantiles;

    return [
        {
            tier: 5,
            color: CHOROPLETH_DARK_CLASSES[5],
            label: 'Sangat Tinggi',
            range: `> ${formatAngka(q3)} ${s}`,
        },
        {
            tier: 4,
            color: CHOROPLETH_DARK_CLASSES[4],
            label: 'Tinggi',
            range: `${formatAngka(q2 + 1)} - ${formatAngka(q3)} ${s}`,
        },
        {
            tier: 3,
            color: CHOROPLETH_DARK_CLASSES[3],
            label: 'Sedang',
            range: `${formatAngka(q1 + 1)} - ${formatAngka(q2)} ${s}`,
        },
        {
            tier: 2,
            color: CHOROPLETH_DARK_CLASSES[2],
            label: 'Rendah',
            range: `${formatAngka(q0 + 1)} - ${formatAngka(q1)} ${s}`,
        },
        {
            tier: 1,
            color: CHOROPLETH_DARK_CLASSES[1],
            label: 'Sangat Rendah',
            range: `1 - ${formatAngka(q0)} ${s}`,
        },
    ];
});

const selectedKecamatan = computed(() => {
    if (!props.selectedKecamatanId) return null;
    return props.kecamatanList.find((k) => k.id === props.selectedKecamatanId) || null;
});

const selectedKecamatanDesaStatus = computed(() => {
    if (!props.selectedKecamatanId) return null;
    const desaList = props.desaList;
    if (!desaList || desaList.length === 0) return null;
    const counts = getDesaStatusCounts(desaList, props.ewsThresholds);
    return {
        total: desaList.length,
        ...counts,
    };
});

// State Card D: Ranking & Relative Progress Bars
const isAllRankingsOpen = ref(false);

function getMetricAliasKeys(metricId: string): string[] {
    if (metricId === 'ayam_petelur') return ['ayam_petelur', 'ayam_telur'];
    if (metricId === 'ayam_telur') return ['ayam_telur', 'ayam_petelur'];
    return [metricId];
}

function getQualitativeTierFromMap(
    tiers: Record<string, number> | undefined,
    metricId: string,
    fallbackKey?: string
): number | undefined {
    if (!tiers) return undefined;
    for (const key of getMetricAliasKeys(metricId)) {
        if (typeof tiers[key] === 'number') return tiers[key];
    }
    if (fallbackKey && typeof tiers[fallbackKey] === 'number') {
        return tiers[fallbackKey];
    }
    return undefined;
}

function getKecamatanTierValue(kec: KecamatanData): number {
    if (props.selectedMetric.kategori === 'Penyakit') {
        const tierFromMap = getQualitativeTierFromMap(kec.qualitative_tiers, props.selectedMetric.id, 'penyakit');
        if (typeof tierFromMap === 'number' && tierFromMap >= 1) {
            return tierFromMap;
        }
        if (kec.zona === 'bahaya') return 5;
        if (kec.zona === 'waspada') return 3;
        return 1;
    }

    if (props.selectedMetric.kategori === 'Populasi') {
        const popClass = kec.population_classes?.[props.selectedMetric.id];
        if (typeof popClass?.tier === 'number' && popClass.tier >= 1) {
            return popClass.tier;
        }
        if (usesPopulationClasses.value) {
            return 0;
        }
    }

    const tierFromMap = getQualitativeTierFromMap(
        kec.qualitative_tiers,
        props.selectedMetric.id,
        props.selectedMetric.kategori.toLowerCase()
    );
    if (typeof tierFromMap === 'number' && tierFromMap >= 1) {
        return tierFromMap;
    }
    return 0;
}

function getKecamatanRankValue(kec: KecamatanData): number {
    if (
        kec.is_qualitative_only ||
        (props.currentRole === 'publik' && (usesPopulationClasses.value || kec.qualitative_tiers))
    ) {
        return getKecamatanTierValue(kec);
    }
    return getKecamatanPopulationValue(kec) ?? 0;
}

const sortedKecamatanList = computed(() => {
    return props.kecamatanList
        .filter((k) => {
            if (!usesPopulationClasses.value) return true;
            return Boolean(k.population_classes?.[props.selectedMetric.id]) && !isKecamatanPending(k);
        })
        .sort((a, b) => getKecamatanRankValue(b) - getKecamatanRankValue(a));
});

const displayedRankings = computed(() => {
    return isAllRankingsOpen.value ? sortedKecamatanList.value : sortedKecamatanList.value.slice(0, 5);
});

const maxVal = computed(() => {
    const vals = sortedKecamatanList.value
        .filter((k) => !isKecamatanPending(k))
        .map((k) => getKecamatanRankValue(k))
        .filter((v) => v > 0);
    return vals.length > 0 ? Math.max(...vals, 1) : 1;
});

function getProgressPercent(kec: KecamatanData): number {
    if (
        kec.is_qualitative_only ||
        (props.currentRole === 'publik' && (usesPopulationClasses.value || kec.qualitative_tiers))
    ) {
        const tier = getKecamatanTierValue(kec);
        if (tier <= 0) return 0;
        return Math.min(Math.max(Math.round((tier / 5) * 100), 10), 100);
    }
    const val = getKecamatanPopulationValue(kec);
    if (val === null || val <= 0 || isKecamatanPending(kec)) return 0;
    return Math.min(Math.max(Math.round((val / maxVal.value) * 100), 2), 100);
}

function getQualitativeTierLabel(kec: KecamatanData): string {
    if (props.selectedMetric.kategori === 'Penyakit') {
        if (kec.zona === 'bahaya') return 'Zona Merah';
        if (kec.zona === 'waspada') return 'Zona Kuning';
        return 'Zona Hijau';
    }

    if (props.selectedMetric.kategori === 'Populasi' && (usesPopulationClasses.value || kec.population_classes)) {
        const popClass = kec.population_classes?.[props.selectedMetric.id];
        if (popClass?.label) return popClass.label;
        if (isKecamatanPending(kec)) return 'Menunggu verifikasi';
        return 'Belum ada data';
    }

    if (kec.is_qualitative_only || kec.qualitative_tiers) {
        const tierNum = getKecamatanTierValue(kec);
        if (tierNum >= 1) {
            const matched = activeCategoryIntervals.value.find((i) => i.tier === tierNum);
            if (matched) return matched.label;
            const fallbackLabels = ['Sangat Rendah', 'Rendah', 'Sedang', 'Tinggi', 'Sangat Tinggi'];
            return fallbackLabels[tierNum - 1] || 'Sedang';
        }
    }

    const key = props.selectedMetric.id as keyof KecamatanData;
    const val = Number(kec[key]) || 0;
    if (hasCustomIntervals.value) {
        const resolved = resolveThematicTier(val, activeCategoryIntervals.value);
        if (resolved) return resolved.label;
    }

    const lvl = getClassLevel(val, props.quantiles);
    const matched = activeCategoryIntervals.value.find((i) => i.tier === lvl);
    if (matched) return matched.label;
    const labels = ['Sangat Rendah', 'Rendah', 'Sedang', 'Tinggi', 'Sangat Tinggi'];
    return labels[lvl - 1] || 'Sedang';
}

function getDesaCountForKecamatan(kecId: string): number {
    if (Array.isArray(props.desaList) && props.desaList.length > 0) {
        const count = props.desaList.filter((d) => String(d.kecamatan_id) === String(kecId)).length;
        if (count > 0) return count;
    }
    return getDesaByKecamatan(kecId).length;
}

// Ringkasan Naratif
const summaryText = computed(() => {
    const key = props.selectedMetric.id as keyof KecamatanData;
    const sorted = sortedKecamatanList.value;
    const top = sorted[0];

    if (!top) return usesPopulationClasses.value ? 'Belum ada kecamatan yang dapat diberi peringkat.' : '';

    if (props.selectedMetric.kategori === 'Penyakit') {
        if (isQualitativeMode.value) {
            return `Pemantauan kualitatif status zona ${props.selectedMetric.label} di Kabupaten Banyumas. Wilayah prioritas kewaspadaan saat ini meliputi ${top.nama}.`;
        }
        const totalBahaya = props.kecamatanList.filter(k => k.zona === 'bahaya').length;
        return `${totalBahaya} kecamatan masuk zona merah ${props.selectedMetric.label}. Paling tinggi di ${top.nama} (${top[key]} ${props.selectedMetric.satuan}).`;
    }

    if (isQualitativeMode.value) {
        return `Sebaran kualitatif ${props.selectedMetric.label.toLowerCase()} di ${sorted.length} kecamatan Kabupaten Banyumas. Sentra utama berada di ${top.nama}.`;
    } else {
        const hasPending = props.kecamatanList.some((k) => isKecamatanPending(k));
        const total = props.kecamatanList.reduce((acc, curr) => acc + (getKecamatanPopulationValue(curr) ?? 0), 0);
        const topVal = getKecamatanPopulationValue(top);
        const topValText = topVal === null ? '—' : `${formatAngka(topVal)} ${props.selectedMetric.satuan}`;
        return `Total ${hasPending ? 'sementara ' : ''}${formatAngka(total)} ${props.selectedMetric.satuan} ${props.selectedMetric.label}. Terpusat di ${top.nama} sejumlah ${topValText}.`;
    }
});

function changeCategory(kat: 'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas') {
    emit('update:activeKategori', kat);
    isComboboxOpen.value = false;
    commoditySearch.value = '';
    const firstMetric = METRIC_LIST.find(m => m.kategori === kat);
    if (firstMetric) {
        emit('update:selectedMetric', firstMetric);
    }
}

function selectMetric(metric: MetricDefinition) {
    emit('update:selectedMetric', metric);
    isComboboxOpen.value = false;
    commoditySearch.value = '';
}
</script>

<template>
    <aside class="w-full max-w-full shrink-0 flex flex-col gap-3 overflow-x-hidden select-none box-border">
        <!-- KARTU A: DATA PETA -->
        <section class="w-full max-w-full box-border dark:bg-[#111111] bg-[#FFFFFF] rounded-xl p-4 border dark:border-[#1E1E1E] border-[#E0E4DD] shadow-tv-sm flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-semibold text-sm dark:text-[#F5F5F5] text-[#171B17] flex items-center gap-2">
                    Data Peta
                </h3>
            </div>
            <p class="text-xs dark:text-[#B8C0BC] text-[#5F675D] -mt-1">
                Pilih komoditas dan atur tampilan data peta.
            </p>

            <!-- 4 Kategori Chips (Populasi, Penyakit, Produksi, Fasilitas) -->
            <div class="grid grid-cols-4 gap-1.5 p-1 dark:bg-[#0C0C0C] bg-[#F4F5F2] rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD]">
                <button
                    v-for="cat in CATEGORIES"
                    :key="cat.id"
                    type="button"
                    @click="changeCategory(cat.id)"
                    class="h-12 px-1 rounded-lg text-center flex flex-col items-center justify-center gap-1 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="activeKategori === cat.id
                        ? 'bg-[#171B17] text-white font-semibold shadow-sm border border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]/40'
                        : 'bg-white text-[#444C43] border border-[#E0E4DD] hover:bg-[#EDEFEB] hover:text-[#171B17] dark:bg-transparent dark:border-transparent dark:text-[#B8C0BC] dark:hover:text-[#F5F5F5] dark:hover:bg-[#181818]'"
                >
                    <component :is="cat.icon" class="w-4 h-4 shrink-0" />
                    <span class="text-xs leading-none truncate">{{ cat.label }}</span>
                </button>
            </div>

            <!-- Dropdown Selector Komoditas & Search Popover -->
            <div class="relative">
                <button
                    type="button"
                    @click="isComboboxOpen = !isComboboxOpen"
                    class="w-full h-11 px-3.5 dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:hover:border-[#00D084] hover:border-[#171B17] dark:focus:border-[#00D084] focus:border-[#171B17] rounded-xl flex items-center justify-between dark:text-[#F5F5F5] text-[#171B17] font-semibold text-xs transition-colors shadow-sm focus:outline-none cursor-pointer"
                    aria-haspopup="listbox"
                    :aria-expanded="isComboboxOpen"
                >
                    <div class="flex items-center gap-2 truncate">
                        <span class="font-bold dark:text-[#F5F5F5] text-[#171B17] truncate">{{ selectedMetric.label }}</span>
                        <span class="text-xs dark:text-[#B3B3B3] text-[#6E776D] font-normal">({{ selectedMetric.satuan }})</span>
                    </div>
                    <ChevronDown class="w-4 h-4 dark:text-[#B3B3B3] text-[#6E776D] transition-transform shrink-0" :class="{ 'rotate-180': isComboboxOpen }" />
                </button>

                <!-- Search input + Filter button row -->
                <div class="flex items-center gap-2 mt-2">
                    <div class="relative flex-1">
                        <Search class="w-3.5 h-3.5 absolute left-3 top-2.5 dark:text-[#B3B3B3] text-[#6E776D]" />
                        <input
                            v-model="commoditySearch"
                            type="text"
                            placeholder="Cari komoditas"
                            @focus="isComboboxOpen = true"
                            class="w-full h-8 pl-8 pr-3 dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-lg text-xs dark:text-[#F5F5F5] text-[#171B17] placeholder:text-[#858585] focus:outline-none focus:border-[#171B17] dark:focus:border-[#00D084]"
                        />
                    </div>
                    <button
                        type="button"
                        @click="isComboboxOpen = !isComboboxOpen"
                        class="h-8 px-2.5 rounded-lg border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#181818] bg-[#F4F5F2] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] text-xs font-medium dark:text-[#B3B3B3] text-[#444C43] dark:hover:text-[#F5F5F5] hover:text-[#171B17] flex items-center gap-1.5 transition-colors cursor-pointer shrink-0"
                        title="Filter Komoditas"
                    >
                        <SlidersHorizontal class="w-3.5 h-3.5 dark:text-[#00D084] text-[#171B17]" />
                        <span>Filter</span>
                    </button>
                </div>

                <!-- Popover Menu Dropdown Tier 2 -->
                <div
                    v-if="isComboboxOpen"
                    class="absolute top-full left-0 right-0 mt-1.5 z-50 dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2 shadow-2xl backdrop-blur-xl animate-in fade-in zoom-in-95 duration-150"
                >
                    <ul class="max-h-48 overflow-y-auto space-y-1 pr-1">
                        <li
                            v-for="item in filteredCommodities"
                            :key="item.id"
                            @click="selectMetric(item)"
                            class="min-h-[36px] px-3 py-2 rounded-lg text-xs font-medium flex items-center justify-between cursor-pointer transition-colors"
                            :class="selectedMetric.id === item.id 
                                ? 'bg-[#171B17] text-white font-bold border border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]/40' 
                                : 'text-[#444C43] hover:text-[#171B17] hover:bg-[#EDEFEB] dark:text-[#B3B3B3] dark:hover:bg-[#181818] dark:hover:text-[#F5F5F5]'"
                        >
                            <span>{{ item.label }}</span>
                            <span class="text-[11px] font-mono tabular-nums" :class="selectedMetric.id === item.id ? 'text-white/80 dark:text-[#00D084]/80' : 'text-[#6E776D] dark:text-[#858585]'">{{ item.satuan }}</span>
                        </li>
                        <li v-if="filteredCommodities.length === 0" class="px-3 py-3 text-center text-xs dark:text-[#B3B3B3] text-[#6E776D]">
                            Tidak ada komoditas di kategori ini.
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <!-- KARTU B: LAYER PETA -->
        <section class="w-full max-w-full box-border dark:bg-[#111111] bg-[#FFFFFF] rounded-xl p-4 border dark:border-[#1E1E1E] border-[#E0E4DD] shadow-tv-sm flex flex-col gap-2.5">
            <div class="flex items-center justify-between">
                <h3 class="font-display font-semibold text-sm dark:text-[#F5F5F5] text-[#171B17] flex items-center gap-2">
                    <Layers class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                    Layer Peta
                </h3>
            </div>
            <p class="text-xs dark:text-[#B8C0BC] text-[#5F675D] -mt-1">
                {{ isLayerLockedByPermission() ? LAYER_LOCKED_TOOLTIP : 'Aktifkan layer sesuai kebutuhan.' }}
            </p>

            <div class="space-y-1 mt-1">
                <template v-for="layer in LAYER_DEFINITIONS" :key="layer.id">
                    <div
                        @click="!isLayerDisabled(layer.id) && toggleLayer(layer.id)"
                        :title="isLayerLockedByPermission() ? LAYER_LOCKED_TOOLTIP : undefined"
                        class="flex items-center justify-between p-2 rounded-lg transition-colors select-none border border-transparent"
                        :class="isLayerDisabled(layer.id)
                            ? 'opacity-50 cursor-not-allowed'
                            : 'dark:hover:bg-[#181818] hover:bg-[#F4F5F2] cursor-pointer dark:hover:border-[#1E1E1E] hover:border-[#E0E4DD]'"
                    >
                        <div class="flex flex-col text-left">
                            <span class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17]">{{ layer.label }}</span>
                            <span class="text-xs dark:text-[#8A948E] text-[#5F675D]">
                                {{ isHeatmapUnavailable(layer.id) ? 'Khusus kategori Populasi' : layer.sublabel }}
                            </span>
                        </div>
                        <!-- Accessible Switch Button -->
                        <button
                            type="button"
                            role="switch"
                            :disabled="isLayerDisabled(layer.id)"
                            :aria-disabled="isLayerDisabled(layer.id) ? 'true' : 'false'"
                            :aria-checked="!isHeatmapUnavailable(layer.id) && !!internalLayers[layer.id]"
                            :title="isLayerLockedByPermission() ? LAYER_LOCKED_TOOLTIP : undefined"
                            @click.stop="toggleLayer(layer.id)"
                            class="w-9 h-5 rounded-full transition-colors relative focus:outline-none dark:focus:ring-2 dark:focus:ring-[#00D084]/50 focus:ring-2 focus:ring-[#171B17]/30 shrink-0"
                            :class="[
                                !isHeatmapUnavailable(layer.id) && internalLayers[layer.id] ? 'dark:bg-[#00D084] bg-[#171B17]' : 'dark:bg-[#1E1E1E] bg-[#CCD2C8]',
                                isLayerDisabled(layer.id) ? 'cursor-not-allowed' : 'cursor-pointer',
                            ]"
                        >
                            <span
                                class="w-4 h-4 rounded-full bg-white shadow-sm transform transition-transform absolute top-0.5"
                                :class="!isHeatmapUnavailable(layer.id) && internalLayers[layer.id] ? 'translate-x-4 left-0.5' : 'translate-x-0.5 left-0'"
                            />
                        </button>
                    </div>

                    <!-- Sub-Filter Fasilitas Peternakan: RPH, UPT Puskeswan, Pasar Hewan -->
                    <div
                        v-if="layer.id === 'fasilitasPeternakan'"
                        v-show="internalLayers.fasilitasPeternakan"
                        class="ml-3 pl-3 pr-2 py-2 mb-1 border-l-2 border-emerald-500/40 dark:border-[#00D084]/40 flex flex-col gap-1.5 bg-[#F9FAF8] dark:bg-[#141414] rounded-r-xl transition-colors"
                    >
                        <span class="text-xs font-semibold tracking-wider uppercase text-[#5F675D] dark:text-[#8A948E]">
                            Sub-Kategori Fasilitas:
                        </span>
                        <div class="flex flex-col gap-1">
                            <label
                                v-for="sub in FACILITY_SUB_FILTERS"
                                :key="sub.id"
                                :title="isLayerLockedByPermission() ? LAYER_LOCKED_TOOLTIP : undefined"
                                class="flex items-center justify-between p-1.5 rounded-lg text-xs select-none transition-colors border"
                                :class="[
                                    isLayerLockedByPermission() ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                                    internalLayers[sub.id] !== false
                                        ? `${sub.activeBg} ${sub.activeBorder} ${sub.activeText} font-semibold`
                                        : 'border-transparent text-[#6E776D] dark:text-[#858585] hover:bg-black/5 dark:hover:bg-white/5',
                                ]"
                            >
                                <div class="flex items-center gap-2 truncate">
                                    <input
                                        type="checkbox"
                                        :disabled="isLayerLockedByPermission()"
                                        :checked="internalLayers[sub.id] !== false"
                                        @change="toggleSubFacility(sub.id)"
                                        class="w-3.5 h-3.5 rounded border-[#CCD2C8] dark:border-[#333333] text-emerald-600 focus:ring-[#00D084]/50 dark:bg-[#181818]"
                                        :class="isLayerLockedByPermission() ? 'cursor-not-allowed' : 'cursor-pointer'"
                                    />
                                    <span class="truncate">{{ sub.label }}</span>
                                </div>
                                <span
                                    class="w-2 h-2 rounded-full shrink-0"
                                    :style="{ backgroundColor: sub.color }"
                                />
                            </label>
                        </div>
                    </div>
                </template>
            </div>
        </section>

        <!-- KARTU C: LEGENDA -->
        <section class="w-full max-w-full box-border dark:bg-[#111111] bg-[#FFFFFF] rounded-xl p-4 border dark:border-[#1E1E1E] border-[#E0E4DD] shadow-tv-sm flex flex-col gap-2.5">
            <div
                class="flex items-center justify-between cursor-pointer select-none"
                @click="isLegendaCollapsed = !isLegendaCollapsed"
            >
                <div class="flex flex-col text-left">
                    <div class="flex items-center gap-2">
                        <h3 class="font-display font-semibold text-sm dark:text-[#F5F5F5] text-[#171B17]">Legenda</h3>
                        <span class="text-xs font-semibold dark:text-[#00D084] text-[#171B17] px-2 py-0.5 rounded-md dark:bg-[#00D084]/15 dark:border-[#00D084]/30 bg-[#F4F5F2] border border-[#E0E4DD]">
                            {{ legendBadgeLabel }}
                        </span>
                    </div>
                    <p class="text-xs dark:text-[#B8C0BC] text-[#5F675D] mt-0.5">
                        {{
                            selectedMetric.kategori === 'Penyakit'
                                ? 'Status risiko wilayah & sebaran zona kewaspadaan.'
                                : isQualitativeMode
                                    ? `Klasifikasi kualitatif ${selectedMetric.label.toLowerCase()} (${activeCategoryIntervals.length} tingkat).`
                                    : `Klasifikasi kuantitatif ${selectedMetric.label.toLowerCase()} (${selectedMetric.satuan}).`
                        }}
                    </p>
                </div>
                <button
                    type="button"
                    class="w-7 h-7 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] flex items-center justify-center dark:text-[#B3B3B3] text-[#6E776D] dark:hover:text-[#F5F5F5] hover:text-[#171B17] transition-colors shrink-0"
                    :aria-expanded="!isLegendaCollapsed"
                    aria-label="Toggle Legenda"
                >
                    <ChevronUp v-if="!isLegendaCollapsed" class="w-4 h-4" />
                    <ChevronDown v-else class="w-4 h-4" />
                </button>
            </div>

            <!-- Konten Legenda (Collapsible) -->
            <div v-show="!isLegendaCollapsed" class="pt-1">
                <!-- Legenda Populasi / Kuantitatif (5 Kelas Diskrit) -->
                <div v-if="selectedMetric.kategori !== 'Penyakit'" class="space-y-2">
                    <div
                        v-for="(item, idx) in legendQuantileRanges"
                        :key="idx"
                        class="flex items-center justify-between text-xs"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="w-4 h-4 rounded border dark:border-white/20 border-black/10 shrink-0"
                                :style="{ backgroundColor: item.color }"
                            />
                            <span class="dark:text-[#F5F5F5] text-[#171B17] font-semibold">{{ item.label }}</span>
                        </div>
                        <span
                            v-if="!isQualitativeMode"
                            class="dark:text-[#B3B3B3] text-[#6E776D] font-mono text-xs tabular-nums text-right"
                        >
                            {{ item.range }}
                        </span>
                        <span
                            v-else
                            class="dark:text-[#8A948E] text-[#6E776D] text-[11px] font-medium text-right"
                        >
                            Kelas {{ item.tier ?? (5 - idx) }}
                        </span>
                    </div>

                    <p
                        v-if="isAllSameLegend"
                        class="text-[11px] dark:text-[#B8C0BC] text-[#5F675D] bg-[#F4F5F2] dark:bg-[#181818] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-md px-2 py-1"
                    >
                        Semua nilai sama pada kecamatan yang sudah terverifikasi.
                    </p>

                    <div
                        v-if="hasNoDataPopulationDistricts || (usesPopulationClasses && activeCategoryIntervals.length === 0)"
                        class="flex items-center justify-between text-xs pt-1 border-t dark:border-[#1E1E1E] border-[#E0E4DD]"
                    >
                        <div class="flex items-center gap-2.5">
                            <span
                                class="w-4 h-4 rounded border dark:border-white/20 border-black/10 shrink-0"
                                style="background-color: #777777"
                            />
                            <span class="dark:text-[#B8C0BC] text-[#5F675D] font-medium">Belum ada data</span>
                        </div>
                        <span class="dark:text-[#8A948E] text-[#6E776D] text-[11px]">Tidak terperingkat</span>
                    </div>

                    <div
                        v-if="hasPendingPopulationDistricts"
                        class="flex items-center justify-between text-xs"
                        :class="{ 'pt-1 border-t dark:border-[#1E1E1E] border-[#E0E4DD]': !hasNoDataPopulationDistricts && activeCategoryIntervals.length > 0 }"
                    >
                        <div class="flex items-center gap-2.5">
                            <span class="w-4 h-4 rounded border border-dashed border-[#E8B84C] bg-[#777777]/40 shrink-0" />
                            <span class="text-amber-600 dark:text-[#E8B84C] font-medium">Menunggu verifikasi</span>
                        </div>
                        <span class="dark:text-[#8A948E] text-[#6E776D] text-[11px]">Belum final</span>
                    </div>
                </div>

                <!-- Legenda Kasus Penyakit (Simbol Proporsional & Pola Zona) -->
                <div v-else class="space-y-2">
                    <div class="text-[11px] font-semibold dark:text-[#B3B3B3] text-[#6E776D] mb-1">Status Zona Wilayah (Tahun {{ diseaseDataYear }}):</div>
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="w-4 h-4 rounded border border-[#DC625F] bg-[#DC625F]/20 pattern-bahaya shrink-0"></span>
                            <span class="text-[#DC625F] font-semibold">Zona Merah (Bahaya)</span>
                        </div>
                        <span v-if="!isQualitativeMode" class="font-mono text-[11px] tabular-nums dark:text-[#B3B3B3] text-[#6E776D]">
                            ≥ {{ activeEwsThresholds.ambang_merah_min }} kasus aktif
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="w-4 h-4 rounded border border-[#E8B84C] bg-[#E8B84C]/20 pattern-waspada shrink-0"></span>
                            <span class="text-[#E8B84C] font-semibold">Zona Kuning (Waspada)</span>
                        </div>
                        <span v-if="!isQualitativeMode" class="font-mono text-[11px] tabular-nums dark:text-[#B3B3B3] text-[#6E776D]">
                            {{ activeEwsThresholds.ambang_kuning_min }}-{{ activeEwsThresholds.ambang_kuning_maks }} kasus aktif
                        </span>
                    </div>
                    <div class="flex items-center justify-between gap-2 text-xs">
                        <div class="flex items-center gap-2">
                            <span class="w-4 h-4 rounded border border-[#20B88A] bg-[#20B88A]/20 shrink-0"></span>
                            <span class="text-[#20B88A] font-semibold">Zona Hijau (Aman)</span>
                        </div>
                        <span v-if="!isQualitativeMode" class="font-mono text-[11px] tabular-nums dark:text-[#B3B3B3] text-[#6E776D]">
                            &lt; {{ activeEwsThresholds.ambang_kuning_min }} kasus
                        </span>
                    </div>

                    <div v-if="!isQualitativeMode" class="pt-2 border-t dark:border-[#1E1E1E] border-[#E0E4DD] mt-2">
                        <div class="text-[11px] font-semibold dark:text-[#B3B3B3] text-[#6E776D] mb-1">
                            Ambang Simbol Kasus ({{ activeEwsThresholds.penyakit_kode }} · {{ activeEwsThresholds.jendela_hari_aktif }} hari):
                        </div>
                        <div class="flex flex-wrap items-center gap-3 text-xs dark:text-[#F5F5F5] text-[#171B17] tabular-nums">
                            <div class="flex items-center gap-1.5">
                                <span class="w-3 h-3 rounded-full bg-[#20B88A]/60 border border-[#20B88A]"></span>
                                <span>&lt; {{ activeEwsThresholds.ambang_kuning_min }} kasus</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="w-4 h-4 rounded-full bg-[#E8B84C]/60 border border-[#E8B84C]"></span>
                                <span>{{ activeEwsThresholds.ambang_kuning_min }}-{{ activeEwsThresholds.ambang_kuning_maks }} kasus</span>
                            </div>
                            <div class="flex items-center gap-1.5">
                                <span class="w-5 h-5 rounded-full bg-[#DC625F]/60 border border-[#DC625F]"></span>
                                <span class="font-bold">≥ {{ activeEwsThresholds.ambang_merah_min }} kasus</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Status Kasus per Desa (EWS Tingkat Desa) -->
                <div class="pt-3 border-t dark:border-[#1E1E1E] border-[#E0E4DD] mt-3 space-y-2">
                    <div class="text-[11px] font-semibold dark:text-[#F5F5F5] text-[#171B17] flex items-center justify-between">
                        <span>Status Kasus per Desa (EWS Tingkat Desa)</span>
                    </div>

                    <div class="space-y-1.5">
                        <div class="flex items-center gap-2 text-xs">
                            <span class="w-3.5 h-3.5 rounded border border-[#DC625F] bg-[#DC625F]/25 shrink-0"></span>
                            <span class="text-[#DC625F] font-semibold text-[11px]">Zona Merah Desa (Bahaya: Kasus Aktif Tinggi)</span>
                        </div>
                        <div class="flex items-center gap-2 text-xs">
                            <span class="w-3.5 h-3.5 rounded border border-[#E8B84C] bg-[#E8B84C]/25 shrink-0"></span>
                            <span class="text-[#E8B84C] font-semibold text-[11px]">Zona Kuning Desa (Waspada: Terdeteksi Kasus)</span>
                        </div>
                        <div class="flex items-center gap-2 text-xs">
                            <span class="w-3.5 h-3.5 rounded border border-[#20B88A] bg-[#20B88A]/25 shrink-0"></span>
                            <span class="text-[#20B88A] font-semibold text-[11px]">Zona Hijau Desa (Di bawah ambang waspada)</span>
                        </div>
                    </div>

                    <!-- Contextual Kecamatan Desa Summary -->
                    <div
                        v-if="currentRole !== 'publik' && selectedKecamatanDesaStatus && selectedKecamatan"
                        class="mt-2.5 p-2.5 rounded-xl dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] flex flex-col gap-1 text-[11px]"
                    >
                        <div class="font-semibold dark:text-[#F5F5F5] text-[#171B17]">
                            Ringkasan Desa di Kec. {{ selectedKecamatan.nama }}:
                        </div>
                        <div class="text-xs dark:text-[#B3B3B3] text-[#6E776D] font-medium">
                            {{ selectedKecamatanDesaStatus.aman }} Desa Aman · {{ selectedKecamatanDesaStatus.waspada }} Waspada · {{ selectedKecamatanDesaStatus.bahaya }} Bahaya
                        </div>
                        <div class="flex items-center gap-1.5 font-mono text-[10px] tabular-nums mt-0.5">
                            <span class="px-1.5 py-0.5 rounded bg-[#20B88A]/15 border border-[#20B88A]/30 text-[#20B88A] font-medium">
                                {{ selectedKecamatanDesaStatus.aman }} Aman
                            </span>
                            <span class="px-1.5 py-0.5 rounded bg-[#E8B84C]/15 border border-[#E8B84C]/30 text-[#E8B84C] font-medium">
                                {{ selectedKecamatanDesaStatus.waspada }} Waspada
                            </span>
                            <span class="px-1.5 py-0.5 rounded bg-[#DC625F]/15 border border-[#DC625F]/30 text-[#DC625F] font-medium">
                                {{ selectedKecamatanDesaStatus.bahaya }} Bahaya
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- KARTU D: PERINGKAT KECAMATAN -->
        <section class="w-full max-w-full box-border dark:bg-[#111111] bg-[#FFFFFF] rounded-xl p-4 border dark:border-[#1E1E1E] border-[#E0E4DD] shadow-tv-sm flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <Trophy class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                    <h3 class="font-display font-semibold text-sm dark:text-[#F5F5F5] text-[#171B17]">Peringkat Kecamatan</h3>
                    <span class="text-xs font-semibold dark:text-[#00D084] text-[#171B17] dark:bg-[#00D084]/15 bg-[#F4F5F2] px-2 py-0.5 rounded-md border dark:border-[#00D084]/30 border-[#E0E4DD] font-mono tabular-nums">
                        {{ isAllRankingsOpen ? 'Semua' : 'Top 5' }}
                    </span>
                </div>
                <button
                    type="button"
                    @click="isAllRankingsOpen = !isAllRankingsOpen"
                    class="text-xs font-semibold dark:text-[#00D084] dark:hover:text-[#00F0A0] text-[#171B17] hover:text-black transition-colors cursor-pointer"
                >
                    {{ isAllRankingsOpen ? 'Tampilkan Top 5' : 'Lihat Semua' }}
                </button>
            </div>

            <!-- Kalimat Ringkasan Ramah -->
            <p class="text-xs dark:text-[#B8C0BC] text-[#444C43] leading-relaxed dark:bg-[#181818] bg-[#F4F5F2] p-3 rounded-lg border dark:border-[#1E1E1E] border-[#E0E4DD] tabular-nums">
                {{ summaryText }}
            </p>

            <!-- Daftar Peringkat & Relative Progress Bars -->
            <ul class="space-y-2">
                <li
                    v-for="(kec, idx) in displayedRankings"
                    :key="kec.id"
                    @click="emit('selectKecamatan', kec.id)"
                    class="p-2.5 rounded-lg border flex flex-col gap-1.5 cursor-pointer transition-colors"
                    :class="selectedKecamatanId === kec.id 
                        ? 'border-2 border-[#171B17] bg-white dark:bg-[#181818] dark:border-[#00D084] shadow-xs' 
                        : 'dark:bg-[#181818] bg-[#F4F5F2] dark:border-[#1E1E1E] border-[#E0E4DD] dark:hover:bg-[#1E1E1E] hover:bg-[#EFF2ED]'"
                >
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2.5 min-w-0">
                            <span
                                class="w-6 h-6 rounded-md text-xs font-bold font-mono tabular-nums flex items-center justify-center shrink-0"
                                :class="idx === 0
                                    ? 'dark:bg-[#00D084] dark:text-[#062117] bg-[#171B17] text-white shadow-sm font-bold tabular-nums'
                                    : 'dark:bg-[#1E1E1E] bg-[#E0E4DD] dark:text-[#B8C0BC] text-[#5F675D] border dark:border-[#282828] border-[#CCD2C8]'"
                            >
                                {{ idx + 1 }}
                            </span>
                            <div class="flex flex-col text-left min-w-0">
                                <span class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17] truncate leading-tight">{{ kec.nama }}</span>
                                <span class="text-xs dark:text-[#8A948E] text-[#5F675D] font-mono tabular-nums leading-tight">{{ getDesaCountForKecamatan(kec.id) }} Desa</span>
                            </div>
                        </div>

                        <div v-if="!isQualitativeMode && !kec.is_qualitative_only" class="text-right shrink-0">
                            <template v-if="getKecamatanPopulationValue(kec) !== null">
                                <span class="font-bold dark:text-[#00D084] text-[#171B17] font-mono text-xs tabular-nums">
                                    {{ formatAngka(getKecamatanPopulationValue(kec)!) }}
                                </span>
                                <span class="text-xs dark:text-[#8A948E] text-[#5F675D] font-normal ml-1">{{ selectedMetric.satuan }}</span>
                            </template>
                            <span v-else-if="isKecamatanPending(kec)" class="text-[11px] font-medium text-amber-600 dark:text-[#E8B84C]">
                                Menunggu verifikasi
                            </span>
                            <span v-else class="font-mono text-xs dark:text-[#8A948E] text-[#6E776D]">
                                —
                            </span>
                        </div>
                        <div v-else class="text-right shrink-0">
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold dark:bg-[#00D084]/15 dark:text-[#00D084] bg-[#E8EBE5] text-[#171B17]">
                                {{ getQualitativeTierLabel(kec) }}
                            </span>
                        </div>
                    </div>

                    <!-- Relative Progress Bar -->
                    <div class="w-full h-1.5 dark:bg-[#090909] bg-[#E0E4DD] rounded-full overflow-hidden">
                        <div
                            class="h-full rounded-full transition-[width] duration-300"
                            :class="idx === 0 ? 'dark:bg-[#00D084] bg-[#171B17]' : 'dark:bg-[#2E3833] bg-[#CBD2C8]'"
                            :style="{ width: `${getProgressPercent(kec)}%` }"
                        />
                    </div>
                </li>
            </ul>
        </section>
    </aside>
</template>
