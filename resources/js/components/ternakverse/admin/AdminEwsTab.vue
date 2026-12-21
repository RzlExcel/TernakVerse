<script setup lang="ts">
import { computed, inject } from 'vue';
import { ShieldAlert, RotateCcw, Bell, Lock, Save } from 'lucide-vue-next';
import type { KecamatanData } from '../../../data/banyumasData';
import type { EwsParameters, AdminEwsControls } from '../../../composables/ternakverse/admin/useAdminPortal';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';

const { can, canAny } = usePermissions();

const props = defineProps<{
    ewsParams: EwsParameters;
    kecamatanList: KecamatanData[];
    selectedYear?: number | 'all';
}>();

const ewsControls = inject<AdminEwsControls | null>('adminEwsControls', null);
const parameterRows = computed(() => ewsControls?.ewsParameterRows.value ?? []);
const selectedParameterId = computed(() => ewsControls?.selectedEwsParameterId.value ?? null);
const selectedParameter = computed(() =>
    parameterRows.value.find(row => row.id === selectedParameterId.value) ?? null
);

function handleSelectParameter(id: number): void {
    ewsControls?.selectEwsParameter(id);
}

const displayYearLabel = computed(() => {
    if (props.selectedYear === 'all') {
        return 'Semua Periode';
    }
    return `Tahun ${props.selectedYear ?? new Date().getFullYear()}`;
});

const emit = defineEmits<{
    (e: 'saveThresholds'): void;
    (e: 'recalculate'): void;
    (e: 'broadcastAlert'): void;
}>();
</script>

<template>
    <div class="w-full space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h1 class="font-display font-bold text-2xl md:text-3xl tracking-tight text-[#171B17] dark:text-[#F5F5F5]">
                    Monitoring Kewaspadaan Dini Wabah (EWS)
                </h1>
                <p class="text-xs text-[#6E776D] dark:text-[#B3B3B3] mt-1">
                    Sistem Peringatan Dini Penyakit Mulut dan Kuku (PMK) &amp; Lumpy Skin Disease (LSD)
                </p>
            </div>
            <button
                v-if="canAny(['ews.manage_threshold', 'ews.recalculate'])"
                type="button"
                @click="emit('broadcastAlert')"
                class="h-9 px-4 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/30 text-rose-700 dark:text-rose-300 text-xs font-semibold flex items-center gap-2 self-start sm:self-auto transition-colors cursor-pointer"
            >
                <Bell class="w-3.5 h-3.5 text-rose-600 dark:text-rose-400" />
                <span>Siarkan Peringatan Zona Merah</span>
            </button>
        </div>

        <!-- Parameter Konfigurasi Ambang Batas -->
        <div class="w-full bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 shadow-sm space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-[#E0E4DD] dark:border-[#1E1E1E]">
                <div>
                    <h3 class="font-display font-bold text-lg text-[#171B17] dark:text-[#F5F5F5] flex items-center gap-2">
                        <ShieldAlert class="w-5 h-5 text-[#00D084]" />
                        <span>Konfigurasi Ambang Batas Zonasi Risiko</span>
                    </h3>
                    <p v-if="selectedParameter" class="text-[11px] text-[#6E776D] dark:text-[#B3B3B3] mt-0.5">
                        Penyakit aktif: <span class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">{{ selectedParameter.penyakit_kode }} — {{ selectedParameter.penyakit_nama }}</span>
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2 self-start sm:self-auto">
                    <button
                        type="button"
                        :disabled="!can('ews.manage_threshold')"
                        @click="can('ews.manage_threshold') && emit('saveThresholds')"
                        class="h-9 px-4 rounded-lg border text-xs font-bold flex items-center gap-1.5 transition-colors shadow-xs"
                        :class="
                            can('ews.manage_threshold')
                                ? 'bg-white dark:bg-[#181818] border-[#E0E4DD] dark:border-[#292929] hover:border-[#00D084] text-[#171B17] dark:text-[#F5F5F5] cursor-pointer'
                                : 'bg-[#F4F5F2] dark:bg-[#181818] border-[#E0E4DD] dark:border-[#1E1E1E] text-[#6E776D] dark:text-[#858585] opacity-60 cursor-not-allowed'
                        "
                        :title="
                            can('ews.manage_threshold')
                                ? 'Simpan konfigurasi ambang batas EWS'
                                : 'Izin Kelola Ambang Batas EWS dinonaktifkan'
                        "
                    >
                        <Save v-if="can('ews.manage_threshold')" class="w-3.5 h-3.5 text-[#00D084]" />
                        <Lock v-else class="w-3.5 h-3.5" />
                        <span>Simpan Ambang Batas</span>
                    </button>

                    <button
                        type="button"
                        :disabled="!can('ews.recalculate')"
                        @click="can('ews.recalculate') && emit('recalculate')"
                        class="h-9 px-4 rounded-lg text-xs font-bold flex items-center gap-1.5 transition-colors shadow-xs"
                        :class="
                            can('ews.recalculate')
                                ? 'bg-[#171B17] dark:bg-[#00D084] hover:bg-[#2A2E2A] dark:hover:bg-[#00B98B] text-white dark:text-[#090909] cursor-pointer'
                                : 'bg-[#E0E4DD] dark:bg-[#222222] text-[#6E776D] dark:text-[#858585] opacity-60 cursor-not-allowed'
                        "
                        :title="
                            can('ews.recalculate')
                                ? 'Hitung ulang status risiko penyakit di seluruh wilayah'
                                : 'Izin Hitung Ulang Status Wilayah dinonaktifkan'
                        "
                    >
                        <RotateCcw v-if="can('ews.recalculate')" class="w-3.5 h-3.5" />
                        <Lock v-else class="w-3.5 h-3.5" />
                        <span>Hitung Ulang Status Wilayah</span>
                    </button>
                </div>
            </div>

            <div
                v-if="parameterRows.length > 0"
                class="flex flex-wrap items-center gap-2"
                role="tablist"
                aria-label="Pilih Penyakit Parameter EWS"
            >
                <span class="text-[11px] font-semibold text-[#6E776D] dark:text-[#B3B3B3] mr-1">
                    Pilih Penyakit:
                </span>
                <button
                    v-for="row in parameterRows"
                    :key="row.id"
                    type="button"
                    role="tab"
                    :aria-selected="selectedParameterId === row.id"
                    @click="handleSelectParameter(row.id)"
                    class="h-8 px-3 rounded-lg border text-xs font-semibold transition-colors cursor-pointer"
                    :class="
                        selectedParameterId === row.id
                            ? 'bg-[#171B17] dark:bg-[#00D084] border-[#171B17] dark:border-[#00D084] text-white dark:text-[#090909]'
                            : 'bg-[#F4F5F2] dark:bg-[#181818] border-[#E0E4DD] dark:border-[#292929] text-[#171B17] dark:text-[#D4D4D4] hover:border-[#00D084]'
                    "
                >
                    {{ row.penyakit_kode }} ({{ row.penyakit_nama }})
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs w-full">
                <div class="p-4 bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl">
                    <span class="text-[#6E776D] dark:text-[#B3B3B3] font-semibold block mb-1">Jendela Hari Analisis</span>
                    <input
                        v-model.number="props.ewsParams.jendelaHari"
                        type="number"
                        :disabled="!can('ews.manage_threshold')"
                        class="w-full bg-transparent text-[#171B17] dark:text-[#F5F5F5] font-mono tabular-nums font-bold text-2xl outline-none disabled:opacity-60 disabled:cursor-not-allowed"
                    />
                    <span class="text-[10px] text-[#6E776D] dark:text-[#B3B3B3] font-mono tabular-nums">Default: 14 hari terakhir</span>
                </div>

                <div class="p-4 bg-amber-500/5 dark:bg-amber-500/10 border border-amber-500/30 rounded-xl">
                    <span class="text-amber-700 dark:text-amber-400 font-semibold block mb-1">Ambang Kuning (Waspada)</span>
                    <input
                        v-model.number="props.ewsParams.ambangKuningMaks"
                        type="number"
                        :disabled="!can('ews.manage_threshold')"
                        class="w-full bg-transparent text-amber-700 dark:text-amber-400 font-mono tabular-nums font-bold text-2xl outline-none disabled:opacity-60 disabled:cursor-not-allowed"
                    />
                    <span class="text-[10px] text-[#6E776D] dark:text-[#B3B3B3] font-mono tabular-nums">1 s.d. {{ props.ewsParams.ambangKuningMaks }} kasus aktif</span>
                </div>

                <div class="p-4 bg-rose-500/5 dark:bg-rose-500/10 border border-rose-500/30 rounded-xl">
                    <span class="text-rose-700 dark:text-rose-400 font-semibold block mb-1">Ambang Merah (Tertular)</span>
                    <input
                        v-model.number="props.ewsParams.ambangMerahMin"
                        type="number"
                        :disabled="!can('ews.manage_threshold')"
                        class="w-full bg-transparent text-rose-700 dark:text-rose-400 font-mono tabular-nums font-bold text-2xl outline-none disabled:opacity-60 disabled:cursor-not-allowed"
                    />
                    <span class="text-[10px] text-[#6E776D] dark:text-[#B3B3B3] font-mono tabular-nums">&gt; {{ props.ewsParams.ambangKuningMaks }} kasus aktif (min {{ props.ewsParams.ambangMerahMin }})</span>
                </div>
            </div>
        </div>

        <!-- Snapshot 27 Kecamatan Zonasi -->
        <div class="w-full bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 shadow-sm">
            <h3 class="font-display font-bold text-lg text-[#171B17] dark:text-[#F5F5F5] mb-4">
                Snapshot Zonasi 27 Kecamatan Banyumas ({{ displayYearLabel }})
            </h3>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-2.5 text-xs w-full">
                <div
                    v-for="kec in props.kecamatanList"
                    :key="kec.id"
                    class="p-2.5 rounded-lg border flex flex-col justify-between gap-1 transition-colors"
                    :class="
                        kec.zona === 'bahaya'
                            ? 'bg-rose-50 dark:bg-rose-500/10 border-rose-200 dark:border-rose-500/30 text-rose-700 dark:text-rose-300'
                            : kec.zona === 'waspada'
                              ? 'bg-amber-50 dark:bg-amber-500/10 border-amber-200 dark:border-amber-500/30 text-amber-700 dark:text-amber-300'
                              : 'bg-emerald-50 dark:bg-emerald-500/10 border-emerald-200 dark:border-emerald-500/30 text-emerald-700 dark:text-emerald-300'
                    "
                >
                    <div class="flex items-center justify-between gap-1">
                        <span class="font-semibold truncate">{{ kec.nama }}</span>
                        <span class="text-[9px] capitalize font-semibold opacity-85">{{ kec.zona }}</span>
                    </div>
                    <div class="text-[10px] font-mono tabular-nums opacity-75">
                        PMK: {{ kec.pmk }} • LSD: {{ kec.lsd }}
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
