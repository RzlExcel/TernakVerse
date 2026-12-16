<script setup lang="ts">
import { ref, computed } from 'vue';
import { FileDown, FileText, Compass, Layers, Download, Lock } from 'lucide-vue-next';
import type { KecamatanData } from '../../../data/banyumasData';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';

const { can } = usePermissions();

const props = withDefaults(defineProps<{
    kecamatanList?: KecamatanData[];
    selectedYear?: number | 'all';
}>(), {
    kecamatanList: () => [],
    selectedYear: () => new Date().getFullYear(),
});

const emit = defineEmits<{
    (e: 'showToast', msg: string): void;
}>();

const resolvedExportYear = computed<number>(() => {
    return props.selectedYear && props.selectedYear !== 'all'
        ? props.selectedYear
        : new Date().getFullYear();
});

const selectedTriwulan = ref<'all' | 1 | 2 | 3 | 4>('all');

const periodBadgeLabel = computed<string>(() => {
    return selectedTriwulan.value === 'all'
        ? `Tahun ${resolvedExportYear.value}`
        : `Tahun ${resolvedExportYear.value} · TW ${selectedTriwulan.value}`;
});

function buildExportPeriodQuery(tahun: number): string {
    const params = new URLSearchParams();
    params.set('tahun', String(tahun));
    if (selectedTriwulan.value !== 'all') {
        params.set('triwulan', String(selectedTriwulan.value));
    }
    return params.toString();
}

// --------------------------------------------------------
// 1. GENERATOR EXCEL MULTI-SHEET (.XLSX LIVE DATABASE)
// --------------------------------------------------------
function downloadMultiSheetExcel(): void {
    if (!can('reports.export_excel')) return;
    const tahun = resolvedExportYear.value;
    const periodLabel = selectedTriwulan.value === 'all' ? `Tahun ${tahun}` : `Tahun ${tahun} TW ${selectedTriwulan.value}`;
    emit('showToast', `Mengunduh Buku Kerja Excel Multi-Sheet (.xlsx) ${periodLabel}...`);
    window.location.href = `/internal/laporan/ekspor-excel?${buildExportPeriodQuery(tahun)}`;
}

// --------------------------------------------------------
// 2. GENERATOR RINGKASAN EKSEKUTIF (PDF RESMI)
// --------------------------------------------------------
function downloadRingkasanEksekutif(): void {
    if (!can('reports.export_pdf')) return;
    const tahun = resolvedExportYear.value;
    const periodLabel = selectedTriwulan.value === 'all' ? `Tahun ${tahun}` : `Tahun ${tahun} TW ${selectedTriwulan.value}`;
    emit('showToast', `Mengunduh Laporan Resmi Eksekutif PDF ${periodLabel}...`);
    window.location.href = `/internal/laporan/ekspor-pdf?${buildExportPeriodQuery(tahun)}`;
}

// --------------------------------------------------------
// 3. GENERATOR METADATA GEOSPASIAL ISO 19115 (XML)
// --------------------------------------------------------
function downloadMetadataXml(): void {
    if (!can('reports.export_iso_xml')) return;
    const tahun = resolvedExportYear.value;
    emit('showToast', `Mengunduh Keterangan Peta Geoportal (.xml) Tahun ${tahun}...`);
    window.location.href = `/api/v1/internal/admin/geospasial/metadata-iso?tahun=${tahun}`;
}

// --------------------------------------------------------
// 4. GENERATOR PAKET SPASIAL KUGI (GEOJSON)
// --------------------------------------------------------
function downloadGeoJsonKugi(): void {
    if (!can('reports.export_kugi')) return;
    const tahun = resolvedExportYear.value;
    emit('showToast', `Mengunduh Data Peta Wilayah (.geojson) Tahun ${tahun}...`);
    window.location.href = `/api/v1/internal/admin/geospasial/ekspor-kugi?tahun=${tahun}`;
}
</script>

<template>
    <div class="w-full space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3">
            <div>
                <h1 class="font-display font-extrabold text-2xl md:text-3xl tracking-tight text-[#171B17] dark:text-[#F5F5F5]">
                    Ekspor Laporan &amp; Data Wilayah
                </h1>
                <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] mt-1">
                    Unduh laporan resmi, rekap data peternakan, dan data peta wilayah Kabupaten Banyumas
                </p>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <label for="laporan-triwulan-select" class="text-xs font-semibold text-[#6E776D] dark:text-[#B3B3B3] whitespace-nowrap">
                    Periode Triwulan:
                </label>
                <select
                    id="laporan-triwulan-select"
                    v-model="selectedTriwulan"
                    aria-label="Filter Triwulan Laporan"
                    class="h-9 px-3 rounded-lg text-xs font-semibold bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#00D084] cursor-pointer"
                >
                    <option value="all">Semua (Tahunan)</option>
                    <option :value="1">TW 1 (Jan–Mar)</option>
                    <option :value="2">TW 2 (Apr–Jun)</option>
                    <option :value="3">TW 3 (Jul–Sep)</option>
                    <option :value="4">TW 4 (Okt–Des)</option>
                </select>
            </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 w-full">
            <!-- Kartu 1: Laporan Excel Multi-Sheet -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2.5 text-emerald-600 dark:text-[#00D084]">
                            <FileDown class="w-5 h-5 shrink-0" />
                            <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Rekap Data Lengkap (.xlsx)</h3>
                        </div>
                        <span class="text-[10px] font-mono font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/10 text-emerald-700 dark:text-[#00D084] border border-emerald-500/30">
                            {{ periodBadgeLabel }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Buku kerja Excel resmi (<span class="font-mono font-semibold text-[#171B17] dark:text-[#F5F5F5]">.xlsx</span>) dari data terkini memuat <span class="font-mono tabular-nums text-[#171B17] dark:text-[#F5F5F5] font-semibold">5</span> lembar terpisah: Ringkasan Eksekutif, Populasi <span class="font-mono tabular-nums text-[#171B17] dark:text-[#F5F5F5] font-semibold">27</span> Kecamatan, Produksi Peternakan, Kewaspadaan Penyakit, dan Sebaran Fasilitas RPH.
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_excel')"
                        @click="downloadMultiSheetExcel"
                        class="w-full h-10 rounded-lg bg-[#171B17] dark:bg-[#00D084] hover:bg-[#2A2E2A] dark:hover:bg-[#00B98B] text-white dark:text-[#090909] text-xs font-bold flex items-center justify-center gap-2 transition-colors cursor-pointer shadow-xs disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_excel')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_excel') ? `Unduh Excel Multi-Sheet (.xlsx)` : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_excel')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor Excel (<span class="font-mono">reports.export_excel</span>).
                    </p>
                </div>
            </div>

            <!-- Kartu 2: Dokumen PDF Resmi -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <div class="flex items-center gap-2.5 text-teal-600 dark:text-teal-400">
                            <FileText class="w-5 h-5 shrink-0" />
                            <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Ringkasan Eksekutif + Lampiran Produksi (PDF A4 Landscape)</h3>
                        </div>
                        <span class="text-[10px] font-mono font-semibold uppercase tracking-wider px-2 py-0.5 rounded bg-teal-500/10 text-teal-700 dark:text-teal-300 border border-teal-500/30">
                            {{ periodBadgeLabel }}
                        </span>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Dokumen resmi berstempel dinas format PDF A4 Landscape memuat Ringkasan Eksekutif, indikator utama, analisis zona risiko penyakit, Lampiran Produksi (daging, telur, susu), dan lembar pengesahan.
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_pdf')"
                        @click="downloadRingkasanEksekutif"
                        class="w-full h-10 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-teal-500/30 hover:border-teal-500 text-teal-700 dark:text-teal-400 hover:text-teal-800 dark:hover:text-teal-300 text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_pdf')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_pdf') ? 'Unduh Laporan Resmi Eksekutif (PDF)' : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_pdf')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor PDF (<span class="font-mono">reports.export_pdf</span>).
                    </p>
                </div>
            </div>

            <!-- Kartu 3: Metadata ISO 19115 XML -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center gap-2.5 text-amber-600 dark:text-amber-400">
                        <Compass class="w-5 h-5 shrink-0" />
                        <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Keterangan Peta untuk Geoportal (.xml)</h3>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Berkas keterangan standar untuk sinkronisasi otomatis katalog peta ke Geoportal Kabupaten Banyumas (format <span class="font-mono">.xml</span>).
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_iso_xml')"
                        @click="downloadMetadataXml"
                        class="w-full h-10 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-amber-500/30 hover:border-amber-500 text-amber-700 dark:text-amber-400 hover:text-amber-800 dark:hover:text-amber-300 text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_iso_xml')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_iso_xml') ? 'Unduh Keterangan Peta (.xml)' : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_iso_xml')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor Keterangan Peta (<span class="font-mono">reports.export_iso_xml</span>).
                    </p>
                </div>
            </div>

            <!-- Kartu 4: Shapefile KUGI (.zip / GeoJSON) -->
            <div class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 space-y-3 hover:border-emerald-500/40 dark:hover:border-[#00D084]/40 transition-colors shadow-sm flex flex-col justify-between">
                <div class="space-y-3">
                    <div class="flex items-center gap-2.5 text-emerald-600 dark:text-[#00D084]">
                        <Layers class="w-5 h-5 shrink-0" />
                        <h3 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">Data Peta Batas Wilayah Peternakan (.geojson)</h3>
                    </div>
                    <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] leading-relaxed">
                        Data peta batas wilayah beserta atribut peternakan 27 kecamatan untuk aplikasi pemetaan resmi pemerintah (format <span class="font-mono">.geojson</span>).
                    </p>
                </div>
                <div class="space-y-2 pt-1">
                    <button
                        type="button"
                        :disabled="!can('reports.export_kugi')"
                        @click="downloadGeoJsonKugi"
                        class="w-full h-10 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-emerald-500/30 hover:border-[#00D084] text-emerald-700 dark:text-[#00D084] hover:text-emerald-800 dark:hover:text-emerald-300 text-xs font-semibold flex items-center justify-center gap-2 transition-colors cursor-pointer disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <Lock v-if="!can('reports.export_kugi')" class="w-3.5 h-3.5" />
                        <Download v-else class="w-4 h-4" />
                        <span>{{ can('reports.export_kugi') ? 'Unduh Data Peta Wilayah (.geojson)' : 'Akses Dibatasi' }}</span>
                    </button>
                    <p v-if="!can('reports.export_kugi')" class="text-[11px] text-amber-600 dark:text-amber-400">
                        Akses Dibatasi: Peran Anda tidak memiliki izin ekspor Data Peta Wilayah (<span class="font-mono">reports.export_kugi</span>).
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
