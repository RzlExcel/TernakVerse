<script setup lang="ts">
import { ref } from 'vue';
import { Lock } from 'lucide-vue-next';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';
import type { AdminTab, AuditLogItem, RphFacility as RphItem } from '../../../composables/ternakverse/admin/useAdminPortal';
import type { KecamatanData } from '../../../data/banyumasData';
import AdminWelcomeBanner from './dashboard/AdminWelcomeBanner.vue';
import AdminKpiCards from './dashboard/AdminKpiCards.vue';
import AdminAnalyticsRow from './dashboard/AdminAnalyticsRow.vue';
import AdminOperationalRow from './dashboard/AdminOperationalRow.vue';

const { can } = usePermissions();

interface Props {
    searchQueryDashboard?: string;
    auditLogs?: AuditLogItem[];
    kecamatanList?: KecamatanData[];
    rphList?: RphItem[];
    selectedYear?: number | 'all';
    dateRangeLabel?: string;
}

const props = withDefaults(defineProps<Props>(), {
    searchQueryDashboard: '',
    auditLogs: () => [],
    kecamatanList: () => [],
    rphList: () => [],
    selectedYear: 2026,
    dateRangeLabel: 'Tahun 2026 (Terbaru)',
});

const selectedCardId = ref<'card-populasi' | 'card-produksi' | 'card-penyakit' | 'card-fasilitas'>('card-populasi');

const emit = defineEmits<{
    (e: 'update:searchQueryDashboard', val: string): void;
    (e: 'search'): void;
    (e: 'openImportModal'): void;
    (e: 'startCreateNew'): void;
    (e: 'selectTab', tab: AdminTab): void;
    (e: 'goToDinasMap'): void;
}>();

function handleOpenWebGis(): void {
    if (!can('webgis.view')) {
        return;
    }
    emit('goToDinasMap');
}
</script>

<template>
    <div v-if="can('dashboard.view')" class="w-full space-y-6 pb-12">
        <!-- Row 1: Welcome Banner -->
        <AdminWelcomeBanner
            @open-import-modal="emit('openImportModal')"
            @start-create-new="emit('startCreateNew')"
        />

        <!-- Row 2: 4 Top KPI Cards (Interactive, Live Data) -->
        <AdminKpiCards
            :selectedCardId="selectedCardId"
            :kecamatanList="props.kecamatanList"
            :rphList="props.rphList"
            :selectedYear="props.selectedYear"
            :dateRangeLabel="props.dateRangeLabel"
            @selectCard="(id) => selectedCardId = id as any"
        />

        <!-- Row 3: 3 Columns Analytics (Bar Chart, Donut Chart, Mini Map) -->
        <AdminAnalyticsRow
            v-if="can('dashboard.analytics')"
            :selectedCardId="selectedCardId"
            :kecamatanList="props.kecamatanList"
            :rphList="props.rphList"
            :selectedYear="props.selectedYear"
            :dateRangeLabel="props.dateRangeLabel"
            @open-web-gis="handleOpenWebGis"
        />
        <div
            v-else
            class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-5 flex items-center gap-3 text-xs dark:text-[#B8C0BC] text-[#5F675D]"
        >
            <div class="w-9 h-9 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#242B28] border-[#E0E4DD] flex items-center justify-center shrink-0">
                <Lock class="w-4 h-4 dark:text-[#8A948E] text-[#6E776D]" />
            </div>
            <div>
                <p class="font-semibold dark:text-[#F5F5F5] text-[#171B17]">Akses Analitik Dibatasi</p>
                <p class="mt-0.5">Analisis Metrik &amp; Grafik dinonaktifkan oleh kebijakan hak akses peran Anda.</p>
            </div>
        </div>

        <!-- Row 4: 3 Columns Operational (Aktivitas Table, Riwayat Input, Status Sinkronisasi & EWS) -->
        <AdminOperationalRow
            :audit-logs="props.auditLogs"
            :kecamatan-list="props.kecamatanList"
            @select-tab="(tab) => emit('selectTab', tab as AdminTab)"
        />
    </div>
    <div
        v-else
        class="w-full max-w-2xl mx-auto my-8 dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-6 flex items-start gap-4"
    >
        <div class="w-10 h-10 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#242B28] border-[#E0E4DD] flex items-center justify-center shrink-0">
            <Lock class="w-5 h-5 dark:text-[#8A948E] text-[#6E776D]" />
        </div>
        <div class="space-y-1">
            <h2 class="text-sm font-semibold dark:text-[#F5F5F5] text-[#171B17]">
                Akses Dashboard Eksekutif Dibatasi
            </h2>
            <p class="text-xs dark:text-[#B8C0BC] text-[#5F675D] leading-relaxed">
                Ringkasan KPI, grafik analitik, dan aktivitas operasional tidak tersedia untuk hak akses peran Anda saat ini. Silakan gunakan menu modul lain yang tersedia di bilah navigasi.
            </p>
        </div>
    </div>
</template>
