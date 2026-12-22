<script setup lang="ts">
import { ref, onMounted, watch, onUnmounted, onActivated, computed } from 'vue';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import banyumasKecamatanGeoJson from '../../data/banyumas_kecamatan_web.json';
import banyumasKabupatenGeoJson from '../../data/banyumas_kabupaten_web.json';
import {
    type EwsThresholdPolicy,
    KecamatanData,
    MetricDefinition,
    ThematicIntervalItem,
    PublicDesaItem,
    DEFAULT_5TIER_INTERVALS,
    getIntervalsByCategory,
    resolveThematicTier,
    getClassLevel,
    COLOR_CLASSES,
    CHOROPLETH_DARK_CLASSES,
    formatAngka,
    GIS_TOKENS,
} from '../../data/banyumasData';
import { BANYUMAS_DESA_LIST, getDesaByKecamatan, getDesaStatus, DesaData } from '../../data/banyumasDesaData';
import { Plus, Minus, Compass, Layers, X, Search, Crosshair, MapPin } from 'lucide-vue-next';

interface FacilityItem {
    id: string | number;
    nama?: string;
    nama_rph?: string;
    nama_puskeswan?: string;
    nama_pasar?: string;
    tipe_fasilitas?: 'RPH' | 'Puskeswan' | 'Pasar Hewan' | string;
    tipe?: string;
    jenis?: string;
    alamat?: string;
    alamat_lengkap?: string;
    status_operasional?: string;
    lat: number;
    lng: number;
    kecamatan?: string;
    nama_kecamatan?: string;
    kapasitas_potong_ekor_hari?: number;
    jenis_hewan_potong?: string;
    wilayah_binaan?: string;
    penanggung_jawab?: string;
    dokter_hewan_penanggungjawab?: string;
    nomor_kontak?: string;
    hari_pasaran?: string;
    kapasitas?: number;
    kapasitas_tampung_ekor?: number;
}

export type DesaListEntry = DesaData &
    Omit<Partial<PublicDesaItem>, 'populasi_total'> & {
        heatmap_weight?: number;
        population_pending?: boolean | Record<string, boolean>;
        population_values?: Record<string, number | null>;
    };

export type DesaPropInput = Partial<DesaData> &
    Omit<Partial<PublicDesaItem>, 'populasi_total'> & {
        id: string | number;
        kecamatan_id: string | number;
        heatmap_weight?: number;
        population_pending?: boolean | Record<string, boolean>;
        population_values?: Record<string, number | null>;
    };

const props = withDefaults(
    defineProps<{
        selectedMetric: MetricDefinition;
        quantiles: number[];
        currentRole: 'publik' | 'dinas' | 'admin';
        selectedKecamatanId?: string;
        layerStates?: Record<string, boolean>;
        mapEngine?: 'real' | 'vector';
        facilities?: FacilityItem[];
        kecamatanList?: KecamatanData[];
        desaList?: DesaPropInput[];
        ewsThresholds?: EwsThresholdPolicy;
        thematicIntervals?: ThematicIntervalItem[];
    }>(),
    {
        layerStates: () => ({}),
        mapEngine: 'real',
    }
);

const activeKecamatanList = computed<KecamatanData[]>(() =>
    props.kecamatanList ?? []
);

const hasCustomIntervals = computed(
    () => Array.isArray(props.thematicIntervals) && props.thematicIntervals.length > 0
);

const activeCategoryIntervals = computed<ThematicIntervalItem[]>(() => {
    const kat = props.selectedMetric.kategori.toLowerCase();
    const source = hasCustomIntervals.value ? props.thematicIntervals! : DEFAULT_5TIER_INTERVALS;
    return getIntervalsByCategory(source, kat);
});

function normalizeDesaCode(code?: string | null): string {
    return String(code ?? '').replace(/\./g, '').trim().toLowerCase();
}

const staticDesaGeoLookup = (() => {
    const byId = new Map<string, DesaData>();
    const byKode = new Map<string, DesaData>();
    for (const base of BANYUMAS_DESA_LIST) {
        byId.set(base.id, base);
        const normKode = normalizeDesaCode(base.kode_kd);
        if (normKode) {
            byKode.set(normKode, base);
        }
    }
    return { byId, byKode };
})();

const effectiveDesaList = computed<DesaListEntry[]>(() => {
    if (!props.desaList || props.desaList.length === 0) {
        return [];
    }

    return props.desaList.map((d) => {
        const idStr = String(d.id ?? '');
        const rawKode = d.kode_kd || d.kode_desa || idStr;
        const normKode = normalizeDesaCode(rawKode);
        const geo =
            staticDesaGeoLookup.byId.get(idStr) ??
            (normKode ? staticDesaGeoLookup.byKode.get(normKode) : undefined);

        return {
            id: idStr || geo?.id || rawKode,
            kode_kd: d.kode_kd ?? d.kode_desa ?? geo?.kode_kd ?? idStr,
            nama: d.nama ?? d.nama_desa ?? geo?.nama ?? '',
            jenis: d.jenis ?? geo?.jenis ?? 'Desa',
            kecamatan_id: String(d.kecamatan_id ?? geo?.kecamatan_id ?? ''),
            kecamatan_nama: d.kecamatan_nama ?? geo?.kecamatan_nama ?? '',
            kode_kec: d.kode_kec ?? geo?.kode_kec ?? '',
            lat: typeof d.lat === 'number' && d.lat !== 0 ? d.lat : (geo?.lat ?? 0),
            lng: typeof d.lng === 'number' && d.lng !== 0 ? d.lng : (geo?.lng ?? 0),

            ayam_potong: d.ayam_potong ?? 0,
            ayam_petelur: d.ayam_petelur ?? 0,
            kambing: d.kambing ?? 0,
            kambing_perah: d.kambing_perah ?? 0,
            domba: d.domba ?? 0,
            sapi_perah: d.sapi_perah ?? 0,
            sapi_potong: d.sapi_potong ?? 0,
            populasi_total: d.populasi_total,

            telur_ayam: d.telur_ayam ?? 0,
            daging_ayam: d.daging_ayam ?? 0,
            daging_sapi: d.daging_sapi ?? 0,
            daging_kambing: d.daging_kambing ?? 0,
            daging_domba: d.daging_domba ?? 0,
            susu_sapi: d.susu_sapi ?? 0,
            susu_kambing: d.susu_kambing ?? 0,
            susu_domba: d.susu_domba ?? 0,
            produksi_total: d.produksi_total,

            pmk: d.pmk ?? 0,
            lsd: d.lsd ?? 0,
            kasus_aktif: d.kasus_aktif,
            kasus_total: d.kasus_total,
            kasus_tahun: d.kasus_tahun,
            status_zonasi_ews: d.status_zonasi_ews,
            zona: d.zona,

            poskeswan: d.poskeswan ?? 0,
            puskeswan: d.puskeswan,
            rph: d.rph,

            is_qualitative_only: d.is_qualitative_only,
            qualitative_tiers: d.qualitative_tiers,
            category_tiers: d.category_tiers,
            luas_hmt_ha: d.luas_hmt_ha,
            heatmap_weight: d.heatmap_weight,
            population_sources: d.population_sources,
            population_pending: d.population_pending,
            population_values: d.population_values,
        };
    });
});

const effectiveDesaById = computed<Map<string, DesaListEntry>>(() => {
    const mapById = new Map<string, DesaListEntry>();
    for (const d of effectiveDesaList.value) {
        mapById.set(d.id, d);
        const normKode = normalizeDesaCode(d.kode_kd);
        if (normKode) {
            mapById.set(normKode, d);
        }
    }
    return mapById;
});

function resolveDesaById(featureId?: string | null): DesaListEntry | undefined {
    if (!featureId) return undefined;
    return (
        effectiveDesaById.value.get(featureId) ??
        effectiveDesaById.value.get(normalizeDesaCode(featureId))
    );
}

const liveFacilities = ref<FacilityItem[]>([]);

const emit = defineEmits<{
    (e: 'selectKecamatan', id: string): void;
    (e: 'selectDesa', desa: DesaData): void;
}>();

const mapContainer = ref<HTMLElement | null>(null);
let map: L.Map | null = null;
let geojsonLayer: L.GeoJSON | null = null;
let outerCountyLayer: L.GeoJSON | null = null;
let desaGeoJsonLayer: L.GeoJSON | null = null;
let heatmapLayer: L.Layer | null = null;
let facilitiesLayer: L.LayerGroup | null = null;
let transportLayer: L.TileLayer | null = null;
let diseaseMarkersLayer: L.LayerGroup | null = null;
let selectedBadgeMarker: L.Marker | null = null;
let currentTileLayer: L.TileLayer | null = null;
let currentReferenceLayer: L.TileLayer | null = null;

// Layer Desa
const showDesaLayer = ref(false);
const selectedDesaId = ref<string | null>(null);

// Pilihan Basemap: Default Satellite Imagery
const currentBasemap = ref<'satellite' | 'google_hybrid' | 'dark'>('satellite');
const showBasemapMenu = ref(false);

// Live Coordinates state
const formattedCoordinates = ref('7.4560° S  109.2150° E | EPSG:4326');
let isMouseOverMap = false;

// Dynamic Scale Bar state (Defaults to "0 5 10 15 km" at Banyumas overview)
const scaleValues = ref({
    mid1: '5',
    mid2: '10',
    total: '15 km',
});

// Floating Search Bar State
const searchQuery = ref('');
const isSearchFocused = ref(false);

function getDesaMetricValue(d: DesaData, metricId: string): number {
    if (metricId === 'populasi_total') {
        return (
            d.populasi_total ??
            ((d.sapi_potong || 0) +
                (d.sapi_perah || 0) +
                (d.kambing || 0) +
                (d.kambing_perah || 0) +
                (d.domba || 0) +
                (d.ayam_potong || 0) +
                (d.ayam_petelur || 0))
        );
    }
    if (metricId === 'kasus_total') {
        return d.kasus_aktif ?? d.kasus_total ?? ((d.pmk || 0) + (d.lsd || 0));
    }
    if (metricId === 'produksi_total') {
        return (
            d.produksi_total ??
            ((d.telur_ayam || 0) +
                (d.daging_ayam || 0) +
                (d.daging_sapi || 0) +
                (d.daging_kambing || 0) +
                (d.daging_domba || 0) +
                (d.susu_sapi || 0) +
                (d.susu_kambing || 0) +
                (d.susu_domba || 0))
        );
    }
    if (metricId === 'fasilitas_total') {
        return (d.puskeswan ?? d.poskeswan ?? 0) + (d.rph || 0);
    }
    return Number(d[metricId as keyof DesaData] || 0);
}

function getKecamatanMetricValue(kec: KecamatanData, metricId: string): number {
    if (metricId === 'populasi_total') {
        return (
            kec.populasi_total ??
            ((kec.sapi_potong || 0) +
                (kec.sapi_perah || 0) +
                (kec.kambing || 0) +
                (kec.domba || 0) +
                (kec.ayam_potong || 0) +
                (kec.ayam_petelur || 0) +
                (kec.kambing_perah || 0))
        );
    }
    if (metricId === 'kasus_total') {
        return kec.kasus_total ?? ((kec.pmk || 0) + (kec.lsd || 0));
    }
    if (metricId === 'produksi_total') {
        return (
            kec.produksi_total ??
            ((kec.telur_ayam || 0) +
                (kec.daging_ayam || 0) +
                (kec.daging_sapi || 0) +
                (kec.daging_kambing || 0) +
                (kec.daging_domba || 0) +
                (kec.susu_sapi || 0) +
                (kec.susu_kambing || 0) +
                (kec.susu_domba || 0))
        );
    }
    if (metricId === 'fasilitas_total') {
        return kec.fasilitas_total ?? ((kec.poskeswan || 0) + (kec.rph || 0));
    }
    return Number(kec[metricId as keyof KecamatanData] || 0);
}

function getDesaCountForKecamatan(kecId: string): number {
    if (Array.isArray(props.desaList) && props.desaList.length > 0) {
        const count = effectiveDesaList.value.filter((d) => String(d.kecamatan_id) === String(kecId)).length;
        if (count > 0) return count;
    }
    return getDesaByKecamatan(kecId).length;
}

const searchResults = computed(() => {
    if (!searchQuery.value.trim()) return [];
    const q = searchQuery.value.toLowerCase().trim();

    const kecResults = activeKecamatanList.value.filter(
        (k) => k.nama.toLowerCase().includes(q) || k.kode_kec.includes(q)
    ).map((k) => ({
        id: k.id,
        type: 'kecamatan' as const,
        title: `Kecamatan ${k.nama}`,
        subtitle: `Kode ${k.kode_kec} · ${getDesaCountForKecamatan(k.id)} Desa/Kelurahan`,
        lat: k.lat,
        lng: k.lng,
        kecamatanId: k.id,
        data: k,
    }));

    const desaResults = effectiveDesaList.value.filter(
        (d) => d.nama.toLowerCase().includes(q) || d.kode_kd.includes(q)
    )
        .slice(0, 10)
        .map((d) => {
            const isPub = props.currentRole === 'publik' || Boolean(d.is_qualitative_only);
            let subtitle: string;
            if (isPub) {
                subtitle = `Kec. ${d.kecamatan_nama} (${d.kode_kd})`;
            } else if (props.selectedMetric.kategori === 'Populasi') {
                const popVal = getDesaPopulationDisplayValue(d, props.selectedMetric.id);
                const pending = isDesaMetricPending(d, props.selectedMetric.id);
                if (popVal === null) {
                    subtitle = `Kec. ${d.kecamatan_nama} · — (${pending ? 'Menunggu verifikasi' : 'Belum ada data'})`;
                } else if (pending) {
                    subtitle = `Kec. ${d.kecamatan_nama} · ${formatAngka(popVal)} ${props.selectedMetric.satuan} (Menunggu verifikasi)`;
                } else {
                    subtitle = `Kec. ${d.kecamatan_nama} · ${formatAngka(popVal)} ${props.selectedMetric.satuan}`;
                }
            } else {
                subtitle = `Kec. ${d.kecamatan_nama} · ${formatAngka(getDesaMetricValue(d, props.selectedMetric.id))} ${props.selectedMetric.satuan}`;
            }
            return {
                id: d.id,
                type: 'desa' as const,
                title: `${d.jenis} ${d.nama}`,
                subtitle,
                lat: d.lat,
                lng: d.lng,
                kecamatanId: d.kecamatan_id,
                data: d,
            };
        });

    return [...kecResults, ...desaResults].slice(0, 10);
});

const basemapConfigs: Record<
    'satellite' | 'google_hybrid' | 'dark',
    { label: string; url: string; subdomains: string; referenceUrl?: string; desc: string }
> = {
    satellite: {
        label: 'Citra Satelit Asli',
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}',
        subdomains: '',
        referenceUrl:
            'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Boundaries_and_Places/MapServer/tile/{z}/{y}/{x}',
        desc: 'Citra satelit resolusi tinggi Esri World Imagery',
    },
    google_hybrid: {
        label: 'Google Satelit Hybrid',
        url: 'https://mt1.google.com/vt/lyrs=y&x={x}&y={y}&z={z}',
        subdomains: '0123',
        desc: 'Citra satelit asli resolusi tinggi + nama jalan & toponimi',
    },
    dark: {
        label: 'Vektor Gelap Esri Canvas',
        url: 'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Base/MapServer/tile/{z}/{y}/{x}',
        subdomains: '',
        referenceUrl:
            'https://server.arcgisonline.com/ArcGIS/rest/services/Canvas/World_Dark_Gray_Reference/MapServer/tile/{z}/{y}/{x}',
        desc: 'Palet gelap kontras tinggi Esri Canvas Dark Gray',
    },
};

// Map lookup data atribut berdasarkan nama kecamatan
const kecDataLookup = computed(() => {
    const mapObj = new Map<string, KecamatanData>();
    activeKecamatanList.value.forEach((k) => {
        mapObj.set(k.nama.toLowerCase(), k);
    });
    return mapObj;
});

function getMetricAliasKeys(metricId: string): string[] {
    if (metricId === 'ayam_petelur') return ['ayam_petelur', 'ayam_telur'];
    if (metricId === 'ayam_telur') return ['ayam_telur', 'ayam_petelur'];
    return [metricId];
}

const isPopulationSnapshotActive = computed(
    () =>
        props.selectedMetric.kategori === 'Populasi' &&
        activeKecamatanList.value.some(
            (k) => k.population_classes != null || k.population_values != null || k.population_pending != null
        )
);

function hasKecamatanSnapshotPopulation(kec: KecamatanData): boolean {
    return (
        props.selectedMetric.kategori === 'Populasi' &&
        (kec.population_classes != null || kec.population_values != null || kec.population_pending != null)
    );
}

function isKecamatanMetricPending(kec: KecamatanData, metricId: string): boolean {
    if (props.selectedMetric.kategori !== 'Populasi') return false;
    if (kec.population_pending?.[metricId]) return true;
    const tierKey = metricId === 'populasi_total' ? 'populasi' : metricId;
    return getCategoryTierLabel(kec, metricId, tierKey) === 'Menunggu verifikasi';
}

function getKecamatanPopulationDisplayValue(kec: KecamatanData, metricId: string): number | null {
    if (props.selectedMetric.kategori === 'Populasi' && kec.population_values != null) {
        const val = kec.population_values[metricId];
        return typeof val === 'number' ? val : null;
    }
    return getKecamatanMetricValue(kec, metricId);
}

function getKecamatanPopulationStatusText(kec: KecamatanData, metricId: string): string {
    const item = kec.population_classes?.[metricId];
    if (item?.label) return item.label;
    if (isKecamatanMetricPending(kec, metricId)) return 'Menunggu verifikasi';
    return 'Belum ada data';
}

function isDesaMetricPending(d: DesaListEntry, metricId: string): boolean {
    if (props.selectedMetric.kategori !== 'Populasi') return false;
    const pending = d.population_pending;
    if (typeof pending === 'boolean') return pending;
    if (pending && typeof pending === 'object') {
        return Boolean(pending[metricId] || (metricId === 'populasi_total' && Object.values(pending).some(Boolean)));
    }
    return false;
}

function getDesaPopulationDisplayValue(d: DesaListEntry, metricId: string): number | null {
    if (props.selectedMetric.kategori === 'Populasi' && d.population_values != null) {
        const val = d.population_values[metricId];
        return typeof val === 'number' ? val : null;
    }
    if (metricId === 'populasi_total' && (isDesaMetricPending(d, metricId) || d.populasi_total === null)) {
        return null;
    }
    if (isPopulationSnapshotActive.value && d.population_sources != null) {
        const hasSource =
            metricId === 'populasi_total'
                ? Object.keys(d.population_sources).length > 0
                : Boolean(d.population_sources[metricId === 'ayam_petelur' ? 'ayam_telur' : metricId] ?? d.population_sources[metricId]);
        if (!hasSource) return null;
    }
    return getDesaMetricValue(d, metricId);
}

function getQualitativeTier(
    source: { qualitative_tiers?: Record<string, number>; population_classes?: Record<string, ThematicIntervalItem> },
    metricId: string,
    fallbackKey?: string
): number | undefined {
    const popClass = source.population_classes?.[metricId];
    if (typeof popClass?.tier === 'number') return popClass.tier;
    const tiers = source.qualitative_tiers;
    if (!tiers) return undefined;
    for (const key of getMetricAliasKeys(metricId)) {
        if (typeof tiers[key] === 'number') return tiers[key];
    }
    if (fallbackKey && typeof tiers[fallbackKey] === 'number') {
        return tiers[fallbackKey];
    }
    return undefined;
}

function getCategoryTierLabel(
    source: { category_tiers?: Record<string, string> },
    metricId: string,
    fallbackKey?: string
): string | undefined {
    const tiers = source.category_tiers;
    if (!tiers) return undefined;
    for (const key of getMetricAliasKeys(metricId)) {
        if (tiers[key]) return tiers[key];
    }
    if (fallbackKey && tiers[fallbackKey]) {
        return tiers[fallbackKey];
    }
    return undefined;
}

// Kecamatan Peringkat 1 untuk Stiker Sorotan
const topRankKecamatan = computed(() => {
    const sorted = activeKecamatanList.value
        .filter((k) => {
            if (props.selectedMetric.kategori !== 'Populasi') return true;
            if (!hasKecamatanSnapshotPopulation(k)) return true;
            return Boolean(k.population_classes?.[props.selectedMetric.id]) && !isKecamatanMetricPending(k, props.selectedMetric.id);
        })
        .sort((a, b) => {
        const isQualitative =
            props.currentRole === 'publik' || Boolean(a.is_qualitative_only) || Boolean(b.is_qualitative_only);
        if (isQualitative) {
            const kat = props.selectedMetric.kategori.toLowerCase();
            const tierA =
                props.selectedMetric.kategori === 'Penyakit'
                    ? (getQualitativeTier(a, props.selectedMetric.id, 'penyakit') ??
                      (a.zona === 'bahaya' ? 5 : a.zona === 'waspada' ? 3 : 1))
                    : (getQualitativeTier(a, props.selectedMetric.id, kat) ?? 0);
            const tierB =
                props.selectedMetric.kategori === 'Penyakit'
                    ? (getQualitativeTier(b, props.selectedMetric.id, 'penyakit') ??
                      (b.zona === 'bahaya' ? 5 : b.zona === 'waspada' ? 3 : 1))
                    : (getQualitativeTier(b, props.selectedMetric.id, kat) ?? 0);
            if (tierB !== tierA) return tierB - tierA;
        }
        return (
            (getKecamatanPopulationDisplayValue(b, props.selectedMetric.id) ?? -1) -
            (getKecamatanPopulationDisplayValue(a, props.selectedMetric.id) ?? -1)
        );
    });
    return sorted[0];
});

const topRankValueFormatted = computed(() => {
    const top = topRankKecamatan.value;
    if (!top) return '';
    if (props.currentRole === 'publik' || top.is_qualitative_only) {
        if (hasKecamatanSnapshotPopulation(top)) {
            return getKecamatanPopulationStatusText(top, props.selectedMetric.id);
        }
        return 'Sentra Unggulan';
    }
    const val = getKecamatanPopulationDisplayValue(top, props.selectedMetric.id);
    const pending = isKecamatanMetricPending(top, props.selectedMetric.id);
    const unit = props.selectedMetric.satuan || (props.selectedMetric.kategori === 'Penyakit' ? 'kasus' : 'ekor');
    if (val === null) return pending ? 'Menunggu verifikasi' : '—';
    return pending ? `${formatAngka(val)} ${unit} (sementara)` : `${formatAngka(val)} ${unit}`;
});

function getKecamatanDataFromFeature(feature: any): KecamatanData | undefined {
    const name = feature?.properties?.kecamatan || '';
    return kecDataLookup.value.get(name.toLowerCase());
}

// Menentukan style poligon GeoJSON resmi Kecamatan
function getFeatureStyle(feature: any) {
    const kec = getKecamatanDataFromFeature(feature);
    const isSelected = Boolean(kec && props.selectedKecamatanId === kec.id);

    let fillColor: string = GIS_TOKENS.surface;
    if (kec && props.selectedMetric.kategori !== 'Penyakit') {
        if (props.selectedMetric.kategori === 'Populasi' && kec.population_classes) {
            fillColor = kec.population_classes[props.selectedMetric.id]?.color_hex ?? '#777777';
        } else if (kec.is_qualitative_only) {
            const tier =
                getQualitativeTier(kec, props.selectedMetric.id, props.selectedMetric.kategori.toLowerCase()) ??
                1;
            const matchedInterval = activeCategoryIntervals.value.find((i) => i.tier === tier);
            fillColor =
                matchedInterval?.color_hex ||
                CHOROPLETH_DARK_CLASSES[tier] ||
                COLOR_CLASSES[tier] ||
                GIS_TOKENS.primary;
        } else {
            const val = getKecamatanMetricValue(kec, props.selectedMetric.id);
            if (hasCustomIntervals.value) {
                const resolved = resolveThematicTier(val, activeCategoryIntervals.value);
                const tier = resolved?.tier ?? 1;
                fillColor =
                    resolved?.color_hex ||
                    CHOROPLETH_DARK_CLASSES[tier] ||
                    COLOR_CLASSES[tier] ||
                    GIS_TOKENS.primary;
            } else {
                const lvl = getClassLevel(val, props.quantiles);
                fillColor = CHOROPLETH_DARK_CLASSES[lvl] || COLOR_CLASSES[lvl] || GIS_TOKENS.primary;
            }
        }
    } else if (kec && props.selectedMetric.kategori === 'Penyakit') {
        if (kec.zona === 'bahaya') fillColor = '#DC625F';
        else if (kec.zona === 'waspada') fillColor = '#E8B84C';
        else fillColor = '#20B88A';
    }

    const isSatellite = currentBasemap.value === 'satellite' || currentBasemap.value === 'google_hybrid';

    // Semi-transparent choropleth fills so satellite terrain shows through subtly
    const fillOpacity =
        props.selectedMetric.kategori === 'Penyakit'
            ? 0.35
            : isSelected
              ? 0.65
              : isSatellite
                ? 0.45
                : 0.6;

    let strokeColor = isSelected ? '#00D084' : isSatellite ? 'rgba(255, 255, 255, 0.45)' : GIS_TOKENS.border;
    if (props.selectedMetric.kategori === 'Penyakit' && !isSelected && kec) {
        if (kec.zona === 'bahaya') strokeColor = '#DC625F';
        else if (kec.zona === 'waspada') strokeColor = '#E8B84C';
        else strokeColor = '#20B88A';
    }

    return {
        fillColor: fillColor,
        fillOpacity: fillOpacity,
        // Selected polygon highlighted with Electric Emerald outline (#00D084, weight 3.5)
        color: strokeColor,
        weight: isSelected ? 3.5 : 1.5,
        opacity: isSelected ? 1 : 0.85,
    };
}

function formatCoordinates(lat: number, lng: number): string {
    const latDir = lat >= 0 ? 'N' : 'S';
    const lngDir = lng >= 0 ? 'E' : 'W';
    const latStr = Math.abs(lat).toFixed(4);
    const lngStr = Math.abs(lng).toFixed(4);
    return `${latStr}° ${latDir}  ${lngStr}° ${lngDir} | EPSG:4326`;
}

function updateLiveCoordinatesFromCenter() {
    if (!map) return;
    const center = map.getCenter();
    formattedCoordinates.value = formatCoordinates(center.lat, center.lng);
}

function updateScale() {
    if (!map) return;
    const center = map.getCenter();
    const zoom = map.getZoom();

    const metersPerPixel = (156543.03392 * Math.cos((center.lat * Math.PI) / 180)) / Math.pow(2, zoom);
    const barMeters = metersPerPixel * 128;

    if (barMeters >= 1000) {
        const totalKm = Math.round(barMeters / 1000);
        const cleanTotal =
            totalKm <= 3 ? 3 : totalKm <= 6 ? 6 : totalKm <= 12 ? 10 : totalKm <= 18 ? 15 : Math.round(totalKm / 5) * 5;
        const step = cleanTotal / 3;
        scaleValues.value = {
            mid1: step.toFixed(step % 1 === 0 ? 0 : 1),
            mid2: (step * 2).toFixed((step * 2) % 1 === 0 ? 0 : 1),
            total: `${cleanTotal} km`,
        };
    } else {
        const totalM = Math.max(300, Math.round(barMeters / 100) * 100);
        const step = totalM / 3;
        scaleValues.value = {
            mid1: `${Math.round(step)}`,
            mid2: `${Math.round(step * 2)}`,
            total: `${totalM} m`,
        };
    }
}

function initMap() {
    if (!mapContainer.value) return;

    if (map) {
        try {
            map.remove();
        } catch {}
        map = null;
    }
    if ((mapContainer.value as any)._leaflet_id) {
        delete (mapContainer.value as any)._leaflet_id;
    }

    map = L.map(mapContainer.value, {
        preferCanvas: true,
        zoomControl: false,
        attributionControl: false,
        center: [-7.456, 109.215],
        zoom: 11,
        minZoom: 9,
        maxZoom: 18,
        wheelDebounceTime: 40,
        wheelPxPerZoomLevel: 80,
    });

    const initialBasemap = props.mapEngine === 'vector' ? 'dark' : 'satellite';
    applyBasemap(initialBasemap);

    updateScale();
    updateLiveCoordinatesFromCenter();

    map.on('mousemove', (e: L.LeafletMouseEvent) => {
        isMouseOverMap = true;
        formattedCoordinates.value = formatCoordinates(e.latlng.lat, e.latlng.lng);
    });

    map.on('mouseout', () => {
        isMouseOverMap = false;
        updateLiveCoordinatesFromCenter();
    });

    map.on('moveend', () => {
        if (!isMouseOverMap) {
            updateLiveCoordinatesFromCenter();
        }
        updateScale();
    });

    map.on('zoomend', () => {
        updateScale();
        syncDesaLayer();
    });

    syncOuterCountyLayer();
    syncKecamatanLayer();
    syncDesaLayer();
    syncDiseaseMarkers();
    syncHeatmapLayer();
    syncFacilitiesLayer();
    syncTransportLayer();
    syncSelectedBadge();
}

function applyBasemap(type: 'satellite' | 'google_hybrid' | 'dark') {
    if (!map) return;
    currentBasemap.value = type;

    if (currentTileLayer) {
        map.removeLayer(currentTileLayer);
        currentTileLayer = null;
    }
    if (currentReferenceLayer) {
        map.removeLayer(currentReferenceLayer);
        currentReferenceLayer = null;
    }

    const cfg = basemapConfigs[type];
    currentTileLayer = L.tileLayer(cfg.url, {
        maxZoom: 20,
        subdomains: cfg.subdomains,
    }).addTo(map);

    if (cfg.referenceUrl) {
        currentReferenceLayer = L.tileLayer(cfg.referenceUrl, {
            maxZoom: 20,
            opacity: 0.9,
        }).addTo(map);
    }

    showBasemapMenu.value = false;

    if (geojsonLayer) {
        geojsonLayer.setStyle(getFeatureStyle);
    }
}

// 1. Layer Batas Kabupaten Terluar (Prop layerStates.batasKabupaten)
function syncOuterCountyLayer() {
    if (!map) return;
    const isVisible = props.layerStates?.batasKabupaten !== false;

    if (isVisible) {
        if (!outerCountyLayer) {
            outerCountyLayer = L.geoJSON(banyumasKabupatenGeoJson as any, {
                style: {
                    fill: false,
                    color: '#39D6C0',
                    weight: 2.5,
                    opacity: 0.9,
                    dashArray: '4, 4',
                },
                interactive: false,
            });
        }
        if (!map.hasLayer(outerCountyLayer)) {
            outerCountyLayer.addTo(map);
        }
    } else {
        if (outerCountyLayer && map.hasLayer(outerCountyLayer)) {
            map.removeLayer(outerCountyLayer);
        }
    }
}

function escapeHtml(str: unknown): string {
    if (str === null || str === undefined) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

// 2. Layer 27 Kecamatan Resmi (Prop layerStates.batasKecamatan)
function syncKecamatanLayer() {
    if (!map) return;
    const isVisible = props.layerStates?.batasKecamatan !== false;

    if (isVisible) {
        if (!geojsonLayer) {
            renderOfficialGeoJson();
        } else if (!map.hasLayer(geojsonLayer)) {
            geojsonLayer.addTo(map);
        }
        if (geojsonLayer) {
            geojsonLayer.setStyle(getFeatureStyle);
        }
    } else {
        if (geojsonLayer && map.hasLayer(geojsonLayer)) {
            map.removeLayer(geojsonLayer);
        }
    }
}

function renderOfficialGeoJson() {
    if (!map) return;

    if (geojsonLayer) {
        map.removeLayer(geojsonLayer);
    }

    geojsonLayer = L.geoJSON(banyumasKecamatanGeoJson as any, {
        style: getFeatureStyle,
        onEachFeature: (feature, layer) => {
            const kec = getKecamatanDataFromFeature(feature);
            if (!kec) return;

            const metricVal = getKecamatanMetricValue(kec, props.selectedMetric.id);
            const desaCount = getDesaCountForKecamatan(kec.id);
            const kasusTahun = kec.kasus_tahun || kec.tahun || '—';
            const zonaLabel = kec.zona === 'bahaya' ? 'Bahaya' : kec.zona === 'waspada' ? 'Waspada' : 'Aman';
            const zonaClass =
                kec.zona === 'bahaya'
                    ? 'tv-tooltip-status--bahaya'
                    : kec.zona === 'waspada'
                      ? 'tv-tooltip-status--waspada'
                      : 'tv-tooltip-status--aman';
            const isDiseaseMetric = props.selectedMetric.kategori === 'Penyakit';
            const isPub = props.currentRole === 'publik' || Boolean(kec.is_qualitative_only);
            const hasPopSnap = hasKecamatanSnapshotPopulation(kec);
            const popPending = isKecamatanMetricPending(kec, props.selectedMetric.id);
            const popVal = hasPopSnap ? getKecamatanPopulationDisplayValue(kec, props.selectedMetric.id) : metricVal;
            const popStatus = hasPopSnap ? escapeHtml(getKecamatanPopulationStatusText(kec, props.selectedMetric.id)) : '';

            let valText: string;
            if (isPub) {
                if (isDiseaseMetric) {
                    valText = `<div class="tv-tooltip-status ${zonaClass}">● Status Zona Penyakit (Tahun ${kasusTahun}): ${zonaLabel}</div><div class="tv-tooltip-sub">${desaCount} Desa / Kelurahan</div>`;
                } else if (hasPopSnap) {
                    valText = `<div class="tv-tooltip-accent">${popStatus}</div><div class="tv-tooltip-sub">${desaCount} Desa / Kelurahan</div><div class="tv-tooltip-year ${zonaClass}">Status Zona Penyakit (Tahun ${kasusTahun}): ${zonaLabel}</div>`;
                } else {
                    valText = `<div class="tv-tooltip-accent">${desaCount} Desa / Kelurahan</div><div class="tv-tooltip-year ${zonaClass}">Status Zona Penyakit (Tahun ${kasusTahun}): ${zonaLabel}</div>`;
                }
            } else if (isDiseaseMetric) {
                valText = `<div class="tv-tooltip-accent">${formatAngka(Number(metricVal))} ${escapeHtml(props.selectedMetric.satuan)} <span class="tv-tooltip-sub">(${desaCount} Desa)</span></div><div class="tv-tooltip-status ${zonaClass}">● Status Zona Penyakit (Tahun ${kasusTahun}): ${zonaLabel}</div>`;
            } else if (hasPopSnap && popVal === null) {
                valText = `<div class="tv-tooltip-accent">— <span class="tv-tooltip-sub">(${desaCount} Desa)</span></div><div class="tv-tooltip-year ${popPending ? 'tv-tooltip-status--waspada' : ''}">${popPending ? 'Menunggu verifikasi' : 'Belum ada data'}</div>`;
            } else if (hasPopSnap && popPending) {
                valText = `<div class="tv-tooltip-accent">${formatAngka(Number(popVal))} ${escapeHtml(props.selectedMetric.satuan)} <span class="tv-tooltip-sub">(${desaCount} Desa)</span></div><div class="tv-tooltip-year tv-tooltip-status--waspada">Total sementara · Menunggu verifikasi</div>`;
            } else {
                valText = `<div class="tv-tooltip-accent">${formatAngka(Number(popVal))} ${escapeHtml(props.selectedMetric.satuan)} <span class="tv-tooltip-sub">(${desaCount} Desa)</span></div>`;
            }

            layer.bindTooltip(
                `
                <div class="tv-tooltip-box">
                    <div class="tv-tooltip-title">${escapeHtml(kec.nama)}</div>
                    ${valText}
                </div>
            `,
                {
                    permanent: false,
                    direction: 'center',
                    className: 'custom-leaflet-tooltip',
                }
            );

            layer.on('mouseover', () => {
                if (props.selectedKecamatanId !== kec.id) {
                    (layer as L.Path).setStyle({ weight: 3, color: '#39D6C0' });
                }
            });

            layer.on('mouseout', () => {
                if (props.selectedKecamatanId !== kec.id) {
                    (layer as L.Path).setStyle(getFeatureStyle(feature));
                }
            });

            layer.on('click', () => {
                focusKecamatan(kec);
            });
        },
    }).addTo(map);
}

let cachedDesaGeoJson: any = null;
async function getDesaGeoJson() {
    if (!cachedDesaGeoJson) {
        const mod = await import('../../data/banyumas_desa_web.json');
        cachedDesaGeoJson = mod.default || mod;
    }
    return cachedDesaGeoJson;
}

// 3. Layer Batas & Data 331 Desa/Kelurahan (Prop layerStates.batasDesa)
async function syncDesaLayer() {
    if (!map) return;

    const hasSelectedKecamatan = Boolean(props.selectedKecamatanId);
    const isExplicitlyDisabled = props.layerStates?.batasDesa === false;
    const isExplicitlyEnabled = props.layerStates?.batasDesa === true;
    const shouldShow =
        hasSelectedKecamatan ||
        isExplicitlyEnabled ||
        (!isExplicitlyDisabled && showDesaLayer.value);

    if (!shouldShow) {
        if (desaGeoJsonLayer && map.hasLayer(desaGeoJsonLayer)) {
            map.removeLayer(desaGeoJsonLayer);
        }
        desaGeoJsonLayer = null;
        return;
    }

    await renderDesaGeoJson();
}

function getDesaPolygonStyle(featureId?: string, isSelected = false, activeKec?: string) {
    if (isSelected) {
        return {
            fillColor: '#39D6C0',
            color: '#00D084',
            weight: 3.5,
            fillOpacity: 0.55,
            dashArray: undefined,
            opacity: 0.95,
        };
    }
    const d = resolveDesaById(featureId);
    if (!d) return { fillOpacity: 0, color: '#94A3B8', weight: 1 };
    const status = getDesaStatus(d, props.ewsThresholds);
    if (status === 'bahaya') {
        return {
            fillColor: '#DC625F',
            color: '#DC625F',
            weight: activeKec ? 2.2 : 1.5,
            fillOpacity: activeKec ? 0.35 : 0.2,
            dashArray: '3, 4',
            opacity: 0.95,
        };
    }
    if (status === 'waspada') {
        return {
            fillColor: '#E8B84C',
            color: '#E8B84C',
            weight: activeKec ? 2.0 : 1.4,
            fillOpacity: activeKec ? 0.35 : 0.2,
            dashArray: '3, 4',
            opacity: 0.95,
        };
    }
    return {
        fillColor: '#20B88A',
        color: '#20B88A',
        weight: activeKec ? 1.8 : 1.2,
        fillOpacity: activeKec ? 0.22 : 0.12,
        dashArray: '3, 4',
        opacity: 0.95,
    };
}

async function renderDesaGeoJson() {
    if (!map) return;

    const desaGeoData = await getDesaGeoJson();
    if (!map) return;

    const hasSelectedKecamatan = Boolean(props.selectedKecamatanId);
    const isExplicitlyDisabled = props.layerStates?.batasDesa === false;
    const isExplicitlyEnabled = props.layerStates?.batasDesa === true;
    const shouldShow =
        hasSelectedKecamatan ||
        isExplicitlyEnabled ||
        (!isExplicitlyDisabled && showDesaLayer.value);
    if (!shouldShow) return;

    if (desaGeoJsonLayer) {
        map.removeLayer(desaGeoJsonLayer);
        desaGeoJsonLayer = null;
    }

    const activeKec = props.selectedKecamatanId;
    const currentZoom = map.getZoom();

    const filterFn = (feature: any) => {
        if (activeKec) {
            return feature.properties.kecamatan_id === activeKec;
        }
        return currentZoom >= 12 || showDesaLayer.value || props.layerStates?.batasDesa === true;
    };

    desaGeoJsonLayer = L.geoJSON(desaGeoData as any, {
        filter: filterFn,
        style: (feature) => {
            const isSelectedDesa = selectedDesaId.value === feature?.properties?.id;
            return getDesaPolygonStyle(feature?.properties?.id, isSelectedDesa, activeKec);
        },
        onEachFeature: (feature, layer) => {
            const d = resolveDesaById(feature.properties.id);
            if (!d) return;

            const status = getDesaStatus(d, props.ewsThresholds);
            const parentKec = kecDataLookup.value.get(d.kecamatan_nama.toLowerCase());
            const kasusTahun = d.kasus_tahun || parentKec?.kasus_tahun || parentKec?.tahun || '—';
            const activeCases = d.kasus_aktif ?? d.kasus_total ?? ((d.pmk || 0) + (d.lsd || 0));
            const statusClass =
                status === 'bahaya'
                    ? 'tv-tooltip-status--bahaya'
                    : status === 'waspada'
                      ? 'tv-tooltip-status--waspada'
                      : 'tv-tooltip-status--aman';
            const isDesaQualitative = props.currentRole === 'publik' || Boolean(d.is_qualitative_only);
            const desaPending = isDesaMetricPending(d, props.selectedMetric.id);
            const desaPopVal = isDesaQualitative
                ? null
                : props.selectedMetric.kategori === 'Populasi'
                  ? getDesaPopulationDisplayValue(d, props.selectedMetric.id)
                  : getDesaMetricValue(d, props.selectedMetric.id);
            let desaDetailText: string;
            if (isDesaQualitative) {
                desaDetailText = `Wilayah ${escapeHtml(d.jenis)} · Kec. ${escapeHtml(d.kecamatan_nama)}`;
            } else if (props.selectedMetric.kategori === 'Populasi' && desaPopVal === null) {
                desaDetailText = `— · ${desaPending ? 'Menunggu verifikasi' : 'Belum ada data'}`;
            } else if (props.selectedMetric.kategori === 'Populasi' && desaPending) {
                desaDetailText = `${formatAngka(Number(desaPopVal))} ${escapeHtml(props.selectedMetric.satuan)} · Menunggu verifikasi`;
            } else {
                desaDetailText = `${formatAngka(Number(desaPopVal))} ${escapeHtml(props.selectedMetric.satuan)}`;
            }
            const desaStatusText = isDesaQualitative
                ? `● Status Zona Penyakit (Tahun ${kasusTahun}): ${status.toUpperCase()}`
                : `● Status Zona Penyakit (Tahun ${kasusTahun}): ${status.toUpperCase()} (${activeCases} Aktif · ${d.pmk || 0} PMK, ${d.lsd || 0} LSD)`;

            layer.bindTooltip(
                `
                <div class="tv-desa-tooltip-box">
                    <div class="tv-desa-title">${escapeHtml(d.jenis)} ${escapeHtml(d.nama)}</div>
                    <div class="tv-desa-sub">Kec. ${escapeHtml(d.kecamatan_nama)} (${escapeHtml(d.kode_kd)})</div>
                    <div class="tv-desa-status ${statusClass}">${desaStatusText}</div>
                    <div class="tv-desa-metric">${desaDetailText}</div>
                </div>
            `,
                {
                    permanent: false,
                    direction: 'center',
                    className: 'custom-desa-tooltip',
                }
            );

            layer.on('mouseover', () => {
                if (selectedDesaId.value !== d.id) {
                    (layer as L.Path).setStyle({
                        weight: 2.8,
                        color: '#39D6C0',
                        fillOpacity: 0.4,
                    });
                }
            });

            layer.on('mouseout', () => {
                if (selectedDesaId.value !== d.id) {
                    (layer as L.Path).setStyle(getDesaPolygonStyle(d.id, false, activeKec));
                }
            });

            layer.on('click', () => {
                selectedDesaId.value = d.id;
                if (props.selectedKecamatanId !== d.kecamatan_id) {
                    emit('selectKecamatan', d.kecamatan_id);
                }
                emit('selectDesa', d);
                map?.flyTo([d.lat, d.lng], 13.5, { animate: true, duration: 0.6 });
            });
        },
    }).addTo(map);
}

// 4. Heatmap Populasi Layer (Vivid 4-tier thermal neon gradient)
const HEATMAP_CONFIG = {
    radius: 26,
    blur: 18,
    maxZoom: 14,
    gradient: {
        0.2: '#00D084', // Emerald (Densitas Rendah)
        0.5: '#F59E0B', // Amber (Densitas Sedang)
        0.75: '#FF7A45', // Coral / Oranye (Densitas Tinggi)
        1.0: '#EF4444', // Crimson Red (Densitas Sangat Tinggi / Sentra Utama)
    },
};

function createHeatCanvasLayer(points: Array<[number, number, number]>, options: typeof HEATMAP_CONFIG): L.Layer {
    const canvas = document.createElement('canvas');
    canvas.className = 'leaflet-heatmap-layer';
    canvas.style.position = 'absolute';
    canvas.style.pointerEvents = 'none';
    canvas.style.zIndex = '250';

    let mapInstance: L.Map | null = null;

    // 1. Create 256-pixel gradient Lookup Table (LUT)
    const lutCanvas = document.createElement('canvas');
    lutCanvas.width = 1;
    lutCanvas.height = 256;
    const lutCtx = lutCanvas.getContext('2d');
    let lutData: Uint8ClampedArray | null = null;
    if (lutCtx) {
        const grad = lutCtx.createLinearGradient(0, 0, 0, 256);
        for (const stopKey in options.gradient) {
            grad.addColorStop(parseFloat(stopKey), options.gradient[stopKey as unknown as keyof typeof options.gradient]);
        }
        lutCtx.fillStyle = grad;
        lutCtx.fillRect(0, 0, 1, 256);
        lutData = lutCtx.getImageData(0, 0, 1, 256).data;
    }

    // 2. Pre-render circular radial brush for smooth continuous canopy
    const brushCanvas = document.createElement('canvas');
    const r = options.radius;
    const blur = options.blur;
    const r2 = r + blur;
    brushCanvas.width = brushCanvas.height = r2 * 2;
    const brushCtx = brushCanvas.getContext('2d');
    if (brushCtx) {
        const radGrad = brushCtx.createRadialGradient(r2, r2, Math.max(0, r - blur), r2, r2, r2);
        radGrad.addColorStop(0, 'rgba(0,0,0,1)');
        radGrad.addColorStop(1, 'rgba(0,0,0,0)');
        brushCtx.fillStyle = radGrad;
        brushCtx.fillRect(0, 0, r2 * 2, r2 * 2);
    }

    function render() {
        if (!mapInstance || !lutData) return;
        const size = mapInstance.getSize();
        if (size.x <= 0 || size.y <= 0) return;

        canvas.width = size.x;
        canvas.height = size.y;

        const topLeft = mapInstance.containerPointToLayerPoint([0, 0]);
        L.DomUtil.setPosition(canvas, topLeft);

        const ctx = canvas.getContext('2d');
        if (!ctx) return;
        ctx.clearRect(0, 0, size.x, size.y);

        // Render point stamps to alpha channel
        for (const [lat, lng, val] of points) {
            const p = mapInstance.latLngToContainerPoint([lat, lng]);
            if (p.x < -r2 || p.x > size.x + r2 || p.y < -r2 || p.y > size.y + r2) continue;
            ctx.globalAlpha = Math.min(Math.max(val, 0.05), 1.0);
            ctx.drawImage(brushCanvas, p.x - r2, p.y - r2);
        }

        // Apply thermal color palette from gradient LUT
        try {
            const imgData = ctx.getImageData(0, 0, size.x, size.y);
            const data = imgData.data;
            for (let i = 0; i < data.length; i += 4) {
                const alpha = data[i + 3];
                if (alpha > 0) {
                    const offset = alpha * 4;
                    data[i] = lutData[offset];         // R
                    data[i + 1] = lutData[offset + 1]; // G
                    data[i + 2] = lutData[offset + 2]; // B
                    data[i + 3] = Math.min(235, Math.round(alpha * 0.9)); // Luminous neon alpha
                }
            }
            ctx.putImageData(imgData, 0, 0);
        } catch {
            // DOM / Canvas fallback
        }
    }

    const CustomLayer = L.Layer.extend({
        onAdd(m: L.Map) {
            mapInstance = m;
            const pane = m.getPanes().overlayPane;
            pane.appendChild(canvas);
            m.on('moveend zoomend resize', render);
            render();
            return this;
        },
        onRemove(m: L.Map) {
            if (canvas.parentNode) {
                canvas.parentNode.removeChild(canvas);
            }
            m.off('moveend zoomend resize', render);
            mapInstance = null;
            return this;
        },
    });

    return new (CustomLayer as any)();
}

function syncHeatmapLayer() {
    if (!map) return;
    const isEnabled = Boolean(props.layerStates?.heatmapPopulasi);

    if (heatmapLayer) {
        map.removeLayer(heatmapLayer);
        heatmapLayer = null;
    }

    if (isEnabled && props.selectedMetric.kategori === 'Populasi') {
        const points: Array<[number, number, number]> = [];
        const isPublicQualitative =
            props.currentRole === 'publik' ||
            activeKecamatanList.value.some((k) => k.is_qualitative_only);

        // 1. Data point per kecamatan
        if (isPublicQualitative) {
            activeKecamatanList.value.forEach((kec) => {
                if (isKecamatanMetricPending(kec, props.selectedMetric.id)) return;
                if (hasKecamatanSnapshotPopulation(kec) && !kec.population_classes?.[props.selectedMetric.id]) return;
                const tier = getQualitativeTier(kec, props.selectedMetric.id, 'populasi') ?? 0;
                if (tier > 0) {
                    const weight = Math.min(1.0, Math.max(0.2, tier / 5));
                    points.push([kec.lat, kec.lng, weight]);
                }
            });
        } else {
            const validKecVals = activeKecamatanList.value
                .filter((k) => !isKecamatanMetricPending(k, props.selectedMetric.id))
                .map((k) => getKecamatanPopulationDisplayValue(k, props.selectedMetric.id))
                .filter((v): v is number => typeof v === 'number' && v > 0);
            const maxKecVal = validKecVals.length > 0 ? Math.max(...validKecVals, 1) : 1;
            activeKecamatanList.value.forEach((kec) => {
                if (isKecamatanMetricPending(kec, props.selectedMetric.id)) return;
                const val = getKecamatanPopulationDisplayValue(kec, props.selectedMetric.id);
                if (val !== null && val > 0) {
                    const ratio = val / maxKecVal;
                    points.push([kec.lat, kec.lng, Math.min(1.0, Math.max(0.2, ratio))]);
                }
            });
        }

        // 2. Data point per desa untuk kanopi termal yang halus dan rapat
        if (isPublicQualitative) {
            effectiveDesaList.value.forEach((desa) => {
                if (!desa.lat || !desa.lng) return;
                if (isDesaMetricPending(desa, props.selectedMetric.id)) return;
                if (typeof desa.heatmap_weight === 'number' && desa.heatmap_weight <= 0) return;
                let weight = 0;
                if (typeof desa.heatmap_weight === 'number' && desa.heatmap_weight > 0) {
                    weight = desa.heatmap_weight;
                } else {
                    if (isPopulationSnapshotActive.value && desa.population_sources != null) {
                        const key = props.selectedMetric.id === 'ayam_petelur' ? 'ayam_telur' : props.selectedMetric.id;
                        const hasSource =
                            props.selectedMetric.id === 'populasi_total'
                                ? Object.keys(desa.population_sources).length > 0
                                : Boolean(desa.population_sources[key] ?? desa.population_sources[props.selectedMetric.id]);
                        if (!hasSource) return;
                    }
                    const tier = getQualitativeTier(desa, props.selectedMetric.id, 'populasi') ?? 0;
                    if (tier > 0) {
                        weight = tier / 5;
                    }
                }
                if (weight > 0) {
                    points.push([desa.lat, desa.lng, Math.min(1.0, Math.max(0.15, weight))]);
                }
            });
        } else {
            const validDesaVals = effectiveDesaList.value
                .filter((d) => !isDesaMetricPending(d, props.selectedMetric.id))
                .map((d) => getDesaPopulationDisplayValue(d, props.selectedMetric.id))
                .filter((v): v is number => typeof v === 'number' && v > 0);
            const maxDesaVal = validDesaVals.length > 0 ? Math.max(...validDesaVals, 1) : 1;
            effectiveDesaList.value.forEach((desa) => {
                if (!desa.lat || !desa.lng) return;
                if (isDesaMetricPending(desa, props.selectedMetric.id)) return;
                const val = getDesaPopulationDisplayValue(desa, props.selectedMetric.id);
                if (val !== null && val > 0) {
                    const ratio = val / maxDesaVal;
                    points.push([desa.lat, desa.lng, Math.min(1.0, Math.max(0.15, ratio))]);
                }
            });
        }

        if (points.length > 0) {
            if (typeof (L as any).heatLayer === 'function') {
                heatmapLayer = (L as any).heatLayer(points, HEATMAP_CONFIG).addTo(map);
            } else {
                heatmapLayer = createHeatCanvasLayer(points, HEATMAP_CONFIG).addTo(map);
            }
        }
    }
}

// Fasilitas dari portal atau endpoint publik.
async function loadPublicFacilities(): Promise<void> {
    if (props.facilities !== undefined) return;
    try {
        const res = await fetch('/api/v1/public/rph', {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) return;
        const payload = (await res.json().catch(() => null)) as
            | {
                  features?: Array<{
                      geometry?: { coordinates?: [number, number] };
                      properties?: Record<string, any>;
                  }>;
                  data?: Array<Record<string, any>>;
              }
            | Array<Record<string, any>>
            | null;

        let parsed: FacilityItem[] = [];
        if (payload && !Array.isArray(payload) && Array.isArray(payload.features)) {
            parsed = payload.features
                .map((feat, idx) => {
                    const p = feat.properties ?? {};
                    const coords = feat.geometry?.coordinates;
                    const lng = Number(coords?.[0] ?? p.lng ?? p.longitude);
                    const lat = Number(coords?.[1] ?? p.lat ?? p.latitude);
                    return {
                        ...p,
                        id: p.id ?? `FAC-${idx + 1}`,
                        nama: p.nama ?? p.nama_rph ?? p.nama_puskeswan ?? p.nama_pasar,
                        alamat: p.alamat_lengkap ?? p.alamat,
                        alamat_lengkap: p.alamat_lengkap ?? p.alamat,
                        lat,
                        lng,
                    } as FacilityItem;
                })
                .filter((f) => Number.isFinite(f.lat) && Number.isFinite(f.lng));
        } else {
            const rows = Array.isArray(payload) ? payload : Array.isArray(payload?.data) ? payload.data : [];
            parsed = rows
                .map((row, idx) => {
                    const lat = Number(row.lat ?? row.latitude);
                    const lng = Number(row.lng ?? row.longitude);
                    return {
                        ...row,
                        id: row.id ?? `FAC-${idx + 1}`,
                        nama: row.nama ?? row.nama_rph ?? row.nama_puskeswan ?? row.nama_pasar,
                        alamat: row.alamat_lengkap ?? row.alamat,
                        alamat_lengkap: row.alamat_lengkap ?? row.alamat,
                        lat,
                        lng,
                    } as FacilityItem;
                })
                .filter((f) => Number.isFinite(f.lat) && Number.isFinite(f.lng));
        }

        if (parsed.length > 0) {
            liveFacilities.value = parsed;
            syncFacilitiesLayer();
        }
    } catch {
        // Jangan menampilkan titik fasilitas tanpa data dari API.
    }
}

function resolveFacilityType(f: any): 'RPH' | 'Puskeswan' | 'Pasar Hewan' {
    const raw = String(
        f.tipe_fasilitas ||
        f.tipe ||
        f.jenis ||
        f.nama ||
        f.nama_rph ||
        f.nama_puskeswan ||
        f.nama_pasar ||
        ''
    ).toLowerCase();

    if (raw.includes('rph') || raw.includes('potong')) return 'RPH';
    if (raw.includes('puskeswan') || raw.includes('poskeswan')) return 'Puskeswan';
    if (raw.includes('pasar')) return 'Pasar Hewan';
    return 'Puskeswan';
}

function createFacilityIcon(type: 'RPH' | 'Puskeswan' | 'Pasar Hewan'): L.DivIcon {
    if (type === 'RPH') {
        return L.divIcon({
            className: 'facility-marker-rph',
            html: `
                <div style="background:rgba(27,14,18,0.95);border:1.5px solid #EF4444;border-radius:10px;padding:3px 8px;display:inline-flex;align-items:center;gap:5px;box-shadow:0 4px 14px rgba(239,68,68,0.45);backdrop-filter:blur(8px);white-space:nowrap;cursor:pointer;">
                    <span style="display:flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:6px;background:rgba(239,68,68,0.2);color:#EF4444;">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M6 18h12"/>
                            <path d="M3 22h18"/>
                            <path d="M19 10l-7-7-7 7v11h14V10z"/>
                            <path d="M12 10v4"/>
                            <path d="M10 12h4"/>
                        </svg>
                    </span>
                    <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:11px;font-weight:700;color:#FCA5A5;letter-spacing:0.02em;">RPH</span>
                </div>
            `,
            iconSize: [68, 28],
            iconAnchor: [34, 14],
        });
    }

    if (type === 'Puskeswan') {
        return L.divIcon({
            className: 'facility-marker-puskeswan',
            html: `
                <div style="background:rgba(8,28,22,0.95);border:1.5px solid #00D084;border-radius:10px;padding:3px 8px;display:inline-flex;align-items:center;gap:5px;box-shadow:0 4px 14px rgba(0,208,132,0.45);backdrop-filter:blur(8px);white-space:nowrap;cursor:pointer;">
                    <span style="display:flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:6px;background:rgba(0,208,132,0.2);color:#00D084;">
                        <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 4v16"/>
                            <path d="M4 12h16"/>
                        </svg>
                    </span>
                    <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:11px;font-weight:700;color:#6EE7B7;letter-spacing:0.02em;">Puskeswan</span>
                </div>
            `,
            iconSize: [100, 28],
            iconAnchor: [50, 14],
        });
    }

    // Pasar Hewan
    return L.divIcon({
        className: 'facility-marker-pasar',
        html: `
            <div style="background:rgba(31,22,8,0.95);border:1.5px solid #F59E0B;border-radius:10px;padding:3px 8px;display:inline-flex;align-items:center;gap:5px;box-shadow:0 4px 14px rgba(245,158,11,0.45);backdrop-filter:blur(8px);white-space:nowrap;cursor:pointer;">
                <span style="display:flex;align-items:center;justify-content:center;width:18px;height:18px;border-radius:6px;background:rgba(245,158,11,0.2);color:#F59E0B;">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/>
                        <path d="M3 6h18"/>
                        <path d="M16 10a4 4 0 0 1-8 0"/>
                    </svg>
                </span>
                <span style="font-family:'Plus Jakarta Sans',sans-serif;font-size:11px;font-weight:700;color:#FCD34D;letter-spacing:0.02em;">Pasar Hewan</span>
            </div>
        `,
        iconSize: [110, 28],
        iconAnchor: [55, 14],
    });
}

function buildFacilityPopupHtml(f: any): string {
    const type = resolveFacilityType(f);
    const rawNama = f.nama || f.nama_rph || f.nama_puskeswan || f.nama_pasar || f.id || 'Fasilitas Peternakan';
    const rawAlamat = f.alamat_lengkap || f.alamat || 'Kabupaten Banyumas';
    const nama = escapeHtml(rawNama);
    const alamat = escapeHtml(rawAlamat);
    const status = escapeHtml(f.status_operasional || 'Status belum tersedia');

    const typeBadgeClass =
        type === 'RPH'
            ? 'tv-fac-badge--rph'
            : type === 'Pasar Hewan'
              ? 'tv-fac-badge--pasar'
              : 'tv-fac-badge--puskeswan';
    let extraFieldsHtml = '';

    if (type === 'RPH') {
        const kap = escapeHtml(f.kapasitas_potong_ekor_hari ?? '-');
        const jenis = escapeHtml(f.jenis_hewan_potong ?? 'Sapi, Kerbau, Kambing');
        const kapHtml =
            props.currentRole !== 'publik'
                ? `<div class="tv-facility-popup-meta">Kapasitas Potong: <strong class="tv-facility-popup-val">${kap} ekor/hari</strong></div>`
                : '';
        extraFieldsHtml = `
            <div class="tv-facility-popup-divider">
                ${kapHtml}
                <div class="tv-facility-popup-meta">Jenis Hewan: <strong class="tv-facility-popup-val">${jenis}</strong></div>
            </div>
        `;
    } else if (type === 'Puskeswan') {
        const binaan = escapeHtml(f.wilayah_binaan ?? 'Banyumas Raya');
        const kontak = escapeHtml(f.nomor_kontak ?? f.penanggung_jawab ?? f.dokter_hewan_penanggungjawab ?? '-');
        const kontakHtml =
            props.currentRole !== 'publik'
                ? `<div class="tv-facility-popup-meta">Penanggung Jawab / Kontak: <strong class="tv-facility-popup-val">${kontak}</strong></div>`
                : '';
        extraFieldsHtml = `
            <div class="tv-facility-popup-divider">
                <div class="tv-facility-popup-meta">Wilayah Binaan: <strong class="tv-facility-popup-val">${binaan}</strong></div>
                ${kontakHtml}
            </div>
        `;
    } else if (type === 'Pasar Hewan') {
        const pasaran = escapeHtml(f.hari_pasaran ?? '-');
        const kap = escapeHtml(f.kapasitas ?? f.kapasitas_tampung_ekor ?? '-');
        const kapHtml =
            props.currentRole !== 'publik'
                ? `<div class="tv-facility-popup-meta">Kapasitas: <strong class="tv-facility-popup-val">${kap} ekor</strong></div>`
                : '';
        extraFieldsHtml = `
            <div class="tv-facility-popup-divider">
                <div class="tv-facility-popup-meta">Hari Pasaran: <strong class="tv-facility-popup-val">${pasaran}</strong></div>
                ${kapHtml}
            </div>
        `;
    }

    return `
        <div class="tv-facility-popup-card">
            <div class="tv-facility-popup-head">
                <span class="tv-fac-badge ${typeBadgeClass}">
                    ${type}
                </span>
                <span class="tv-fac-status">
                    <span class="tv-fac-status-dot"></span>
                    ${status}
                </span>
            </div>
            <div class="tv-facility-popup-title">
                ${nama}
            </div>
            <div class="tv-facility-popup-addr">
                ${alamat}
            </div>
            ${extraFieldsHtml}
        </div>
    `;
}

// 5. Fasilitas Peternakan Layer (Support sub-filters & fallback to all if fasilitasPeternakan is true)
function syncFacilitiesLayer() {
    if (!map) return;

    if (!props.layerStates?.fasilitasPeternakan) {
        if (facilitiesLayer && map) {
            map.removeLayer(facilitiesLayer);
            facilitiesLayer = null;
        }
        return;
    }

    if (facilitiesLayer) {
        map.removeLayer(facilitiesLayer);
        facilitiesLayer = null;
    }

    const filterRph = props.layerStates?.fasilitasRph;
    const filterPuskeswan = props.layerStates?.fasilitasPuskeswan;
    const filterPasar = props.layerStates?.fasilitasPasarHewan;

    const isRphActive = filterRph !== undefined ? Boolean(filterRph) : true;
    const isPuskeswanActive = filterPuskeswan !== undefined ? Boolean(filterPuskeswan) : true;
    const isPasarActive = filterPasar !== undefined ? Boolean(filterPasar) : true;

    if (!isRphActive && !isPuskeswanActive && !isPasarActive) {
        return;
    }

    const markers: L.Layer[] = [];
    const facilitySource = props.facilities ?? liveFacilities.value;

    facilitySource.forEach((f) => {
        const type = resolveFacilityType(f);

        if (type === 'RPH' && !isRphActive) return;
        if (type === 'Puskeswan' && !isPuskeswanActive) return;
        if (type === 'Pasar Hewan' && !isPasarActive) return;

        const icon = createFacilityIcon(type);
        const marker = L.marker([f.lat, f.lng], { icon });

        // Bind interactive detailed popup
        marker.bindPopup(buildFacilityPopupHtml(f), {
            className: 'custom-facility-popup',
            maxWidth: 320,
        });

        const displayName = f.nama || f.nama_rph || f.nama_puskeswan || f.nama_pasar || 'Fasilitas';
        const facTypeClass =
            type === 'RPH'
                ? 'tv-fac-type--rph'
                : type === 'Pasar Hewan'
                  ? 'tv-fac-type--pasar'
                  : 'tv-fac-type--puskeswan';

        // Hover tooltip for quick identity
        marker.bindTooltip(
            `
            <div class="tv-tooltip-box">
                <div class="tv-tooltip-title">${escapeHtml(displayName)}</div>
                <div class="tv-tooltip-sub ${facTypeClass}">${type} · ${escapeHtml(f.status_operasional || 'Status belum tersedia')}</div>
            </div>
            `,
            { className: 'custom-leaflet-tooltip', offset: [0, -10] }
        );

        markers.push(marker);
    });

    facilitiesLayer = L.layerGroup(markers).addTo(map);
}

// 6. Jalur Transportasi Layer (Prop layerStates.jalurTransportasi)
function syncTransportLayer() {
    if (!map) return;
    const isEnabled = Boolean(props.layerStates?.jalurTransportasi);

    if (transportLayer) {
        map.removeLayer(transportLayer);
        transportLayer = null;
    }

    if (isEnabled) {
        transportLayer = L.tileLayer(
            'https://server.arcgisonline.com/ArcGIS/rest/services/Reference/World_Transportation/MapServer/tile/{z}/{y}/{x}',
            {
                maxZoom: 19,
                opacity: 0.85,
            }
        ).addTo(map);
    }
}

// 7. Kasus Penyakit Markers (PMK / LSD)
function syncDiseaseMarkers() {
    if (!map) return;

    if (diseaseMarkersLayer) {
        map.removeLayer(diseaseMarkersLayer);
        diseaseMarkersLayer = null;
    }

    if (props.selectedMetric.kategori === 'Penyakit') {
        const markers: L.Layer[] = [];

        activeKecamatanList.value.forEach((kec) => {
            const count =
                props.selectedMetric.id === 'pmk'
                    ? kec.pmk
                    : props.selectedMetric.id === 'lsd'
                      ? kec.lsd
                      : getKecamatanMetricValue(kec, 'kasus_total');
            const kasusTahun = kec.kasus_tahun || kec.tahun || '—';
            const zonaLabel = kec.zona === 'bahaya' ? 'Bahaya' : kec.zona === 'waspada' ? 'Waspada' : 'Aman';
            const isPublic = props.currentRole === 'publik' || Boolean(kec.is_qualitative_only);
            const shouldPlot = isPublic ? kec.zona !== 'aman' : count > 0;
            if (shouldPlot) {
                const radius = isPublic ? 12 : Math.min(8 + Math.sqrt(count) * 6, 26);

                if (props.selectedMetric.id === 'lsd') {
                    const icon = L.divIcon({
                        className: 'lsd-diamond-marker',
                        html: `<div style="width:${radius * 1.8}px;height:${radius * 1.8}px;background:#DC625F;opacity:0.85;border:2px solid #F5F5F5;transform:rotate(45deg);"></div>`,
                        iconSize: [radius * 1.8, radius * 1.8],
                        iconAnchor: [radius * 0.9, radius * 0.9],
                    });
                    const marker = L.marker([kec.lat, kec.lng], { icon });
                    const lsdLabel = isPublic ? `Status Zona LSD: ${zonaLabel}` : `${count} kasus LSD`;
                    marker.bindTooltip(
                        `<div class="tv-tooltip-box"><div class="tv-tooltip-title">${escapeHtml(kec.nama)}</div><div class="tv-tooltip-status tv-tooltip-status--bahaya">${lsdLabel}</div><div class="tv-tooltip-year">Status Zona Tahun ${kasusTahun}</div></div>`,
                        { className: 'custom-leaflet-tooltip' }
                    );
                    marker.on('click', () => focusKecamatan(kec));
                    markers.push(marker);
                } else if (props.selectedMetric.id === 'pmk') {
                    const circle = L.circleMarker([kec.lat, kec.lng], {
                        radius: radius,
                        fillColor: '#DC625F',
                        fillOpacity: 0.85,
                        color: '#F5F5F5',
                        weight: 2,
                    });
                    const pmkLabel = isPublic ? `Status Zona PMK: ${zonaLabel}` : `${count} kasus PMK`;
                    circle.bindTooltip(
                        `<div class="tv-tooltip-box"><div class="tv-tooltip-title">${escapeHtml(kec.nama)}</div><div class="tv-tooltip-status tv-tooltip-status--bahaya">${pmkLabel}</div><div class="tv-tooltip-year">Status Zona Tahun ${kasusTahun}</div></div>`,
                        { className: 'custom-leaflet-tooltip' }
                    );
                    circle.on('click', () => focusKecamatan(kec));
                    markers.push(circle);
                } else {
                    const circle = L.circleMarker([kec.lat, kec.lng], {
                        radius: radius,
                        fillColor: '#DC625F',
                        fillOpacity: 0.85,
                        color: '#F5F5F5',
                        weight: 2,
                    });
                    const totalLabel = isPublic
                        ? `Status Zona Penyakit: ${zonaLabel}`
                        : `${count} total kasus (${kec.pmk || 0} PMK, ${kec.lsd || 0} LSD)`;
                    circle.bindTooltip(
                        `<div class="tv-tooltip-box"><div class="tv-tooltip-title">${escapeHtml(kec.nama)}</div><div class="tv-tooltip-status tv-tooltip-status--bahaya">${totalLabel}</div><div class="tv-tooltip-year">Status Zona Tahun ${kasusTahun}</div></div>`,
                        { className: 'custom-leaflet-tooltip' }
                    );
                    circle.on('click', () => focusKecamatan(kec));
                    markers.push(circle);
                }
            }
        });

        diseaseMarkersLayer = L.layerGroup(markers).addTo(map);
    }
}

// 8. Tooltip / Floating label over selected polygon: theme-aware badge with region name + value
function syncSelectedBadge() {
    if (!map) return;

    if (selectedBadgeMarker) {
        map.removeLayer(selectedBadgeMarker);
        selectedBadgeMarker = null;
    }

    if (!props.selectedKecamatanId) return;

    const kec = activeKecamatanList.value.find((k) => k.id === props.selectedKecamatanId);
    if (!kec) return;

    const metricVal = getKecamatanMetricValue(kec, props.selectedMetric.id);
    const isPublic = props.currentRole === 'publik' || Boolean(kec.is_qualitative_only);
    const kasusTahun = kec.kasus_tahun || kec.tahun || '—';

    let displayVal: string;
    const hasPopSnap = hasKecamatanSnapshotPopulation(kec);
    const popPending = isKecamatanMetricPending(kec, props.selectedMetric.id);
    if (isPublic) {
        if (props.selectedMetric.kategori === 'Penyakit') {
            const zonaLabel = kec.zona === 'bahaya' ? 'Bahaya' : kec.zona === 'waspada' ? 'Waspada' : 'Aman';
            displayVal = `Status Zona: ${zonaLabel} (Tahun ${kasusTahun})`;
        } else if (hasPopSnap) {
            displayVal = getKecamatanPopulationStatusText(kec, props.selectedMetric.id);
        } else {
            const kat = props.selectedMetric.kategori.toLowerCase();
            const tierLabel = getCategoryTierLabel(kec, props.selectedMetric.id, kat);
            if (tierLabel) {
                displayVal = tierLabel;
            } else {
                const tierNum = getQualitativeTier(kec, props.selectedMetric.id, kat);
                const matched = tierNum ? activeCategoryIntervals.value.find((i) => i.tier === tierNum) : undefined;
                if (matched?.label) {
                    displayVal = matched.label;
                } else {
                    const lvl = tierNum ?? getClassLevel(metricVal, props.quantiles);
                    const labels = [
                        'Kategori Sangat Rendah',
                        'Kategori Rendah',
                        'Kategori Sedang',
                        'Kategori Tinggi',
                        'Sentra Unggulan',
                    ];
                    displayVal = labels[lvl - 1] || 'Terdata';
                }
            }
        }
    } else {
        const unit = props.selectedMetric.satuan || (props.selectedMetric.kategori === 'Penyakit' ? 'kasus' : 'ekor');
        if (hasPopSnap) {
            const popVal = getKecamatanPopulationDisplayValue(kec, props.selectedMetric.id);
            if (popVal === null) {
                displayVal = popPending ? 'Menunggu verifikasi' : '— · Belum ada data';
            } else if (popPending) {
                displayVal = `${formatAngka(popVal)} ${unit} (sementara)`;
            } else {
                displayVal = `${formatAngka(popVal)} ${unit}`;
            }
        } else {
            const valFormatted = formatAngka(metricVal);
            displayVal =
                props.selectedMetric.kategori === 'Penyakit'
                    ? `${valFormatted} ${unit} (Tahun ${kasusTahun})`
                    : `${valFormatted} ${unit}`;
        }
    }

    const isDisease = props.selectedMetric.kategori === 'Penyakit';
    const markerTone =
        isDisease && kec.zona === 'bahaya'
            ? 'bahaya'
            : isDisease && kec.zona === 'waspada'
                ? 'waspada'
                : 'default';
    const pinColor =
        markerTone === 'bahaya'
            ? '#DC625F'
            : markerTone === 'waspada'
                ? '#F59E0B'
                : '#00D084';

    const html = `
        <div class="tv-selected-marker tv-selected-marker--${markerTone}">
            <div class="tv-selected-badge">
                <span class="tv-selected-badge-title">${escapeHtml(kec.nama)}</span>
                <span class="tv-selected-badge-sep" aria-hidden="true"></span>
                <span class="tv-selected-badge-val" style="font-family:${isPublic ? "'Inter',sans-serif" : 'monospace'};">${escapeHtml(displayVal)}</span>
            </div>
            <svg class="tv-selected-pin" width="28" height="34" viewBox="0 0 28 34" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M14 1.5C7.09644 1.5 1.5 7.09644 1.5 14C1.5 22.75 14 32.5 14 32.5C14 32.5 26.5 22.75 26.5 14C26.5 7.09644 20.9036 1.5 14 1.5Z" fill="${pinColor}" stroke="#FFFFFF" stroke-width="2" stroke-linejoin="round"/>
                <circle cx="14" cy="13.5" r="4.25" fill="#0F1412" stroke="#FFFFFF" stroke-width="1.5"/>
            </svg>
        </div>
    `;

    const badgeIcon = L.divIcon({
        className: 'selected-polygon-badge-icon',
        html: html,
        iconSize: [0, 0],
        iconAnchor: [0, 0],
    });

    selectedBadgeMarker = L.marker([kec.lat, kec.lng], {
        icon: badgeIcon,
        interactive: false,
        zIndexOffset: 1000,
    }).addTo(map);
}

function focusKecamatan(kec: KecamatanData) {
    selectedDesaId.value = null;
    emit('selectKecamatan', kec.id);
    map?.flyTo([kec.lat, kec.lng], 12.5, { animate: true, duration: 0.8 });
    searchQuery.value = '';
    isSearchFocused.value = false;
}

function focusDesa(desa: DesaData) {
    selectedDesaId.value = desa.id;
    if (props.selectedKecamatanId !== desa.kecamatan_id) {
        emit('selectKecamatan', desa.kecamatan_id);
    }
    map?.flyTo([desa.lat, desa.lng], 13.5, { animate: true, duration: 0.8 });
}

function handleSelectSearchResult(item: any) {
    emit('selectKecamatan', item.kecamatanId);
    if (item.type === 'desa') {
        selectedDesaId.value = item.id;
        emit('selectDesa', item.data);
        map?.flyTo([item.lat, item.lng], 13.5, { animate: true, duration: 0.8 });
    } else {
        selectedDesaId.value = null;
        map?.flyTo([item.lat, item.lng], 12.5, { animate: true, duration: 0.8 });
    }
    searchQuery.value = '';
    isSearchFocused.value = false;
}

function zoomIn() {
    map?.zoomIn();
}

function zoomOut() {
    map?.zoomOut();
}

function recenter() {
    selectedDesaId.value = null;
    map?.flyTo([-7.456, 109.215], 11, { animate: true, duration: 0.8 });
}

defineExpose({
    focusDesa,
    recenter,
    focusKecamatan,
    invalidateSize: () => map?.invalidateSize(),
});

type SyncTask = 'choropleth' | 'layers' | 'facilities' | 'desa';
const dirtySyncTasks = new Set<SyncTask>();
let syncRafId: number | null = null;
let isUnmounted = false;

function flushDirtySyncTasks() {
    syncRafId = null;
    if (isUnmounted) {
        dirtySyncTasks.clear();
        return;
    }

    const tasks = Array.from(dirtySyncTasks);
    dirtySyncTasks.clear();

    if (tasks.includes('choropleth')) {
        if (props.layerStates?.batasKecamatan !== false && map) {
            renderOfficialGeoJson();
        }
        syncDesaLayer();
        syncDiseaseMarkers();
        syncHeatmapLayer();
        syncFacilitiesLayer();
        syncSelectedBadge();
    }

    if (tasks.includes('layers')) {
        syncOuterCountyLayer();
        syncKecamatanLayer();
        if (!tasks.includes('choropleth')) {
            syncDesaLayer();
            syncHeatmapLayer();
            syncFacilitiesLayer();
        }
        syncTransportLayer();
    }

    if (tasks.includes('facilities') && !tasks.includes('choropleth') && !tasks.includes('layers')) {
        syncFacilitiesLayer();
    }

    if (tasks.includes('desa') && !tasks.includes('choropleth') && !tasks.includes('layers')) {
        syncDesaLayer();
        syncHeatmapLayer();
    }
}

function scheduleSyncTask(task: SyncTask) {
    if (isUnmounted) return;
    dirtySyncTasks.add(task);
    if (syncRafId !== null) return;

    if (typeof requestAnimationFrame === 'function') {
        syncRafId = requestAnimationFrame(() => {
            flushDirtySyncTasks();
        });
    } else {
        syncRafId = -1;
        Promise.resolve().then(() => {
            flushDirtySyncTasks();
        });
    }
}

// Watch props (shallow/signature getters coalesced via rAF)
watch(
    () => {
        const metricId = props.selectedMetric.id;
        const kecSig = activeKecamatanList.value
            .map((k) => {
                const popClass = k.population_classes?.[metricId];
                const popClassSig = popClass
                    ? `${popClass.tier}:${popClass.color_hex ?? ''}:${popClass.label ?? ''}:${popClass.min_value ?? ''}:${popClass.max_value ?? ''}`
                    : k.population_classes != null
                      ? 'none'
                      : '';
                const popPendingSig = k.population_pending?.[metricId] ? '1' : '0';
                const popValSig = k.population_values != null ? String(k.population_values[metricId] ?? 'null') : '';
                return `${k.id}:${getKecamatanMetricValue(k, metricId)}:${k.zona ?? ''}:${k.kasus_tahun ?? k.tahun ?? ''}:${k.pmk ?? ''}:${k.lsd ?? ''}:${getQualitativeTier(k, metricId) ?? ''}:${popClassSig}:${popPendingSig}:${popValSig}`;
            })
            .join('|');
        const intervalSig = (props.thematicIntervals ?? [])
            .map((i) => `${i.kategori}:${i.tier}:${i.min_value}:${i.max_value ?? ''}:${i.color_hex}`)
            .join(',');
        return `${metricId}:${props.selectedMetric.kategori}:${props.selectedMetric.satuan}|${props.quantiles.join(',')}|${props.currentRole}|${activeKecamatanList.value.length}|${kecSig}|${intervalSig}`;
    },
    () => scheduleSyncTask('choropleth')
);

watch(
    () => {
        const metricId = props.selectedMetric.id;
        return effectiveDesaList.value
            .map((d) => {
                const desaPendingSig =
                    typeof d.population_pending === 'boolean'
                        ? d.population_pending ? '1' : '0'
                        : d.population_pending?.[metricId] ? '1' : '0';
                const desaValSig = d.population_values != null ? String(d.population_values[metricId] ?? 'null') : '';
                const desaSrcSig = d.population_sources ? Object.entries(d.population_sources).map(([k, v]) => `${k}=${v}`).join(',') : '';
                return `${d.id}:${getDesaMetricValue(d, metricId)}:${d.populasi_total ?? ''}:${d.produksi_total ?? ''}:${d.kasus_aktif ?? ''}:${d.kasus_total ?? ''}:${d.kasus_tahun ?? ''}:${d.pmk}:${d.lsd}:${d.zona ?? d.status_zonasi_ews ?? ''}:${d.heatmap_weight ?? ''}:${getQualitativeTier(d, metricId) ?? ''}:${desaPendingSig}:${desaValSig}:${desaSrcSig}`;
            })
            .join('|');
    },
    () => scheduleSyncTask('desa')
);

watch(
    () => props.selectedKecamatanId,
    (newId) => {
        if (geojsonLayer) {
            geojsonLayer.setStyle(getFeatureStyle);
        }
        syncDesaLayer();
        syncSelectedBadge();

        if (newId && map) {
            const target = activeKecamatanList.value.find((k) => k.id === newId);
            if (target) {
                map.flyTo([target.lat, target.lng], 12.5, { animate: true, duration: 0.8 });
            }
        }
    }
);

watch(
    () =>
        Object.entries(props.layerStates ?? {})
            .sort(([a], [b]) => a.localeCompare(b))
            .map(([k, v]) => `${k}:${v ? 1 : 0}`)
            .join('|'),
    () => scheduleSyncTask('layers')
);

watch(
    () => {
        const list = props.facilities ?? [];
        return `${list.length}|${list
            .map((f) =>
                [
                    f.id,
                    f.lat,
                    f.lng,
                    f.status_operasional ?? '',
                    f.tipe_fasilitas ?? f.tipe ?? f.jenis ?? '',
                    f.nama ?? f.nama_rph ?? f.nama_puskeswan ?? f.nama_pasar ?? '',
                    f.alamat_lengkap ?? f.alamat ?? '',
                    f.kapasitas_potong_ekor_hari ?? '',
                    f.kapasitas ?? f.kapasitas_tampung_ekor ?? '',
                    f.jenis_hewan_potong ?? '',
                    f.wilayah_binaan ?? '',
                    f.nomor_kontak ?? '',
                    f.penanggung_jawab ?? f.dokter_hewan_penanggungjawab ?? '',
                    f.hari_pasaran ?? '',
                ].join(':')
            )
            .join('|')}`;
    },
    () => scheduleSyncTask('facilities')
);

watch(
    () => props.mapEngine,
    (engine) => {
        if (engine === 'vector') {
            applyBasemap('dark');
        } else {
            applyBasemap('satellite');
        }
    }
);

watch(selectedDesaId, () => {
    if (desaGeoJsonLayer) {
        desaGeoJsonLayer.setStyle((feature: any) => {
            const isSelectedDesa = selectedDesaId.value === feature?.properties?.id;
            return getDesaPolygonStyle(feature?.properties?.id, isSelectedDesa, props.selectedKecamatanId);
        });
    }
});

onMounted(() => {
    initMap();
    void loadPublicFacilities();
});

onActivated(() => {
    map?.invalidateSize();
});

onUnmounted(() => {
    isUnmounted = true;
    dirtySyncTasks.clear();
    if (syncRafId !== null && syncRafId !== -1 && typeof cancelAnimationFrame === 'function') {
        cancelAnimationFrame(syncRafId);
    }
    syncRafId = null;
    if (map) {
        try {
            map.remove();
        } catch {}
        map = null;
    }
    if (mapContainer.value && (mapContainer.value as any)._leaflet_id) {
        delete (mapContainer.value as any)._leaflet_id;
    }
});
</script>

<template>
    <!-- Map Canvas Container: fills 100% of container, dark geospatial command center styling -->
    <div
        class="relative w-full h-full min-h-0 flex-1 dark:bg-[#090909] bg-[#F7F9F6] border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-2xl overflow-hidden select-none flex flex-col font-sans shadow-2xl"
    >
        <!-- Leaflet Map Canvas (100% full bleed) -->
        <div ref="mapContainer" class="w-full h-full absolute inset-0 z-0"></div>

        <!-- 1. FLOATING TOP-LEFT SEARCH BAR -->
        <div class="absolute top-3 left-3 right-3 sm:top-4 sm:left-4 sm:right-auto sm:w-72 xl:w-96 z-20">
            <div class="relative">
                <div
                    class="h-11 sm:h-10 dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] focus-within:border-[#00D084] rounded-xl px-3.5 flex items-center gap-2.5 shadow-tv-floating transition-colors"
                >
                    <Search class="w-4 h-4 text-[#00D084] shrink-0" />
                    <input
                        v-model="searchQuery"
                        @focus="isSearchFocused = true"
                        type="text"
                        placeholder="Cari kecamatan / desa di Banyumas..."
                        class="bg-transparent text-xs dark:text-[#F5F5F5] text-[#171B17] w-full outline-none placeholder:text-[#8A948E]"
                    />
                    <button
                        v-if="searchQuery"
                        type="button"
                        @click="searchQuery = ''"
                        class="text-[#8A948E] hover:text-[#00D084] cursor-pointer transition-colors"
                        aria-label="Hapus Pencarian"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- Autocomplete Dropdown List for 27 Kecamatan & 331 Desa -->
                <div
                    v-if="isSearchFocused && searchResults.length > 0"
                    class="absolute top-12 sm:top-11 left-0 right-0 dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] rounded-xl p-1.5 shadow-tv-floating z-30 space-y-1 max-h-72 overflow-y-auto"
                >
                    <div
                        v-for="res in searchResults"
                        :key="res.id"
                        @click="handleSelectSearchResult(res)"
                        class="px-3 py-2 rounded-lg dark:hover:bg-[#181E1B] hover:bg-[#F0F4F1] cursor-pointer flex items-center justify-between text-xs transition-colors"
                    >
                        <div class="flex items-center gap-2 min-w-0 pr-2">
                            <MapPin
                                class="w-3.5 h-3.5 shrink-0"
                                :class="res.type === 'desa' ? 'text-[#39D6C0]' : 'text-[#00D084]'"
                            />
                            <div class="truncate">
                                <span class="font-semibold dark:text-[#F5F5F5] text-[#171B17]">{{ res.title }}</span>
                                <div class="text-xs dark:text-[#B8C0BC] text-[#5F675D] truncate tabular-nums">{{ res.subtitle }}</div>
                            </div>
                        </div>
                        <span
                            class="text-xs px-1.5 py-0.5 rounded font-mono tabular-nums shrink-0"
                            :class="
                                res.type === 'desa'
                                    ? 'bg-[#123D43] text-[#39D6C0] border border-[#39D6C0]/30'
                                    : 'dark:bg-[#063D2D] bg-[#E8F8F0] text-[#00D084] border border-[#00D084]/40'
                            "
                        >
                            {{ res.type === 'desa' ? 'Desa' : 'Kec' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- MOBILE COORDINATES CHIP (< 640px, right below Search Bar) -->
        <div
            class="flex sm:hidden absolute top-[64px] left-3 z-20 items-center gap-1.5 dark:bg-[#111513]/95 bg-white/95 border dark:border-[#242D28] border-[#E0E4DD] px-2.5 h-8 rounded-lg shadow-tv-floating text-[11px] font-mono tabular-nums dark:text-[#F5F5F5] text-[#171B17] select-none max-w-[calc(100%-1.5rem)] truncate"
            title="Koordinat Geospasial Aktif (WGS84)"
        >
            <Compass class="w-3 h-3 text-[#00D084] shrink-0" />
            <span class="truncate">{{ formattedCoordinates }}</span>
        </div>

        <!-- FLOATING TOP-RIGHT BADGE SOROTAN (Simetris Sumbu Horizontal & Vertikal) -->
        <div v-if="topRankKecamatan" class="absolute top-4 right-4 z-20 hidden md:flex items-center h-10">
            <button
                type="button"
                @click="focusKecamatan(topRankKecamatan)"
                class="h-10 max-w-[205px] xl:max-w-none inline-flex items-center justify-center gap-2 px-3.5 rounded-xl border font-semibold text-xs shadow-tv-floating transition-colors select-none cursor-pointer tabular-nums focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                :class="
                    selectedMetric.kategori === 'Penyakit'
                        ? 'bg-[#141A18] border-[#F2B84B]/50 text-[#F2B84B] hover:border-[#F2B84B]'
                        : 'bg-[#111513] border-[#242D28] hover:border-[#00D084] text-[#00D084]'
                "
                :title="`Klik untuk pusatkan peta ke Kecamatan ${topRankKecamatan.nama}`"
            >
                <span
                    class="w-2 h-2 rounded-full shrink-0"
                    :class="selectedMetric.kategori === 'Penyakit' ? 'bg-[#F2B84B]' : 'bg-[#00D084]'"
                ></span>
                <span class="leading-none tracking-normal truncate">
                    {{ selectedMetric.kategori === 'Penyakit' ? 'Zona Terkritis: ' : 'Terbanyak: ' }}
                    <span class="font-bold text-[#F5F5F5]">{{ topRankKecamatan.nama }}</span>
                    <span class="font-mono tabular-nums text-[#B8C0BC]"> ({{ topRankValueFormatted }})</span>
                </span>
            </button>
        </div>

        <!-- 2. UNIFIED FLOATING BOTTOM HUD STRIP (Scale Bar + Basemap Picker + Desktop Coordinates) -->
        <div
            class="absolute bottom-3 left-3 right-3 sm:bottom-4 sm:left-4 sm:right-[88px] flex flex-wrap items-end justify-between gap-2 pointer-events-none"
            :class="showBasemapMenu ? 'z-50' : 'z-20'"
        >
            <!-- Left Group: Scale Bar & Basemap Picker -->
            <div class="flex items-center gap-2 pointer-events-auto">
                <!-- Scale Bar Container -->
                <div
                    class="hidden sm:flex items-center gap-2.5 dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] px-3.5 py-2 rounded-xl shadow-tv-floating select-none h-10"
                    title="Skala Geospasial WebGIS Banyumas"
                >
                    <div class="flex flex-col gap-1">
                        <div
                            class="flex justify-between w-24 lg:w-28 xl:w-32 text-xs font-mono tabular-nums dark:text-[#B8C0BC] text-[#5F675D] leading-none px-0.5"
                        >
                            <span>0</span>
                            <span>{{ scaleValues.mid1 }}</span>
                            <span>{{ scaleValues.mid2 }}</span>
                            <span>{{ scaleValues.total }}</span>
                        </div>
                        <!-- Crisp Notched Scale Bar Graphic with Ticks -->
                        <div class="relative w-24 lg:w-28 xl:w-32 h-2 flex items-center">
                            <div class="w-full h-1.5 dark:bg-[#090909] bg-[#E0E4DD] border dark:border-[#242D28] border-[#CCD2C8] rounded-[2px] flex overflow-hidden">
                                <div class="w-1/3 h-full bg-[#00D084]"></div>
                                <div class="w-1/3 h-full dark:bg-[#090909] bg-[#E0E4DD] border-x dark:border-[#242D28] border-[#CCD2C8]"></div>
                                <div class="w-1/3 h-full bg-[#00D084]"></div>
                            </div>
                            <div class="absolute inset-0 flex justify-between pointer-events-none -top-0.5">
                                <div class="w-[1.5px] h-3 bg-[#00D084]"></div>
                                <div class="w-[1px] h-3 bg-[#00D084]/70"></div>
                                <div class="w-[1px] h-3 bg-[#00D084]/70"></div>
                                <div class="w-[1.5px] h-3 bg-[#00D084]"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Quick Basemap Style Picker -->
                <div class="relative">
                    <button
                        type="button"
                        @click="showBasemapMenu = !showBasemapMenu"
                        class="w-11 h-11 sm:w-auto sm:h-10 sm:px-3.5 justify-center dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] hover:border-[#00D084] dark:text-[#F5F5F5] text-[#171B17] rounded-xl text-xs font-semibold flex items-center gap-2 shadow-tv-floating dark:hover:bg-[#181E1B] hover:bg-[#F0F4F1] transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        title="Ganti Jenis Basemap Peta"
                        aria-label="Ganti Jenis Basemap Peta"
                    >
                        <Layers class="w-3.5 h-3.5 text-[#00D084] shrink-0" />
                        <span class="hidden sm:inline">{{ basemapConfigs[currentBasemap].label }}</span>
                    </button>

                    <!-- Basemap Choices Popover -->
                    <div
                        v-if="showBasemapMenu"
                        class="absolute bottom-[52px] sm:bottom-12 left-0 w-64 max-w-[calc(100vw-2rem)] dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] rounded-xl p-2 shadow-tv-floating z-50 space-y-1"
                    >
                        <div class="text-xs font-semibold dark:text-[#8A948E] text-[#5F675D] px-2 py-1 uppercase tracking-wider">
                            Pilihan Basemap:
                        </div>
                        <button
                            v-for="(cfg, key) in basemapConfigs"
                            :key="key"
                            type="button"
                            @click="applyBasemap(key as any)"
                            class="w-full text-left p-2.5 rounded-lg flex flex-col transition-colors cursor-pointer"
                            :class="
                                currentBasemap === key
                                    ? 'dark:bg-[#16241E] bg-[#E8F8F0] border border-[#00D084]'
                                    : 'dark:hover:bg-[#181E1B] hover:bg-[#F0F4F1] border border-transparent'
                            "
                        >
                            <div class="flex items-center justify-between">
                                <span
                                    class="text-xs font-semibold"
                                    :class="currentBasemap === key ? 'text-[#00D084]' : 'dark:text-[#F5F5F5] text-[#171B17]'"
                                >
                                    {{ cfg.label }}
                                </span>
                                <span v-if="currentBasemap === key" class="w-2 h-2 rounded-full bg-[#00D084]"></span>
                            </div>
                            <span class="text-xs dark:text-[#B8C0BC] text-[#5F675D] leading-tight mt-0.5">{{ cfg.desc }}</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Right Group: Desktop/Tablet Coordinates Chip (clears bottom-6 right-6 FAB via parent sm:right-[88px]) -->
            <div
                class="hidden sm:flex items-center gap-2 pointer-events-auto dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] px-3.5 h-10 rounded-xl shadow-tv-floating text-xs font-mono tabular-nums dark:text-[#F5F5F5] text-[#171B17] select-none"
                title="Koordinat Geospasial Aktif (WGS84)"
            >
                <Compass class="w-3.5 h-3.5 text-[#00D084] shrink-0" />
                <span>{{ formattedCoordinates }}</span>
            </div>
        </div>

        <!-- 3. FLOATING BOTTOM-RIGHT ZOOM & RECENTER CONTROLS (clears VETA teaser bubble) -->
        <div class="absolute bottom-[184px] right-3 sm:bottom-[180px] sm:right-4 z-20 flex flex-col gap-2">
            <!-- Recenter Button -->
            <button
                type="button"
                @click="recenter"
                class="w-11 h-11 sm:w-10 sm:h-10 rounded-xl dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] hover:border-[#00D084] dark:text-[#F5F5F5] text-[#171B17] flex items-center justify-center shadow-tv-floating transition-colors hover:text-[#00D084] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                title="Pusatkan Peta ke Banyumas"
                aria-label="Pusatkan Peta ke Kabupaten Banyumas"
            >
                <Crosshair class="w-4 h-4 stroke-[2]" />
            </button>

            <!-- Compact Plus (+) & Minus (-) Zoom Control Group -->
            <div
                class="flex flex-col dark:bg-[#111513] bg-white border dark:border-[#242D28] border-[#E0E4DD] rounded-xl overflow-hidden shadow-tv-floating divide-y dark:divide-[#242D28] divide-[#E0E4DD]"
            >
                <button
                    type="button"
                    @click="zoomIn"
                    class="w-11 h-11 sm:w-10 sm:h-10 flex items-center justify-center dark:text-[#F5F5F5] text-[#171B17] dark:hover:bg-[#181E1B] hover:bg-[#F0F4F1] hover:text-[#00D084] transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#00D084]"
                    title="Perbesar (Zoom In)"
                    aria-label="Perbesar Peta"
                >
                    <Plus class="w-4 h-4 stroke-[2]" />
                </button>
                <button
                    type="button"
                    @click="zoomOut"
                    class="w-11 h-11 sm:w-10 sm:h-10 flex items-center justify-center dark:text-[#F5F5F5] text-[#171B17] dark:hover:bg-[#181E1B] hover:bg-[#F0F4F1] hover:text-[#00D084] transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[#00D084]"
                    title="Perkecil (Zoom Out)"
                    aria-label="Perkecil Peta"
                >
                    <Minus class="w-4 h-4 stroke-[2]" />
                </button>
            </div>
        </div>
    </div>
</template>

<style>
/* Leaflet Tooltips matching Forest Intelligence Dark & Light GIS (High-Contrast WCAG AA) */
.custom-leaflet-tooltip {
    background-color: rgba(15, 20, 18, 0.96) !important;
    color: #F8FAFC !important;
    border: 1.5px solid #00D084 !important;
    border-radius: 10px !important;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.55) !important;
    padding: 6px 10px !important;
    backdrop-filter: blur(8px);
}
.custom-leaflet-tooltip::before {
    display: none !important;
}

:root:not(.dark) .custom-leaflet-tooltip {
    background-color: rgba(255, 255, 255, 0.97) !important;
    color: #111827 !important;
    border: 1.5px solid #CBD5E1 !important;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.24), 0 0 0 1px rgba(255, 255, 255, 0.85) !important;
}

.custom-desa-tooltip {
    background-color: rgba(15, 20, 18, 0.96) !important;
    color: #F8FAFC !important;
    border: 1.5px solid #00D084 !important;
    border-radius: 10px !important;
    box-shadow: 0 8px 24px rgba(0, 0, 0, 0.55) !important;
    padding: 6px 10px !important;
    backdrop-filter: blur(8px);
}
.custom-desa-tooltip::before {
    display: none !important;
}

:root:not(.dark) .custom-desa-tooltip {
    background-color: rgba(255, 255, 255, 0.97) !important;
    color: #111827 !important;
    border: 1.5px solid #CBD5E1 !important;
    box-shadow: 0 6px 18px rgba(15, 23, 42, 0.24), 0 0 0 1px rgba(255, 255, 255, 0.85) !important;
}

/* Theme-Aware Tooltip Typography */
.tv-tooltip-box,
.tv-desa-tooltip-box {
    font-family: 'Inter', 'Plus Jakarta Sans', sans-serif;
    text-align: center;
    padding: 1px 2px;
    line-height: 1.35;
}

.tv-tooltip-title,
.tv-desa-title {
    font-size: 12px;
    font-weight: 800;
    color: #F8FAFC;
    text-shadow: 0 1px 2px rgba(0, 0, 0, 0.75);
}

:root:not(.dark) .tv-tooltip-title,
:root:not(.dark) .tv-desa-title {
    color: #111827;
    text-shadow: 0 1px 0 rgba(255, 255, 255, 0.95), 0 0 6px rgba(255, 255, 255, 0.85);
}

.tv-tooltip-sub,
.tv-desa-sub {
    font-size: 10px;
    font-weight: 600;
    color: #CBD5E1;
    font-variant-numeric: tabular-nums;
}

:root:not(.dark) .tv-tooltip-sub,
:root:not(.dark) .tv-desa-sub {
    color: #334155;
}

.tv-tooltip-accent,
.tv-desa-metric {
    font-size: 11px;
    font-weight: 700;
    color: #39D6C0;
    margin-top: 2px;
    font-variant-numeric: tabular-nums;
}

:root:not(.dark) .tv-tooltip-accent,
:root:not(.dark) .tv-desa-metric {
    color: #047857;
}

.tv-tooltip-year {
    font-size: 10px;
    font-weight: 600;
    color: #94A3B8;
    margin-top: 2px;
}

:root:not(.dark) .tv-tooltip-year {
    color: #475569;
}

.tv-tooltip-status,
.tv-desa-status {
    font-size: 10px;
    font-weight: 700;
    margin-top: 2px;
}

.tv-tooltip-status--bahaya {
    color: #F87171 !important;
}
:root:not(.dark) .tv-tooltip-status--bahaya {
    color: #B91C1C !important;
}

.tv-tooltip-status--waspada {
    color: #FBBF24 !important;
}
:root:not(.dark) .tv-tooltip-status--waspada {
    color: #B45309 !important;
}

.tv-tooltip-status--aman {
    color: #34D399 !important;
}
:root:not(.dark) .tv-tooltip-status--aman {
    color: #047857 !important;
}

.tv-fac-type--rph {
    color: #F87171 !important;
}
:root:not(.dark) .tv-fac-type--rph {
    color: #B91C1C !important;
}

.tv-fac-type--puskeswan {
    color: #34D399 !important;
}
:root:not(.dark) .tv-fac-type--puskeswan {
    color: #047857 !important;
}

.tv-fac-type--pasar {
    color: #FBBF24 !important;
}
:root:not(.dark) .tv-fac-type--pasar {
    color: #B45309 !important;
}

/* Theme-Aware Selected Polygon Location Pin & Badge */
.tv-selected-marker {
    position: relative;
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 5px;
    width: max-content;
    pointer-events: none;
    transform: translate(-50%, -100%);
}

.tv-selected-badge {
    width: max-content;
    white-space: nowrap;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: rgba(15, 20, 18, 0.95);
    backdrop-filter: blur(10px);
    border: 1.5px solid #00D084;
    border-radius: 9999px;
    padding: 5px 11px;
    box-shadow: 0 8px 24px -4px rgba(0, 0, 0, 0.65);
}

:root:not(.dark) .tv-selected-badge {
    background: rgba(255, 255, 255, 0.97);
    border: 1.5px solid #047857;
    box-shadow: 0 8px 20px rgba(15, 23, 42, 0.24), 0 0 0 1px rgba(255, 255, 255, 0.85);
}

.tv-selected-marker--bahaya .tv-selected-badge {
    border-color: #DC625F;
}

:root:not(.dark) .tv-selected-marker--bahaya .tv-selected-badge {
    border-color: #DC2626;
}

.tv-selected-marker--waspada .tv-selected-badge {
    border-color: #F59E0B;
}

:root:not(.dark) .tv-selected-marker--waspada .tv-selected-badge {
    border-color: #D97706;
}

.tv-selected-badge-sep {
    width: 3px;
    height: 3px;
    border-radius: 50%;
    background: rgba(148, 163, 184, 0.75);
    flex-shrink: 0;
}

:root:not(.dark) .tv-selected-badge-sep {
    background: #94A3B8;
}

.tv-selected-badge-title {
    font-family: 'Inter', sans-serif;
    font-size: 12px;
    font-weight: 800;
    color: #F8FAFC;
    line-height: 1.2;
}

:root:not(.dark) .tv-selected-badge-title {
    color: #111827;
}

.tv-selected-badge-val {
    font-size: 11px;
    font-weight: 700;
    color: #34D399;
    line-height: 1.2;
    font-variant-numeric: tabular-nums;
}

:root:not(.dark) .tv-selected-badge-val {
    color: #047857;
}

.tv-selected-marker--bahaya .tv-selected-badge-val {
    color: #F87171;
}

:root:not(.dark) .tv-selected-marker--bahaya .tv-selected-badge-val {
    color: #B91C1C;
}

.tv-selected-marker--waspada .tv-selected-badge-val {
    color: #FBBF24;
}

:root:not(.dark) .tv-selected-marker--waspada .tv-selected-badge-val {
    color: #B45309;
}

.tv-selected-pin {
    display: block;
    flex-shrink: 0;
    filter: drop-shadow(0 4px 8px rgba(0, 0, 0, 0.55));
}

/* Theme-Aware Facility Popup Card */
.tv-facility-popup-card {
    font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
    min-width: 220px;
    max-width: 280px;
    background: #0F1412;
    color: #F8FAFC;
    padding: 12px;
    border-radius: 12px;
    border: 1.5px solid rgba(0, 208, 132, 0.4);
    box-shadow: 0 12px 30px rgba(0, 0, 0, 0.65);
}

:root:not(.dark) .tv-facility-popup-card {
    background: #FFFFFF;
    color: #111827;
    border: 1.5px solid #CBD5E1;
    box-shadow: 0 10px 26px rgba(15, 23, 42, 0.22);
}

.tv-facility-popup-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 8px;
}

.tv-fac-badge {
    font-size: 10px;
    font-weight: 700;
    padding: 2px 7px;
    border-radius: 6px;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    border: 1px solid transparent;
}

.tv-fac-badge--rph {
    color: #F87171;
    background: rgba(239, 68, 68, 0.16);
    border-color: rgba(239, 68, 68, 0.4);
}
:root:not(.dark) .tv-fac-badge--rph {
    color: #B91C1C;
    background: #FEE2E2;
    border-color: #FCA5A5;
}

.tv-fac-badge--puskeswan {
    color: #34D399;
    background: rgba(0, 208, 132, 0.16);
    border-color: rgba(0, 208, 132, 0.4);
}
:root:not(.dark) .tv-fac-badge--puskeswan {
    color: #047857;
    background: #D1FAE5;
    border-color: #6EE7B7;
}

.tv-fac-badge--pasar {
    color: #FBBF24;
    background: rgba(245, 158, 11, 0.16);
    border-color: rgba(245, 158, 11, 0.4);
}
:root:not(.dark) .tv-fac-badge--pasar {
    color: #B45309;
    background: #FEF3C7;
    border-color: #FCD34D;
}

.tv-fac-status {
    font-size: 10px;
    font-weight: 600;
    color: #34D399;
    background: rgba(16, 185, 129, 0.14);
    border: 1px solid rgba(16, 185, 129, 0.35);
    padding: 2px 7px;
    border-radius: 6px;
    display: inline-flex;
    align-items: center;
    gap: 4px;
}
:root:not(.dark) .tv-fac-status {
    color: #047857;
    background: #ECFDF5;
    border-color: #A7F3D0;
}

.tv-fac-status-dot {
    width: 5px;
    height: 5px;
    border-radius: 50%;
    background: currentColor;
}

.tv-facility-popup-title {
    font-size: 13px;
    font-weight: 700;
    color: #F8FAFC;
    line-height: 1.35;
    margin-bottom: 4px;
}
:root:not(.dark) .tv-facility-popup-title {
    color: #111827;
}

.tv-facility-popup-addr {
    font-size: 11px;
    color: #CBD5E1;
    line-height: 1.45;
}
:root:not(.dark) .tv-facility-popup-addr {
    color: #475569;
}

.tv-facility-popup-divider {
    display: flex;
    flex-direction: column;
    gap: 4px;
    margin-top: 8px;
    padding-top: 8px;
    border-top: 1px solid rgba(255, 255, 255, 0.1);
    font-size: 11px;
}
:root:not(.dark) .tv-facility-popup-divider {
    border-top-color: #E2E8F0;
}

.tv-facility-popup-meta {
    color: #94A3B8;
}
:root:not(.dark) .tv-facility-popup-meta {
    color: #475569;
}

.tv-facility-popup-val {
    color: #F8FAFC;
}
:root:not(.dark) .tv-facility-popup-val {
    color: #111827;
}

.leaflet-container {
    background-color: #090909 !important;
    font-family: inherit !important;
}

:root:not(.dark) .leaflet-container {
    background-color: #F7F9F6 !important;
}

.selected-polygon-badge-icon {
    background: transparent !important;
    border: none !important;
}

/* Custom Facility Popup Styling */
.custom-facility-popup .leaflet-popup-content-wrapper {
    background: transparent !important;
    padding: 0 !important;
    box-shadow: none !important;
    border-radius: 12px !important;
}
.custom-facility-popup .leaflet-popup-content {
    margin: 0 !important;
    line-height: inherit !important;
}
.custom-facility-popup .leaflet-popup-tip-container {
    display: none !important;
}
.custom-facility-popup a.leaflet-popup-close-button {
    color: #94A3B8 !important;
    padding: 6px 8px !important;
}
:root:not(.dark) .custom-facility-popup a.leaflet-popup-close-button {
    color: #475569 !important;
}
</style>
