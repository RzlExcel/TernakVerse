<script setup lang="ts">
import { computed, inject, type ComputedRef, type Ref } from 'vue';
import {
    Plus,
    Search,
    X,
    SlidersHorizontal,
    RotateCcw,
    Download,
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    Lock,
} from 'lucide-vue-next';
import { formatAngka, type KecamatanData } from '../../../data/banyumasData';
import { getDesaByKecamatan } from '../../../data/banyumasDesaData';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';

const { can, canAny } = usePermissions();

const props = defineProps<{
    searchQuery: string;
    selectedCategoryFilter: string;
    selectedZonaFilter: string;
    hasActiveFilters: boolean;
    activeFilterCount: number;
    selectedRowIds: string[];
    filteredCount: number;
    paginatedKecamatan: KecamatanData[];
    currentPage: number;
    rowsPerPage: number;
    totalPages: number;
    selectedYear?: number | 'all';
}>();

const emit = defineEmits<{
    (e: 'update:searchQuery', val: string): void;
    (e: 'update:selectedCategoryFilter', val: string): void;
    (e: 'update:selectedZonaFilter', val: string): void;
    (e: 'update:rowsPerPage', val: number): void;
    (e: 'update:currentPage', val: number): void;
    (e: 'openFilterModal'): void;
    (e: 'openExportModal'): void;
    (e: 'resetFilters'): void;
    (e: 'toggleSelectAll'): void;
    (e: 'toggleSelectRow', id: string): void;
    (e: 'startCreateNew'): void;
    (e: 'editKecamatan', kec: KecamatanData): void;
    (e: 'deleteKecamatan', kec: KecamatanData): void;
}>();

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
const fallbackYearDisplay = computed<string>(() => {
    if (props.selectedYear === 'all') {
        return earliestAvailableYear.value === latestAvailableYear.value
            ? String(latestAvailableYear.value)
            : `${earliestAvailableYear.value} - ${latestAvailableYear.value}`;
    }
    return String(props.selectedYear || latestAvailableYear.value);
});

function getCommodityCategoryLabel(kec: KecamatanData, filter: string): string {
    if (filter === 'unggas' || filter === 'ayam_broiler' || filter === 'ayam_potong') {
        return 'Ayam Broiler / Potong';
    }
    if (filter === 'ayam_petelur' || filter === 'ayam_layer') {
        return 'Ayam Layer / Petelur';
    }
    if (filter === 'sapi_perah') {
        return 'Sapi Perah Friesian Holstein';
    }
    if (filter === 'sapi_potong') {
        return 'Sapi Potong Unggul';
    }
    if (filter === 'kambing' || filter === 'kambing_potong') {
        return 'Kambing Potong';
    }
    if (filter === 'kambing_perah') {
        return 'Kambing Perah';
    }
    if (filter === 'domba') {
        return 'Domba Potong & Wol';
    }
    if (filter === 'kambing_domba') {
        return 'Kambing & Domba Potong';
    }

    // filter === 'semua' or fallback: determine dominant commodity
    const ayam = kec.ayam_broiler ?? kec.ayam_potong ?? 0;
    const ayamPetelur = kec.ayam_layer ?? kec.ayam_petelur ?? 0;
    const sapiPerah = kec.sapi_perah || 0;
    const sapiPotong = kec.sapi_potong || 0;
    const kambing = kec.kambing || 0;
    const kambingPerah = kec.kambing_perah || 0;
    const domba = kec.domba || 0;

    const maxVal = Math.max(ayam, ayamPetelur, sapiPerah, sapiPotong, kambing, kambingPerah, domba);
    if (maxVal === ayam && ayam > 0) {
        return 'Unggas / Ayam Broiler (Dominan)';
    }
    if (maxVal === ayamPetelur && ayamPetelur > 0) {
        return 'Ayam Layer / Petelur (Dominan)';
    }
    if (maxVal === sapiPerah && sapiPerah > 0) {
        return 'Sapi Perah Friesian Holstein (Dominan)';
    }
    if (maxVal === sapiPotong && sapiPotong > 0) {
        return 'Sapi Potong Unggul (Dominan)';
    }
    if (maxVal === kambing && kambing > 0) {
        return 'Kambing Potong (Dominan)';
    }
    if (maxVal === kambingPerah && kambingPerah > 0) {
        return 'Kambing Perah (Dominan)';
    }
    if (maxVal === domba && domba > 0) {
        return 'Domba Potong (Dominan)';
    }

    return 'Komoditas Campuran';
}

function getCommodityPopulation(kec: KecamatanData, filter: string): number {
    if (filter === 'unggas' || filter === 'ayam_broiler' || filter === 'ayam_potong') {
        return kec.ayam_broiler ?? kec.ayam_potong ?? 0;
    }
    if (filter === 'ayam_petelur' || filter === 'ayam_layer') {
        return kec.ayam_layer ?? kec.ayam_petelur ?? 0;
    }
    if (filter === 'sapi_perah') {
        return kec.sapi_perah || 0;
    }
    if (filter === 'sapi_potong') {
        return kec.sapi_potong || 0;
    }
    if (filter === 'kambing' || filter === 'kambing_potong') {
        return kec.kambing || 0;
    }
    if (filter === 'kambing_perah') {
        return kec.kambing_perah || 0;
    }
    if (filter === 'domba') {
        return kec.domba || 0;
    }
    if (filter === 'kambing_domba') {
        return (kec.kambing || 0) + (kec.domba || 0);
    }

    // filter === 'semua'
    const ayam = kec.ayam_broiler ?? kec.ayam_potong ?? 0;
    const ayamPetelur = kec.ayam_layer ?? kec.ayam_petelur ?? 0;
    const ruminansia =
        (kec.sapi_potong || 0) +
        (kec.sapi_perah || 0) +
        (kec.kambing || 0) +
        (kec.kambing_perah || 0) +
        (kec.domba || 0);
    return kec.populasi_total ?? (ruminansia + ayam + ayamPetelur);
}

function getCommoditySubDetails(kec: KecamatanData): string {
    return `Sapi: ${formatAngka(kec.sapi_potong || 0)} Ptg, ${formatAngka(kec.sapi_perah || 0)} Prh | Kambing: ${formatAngka(kec.kambing || 0)} (Perah: ${formatAngka(kec.kambing_perah || 0)}) | Domba: ${formatAngka(kec.domba || 0)} | Ayam: ${formatAngka(kec.ayam_potong ?? kec.ayam_broiler ?? 0)} Ptg, ${formatAngka(kec.ayam_petelur ?? kec.ayam_layer ?? 0)} Tlr`;
}
</script>

<template>
    <div class="w-full space-y-4">
        <!-- Breadcrumbs -->
        <div class="text-xs font-semibold text-[#6E776D] dark:text-[#858585]">
            Beranda &gt; Katalog Komoditas &gt; Basis Data Wilayah
        </div>

        <!-- Header & Tombol Aksi + TAMBAH DATA BARU -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 w-full">
            <div>
                <h1 class="font-display font-extrabold text-2xl tracking-tight text-[#171B17] dark:text-[#F5F5F5]">
                    Katalog Komoditas &amp; Bibit Ternak
                </h1>
                <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] mt-0.5">
                    Kelola data rumpun ternak sapi perah FH, sapi potong, kambing, domba, unggas/ayam broiler, dan status risiko penyakit 27 kecamatan
                </p>
            </div>

            <button
                v-if="canAny(['population.create', 'disease.create'])"
                type="button"
                @click="emit('startCreateNew')"
                class="bg-emerald-600 hover:bg-emerald-500 text-white font-semibold px-4 py-2.5 rounded-lg text-xs flex items-center gap-2 shadow-sm transition-colors self-start sm:self-auto cursor-pointer"
            >
                <Plus class="w-4 h-4 stroke-[2.5]" />
                <span>Tambah Komoditas Baru</span>
            </button>
        </div>

        <!-- CONTAINER TABEL (AgriTech Slate & Emerald) -->
        <div class="w-full bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl overflow-hidden shadow-sm">
            <!-- Header Kontrol Tabel -->
            <div class="p-3.5 md:p-4 border-b border-[#E0E4DD] dark:border-[#1E1E1E] flex flex-wrap xl:flex-nowrap items-center justify-between gap-3 w-full bg-[#F4F5F2] dark:bg-[#141414] select-none">
                <!-- SISI KIRI: Search + Dropdown Filter + Reset Filter -->
                <div class="flex flex-wrap items-center gap-2.5 flex-1 min-w-0">
                    <!-- 1. Search Bar -->
                    <div class="relative w-full sm:w-72 flex-shrink-0">
                        <Search class="w-4 h-4 absolute left-3.5 top-1/2 -translate-y-1/2 text-[#6E776D] dark:text-[#858585] pointer-events-none" />
                        <input
                            :value="props.searchQuery"
                            @input="emit('update:searchQuery', ($event.target as HTMLInputElement).value)"
                            type="text"
                            placeholder="Cari nama atau kode komoditas"
                            class="w-full h-9 bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg pl-9 pr-8 text-xs text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#858585] outline-none focus:border-[#00D084] focus:ring-1 focus:ring-[#00D084] transition-colors"
                        />
                        <button
                            v-if="props.searchQuery"
                            type="button"
                            @click="emit('update:searchQuery', '')"
                            class="absolute right-3 top-1/2 -translate-y-1/2 text-[#6E776D] dark:text-[#858585] hover:text-rose-500 dark:hover:text-rose-400 transition-colors cursor-pointer"
                            title="Hapus kata kunci pencarian"
                            aria-label="Hapus kata kunci pencarian"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>

                    <!-- 2. Dropdown Filter Kategori Komoditas Ternak -->
                    <div v-if="can('population.view')" class="relative w-full sm:w-48 flex-shrink-0">
                        <select
                            :value="props.selectedCategoryFilter"
                            @change="emit('update:selectedCategoryFilter', ($event.target as HTMLSelectElement).value)"
                            class="w-full h-9 bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg pl-3 pr-7 text-xs font-medium text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] cursor-pointer transition-colors appearance-none truncate"
                            title="Filter Kategori Komoditas"
                        >
                            <option value="semua" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Semua Kategori</option>
                            <option value="sapi_potong" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Sapi Potong (&gt;500)</option>
                            <option value="sapi_perah" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Sapi Perah (&gt;50)</option>
                            <option value="kambing" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Kambing Potong (&gt;1rb)</option>
                            <option value="kambing_perah" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Kambing Perah (&gt;200)</option>
                            <option value="domba" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Domba (&gt;500)</option>
                            <option value="unggas" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Ayam Broiler / Potong (&gt;5rb)</option>
                            <option value="ayam_petelur" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Ayam Layer / Petelur (&gt;1rb)</option>
                        </select>
                        <ChevronDown class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[#6E776D] dark:text-[#858585] w-3.5 h-3.5" />
                    </div>

                    <!-- 3. Dropdown Filter Status Risiko Penyakit -->
                    <div v-if="can('disease.view')" class="relative w-full sm:w-44 flex-shrink-0">
                        <select
                            :value="props.selectedZonaFilter"
                            @change="emit('update:selectedZonaFilter', ($event.target as HTMLSelectElement).value)"
                            class="w-full h-9 bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg pl-3 pr-7 text-xs font-medium text-[#171B17] dark:text-[#F5F5F5] outline-none focus:border-[#00D084] cursor-pointer transition-colors appearance-none truncate"
                            title="Filter Status Risiko Penyakit"
                        >
                            <option value="semua" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Semua Status Risiko</option>
                            <option value="bahaya" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Zona Merah (Bahaya)</option>
                            <option value="waspada" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Zona Kuning (Waspada)</option>
                            <option value="aman" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">Zona Hijau (Aman)</option>
                        </select>
                        <ChevronDown class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[#6E776D] dark:text-[#858585] w-3.5 h-3.5" />
                    </div>

                    <!-- 4. Tombol Buka Modal Parameter Filter Lanjutan -->
                    <button
                        type="button"
                        @click="emit('openFilterModal')"
                        class="h-9 px-3 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] text-xs font-medium text-[#171B17] dark:text-[#F5F5F5] hover:border-[#00D084] flex items-center gap-1.5 transition-colors select-none flex-shrink-0 cursor-pointer"
                        title="Buka panel parameter filter lanjutan"
                    >
                        <SlidersHorizontal class="w-3.5 h-3.5 text-emerald-500 dark:text-[#00D084] flex-shrink-0" />
                        <span>Filter Lanjutan</span>
                    </button>

                    <!-- 5. Tombol Reset Filter -->
                    <button
                        v-if="props.hasActiveFilters"
                        type="button"
                        @click="emit('resetFilters')"
                        class="h-9 px-3 rounded-lg border border-rose-300 dark:border-rose-500/40 bg-rose-50 dark:bg-rose-500/10 text-xs font-medium text-rose-600 dark:text-rose-300 hover:bg-rose-100 dark:hover:bg-rose-500/20 flex items-center gap-1.5 transition-colors select-none whitespace-nowrap flex-shrink-0 cursor-pointer"
                        title="Reset semua filter"
                    >
                        <RotateCcw class="w-3.5 h-3.5 flex-shrink-0" />
                        <span class="font-mono tabular-nums">Reset ({{ props.activeFilterCount }})</span>
                    </button>
                </div>

                <!-- SISI KANAN: Fitur Export CSV / Excel -->
                <div v-if="canAny(['population.export', 'disease.export'])" class="flex items-center gap-2 flex-shrink-0">
                    <button
                        type="button"
                        @click="emit('openExportModal')"
                        class="h-9 px-3 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] hover:border-[#00D084] flex items-center gap-2 transition-colors whitespace-nowrap cursor-pointer"
                        title="Ekspor data peternakan ke berkas CSV atau Excel"
                    >
                        <Download class="w-3.5 h-3.5 text-emerald-500 dark:text-[#00D084]" />
                        <span>Ekspor</span>
                        <span class="text-[10px] text-[#6E776D] dark:text-[#858585] font-mono tabular-nums">
                            ({{ props.selectedRowIds.length > 0 ? props.selectedRowIds.length : props.filteredCount }})
                        </span>
                    </button>
                </div>
            </div>

            <!-- TABEL DATA -->
            <div class="w-full overflow-x-auto">
                <table class="w-full text-left text-xs font-ui">
                    <thead>
                        <tr class="border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#181818] text-[#6E776D] dark:text-[#B3B3B3] text-[11px] font-bold uppercase tracking-wider select-none">
                            <th class="py-3 px-4 w-12">
                                <input
                                    type="checkbox"
                                    :checked="props.selectedRowIds.length > 0 && props.selectedRowIds.length === props.paginatedKecamatan.length"
                                    @change="emit('toggleSelectAll')"
                                    aria-label="Pilih semua baris"
                                    class="w-4 h-4 rounded bg-white dark:bg-[#141414] border border-[#E0E4DD] dark:border-[#292929] text-[#00D084] focus:ring-0 cursor-pointer"
                                />
                            </th>
                            <th class="py-3 px-4 text-[#444C43] dark:text-[#B3B3B3]">KOMODITAS / KECAMATAN</th>
                            <th class="py-3 px-4 text-[#444C43] dark:text-[#B3B3B3]">KATEGORI</th>
                            <th class="py-3 px-4 text-[#444C43] dark:text-[#B3B3B3]">POPULASI (EKOR)</th>
                            <th class="py-3 px-4 text-[#444C43] dark:text-[#B3B3B3]">TAHUN</th>
                            <th class="py-3 px-4 text-[#444C43] dark:text-[#B3B3B3]">STATUS RISIKO PENYAKIT</th>
                            <th class="py-3 px-4 text-[#444C43] dark:text-[#B3B3B3]">TERAKHIR DIPERBARUI</th>
                            <th class="py-3 px-4 text-right text-[#444C43] dark:text-[#B3B3B3]">AKSI</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E0E4DD] dark:divide-[#1E1E1E]">
                        <tr
                            v-for="kec in props.paginatedKecamatan"
                            :key="kec.id"
                            :class="[
                                props.selectedRowIds.includes(kec.id)
                                    ? 'bg-[#171B17] text-white dark:bg-[#1E1E1E] dark:text-[#F5F5F5]'
                                    : 'hover:bg-[#EDEFEB] dark:hover:bg-[#181818]',
                                'transition-colors'
                            ]"
                        >
                            <!-- Checkbox -->
                            <td class="py-3.5 px-4">
                                <input
                                    type="checkbox"
                                    :checked="props.selectedRowIds.includes(kec.id)"
                                    @change="emit('toggleSelectRow', kec.id)"
                                    :aria-label="'Pilih ' + kec.nama"
                                    class="w-4 h-4 rounded bg-white dark:bg-[#141414] border border-[#E0E4DD] dark:border-[#292929] text-[#00D084] focus:ring-0 cursor-pointer"
                                />
                            </td>

                            <!-- Nama Kecamatan + Kode + Desa -->
                            <td class="py-3.5 px-4">
                                <div
                                    class="font-bold text-sm"
                                    :class="props.selectedRowIds.includes(kec.id) ? 'text-white' : 'text-[#171B17] dark:text-[#F5F5F5]'"
                                >
                                    {{ kec.nama }}
                                </div>
                                <div
                                    class="text-[11px] mt-0.5 flex items-center gap-1.5 font-mono tabular-nums"
                                    :class="props.selectedRowIds.includes(kec.id) ? 'text-white/70' : 'text-[#6E776D] dark:text-[#858585]'"
                                >
                                    <span>KODE: {{ kec.kode_kec }}</span>
                                    <span>•</span>
                                    <span>{{ getDesaByKecamatan(kec.id).length }} Desa</span>
                                </div>
                            </td>

                            <!-- Category -->
                            <td class="py-3.5 px-4">
                                <span
                                    class="font-medium"
                                    :class="props.selectedRowIds.includes(kec.id) ? 'text-white/90' : 'text-[#444C43] dark:text-[#B3B3B3]'"
                                >
                                    {{ getCommodityCategoryLabel(kec, props.selectedCategoryFilter) }}
                                </span>
                            </td>

                            <!-- Populasi Ekor -->
                            <td class="py-3.5 px-4 font-mono tabular-nums">
                                <template v-if="can('population.view')">
                                    <div
                                        class="font-bold text-xs"
                                        :class="props.selectedRowIds.includes(kec.id) ? 'text-white' : 'text-[#171B17] dark:text-[#F5F5F5]'"
                                    >
                                        {{ formatAngka(getCommodityPopulation(kec, props.selectedCategoryFilter)) }} ekor
                                    </div>
                                    <div
                                        class="text-[10px] mt-0.5 tracking-tight"
                                        :class="props.selectedRowIds.includes(kec.id) ? 'text-white/70' : 'text-[#6E776D] dark:text-[#858585]'"
                                        :title="getCommoditySubDetails(kec)"
                                    >
                                        {{ getCommoditySubDetails(kec) }}
                                    </div>
                                </template>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-[10px] font-semibold font-ui border border-[#E0E4DD] dark:border-[#292929] bg-[#F4F5F2] dark:bg-[#181818] text-[#6E776D] dark:text-[#858585]"
                                >
                                    <Lock class="w-3 h-3" />
                                    <span>Populasi Terkunci</span>
                                </span>
                            </td>

                            <!-- Year -->
                            <td
                                class="py-3.5 px-4 font-mono tabular-nums"
                                :class="props.selectedRowIds.includes(kec.id) ? 'text-white/70' : 'text-[#6E776D] dark:text-[#858585]'"
                            >
                                {{ kec.tahun ? `${kec.tahun} TW ${kec.triwulan || 1}` : fallbackYearDisplay }}
                            </td>

                            <!-- Status Risiko Penyakit -->
                            <td class="py-3.5 px-4">
                                <template v-if="can('disease.view')">
                                    <span
                                        v-if="kec.zona === 'aman'"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase border border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-400"
                                    >
                                        AKTIF / AMAN
                                    </span>
                                    <span
                                        v-else-if="kec.zona === 'waspada'"
                                        class="inline-flex items-center px-2.5 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase border border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-400"
                                    >
                                        WASPADA
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center px-2.5 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase border border-rose-500/30 bg-rose-500/10 text-rose-700 dark:text-rose-400"
                                    >
                                        BAHAYA
                                    </span>
                                </template>
                                <span
                                    v-else
                                    class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded text-[10px] font-semibold border border-[#E0E4DD] dark:border-[#292929] bg-[#F4F5F2] dark:bg-[#181818] text-[#6E776D] dark:text-[#858585]"
                                >
                                    <Lock class="w-3 h-3" />
                                    <span>Wabah Terkunci</span>
                                </span>
                            </td>

                            <!-- Updated At -->
                            <td
                                class="py-3.5 px-4 text-xs font-mono tabular-nums"
                                :class="props.selectedRowIds.includes(kec.id) ? 'text-white/70' : 'text-[#6E776D] dark:text-[#858585]'"
                            >
                                {{ kec.last_updated }}
                            </td>

                            <!-- Actions -->
                            <td class="py-3.5 px-4 text-right">
                                <div class="flex items-center justify-end gap-3 font-semibold text-xs">
                                    <button
                                        v-if="canAny(['population.update', 'disease.update'])"
                                        type="button"
                                        @click="emit('editKecamatan', kec)"
                                        class="transition-colors cursor-pointer"
                                        :class="props.selectedRowIds.includes(kec.id) ? 'text-[#00D084]' : 'text-emerald-600 dark:text-[#00D084] hover:text-emerald-500 dark:hover:text-emerald-300'"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        v-if="canAny(['population.delete', 'disease.delete'])"
                                        type="button"
                                        @click="emit('deleteKecamatan', kec)"
                                        class="transition-colors cursor-pointer"
                                        :class="props.selectedRowIds.includes(kec.id) ? 'text-rose-300' : 'text-rose-600 dark:text-rose-400 hover:text-rose-500 dark:hover:text-rose-300'"
                                        title="Hapus Data"
                                    >
                                        Hapus
                                    </button>
                                    <span
                                        v-if="!canAny(['population.update', 'disease.update']) && !canAny(['population.delete', 'disease.delete'])"
                                        class="text-[11px] font-medium"
                                        :class="props.selectedRowIds.includes(kec.id) ? 'text-white/60' : 'text-[#6E776D] dark:text-[#858585]'"
                                    >
                                        Read-Only
                                    </span>
                                </div>
                            </td>
                        </tr>

                        <tr v-if="props.paginatedKecamatan.length === 0">
                            <td colspan="8" class="text-center py-10 text-[#6E776D] dark:text-[#858585]">
                                Tidak ada data komoditas yang sesuai pencarian.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- FOOTER TABEL -->
            <div class="p-3.5 md:p-4 border-t border-[#E0E4DD] dark:border-[#1E1E1E] flex flex-col sm:flex-row items-center justify-between gap-3 text-xs text-[#6E776D] dark:text-[#858585] w-full bg-[#F4F5F2] dark:bg-[#141414]">
                <div class="font-medium font-mono tabular-nums text-[#6E776D] dark:text-[#858585]">
                    Menampilkan {{ props.filteredCount === 0 ? 0 : (props.currentPage - 1) * props.rowsPerPage + 1 }} - {{ Math.min(props.currentPage * props.rowsPerPage, props.filteredCount) }} dari {{ props.filteredCount }} data
                </div>

                <div class="flex flex-wrap items-center justify-center sm:justify-end gap-3 max-w-full">
                    <div class="flex items-center gap-2 bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] px-3 py-1 rounded-lg text-[#6E776D] dark:text-[#B3B3B3]">
                        <span>Baris per halaman</span>
                        <select
                            :value="props.rowsPerPage"
                            @change="emit('update:rowsPerPage', Number(($event.target as HTMLSelectElement).value))"
                            class="bg-transparent text-[#171B17] dark:text-[#F5F5F5] font-semibold font-mono tabular-nums outline-none cursor-pointer"
                        >
                            <option :value="5" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">5</option>
                            <option :value="10" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">10</option>
                            <option :value="20" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">20</option>
                            <option :value="50" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">50</option>
                        </select>
                    </div>

                    <!-- Pagination Controls -->
                    <div class="flex flex-wrap items-center justify-center gap-1.5 font-mono tabular-nums">
                        <button
                            type="button"
                            @click="emit('update:currentPage', Math.max(1, props.currentPage - 1))"
                            :disabled="props.currentPage === 1"
                            class="h-8 w-8 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] text-[#444C43] dark:text-[#B3B3B3] hover:bg-[#EDEFEB] dark:hover:bg-[#282828] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer text-xs flex items-center justify-center transition-colors"
                            aria-label="Halaman sebelumnya"
                        >
                            <ChevronLeft class="w-3.5 h-3.5" />
                        </button>

                        <template v-for="p in props.totalPages" :key="p">
                            <button
                                v-if="props.totalPages <= 7 || Math.abs(p - props.currentPage) <= 1 || p === 1 || p === props.totalPages"
                                type="button"
                                @click="emit('update:currentPage', p)"
                                :class="[
                                    p === props.currentPage
                                        ? 'bg-[#171B17] text-white font-bold border-[#171B17] dark:bg-[#181818] dark:text-[#00D084] dark:border-[#00D084]'
                                        : 'bg-white dark:bg-[#181818] text-[#444C43] dark:text-[#B3B3B3] border border-[#E0E4DD] dark:border-[#1E1E1E] hover:bg-[#EDEFEB] dark:hover:bg-[#282828]',
                                    'h-8 w-8 px-2 rounded-lg border text-xs cursor-pointer transition-colors flex items-center justify-center'
                                ]"
                            >
                                {{ p }}
                            </button>
                            <span
                                v-else-if="(p === 2 && props.currentPage > 3) || (p === props.totalPages - 1 && props.currentPage < props.totalPages - 2)"
                                class="px-1 text-[#6E776D] dark:text-[#858585] text-xs"
                            >
                                ...
                            </span>
                        </template>

                        <button
                            type="button"
                            @click="emit('update:currentPage', Math.min(props.totalPages, props.currentPage + 1))"
                            :disabled="props.currentPage === props.totalPages"
                            class="h-8 w-8 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-white dark:bg-[#181818] text-[#444C43] dark:text-[#B3B3B3] hover:bg-[#EDEFEB] dark:hover:bg-[#282828] disabled:opacity-40 disabled:cursor-not-allowed cursor-pointer text-xs flex items-center justify-center transition-colors"
                            aria-label="Halaman selanjutnya"
                        >
                            <ChevronRight class="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
