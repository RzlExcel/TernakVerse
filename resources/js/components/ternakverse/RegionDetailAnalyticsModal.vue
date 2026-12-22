<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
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
    DEFAULT_5TIER_INTERVALS,
    getIntervalsByCategory,
    resolveThematicTier,
} from '../../data/banyumasData';
import { getDesaStatus, type DesaData } from '../../data/banyumasDesaData';
import { usePermissions } from '../../composables/ternakverse/usePermissions';
import {
    X,
    Building2,
    Users,
    MapPin,
    ShieldAlert,
    ShieldCheck,
    Download,
    Pencil,
    Search,
    Layers,
    Globe,
    Info,
    AlertTriangle,
    CheckCircle2,
    ArrowRight,
    Activity,
    FileSpreadsheet,
    Lock,
    ExternalLink,
    Leaf
} from 'lucide-vue-next';

const props = withDefaults(defineProps<{
    isOpen: boolean;
    kecamatan: KecamatanData | null;
    selectedMetric: MetricDefinition;
    currentRole?: 'publik' | 'dinas' | 'admin';
    desaList?: DesaData[];
    thematicIntervals?: ThematicIntervalItem[];
    conversionFactors?: ConversionFactorsPolicy;
    ewsThresholds?: EwsThresholdPolicy;
    kecamatanList?: KecamatanData[];
}>(), {
    currentRole: 'publik'
});

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'editRegion', kec: KecamatanData): void;
    (e: 'focusDesa', desa: DesaData): void;
}>();

const { canAny } = usePermissions();
const isQualitativeMode = computed<boolean>(
    () => props.currentRole === 'publik' || Boolean(props.kecamatan?.is_qualitative_only)
);
const canExportRegionCsv = computed<boolean>(
    () => !isQualitativeMode.value && canAny(['population.export', 'disease.export', 'reports.export_excel'])
);

// Luas Wilayah resmi (km²)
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

// State Tab Internal
const activeTab = ref<'ringkasan' | 'desa' | 'surveilans' | 'spasial'>('ringkasan');
const searchDesaQuery = ref('');
const filterDesaZona = ref<'all' | 'bahaya' | 'waspada' | 'aman'>('all');

// Daftar Desa di Kecamatan ini
const desaList = computed<DesaData[]>(() => {
    if (!props.kecamatan) return [];
    return props.desaList ?? [];
});

// Luas Wilayah numerik (prioritaskan DB luas_wilayah_km2)
const numericArea = computed<number>(() => {
    if (!props.kecamatan) return 50;
    const dbArea = props.kecamatan.luas_wilayah_km2;
    if (typeof dbArea === 'number' && dbArea > 0) {
        return dbArea;
    }
    const kId = props.kecamatan.id.toLowerCase();
    const str = KECAMATAN_LUAS[kId];
    if (str) {
        return parseFloat(str.replace(' km²', '').replace(',', '.'));
    }
    return Math.max(10, desaList.value.length * 3.65);
});

const formattedArea = computed<string>(() => {
    if (!props.kecamatan) return '0 km²';
    const dbArea = props.kecamatan.luas_wilayah_km2;
    if (typeof dbArea === 'number' && dbArea > 0) {
        return `${dbArea.toLocaleString('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} km²`;
    }
    const kId = props.kecamatan.id.toLowerCase();
    if (KECAMATAN_LUAS[kId]) return KECAMATAN_LUAS[kId];
    return `${numericArea.value.toFixed(2).replace('.', ',')} km²`;
});

// Peternak terdata resmi (tanpa estimasi fiktif)
const registeredFarmersDisplay = computed<string>(() => {
    if (!props.kecamatan) return 'Belum Terdata';
    const raw = (props.kecamatan as unknown as Record<string, unknown>).peternak
        ?? (props.kecamatan as unknown as Record<string, unknown>).jumlah_peternak;
    if (typeof raw === 'number' && raw > 0) {
        return `${formatAngka(raw)} Peternak`;
    }
    return 'Belum Terdata';
});

// Rasio Seks Ternak dari DB jantan/betina
const sexRatioDisplay = computed<string>(() => {
    if (!props.kecamatan) return 'Belum Terdata';
    const jantan = Number(props.kecamatan.jantan ?? 0);
    const betina = Number(props.kecamatan.betina ?? 0);
    if (jantan <= 0 && betina <= 0) {
        return 'Belum Terdata';
    }
    if (jantan > 0 && betina > 0) {
        const ratio = (betina / jantan).toFixed(1).replace('.', ',');
        return `1 : ${ratio}`;
    }
    return `${formatAngka(jantan)} : ${formatAngka(betina)}`;
});

type KecamatanSnapshotExt = KecamatanData & {
    population_multi_quarter?: Record<string, boolean>;
    multi_quarter?: boolean | Record<string, boolean>;
};

const kecamatanExt = computed<KecamatanSnapshotExt | null>(() => props.kecamatan as KecamatanSnapshotExt | null);

const isPopulationSnapshotActive = computed<boolean>(() => {
    const k = kecamatanExt.value;
    if (!k) return false;
    return (
        k.population_classes != null ||
        k.population_values != null ||
        k.population_pending != null ||
        k.population_source_quarters != null
    );
});

function lookupPopulationValue(metricId: string): number | null {
    const values = kecamatanExt.value?.population_values;
    if (!values) return null;
    for (const key of getMetricAliasKeys(metricId)) {
        const val = values[key];
        if (typeof val === 'number' && !Number.isNaN(val)) {
            return val;
        }
    }
    return null;
}

function isMetricPending(metricId: string): boolean {
    const k = kecamatanExt.value;
    if (!k) return false;
    const keys = getMetricAliasKeys(metricId);
    if (keys.some((key) => Boolean(k.population_pending?.[key]))) {
        return true;
    }
    const tierKeys = metricId === 'populasi_total' ? ['populasi', 'populasi_total'] : keys;
    return tierKeys.some((key) => k.category_tiers?.[key] === 'Menunggu verifikasi');
}

function getKecamatanSourceQuarters(metricId: string): number[] {
    const k = kecamatanExt.value;
    if (!k) return [];
    const sqMap = k.population_source_quarters;
    if (sqMap && typeof sqMap === 'object') {
        for (const key of getMetricAliasKeys(metricId)) {
            const raw = sqMap[key];
            if (Array.isArray(raw) && raw.length > 0) {
                return [...new Set(raw.filter((q): q is number => typeof q === 'number'))].sort((a, b) => a - b);
            }
        }
    }
    if (desaList.value.length > 0) {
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
                for (const key of getMetricAliasKeys(metricId)) {
                    const q = srcs[key];
                    if (typeof q === 'number') derived.add(q);
                }
            }
        }
        return [...derived].sort((a, b) => a - b);
    }
    return [];
}

function isKecamatanMultiQuarter(metricId: string): boolean {
    const k = kecamatanExt.value;
    if (!k) return false;
    const keys = getMetricAliasKeys(metricId);
    if (keys.some((key) => k.population_multi_quarter?.[key] === true)) return true;
    if (typeof k.multi_quarter === 'boolean' && k.multi_quarter) return true;
    if (k.multi_quarter && typeof k.multi_quarter === 'object' && keys.some((key) => k.multi_quarter && typeof k.multi_quarter === 'object' && k.multi_quarter[key] === true)) {
        return true;
    }
    return getKecamatanSourceQuarters(metricId).length > 1;
}

function formatQuarterSummary(metricId: string): string {
    const qs = getKecamatanSourceQuarters(metricId);
    return qs.length > 0 ? `TW ${qs.join(', ')}` : '';
}

function formatPopulationValue(val: number | null | undefined, suffix = ' ekor'): string {
    if (val === null || val === undefined) return '—';
    return `${formatAngka(val)}${suffix}`;
}

function getDesaSourceQuarterLabel(desa: DesaData): string {
    const srcs = desa.population_sources;
    if (!srcs || typeof srcs !== 'object') return '—';
    const qs = new Set<number>();
    const metricId = String(props.selectedMetric.id);
    if (props.selectedMetric.kategori === 'Populasi' && metricId !== 'populasi_total') {
        const keys =
            metricId === 'besar'
                ? ['sapi_potong', 'sapi_perah']
                : metricId === 'kecil'
                    ? ['kambing', 'domba', 'kambing_perah']
                    : metricId === 'unggas'
                        ? ['ayam_potong', 'ayam_telur', 'ayam_petelur']
                        : getMetricAliasKeys(metricId);
        for (const key of keys) {
            const q = srcs[key];
            if (typeof q === 'number') qs.add(q);
        }
    } else {
        Object.values(srcs).forEach((q) => {
            if (typeof q === 'number') qs.add(q);
        });
    }
    const sorted = [...qs].sort((a, b) => a - b);
    return sorted.length > 0 ? `TW ${sorted.join(', ')}` : '—';
}

function formatDesaSapiPotong(desa: DesaData): string {
    if (desa.population_pending === true) return '—';
    if (isPopulationSnapshotActive.value && desa.population_sources != null && typeof desa.population_sources.sapi_potong !== 'number') {
        return '—';
    }
    return `${formatAngka(desa.sapi_potong || 0)} ekor`;
}

const isSelectedMetricPending = computed<boolean>(
    () => props.selectedMetric.kategori === 'Populasi' && isMetricPending(props.selectedMetric.id)
);

const isTotalPopulasiPending = computed<boolean>(() => isMetricPending('populasi_total'));

const selectedMetricQuarterSummary = computed<string>(() =>
    props.selectedMetric.kategori === 'Populasi' ? formatQuarterSummary(props.selectedMetric.id) : ''
);

const isSelectedMetricMultiQuarter = computed<boolean>(
    () => props.selectedMetric.kategori === 'Populasi' && isKecamatanMultiQuarter(props.selectedMetric.id)
);

const totalPopulasiQuarterSummary = computed<string>(() => formatQuarterSummary('populasi_total'));

const isTotalPopulasiMultiQuarter = computed<boolean>(() => isKecamatanMultiQuarter('populasi_total'));

const classificationMethodLabel = computed<string>(() =>
    props.kecamatan?.population_classes != null
        ? 'Equal Quantile'
        : 'Natural Breaks (Kuantil 5 Kelas)'
);

// Total Populasi Ternak Semua Komoditas
const totalPopulasi = computed<number | null>(() => {
    if (!props.kecamatan) return null;
    const k = props.kecamatan;
    if (k.population_values != null) {
        return lookupPopulationValue('populasi_total');
    }
    return (
        (k.sapi_potong || 0) +
        (k.sapi_perah || 0) +
        (k.kambing || 0) +
        (k.kambing_perah || 0) +
        (k.domba || 0) +
        (k.ayam_potong || 0) +
        (k.ayam_petelur || 0)
    );
});

// Densitas Ternak per km²
const animalDensity = computed<number | null>(() => {
    if (numericArea.value <= 0 || totalPopulasi.value === null) return null;
    return Math.round(totalPopulasi.value / numericArea.value);
});

// Total Ruminansia Besar & Kecil
const totalRuminansia = computed<number | null>(() => {
    if (!props.kecamatan) return null;
    const k = props.kecamatan;
    if (k.population_values != null) {
        const besar = lookupPopulationValue('besar');
        const kecil = lookupPopulationValue('kecil');
        if (besar === null && kecil === null) return null;
        return (besar ?? 0) + (kecil ?? 0);
    }
    return (
        (k.sapi_potong || 0) +
        (k.sapi_perah || 0) +
        (k.kambing || 0) +
        (k.kambing_perah || 0) +
        (k.domba || 0)
    );
});

const totalUnggas = computed<number | null>(() => {
    if (!props.kecamatan) return null;
    const k = props.kecamatan;
    if (k.population_values != null) {
        return lookupPopulationValue('unggas');
    }
    return (k.ayam_potong || 0) + (k.ayam_petelur || 0);
});

function mapQualitativeTierToCategoryLabel(tier?: number): string | undefined {
    if (typeof tier !== 'number' || tier < 1) return undefined;
    if (tier >= 4) return 'Sentra Tinggi';
    if (tier >= 2) return 'Aktif Sedang';
    return 'Terdata';
}

const facilityQualitativeLabel = computed<string>(() => {
    const k = props.kecamatan;
    if (!k) return 'Belum tersedia';
    const catLabel = k.category_tiers?.fasilitas ?? k.category_tiers?.fasilitas_total;
    if (catLabel) return catLabel;
    const tier = k.qualitative_tiers?.fasilitas ?? k.qualitative_tiers?.fasilitas_total;
    if (typeof tier === 'number') {
        if (tier >= 4) return 'Layanan Lengkap';
        if (tier >= 2) return 'Layanan Tersedia';
        if (tier >= 1) return 'Terjangkau Layanan Satelit';
    }
    return 'Belum tersedia';
});

// 3 Kategori Mandiri (Eliminasi Dominasi Skala Unggas)
const categoryGroups = computed(() => {
    if (!props.kecamatan) return null;
    const k = props.kecamatan;
    const hasPopValues = k.population_values != null;

    const readValue = (metricId: string, fallback: number): number | null =>
        hasPopValues ? lookupPopulationValue(metricId) : fallback;

    const calcPct = (val: number | null, total: number | null): { text: string; width: number } => {
        if (val === null || total === null || total <= 0) {
            return { text: '—', width: 0 };
        }
        const pct = (val / total) * 100;
        return { text: `${pct.toFixed(1)}%`, width: pct };
    };

    // A. Ternak Ruminansia Besar
    const sapiPotong = readValue('sapi_potong', k.sapi_potong || 0);
    const sapiPerah = readValue('sapi_perah', k.sapi_perah || 0);
    const totalBesar = hasPopValues ? lookupPopulationValue('besar') : (sapiPotong ?? 0) + (sapiPerah ?? 0);
    const besarItems = [
        {
            label: 'Sapi Potong',
            sublabel: 'Simmental, Limousin, PO (Pedaging)',
            value: sapiPotong,
            pending: isMetricPending('sapi_potong'),
            percentage: calcPct(sapiPotong, totalBesar).text,
            barWidth: calcPct(sapiPotong, totalBesar).width,
            barColor: 'dark:bg-[#00D084] bg-[#171B17]',
            textColor: 'dark:text-[#00D084] text-[#171B17]'
        },
        {
            label: 'Sapi Perah',
            sublabel: 'Friesian Holstein (Penghasil Susu)',
            value: sapiPerah,
            pending: isMetricPending('sapi_perah'),
            percentage: calcPct(sapiPerah, totalBesar).text,
            barWidth: calcPct(sapiPerah, totalBesar).width,
            barColor: 'dark:bg-[#39D6C0] bg-[#0E7490]',
            textColor: 'dark:text-[#39D6C0] text-[#0E7490]'
        }
    ];

    // B. Ternak Ruminansia Kecil
    const kambingPotong = readValue('kambing', k.kambing || 0);
    const kambingPerah = readValue('kambing_perah', k.kambing_perah || 0);
    const domba = readValue('domba', k.domba || 0);
    const totalKecil = hasPopValues
        ? lookupPopulationValue('kecil')
        : (kambingPotong ?? 0) + (kambingPerah ?? 0) + (domba ?? 0);
    const kecilItems = [
        {
            label: 'Kambing Potong',
            sublabel: 'Jawa Randu / Kacang (Pedaging)',
            value: kambingPotong,
            pending: isMetricPending('kambing'),
            percentage: calcPct(kambingPotong, totalKecil).text,
            barWidth: calcPct(kambingPotong, totalKecil).width,
            barColor: 'dark:bg-[#20D6A0] bg-[#0F766E]',
            textColor: 'dark:text-[#20D6A0] text-[#0F766E]'
        },
        {
            label: 'Kambing Perah',
            sublabel: 'Saanen, Sapera, PE (Penghasil Susu)',
            value: kambingPerah,
            pending: isMetricPending('kambing_perah'),
            percentage: calcPct(kambingPerah, totalKecil).text,
            barWidth: calcPct(kambingPerah, totalKecil).width,
            barColor: 'dark:bg-[#38BDF8] bg-[#0284C7]',
            textColor: 'dark:text-[#38BDF8] text-[#0284C7]'
        },
        {
            label: 'Domba',
            sublabel: 'Batur / Ekor Gemuk / Garut',
            value: domba,
            pending: isMetricPending('domba'),
            percentage: calcPct(domba, totalKecil).text,
            barWidth: calcPct(domba, totalKecil).width,
            barColor: 'dark:bg-[#FBBF24] bg-[#D97706]',
            textColor: 'dark:text-[#FBBF24] text-[#D97706]'
        }
    ];

    // C. Unggas
    const ayamPotong = readValue('ayam_potong', k.ayam_potong || 0);
    const ayamPetelur = readValue('ayam_petelur', k.ayam_petelur || 0);
    const totalUnggasVal = hasPopValues ? lookupPopulationValue('unggas') : (ayamPotong ?? 0) + (ayamPetelur ?? 0);
    const unggasItems = [
        {
            label: 'Ayam Potong / Broiler',
            sublabel: 'Ayam ras pedaging komersial',
            value: ayamPotong,
            pending: isMetricPending('ayam_potong'),
            percentage: calcPct(ayamPotong, totalUnggasVal).text,
            barWidth: calcPct(ayamPotong, totalUnggasVal).width,
            barColor: 'dark:bg-[#FB923C] bg-[#EA580C]',
            textColor: 'dark:text-[#FB923C] text-[#EA580C]'
        },
        {
            label: 'Ayam Petelur / Layer',
            sublabel: 'Ayam ras produksi konsumsi telur',
            value: ayamPetelur,
            pending: isMetricPending('ayam_petelur'),
            percentage: calcPct(ayamPetelur, totalUnggasVal).text,
            barWidth: calcPct(ayamPetelur, totalUnggasVal).width,
            barColor: 'dark:bg-[#FACC15] bg-[#CA8A04]',
            textColor: 'dark:text-[#FACC15] text-[#CA8A04]'
        }
    ];

    return {
        besar: {
            title: 'Ternak Ruminansia Besar',
            badge: 'Bovidae Besar',
            total: totalBesar,
            pending: isMetricPending('besar'),
            tierLabel:
                k.category_tiers?.besar ??
                k.category_tiers?.ruminansia_besar ??
                mapQualitativeTierToCategoryLabel(
                    k.qualitative_tiers?.besar ?? k.qualitative_tiers?.ruminansia_besar
                ) ??
                'Belum tersedia',
            items: besarItems
        },
        kecil: {
            title: 'Ternak Ruminansia Kecil',
            badge: 'Kambing & Domba',
            total: totalKecil,
            pending: isMetricPending('kecil'),
            tierLabel:
                k.category_tiers?.kecil ??
                k.category_tiers?.ruminansia_kecil ??
                mapQualitativeTierToCategoryLabel(
                    k.qualitative_tiers?.kecil ?? k.qualitative_tiers?.ruminansia_kecil
                ) ??
                'Belum tersedia',
            items: kecilItems
        },
        unggas: {
            title: 'Unggas Komersial',
            badge: 'Aves Pedaging & Petelur',
            total: totalUnggasVal,
            pending: isMetricPending('unggas'),
            tierLabel:
                k.category_tiers?.unggas ??
                mapQualitativeTierToCategoryLabel(k.qualitative_tiers?.unggas) ??
                'Belum tersedia',
            items: unggasItems
        }
    };
});

const activeConversionFactors = computed<ConversionFactorsPolicy>(() => {
    return { ...DEFAULT_CONVERSION_FACTORS, ...props.conversionFactors };
});

// Dedicated Status Daya Dukung Pakan (Carrying Capacity)
const carryingCapacity = computed(() => {
    if (!props.kecamatan) return null;
    const k = props.kecamatan;
    const factors = activeConversionFactors.value;

    const surplusBadge = 'bg-[#20D6A0]/15 border-[#20D6A0]/40 text-[#20D6A0] dark:bg-[#00D084]/15 dark:border-[#00D084]/40 dark:text-[#00D084]';
    const defisitBadge = 'bg-[#DC625F]/15 border-[#DC625F]/40 text-[#DC625F] dark:bg-rose-500/15 dark:border-rose-500/40 dark:text-rose-400';
    const waspadaBadge = 'bg-[#E8B84C]/15 border-[#E8B84C]/40 text-[#E8B84C] dark:bg-amber-500/15 dark:border-amber-500/40 dark:text-amber-400';

    const metrics = isQualitativeMode.value ? null : calculateFeedCapacity(k, factors);
    const status = (isQualitativeMode.value ? k.carrying_capacity_status : metrics?.status)?.toLowerCase();
    if (status === 'defisit') {
        return {
            metrics,
            statusLabel: 'Defisit Pakan',
            statusDesc: 'Kapasitas lahan pakan berada di bawah kebutuhan ternak',
            badgeClass: defisitBadge,
            dotClass: 'bg-[#DC625F] dark:bg-rose-400',
            indicatorColor: 'text-rose-500 dark:text-rose-400',
        };
    }
    if (status === 'seimbang' || status === 'waspada') {
        return {
            metrics,
            statusLabel: status === 'seimbang' ? 'Seimbang' : 'Waspada Pakan',
            statusDesc: 'Daya tampung pakan mendekati kebutuhan ternak',
            badgeClass: waspadaBadge,
            dotClass: 'bg-[#E8B84C] dark:bg-amber-400',
            indicatorColor: 'text-amber-500 dark:text-amber-400',
        };
    }
    if (status !== 'surplus') return null;
    return {
        metrics,
        statusLabel: 'Surplus Pakan Hijauan',
        statusDesc: 'Kapasitas lahan pakan mencukupi kebutuhan ternak wilayah',
        badgeClass: surplusBadge,
        dotClass: 'bg-[#20D6A0] dark:bg-[#00D084]',
        indicatorColor: 'text-emerald-500 dark:text-[#00D084]',
    };
});

// Status Zonasi
const zonaConfig = computed(() => {
    if (!props.kecamatan) {
        return { label: 'Aman', badgeClass: 'bg-[#20D6A0]/15 border-[#20D6A0]/40 text-[#20D6A0]', dotClass: 'bg-[#20D6A0]' };
    }
    switch (props.kecamatan.zona) {
        case 'bahaya':
            return {
                label: 'Zona Bahaya',
                badgeClass: 'bg-[#FB536B]/15 border-[#FB536B]/40 text-[#FB536B]',
                dotClass: 'bg-[#FB536B]'
            };
        case 'waspada':
            return {
                label: 'Zona Waspada',
                badgeClass: 'bg-[#FBBF24]/15 border-[#FBBF24]/40 text-[#FBBF24]',
                dotClass: 'bg-[#FBBF24]'
            };
        default:
            return {
                label: 'Zona Bebas / Aman',
                badgeClass: 'bg-[#20D6A0]/15 border-[#20D6A0]/40 text-[#20D6A0]',
                dotClass: 'bg-[#20D6A0]'
            };
    }
});

function getMetricAliasKeys(metricId: string): string[] {
    if (metricId === 'ayam_petelur') return ['ayam_petelur', 'ayam_telur'];
    if (metricId === 'ayam_telur') return ['ayam_telur', 'ayam_petelur'];
    return [metricId];
}

// Status Kualitatif Publik
const qualitativeStatus = computed(() => {
    const district = props.kecamatan;
    if (district?.population_classes && props.selectedMetric.kategori === 'Populasi') {
        const key = props.selectedMetric.id;
        const item = district.population_classes[key];
        const pending = district.population_pending?.[key] || district.category_tiers?.[key === 'populasi_total' ? 'populasi' : key] === 'Menunggu verifikasi';
        return { level: item?.tier ?? 0, label: item?.label ?? (pending ? 'Total sementara · Menunggu verifikasi' : 'Belum ada data') };
    }
    if (!props.kecamatan) return { level: 0, label: 'Belum tersedia' };
    const k = props.kecamatan;
    const metricKey = String(props.selectedMetric.id);
    const katKey = props.selectedMetric.kategori.toLowerCase();

    if (isQualitativeMode.value) {
        const keys = [...getMetricAliasKeys(metricKey), katKey];
        const tierLabel = keys.map((key) => k.category_tiers?.[key]).find(Boolean);
        const tierNum = keys.map((key) => k.qualitative_tiers?.[key]).find((v) => typeof v === 'number');
        if (tierLabel) {
            return {
                level: typeof tierNum === 'number' ? tierNum : 3,
                label: tierLabel,
            };
        }
        return { level: tierNum ?? 0, label: mapQualitativeTierToCategoryLabel(tierNum) ?? 'Belum tersedia' };
    }

    const val = Number(k[props.selectedMetric.id]) || 0;
    const intervals = getIntervalsByCategory(
        props.thematicIntervals && props.thematicIntervals.length > 0 ? props.thematicIntervals : DEFAULT_5TIER_INTERVALS,
        katKey
    );
    if (intervals.length > 0) {
        const resolved = resolveThematicTier(val, intervals);
        if (resolved) {
            return {
                level: resolved.tier,
                label: resolved.label,
            };
        }
    }

    const quantiles = calculateQuantiles(props.kecamatanList ?? [], props.selectedMetric.id);
    const lvl = getClassLevel(val, quantiles);
    const labels = [
        'Kategori Sangat Rendah',
        'Kategori Rendah',
        'Kategori Sedang',
        'Kategori Tinggi',
        'Sentra Unggulan Utama'
    ];
    return {
        level: lvl,
        label: labels[lvl - 1] || 'Kategori Sedang'
    };
});

// Filter Desa
const filteredDesaList = computed(() => {
    return desaList.value.filter(desa => {
        const matchesQuery = !searchDesaQuery.value.trim() ||
            desa.nama.toLowerCase().includes(searchDesaQuery.value.toLowerCase().trim()) ||
            desa.kode_kd.includes(searchDesaQuery.value.trim());

        const desaZona = getDesaStatus(desa, props.ewsThresholds);

        const matchesZona = filterDesaZona.value === 'all' || desaZona === filterDesaZona.value;
        return matchesQuery && matchesZona;
    });
});

// Helper EWS status per Desa
function getDesaEwsStatus(desa: DesaData) {
    const status = getDesaStatus(desa, props.ewsThresholds);
    if (status === 'bahaya') {
        return { label: 'Bahaya', badgeClass: 'bg-rose-500/15 border-rose-500/30 text-rose-400' };
    }
    if (status === 'waspada') {
        return { label: 'Waspada', badgeClass: 'bg-amber-500/15 border-amber-500/30 text-amber-400' };
    }
    return { label: 'Aman', badgeClass: 'bg-emerald-500/15 border-emerald-500/30 text-emerald-400' };
}

function sanitizeCsvCell(val: unknown): string {
    const str = String(val ?? '');
    const escaped = str.replace(/"/g, '""');
    if (/^[=+\-@\t\r\n]/.test(escaped.trimStart())) {
        return `"'${escaped}"`;
    }
    return `"${escaped}"`;
}

// Client-side UTF-8 CSV Export
function exportRegionCsv() {
    if (!canExportRegionCsv.value || !props.kecamatan) return;
    const k = props.kecamatan;
    const desas = desaList.value;

    const headers = [
        'Tingkat Administrasi',
        'Kode BPS / Kemendagri',
        'Nama Wilayah',
        'Tipe Wilayah',
        'Status Zonasi EWS',
        'Sapi Potong (ekor)',
        'Sapi Perah (ekor)',
        'Kambing Potong (ekor)',
        'Kambing Perah (ekor)',
        'Domba (ekor)',
        'Ayam Potong (ekor)',
        'Ayam Petelur (ekor)',
        'Kasus Aktif PMK',
        'Kasus Aktif LSD',
        'Fasilitas Puskeswan / RPH',
        'Luas Kebun HMT (Ha)',
        'Latitude Centroid',
        'Longitude Centroid'
    ];

    const rows: (string | number)[][] = [];

    // Baris Agregat Kecamatan
    rows.push([
        'Kecamatan',
        k.kode_kec,
        k.nama,
        'Kecamatan',
        k.zona.toUpperCase(),
        k.sapi_potong || 0,
        k.sapi_perah || 0,
        k.kambing || 0,
        k.kambing_perah || 0,
        k.domba || 0,
        k.ayam_potong || 0,
        k.ayam_petelur || 0,
        k.pmk || 0,
        k.lsd || 0,
        k.fasilitas_total ?? ((k.poskeswan || 0) + (k.rph || 0) + (k.pasar_hewan || 0)),
        k.luas_hmt_ha ?? '',
        k.lat,
        k.lng
    ]);

    // Baris Tiap Desa / Kelurahan
    for (const d of desas) {
        const ews = getDesaStatus(d, props.ewsThresholds).toUpperCase();
        rows.push([
            'Desa / Kelurahan',
            d.kode_kd,
            d.nama,
            d.jenis,
            ews,
            d.sapi_potong || 0,
            d.sapi_perah || 0,
            d.kambing || 0,
            d.kambing_perah || 0,
            d.domba || 0,
            d.ayam_potong || 0,
            d.ayam_petelur || 0,
            d.pmk || 0,
            d.lsd || 0,
            d.poskeswan || 0,
            0,
            d.lat,
            d.lng
        ]);
    }

    const csvContent = '\uFEFF' + [
        headers.map(sanitizeCsvCell).join(','),
        ...rows.map(r => r.map(sanitizeCsvCell).join(','))
    ].join('\r\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.setAttribute('download', `rekap_spasial_${k.id}_ternakverse.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
    URL.revokeObjectURL(url);
}

function handleKeyDown(e: KeyboardEvent) {
    if (e.key === 'Escape' && props.isOpen) {
        emit('close');
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeyDown);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeyDown);
});
</script>

<template>
    <!-- MODAL DIALOG WRAPPER WITH DARK GEOSPATIAL COMMAND CENTER BACKDROP -->
    <div
        v-if="isOpen && kecamatan"
        class="fixed inset-0 z-50 bg-black/60 dark:bg-black/80 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5 select-none"
        @click.self="emit('close')"
    >
        <div
            class="dark:bg-[#111111] bg-[#FFFFFF] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl w-full max-w-4xl max-h-[90dvh] flex flex-col shadow-2xl overflow-hidden animate-in zoom-in-95 duration-150 font-ui dark:text-[#F5F5F5] text-[#171B17] transition-colors"
        >
            <!-- ==================================================== -->
            <!-- MODAL HEADER                                         -->
            <!-- ==================================================== -->
            <header class="p-4 sm:p-5 border-b dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#FFFFFF] shrink-0 transition-colors">
                <div class="flex items-start justify-between gap-3">
                    <!-- Left: Region Title, Code & EWS Zone Badge -->
                    <div class="space-y-1.5 min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full inline-block border border-black/10 dark:border-white/15" :class="zonaConfig.dotClass"></span>
                            <h2 class="text-xl sm:text-2xl font-display font-bold dark:text-white text-[#171B17] tracking-tight leading-tight">
                                Kecamatan {{ kecamatan.nama }}
                            </h2>
                            <span class="px-2.5 py-0.5 rounded-full border text-[11px] font-semibold flex items-center gap-1.5" :class="zonaConfig.badgeClass">
                                <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
                                <span>{{ zonaConfig.label }} (Tahun {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }})</span>
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 sm:gap-3 text-xs dark:text-[#B3B3B3] text-[#6E776D] font-mono">
                            <span>Kode BPS: <strong class="dark:text-slate-200 text-[#171B17]">{{ kecamatan.kode_kec }}</strong></span>
                            <span>•</span>
                            <span>Data Penyakit: <strong class="dark:text-slate-200 text-[#171B17]">Tahun {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }}</strong></span>
                            <span>•</span>
                            <span>Pembaruan: <strong class="dark:text-slate-200 text-[#171B17]">{{ kecamatan.last_updated }}</strong></span>
                            <span>•</span>
                            <span class="px-2 py-0.5 rounded dark:bg-[#063D2D] bg-[#F4F5F2] dark:text-[#00D084] text-[#171B17] font-semibold border dark:border-[#00D084]/30 border-[#E0E4DD]">
                                {{ currentRole === 'admin' ? 'Akses Super Admin' : currentRole === 'dinas' ? 'Akses Dinas Pertanian' : 'Portal Publik' }}
                            </span>
                        </div>
                    </div>

                    <!-- Right: Quick Action & Close Buttons -->
                    <div class="flex items-center gap-2 shrink-0">
                        <!-- Ekspor CSV (Dinas & Admin dengan izin ekspor) -->
                        <button
                            v-if="canExportRegionCsv"
                            type="button"
                            @click="exportRegionCsv"
                            class="min-h-[44px] min-w-[44px] sm:min-h-0 sm:min-w-0 h-11 sm:h-9 px-3 rounded-xl dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:hover:border-[#00D084]/40 hover:border-[#171B17] dark:text-[#F5F5F5] text-[#171B17] dark:hover:text-[#00D084] hover:text-black text-xs font-semibold inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer"
                            title="Ekspor Data Wilayah (CSV)"
                            aria-label="Ekspor Data Wilayah (CSV)"
                        >
                            <Download class="w-3.5 h-3.5 dark:text-[#00D084] text-[#171B17]" />
                            <span class="hidden sm:inline">Ekspor CSV</span>
                        </button>

                        <!-- Edit Data Wilayah (Admin Only) -->
                        <button
                            v-if="currentRole === 'admin'"
                            type="button"
                            @click="emit('editRegion', kecamatan); emit('close');"
                            class="min-h-[44px] min-w-[44px] sm:min-h-0 sm:min-w-0 h-11 sm:h-9 px-3 rounded-xl dark:bg-[#00D084] dark:text-[#062117] hover:dark:bg-[#00F0A0] bg-[#171B17] text-white hover:bg-[#2A312A] font-bold text-xs inline-flex items-center justify-center gap-1.5 transition-colors cursor-pointer shadow-xs"
                            title="Edit Data Wilayah Ini"
                            aria-label="Edit Data Wilayah Ini"
                        >
                            <Pencil class="w-3.5 h-3.5 stroke-[2.2]" />
                            <span class="hidden sm:inline">Edit Data</span>
                        </button>

                        <!-- Close Button -->
                        <button
                            type="button"
                            @click="emit('close')"
                            class="w-11 h-11 sm:w-9 sm:h-9 rounded-xl dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#444C43] hover:text-rose-500 hover:border-rose-500/40 flex items-center justify-center transition-colors cursor-pointer"
                            title="Tutup (Esc)"
                            aria-label="Tutup Detail Wilayah"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>
                </div>

                <!-- 3-Stat Key Metrics Header Strip -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 sm:gap-3 mt-4 pt-3 border-t dark:border-[#1E1E1E] border-[#E0E4DD]">
                    <!-- Luas Wilayah -->
                    <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-lg dark:bg-[#181818] dark:text-[#00D084] dark:border-[#1E1E1E] bg-[#F4F5F2] text-[#171B17] border border-[#E0E4DD] flex items-center justify-center shrink-0">
                            <MapPin class="w-4 h-4" />
                        </div>
                        <div class="min-w-0">
                            <span class="text-[10px] uppercase font-semibold dark:text-[#B3B3B3] text-[#6E776D] block tracking-wider">Luas Wilayah</span>
                            <span class="text-sm sm:text-base font-bold font-mono dark:text-white text-[#171B17] tabular-nums truncate block">
                                {{ formattedArea }}
                            </span>
                        </div>
                    </div>

                    <!-- Total Desa -->
                    <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-lg dark:bg-[#181818] dark:text-[#00D084] dark:border-[#1E1E1E] bg-[#F4F5F2] text-[#171B17] border border-[#E0E4DD] flex items-center justify-center shrink-0">
                            <Building2 class="w-4 h-4" />
                        </div>
                        <div class="min-w-0">
                            <span class="text-[10px] uppercase font-semibold dark:text-[#B3B3B3] text-[#6E776D] block tracking-wider">Total Desa</span>
                            <span class="text-sm sm:text-base font-bold font-mono dark:text-white text-[#171B17] tabular-nums truncate block">
                                {{ desaList.length }} Desa/Kel.
                            </span>
                        </div>
                    </div>

                    <!-- Total Peternak (Internal) / Status Kluster (Publik) -->
                    <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5 flex items-center gap-3 min-w-0">
                        <div class="w-9 h-9 rounded-lg dark:bg-[#181818] dark:text-[#00D084] dark:border-[#1E1E1E] bg-[#F4F5F2] text-[#171B17] border border-[#E0E4DD] flex items-center justify-center shrink-0">
                            <Users v-if="!isQualitativeMode" class="w-4 h-4" />
                            <ShieldCheck v-else class="w-4 h-4" />
                        </div>
                        <div class="min-w-0">
                            <span class="text-[10px] uppercase font-semibold dark:text-[#B3B3B3] text-[#6E776D] block tracking-wider">
                                {{ !isQualitativeMode ? 'Peternak Terdata' : 'Status Kluster' }}
                            </span>
                            <span
                                v-if="!isQualitativeMode"
                                class="text-sm sm:text-base font-bold font-mono dark:text-white text-[#171B17] tabular-nums truncate block"
                            >
                                {{ registeredFarmersDisplay }}
                            </span>
                            <span
                                v-else
                                class="text-sm sm:text-base font-bold dark:text-white text-[#171B17] truncate block"
                            >
                                {{ qualitativeStatus.label }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Internal Tab Navigation -->
                <div class="flex items-center gap-2 mt-4 pt-2 border-t dark:border-[#1E1E1E] border-[#E0E4DD] overflow-x-auto no-scrollbar">
                    <button
                        type="button"
                        @click="activeTab = 'ringkasan'"
                        class="px-3.5 py-1.5 min-h-[40px] sm:min-h-0 shrink-0 rounded-lg text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap"
                        :class="activeTab === 'ringkasan'
                            ? 'dark:bg-[#063D2D] bg-[#171B17] text-white border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084]'
                            : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#F5F5F5] hover:text-[#171B17]'"
                    >
                        {{ isQualitativeMode ? 'Potensi & Komoditas' : 'Ringkasan & Surveilans' }}
                    </button>

                    <button
                        type="button"
                        @click="activeTab = 'desa'"
                        class="px-3.5 py-1.5 min-h-[40px] sm:min-h-0 shrink-0 rounded-lg text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                        :class="activeTab === 'desa'
                            ? 'dark:bg-[#063D2D] bg-[#171B17] text-white border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084]'
                            : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#F5F5F5] hover:text-[#171B17]'"
                    >
                        <span>Daftar Desa ({{ desaList.length }})</span>
                    </button>

                    <button
                        v-if="!isQualitativeMode"
                        type="button"
                        @click="activeTab = 'surveilans'"
                        class="px-3.5 py-1.5 min-h-[40px] sm:min-h-0 shrink-0 rounded-lg text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                        :class="activeTab === 'surveilans'
                            ? 'dark:bg-[#063D2D] bg-[#171B17] text-white border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084]'
                            : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#F5F5F5] hover:text-[#171B17]'"
                    >
                        <ShieldAlert class="w-3.5 h-3.5" />
                        <span>Kesehatan Hewan &amp; EWS</span>
                    </button>

                    <button
                        v-if="currentRole === 'admin'"
                        type="button"
                        @click="activeTab = 'spasial'"
                        class="px-3.5 py-1.5 min-h-[40px] sm:min-h-0 shrink-0 rounded-lg text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap flex items-center gap-1.5"
                        :class="activeTab === 'spasial'
                            ? 'dark:bg-[#063D2D] bg-[#171B17] text-white border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084]'
                            : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#F5F5F5] hover:text-[#171B17]'"
                    >
                        <Globe class="w-3.5 h-3.5" />
                        <span>Integritas Geodesi</span>
                    </button>
                </div>
            </header>

            <!-- ==================================================== -->
            <!-- MODAL BODY                                           -->
            <!-- ==================================================== -->
            <div class="flex-1 overflow-y-auto overflow-x-hidden p-4 sm:p-6 space-y-5 custom-scroll">
                
                <!-- TAB 1: RINGKASAN & KOMODITAS -->
                <div v-if="activeTab === 'ringkasan'" class="space-y-5">
                    
                    <!-- Kategori Sentra Unggulan Callout -->
                    <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <Activity class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                                <span class="text-xs font-bold uppercase tracking-wider dark:text-[#F5F5F5] text-[#171B17]">
                                    Status Kluster Spasial Kabupaten Banyumas
                                </span>
                            </div>
                            <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D]">
                                Berdasarkan evaluasi metode {{ classificationMethodLabel }} resmi Pemerintah Kabupaten Banyumas.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 shrink-0">
                            <span
                                v-if="isSelectedMetricPending && !isQualitativeMode"
                                class="inline-flex items-center px-2 py-1 rounded-lg text-[11px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                            >
                                Total sementara
                            </span>
                            <span
                                v-if="selectedMetricQuarterSummary"
                                class="inline-flex items-center px-2 py-1 rounded-lg text-[11px] font-mono font-semibold border"
                                :class="isSelectedMetricMultiQuarter
                                    ? 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                    : 'dark:border-[#242B28] border-[#E0E4DD] dark:bg-[#121614] bg-white dark:text-[#B8C0BC] text-[#5F675D]'"
                            >
                                {{ selectedMetricQuarterSummary }}<template v-if="isSelectedMetricMultiQuarter"> · Multi-TW</template>
                            </span>
                            <div class="px-3 py-1.5 rounded-xl dark:bg-[#063D2D] dark:text-[#00D084] dark:border-[#00D084]/30 bg-[#F4F5F2] text-[#171B17] border border-[#E0E4DD] font-bold text-xs flex items-center gap-2">
                                <span class="w-2 h-2 rounded-full dark:bg-[#00D084] bg-[#171B17]"></span>
                                <span>{{ qualitativeStatus.label }}</span>
                            </div>
                        </div>
                    </div>

                    <!-- Proporsi & Distribusi Komoditas (3 Kategori Mandiri) -->
                    <div class="space-y-3">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 px-0.5">
                            <div>
                                <h3 class="font-display font-bold text-sm sm:text-base dark:text-white text-[#171B17]">
                                    {{ isQualitativeMode ? 'Profil Potensi Komoditas Peternakan' : 'Proporsi & Distribusi Komoditas Peternakan' }}
                                </h3>
                                <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D] mt-0.5">
                                    {{
                                        isQualitativeMode
                                            ? 'Gambaran kualitatif kelompok komoditas utama yang berkembang di wilayah ini.'
                                            : 'Visualisasi terpisah per kelompok komoditas untuk representasi proporsi yang proporsional tanpa distorsi skala populasi unggas.'
                                    }}
                                </p>
                            </div>
                            <div
                                v-if="!isQualitativeMode"
                                class="flex flex-wrap items-center gap-1.5 shrink-0 self-start sm:self-center"
                            >
                                <span class="text-xs font-mono font-semibold dark:text-[#00D084] text-[#171B17]">
                                    Total: {{ formatPopulationValue(totalPopulasi) }}
                                </span>
                                <span
                                    v-if="isTotalPopulasiPending"
                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                >
                                    Total sementara
                                </span>
                                <span
                                    v-if="totalPopulasiQuarterSummary"
                                    class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-mono font-semibold border"
                                    :class="isTotalPopulasiMultiQuarter
                                        ? 'border-amber-500/40 bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                        : 'dark:border-[#242B28] border-[#E0E4DD] dark:bg-[#121614] bg-white dark:text-[#B8C0BC] text-[#5F675D]'"
                                >
                                    {{ totalPopulasiQuarterSummary }}<template v-if="isTotalPopulasiMultiQuarter"> · Multi-TW</template>
                                </span>
                            </div>
                            <span
                                v-else
                                class="text-xs font-semibold dark:text-[#00D084] text-[#171B17] shrink-0 self-start sm:self-center"
                            >
                                Ringkasan Kualitatif Publik
                            </span>
                        </div>

                        <!-- 3 Cards Grid (Quantitative for Dinas/Admin Only) -->
                        <div v-if="!isQualitativeMode && categoryGroups" class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                            <!-- Card A: Ternak Ruminansia Besar -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 flex flex-col justify-between space-y-3 shadow-xs">
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full dark:bg-[#00D084] bg-[#171B17]"></span>
                                            <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-white text-[#171B17]">
                                                {{ categoryGroups.besar.title }}
                                            </h4>
                                        </div>
                                        <div class="flex items-center gap-1 shrink-0">
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold dark:bg-[#00D084]/15 dark:text-[#00D084] bg-[#171B17]/10 text-[#171B17]">
                                                {{ formatPopulationValue(categoryGroups.besar.total) }}
                                            </span>
                                        </div>
                                    </div>
                                    <span
                                        v-if="categoryGroups.besar.pending"
                                        class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                    >
                                        Total sementara
                                    </span>
                                    <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                        Proporsi komparatif sapi potong dan sapi perah
                                    </p>
                                </div>

                                <div class="space-y-3 pt-1">
                                    <div
                                        v-for="item in categoryGroups.besar.items"
                                        :key="item.label"
                                        class="space-y-1.5"
                                    >
                                        <div class="flex items-start justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17] block truncate">
                                                    {{ item.label }}
                                                </span>
                                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">
                                                    {{ item.sublabel }}
                                                </span>
                                                <span
                                                    v-if="item.pending"
                                                    class="inline-flex items-center mt-0.5 px-1.5 py-0.5 rounded text-[9px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                                >
                                                    Total sementara
                                                </span>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="font-mono font-bold dark:text-white text-[#171B17] block tabular-nums">
                                                    {{ formatPopulationValue(item.value) }}
                                                </span>
                                                <span class="font-mono text-[11px] font-bold" :class="item.textColor">
                                                    {{ item.percentage }}
                                                </span>
                                            </div>
                                        </div>
                                        <div class="h-2 w-full dark:bg-[#111111] bg-[#E0E4DD] rounded-full overflow-hidden border dark:border-[#1E1E1E] border-[#C8CEC4]">
                                            <div
                                                class="h-full rounded-full transition-all duration-500"
                                                :class="item.barColor"
                                                :style="{ width: `${item.barWidth}%` }"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Card B: Ternak Ruminansia Kecil -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 flex flex-col justify-between space-y-3 shadow-xs">
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full dark:bg-[#39D6C0] bg-[#0E7490]"></span>
                                            <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-white text-[#171B17]">
                                                {{ categoryGroups.kecil.title }}
                                            </h4>
                                        </div>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold dark:bg-[#39D6C0]/15 dark:text-[#39D6C0] bg-[#0E7490]/10 text-[#0E7490] shrink-0">
                                            {{ formatPopulationValue(categoryGroups.kecil.total) }}
                                        </span>
                                    </div>
                                    <span
                                        v-if="categoryGroups.kecil.pending"
                                        class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                    >
                                        Total sementara
                                    </span>
                                    <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                        Kambing potong, kambing perah, dan domba
                                    </p>
                                </div>

                                <div class="space-y-3 pt-1">
                                    <div
                                        v-for="item in categoryGroups.kecil.items"
                                        :key="item.label"
                                        class="space-y-1.5"
                                    >
                                        <div class="flex items-start justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17] block truncate">
                                                    {{ item.label }}
                                                </span>
                                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">
                                                    {{ item.sublabel }}
                                                </span>
                                                <span
                                                    v-if="item.pending"
                                                    class="inline-flex items-center mt-0.5 px-1.5 py-0.5 rounded text-[9px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                                >
                                                    Total sementara
                                                </span>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="font-mono font-bold dark:text-white text-[#171B17] block tabular-nums">
                                                    {{ formatPopulationValue(item.value) }}
                                                </span>
                                                <span class="font-mono text-[11px] font-bold" :class="item.textColor">
                                                    {{ item.percentage }}
                                                </span>
                                            </div>
                                        </div>
                                        <div class="h-2 w-full dark:bg-[#111111] bg-[#E0E4DD] rounded-full overflow-hidden border dark:border-[#1E1E1E] border-[#C8CEC4]">
                                            <div
                                                class="h-full rounded-full transition-all duration-500"
                                                :class="item.barColor"
                                                :style="{ width: `${item.barWidth}%` }"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Card C: Unggas Komersial -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 flex flex-col justify-between space-y-3 shadow-xs">
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="w-2 h-2 rounded-full dark:bg-[#FB923C] bg-[#EA580C]"></span>
                                            <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-white text-[#171B17]">
                                                {{ categoryGroups.unggas.title }}
                                            </h4>
                                        </div>
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold dark:bg-[#FB923C]/15 dark:text-[#FB923C] bg-[#EA580C]/10 text-[#EA580C] shrink-0">
                                            {{ formatPopulationValue(categoryGroups.unggas.total) }}
                                        </span>
                                    </div>
                                    <span
                                        v-if="categoryGroups.unggas.pending"
                                        class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                    >
                                        Total sementara
                                    </span>
                                    <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                        Ayam ras pedaging (broiler) dan petelur (layer)
                                    </p>
                                </div>

                                <div class="space-y-3 pt-1">
                                    <div
                                        v-for="item in categoryGroups.unggas.items"
                                        :key="item.label"
                                        class="space-y-1.5"
                                    >
                                        <div class="flex items-start justify-between gap-2 text-xs">
                                            <div class="min-w-0">
                                                <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17] block truncate">
                                                    {{ item.label }}
                                                </span>
                                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">
                                                    {{ item.sublabel }}
                                                </span>
                                                <span
                                                    v-if="item.pending"
                                                    class="inline-flex items-center mt-0.5 px-1.5 py-0.5 rounded text-[9px] font-semibold border border-[#E8B84C]/40 bg-[#E8B84C]/15 text-amber-700 dark:text-[#E8B84C]"
                                                >
                                                    Total sementara
                                                </span>
                                            </div>
                                            <div class="text-right shrink-0">
                                                <span class="font-mono font-bold dark:text-white text-[#171B17] block tabular-nums">
                                                    {{ formatPopulationValue(item.value) }}
                                                </span>
                                                <span class="font-mono text-[11px] font-bold" :class="item.textColor">
                                                    {{ item.percentage }}
                                                </span>
                                            </div>
                                        </div>
                                        <div class="h-2 w-full dark:bg-[#111111] bg-[#E0E4DD] rounded-full overflow-hidden border dark:border-[#1E1E1E] border-[#C8CEC4]">
                                            <div
                                                class="h-full rounded-full transition-all duration-500"
                                                :class="item.barColor"
                                                :style="{ width: `${item.barWidth}%` }"
                                            ></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Qualitative 3-Category Profile for Public Role (Zero Numeric Leakage) -->
                        <div v-else-if="categoryGroups" class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full dark:bg-[#00D084] bg-[#171B17]"></span>
                                        <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-white text-[#171B17]">
                                            {{ categoryGroups.besar.title }}
                                        </h4>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold dark:bg-[#00D084]/15 dark:text-[#00D084] bg-[#171B17]/10 text-[#171B17]">
                                        {{ categoryGroups.besar.tierLabel }}
                                    </span>
                                </div>
                                <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                    Sapi potong dan sapi perah dalam pembinaan kesehatan hewan wilayah.
                                </p>
                            </div>

                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full dark:bg-[#39D6C0] bg-[#0E7490]"></span>
                                        <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-white text-[#171B17]">
                                            {{ categoryGroups.kecil.title }}
                                        </h4>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold dark:bg-[#39D6C0]/15 dark:text-[#39D6C0] bg-[#0E7490]/10 text-[#0E7490]">
                                        {{ categoryGroups.kecil.tierLabel }}
                                    </span>
                                </div>
                                <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                    Kambing potong, kambing perah, dan domba peternakan rakyat.
                                </p>
                            </div>

                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 space-y-2">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-1.5">
                                        <span class="w-2 h-2 rounded-full dark:bg-[#FB923C] bg-[#EA580C]"></span>
                                        <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-white text-[#171B17]">
                                            {{ categoryGroups.unggas.title }}
                                        </h4>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold dark:bg-[#FB923C]/15 dark:text-[#FB923C] bg-[#EA580C]/10 text-[#EA580C]">
                                        {{ categoryGroups.unggas.tierLabel }}
                                    </span>
                                </div>
                                <p class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                    Ayam ras pedaging dan petelur terpantau surveilans dinas.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Status Daya Dukung Pakan Hijauan (Carrying Capacity) -->
                    <div v-if="carryingCapacity" class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 sm:p-5 space-y-4 shadow-xs">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <Leaf class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                                    <h3 class="font-display font-bold text-sm sm:text-base dark:text-white text-[#171B17]">
                                        Status Daya Dukung Pakan Hijauan (Carrying Capacity)
                                    </h3>
                                </div>
                                <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D] mt-0.5">
                                    {{
                                        isQualitativeMode
                                            ? 'Status kualitatif keseimbangan ketersediaan hijauan pakan ternak di tingkat kecamatan.'
                                            : 'Analisis keseimbangan beban populasi ternak berbasis Satuan Ternak (ST) terhadap ketersediaan luas kebun HMT.'
                                    }}
                                </p>
                            </div>
                            <span class="px-3 py-1 rounded-full border text-xs font-semibold flex items-center gap-1.5 shrink-0 self-start sm:self-center" :class="carryingCapacity.badgeClass">
                                <span class="w-2 h-2 rounded-full" :class="carryingCapacity.dotClass"></span>
                                <span>{{ carryingCapacity.statusLabel }}</span>
                            </span>
                        </div>

                        <!-- 4 Metric Cards Strip (Internal Only) -->
                        <div v-if="carryingCapacity.metrics" class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                            <div class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider block">Luas Kebun HMT</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-[#00D084] text-[#171B17] tabular-nums">
                                    {{ formatAngka(carryingCapacity.metrics.luasHmt) }} <span class="text-xs font-normal dark:text-[#B3B3B3] text-[#6E776D]">Ha</span>
                                </div>
                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">Kebun Rumput Pakan</span>
                            </div>

                            <div class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider block">Kapasitas Tampung</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-[#39D6C0] text-[#0E7490] tabular-nums">
                                    {{ formatAngka(carryingCapacity.metrics.kapasitasTampungST) }} <span class="text-xs font-normal dark:text-[#B3B3B3] text-[#6E776D]">ST</span>
                                </div>
                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">Standar {{ activeConversionFactors.hmt_multiplier }} ST / Ha HMT</span>
                            </div>

                            <div class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider block">Total Beban Ternak</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-white text-[#171B17] tabular-nums">
                                    {{ formatAngka(carryingCapacity.metrics.totalST) }} <span class="text-xs font-normal dark:text-[#B3B3B3] text-[#6E776D]">ST</span>
                                </div>
                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">Sapi {{ activeConversionFactors.sapi }}, Kecil {{ activeConversionFactors.kambing_domba }}, Ayam {{ activeConversionFactors.unggas }}</span>
                            </div>

                            <div class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider block">Indeks Daya Dukung</span>
                                <div class="text-base sm:text-lg font-bold font-mono tabular-nums" :class="carryingCapacity.indicatorColor">
                                    {{ carryingCapacity.metrics.indeks }}
                                </div>
                                <span class="text-[10px] dark:text-[#888888] text-[#8C968B] block truncate">Kapasitas ÷ Beban ST</span>
                            </div>
                        </div>

                        <!-- Carrying capacity explanation note -->
                        <div class="text-xs dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed dark:bg-[#111111]/60 bg-white/60 rounded-xl p-3 border dark:border-[#1E1E1E] border-[#E0E4DD] flex items-start gap-2">
                            <Info class="w-4 h-4 dark:text-[#00D084] text-[#171B17] shrink-0 mt-0.5" />
                            <div>
                                <strong class="dark:text-white text-[#171B17] font-semibold">{{ carryingCapacity.statusLabel }}:</strong>
                                <span class="ml-1">{{ carryingCapacity.statusDesc }}.</span>
                                <span v-if="carryingCapacity.metrics" class="block text-[11px] mt-1 dark:text-[#888888] text-[#8C968B]">
                                    Formula baku: Sapi ({{ activeConversionFactors.sapi }} ST), Kambing/Domba ({{ activeConversionFactors.kambing_domba }} ST), Unggas ({{ activeConversionFactors.unggas }} ST). Kapasitas kebun hijauan: {{ activeConversionFactors.hmt_multiplier }} ST/Ha/Tahun.
                                </span>
                            </div>
                        </div>
                    </div>

                    <p v-else class="text-xs dark:text-[#B3B3B3] text-[#6E776D]">Daya dukung pakan belum tersedia.</p>

                    <!-- Role-Specific Data Blocks -->
                    <!-- PUBLIK ROLE CONTENT -->
                    <template v-if="isQualitativeMode">
                        <!-- Fasilitas Layanan Umum -->
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 space-y-2">
                                <div class="flex items-center gap-2 dark:text-[#00D084] text-[#171B17]">
                                    <Building2 class="w-4 h-4" />
                                    <h4 class="font-bold text-xs uppercase tracking-wider dark:text-slate-200 text-[#171B17]">
                                        Puskeswan &amp; RPH Wilayah
                                    </h4>
                                </div>
                                <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                                    Kategori fasilitas wilayah
                                    <strong class="dark:text-[#00D084] text-[#171B17]">{{ facilityQualitativeLabel }}</strong>
                                </p>
                            </div>

                            <!-- Perlindungan Privasi Perseorangan (UU PDP) -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 space-y-2">
                                <div class="flex items-center gap-2 dark:text-teal-400 text-[#171B17]">
                                    <Lock class="w-4 h-4" />
                                    <h4 class="font-bold text-xs uppercase tracking-wider dark:text-slate-200 text-[#171B17]">
                                        Perlindungan Data Pribadi
                                    </h4>
                                </div>
                                <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                                    Sesuai UU No. 27/2022 tentang Pelindungan Data Pribadi (UU PDP), identitas nama dan alamat peternak individual dilindungi dan tidak dipublikasikan ke ranah publik.
                                </p>
                                <span class="text-[11px] dark:text-teal-400 text-[#6E776D] block pt-1 font-medium">
                                    Data agregat spasial disajikan untuk transparansi dan edukasi publik.
                                </span>
                            </div>
                        </div>
                    </template>

                    <!-- DINAS & ADMIN ROLE CONTENT: QUANTITATIVE SURVEILLANCE OVERVIEW -->
                    <template v-else>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                            <!-- Densitas Ternak -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider">Densitas Wilayah</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-[#00D084] text-[#171B17] tabular-nums">
                                    {{ animalDensity === null ? '—' : formatAngka(animalDensity) }} <span class="text-xs dark:text-[#B3B3B3] text-[#6E776D] font-normal">ekor/km²</span>
                                </div>
                                <span class="text-[10px] dark:text-[#B3B3B3] text-[#8C968B] block">Kepadatan Spasial</span>
                            </div>

                            <!-- Rasio Jantan/Betina -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider">Rasio Seks Ternak</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-cyan-400 text-[#171B17] tabular-nums">
                                    {{ sexRatioDisplay }}
                                </div>
                                <span class="text-[10px] dark:text-[#B3B3B3] text-[#8C968B] block">Jantan : Betina Produktif</span>
                            </div>

                            <!-- Ruminansia Total -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider">Total Ruminansia</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-white text-[#171B17] tabular-nums">
                                    {{ formatPopulationValue(totalRuminansia, '') }}
                                </div>
                                <span class="text-[10px] dark:text-[#B3B3B3] text-[#8C968B] block">Sapi, Kambing, Domba</span>
                            </div>

                            <!-- Unggas Total -->
                            <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="text-[10px] uppercase font-bold dark:text-[#B3B3B3] text-[#6E776D] tracking-wider">Total Unggas</span>
                                <div class="text-base sm:text-lg font-bold font-mono dark:text-white text-[#171B17] tabular-nums">
                                    {{ formatPopulationValue(totalUnggas, '') }}
                                </div>
                                <span class="text-[10px] dark:text-[#B3B3B3] text-[#8C968B] block">Pedaging &amp; Petelur</span>
                            </div>
                        </div>

                        <!-- Produksi Peternakan Wilayah -->
                        <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 sm:p-5 space-y-3">
                            <h4 class="font-display font-bold text-xs uppercase tracking-wider dark:text-slate-200 text-[#171B17]">
                                Kapasitas Produksi Bahan Pangan Asal Hewan (Tahunan)
                            </h4>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs">
                                <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5">
                                    <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block">Daging Sapi:</span>
                                    <span class="font-mono font-bold dark:text-[#00D084] text-[#171B17] text-sm tabular-nums">
                                        {{ formatAngka(kecamatan.daging_sapi || 0) }} kg
                                    </span>
                                </div>
                                <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5">
                                    <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block">Daging Ayam:</span>
                                    <span class="font-mono font-bold dark:text-cyan-400 text-[#171B17] text-sm tabular-nums">
                                        {{ formatAngka(kecamatan.daging_ayam || 0) }} kg
                                    </span>
                                </div>
                                <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5">
                                    <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block">Telur Ayam:</span>
                                    <span class="font-mono font-bold dark:text-amber-400 text-[#171B17] text-sm tabular-nums">
                                        {{ formatAngka(kecamatan.telur_ayam || 0) }} kg
                                    </span>
                                </div>
                                <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5">
                                    <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block">Daging Kambing/Domba:</span>
                                    <span class="font-mono font-bold dark:text-teal-400 text-[#171B17] text-sm tabular-nums">
                                        {{ formatAngka((kecamatan.daging_kambing || 0) + (kecamatan.daging_domba || 0)) }} kg
                                    </span>
                                </div>
                                <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5">
                                    <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block">Susu Sapi Segar:</span>
                                    <span class="font-mono font-bold dark:text-indigo-400 text-[#171B17] text-sm tabular-nums">
                                        {{ formatAngka(kecamatan.susu_sapi || 0) }} Liter
                                    </span>
                                </div>
                                <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-2.5">
                                    <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block">Puskeswan / RPH:</span>
                                    <span class="font-mono font-bold dark:text-white text-[#171B17] text-sm tabular-nums">
                                        {{ kecamatan.fasilitas_total ?? ((kecamatan.poskeswan || 0) + (kecamatan.rph || 0) + (kecamatan.pasar_hewan || 0)) }} Unit Aktif
                                    </span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- TAB 2: DAFTAR DESA / KELURAHAN (INTERAKTIF DENGAN FOCUS DESA) -->
                <div v-else-if="activeTab === 'desa'" class="space-y-4">
                    <!-- Filter & Search Controls -->
                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                        <div class="relative flex-1">
                            <input
                                v-model="searchDesaQuery"
                                type="text"
                                placeholder="Cari desa atau kelurahan"
                                class="w-full h-9 dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] focus:dark:border-[#00D084] focus:border-[#171B17] rounded-xl px-3 pr-8 text-xs dark:text-[#F5F5F5] text-[#171B17] outline-none placeholder:dark:text-[#B3B3B3] placeholder:text-[#A2AEA2]"
                            />
                            <Search class="w-4 h-4 dark:text-[#B3B3B3] text-[#A2AEA2] absolute right-2.5 top-2.5 pointer-events-none" />
                        </div>

                        <!-- Zona Filter Pills -->
                        <div class="flex items-center gap-1.5 shrink-0 overflow-x-auto">
                            <button
                                type="button"
                                @click="filterDesaZona = 'all'"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                                :class="filterDesaZona === 'all'
                                    ? 'dark:bg-[#1E1E1E] bg-[#171B17] text-white'
                                    : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#F5F5F5] hover:text-[#171B17]'"
                            >
                                Semua ({{ desaList.length }})
                            </button>
                            <button
                                type="button"
                                @click="filterDesaZona = 'bahaya'"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                                :class="filterDesaZona === 'bahaya'
                                    ? 'bg-rose-500/20 text-rose-400 border border-rose-500/40'
                                    : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:text-rose-400'"
                            >
                                Bahaya
                            </button>
                            <button
                                type="button"
                                @click="filterDesaZona = 'waspada'"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                                :class="filterDesaZona === 'waspada'
                                    ? 'bg-amber-500/20 text-amber-400 border border-amber-500/40'
                                    : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:text-amber-400'"
                            >
                                Waspada
                            </button>
                            <button
                                type="button"
                                @click="filterDesaZona = 'aman'"
                                class="px-2.5 py-1 rounded-lg text-xs font-semibold cursor-pointer transition-colors"
                                :class="filterDesaZona === 'aman'
                                    ? 'dark:bg-[#063D2D] bg-[#171B17] text-white border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084]'
                                    : 'dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] hover:dark:text-[#00D084] hover:text-[#171B17]'"
                            >
                                Aman
                            </button>
                        </div>
                    </div>

                    <!-- Desa Table / List -->
                    <div class="border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl overflow-hidden dark:bg-[#111111] bg-white">
                        <div class="overflow-x-auto max-h-[380px] custom-scroll">
                            <table class="w-full text-left text-xs border-collapse">
                                <thead class="dark:bg-[#181818] bg-[#EDEFEB] border-b dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#6E776D] sticky top-0 z-10 font-mono">
                                    <tr>
                                        <th class="p-3 font-semibold">Nama Desa / Kelurahan</th>
                                        <th class="p-3 font-semibold">Kode BPS</th>
                                        <th class="p-3 font-semibold text-center">Status EWS</th>
                                        <th v-if="!isQualitativeMode" class="p-3 font-semibold text-right">Kasus PMK</th>
                                        <th v-if="!isQualitativeMode" class="p-3 font-semibold text-right">Kasus LSD</th>
                                        <th v-if="!isQualitativeMode" class="p-3 font-semibold text-right">Sapi Potong</th>
                                        <th class="p-3 font-semibold text-center">Sumber TW</th>
                                        <th class="p-3 font-semibold text-center">Aksi Peta</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y dark:divide-[#1E1E1E] divide-[#E0E4DD] dark:text-[#F5F5F5] text-[#171B17]">
                                    <tr
                                        v-for="desa in filteredDesaList"
                                        :key="desa.id"
                                        class="hover:dark:bg-[#1E1E1E] hover:bg-[#F4F5F2] transition-colors group"
                                    >
                                        <td class="p-3">
                                            <div class="font-bold dark:text-white text-[#171B17] group-hover:dark:text-[#00D084] group-hover:text-black transition-colors">
                                                {{ desa.nama }}
                                            </div>
                                            <span class="text-[10px] dark:text-[#B3B3B3] text-[#6E776D] font-mono">{{ desa.jenis }}</span>
                                        </td>
                                        <td class="p-3 font-mono text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                            {{ desa.kode_kd }}
                                        </td>
                                        <td class="p-3 text-center">
                                            <span
                                                class="px-2 py-0.5 rounded-full border text-[10px] font-semibold"
                                                :class="getDesaEwsStatus(desa).badgeClass"
                                            >
                                                {{ getDesaEwsStatus(desa).label }}
                                            </span>
                                        </td>
                                        <td v-if="!isQualitativeMode" class="p-3 text-right font-mono tabular-nums">
                                            <span :class="(desa.pmk || 0) > 0 ? 'text-rose-400 font-bold' : 'dark:text-[#B3B3B3] text-[#6E776D]'">
                                                {{ desa.pmk || 0 }}
                                            </span>
                                        </td>
                                        <td v-if="!isQualitativeMode" class="p-3 text-right font-mono tabular-nums">
                                            <span :class="(desa.lsd || 0) > 0 ? 'text-amber-400 font-bold' : 'dark:text-[#B3B3B3] text-[#6E776D]'">
                                                {{ desa.lsd || 0 }}
                                            </span>
                                        </td>
                                        <td v-if="!isQualitativeMode" class="p-3 text-right font-mono tabular-nums dark:text-[#00D084] text-[#171B17] font-bold">
                                            {{ formatDesaSapiPotong(desa) }}
                                        </td>
                                        <td class="p-3 text-center font-mono text-[11px] dark:text-[#B3B3B3] text-[#6E776D]">
                                            {{ getDesaSourceQuarterLabel(desa) }}
                                        </td>
                                        <td class="p-3 text-center">
                                            <button
                                                type="button"
                                                @click="emit('focusDesa', desa); emit('close');"
                                                class="h-7 px-2.5 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] hover:dark:bg-[#00D084] hover:bg-[#171B17] hover:text-white hover:dark:text-[#062117] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084] hover:border-[#171B17] dark:text-[#F5F5F5] text-[#171B17] text-[11px] font-semibold inline-flex items-center gap-1 transition-colors cursor-pointer shadow-xs"
                                                title="Fokuskan Peta ke Desa ini"
                                            >
                                                <ExternalLink class="w-3.5 h-3.5" />
                                                <span>Fokus</span>
                                            </button>
                                        </td>
                                    </tr>

                                    <tr v-if="filteredDesaList.length === 0">
                                        <td :colspan="isQualitativeMode ? 5 : 8" class="p-8 text-center dark:text-[#B3B3B3] text-[#6E776D]">
                                            Tidak ditemukan desa dengan kriteria pencarian "{{ searchDesaQuery }}".
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: SURVEILANS KESEHATAN HEWAN & EWS (DINAS & ADMIN ONLY) -->
                <div v-else-if="activeTab === 'surveilans' && !isQualitativeMode" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- Card Status PMK -->
                        <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 sm:p-5 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="w-8 h-8 rounded-lg bg-rose-500/10 border border-rose-500/20 flex items-center justify-center text-rose-400">
                                        <AlertTriangle class="w-4 h-4" />
                                    </div>
                                    <h4 class="font-display font-bold text-sm dark:text-white text-[#171B17]">
                                        Penyakit Mulut &amp; Kuku (PMK) — Tahun {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }}
                                    </h4>
                                </div>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-mono font-bold" :class="kecamatan.pmk > 0 ? 'bg-rose-500/20 text-rose-400 border border-rose-500/30' : 'dark:bg-emerald-500/20 dark:text-emerald-400 dark:border-emerald-500/30 bg-[#F4F5F2] text-[#171B17] border border-[#E0E4DD]'">
                                    {{ kecamatan.pmk > 0 ? `${kecamatan.pmk} Kasus Aktif` : 'Terkendali / Nol Kasus' }}
                                </span>
                            </div>
                            <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                                Pengawasan terhadap lalu lintas ternak berkuku belah (sapi, kerbau, kambing, domba, dan babi). Pemberian booster vaksinasi dilakukan terjadwal di seluruh unit peternakan rakyat.
                            </p>
                            <div class="p-3 dark:bg-[#181818] bg-white rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] text-[11px] dark:text-slate-300 text-[#444C43] space-y-1 font-mono">
                                <div class="flex justify-between">
                                    <span>Cakupan Vaksinasi:</span>
                                    <strong class="dark:text-[#00D084] text-[#171B17]">Belum Terdata</strong>
                                </div>
                                <div class="flex justify-between">
                                    <span>Isolasi Terpadu:</span>
                                    <strong class="dark:text-white text-[#171B17]">{{ kecamatan.pmk > 0 ? 'Aktif di Desa Terpapar' : 'Siaga Wilayah' }}</strong>
                                </div>
                            </div>
                        </div>

                        <!-- Card Status LSD -->
                        <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 sm:p-5 space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <div class="w-8 h-8 rounded-lg bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-400">
                                        <ShieldAlert class="w-4 h-4" />
                                    </div>
                                    <h4 class="font-display font-bold text-sm dark:text-white text-[#171B17]">
                                        Lumpy Skin Disease (LSD) — Tahun {{ kecamatan.kasus_tahun || kecamatan.tahun || '—' }}
                                    </h4>
                                </div>
                                <span class="px-2.5 py-0.5 rounded-full text-xs font-mono font-bold" :class="kecamatan.lsd > 0 ? 'bg-amber-500/20 text-amber-400 border border-amber-500/30' : 'dark:bg-emerald-500/20 dark:text-emerald-400 dark:border-emerald-500/30 bg-[#F4F5F2] text-[#171B17] border border-[#E0E4DD]'">
                                    {{ kecamatan.lsd > 0 ? `${kecamatan.lsd} Kasus Aktif` : 'Terkendali / Bebas LSD' }}
                                </span>
                            </div>
                            <p class="text-xs dark:text-[#B3B3B3] text-[#6E776D] leading-relaxed">
                                Surveilans vektor serangga penular (lalat penghisap darah, nyamuk, dan caplak). Biosecurity kandang dan desinfeksi berkala dikoordinasikan bersama medik veteriner setempat.
                            </p>
                            <div class="p-3 dark:bg-[#181818] bg-white rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] text-[11px] dark:text-slate-300 text-[#444C43] space-y-1 font-mono">
                                <div class="flex justify-between">
                                    <span>Pengendalian Vektor:</span>
                                    <strong class="dark:text-teal-400 text-[#171B17]">Spraying Desinfektan Rutin</strong>
                                </div>
                                <div class="flex justify-between">
                                    <span>Kesiagaan Obat:</span>
                                    <strong class="dark:text-white text-[#171B17]">Stok Puskeswan Aman</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- TAB 4: INTEGRITAS GEODESI & SPASIAL (ADMIN ONLY) -->
                <div v-else-if="activeTab === 'spasial' && currentRole === 'admin'" class="space-y-4">
                    <div class="dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl p-4 sm:p-5 space-y-4">
                        <div class="flex items-center gap-2">
                            <Globe class="w-4 h-4 dark:text-[#00D084] text-[#171B17]" />
                            <h4 class="font-display font-bold text-sm dark:text-white text-[#171B17]">
                                Verifikasi Geospasial &amp; Standar BIG/BPS
                            </h4>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                            <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block font-mono">Centroid Latitude:</span>
                                <span class="font-mono font-bold dark:text-[#00D084] text-[#171B17] text-sm">
                                    {{ kecamatan.lat }}
                                </span>
                            </div>
                            <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block font-mono">Centroid Longitude:</span>
                                <span class="font-mono font-bold dark:text-[#00D084] text-[#171B17] text-sm">
                                    {{ kecamatan.lng }}
                                </span>
                            </div>
                            <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block font-mono">Datum &amp; CRS:</span>
                                <span class="font-mono font-semibold dark:text-slate-200 text-[#171B17] text-xs">
                                    EPSG:4326 - WGS 84 (GeoJSON Standar Nasional)
                                </span>
                            </div>
                            <div class="dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-3 space-y-1">
                                <span class="dark:text-[#B3B3B3] text-[#6E776D] text-[11px] block font-mono">Validitas Topologi:</span>
                                <span class="font-mono font-semibold dark:text-[#00D084] text-[#171B17] text-xs flex items-center gap-1.5">
                                    <CheckCircle2 class="w-3.5 h-3.5 dark:text-[#00D084] text-[#171B17]" />
                                    {{ kecamatan.srs_id || 'EPSG:4326' }} • {{ kecamatan.last_updated ? `Sync ${kecamatan.last_updated.slice(0, 10)}` : 'BIG/BPS KUGI 2.1' }}
                                </span>
                            </div>
                        </div>

                        <div class="flex items-center justify-end gap-3 pt-2">
                            <button
                                type="button"
                                @click="emit('editRegion', kecamatan); emit('close');"
                                class="h-9 px-4 rounded-xl dark:bg-[#00D084] dark:text-[#062117] hover:dark:bg-[#00F0A0] bg-[#171B17] text-white hover:bg-[#2A312A] font-bold text-xs inline-flex items-center gap-1.5 transition-colors cursor-pointer shadow-xs"
                            >
                                <Pencil class="w-3.5 h-3.5 stroke-[2.2]" />
                                <span>Buka Form Edit Administrasi Spasial</span>
                            </button>
                        </div>
                    </div>
                </div>

            </div>

            <!-- ==================================================== -->
            <!-- MODAL FOOTER                                         -->
            <!-- ==================================================== -->
            <footer class="p-3 sm:p-4 border-t dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#FFFFFF] flex items-center justify-between gap-3 shrink-0 transition-colors">
                <div class="text-[11px] dark:text-[#B3B3B3] text-[#6E776D] font-mono hidden sm:block">
                    Ternakverse Banyumas • Sistem WebGIS Intelijen Peternakan Terpadu
                </div>
                <div class="flex items-center gap-2 w-full sm:w-auto justify-end">
                    <button
                        type="button"
                        @click="emit('close')"
                        class="h-9 px-5 rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#181818] bg-[#EDEFEB] dark:text-[#F5F5F5] text-[#171B17] hover:dark:bg-[#1E1E1E] hover:bg-[#E0E4DD] text-xs font-semibold transition-colors cursor-pointer"
                    >
                        Tutup
                    </button>
                    <button
                        v-if="canExportRegionCsv"
                        type="button"
                        @click="exportRegionCsv"
                        class="h-9 px-4 rounded-xl dark:bg-[#00D084] dark:text-[#062117] hover:dark:bg-[#00F0A0] bg-[#171B17] text-white hover:bg-[#2A312A] font-semibold text-xs inline-flex items-center gap-1.5 transition-colors cursor-pointer shadow-xs"
                    >
                        <FileSpreadsheet class="w-3.5 h-3.5" />
                        <span>Unduh CSV</span>
                    </button>
                </div>
            </footer>
        </div>
    </div>
</template>

<style scoped>
.no-scrollbar::-webkit-scrollbar {
    display: none;
}
.no-scrollbar {
    -ms-overflow-style: none;
    scrollbar-width: none;
}
.custom-scroll::-webkit-scrollbar {
    width: 5px;
    height: 5px;
}
.custom-scroll::-webkit-scrollbar-track {
    background: transparent;
}
.custom-scroll::-webkit-scrollbar-thumb {
    background: #1E1E1E;
    border-radius: 4px;
}
:root:not(.dark) .custom-scroll::-webkit-scrollbar-thumb {
    background: #E0E4DD;
}
.custom-scroll::-webkit-scrollbar-thumb:hover {
    background: #00D084;
}
</style>
