<script setup lang="ts">
import { ref, computed } from 'vue';
import type {
    KecamatanData,
    MetricDefinition,
    ThematicIntervalItem,
    ConversionFactorsPolicy,
    EwsThresholdPolicy,
} from '../../data/banyumasData';
import {
    formatAngka,
    calculateFeedCapacity,
    calculateQuantiles,
    getClassLevel,
    DEFAULT_CONVERSION_FACTORS,
    resolveEwsThresholds,
    DEFAULT_5TIER_INTERVALS,
    getIntervalsByCategory,
    resolveThematicTier,
    formatThematicRange,
} from '../../data/banyumasData';
import { getDesaStatus, type DesaData } from '../../data/banyumasDesaData';
import {
    X,
    ExternalLink,
    Building2,
    Users,
    MapPin,
    ArrowRight,
    ShieldCheck,
    Info,
    AlertTriangle,
    CheckCircle2,
    Search,
    ChevronLeft,
    ChevronRight,
    Leaf
} from 'lucide-vue-next';

const props = withDefaults(defineProps<{
    kecamatan: KecamatanData;
    selectedMetric: MetricDefinition;
    currentRole?: 'publik' | 'dinas' | 'admin';
    selectedDesaId?: string | null;
    desaList?: DesaData[];
    thematicIntervals?: ThematicIntervalItem[];
    conversionFactors?: ConversionFactorsPolicy;
    ewsThresholds?: EwsThresholdPolicy;
    kecamatanList?: KecamatanData[];
}>(), {
    currentRole: 'publik',
    selectedDesaId: null
});

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'drillDown', kec: KecamatanData): void;
    (e: 'focusDesa', desa: DesaData): void;
    (e: 'openRules'): void;
}>();

// Tab kategori pada card Rule / Aturan
const activeRuleTab = ref<'Populasi' | 'Penyakit' | 'Fasilitas'>('Populasi');

// Tampilan list desa
const showDesaView = ref(false);
const searchDesaQuery = ref('');

// Data Desa & Kelurahan di Kecamatan ini
const desaList = computed(() => {
    return props.desaList ?? [];
});

function sourcePeriod(d: DesaData) {
    const metric = props.selectedMetric.id;
    const periods = metric === 'populasi_total' ? Object.values(d.population_sources ?? {}) :
        [d.population_sources?.[metric === 'ayam_petelur' ? 'ayam_telur' : metric]].filter(Boolean);
    return periods.length ? 'TW ' + [...new Set(periods)].sort().join(', ') : 'Belum ada laporan terverifikasi';
}
const filteredDesaList = computed(() => {
    if (!searchDesaQuery.value.trim()) return desaList.value;
    const q = searchDesaQuery.value.toLowerCase().trim();
    return desaList.value.filter(d =>
        d.nama.toLowerCase().includes(q) || d.kode_kd.includes(q)
    );
});

// Luas Wilayah lookup resmi (km²)
const KECAMATAN_LUAS: Record<string, string> = {
    wangon: '60,78 km²',
    lumbir: '102,66 km²',
    jatilawang: '48,16 km²',
    rawalo: '49,64 km²',
    kebasen: '53,64 km²',
    kemranjen: '60,71 km²',
    sumpiuh: '56,50 km²',
    tambak: '52,03 km²',
    somagede: '40,11 km²',
    kalibagor: '35,73 km²',
    banyumas: '38,09 km²',
    patikraja: '43,23 km²',
    purwojati: '37,86 km²',
    ajibarang: '66,50 km²',
    gumelar: '93,95 km²',
    pekuncen: '92,70 km²',
    cilongok: '105,34 km²',
    karanglewas: '32,50 km²',
    kedungbanteng: '60,22 km²',
    baturraden: '45,53 km²',
    sumbang: '53,42 km²',
    kembaran: '25,92 km²',
    sokaraja: '29,92 km²',
    purwokerto_selatan: '13,75 km²',
    purwokerto_barat: '7,40 km²',
    purwokerto_timur: '8,42 km²',
    purwokerto_utara: '9,01 km²',
};

const formattedArea = computed(() => {
    const dbArea = props.kecamatan.luas_wilayah_km2;
    if (typeof dbArea === 'number' && dbArea > 0) {
        return `${dbArea.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} km²`;
    }
    const kId = props.kecamatan.id.toLowerCase();
    if (KECAMATAN_LUAS[kId]) return KECAMATAN_LUAS[kId];
    return `${(desaList.value.length * 3.65).toFixed(2).replace('.', ',')} km²`;
});

// Jumlah peternak terdata (tanpa estimasi fiktif)
const peternakDisplay = computed(() => {
    const raw = (props.kecamatan as KecamatanData & { peternak?: number }).peternak;
    if (typeof raw === 'number' && raw >= 0) {
        return formatAngka(raw);
    }
    return 'Belum Terdata';
});

// Nilai metrik aktif
const activeValue = computed<number | null>(() => {
    const k = props.kecamatan;
    const mId = props.selectedMetric.id;
    if (props.selectedMetric.kategori === 'Populasi' && k.population_values != null) {
        const val = k.population_values[mId];
        return val != null ? Number(val) : null;
    }
    if (mId === 'populasi_total') {
        return (
            k.populasi_total ??
            ((k.sapi_potong || 0) +
                (k.sapi_perah || 0) +
                (k.kambing || 0) +
                (k.domba || 0) +
                (k.kambing_perah || 0) +
                (k.ayam_potong || 0) +
                (k.ayam_petelur || 0))
        );
    }
    if (mId === 'kasus_total') {
        return k.kasus_total ?? ((k.pmk || 0) + (k.lsd || 0));
    }
    if (mId === 'produksi_total') {
        return (
            k.produksi_total ??
            ((k.telur_ayam || 0) +
                (k.daging_ayam || 0) +
                (k.daging_sapi || 0) +
                (k.daging_kambing || 0) +
                (k.daging_domba || 0) +
                (k.susu_sapi || 0) +
                (k.susu_kambing || 0) +
                (k.susu_domba || 0))
        );
    }
    if (mId === 'fasilitas_total') {
        return k.fasilitas_total ?? ((k.poskeswan || 0) + (k.rph || 0) + (k.pasar_hewan || 0));
    }
    return Number(k[mId]) || 0;
});

function getDesaMetricValue(d: DesaData): number {
    const mId = props.selectedMetric.id;
    if (mId === 'populasi_total') {
        if (typeof d.populasi_total === 'number') {
            return d.populasi_total;
        }
        return (
            (d.sapi_potong || 0) +
            (d.sapi_perah || 0) +
            (d.kambing || 0) +
            (d.kambing_perah || 0) +
            (d.domba || 0) +
            (d.ayam_potong || 0) +
            (d.ayam_petelur || 0)
        );
    }
    if (mId === 'kasus_total') {
        return d.kasus_aktif ?? d.kasus_total ?? ((d.pmk || 0) + (d.lsd || 0));
    }
    if (mId === 'produksi_total') {
        if (typeof d.produksi_total === 'number') {
            return d.produksi_total;
        }
        return (
            (d.telur_ayam || 0) +
            (d.daging_ayam || 0) +
            (d.daging_sapi || 0) +
            (d.daging_kambing || 0) +
            (d.daging_domba || 0) +
            (d.susu_sapi || 0) +
            (d.susu_kambing || 0) +
            (d.susu_domba || 0)
        );
    }
    if (mId === 'fasilitas_total') {
        return (d.poskeswan || 0) + ((d as any).rph || 0);
    }
    return Number(d[mId as keyof DesaData] || 0);
}

// Status zona wilayah
const zonaConfig = computed(() => {
    switch (props.kecamatan.zona) {
        case 'bahaya':
            return {
                label: 'Bahaya',
                badgeClass: 'bg-[#DC625F]/15 border-[#DC625F]/40 text-[#DC625F]'
            };
        case 'waspada':
            return {
                label: 'Waspada',
                badgeClass: 'bg-[#E8B84C]/15 border-[#E8B84C]/40 text-[#E8B84C]'
            };
        default:
            return {
                label: 'Aman',
                badgeClass: 'bg-[#20B88A]/15 border-[#20B88A]/40 text-[#20B88A]'
            };
    }
});

const isQualitativeMode = computed(
    () => props.currentRole === 'publik' || Boolean(props.kecamatan.is_qualitative_only)
);

type KecamatanSnapshotExt = KecamatanData & {
    population_source_quarters?: Record<string, number[]>;
    population_sources?: Record<string, number[]>;
    population_multi_quarter?: Record<string, boolean>;
    multi_quarter?: boolean | Record<string, boolean>;
};

type DesaSnapshotExt = DesaData & {
    population_pending?: boolean | Record<string, boolean>;
    population_values?: Record<string, number | null>;
};

const kecamatanExt = computed<KecamatanSnapshotExt>(() => props.kecamatan as KecamatanSnapshotExt);

const isPopulationSnapshotActive = computed(
    () =>
        props.selectedMetric.kategori === 'Populasi' &&
        (props.kecamatan.population_classes != null ||
            props.kecamatan.population_values != null ||
            props.kecamatan.population_pending != null)
);

function isKecamatanMetricPending(metricId: string): boolean {
    if (props.kecamatan.population_pending?.[metricId]) return true;
    const tierKey = metricId === 'populasi_total' ? 'populasi' : metricId;
    return (
        props.kecamatan.category_tiers?.[tierKey] === 'Menunggu verifikasi' ||
        props.kecamatan.category_tiers?.[metricId] === 'Menunggu verifikasi'
    );
}

function getKecamatanSourceQuarters(metricId: string): number[] {
    const k = kecamatanExt.value;
    const direct = k.population_source_quarters?.[metricId] ?? k.population_sources?.[metricId];
    if (Array.isArray(direct) && direct.length > 0) {
        return [...new Set(direct.filter((q) => typeof q === 'number'))].sort((a, b) => a - b);
    }
    if (desaList.value.length > 0 && (k.population_classes != null || k.population_values != null || k.population_pending != null)) {
        const derived = new Set<number>();
        for (const d of desaList.value) {
            const srcs = d.population_sources;
            if (!srcs) continue;
            if (metricId === 'populasi_total') {
                Object.values(srcs).forEach((q) => {
                    if (typeof q === 'number') derived.add(q);
                });
            } else if (metricId === 'besar') {
                [srcs.sapi_potong, srcs.sapi_perah].forEach((q) => {
                    if (typeof q === 'number') derived.add(q);
                });
            } else if (metricId === 'kecil') {
                [srcs.kambing, srcs.domba, srcs.kambing_perah].forEach((q) => {
                    if (typeof q === 'number') derived.add(q);
                });
            } else if (metricId === 'unggas') {
                [srcs.ayam_potong, srcs.ayam_telur, srcs.ayam_petelur].forEach((q) => {
                    if (typeof q === 'number') derived.add(q);
                });
            } else {
                const key = metricId === 'ayam_petelur' ? 'ayam_telur' : metricId;
                const q = srcs[key] ?? srcs[metricId];
                if (typeof q === 'number') derived.add(q);
            }
        }
        return [...derived].sort((a, b) => a - b);
    }
    return [];
}

function isKecamatanMultiQuarter(metricId: string): boolean {
    const k = kecamatanExt.value;
    if (k.population_multi_quarter?.[metricId] === true) return true;
    if (typeof k.multi_quarter === 'boolean' && k.multi_quarter) return true;
    if (k.multi_quarter && typeof k.multi_quarter === 'object' && k.multi_quarter[metricId] === true) return true;
    return getKecamatanSourceQuarters(metricId).length > 1;
}

function formatQuarterSummary(metricId: string): string {
    const qs = getKecamatanSourceQuarters(metricId);
    return qs.length > 0 ? `TW ${qs.join(', ')}` : '';
}

const isSelectedMetricPending = computed(
    () => props.selectedMetric.kategori === 'Populasi' && isKecamatanMetricPending(props.selectedMetric.id)
);
const selectedMetricQuarterSummary = computed(() =>
    props.selectedMetric.kategori === 'Populasi' ? formatQuarterSummary(props.selectedMetric.id) : ''
);
const isSelectedMetricMultiQuarter = computed(
    () => props.selectedMetric.kategori === 'Populasi' && isKecamatanMultiQuarter(props.selectedMetric.id)
);

function isDesaMetricPending(d: DesaData): boolean {
    const p = (d as DesaSnapshotExt).population_pending;
    if (typeof p === 'boolean') return p;
    if (p && typeof p === 'object') {
        const mId = props.selectedMetric.id;
        return Boolean(p[mId] || (mId === 'populasi_total' && Object.values(p).some(Boolean)));
    }
    return false;
}

function getDesaMetricDisplayValue(d: DesaData): number | null {
    const mId = props.selectedMetric.id;
    const ext = d as DesaSnapshotExt;
    if (props.selectedMetric.kategori === 'Populasi' && ext.population_values != null) {
        const val = ext.population_values[mId];
        return typeof val === 'number' ? val : null;
    }
    if (mId === 'populasi_total' && (isDesaMetricPending(d) || (d.populasi_total as number | null | undefined) === null)) {
        return null;
    }
    if (isPopulationSnapshotActive.value && ext.population_sources != null) {
        const hasSource =
            mId === 'populasi_total'
                ? Object.keys(ext.population_sources).length > 0
                : Boolean(ext.population_sources[mId === 'ayam_petelur' ? 'ayam_telur' : mId] ?? ext.population_sources[mId]);
        if (!hasSource) return null;
    }
    return getDesaMetricValue(d);
}

const activeCategoryIntervals = computed<ThematicIntervalItem[]>(() => {
    if (props.selectedMetric.kategori === 'Populasi') {
        const list = props.kecamatanList && props.kecamatanList.length > 0 ? props.kecamatanList : [props.kecamatan];
        const classes = new Map<number, ThematicIntervalItem>();
        for (const k of list) {
            const item = k.population_classes?.[props.selectedMetric.id];
            if (item) classes.set(item.tier, item);
        }
        if (classes.size > 0) {
            return [...classes.values()].sort((a, b) => a.tier - b.tier);
        }
    }
    const kat = props.selectedMetric.kategori.toLowerCase();
    const source =
        Array.isArray(props.thematicIntervals) && props.thematicIntervals.length > 0
            ? props.thematicIntervals
            : DEFAULT_5TIER_INTERVALS;
    return [...getIntervalsByCategory(source, kat)].sort((a, b) => a.tier - b.tier);
});

const populasiRuleIntervals = computed<ThematicIntervalItem[]>(() => {
    if (props.kecamatan.population_classes) {
        const key = props.selectedMetric.kategori === 'Populasi' ? props.selectedMetric.id : 'populasi_total';
        const found = new Map<number, ThematicIntervalItem>();
        for (const k of props.kecamatanList ?? [props.kecamatan]) {
            const c = k.population_classes?.[key];
            if (c) found.set(c.tier, c);
        }
        return [...found.values()].sort((a,b) => b.tier - a.tier);
    }
    const source =
        Array.isArray(props.thematicIntervals) && props.thematicIntervals.length > 0
            ? props.thematicIntervals
            : DEFAULT_5TIER_INTERVALS;
    return [...getIntervalsByCategory(source, 'populasi')].sort((a, b) => b.tier - a.tier);
});

const activeConversionFactors = computed<ConversionFactorsPolicy>(() => ({
    sapi: props.conversionFactors?.sapi ?? DEFAULT_CONVERSION_FACTORS.sapi,
    kambing_domba: props.conversionFactors?.kambing_domba ?? DEFAULT_CONVERSION_FACTORS.kambing_domba,
    unggas: props.conversionFactors?.unggas ?? DEFAULT_CONVERSION_FACTORS.unggas,
    hmt_multiplier: props.conversionFactors?.hmt_multiplier ?? DEFAULT_CONVERSION_FACTORS.hmt_multiplier,
}));

const activeEwsThresholds = computed(() => resolveEwsThresholds(props.ewsThresholds));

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

function mapQualitativeTierToCategoryLabel(tier?: number): string | undefined {
    if (typeof tier !== 'number' || tier < 1) return undefined;
    if (tier >= 4) return 'Sentra Tinggi';
    if (tier >= 2) return 'Aktif Sedang';
    return 'Terdata';
}

// Kualitatif level & label untuk Publik
const qualitativeStatus = computed(() => {
    const district = props.kecamatan;
    if (
        props.selectedMetric.kategori === 'Populasi' &&
        (district?.population_classes != null ||
            district?.population_pending != null ||
            district?.population_values != null)
    ) {
        const key = props.selectedMetric.id;
        const item = district.population_classes?.[key];
        const pending = isKecamatanMetricPending(key);
        if (pending && !item) {
            const hasPartialValue = typeof district.population_values?.[key] === 'number';
            return {
                level: 0,
                label: hasPartialValue ? 'Total sementara · Menunggu verifikasi' : 'Menunggu verifikasi',
            };
        }
        if (pending && item) {
            return { level: item.tier, label: `${item.label} · Menunggu verifikasi` };
        }
        return { level: item?.tier ?? 0, label: item?.label ?? 'Belum ada data' };
    }
    if (isQualitativeMode.value) {
        const tier =
            getQualitativeTierFromMap(
                props.kecamatan.qualitative_tiers,
                props.selectedMetric.id,
                props.selectedMetric.kategori.toLowerCase()
            );
        if (!tier) return { level: 0, label: 'Belum tersedia' };
        const matched = activeCategoryIntervals.value.find((i) => i.tier === tier);
        const fallbackLabels = [
            'Kategori Sangat Rendah',
            'Kategori Rendah',
            'Kategori Sedang',
            'Kategori Tinggi',
            'Sentra Unggulan',
        ];
        return {
            level: tier,
            label: matched?.label ?? fallbackLabels[tier - 1] ?? 'Kategori Sedang',
        };
    }

    if (activeValue.value === null) {
        return { level: 0, label: 'Belum ada data' };
    }

    if (Array.isArray(props.thematicIntervals) && props.thematicIntervals.length > 0) {
        const resolved = resolveThematicTier(activeValue.value, activeCategoryIntervals.value);
        if (resolved) {
            return {
                level: resolved.tier,
                label: resolved.label,
            };
        }
    }

    const listForQuantiles = props.kecamatanList ?? [];
    const quantiles = calculateQuantiles(listForQuantiles, props.selectedMetric.id);
    const lvl = getClassLevel(activeValue.value, quantiles);
    const labels = [
        'Kategori Sangat Rendah',
        'Kategori Rendah',
        'Kategori Sedang',
        'Kategori Tinggi',
        'Sentra Unggulan'
    ];
    return {
        level: lvl,
        label: labels[lvl - 1] || 'Kategori Sedang'
    };
});

function getDesaPublicStatus(d: DesaData): { label: string; badgeClass: string } {
    const status = getDesaStatus(d, props.ewsThresholds);
    if (status === 'bahaya') {
        return { label: 'Bahaya', badgeClass: 'bg-[#DC625F]/15 text-[#DC625F] border-[#DC625F]/40' };
    }
    if (status === 'waspada') {
        return { label: 'Waspada', badgeClass: 'bg-[#E8B84C]/15 text-[#E8B84C] border-[#E8B84C]/40' };
    }
    return { label: 'Aman', badgeClass: 'bg-[#20B88A]/15 text-[#20B88A] border-[#20B88A]/40' };
}

// Ringkasan 3 Kategori Komoditas (Ternak Besar, Ternak Kecil, Unggas)
const categoryBreakdown = computed(() => {
    const k = props.kecamatan;
    const hasPopValues = k.population_values != null;
    const besar = hasPopValues
        ? (typeof k.population_values!.besar === 'number' ? k.population_values!.besar : null)
        : (k.sapi_potong || 0) + (k.sapi_perah || 0);
    const kecil = hasPopValues
        ? (typeof k.population_values!.kecil === 'number' ? k.population_values!.kecil : null)
        : (k.kambing || 0) + (k.domba || 0) + (k.kambing_perah || 0);
    const unggas = hasPopValues
        ? (typeof k.population_values!.unggas === 'number' ? k.population_values!.unggas : null)
        : (k.ayam_potong || 0) + (k.ayam_petelur || 0);
    const kambingPerah = hasPopValues
        ? (typeof k.population_values!.kambing_perah === 'number' ? k.population_values!.kambing_perah : 0)
        : (k.kambing_perah || 0);

    return {
        besar,
        kecil,
        unggas,
        kambingPerah,
        pendingBesar: isKecamatanMetricPending('besar'),
        pendingKecil: isKecamatanMetricPending('kecil'),
        pendingUnggas: isKecamatanMetricPending('unggas'),
        quartersBesar: formatQuarterSummary('besar'),
        quartersKecil: formatQuarterSummary('kecil'),
        quartersUnggas: formatQuarterSummary('unggas'),
        multiBesar: isKecamatanMultiQuarter('besar'),
        multiKecil: isKecamatanMultiQuarter('kecil'),
        multiUnggas: isKecamatanMultiQuarter('unggas'),
        tierBesar:
            k.population_classes?.besar?.label ??
            (isKecamatanMetricPending('besar') ? 'Menunggu verifikasi' : undefined) ??
            k.category_tiers?.besar ??
            k.category_tiers?.ruminansia_besar ??
            mapQualitativeTierToCategoryLabel(
                k.qualitative_tiers?.besar ?? k.qualitative_tiers?.ruminansia_besar
            ) ??
            'Belum tersedia',
        tierKecil:
            k.population_classes?.kecil?.label ??
            (isKecamatanMetricPending('kecil') ? 'Menunggu verifikasi' : undefined) ??
            k.category_tiers?.kecil ??
            k.category_tiers?.ruminansia_kecil ??
            mapQualitativeTierToCategoryLabel(
                k.qualitative_tiers?.kecil ?? k.qualitative_tiers?.ruminansia_kecil
            ) ??
            'Belum tersedia',
        tierUnggas:
            k.population_classes?.unggas?.label ??
            (isKecamatanMetricPending('unggas') ? 'Menunggu verifikasi' : undefined) ??
            k.category_tiers?.unggas ??
            mapQualitativeTierToCategoryLabel(k.qualitative_tiers?.unggas) ??
            'Belum tersedia',
    };
});

// Analisis Daya Dukung Pakan (Carrying Capacity)
const carryingCapacity = computed(() => {
    const k = props.kecamatan;
    const metrics = isQualitativeMode.value ? null : calculateFeedCapacity(k, activeConversionFactors.value);
    const status = isQualitativeMode.value ? k.carrying_capacity_status : metrics?.status;
    if (!status) return null;
    const lower = status.toLowerCase();
    const deficit = lower === 'defisit';
    const warning = lower === 'waspada' || lower === 'seimbang';
    if (!deficit && !warning && lower !== 'surplus') return null;
    return {
        metrics,
        status: metrics ? status + ' Pakan' : status,
        statusClass: deficit ? 'text-rose-500 bg-rose-500/10 border-rose-500/30'
            : warning ? 'text-amber-500 bg-amber-500/10 border-amber-500/30'
            : 'text-emerald-500 bg-emerald-500/10 border-emerald-500/30',
        dotClass: deficit ? 'bg-rose-500' : warning ? 'bg-amber-500' : 'bg-emerald-500',
    };
});
</script>

<template>
    <div
        class="absolute top-[104px] left-3 right-[64px] sm:top-[64px] sm:left-auto sm:right-[68px] z-30 w-auto sm:w-72 lg:w-[320px] xl:w-[360px] max-h-[calc(100%-296px)] sm:max-h-[calc(100%-252px)] flex flex-col min-h-0 pointer-events-auto select-none animate-in fade-in slide-in-from-top-2 duration-200"
    >
        <div class="flex-1 min-h-0 overflow-y-auto overflow-x-hidden pr-1 custom-scroll flex flex-col gap-2.5 sm:gap-3">
            <!-- CARD 1: DETAIL WILAYAH -->
            <div
                class="dark:bg-[#111413] bg-white border dark:border-[#242B28] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] rounded-xl p-3 sm:p-4 shadow-tv-floating flex flex-col gap-2.5 sm:gap-3 shrink-0"
            >
            <!-- View Mode Normal -->
            <template v-if="!showDesaView">
                <!-- Header Card -->
                <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="w-2 h-2 rounded-full dark:bg-[#00D084] bg-[#171B17] inline-block shrink-0"></span>
                        <span class="text-xs font-semibold tracking-normal dark:text-[#B8C0BC] text-[#5F675D] truncate">
                            Detail Wilayah
                        </span>
                    </div>
                    <div class="flex items-center gap-1 shrink-0">
                        <button
                            type="button"
                            @click="$emit('drillDown', kecamatan)"
                            class="w-11 h-11 sm:w-8 sm:h-8 rounded-lg dark:bg-[#181C1A] bg-[#F4F5F2] border dark:border-[#242B28] border-[#E0E4DD] dark:text-[#B8C0BC] text-[#5F675D] dark:hover:text-[#00D084] hover:text-[#171B17] dark:hover:border-[#00D084]/40 hover:border-[#171B17] flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            title="Buka Rincian Lengkap"
                            aria-label="Buka Rincian Lengkap"
                        >
                            <ExternalLink class="w-4 h-4" />
                        </button>
                        <button
                            type="button"
                            @click="$emit('close')"
                            class="w-11 h-11 sm:w-8 sm:h-8 rounded-lg dark:bg-[#181C1A] bg-[#F4F5F2] border dark:border-[#242B28] border-[#E0E4DD] dark:text-[#B8C0BC] text-[#5F675D] hover:text-[#DC625F] dark:hover:border-[#DC625F]/40 flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            title="Tutup Panel (Esc)"
                            aria-label="Tutup Panel"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <!-- Region Title & Status Badge -->
                <div class="flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                        <h2 class="text-lg sm:text-xl font-display font-bold dark:text-[#F5F5F5] text-[#171B17] tracking-tight leading-tight truncate">
                            {{ kecamatan.nama }}
                        </h2>
                        <span class="text-xs font-mono dark:text-[#8A948E] text-[#5F675D] tabular-nums">
                            Kode: {{ kecamatan.kode_kec }}
                        </span>
                    </div>
                    <div
                        class="px-2.5 py-1 rounded-md border text-xs font-semibold flex items-center gap-1.5 shrink-0"
                        :class="zonaConfig.badgeClass"
                        :title="`Status Zona Penyakit (Tahun ${kecamatan.kasus_tahun || kecamatan.tahun || '—'})`"
                    >
                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                        <span>{{ zonaConfig.label }} · {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }}</span>
                    </div>
                </div>

                <!-- Main Metric Display -->
                <div class="dark:bg-[#181C1A] bg-[#F4F5F2] border dark:border-[#242B28] border-[#E0E4DD] rounded-lg p-3 flex flex-col gap-1">
                    <div class="flex items-center justify-between text-xs">
                        <span class="dark:text-[#B8C0BC] text-[#5F675D] font-medium">
                            {{ selectedMetric.kategori === 'Populasi' ? 'Populasi Ternak' : selectedMetric.kategori === 'Penyakit' ? `${selectedMetric.label} (Tahun ${kecamatan.kasus_tahun || kecamatan.tahun || '—'})` : selectedMetric.label }}
                        </span>
                        <span class="dark:text-[#00D084] text-[#171B17] font-semibold">
                            {{ selectedMetric.label }}
                        </span>
                    </div>

                    <div class="flex items-baseline justify-between mt-0.5">
                        <div
                            v-if="!isQualitativeMode"
                            class="text-lg font-bold font-mono dark:text-[#00D084] text-[#171B17] tabular-nums"
                        >
                            <template v-if="activeValue == null">
                                —
                            </template>
                            <template v-else>
                                {{ formatAngka(activeValue) }}
                                <span class="text-xs font-normal dark:text-[#B8C0BC] text-[#5F675D]">{{ selectedMetric.satuan }}</span>
                            </template>
                        </div>
                        <div
                            v-else
                            class="text-base font-bold dark:text-[#00D084] text-[#171B17]"
                        >
                            {{ selectedMetric.kategori === 'Penyakit' ? `Zona ${zonaConfig.label}` : qualitativeStatus.label }}
                        </div>
                        <span v-if="isQualitativeMode" class="text-xs px-1.5 py-0.5 rounded dark:bg-[#00D084]/10 bg-[#171B17]/10 dark:text-[#00D084] text-[#171B17] font-medium">
                            Publik
                        </span>
                    </div>

                    <div
                        v-if="(isSelectedMetricPending && !isQualitativeMode) || selectedMetricQuarterSummary"
                        class="flex flex-wrap items-center gap-1.5 mt-0.5"
                    >
                        <span
                            v-if="isSelectedMetricPending && !isQualitativeMode"
                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                        >
                            Total sementara
                        </span>
                        <span
                            v-if="selectedMetricQuarterSummary"
                            class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold border"
                            :class="isSelectedMetricMultiQuarter
                                ? 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                : 'dark:border-[#242B28] border-[#E0E4DD] dark:bg-[#121614] bg-white dark:text-[#B8C0BC] text-[#5F675D]'"
                        >
                            {{ selectedMetricQuarterSummary }}<template v-if="isSelectedMetricMultiQuarter"> · Multi-TW</template>
                        </span>
                    </div>

                    <div v-if="!isQualitativeMode" class="text-xs dark:text-[#39D6C0] text-[#171B17] font-medium flex items-center gap-1.5 mt-0.5">
                        <span class="w-1.5 h-1.5 rounded-full dark:bg-[#39D6C0] bg-[#171B17]"></span>
                        <span>{{ qualitativeStatus.label }}</span>
                    </div>
                    <div v-else class="text-[11px] dark:text-[#8A948E] text-[#5F675D] mt-0.5">
                        Ringkasan kualitatif wilayah untuk keterbukaan informasi publik.
                    </div>
                </div>

                <!-- Ringkasan 3 Kategori Komoditas (Tanpa Dominasi Skala Unggas) -->
                <div class="dark:bg-[#181C1A] bg-[#F4F5F2] border dark:border-[#242B28] border-[#E0E4DD] rounded-lg p-2.5 flex flex-col gap-2">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17] flex items-center gap-1.5">
                            <span class="w-1.5 h-1.5 rounded-full dark:bg-[#00D084] bg-[#171B17]"></span>
                            Struktur Populasi Ternak
                        </span>
                        <span class="text-xs dark:text-[#8A948E] text-[#5F675D]">3 Kategori</span>
                    </div>

                    <div class="grid grid-cols-3 gap-1.5 text-center">
                        <!-- Ternak Besar -->
                        <div class="p-2 rounded-lg dark:bg-[#121614] bg-white border dark:border-[#242B28] border-[#E5E7EB] flex flex-col items-center">
                            <span class="text-xs font-medium text-emerald-600 dark:text-[#00D084] truncate w-full">Ruminansia Besar</span>
                            <template v-if="!isQualitativeMode">
                                <span class="text-xs font-bold font-mono dark:text-[#F5F5F5] text-[#171B17] tabular-nums mt-0.5">
                                    {{ categoryBreakdown.besar === null ? '—' : formatAngka(categoryBreakdown.besar) }}
                                </span>
                                <span class="text-xs dark:text-[#8A948E] text-[#5F675D]">Sapi (ekor)</span>
                                <span
                                    v-if="categoryBreakdown.pendingBesar"
                                    class="text-[9px] font-semibold px-1 py-0.5 rounded bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C] mt-0.5"
                                >
                                    Total sementara
                                </span>
                            </template>
                            <template v-else>
                                <span class="text-[11px] font-semibold dark:text-[#F5F5F5] text-[#171B17] mt-1">
                                    {{ categoryBreakdown.tierBesar }}
                                </span>
                                <span class="text-[10px] dark:text-[#8A948E] text-[#5F675D]">Sapi</span>
                            </template>
                            <span
                                v-if="categoryBreakdown.quartersBesar"
                                class="text-[9px] font-mono mt-0.5 px-1 rounded"
                                :class="categoryBreakdown.multiBesar ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'dark:text-[#8A948E] text-[#5F675D]'"
                            >
                                {{ categoryBreakdown.quartersBesar }}
                            </span>
                        </div>

                        <!-- Ternak Kecil -->
                        <div class="p-2 rounded-lg dark:bg-[#121614] bg-white border dark:border-[#242B28] border-[#E5E7EB] flex flex-col items-center">
                            <span class="text-xs font-medium text-cyan-600 dark:text-cyan-400 truncate w-full">Ruminansia Kecil</span>
                            <template v-if="!isQualitativeMode">
                                <span class="text-xs font-bold font-mono dark:text-[#F5F5F5] text-[#171B17] tabular-nums mt-0.5">
                                    {{ categoryBreakdown.kecil === null ? '—' : formatAngka(categoryBreakdown.kecil) }}
                                </span>
                                <span class="text-xs dark:text-[#8A948E] text-[#5F675D]">Kamb/Dmb</span>
                                <span v-if="categoryBreakdown.kambingPerah > 0" class="text-xs text-amber-500 font-mono mt-0.5 truncate w-full">
                                    Perah: {{ formatAngka(categoryBreakdown.kambingPerah) }}
                                </span>
                                <span
                                    v-if="categoryBreakdown.pendingKecil"
                                    class="text-[9px] font-semibold px-1 py-0.5 rounded bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C] mt-0.5"
                                >
                                    Total sementara
                                </span>
                            </template>
                            <template v-else>
                                <span class="text-[11px] font-semibold dark:text-[#F5F5F5] text-[#171B17] mt-1">
                                    {{ categoryBreakdown.tierKecil }}
                                </span>
                                <span class="text-[10px] dark:text-[#8A948E] text-[#5F675D]">Kamb/Dmb</span>
                            </template>
                            <span
                                v-if="categoryBreakdown.quartersKecil"
                                class="text-[9px] font-mono mt-0.5 px-1 rounded"
                                :class="categoryBreakdown.multiKecil ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'dark:text-[#8A948E] text-[#5F675D]'"
                            >
                                {{ categoryBreakdown.quartersKecil }}
                            </span>
                        </div>

                        <!-- Unggas -->
                        <div class="p-2 rounded-lg dark:bg-[#121614] bg-white border dark:border-[#242B28] border-[#E5E7EB] flex flex-col items-center">
                            <span class="text-xs font-medium text-amber-600 dark:text-amber-400 truncate w-full">Unggas</span>
                            <template v-if="!isQualitativeMode">
                                <span class="text-xs font-bold font-mono dark:text-[#F5F5F5] text-[#171B17] tabular-nums mt-0.5">
                                    {{ categoryBreakdown.unggas === null ? '—' : formatAngka(categoryBreakdown.unggas) }}
                                </span>
                                <span class="text-xs dark:text-[#8A948E] text-[#5F675D]">Ayam (ekor)</span>
                                <span
                                    v-if="categoryBreakdown.pendingUnggas"
                                    class="text-[9px] font-semibold px-1 py-0.5 rounded bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C] mt-0.5"
                                >
                                    Total sementara
                                </span>
                            </template>
                            <template v-else>
                                <span class="text-[11px] font-semibold dark:text-[#F5F5F5] text-[#171B17] mt-1">
                                    {{ categoryBreakdown.tierUnggas }}
                                </span>
                                <span class="text-[10px] dark:text-[#8A948E] text-[#5F675D]">Ayam</span>
                            </template>
                            <span
                                v-if="categoryBreakdown.quartersUnggas"
                                class="text-[9px] font-mono mt-0.5 px-1 rounded"
                                :class="categoryBreakdown.multiUnggas ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'dark:text-[#8A948E] text-[#5F675D]'"
                            >
                                {{ categoryBreakdown.quartersUnggas }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Status Daya Dukung Pakan Hijauan (Carrying Capacity) -->
                <div v-if="carryingCapacity" class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex flex-col gap-1.5">
                    <div class="flex items-center justify-between text-[11px]">
                        <div class="flex items-center gap-1.5">
                            <Leaf class="w-3.5 h-3.5 text-emerald-500" />
                            <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17]">Daya Dukung Pakan</span>
                        </div>
                        <div
                            class="px-2 py-0.5 rounded-full border text-[10px] font-semibold flex items-center gap-1"
                            :class="carryingCapacity.statusClass"
                        >
                            <span class="w-1.5 h-1.5 rounded-full" :class="carryingCapacity.dotClass"></span>
                            <span>{{ carryingCapacity.status }}</span>
                        </div>
                    </div>

                    <template v-if="carryingCapacity.metrics">
                        <div class="grid grid-cols-2 gap-1.5 mt-0.5">
                            <div class="p-1.5 rounded-lg dark:bg-[#121212] bg-white border dark:border-[#222222] border-[#E5E7EB]">
                                <div class="text-[10px] dark:text-[#888888] text-[#6E776D]">Kebun HMT</div>
                                <div class="text-xs font-bold font-mono dark:text-[#F5F5F5] text-[#171B17] tabular-nums">
                                    {{ carryingCapacity.metrics.luasHmt.toLocaleString('id-ID') }} <span class="text-[10px] font-normal font-sans">Ha</span>
                                </div>
                            </div>
                            <div class="p-1.5 rounded-lg dark:bg-[#121212] bg-white border dark:border-[#222222] border-[#E5E7EB]">
                                <div class="text-[10px] dark:text-[#888888] text-[#6E776D]">Beban Ternak</div>
                                <div class="text-xs font-bold font-mono dark:text-[#F5F5F5] text-[#171B17] tabular-nums">
                                    {{ formatAngka(carryingCapacity.metrics.totalST) }} <span class="text-[10px] font-normal font-sans">ST</span>
                                </div>
                            </div>
                        </div>

                        <div class="text-[10px] dark:text-[#B3B3B3] text-[#6E776D] flex items-center justify-between pt-1 border-t dark:border-[#222222] border-[#E5E7EB]">
                            <span>Kapasitas Lahan ({{ activeConversionFactors.hmt_multiplier }} ST/Ha):</span>
                            <span class="font-mono font-semibold dark:text-[#F5F5F5] text-[#171B17]">{{ formatAngka(carryingCapacity.metrics.kapasitasTampungST) }} ST</span>
                        </div>
                    </template>
                    <p v-else class="text-[11px] dark:text-[#8A948E] text-[#5F675D] leading-snug">
                        Status ketersediaan hijauan pakan ternak wilayah dinilai secara kualitatif berdasarkan pemantauan Dinas Pertanian.
                    </p>
                </div>

                <p v-else class="text-xs dark:text-[#B3B3B3] text-[#6E776D]">Daya dukung pakan belum tersedia.</p>

                <!-- Stat Grid: Desa button + 2-col metrics (Peternak / Kategori, Luas Wilayah) -->
                <div class="flex flex-col gap-2">
                    <!-- Desa -->
                    <button
                        type="button"
                        @click="showDesaView = true"
                        class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:border-[#171B17] dark:hover:border-[#00D084]/50 rounded-xl px-3 py-2 flex items-center justify-between transition-colors cursor-pointer group"
                        title="Klik untuk melihat daftar desa"
                    >
                        <div class="flex items-center gap-2">
                            <Building2 class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                            <span class="text-xs font-medium dark:text-[#B3B3B3] text-[#6E776D]">Daftar Desa / Kelurahan</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums">
                                {{ desaList.length }} Desa
                            </span>
                            <ChevronRight class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                        </div>
                    </button>

                    <div class="grid grid-cols-2 gap-2">
                        <!-- Peternak (Internal) / Status Kluster (Publik) -->
                        <div v-if="!isQualitativeMode" class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex flex-col items-center text-center">
                            <Users class="w-4 h-4 dark:text-[#39D6C0] text-[#171B17] mb-1" />
                            <span class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums leading-tight">
                                {{ peternakDisplay }}
                            </span>
                            <span class="text-[10px] dark:text-[#B3B3B3] text-[#6E776D] mt-0.5">Peternak</span>
                        </div>
                        <div v-else class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex flex-col items-center text-center">
                            <ShieldCheck class="w-4 h-4 dark:text-[#39D6C0] text-[#171B17] mb-1" />
                            <span class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] leading-tight">
                                {{ zonaConfig.label }}
                            </span>
                            <span class="text-[10px] dark:text-[#B3B3B3] text-[#6E776D] mt-0.5">Status EWS</span>
                        </div>

                        <!-- Luas Wilayah -->
                        <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex flex-col items-center text-center">
                            <MapPin class="w-4 h-4 dark:text-[#39D6C0] text-[#171B17] mb-1" />
                            <span class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] font-mono tabular-nums leading-tight">
                                {{ formattedArea }}
                            </span>
                            <span class="text-[10px] dark:text-[#B3B3B3] text-[#6E776D] mt-0.5">Luas Wilayah</span>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    @click="$emit('drillDown', kecamatan)"
                    class="w-full py-2.5 px-3 rounded-xl dark:bg-[#00D084] dark:text-[#062117] dark:hover:bg-[#00F0A0] dark:active:bg-[#00D084] bg-[#171B17] text-white hover:bg-[#282828] active:opacity-90 text-xs font-bold flex items-center justify-center gap-1.5 shadow-md cursor-pointer transition-colors"
                >
                    <span>Lihat Detail Lengkap</span>
                    <ArrowRight class="w-4 h-4" />
                </button>
            </template>

            <!-- View Mode: Daftar Desa (Bila diklik dari box Desa) -->
            <template v-else>
                <div class="flex items-center justify-between pb-2 border-b dark:border-[#1E1E1E] border-[#E0E4DD]">
                    <button
                        type="button"
                        @click="showDesaView = false"
                        class="text-xs dark:text-[#B3B3B3] text-[#6E776D] dark:hover:text-[#00D084] hover:text-[#171B17] flex items-center gap-1 transition-colors cursor-pointer"
                    >
                        <ChevronLeft class="w-4 h-4" />
                        <span>Kembali</span>
                    </button>
                    <span class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17]">
                        Desa di {{ kecamatan.nama }} ({{ desaList.length }})
                    </span>
                </div>

                <!-- Input Cari Desa -->
                <div class="relative">
                    <input
                        v-model="searchDesaQuery"
                        type="text"
                        :placeholder="`Cari desa...`"
                        class="w-full h-8 dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] focus:border-[#171B17] dark:focus:border-[#00D084] rounded-lg px-2.5 pr-7 text-xs dark:text-[#F5F5F5] text-[#171B17] outline-none placeholder:text-[#858585]"
                    />
                    <Search class="w-4 h-4 dark:text-[#B3B3B3] text-[#6E776D] absolute right-2.5 top-2 pointer-events-none" />
                </div>

                <!-- Scroll List Desa -->
                <div class="max-h-56 overflow-y-auto space-y-1.5 pr-1 custom-scroll">
                    <div
                        v-for="d in filteredDesaList"
                        :key="d.id"
                        @click="$emit('focusDesa', d)"
                        class="p-2 rounded-xl flex items-center justify-between transition-all cursor-pointer group"
                        :class="selectedDesaId === d.id
                            ? 'border-2 border-[#171B17] bg-white dark:bg-[#181818] dark:border-[#00D084] shadow-xs'
                            : 'border dark:bg-[#181818] bg-[#F4F5F2] dark:border-[#1E1E1E] border-[#E0E4DD] hover:border-[#171B17]/40 dark:hover:border-[#00D084]/40'"
                    >
                        <div class="min-w-0 pr-2">
                            <div class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17] dark:group-hover:text-[#00D084] group-hover:text-black truncate flex items-center gap-1.5">
                                <CheckCircle2 v-if="selectedDesaId === d.id" class="w-3.5 h-3.5 dark:text-[#00D084] text-[#171B17] shrink-0" />
                                <span class="truncate">{{ d.nama }}</span><small v-if="!isQualitativeMode && selectedMetric.kategori === 'Populasi' && d.population_sources">{{ sourcePeriod(d) }}</small>
                            </div>
                            <div class="text-[10px] dark:text-[#B3B3B3] text-[#6E776D] font-mono">
                                {{ d.jenis }}
                            </div>
                        </div>
                        <div class="text-right shrink-0">
                            <template v-if="currentRole !== 'publik'">
                                <span
                                    v-if="getDesaMetricDisplayValue(d) !== null"
                                    class="text-xs font-bold font-mono dark:text-[#00D084] text-[#171B17] tabular-nums"
                                >
                                    {{ formatAngka(getDesaMetricDisplayValue(d)!) }}
                                </span>
                                <div v-else class="flex flex-col items-end leading-tight">
                                    <span class="text-xs font-bold font-mono dark:text-[#8A948E] text-[#6E776D]">—</span>
                                    <span class="text-[10px] dark:text-[#8A948E] text-[#6E776D]">
                                        {{ isDesaMetricPending(d) ? 'Menunggu verifikasi' : 'Belum melapor' }}
                                    </span>
                                </div>
                            </template>
                            <span
                                v-else
                                class="px-2 py-0.5 rounded-full border text-[10px] font-semibold"
                                :class="getDesaPublicStatus(d).badgeClass"
                            >
                                {{ getDesaPublicStatus(d).label }}
                            </span>
                        </div>
                    </div>

                    <div v-if="filteredDesaList.length === 0" class="py-3 text-center text-xs dark:text-[#B3B3B3] text-[#6E776D]">
                        Tidak ada desa ditemukan
                    </div>
                </div>
            </template>
        </div>

        <!-- CARD 2: RULE / ATURAN -->
        <div
            class="dark:bg-[#111413] bg-white border dark:border-[#242B28] border-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17] rounded-xl p-3 sm:p-4 shadow-tv-floating flex flex-col gap-2.5 sm:gap-3 shrink-0"
        >
            <!-- Header Card -->
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <ShieldCheck class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                    <h3 class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17]">Rule / Aturan</h3>
                </div>
                <Info
                    class="w-3.5 h-3.5 dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#F5F5F5] hover:text-[#171B17] cursor-pointer transition-colors"
                    title="Klasifikasi EWS & ambang batas metrik geospasial peternakan Banyumas"
                />
            </div>

            <!-- Category Tab Chips -->
            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    @click="activeRuleTab = 'Populasi'"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer"
                    :class="activeRuleTab === 'Populasi'
                        ? 'bg-[#171B17] text-white font-bold shadow-sm border border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]/40'
                        : 'bg-white text-[#444C43] border border-[#E0E4DD] hover:bg-[#EDEFEB] hover:text-[#171B17] dark:bg-[#181818] dark:border-[#1E1E1E] dark:text-[#B3B3B3] dark:hover:text-[#F5F5F5] dark:hover:bg-[#1E1E1E]'"
                >
                    Populasi
                </button>
                <button
                    type="button"
                    @click="activeRuleTab = 'Penyakit'"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer"
                    :class="activeRuleTab === 'Penyakit'
                        ? 'bg-[#171B17] text-white font-bold shadow-sm border border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]/40'
                        : 'bg-white text-[#444C43] border border-[#E0E4DD] hover:bg-[#EDEFEB] hover:text-[#171B17] dark:bg-[#181818] dark:border-[#1E1E1E] dark:text-[#B3B3B3] dark:hover:text-[#F5F5F5] dark:hover:bg-[#1E1E1E]'"
                >
                    Penyakit
                </button>
                <button
                    type="button"
                    @click="activeRuleTab = 'Fasilitas'"
                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold transition-colors cursor-pointer"
                    :class="activeRuleTab === 'Fasilitas'
                        ? 'bg-[#171B17] text-white font-bold shadow-sm border border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]/40'
                        : 'bg-white text-[#444C43] border border-[#E0E4DD] hover:bg-[#EDEFEB] hover:text-[#171B17] dark:bg-[#181818] dark:border-[#1E1E1E] dark:text-[#B3B3B3] dark:hover:text-[#F5F5F5] dark:hover:bg-[#1E1E1E]'"
                >
                    Fasilitas
                </button>
            </div>

            <!-- Content Tab: Populasi -->
            <div v-if="activeRuleTab === 'Populasi'" class="space-y-2.5">
                <div>
                    <div class="text-xs font-semibold tracking-normal dark:text-[#B3B3B3] text-[#6E776D] mb-1.5">
                        Kondisi Populasi Ternak ({{ populasiRuleIntervals[0]?.satuan || 'ekor' }})
                    </div>
                    <div class="space-y-1 text-xs">
                        <div
                            v-for="rule in populasiRuleIntervals"
                            :key="rule.tier"
                            class="flex items-center justify-between py-0.5"
                        >
                            <span
                                v-if="!isQualitativeMode && typeof rule.min_value === 'number'"
                                class="dark:text-[#B3B3B3] text-[#6E776D] font-mono text-[11px]"
                            >
                                {{ formatThematicRange(rule) }}
                            </span>
                            <span
                                v-else
                                class="dark:text-[#B3B3B3] text-[#6E776D] font-mono text-[11px]"
                            >
                                Tier {{ rule.tier }}
                            </span>
                            <div class="flex items-center gap-1.5">
                                <span
                                    class="w-2 h-2 rounded-full"
                                    :style="{ backgroundColor: rule.color_hex }"
                                ></span>
                                <span
                                    class="font-medium text-[11px]"
                                    :style="{ color: rule.color_hex }"
                                >
                                    {{ rule.label }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Section Status Wilayah (Penyakit) -->
                <div class="pt-2 border-t dark:border-[#1E1E1E] border-[#E0E4DD]">
                    <div class="text-xs font-semibold tracking-normal dark:text-[#B3B3B3] text-[#6E776D] mb-1.5">
                        Status Wilayah Penyakit (Tahun {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }})
                    </div>
                    <div class="space-y-1">
                        <div class="flex items-center justify-between text-xs py-0.5">
                            <div class="flex items-center gap-1.5">
                                <AlertTriangle class="w-3.5 h-3.5 text-[#DC625F] fill-[#DC625F]/20" />
                                <span class="text-[#DC625F] font-medium text-[11px]">Zona Merah</span>
                            </div>
                            <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px]">Waspada tinggi</span>
                        </div>
                        <div class="flex items-center justify-between text-xs py-0.5">
                            <div class="flex items-center gap-1.5">
                                <AlertTriangle class="w-3.5 h-3.5 text-[#E8B84C] fill-[#E8B84C]/20" />
                                <span class="text-[#E8B84C] font-medium text-[11px]">Zona Kuning</span>
                            </div>
                            <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px]">Perlu perhatian</span>
                        </div>
                        <div class="flex items-center justify-between text-xs py-0.5">
                            <div class="flex items-center gap-1.5">
                                <CheckCircle2 class="w-3.5 h-3.5 dark:text-emerald-400 text-[#171B17]" />
                                <span class="dark:text-emerald-400 text-[#171B17] font-medium text-[11px]">Zona Hijau</span>
                            </div>
                            <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px]">Aman</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Content Tab: Penyakit -->
            <div v-else-if="activeRuleTab === 'Penyakit'" class="space-y-2 text-xs">
                <div class="text-xs font-semibold tracking-normal dark:text-[#B3B3B3] text-[#6E776D]">
                    Protokol EWS {{ activeEwsThresholds.penyakit_kode }} (Tahun {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }})
                </div>
                <div class="p-2.5 rounded-xl dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] space-y-1.5">
                    <div class="flex items-center gap-1.5 text-[#DC625F] font-semibold text-[11px]">
                        <AlertTriangle class="w-3.5 h-3.5" />
                        <span>Karantina &amp; Pengetatan Pasar</span>
                    </div>
                    <p v-if="!isQualitativeMode" class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                        Wilayah zona merah dengan kasus aktif {{ activeEwsThresholds.penyakit_kode }} &ge; {{ activeEwsThresholds.ambang_merah_min }} (jendela {{ activeEwsThresholds.jendela_hari_aktif }} hari, ambang waspada &le; {{ activeEwsThresholds.ambang_kuning_maks }}) diwajibkan desinfeksi berkala dan pembatasan lalu lintas ternak antar kecamatan.
                    </p>
                    <p v-else class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                        Wilayah berstatus zona merah {{ activeEwsThresholds.penyakit_kode }} diwajibkan desinfeksi berkala dan pembatasan lalu lintas ternak antar kecamatan.
                    </p>
                </div>
            </div>

            <!-- Content Tab: Fasilitas -->
            <div v-else class="space-y-2 text-xs">
                <div class="text-xs font-semibold tracking-normal dark:text-[#B3B3B3] text-[#6E776D]">
                    Standar Layanan Puskeswan / RPH
                </div>
                <div class="p-2.5 rounded-xl dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] space-y-1.5">
                    <div class="flex items-center gap-1.5 dark:text-[#00D084] text-[#171B17] font-semibold text-[11px]">
                        <Building2 class="w-3.5 h-3.5" />
                        <span>Cakupan Wilayah Satelit</span>
                    </div>
                    <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                        1 unit Puskeswan mengampu maksimal 3 kecamatan berdekatan dengan dokter hewan dinas siaga 24 jam.
                    </p>
                </div>
            </div>

            <!-- Footer link -->
            <button
                type="button"
                @click="$emit('openRules')"
                class="w-full pt-2 border-t dark:border-[#1E1E1E] border-[#E0E4DD] text-[11px] dark:text-[#00D084] dark:hover:text-[#00F0A0] text-[#171B17] hover:text-black font-semibold flex items-center justify-between cursor-pointer transition-colors"
            >
                <span>Lihat detail rule lainnya</span>
                <ArrowRight class="w-3.5 h-3.5" />
            </button>
        </div>
        </div>
    </div>
</template>

<style scoped>
.custom-scroll::-webkit-scrollbar {
    width: 4px;
}
.custom-scroll::-webkit-scrollbar-track {
    background: transparent;
    border-radius: 4px;
}
.custom-scroll::-webkit-scrollbar-thumb {
    background: #1E1E1E;
    border-radius: 4px;
}
.custom-scroll::-webkit-scrollbar-thumb:hover {
    background: #171B17;
}
:root.dark .custom-scroll::-webkit-scrollbar-thumb:hover,
.dark .custom-scroll::-webkit-scrollbar-thumb:hover {
    background: #00D084;
}
</style>
