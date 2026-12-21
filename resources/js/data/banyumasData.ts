/**
 * Data Atribut & Spasial 27 Kecamatan Kabupaten Banyumas
 * Sinkron 100% dengan Official GeoJSON BIG/BPS (banyumas_kecamatan_web.geojson)
 * Sesuai Dokumen Design Rule & PRD: Ternakverse
 * BERKAS-UTUH: banyumasData.ts
 */

export interface KecamatanData {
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
}

export interface ConversionFactorsPolicy {
    sapi: number;
    kambing_domba: number;
    unggas: number;
    hmt_multiplier: number;
}

export interface EwsThresholdPolicy {
    jendela_hari_aktif?: number;
    ambang_kuning_maks: number;
    ambang_merah_min: number;
    penyakit_kode?: string;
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
const RAW_KECAMATAN_LIST: KecamatanData[] = [
    {
        id: 'wangon',
        nama: 'Wangon',
        kode_kec: '33.02.02',
        zona: 'bahaya',
        lat: -7.51012,
        lng: 109.05744,
        ayam_potong: 180000,
        ayam_petelur: 12000,
        kambing: 12500,
        kambing_perah: 280,
        domba: 3100,
        sapi_perah: 11,
        sapi_potong: 470,
        ayam_broiler: 180000,
        ayam_layer: 12000,
        populasi_total: 208081,
        telur_ayam: 26950,
        daging_ayam: 67600,
        daging_sapi: 48000,
        daging_kambing: 14832,
        daging_domba: 4725,
        susu_sapi: 1050,
        susu_kambing: 380,
        susu_domba: 120,
        susu_liter: 1050,
        pmk: 9,
        lsd: 3,
        poskeswan: 3,
        luas_hmt_ha: 110.0,
        last_updated: '14 Okt 2026, 11.20 WIB'
    },
    {
        id: 'cilongok',
        nama: 'Cilongok',
        kode_kec: '33.02.17',
        zona: 'waspada',
        lat: -7.38058,
        lng: 109.1515,
        ayam_potong: 110000,
        ayam_petelur: 15000,
        kambing: 14200,
        kambing_perah: 1450,
        domba: 1800,
        sapi_perah: 349,
        sapi_potong: 454,
        ayam_broiler: 110000,
        ayam_layer: 15000,
        populasi_total: 141803,
        telur_ayam: 29400,
        daging_ayam: 58500,
        daging_sapi: 42000,
        daging_kambing: 11520,
        daging_domba: 3850,
        susu_sapi: 4450,
        susu_kambing: 750,
        susu_domba: 250,
        susu_liter: 4450,
        pmk: 5,
        lsd: 2,
        poskeswan: 2,
        luas_hmt_ha: 195.5,
        last_updated: '14 Okt 2026, 10.45 WIB'
    },
    {
        id: 'ajibarang',
        nama: 'Ajibarang',
        kode_kec: '33.02.14',
        zona: 'bahaya',
        lat: -7.42024,
        lng: 109.07099,
        ayam_potong: 95000,
        ayam_petelur: 9000,
        kambing: 11500,
        kambing_perah: 410,
        domba: 1500,
        sapi_perah: 0,
        sapi_potong: 425,
        ayam_broiler: 95000,
        ayam_layer: 9000,
        populasi_total: 117425,
        telur_ayam: 17150,
        daging_ayam: 31200,
        daging_sapi: 39000,
        daging_kambing: 12420,
        daging_domba: 2905,
        susu_sapi: 750,
        susu_kambing: 290,
        susu_domba: 95,
        susu_liter: 750,
        pmk: 12,
        lsd: 4,
        poskeswan: 2,
        luas_hmt_ha: 130.0,
        last_updated: '14 Okt 2026, 11.02 WIB'
    },
    {
        id: 'rawalo',
        nama: 'Rawalo',
        kode_kec: '33.02.04',
        zona: 'aman',
        lat: -7.52166,
        lng: 109.15378,
        ayam_potong: 50000,
        ayam_petelur: 2500,
        kambing: 5200,
        kambing_perah: 160,
        domba: 800,
        sapi_perah: 0,
        sapi_potong: 174,
        ayam_broiler: 50000,
        ayam_layer: 2500,
        populasi_total: 58674,
        telur_ayam: 18900,
        daging_ayam: 49400,
        daging_sapi: 36000,
        daging_kambing: 9900,
        daging_domba: 3045,
        susu_sapi: 550,
        susu_kambing: 210,
        susu_domba: 70,
        susu_liter: 550,
        pmk: 2,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 88.0,
        last_updated: '14 Okt 2026, 09.50 WIB'
    },
    {
        id: 'sumbang',
        nama: 'Sumbang',
        kode_kec: '33.02.21',
        zona: 'waspada',
        lat: -7.34965,
        lng: 109.26434,
        ayam_potong: 145000,
        ayam_petelur: 22000,
        kambing: 15600,
        kambing_perah: 880,
        domba: 2100,
        sapi_perah: 158,
        sapi_potong: 2368,
        ayam_broiler: 145000,
        ayam_layer: 22000,
        populasi_total: 187226,
        telur_ayam: 24500,
        daging_ayam: 36400,
        daging_sapi: 35000,
        daging_kambing: 8820,
        daging_domba: 4200,
        susu_sapi: 1550,
        susu_kambing: 980,
        susu_domba: 320,
        susu_liter: 1550,
        pmk: 2,
        lsd: 1,
        poskeswan: 2,
        luas_hmt_ha: 168.0,
        last_updated: '14 Okt 2026, 09.12 WIB'
    },
    {
        id: 'kemranjen',
        nama: 'Kemranjen',
        kode_kec: '33.02.06',
        zona: 'bahaya',
        lat: -7.58551,
        lng: 109.31267,
        ayam_potong: 40000,
        ayam_petelur: 6000,
        kambing: 7800,
        kambing_perah: 210,
        domba: 900,
        sapi_perah: 0,
        sapi_potong: 215,
        ayam_broiler: 40000,
        ayam_layer: 6000,
        populasi_total: 54915,
        telur_ayam: 21700,
        daging_ayam: 44200,
        daging_sapi: 34000,
        daging_kambing: 10728,
        daging_domba: 3220,
        susu_sapi: 375,
        susu_kambing: 260,
        susu_domba: 90,
        susu_liter: 375,
        pmk: 8,
        lsd: 3,
        poskeswan: 1,
        luas_hmt_ha: 92.5,
        last_updated: '14 Okt 2026, 11.55 WIB'
    },
    {
        id: 'jatilawang',
        nama: 'Jatilawang',
        kode_kec: '33.02.03',
        zona: 'waspada',
        lat: -7.53587,
        lng: 109.10604,
        ayam_potong: 25000,
        ayam_petelur: 4000,
        kambing: 9800,
        kambing_perah: 250,
        domba: 1800,
        sapi_perah: 0,
        sapi_potong: 417,
        ayam_broiler: 25000,
        ayam_layer: 4000,
        populasi_total: 41017,
        telur_ayam: 15400,
        daging_ayam: 29900,
        daging_sapi: 32000,
        daging_kambing: 10404,
        daging_domba: 3185,
        susu_sapi: 325,
        susu_kambing: 180,
        susu_domba: 60,
        susu_liter: 325,
        pmk: 3,
        lsd: 1,
        poskeswan: 1,
        luas_hmt_ha: 98.0,
        last_updated: '14 Okt 2026, 08.15 WIB'
    },
    {
        id: 'sumpiuh',
        nama: 'Sumpiuh',
        kode_kec: '33.02.07',
        zona: 'waspada',
        lat: -7.60504,
        lng: 109.37138,
        ayam_potong: 30000,
        ayam_petelur: 5000,
        kambing: 6100,
        kambing_perah: 180,
        domba: 750,
        sapi_perah: 0,
        sapi_potong: 136,
        ayam_broiler: 30000,
        ayam_layer: 5000,
        populasi_total: 41986,
        telur_ayam: 18550,
        daging_ayam: 37700,
        daging_sapi: 31000,
        daging_kambing: 9288,
        daging_domba: 2905,
        susu_sapi: 450,
        susu_kambing: 240,
        susu_domba: 80,
        susu_liter: 450,
        pmk: 4,
        lsd: 1,
        poskeswan: 2,
        luas_hmt_ha: 85.0,
        last_updated: '14 Okt 2026, 10.20 WIB'
    },
    {
        id: 'kebasen',
        nama: 'Kebasen',
        kode_kec: '33.02.05',
        zona: 'bahaya',
        lat: -7.54208,
        lng: 109.22551,
        ayam_potong: 35000,
        ayam_petelur: 3000,
        kambing: 8100,
        kambing_perah: 220,
        domba: 1200,
        sapi_perah: 0,
        sapi_potong: 257,
        ayam_broiler: 35000,
        ayam_layer: 3000,
        populasi_total: 47557,
        telur_ayam: 12950,
        daging_ayam: 33800,
        daging_sapi: 30000,
        daging_kambing: 9504,
        daging_domba: 2590,
        susu_sapi: 425,
        susu_kambing: 150,
        susu_domba: 50,
        susu_liter: 425,
        pmk: 7,
        lsd: 2,
        poskeswan: 1,
        luas_hmt_ha: 89.0,
        last_updated: '14 Okt 2026, 10.30 WIB'
    },
    {
        id: 'sokaraja',
        nama: 'Sokaraja',
        kode_kec: '33.02.19',
        zona: 'waspada',
        lat: -7.45068,
        lng: 109.2875,
        ayam_potong: 68000,
        ayam_petelur: 8000,
        kambing: 8500,
        kambing_perah: 190,
        domba: 1100,
        sapi_perah: 0,
        sapi_potong: 676,
        ayam_broiler: 68000,
        ayam_layer: 8000,
        populasi_total: 86276,
        telur_ayam: 13300,
        daging_ayam: 40300,
        daging_sapi: 29000,
        daging_kambing: 7884,
        daging_domba: 3080,
        susu_sapi: 600,
        susu_kambing: 190,
        susu_domba: 65,
        susu_liter: 600,
        pmk: 3,
        lsd: 1,
        poskeswan: 2,
        luas_hmt_ha: 85.0,
        last_updated: '14 Okt 2026, 10.11 WIB'
    },
    {
        id: 'lumbir',
        nama: 'Lumbir',
        kode_kec: '33.02.01',
        zona: 'aman',
        lat: -7.46577,
        lng: 108.97095,
        ayam_potong: 45000,
        ayam_petelur: 5000,
        kambing: 9500,
        kambing_perah: 290,
        domba: 3200,
        sapi_perah: 0,
        sapi_potong: 400,
        ayam_broiler: 45000,
        ayam_layer: 5000,
        populasi_total: 63100,
        telur_ayam: 12250,
        daging_ayam: 20800,
        daging_sapi: 28000,
        daging_kambing: 11160,
        daging_domba: 2765,
        susu_sapi: 150,
        susu_kambing: 170,
        susu_domba: 55,
        susu_liter: 150,
        pmk: 0,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 145.0,
        last_updated: '13 Okt 2026, 09.00 WIB'
    },
    {
        id: 'banyumas_kec',
        nama: 'Banyumas',
        kode_kec: '33.02.11',
        zona: 'waspada',
        lat: -7.5314,
        lng: 109.26746,
        ayam_potong: 28000,
        ayam_petelur: 4500,
        kambing: 5900,
        kambing_perah: 320,
        domba: 700,
        sapi_perah: 0,
        sapi_potong: 373,
        ayam_broiler: 28000,
        ayam_layer: 4500,
        populasi_total: 39473,
        telur_ayam: 10150,
        daging_ayam: 25350,
        daging_sapi: 28000,
        daging_kambing: 8316,
        daging_domba: 2870,
        susu_sapi: 550,
        susu_kambing: 130,
        susu_domba: 45,
        susu_liter: 550,
        pmk: 3,
        lsd: 1,
        poskeswan: 2,
        luas_hmt_ha: 95.0,
        last_updated: '14 Okt 2026, 09.05 WIB'
    },
    {
        id: 'pekuncen',
        nama: 'Pekuncen',
        kode_kec: '33.02.16',
        zona: 'waspada',
        lat: -7.36453,
        lng: 109.07309,
        ayam_potong: 58000,
        ayam_petelur: 8500,
        kambing: 8900,
        kambing_perah: 540,
        domba: 1200,
        sapi_perah: 503,
        sapi_potong: 205,
        ayam_broiler: 58000,
        ayam_layer: 8500,
        populasi_total: 77308,
        telur_ayam: 16100,
        daging_ayam: 23400,
        daging_sapi: 27000,
        daging_kambing: 10332,
        daging_domba: 3290,
        susu_sapi: 2050,
        susu_kambing: 620,
        susu_domba: 210,
        susu_liter: 2050,
        pmk: 4,
        lsd: 1,
        poskeswan: 1,
        luas_hmt_ha: 115.0,
        last_updated: '14 Okt 2026, 09.30 WIB'
    },
    {
        id: 'karanglewas',
        nama: 'Karanglewas',
        kode_kec: '33.02.18',
        zona: 'aman',
        lat: -7.40211,
        lng: 109.18743,
        ayam_potong: 42000,
        ayam_petelur: 5500,
        kambing: 5600,
        kambing_perah: 270,
        domba: 700,
        sapi_perah: 106,
        sapi_potong: 218,
        ayam_broiler: 42000,
        ayam_layer: 5500,
        populasi_total: 54124,
        telur_ayam: 11550,
        daging_ayam: 28600,
        daging_sapi: 26000,
        daging_kambing: 7596,
        daging_domba: 2345,
        susu_sapi: 900,
        susu_kambing: 220,
        susu_domba: 75,
        susu_liter: 900,
        pmk: 2,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 90.0,
        last_updated: '14 Okt 2026, 07.45 WIB'
    },
    {
        id: 'kalibagor',
        nama: 'Kalibagor',
        kode_kec: '33.02.10',
        zona: 'aman',
        lat: -7.47853,
        lng: 109.30691,
        ayam_potong: 65000,
        ayam_petelur: 14000,
        kambing: 9600,
        kambing_perah: 240,
        domba: 1100,
        sapi_perah: 0,
        sapi_potong: 1897,
        ayam_broiler: 65000,
        ayam_layer: 14000,
        populasi_total: 91597,
        telur_ayam: 12600,
        daging_ayam: 27300,
        daging_sapi: 25000,
        daging_kambing: 7236,
        daging_domba: 2380,
        susu_sapi: 475,
        susu_kambing: 160,
        susu_domba: 55,
        susu_liter: 475,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 105.0,
        last_updated: '13 Okt 2026, 13.40 WIB'
    },
    {
        id: 'kedungbanteng',
        nama: 'Kedungbanteng',
        kode_kec: '33.02.23',
        zona: 'aman',
        lat: -7.34213,
        lng: 109.20197,
        ayam_potong: 60000,
        ayam_petelur: 7000,
        kambing: 7800,
        kambing_perah: 750,
        domba: 1100,
        sapi_perah: 63,
        sapi_potong: 498,
        ayam_broiler: 60000,
        ayam_layer: 7000,
        populasi_total: 76461,
        telur_ayam: 20650,
        daging_ayam: 19500,
        daging_sapi: 25000,
        daging_kambing: 7128,
        daging_domba: 2485,
        susu_sapi: 3100,
        susu_kambing: 820,
        susu_domba: 280,
        susu_liter: 3100,
        pmk: 2,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 125.0,
        last_updated: '12 Okt 2026, 08.20 WIB'
    },
    {
        id: 'tambak',
        nama: 'Tambak',
        kode_kec: '33.02.08',
        zona: 'aman',
        lat: -7.59635,
        lng: 109.41228,
        ayam_potong: 22000,
        ayam_petelur: 3200,
        kambing: 4800,
        kambing_perah: 150,
        domba: 600,
        sapi_perah: 0,
        sapi_potong: 194,
        ayam_broiler: 22000,
        ayam_layer: 3200,
        populasi_total: 30794,
        telur_ayam: 15750,
        daging_ayam: 27950,
        daging_sapi: 24000,
        daging_kambing: 7956,
        daging_domba: 2485,
        susu_sapi: 250,
        susu_kambing: 210,
        susu_domba: 70,
        susu_liter: 250,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 82.0,
        last_updated: '13 Okt 2026, 14.40 WIB'
    },
    {
        id: 'patikraja',
        nama: 'Patikraja',
        kode_kec: '33.02.12',
        zona: 'aman',
        lat: -7.47076,
        lng: 109.21481,
        ayam_potong: 26000,
        ayam_petelur: 4200,
        kambing: 4800,
        kambing_perah: 170,
        domba: 650,
        sapi_perah: 0,
        sapi_potong: 281,
        ayam_broiler: 26000,
        ayam_layer: 4200,
        populasi_total: 35931,
        telur_ayam: 9450,
        daging_ayam: 22750,
        daging_sapi: 24000,
        daging_kambing: 7020,
        daging_domba: 2135,
        susu_sapi: 350,
        susu_kambing: 140,
        susu_domba: 45,
        susu_liter: 350,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 78.0,
        last_updated: '13 Okt 2026, 11.30 WIB'
    },
    {
        id: 'kembaran',
        nama: 'Kembaran',
        kode_kec: '33.02.20',
        zona: 'aman',
        lat: -7.40993,
        lng: 109.2866,
        ayam_potong: 72000,
        ayam_petelur: 11000,
        kambing: 9100,
        kambing_perah: 210,
        domba: 1300,
        sapi_perah: 0,
        sapi_potong: 1752,
        ayam_broiler: 72000,
        ayam_layer: 11000,
        populasi_total: 95152,
        telur_ayam: 10850,
        daging_ayam: 24700,
        daging_sapi: 22000,
        daging_kambing: 6228,
        daging_domba: 1890,
        susu_sapi: 450,
        susu_kambing: 180,
        susu_domba: 60,
        susu_liter: 450,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 84.0,
        last_updated: '13 Okt 2026, 16.00 WIB'
    },
    {
        id: 'somagede',
        nama: 'Somagede',
        kode_kec: '33.02.09',
        zona: 'aman',
        lat: -7.51564,
        lng: 109.35189,
        ayam_potong: 38000,
        ayam_petelur: 7500,
        kambing: 11200,
        kambing_perah: 310,
        domba: 1400,
        sapi_perah: 0,
        sapi_potong: 726,
        ayam_broiler: 38000,
        ayam_layer: 7500,
        populasi_total: 58826,
        telur_ayam: 16800,
        daging_ayam: 20150,
        daging_sapi: 22000,
        daging_kambing: 6912,
        daging_domba: 2240,
        susu_sapi: 225,
        susu_kambing: 230,
        susu_domba: 80,
        susu_liter: 225,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 112.0,
        last_updated: '12 Okt 2026, 17.10 WIB'
    },
    {
        id: 'baturraden',
        nama: 'Baturraden',
        kode_kec: '33.02.22',
        zona: 'aman',
        lat: -7.33287,
        lng: 109.22638,
        ayam_potong: 55000,
        ayam_petelur: 6500,
        kambing: 6500,
        kambing_perah: 920,
        domba: 900,
        sapi_perah: 1453,
        sapi_potong: 589,
        ayam_broiler: 55000,
        ayam_layer: 6500,
        populasi_total: 70942,
        telur_ayam: 14700,
        daging_ayam: 14300,
        daging_sapi: 21000,
        daging_kambing: 6552,
        daging_domba: 3115,
        susu_sapi: 14250,
        susu_kambing: 1450,
        susu_domba: 450,
        susu_liter: 14250,
        pmk: 0,
        lsd: 0,
        poskeswan: 2,
        luas_hmt_ha: 142.0,
        last_updated: '14 Okt 2026, 12.10 WIB'
    },
    {
        id: 'purwojati',
        nama: 'Purwojati',
        kode_kec: '33.02.13',
        zona: 'aman',
        lat: -7.48727,
        lng: 109.1111,
        ayam_potong: 20000,
        ayam_petelur: 3100,
        kambing: 6500,
        kambing_perah: 230,
        domba: 850,
        sapi_perah: 0,
        sapi_potong: 232,
        ayam_broiler: 20000,
        ayam_layer: 3100,
        populasi_total: 30682,
        telur_ayam: 10500,
        daging_ayam: 18200,
        daging_sapi: 20000,
        daging_kambing: 7380,
        daging_domba: 1855,
        susu_sapi: 200,
        susu_kambing: 150,
        susu_domba: 50,
        susu_liter: 200,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 86.0,
        last_updated: '12 Okt 2026, 14.00 WIB'
    },
    {
        id: 'gumelar',
        nama: 'Gumelar',
        kode_kec: '33.02.15',
        zona: 'aman',
        lat: -7.39045,
        lng: 109.00381,
        ayam_potong: 24000,
        ayam_petelur: 3400,
        kambing: 8200,
        kambing_perah: 620,
        domba: 950,
        sapi_perah: 0,
        sapi_potong: 218,
        ayam_broiler: 24000,
        ayam_layer: 3400,
        populasi_total: 36768,
        telur_ayam: 11900,
        daging_ayam: 15600,
        daging_sapi: 18000,
        daging_kambing: 7740,
        daging_domba: 2170,
        susu_sapi: 400,
        susu_kambing: 190,
        susu_domba: 65,
        susu_liter: 400,
        pmk: 1,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 98.0,
        last_updated: '13 Okt 2026, 14.15 WIB'
    },
    {
        id: 'pwt_selatan',
        nama: 'Purwokerto Selatan',
        kode_kec: '33.02.24',
        zona: 'aman',
        lat: -7.44716,
        lng: 109.24871,
        ayam_potong: 12000,
        ayam_petelur: 800,
        kambing: 1200,
        kambing_perah: 80,
        domba: 150,
        sapi_perah: 0,
        sapi_potong: 6,
        ayam_broiler: 12000,
        ayam_layer: 800,
        populasi_total: 14156,
        telur_ayam: 5250,
        daging_ayam: 8840,
        daging_sapi: 8000,
        daging_kambing: 2952,
        daging_domba: 665,
        susu_sapi: 300,
        susu_kambing: 90,
        susu_domba: 30,
        susu_liter: 300,
        pmk: 0,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 35.0,
        last_updated: '11 Okt 2026, 15.20 WIB'
    },
    {
        id: 'pwt_utara',
        nama: 'Purwokerto Utara',
        kode_kec: '33.02.27',
        zona: 'aman',
        lat: -7.40396,
        lng: 109.23803,
        ayam_potong: 11000,
        ayam_petelur: 1100,
        kambing: 1400,
        kambing_perah: 110,
        domba: 180,
        sapi_perah: 14,
        sapi_potong: 15,
        ayam_broiler: 11000,
        ayam_layer: 1100,
        populasi_total: 13709,
        telur_ayam: 3360,
        daging_ayam: 7150,
        daging_sapi: 6500,
        daging_kambing: 2304,
        daging_domba: 525,
        susu_sapi: 475,
        susu_kambing: 60,
        susu_domba: 20,
        susu_liter: 475,
        pmk: 0,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 42.0,
        last_updated: '11 Okt 2026, 15.20 WIB'
    },
    {
        id: 'pwt_barat',
        nama: 'Purwokerto Barat',
        kode_kec: '33.02.25',
        zona: 'aman',
        lat: -7.41934,
        lng: 109.20777,
        ayam_potong: 8000,
        ayam_petelur: 600,
        kambing: 950,
        kambing_perah: 70,
        domba: 100,
        sapi_perah: 0,
        sapi_potong: 6,
        ayam_broiler: 8000,
        ayam_layer: 600,
        populasi_total: 9656,
        telur_ayam: 2940,
        daging_ayam: 5200,
        daging_sapi: 5000,
        daging_kambing: 2088,
        daging_domba: 420,
        susu_sapi: 200,
        susu_kambing: 50,
        susu_domba: 15,
        susu_liter: 200,
        pmk: 0,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 32.0,
        last_updated: '11 Okt 2026, 15.20 WIB'
    },
    {
        id: 'pwt_timur',
        nama: 'Purwokerto Timur',
        kode_kec: '33.02.26',
        zona: 'aman',
        lat: -7.42219,
        lng: 109.24851,
        ayam_potong: 9500,
        ayam_petelur: 900,
        kambing: 1100,
        kambing_perah: 75,
        domba: 120,
        sapi_perah: 0,
        sapi_potong: 16,
        ayam_broiler: 9500,
        ayam_layer: 900,
        populasi_total: 11636,
        telur_ayam: 2450,
        daging_ayam: 4160,
        daging_sapi: 4500,
        daging_kambing: 1764,
        daging_domba: 385,
        susu_sapi: 150,
        susu_kambing: 40,
        susu_domba: 10,
        susu_liter: 150,
        pmk: 0,
        lsd: 0,
        poskeswan: 1,
        luas_hmt_ha: 36.0,
        last_updated: '11 Okt 2026, 15.20 WIB'
    }
];

export const KECAMATAN_LIST: KecamatanData[] = RAW_KECAMATAN_LIST.map((k): KecamatanData => ({
    ...k,
    populasi_total:
        (k.ayam_potong || 0) +
        (k.ayam_petelur || 0) +
        (k.kambing || 0) +
        (k.domba || 0) +
        (k.sapi_perah || 0) +
        (k.sapi_potong || 0) +
        (k.kambing_perah || 0),
    kasus_total: (k.pmk || 0) + (k.lsd || 0),
    kasus_tahun: k.kasus_tahun ?? k.tahun ?? 2026,
    produksi_total:
        (k.daging_sapi || 0) +
        (k.daging_kambing || 0) +
        (k.daging_domba || 0) +
        (k.daging_ayam || 0) +
        (k.susu_sapi || 0) +
        (k.susu_kambing || 0) +
        (k.susu_domba || 0) +
        (k.telur_ayam || 0),
    puskeswan: k.puskeswan ?? k.poskeswan,
    fasilitas_total: (k.poskeswan || 0) + (k.rph || 0),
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

/* BERKAS-UTUH: banyumasData.ts */
