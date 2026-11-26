<script lang="ts">
import type { AuditLogItem } from '../../../../composables/ternakverse/admin/useAdminPortal';
import type { KecamatanData } from '../../../../data/banyumasData';

export interface ActivityRow {
    tanggal: string;
    aktivitas: string;
    badgeClass: string;
    komoditas: string;
    lokasi: string;
    petugas: string;
}

export interface HistoryFeedItem {
    icon: 'trending-up' | 'users' | 'syringe' | 'building' | 'arrows';
    title: string;
    timestamp: string;
    delta: string;
    badgeTheme: 'emerald' | 'teal';
}

export interface EwsNotificationItem {
    title: string;
    timestamp: string;
    status: string;
    statusBadgeClass: string;
    iconTheme: 'danger' | 'warning' | 'safe';
}

export interface AdminOperationalRowProps {
    auditLogs?: AuditLogItem[];
    kecamatanList?: KecamatanData[];
    activities?: ActivityRow[];
    feedItems?: HistoryFeedItem[];
    ewsAlerts?: EwsNotificationItem[];
}

export function formatIndonesianTimestamp(date: Date = new Date(), withComma = true): string {
    const formatted = new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(date).replace(/\./g, ':');
    return withComma ? (formatted.includes(',') ? formatted : formatted.replace(/(\d{4})\s+/, '$1, ')) : formatted.replace(',', '');
}
</script>

<script setup lang="ts">
import { computed } from 'vue';
import {
    Activity,
    FileText,
    TrendingUp,
    Users,
    Syringe,
    Building2,
    ArrowLeftRight,
    RefreshCw,
    AlertTriangle,
    ShieldAlert,
    CheckCircle2,
} from 'lucide-vue-next';

const props = withDefaults(defineProps<AdminOperationalRowProps>(), {
    auditLogs: () => [],
    kecamatanList: () => [],
    activities: () => [],
    feedItems: () => [],
    ewsAlerts: () => [],
});

const emit = defineEmits<{
    (e: 'selectTab', tab: string): void;
}>();

const liveSyncTimestamp = formatIndonesianTimestamp(new Date(), true);

function mapActionLabel(action: AuditLogItem['action']): string {
    switch (action) {
        case 'INSERT':
            return 'Input Data';
        case 'UPDATE':
            return 'Pembaruan Data';
        case 'DELETE':
            return 'Reset / Hapus';
        case 'CALCULATE':
            return 'Kalkulasi EWS';
        case 'EXPORT':
            return 'Ekspor Laporan';
        case 'BROADCAST':
            return 'Siaran EWS';
        default:
            return action;
    }
}

function mapActionBadgeClass(action: AuditLogItem['action'], status: AuditLogItem['status']): string {
    if (status === 'WARNING' || action === 'DELETE' || action === 'BROADCAST') {
        return 'dark:bg-[#DC625F]/15 dark:text-[#DC625F] dark:border-[#DC625F]/30 bg-rose-50 text-rose-800 border border-rose-200 text-[10px] px-2 py-0.5 rounded-full font-semibold';
    }
    if (action === 'CALCULATE') {
        return 'dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-500/30 bg-amber-50 text-amber-800 border border-amber-200 text-[10px] px-2 py-0.5 rounded-full font-semibold';
    }
    if (action === 'INSERT' || action === 'EXPORT') {
        return 'dark:bg-[#00D084]/15 dark:text-[#00D084] dark:border-[#00D084]/30 bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] px-2 py-0.5 rounded-full font-semibold';
    }
    return 'dark:bg-[#32B9D0]/15 dark:text-[#32B9D0] dark:border-[#32B9D0]/30 bg-cyan-50 text-cyan-800 border border-cyan-200 text-[10px] px-2 py-0.5 rounded-full font-semibold';
}

function mapTableLabel(table: string): string {
    switch (table) {
        case 'populasi_ternak':
            return 'Populasi Ternak';
        case 'kasus_penyakit':
            return 'Kesehatan Hewan';
        case 'zona_snapshot_kecamatan':
            return 'Zonasi EWS';
        case 'fasilitas_rph':
            return 'Fasilitas RPH';
        case 'laporan_periodik':
            return 'Laporan Periodik';
        case 'notifikasi_ews':
            return 'Peringatan Dini';
        default:
            return table;
    }
}

function mapFeedIcon(table: string, action: AuditLogItem['action']): HistoryFeedItem['icon'] {
    if (table === 'kasus_penyakit' || table === 'notifikasi_ews') return 'syringe';
    if (table === 'fasilitas_rph') return 'building';
    if (action === 'CALCULATE' || action === 'EXPORT') return 'arrows';
    if (table === 'users') return 'users';
    return 'trending-up';
}

const resolvedActivities = computed<ActivityRow[]>(() => {
    if (props.activities.length > 0) {
        return props.activities;
    }
    return props.auditLogs.slice(0, 5).map(log => ({
        tanggal: log.time,
        aktivitas: mapActionLabel(log.action),
        badgeClass: mapActionBadgeClass(log.action, log.status),
        komoditas: mapTableLabel(log.table),
        lokasi: log.detail,
        petugas: log.user,
    }));
});

const resolvedFeedItems = computed<HistoryFeedItem[]>(() => {
    if (props.feedItems.length > 0) {
        return props.feedItems;
    }
    return props.auditLogs.slice(0, 5).map(log => ({
        icon: mapFeedIcon(log.table, log.action),
        title: log.detail,
        timestamp: log.time,
        delta: log.status === 'WARNING' ? 'PERHATIAN' : log.action,
        badgeTheme: log.action === 'INSERT' || log.action === 'EXPORT' ? 'emerald' : 'teal',
    }));
});

const resolvedEwsAlerts = computed<EwsNotificationItem[]>(() => {
    if (props.ewsAlerts.length > 0) {
        return props.ewsAlerts;
    }
    if (props.kecamatanList.length > 0) {
        return [...props.kecamatanList]
            .filter(k => k.zona === 'bahaya' || k.zona === 'waspada')
            .sort((a, b) => {
                if (a.zona !== b.zona) return a.zona === 'bahaya' ? -1 : 1;
                return b.pmk + b.lsd - (a.pmk + a.lsd);
            })
            .slice(0, 3)
            .map(k => {
                const total = k.pmk + k.lsd;
                const isDanger = k.zona === 'bahaya';
                return {
                    title: `${isDanger ? 'Zona Merah' : 'Zona Waspada'}: Kec. ${k.nama} (${total} kasus)`,
                    timestamp: k.last_updated || liveSyncTimestamp,
                    status: isDanger ? 'Kritis' : 'Waspada',
                    statusBadgeClass: isDanger
                        ? 'dark:bg-[#DC625F]/15 dark:text-[#DC625F] dark:border-[#DC625F]/30 bg-rose-50 text-rose-800 border border-rose-200 text-[10px] px-2 py-0.5 rounded font-bold'
                        : 'dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-500/30 bg-amber-50 text-amber-800 border border-amber-200 text-[10px] px-2 py-0.5 rounded font-bold',
                    iconTheme: isDanger ? 'danger' : 'warning',
                };
            });
    }
    return props.auditLogs
        .filter(
            log =>
                log.table === 'kasus_penyakit' ||
                log.table === 'zona_snapshot_kecamatan' ||
                log.table === 'notifikasi_ews' ||
                log.action === 'CALCULATE' ||
                log.action === 'BROADCAST'
        )
        .slice(0, 3)
        .map(log => {
            const isDanger = log.action === 'BROADCAST' || log.status === 'WARNING';
            const isWarning = log.action === 'CALCULATE' || log.table === 'kasus_penyakit';
            return {
                title: log.detail,
                timestamp: log.time,
                status: isDanger ? 'Kritis' : isWarning ? 'Pantauan' : 'Aman',
                statusBadgeClass: isDanger
                    ? 'dark:bg-[#DC625F]/15 dark:text-[#DC625F] dark:border-[#DC625F]/30 bg-rose-50 text-rose-800 border border-rose-200 text-[10px] px-2 py-0.5 rounded font-bold'
                    : isWarning
                      ? 'dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-500/30 bg-amber-50 text-amber-800 border border-amber-200 text-[10px] px-2 py-0.5 rounded font-bold'
                      : 'dark:bg-[#00D084]/15 dark:text-[#00D084] dark:border-[#00D084]/30 bg-emerald-50 text-emerald-800 border border-emerald-200 text-[10px] px-2 py-0.5 rounded font-bold',
                iconTheme: isDanger ? 'danger' : isWarning ? 'warning' : 'safe',
            };
        });
});
</script>

<template>
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 w-full select-none font-ui">
        <!-- COL 1 (lg:col-span-5): Aktivitas & Mutasi Ternak -->
        <div class="lg:col-span-5 dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-5 shadow-xs flex flex-col justify-between transition-colors">
            <div>
                <!-- Header -->
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] text-[#00D084] flex items-center justify-center flex-shrink-0">
                            <Activity class="w-4 h-4 stroke-[2.2]" />
                        </div>
                        <div>
                            <h3 class="font-display font-bold text-base dark:text-[#F5F5F5] text-[#171B17] tracking-tight leading-snug">
                                Aktivitas &amp; Mutasi Ternak
                            </h3>
                            <p class="text-xs dark:text-[#858585] text-[#737B71]">
                                Log operasional data dan verifikasi lapangan
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="emit('selectTab', 'data')"
                        class="text-xs font-semibold text-[#00D084] hover:text-[#00F0A0] transition-colors inline-flex items-center gap-1 cursor-pointer flex-shrink-0"
                    >
                        <span>Lihat Semua</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </div>

                <!-- Table -->
                <div class="overflow-x-auto w-full">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="dark:text-[#858585] text-[#737B71] text-[11px] font-semibold border-b dark:border-[#1E1E1E] border-[#E0E4DD] pb-2">
                                <th class="pb-2.5 font-semibold pr-3 whitespace-nowrap">Tanggal</th>
                                <th class="pb-2.5 font-semibold pr-3 whitespace-nowrap">Jenis Aktivitas</th>
                                <th class="pb-2.5 font-semibold pr-3 whitespace-nowrap">Komoditas</th>
                                <th class="pb-2.5 font-semibold pr-3 whitespace-nowrap">Lokasi</th>
                                <th class="pb-2.5 font-semibold whitespace-nowrap">Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y dark:divide-[#1E1E1E] divide-[#E0E4DD] text-xs">
                            <tr v-if="resolvedActivities.length === 0">
                                <td colspan="5" class="py-6 text-center text-xs dark:text-[#858585] text-[#737B71]">
                                    Belum ada catatan aktivitas operasional.
                                </td>
                            </tr>
                            <tr
                                v-for="(item, idx) in resolvedActivities"
                                :key="idx"
                                class="hover:dark:bg-[#181818] hover:bg-[#F4F5F2] transition-colors"
                            >
                                <td class="py-2.5 pr-3 font-mono tabular-nums dark:text-[#B3B3B3] text-[#444C43] text-[11px] whitespace-nowrap">
                                    {{ item.tanggal }}
                                </td>
                                <td class="py-2.5 pr-3 whitespace-nowrap">
                                    <span :class="item.badgeClass">
                                        {{ item.aktivitas }}
                                    </span>
                                </td>
                                <td class="py-2.5 pr-3 dark:text-[#F5F5F5] text-[#171B17] font-medium whitespace-nowrap">
                                    {{ item.komoditas }}
                                </td>
                                <td class="py-2.5 pr-3 dark:text-[#B3B3B3] text-[#444C43] max-w-[200px] truncate" :title="item.lokasi">
                                    {{ item.lokasi }}
                                </td>
                                <td class="py-2.5 dark:text-[#858585] text-[#737B71] whitespace-nowrap">
                                    {{ item.petugas }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- COL 2 (lg:col-span-3): Riwayat Input Data -->
        <div class="lg:col-span-3 dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-5 shadow-xs flex flex-col justify-between transition-colors">
            <div>
                <!-- Header -->
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="w-8 h-8 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] text-[#00D084] flex items-center justify-center flex-shrink-0">
                            <FileText class="w-4 h-4 stroke-[2.2]" />
                        </div>
                        <div class="min-w-0">
                            <h3 class="font-display font-bold text-base dark:text-[#F5F5F5] text-[#171B17] tracking-tight leading-snug truncate">
                                Riwayat Input Data
                            </h3>
                            <p class="text-xs dark:text-[#858585] text-[#737B71] truncate">
                                Data terbaru yang masuk ke sistem
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="emit('selectTab', 'data')"
                        class="text-xs font-semibold text-[#00D084] hover:text-[#00F0A0] transition-colors inline-flex items-center gap-1 cursor-pointer flex-shrink-0"
                    >
                        <span>Lihat Semua</span>
                        <span aria-hidden="true">&rarr;</span>
                    </button>
                </div>

                <!-- Transaction Feed List -->
                <div class="space-y-3">
                    <div
                        v-if="resolvedFeedItems.length === 0"
                        class="py-6 text-center text-xs dark:text-[#858585] text-[#737B71]"
                    >
                        Belum ada riwayat input data terbaru.
                    </div>
                    <div
                        v-for="(item, idx) in resolvedFeedItems"
                        :key="idx"
                        class="flex items-center justify-between gap-3 p-2 rounded-lg dark:bg-[#181818]/60 bg-[#F4F5F2] hover:dark:bg-[#181818] hover:bg-[#E4E8E1] border dark:border-[#1E1E1E] border-[#E0E4DD] transition-colors"
                    >
                        <div class="flex items-center gap-2.5 min-w-0">
                            <div
                                class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0"
                                :class="
                                    item.badgeTheme === 'emerald'
                                        ? 'dark:bg-[#00D084]/15 bg-[#00D084]/15 border dark:border-[#00D084]/30 border-[#00D084]/30 text-[#00D084]'
                                        : 'dark:bg-[#32B9D0]/15 bg-[#32B9D0]/15 border dark:border-[#32B9D0]/30 border-[#32B9D0]/30 text-[#32B9D0]'
                                "
                            >
                                <TrendingUp v-if="item.icon === 'trending-up'" class="w-3.5 h-3.5 stroke-[2.2]" />
                                <Users v-else-if="item.icon === 'users'" class="w-3.5 h-3.5 stroke-[2.2]" />
                                <Syringe v-else-if="item.icon === 'syringe'" class="w-3.5 h-3.5 stroke-[2.2]" />
                                <Building2 v-else-if="item.icon === 'building'" class="w-3.5 h-3.5 stroke-[2.2]" />
                                <ArrowLeftRight v-else class="w-3.5 h-3.5 stroke-[2.2]" />
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17] leading-tight truncate">
                                    {{ item.title }}
                                </p>
                                <p class="text-[11px] dark:text-[#858585] text-[#737B71] font-mono mt-0.5 truncate">
                                    {{ item.timestamp }}
                                </p>
                            </div>
                        </div>
                        <div class="flex-shrink-0">
                            <span class="text-[#00D084] font-mono tabular-nums font-bold text-xs whitespace-nowrap">
                                {{ item.delta }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- COL 3 (lg:col-span-4): Stacked Status Widgets -->
        <div class="lg:col-span-4 flex flex-col gap-4">
            <!-- Top Widget: Status Sinkronisasi -->
            <div class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-4 shadow-xs transition-colors">
                <div class="flex items-center justify-between mb-1">
                    <div>
                        <h4 class="font-display font-bold text-sm dark:text-[#F5F5F5] text-[#171B17] tracking-tight">
                            Status Sinkronisasi
                        </h4>
                        <p class="text-[11px] dark:text-[#858585] text-[#737B71]">
                            Semua data telah tersinkronisasi
                        </p>
                    </div>
                    <div class="w-7 h-7 rounded-lg dark:bg-[#181818] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] text-[#00D084] flex items-center justify-center flex-shrink-0">
                        <RefreshCw class="w-3.5 h-3.5" />
                    </div>
                </div>

                <!-- Success Status Pill -->
                <div class="dark:bg-[#00D084]/15 dark:text-[#00D084] dark:border-[#00D084]/30 bg-emerald-50 text-emerald-800 border border-emerald-200 text-xs px-2.5 py-1 rounded-md font-semibold flex items-center gap-1.5 w-fit my-2">
                    <span class="text-[#00D084] font-bold">&#10004;</span>
                    <span>Sinkronisasi Berhasil</span>
                </div>

                <!-- Progress Bar -->
                <div class="w-full h-2 rounded-full dark:bg-[#181818] bg-[#E4E8E1] overflow-hidden">
                    <div class="h-full bg-[#00D084] rounded-full w-full"></div>
                </div>

                <!-- Text Label -->
                <div class="text-right mt-1">
                    <span class="font-mono tabular-nums text-xs dark:text-[#858585] text-[#737B71]">100%</span>
                </div>

                <!-- Footer -->
                <p class="text-[11px] dark:text-[#858585] text-[#737B71] font-mono mt-1">
                    Terakhir sync: {{ liveSyncTimestamp }}
                </p>
            </div>

            <!-- Bottom Widget: Notifikasi EWS -->
            <div class="dark:bg-[#111111] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] rounded-xl p-4 shadow-xs flex flex-col justify-between transition-colors">
                <div>
                    <!-- Header -->
                    <div class="flex items-center justify-between mb-3">
                        <div class="flex items-center gap-2">
                            <div class="w-7 h-7 rounded-lg dark:bg-[#DC625F]/15 bg-rose-50 border dark:border-[#DC625F]/30 border-rose-200 text-[#DC625F] flex items-center justify-center flex-shrink-0">
                                <AlertTriangle class="w-3.5 h-3.5" />
                            </div>
                            <h4 class="font-display font-bold text-sm dark:text-[#F5F5F5] text-[#171B17] tracking-tight">
                                Notifikasi EWS
                            </h4>
                        </div>
                        <button
                            type="button"
                            @click="emit('selectTab', 'ews')"
                            class="text-xs font-semibold text-[#00D084] hover:text-[#00F0A0] transition-colors inline-flex items-center gap-1 cursor-pointer flex-shrink-0"
                        >
                            <span>Lihat Semua</span>
                            <span aria-hidden="true">&rarr;</span>
                        </button>
                    </div>

                    <!-- Alert Items -->
                    <div class="space-y-2.5">
                        <div
                            v-if="resolvedEwsAlerts.length === 0"
                            class="py-4 text-center text-xs dark:text-[#858585] text-[#737B71]"
                        >
                            Tidak ada peringatan EWS aktif.
                        </div>
                        <div
                            v-for="(alert, idx) in resolvedEwsAlerts"
                            :key="idx"
                            class="flex items-center justify-between gap-3 p-2 rounded-lg dark:bg-[#181818]/60 bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:bg-[#181818] hover:bg-[#E4E8E1] transition-colors"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <div
                                    class="w-7 h-7 rounded-lg flex items-center justify-center flex-shrink-0"
                                    :class="{
                                        'dark:bg-[#DC625F]/15 bg-rose-50 border dark:border-[#DC625F]/30 border-rose-200 text-[#DC625F]': alert.iconTheme === 'danger',
                                        'dark:bg-amber-950/40 bg-amber-50 border dark:border-amber-500/30 border-amber-200 text-amber-500': alert.iconTheme === 'warning',
                                        'dark:bg-[#00D084]/15 bg-emerald-50 border dark:border-[#00D084]/30 border-emerald-200 text-[#00D084]': alert.iconTheme === 'safe',
                                    }"
                                >
                                    <AlertTriangle v-if="alert.iconTheme === 'danger'" class="w-3.5 h-3.5" />
                                    <ShieldAlert v-else-if="alert.iconTheme === 'warning'" class="w-3.5 h-3.5" />
                                    <CheckCircle2 v-else class="w-3.5 h-3.5" />
                                </div>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17] leading-tight truncate">
                                        {{ alert.title }}
                                    </p>
                                    <p class="text-[10px] dark:text-[#858585] text-[#737B71] font-mono mt-0.5 truncate">
                                        {{ alert.timestamp }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex-shrink-0">
                                <span :class="alert.statusBadgeClass">
                                    {{ alert.status }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
