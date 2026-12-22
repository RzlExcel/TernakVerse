/**
 * Data Atribut & Spasial 27 Kecamatan Kabupaten Banyumas
 * Sinkron 100% dengan Official GeoJSON BIG/BPS (banyumas_kecamatan_web.geojson)
 * Sesuai Dokumen Design Rule & PRD: Ternakverse
 * BERKAS-UTUH: banyumasData.ts
 */

export interface KecamatanData {
    population_classes?: Record<string, ThematicIntervalItem>;
    population_pending?: Record<string, boolean>;
    population_values?: Record<string, number | null>;
    population_source_quarters?: Record<string, number[]>;
    population_multi_quarter?: Record<string, boolean> | boolean;
    id: string;
    nama: string;
    kode_kec: string;
    zona: 'bahaya' | 'waspada' | 'aman';
    
    // 1. Populasi Ternak & Unggas (ekor)
    ayam_potong: number;   // ekor
    ayam_petelur: number;  // ekor
    kambing: number;       // ekor
    kambing_perah?: number; // ekor (kambing perah Saanen, Sapera, PE)
    domba: number;         // ekor
    sapi_perah: number;    // ekor
    sapi_potong: number;   // ekor
    ayam_broiler?: number; // alias kompatibilitas
    ayam_layer?: number;   // alias kompatibilitas
    populasi_total?: number; // total populasi peternakan & unggas

    // 2. Produksi Peternakan (kg & liter)
    telur_ayam: number;     // kg (Telur Ayam)
    daging_ayam: number;    // kg (Daging Ayam)
    daging_sapi: number;    // kg (Daging Sapi)
    daging_kambing: number; // kg (Daging Kambing)
    daging_domba: number;   // kg (Daging Domba)
    susu_sapi: number;      // liter (Susu Sapi)
    susu_kambing: number;   // liter (Susu Kambing)
    susu_domba: number;     // liter (Susu Domba)
    susu_liter?: number;    // alias kompatibilitas
    produksi_total?: number; // akumulasi produksi pangan

    // 3. Penyakit & Wabah (kasus)
    pmk: number;            // kasus aktif PMK
    lsd: number;            // kasus aktif LSD
    kasus_total?: number;   // total kasus aktif PMK & LSD
    kasus_tahun?: number;   // tahun periode data kasus penyakit

    // 4. Fasilitas (unit)
    poskeswan: number;      // unit Puskeswan/RPH (key legacy kompatibilitas)
    puskeswan?: number;     // alias Puskeswan
    rph?: number;           // unit RPH
    luas_hmt_ha?: number;   // ha kebun hijauan makanan ternak (HMT/pakan)
    fasilitas_total?: number; // total fasilitas peternakan

    lat: number;
    lng: number;
    last_updated?: string;
    tahun?: number;
    triwulan?: number;
    is_qualitative_only?: boolean;
    qualitative_tiers?: Record<string, number>;
    category_tiers?: Record<string, string>;
    carrying_capacity_status?: string;
    luas_wilayah_km2?: number;
    jantan?: number;
    betina?: number;
    pasar_hewan?: number;
    srs_id?: string;
}

export interface ThematicIntervalItem {
    id?: number | null;
    kategori: 'populasi' | 'produksi' | 'penyakit' | 'fasilitas' | string;
    tier: number;
    label: string;
    min_value: number;
    max_value: number | null;
    color_hex: string;
    satuan: string;
    calculation_mode?: string;
    is_active?: boolean;
    all_same?: boolean;
}

export interface ConversionFactorsPolicy {
    sapi: number;
    kambing_domba: number;
    unggas: number;
    hmt_multiplier: number;
}

export interface EwsThresholdPolicy {
    ambang_kuning_min?: number;
    jendela_hari_aktif?: number;
    ambang_kuning_maks: number;
    ambang_merah_min: number;
    penyakit_kode?: string;
}

export function resolveEwsThresholds(policy?: Partial<EwsThresholdPolicy>) {
    const kuningMin = Math.max(1, policy?.ambang_kuning_min ?? 1);
    const kuningMaks = Math.max(kuningMin, policy?.ambang_kuning_maks ?? 5);
    return {
        ambang_kuning_min: kuningMin,
        ambang_kuning_maks: kuningMaks,
        ambang_merah_min: Math.max(kuningMaks + 1, policy?.ambang_merah_min ?? 6),
        jendela_hari_aktif: policy?.jendela_hari_aktif ?? 14,
        penyakit_kode: policy?.penyakit_kode ?? 'PMK & LSD',
    };
}

export interface PublicDesaItem {
    id: string | number;
    kecamatan_id: string | number;
    nama_desa: string;
    kode_desa?: string;
    zona?: 'bahaya' | 'waspada' | 'aman' | string;
    populasi_total?: number;
    produksi_total?: number;
    kasus_total?: number;
    luas_hmt_ha?: number;
    is_qualitative_only?: boolean;
    qualitative_tiers?: Record<string, number>;
    category_tiers?: Record<string, string>;
    lat?: number;
    lng?: number;
}

export const DEFAULT_CONVERSION_FACTORS: ConversionFactorsPolicy = {
    sapi: 1.0,
    kambing_domba: 0.14,
    unggas: 0.01,
    hmt_multiplier: 6.0,
};

export const DEFAULT_5TIER_INTERVALS: ThematicIntervalItem[] = [
    // Populasi (ekor) - Forest Intelligence scale
    { kategori: 'populasi', tier: 1, label: 'Sangat Rendah', min_value: 0, max_value: 500, color_hex: '#064B50', satuan: 'ekor', calculation_mode: 'manual', is_active: true },
    { kategori: 'populasi', tier: 2, label: 'Rendah', min_value: 501, max_value: 2000, color_hex: '#08736B', satuan: 'ekor', calculation_mode: 'manual', is_active: true },
    { kategori: 'populasi', tier: 3, label: 'Sedang', min_value: 2001, max_value: 5000, color_hex: '#159B78', satuan: 'ekor', calculation_mode: 'manual', is_active: true },
    { kategori: 'populasi', tier: 4, label: 'Tinggi', min_value: 5001, max_value: 15000, color_hex: '#36C99B', satuan: 'ekor', calculation_mode: 'manual', is_active: true },
    { kategori: 'populasi', tier: 5, label: 'Sangat Tinggi', min_value: 15001, max_value: null, color_hex: '#75E6C5', satuan: 'ekor', calculation_mode: 'manual', is_active: true },

    // Produksi (kg) - Forest Intelligence scale
    { kategori: 'produksi', tier: 1, label: 'Sangat Rendah', min_value: 0, max_value: 1000, color_hex: '#064B50', satuan: 'kg', calculation_mode: 'manual', is_active: true },
    { kategori: 'produksi', tier: 2, label: 'Rendah', min_value: 1001, max_value: 5000, color_hex: '#08736B', satuan: 'kg', calculation_mode: 'manual', is_active: true },
    { kategori: 'produksi', tier: 3, label: 'Sedang', min_value: 5001, max_value: 20000, color_hex: '#159B78', satuan: 'kg', calculation_mode: 'manual', is_active: true },
    { kategori: 'produksi', tier: 4, label: 'Tinggi', min_value: 20001, max_value: 50000, color_hex: '#36C99B', satuan: 'kg', calculation_mode: 'manual', is_active: true },
    { kategori: 'produksi', tier: 5, label: 'Sangat Tinggi', min_value: 50001, max_value: null, color_hex: '#75E6C5', satuan: 'kg', calculation_mode: 'manual', is_active: true },

    // Penyakit (kasus) - Green / Yellow / Red semantics
    { kategori: 'penyakit', tier: 1, label: 'Terkendali / Bebas', min_value: 0, max_value: 0, color_hex: '#20B88A', satuan: 'kasus', calculation_mode: 'manual', is_active: true },
    { kategori: 'penyakit', tier: 2, label: 'Rendah', min_value: 1, max_value: 5, color_hex: '#86A65A', satuan: 'kasus', calculation_mode: 'manual', is_active: true },
    { kategori: 'penyakit', tier: 3, label: 'Waspada / Sedang', min_value: 6, max_value: 15, color_hex: '#E8B84C', satuan: 'kasus', calculation_mode: 'manual', is_active: true },
    { kategori: 'penyakit', tier: 4, label: 'Tinggi', min_value: 16, max_value: 30, color_hex: '#F07845', satuan: 'kasus', calculation_mode: 'manual', is_active: true },
    { kategori: 'penyakit', tier: 5, label: 'Wabah / Bahaya', min_value: 31, max_value: null, color_hex: '#DC625F', satuan: 'kasus', calculation_mode: 'manual', is_active: true },

    // Fasilitas (unit) - Forest Intelligence scale
    { kategori: 'fasilitas', tier: 1, label: 'Sangat Rendah', min_value: 0, max_value: 1, color_hex: '#064B50', satuan: 'unit', calculation_mode: 'manual', is_active: true },
    { kategori: 'fasilitas', tier: 2, label: 'Rendah', min_value: 2, max_value: 3, color_hex: '#08736B', satuan: 'unit', calculation_mode: 'manual', is_active: true },
    { kategori: 'fasilitas', tier: 3, label: 'Sedang', min_value: 4, max_value: 6, color_hex: '#159B78', satuan: 'unit', calculation_mode: 'manual', is_active: true },
    { kategori: 'fasilitas', tier: 4, label: 'Tinggi', min_value: 7, max_value: 10, color_hex: '#36C99B', satuan: 'unit', calculation_mode: 'manual', is_active: true },
    { kategori: 'fasilitas', tier: 5, label: 'Sangat Tinggi', min_value: 11, max_value: null, color_hex: '#75E6C5', satuan: 'unit', calculation_mode: 'manual', is_active: true },
];

export interface MetricDefinition {
    id: keyof Omit<KecamatanData, 'id' | 'nama' | 'kode_kec' | 'zona' | 'lat' | 'lng' | 'last_updated' | 'tahun' | 'triwulan' | 'kasus_tahun'>;
    label: string;
    kategori: 'Populasi' | 'Produksi' | 'Penyakit' | 'Fasilitas';
    satuan: string;
    icon: string;
    deskripsi: string;
}

export const METRIC_LIST: MetricDefinition[] = [
    // 1. Kategori Populasi (6 komoditas + 1 total)
    { id: 'populasi_total', label: 'Semua Populasi (Total Ternak)', kategori: 'Populasi', satuan: 'ekor', icon: 'grid', deskripsi: 'Akumulasi total seluruh komoditas ternak' },
    { id: 'ayam_potong', label: 'Ayam Potong', kategori: 'Populasi', satuan: 'ekor', icon: 'bird', deskripsi: 'Populasi unggas ayam ras pedaging / potong' },
    { id: 'ayam_petelur', label: 'Ayam Petelur', kategori: 'Populasi', satuan: 'ekor', icon: 'egg', deskripsi: 'Populasi unggas ayam ras petelur' },
    { id: 'kambing', label: 'Kambing', kategori: 'Populasi', satuan: 'ekor', icon: 'goat', deskripsi: 'Populasi ternak kambing' },
    { id: 'kambing_perah', label: 'Kambing Perah', kategori: 'Populasi', satuan: 'ekor', icon: 'milk', deskripsi: 'Populasi kambing perah penghasil susu (Saanen, Sapera, PE)' },
    { id: 'domba', label: 'Domba', kategori: 'Populasi', satuan: 'ekor', icon: 'sheep', deskripsi: 'Populasi ternak domba' },
    { id: 'sapi_perah', label: 'Sapi Perah', kategori: 'Populasi', satuan: 'ekor', icon: 'milk', deskripsi: 'Populasi sapi perah penghasil susu' },
    { id: 'sapi_potong', label: 'Sapi Potong', kategori: 'Populasi', satuan: 'ekor', icon: 'cow', deskripsi: 'Populasi sapi potong pedaging' },

    // 2. Kategori Produksi (8 produk + 1 total)
    { id: 'produksi_total', label: 'Semua Produksi (Pangan)', kategori: 'Produksi', satuan: 'kg/liter', icon: 'package', deskripsi: 'Akumulasi hasil produksi daging, susu, dan telur' },
    { id: 'telur_ayam', label: 'Telur (Ayam)', kategori: 'Produksi', satuan: 'kg', icon: 'egg', deskripsi: 'Produksi telur dari ayam petelur' },
    { id: 'daging_ayam', label: 'Daging (Ayam)', kategori: 'Produksi', satuan: 'kg', icon: 'package', deskripsi: 'Produksi daging unggas ayam potong' },
    { id: 'daging_sapi', label: 'Daging (Sapi)', kategori: 'Produksi', satuan: 'kg', icon: 'package', deskripsi: 'Produksi daging karkas sapi potong' },
    { id: 'daging_kambing', label: 'Daging (Kambing)', kategori: 'Produksi', satuan: 'kg', icon: 'package', deskripsi: 'Produksi daging karkas kambing' },
    { id: 'daging_domba', label: 'Daging (Domba)', kategori: 'Produksi', satuan: 'kg', icon: 'package', deskripsi: 'Produksi daging karkas domba' },
    { id: 'susu_sapi', label: 'Susu (Sapi)', kategori: 'Produksi', satuan: 'liter', icon: 'droplet', deskripsi: 'Produksi susu segar sapi perah' },
    { id: 'susu_kambing', label: 'Susu (Kambing)', kategori: 'Produksi', satuan: 'liter', icon: 'droplet', deskripsi: 'Produksi susu kambing etawa/perah' },
    { id: 'susu_domba', label: 'Susu (Domba)', kategori: 'Produksi', satuan: 'liter', icon: 'droplet', deskripsi: 'Produksi susu domba perah' },

    // 3. Kategori Penyakit (2 penyakit + 1 total)
    { id: 'kasus_total', label: 'Semua Penyakit (Total Kasus)', kategori: 'Penyakit', satuan: 'kasus', icon: 'activity', deskripsi: 'Total seluruh kasus aktif wabah PMK dan LSD' },
    { id: 'pmk', label: 'Kasus PMK', kategori: 'Penyakit', satuan: 'kasus', icon: 'virus', deskripsi: 'Penyakit Mulut dan Kuku (PMK)' },
    { id: 'lsd', label: 'Kasus LSD', kategori: 'Penyakit', satuan: 'kasus', icon: 'shield-alert', deskripsi: 'Lumpy Skin Disease (LSD)' },

    // 4. Kategori Fasilitas (1 fasilitas + 1 total)
    { id: 'fasilitas_total', label: 'Semua Fasilitas (RPH & Puskeswan)', kategori: 'Fasilitas', satuan: 'unit', icon: 'building', deskripsi: 'Total fasilitas layanan peternakan di wilayah' },
    { id: 'poskeswan', label: 'Puskeswan & RPH', kategori: 'Fasilitas', satuan: 'unit', icon: 'building', deskripsi: 'Pusat kesehatan hewan dan rumah potong hewan' },
    { id: 'luas_hmt_ha', label: 'Luas Lahan HMT (Pakan)', kategori: 'Fasilitas', satuan: 'ha', icon: 'leaf', deskripsi: 'Luas lahan kebun hijauan makanan ternak rumput gajah/odot' },
];

/**
 * Data 27 Kecamatan Resmi Kabupaten Banyumas
 * Koordinat centroid dihitung langsung dari poligon resmi BIG/BPS
 */
const kecamatanGeometry = [
    { id: 'wangon', nama: 'Wangon', kode_kec: '33.02.02', lat: -7.51012, lng: 109.05744 },
    { id: 'cilongok', nama: 'Cilongok', kode_kec: '33.02.17', lat: -7.38058, lng: 109.1515 },
    { id: 'ajibarang', nama: 'Ajibarang', kode_kec: '33.02.14', lat: -7.42024, lng: 109.07099 },
    { id: 'rawalo', nama: 'Rawalo', kode_kec: '33.02.04', lat: -7.52166, lng: 109.15378 },
    { id: 'sumbang', nama: 'Sumbang', kode_kec: '33.02.21', lat: -7.34965, lng: 109.26434 },
    { id: 'kemranjen', nama: 'Kemranjen', kode_kec: '33.02.06', lat: -7.58551, lng: 109.31267 },
    { id: 'jatilawang', nama: 'Jatilawang', kode_kec: '33.02.03', lat: -7.53587, lng: 109.10604 },
    { id: 'sumpiuh', nama: 'Sumpiuh', kode_kec: '33.02.07', lat: -7.60504, lng: 109.37138 },
    { id: 'kebasen', nama: 'Kebasen', kode_kec: '33.02.05', lat: -7.54208, lng: 109.22551 },
    { id: 'sokaraja', nama: 'Sokaraja', kode_kec: '33.02.19', lat: -7.45068, lng: 109.2875 },
    { id: 'lumbir', nama: 'Lumbir', kode_kec: '33.02.01', lat: -7.46577, lng: 108.97095 },
    { id: 'banyumas_kec', nama: 'Banyumas', kode_kec: '33.02.11', lat: -7.5314, lng: 109.26746 },
    { id: 'pekuncen', nama: 'Pekuncen', kode_kec: '33.02.16', lat: -7.36453, lng: 109.07309 },
    { id: 'karanglewas', nama: 'Karanglewas', kode_kec: '33.02.18', lat: -7.40211, lng: 109.18743 },
    { id: 'kalibagor', nama: 'Kalibagor', kode_kec: '33.02.10', lat: -7.47853, lng: 109.30691 },
    { id: 'kedungbanteng', nama: 'Kedungbanteng', kode_kec: '33.02.23', lat: -7.34213, lng: 109.20197 },
    { id: 'tambak', nama: 'Tambak', kode_kec: '33.02.08', lat: -7.59635, lng: 109.41228 },
    { id: 'patikraja', nama: 'Patikraja', kode_kec: '33.02.12', lat: -7.47076, lng: 109.21481 },
    { id: 'kembaran', nama: 'Kembaran', kode_kec: '33.02.20', lat: -7.40993, lng: 109.2866 },
    { id: 'somagede', nama: 'Somagede', kode_kec: '33.02.09', lat: -7.51564, lng: 109.35189 },
    { id: 'baturraden', nama: 'Baturraden', kode_kec: '33.02.22', lat: -7.33287, lng: 109.22638 },
    { id: 'purwojati', nama: 'Purwojati', kode_kec: '33.02.13', lat: -7.48727, lng: 109.1111 },
    { id: 'gumelar', nama: 'Gumelar', kode_kec: '33.02.15', lat: -7.39045, lng: 109.00381 },
    { id: 'pwt_selatan', nama: 'Purwokerto Selatan', kode_kec: '33.02.24', lat: -7.44716, lng: 109.24871 },
    { id: 'pwt_utara', nama: 'Purwokerto Utara', kode_kec: '33.02.27', lat: -7.40396, lng: 109.23803 },
    { id: 'pwt_barat', nama: 'Purwokerto Barat', kode_kec: '33.02.25', lat: -7.41934, lng: 109.20777 },
    { id: 'pwt_timur', nama: 'Purwokerto Timur', kode_kec: '33.02.26', lat: -7.42219, lng: 109.24851 },
];

// Only identifiers and centroids are bundled. Metrics come from the portal APIs.
export const EMPTY_LIVESTOCK_METRICS = {
    ayam_potong: 0, ayam_petelur: 0, kambing: 0, kambing_perah: 0, domba: 0, sapi_perah: 0, sapi_potong: 0,
    telur_ayam: 0, daging_ayam: 0, daging_sapi: 0, daging_kambing: 0, daging_domba: 0,
    susu_sapi: 0, susu_kambing: 0, susu_domba: 0, pmk: 0, lsd: 0, poskeswan: 0,
};

export const KECAMATAN_LIST: KecamatanData[] = kecamatanGeometry.map(k => ({
    ...k,
    ...EMPTY_LIVESTOCK_METRICS,
    zona: 'aman',
}));

export function calculateQuantiles(dataList: KecamatanData[], metricKey: keyof KecamatanData): number[] {
    const values = dataList.map(item => Number(item[metricKey]) || 0).sort((a, b) => a - b);
    const n = values.length;
    if (n === 0) return [0, 0, 0, 0];

    const q1 = values[Math.floor(n * 0.2)];
    const q2 = values[Math.floor(n * 0.4)];
    const q3 = values[Math.floor(n * 0.6)];
    const q4 = values[Math.floor(n * 0.8)];

    return [q1, q2, q3, q4];
}

export function getClassLevel(value: number, quantiles: number[]): number {
    if (value <= quantiles[0]) return 1;
    if (value <= quantiles[1]) return 2;
    if (value <= quantiles[2]) return 3;
    if (value <= quantiles[3]) return 4;
    return 5;
}

export function formatAngka(num: number): string {
    return new Intl.NumberFormat('id-ID').format(num);
}

export function getIntervalsByCategory(
    intervals: ThematicIntervalItem[],
    kategori: string
): ThematicIntervalItem[] {
    const source = Array.isArray(intervals) && intervals.length > 0 ? intervals : DEFAULT_5TIER_INTERVALS;
    const filtered = source
        .filter((item) => item.kategori === kategori && item.is_active !== false)
        .sort((a, b) => a.tier - b.tier);

    if (filtered.length > 0) {
        return filtered;
    }

    return DEFAULT_5TIER_INTERVALS
        .filter((item) => item.kategori === kategori)
        .sort((a, b) => a.tier - b.tier);
}

export function resolveThematicTier(
    value: number,
    intervals: ThematicIntervalItem[]
): ThematicIntervalItem | null {
    if (!Array.isArray(intervals) || intervals.length === 0) {
        return null;
    }

    const sorted = [...intervals].sort((a, b) => a.tier - b.tier);
    const matched = sorted.find(
        (item) => value >= item.min_value && (item.max_value === null || value <= item.max_value)
    );
    if (matched) {
        return matched;
    }

    if (value < sorted[0].min_value) {
        return sorted[0];
    }

    return sorted[sorted.length - 1];
}

export function formatThematicRange(
    interval: Pick<ThematicIntervalItem, 'min_value' | 'max_value' | 'satuan'>,
    includeUnit = false
): string {
    const minFormatted = formatAngka(interval.min_value);
    const rangeText =
        interval.max_value === null
            ? `${minFormatted}+`
            : interval.min_value === interval.max_value
                ? minFormatted
                : `${minFormatted} - ${formatAngka(interval.max_value)}`;

    return includeUnit && interval.satuan ? `${rangeText} ${interval.satuan}` : rangeText;
}

export const COLOR_CLASSES: Record<number, string> = {
    1: '#3B82A0', // Sangat Rendah
    2: '#38A69A', // Rendah
    3: '#86A65A', // Sedang
    4: '#D4A34E', // Tinggi
    5: '#D9784D', // Sangat Tinggi
};

export const CHOROPLETH_DARK_CLASSES = COLOR_CLASSES;

// Additive legacy quantile tokens preserved for backward compatibility
export const LEGACY_QUANTILE_PALETTE = {
    1: '#134E4A',
    2: '#0F766E',
    3: '#059669',
    4: '#10B981',
    5: '#34D399',
};

export const GIS_TOKENS = {
    bg: '#080808',
    surface: '#111111',
    surfaceRaised: '#181818',
    surfaceHover: '#1E1E1E',
    border: '#1E1E1E',
    borderStrong: '#282828',
    primary: '#00D084',
    primaryHover: '#00F0A0',
    primarySoft: '#063D2D',
    accent: '#39D6C0',
    accentSoft: '#123D43',
    text: '#F5F5F5',
    textSecondary: '#B3B3B3',
    textMuted: '#737373',
    success: '#20B88A',
    warning: '#E8B84C',
    danger: '#DC625F',
    info: '#60A5FA',
    dark: {
        bg: '#080808',
        surface: '#111111',
        surfaceRaised: '#181818',
        surfaceHover: '#1E1E1E',
        border: '#1E1E1E',
        borderStrong: '#282828',
        text: '#F5F5F5',
        textSecondary: '#B3B3B3',
    },
} as const;

export const BANYUMAS_KECAMATAN_DATA = KECAMATAN_LIST;

export function calculateFeedCapacity(k: KecamatanData, factors: ConversionFactorsPolicy) {
    const luasHmt = k.luas_hmt_ha;
    if (k.is_qualitative_only || luasHmt == null || !Number.isFinite(luasHmt) || luasHmt < 0) return null;

    const sapi = (k.sapi_potong || 0) + (k.sapi_perah || 0);
    const kecil = (k.kambing || 0) + (k.domba || 0) + (k.kambing_perah || 0);
    const unggas = (k.ayam_potong || 0) + (k.ayam_petelur || 0);
    const totalST = Number((sapi * factors.sapi + kecil * factors.kambing_domba + unggas * factors.unggas).toFixed(2));
    if (!Number.isFinite(totalST) || totalST <= 0) return null;

    const kapasitasTampungST = Number((luasHmt * factors.hmt_multiplier).toFixed(2));
    const indeks = Number((kapasitasTampungST / totalST).toFixed(2));
    if (!Number.isFinite(indeks)) return null;
    const status = indeks >= 1 ? 'Surplus' : indeks >= 0.7 ? 'Waspada' : 'Defisit';
    return { luasHmt, totalST, kapasitasTampungST, indeks, status };
}

/* BERKAS-UTUH: banyumasData.ts */
