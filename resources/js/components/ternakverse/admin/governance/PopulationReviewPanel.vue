<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import {
    AlertCircle,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Info,
    Loader2,
    RefreshCw,
    ShieldCheck,
} from 'lucide-vue-next';
import { getCsrfToken } from '@/lib/csrf';
import { METRIC_LIST, type ThematicIntervalItem } from '@/data/banyumasData';

type ReviewInterval = ThematicIntervalItem & {
    count?: number;
};

type Finding = {
    id: number;
    kecamatan_id?: number;
    kecamatan: string | null;
    desa: string | null;
    komoditas: string;
    tahun: number;
    triwulan: number;
    jumlah: number;
    impact?: number;
    sumber?: 'duplikasi_rekap' | 'audit_log' | 'belum_terverifikasi' | string;
    signature: string;
    alasan: string;
    reviewer?: string | null;
    reviewed_at?: string | null;
};

type ReviewData = {
    method?: string;
    filters?: {
        tahun: number | null;
        triwulan: number | null;
        metric: string;
    };
    coverage?: {
        ranked_count: number;
        pending_count: number;
        no_data_count: number;
        total_kecamatan: number;
    };
    all_same?: boolean;
    class_counts?: Record<string, number>;
    intervals: Record<string, ReviewInterval[]>;
    classes: Record<string, Record<string, ThematicIntervalItem>>;
    findings: Finding[];
};

const emit = defineEmits<{
    (e: 'resolved', payload: { id: number; status: 'desa' | 'rekap' }): void;
}>();

const populationMetrics = METRIC_LIST.filter((m) => m.kategori === 'Populasi');

const METRIC_ALIAS_LABELS: Record<string, string> = {
    ayam_broiler: 'Ayam Potong',
    ayam_telur: 'Ayam Petelur',
    besar: 'Ternak Besar',
    kecil: 'Ternak Kecil',
    unggas: 'Unggas',
};

const year = ref(new Date().getFullYear());
const quarter = ref('');
const metric = ref('populasi_total');
const data = ref<ReviewData>();
const page = ref(1);
const pageSize = 10;
const loading = ref(false);
const saving = ref(false);
const errorMessage = ref('');
const successMessage = ref('');
const reason = ref('');
const current = ref<Finding>();
const url = '/admin/api/governance/population-reviews';
let sequence = 0;

function normalizeCommodityCode(metricId: string): string {
    const normalized = metricId.toLowerCase();
    if (normalized === 'ayam_petelur') return 'ayam_telur';
    if (normalized === 'ayam_broiler') return 'ayam_potong';
    return normalized;
}

function formatNumber(value: number): string {
    return value.toLocaleString('id-ID');
}

function formatRange(item: ReviewInterval): string {
    const unit = item.satuan ? ` ${item.satuan}` : ' ekor';
    if (item.max_value === null || item.max_value === undefined) {
        return `≥ ${formatNumber(item.min_value)}${unit}`;
    }
    if (item.min_value === item.max_value) {
        return `${formatNumber(item.min_value)}${unit}`;
    }
    return `${formatNumber(item.min_value)}–${formatNumber(item.max_value)}${unit}`;
}

function formatReviewedAt(isoDate?: string | null): string {
    if (!isoDate) return '—';
    const parsed = new Date(isoDate);
    if (Number.isNaN(parsed.getTime())) return isoDate;
    return new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(parsed);
}

function getMetricLabel(metricId: string): string {
    const found = populationMetrics.find((m) => m.id === metricId);
    if (found) return found.label;
    return METRIC_ALIAS_LABELS[metricId] ?? metricId;
}

function getCommodityLabel(code: string): string {
    const normalized = normalizeCommodityCode(code);
    const found = populationMetrics.find((m) => normalizeCommodityCode(m.id) === normalized);
    return found ? found.label : code;
}

function getSourceMeta(sumber?: string): { label: string; className: string } {
    switch (sumber) {
        case 'duplikasi_rekap':
            return {
                label: 'Duplikasi Rekap',
                className: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/25',
            };
        case 'audit_log':
            return {
                label: 'Audit Log',
                className: 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/25',
            };
        case 'belum_terverifikasi':
            return {
                label: 'Belum Terverifikasi',
                className: 'bg-rose-500/10 text-rose-700 dark:text-rose-300 border-rose-500/25',
            };
        default:
            return {
                label: sumber ? sumber.replace(/_/g, ' ') : 'Tidak Diketahui',
                className: 'bg-[#F4F5F2] dark:bg-[#1E1E1E] text-[#737B71] dark:text-[#B3B3B3] border-[#E0E4DD] dark:border-[#2A2A2A]',
            };
    }
}

const methodLabel = computed(() => {
    const method = data.value?.method;
    if (method === 'equal_quantile') return 'Equal Quantile';
    return method ? method.replace(/_/g, ' ') : 'Equal Quantile';
});

const activeFilters = computed(() => ({
    tahun: data.value?.filters?.tahun ?? year.value,
    triwulan: data.value?.filters?.triwulan ? `TW ${data.value.filters.triwulan}` : 'Semua TW',
    metricLabel: getMetricLabel(data.value?.filters?.metric ?? metric.value),
}));

const activeIntervals = computed<ReviewInterval[]>(() => {
    const map = data.value?.intervals;
    if (!map) return [];
    if (Array.isArray(map[metric.value])) return map[metric.value];
    const normalized = normalizeCommodityCode(metric.value);
    if (Array.isArray(map[normalized])) return map[normalized];
    if (metric.value === 'ayam_potong' && Array.isArray(map.ayam_broiler)) return map.ayam_broiler;
    if (metric.value === 'ayam_broiler' && Array.isArray(map.ayam_potong)) return map.ayam_potong;
    return [];
});

const isAllSame = computed(() => {
    if (typeof data.value?.all_same === 'boolean') return data.value.all_same;
    return activeIntervals.value.length === 1 && activeIntervals.value[0]?.label === 'Semua nilai sama';
});

function getTierCount(item: ReviewInterval): number {
    if (typeof item.count === 'number') return item.count;
    const mappedCount = data.value?.class_counts?.[String(item.tier)];
    if (typeof mappedCount === 'number') return mappedCount;
    if (!data.value?.classes) return 0;
    const normalizedMetric = normalizeCommodityCode(metric.value);
    return Object.values(data.value.classes).filter((districtClasses) => {
        const cls = districtClasses[metric.value] ?? districtClasses[normalizedMetric];
        return cls?.tier === item.tier;
    }).length;
}

const findings = computed(() => {
    const items = data.value?.findings ?? [];
    if (metric.value === 'populasi_total') return items;
    const target = normalizeCommodityCode(metric.value);
    return items.filter((f) => normalizeCommodityCode(f.komoditas) === target);
});

const totalPages = computed(() => Math.max(1, Math.ceil(findings.value.length / pageSize)));

const paginatedFindings = computed(() => {
    const start = (page.value - 1) * pageSize;
    return findings.value.slice(start, start + pageSize);
});

async function parseErrorMessage(res: Response, fallback: string): Promise<string> {
    try {
        const payload = await res.json();
        return payload?.message || fallback;
    } catch {
        return fallback;
    }
}

async function load(preserveSuccess = false) {
    const id = ++sequence;
    loading.value = true;
    current.value = undefined;
    page.value = 1;
    errorMessage.value = '';
    if (!preserveSuccess) {
        successMessage.value = '';
    }

    try {
        const params = new URLSearchParams({
            tahun: String(year.value),
            metric: metric.value,
        });
        if (quarter.value) {
            params.set('triwulan', quarter.value);
        }

        const res = await fetch(`${url}?${params.toString()}`, {
            headers: { Accept: 'application/json' },
        });
        if (!res.ok) {
            throw new Error(await parseErrorMessage(res, 'Hasil audit gagal dimuat.'));
        }
        const result = (await res.json()) as ReviewData;
        if (id === sequence) {
            data.value = result;
        }
    } catch (error) {
        if (id === sequence) {
            errorMessage.value = error instanceof Error ? error.message : String(error);
        }
    } finally {
        if (id === sequence) {
            loading.value = false;
        }
    }
}

async function resolve(status: 'desa' | 'rekap') {
    if (!current.value || !reason.value.trim() || saving.value) return;
    saving.value = true;
    errorMessage.value = '';
    successMessage.value = '';

    const targetFinding = current.value;

    try {
        const res = await fetch(`${url}/${targetFinding.id}`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken(),
            },
            body: JSON.stringify({
                signature: targetFinding.signature,
                status,
                alasan: reason.value.trim(),
            }),
        });
        if (!res.ok) {
            throw new Error(await parseErrorMessage(res, 'Verifikasi gagal.'));
        }

        const targetLabel = targetFinding.desa || targetFinding.kecamatan || `#${targetFinding.id}`;
        successMessage.value =
            status === 'desa'
                ? `Laporan ${targetLabel} berhasil disahkan sebagai laporan desa.`
                : `Laporan ${targetLabel} berhasil ditandai sebagai rekap kecamatan.`;
        current.value = undefined;
        reason.value = '';
        emit('resolved', { id: targetFinding.id, status });
        await load(true);
    } catch (error) {
        errorMessage.value = error instanceof Error ? error.message : String(error);
    } finally {
        saving.value = false;
    }
}

watch(
    [year, quarter, metric],
    () => {
        void load();
    },
    { immediate: true },
);
</script>

<template>
    <section
        class="space-y-4 rounded-xl border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#FFFFFF] dark:bg-[#111111] p-4 text-sm text-[#171B17] dark:text-[#F5F5F5]"
    >
        <!-- Header & Filters -->
        <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                    <h3 class="text-sm font-bold text-[#171B17] dark:text-[#F5F5F5]">
                        Kuantil Populasi &amp; Verifikasi Laporan
                    </h3>
                    <span
                        class="inline-flex items-center rounded-md border border-emerald-500/30 bg-emerald-500/10 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:text-[#00D084]"
                    >
                        Metode: {{ methodLabel }}
                    </span>
                </div>
                <p class="text-xs text-[#737B71] dark:text-[#858585]">
                    Filter aktif:
                    <span class="font-medium text-[#171B17] dark:text-[#D4D4D4]">{{ activeFilters.tahun ?? '—' }}</span>
                    ·
                    <span class="font-medium text-[#171B17] dark:text-[#D4D4D4]">{{ activeFilters.triwulan }}</span>
                    ·
                    <span class="font-medium text-[#171B17] dark:text-[#D4D4D4]">{{ activeFilters.metricLabel }}</span>
                </p>
            </div>

            <div class="flex flex-wrap items-end gap-2.5">
                <label class="flex flex-col gap-1 text-[11px] font-medium text-[#737B71] dark:text-[#858585]">
                    <span>Tahun</span>
                    <input
                        v-model.number.lazy="year"
                        type="number"
                        min="2020"
                        max="2035"
                        class="h-8 w-24 rounded-lg border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-2.5 text-xs font-medium text-[#171B17] dark:text-[#F5F5F5] focus:border-[#00D084] focus:outline-none focus:ring-2 focus:ring-[#00D084]/30"
                    />
                </label>

                <label class="flex flex-col gap-1 text-[11px] font-medium text-[#737B71] dark:text-[#858585]">
                    <span>Periode</span>
                    <select
                        v-model="quarter"
                        class="h-8 rounded-lg border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-2.5 text-xs font-medium text-[#171B17] dark:text-[#F5F5F5] focus:border-[#00D084] focus:outline-none focus:ring-2 focus:ring-[#00D084]/30"
                    >
                        <option value="" class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]">
                            Semua TW
                        </option>
                        <option
                            v-for="q in 4"
                            :key="q"
                            :value="String(q)"
                            class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]"
                        >
                            TW {{ q }}
                        </option>
                    </select>
                </label>

                <label class="flex flex-col gap-1 text-[11px] font-medium text-[#737B71] dark:text-[#858585]">
                    <span>Komoditas</span>
                    <select
                        v-model="metric"
                        class="h-8 min-w-[190px] rounded-lg border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-2.5 text-xs font-medium text-[#171B17] dark:text-[#F5F5F5] focus:border-[#00D084] focus:outline-none focus:ring-2 focus:ring-[#00D084]/30"
                    >
                        <option
                            v-for="m in populationMetrics"
                            :key="m.id"
                            :value="m.id"
                            class="bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#F5F5F5]"
                        >
                            {{ m.label }}
                        </option>
                    </select>
                </label>

                <button
                    type="button"
                    :disabled="loading"
                    class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-3 text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] transition-colors hover:bg-[#EAECE7] dark:hover:bg-[#222222] focus:outline-none focus:ring-2 focus:ring-[#00D084]/30 disabled:opacity-50"
                    @click="load()"
                >
                    <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" />
                    <span>Muat Ulang</span>
                </button>
            </div>
        </div>

        <!-- Feedback Banners -->
        <div
            v-if="successMessage"
            role="status"
            class="flex items-start gap-2 rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-xs text-emerald-800 dark:text-[#6EE7B7]"
        >
            <CheckCircle2 class="mt-0.5 h-4 w-4 shrink-0" />
            <span>{{ successMessage }}</span>
        </div>

        <div
            v-if="errorMessage"
            role="alert"
            class="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-xs text-rose-800 dark:text-rose-300"
        >
            <AlertCircle class="mt-0.5 h-4 w-4 shrink-0" />
            <span>{{ errorMessage }}</span>
        </div>

        <!-- Loading State -->
        <div
            v-if="loading && !data"
            role="status"
            class="flex items-center justify-center gap-2 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F9FAF8] dark:bg-[#151515] py-8 text-xs text-[#737B71] dark:text-[#858585]"
        >
            <Loader2 class="h-4 w-4 animate-spin text-[#00D084]" />
            <span>Memuat hasil audit dan distribusi kuantil...</span>
        </div>

        <template v-else-if="data">
            <!-- Coverage Summary -->
            <div v-if="data.coverage" class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div class="rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F9FAF8] dark:bg-[#151515] px-3 py-2">
                    <p class="text-[11px] font-medium text-[#737B71] dark:text-[#858585]">Total Kecamatan</p>
                    <p class="mt-0.5 font-mono text-base font-bold text-[#171B17] dark:text-[#F5F5F5]">
                        {{ formatNumber(data.coverage.total_kecamatan) }}
                    </p>
                </div>
                <div class="rounded-lg border border-emerald-500/25 bg-emerald-500/5 px-3 py-2">
                    <p class="text-[11px] font-medium text-emerald-700 dark:text-[#00D084]">Terklasifikasi</p>
                    <p class="mt-0.5 font-mono text-base font-bold text-emerald-700 dark:text-[#00D084]">
                        {{ formatNumber(data.coverage.ranked_count) }}
                    </p>
                </div>
                <div class="rounded-lg border border-amber-500/25 bg-amber-500/5 px-3 py-2">
                    <p class="text-[11px] font-medium text-amber-700 dark:text-amber-400">Menunggu Review</p>
                    <p class="mt-0.5 font-mono text-base font-bold text-amber-700 dark:text-amber-400">
                        {{ formatNumber(data.coverage.pending_count) }}
                    </p>
                </div>
                <div class="rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F9FAF8] dark:bg-[#151515] px-3 py-2">
                    <p class="text-[11px] font-medium text-[#737B71] dark:text-[#858585]">Tanpa Data</p>
                    <p class="mt-0.5 font-mono text-base font-bold text-[#4B5563] dark:text-[#B3B3B3]">
                        {{ formatNumber(data.coverage.no_data_count) }}
                    </p>
                </div>
            </div>

            <!-- All-same caption -->
            <div
                v-if="isAllSame"
                class="flex items-center gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-300"
            >
                <Info class="h-4 w-4 shrink-0" />
                <span>Semua nilai sama — seluruh kecamatan terklasifikasi memiliki nilai identik.</span>
            </div>

            <!-- Interval Classes -->
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]">
                        Distribusi Kelas Kuantil
                    </h4>
                    <span
                        v-if="loading"
                        class="inline-flex items-center gap-1 text-[11px] text-[#737B71] dark:text-[#858585]"
                    >
                        <Loader2 class="h-3 w-3 animate-spin text-[#00D084]" />
                        Memperbarui...
                    </span>
                </div>

                <div v-if="activeIntervals.length" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                    <div
                        v-for="c in activeIntervals"
                        :key="c.tier"
                        class="flex items-center justify-between gap-3 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F9FAF8] dark:bg-[#151515] px-3 py-2"
                    >
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span
                                class="h-3.5 w-3.5 shrink-0 rounded-sm border border-black/15 dark:border-white/15"
                                :style="{ backgroundColor: c.color_hex }"
                                :aria-label="`Warna tier ${c.tier}`"
                            />
                            <div class="min-w-0">
                                <p class="truncate text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5]">
                                    <span class="mr-1 font-mono text-[10px] text-[#737B71] dark:text-[#858585]">T{{ c.tier }}</span>
                                    {{ c.label }}
                                </p>
                                <p class="font-mono text-[11px] text-[#4B5563] dark:text-[#B3B3B3]">
                                    {{ formatRange(c) }}
                                </p>
                            </div>
                        </div>
                        <span
                            class="shrink-0 rounded-md border border-[#E0E4DD] dark:border-[#242424] bg-[#FFFFFF] dark:bg-[#181818] px-2 py-0.5 font-mono text-[11px] font-semibold text-[#171B17] dark:text-[#F5F5F5]"
                        >
                            {{ formatNumber(getTierCount(c)) }} kec.
                        </span>
                    </div>
                </div>
                <p
                    v-else
                    class="rounded-lg border border-dashed border-[#E0E4DD] dark:border-[#242424] px-3 py-3 text-xs text-[#737B71] dark:text-[#858585]"
                >
                    Belum ada kecamatan yang dapat diklasifikasikan untuk filter ini.
                </p>
            </div>

            <!-- Pending Findings Table -->
            <div class="space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <h4 class="text-xs font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]">
                        Laporan Menunggu Pemeriksaan
                    </h4>
                    <span
                        class="inline-flex items-center rounded-md border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-2 py-0.5 font-mono text-[11px] font-semibold text-[#171B17] dark:text-[#F5F5F5]"
                    >
                        {{ formatNumber(findings.length) }} laporan
                    </span>
                </div>

                <div
                    v-if="findings.length"
                    class="overflow-x-auto rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E]"
                >
                    <table class="w-full text-left text-xs">
                        <thead
                            class="border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2] dark:bg-[#181818] text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]"
                        >
                            <tr>
                                <th scope="col" class="px-3 py-2.5">Wilayah</th>
                                <th scope="col" class="px-3 py-2.5">Komoditas</th>
                                <th scope="col" class="px-3 py-2.5">Periode</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Dampak (ekor)</th>
                                <th scope="col" class="px-3 py-2.5">Sumber</th>
                                <th scope="col" class="px-3 py-2.5">Audit</th>
                                <th scope="col" class="px-3 py-2.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#E0E4DD] dark:divide-[#1E1E1E]">
                            <tr
                                v-for="f in paginatedFindings"
                                :key="f.id"
                                class="transition-colors"
                                :class="
                                    current?.id === f.id
                                        ? 'bg-emerald-500/10'
                                        : 'hover:bg-[#F9FAF8] dark:hover:bg-[#181818]/60'
                                "
                            >
                                <td class="px-3 py-2.5 align-top">
                                    <p class="font-semibold text-[#171B17] dark:text-[#F5F5F5]">
                                        {{ f.desa || '—' }}
                                    </p>
                                    <p class="text-[11px] text-[#737B71] dark:text-[#858585]">
                                        Kec. {{ f.kecamatan || '—' }}
                                    </p>
                                    <p class="mt-0.5 text-[11px] text-[#4B5563] dark:text-[#B3B3B3]">
                                        {{ f.alasan }}
                                    </p>
                                </td>
                                <td class="px-3 py-2.5 align-top whitespace-nowrap font-medium">
                                    {{ getCommodityLabel(f.komoditas) }}
                                </td>
                                <td class="px-3 py-2.5 align-top whitespace-nowrap font-mono text-[11px]">
                                    {{ f.tahun }} · TW {{ f.triwulan }}
                                </td>
                                <td class="px-3 py-2.5 align-top whitespace-nowrap text-right font-mono font-semibold">
                                    {{ formatNumber(f.impact ?? f.jumlah) }}
                                </td>
                                <td class="px-3 py-2.5 align-top whitespace-nowrap">
                                    <span
                                        class="inline-flex items-center rounded-md border px-2 py-0.5 text-[10px] font-semibold"
                                        :class="getSourceMeta(f.sumber).className"
                                    >
                                        {{ getSourceMeta(f.sumber).label }}
                                    </span>
                                </td>
                                <td class="px-3 py-2.5 align-top whitespace-nowrap text-[11px]">
                                    <p class="text-[#171B17] dark:text-[#D4D4D4]">
                                        {{ f.reviewer || 'Belum ada reviewer' }}
                                    </p>
                                    <p class="text-[#737B71] dark:text-[#858585]">
                                        {{ formatReviewedAt(f.reviewed_at) }}
                                    </p>
                                </td>
                                <td class="px-3 py-2.5 align-top whitespace-nowrap text-right">
                                    <button
                                        type="button"
                                        class="rounded-md border border-[#E0E4DD] dark:border-[#2A2A2A] bg-[#F4F5F2] dark:bg-[#181818] px-2.5 py-1 text-[11px] font-semibold text-[#171B17] dark:text-[#F5F5F5] transition-colors hover:border-[#00D084] hover:text-emerald-700 dark:hover:text-[#00D084] focus:outline-none focus:ring-2 focus:ring-[#00D084]/30"
                                        @click="
                                            current = f;
                                            reason = '';
                                        "
                                    >
                                        Periksa
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p
                    v-else
                    class="flex items-center gap-2 rounded-lg border border-emerald-500/20 bg-emerald-500/5 px-3 py-2.5 text-xs text-emerald-800 dark:text-[#6EE7B7]"
                >
                    <ShieldCheck class="h-4 w-4 shrink-0" />
                    <span>Tidak ada laporan yang menunggu pemeriksaan untuk filter aktif.</span>
                </p>

                <!-- Pagination -->
                <div v-if="findings.length > pageSize" class="flex items-center justify-end gap-2 pt-1 text-xs">
                    <button
                        type="button"
                        :disabled="page <= 1"
                        class="inline-flex h-7 items-center gap-1 rounded-md border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-2.5 font-medium text-[#171B17] dark:text-[#F5F5F5] transition-colors hover:bg-[#EAECE7] dark:hover:bg-[#222222] disabled:opacity-40"
                        @click="page--"
                    >
                        <ChevronLeft class="h-3.5 w-3.5" />
                        <span>Sebelumnya</span>
                    </button>
                    <span class="px-1 font-mono text-[11px] text-[#737B71] dark:text-[#858585]">
                        {{ page }} / {{ totalPages }}
                    </span>
                    <button
                        type="button"
                        :disabled="page >= totalPages"
                        class="inline-flex h-7 items-center gap-1 rounded-md border border-[#E0E4DD] dark:border-[#242424] bg-[#F4F5F2] dark:bg-[#181818] px-2.5 font-medium text-[#171B17] dark:text-[#F5F5F5] transition-colors hover:bg-[#EAECE7] dark:hover:bg-[#222222] disabled:opacity-40"
                        @click="page++"
                    >
                        <span>Berikutnya</span>
                        <ChevronRight class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>

            <!-- Verification Form -->
            <div
                v-if="current"
                class="space-y-3 rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-3"
            >
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="text-xs">
                        <span class="font-bold text-[#171B17] dark:text-[#F5F5F5]">
                            Verifikasi: {{ current.desa || '—' }}
                        </span>
                        <span class="text-[#737B71] dark:text-[#B3B3B3]">
                            · Kec. {{ current.kecamatan || '—' }} · {{ getCommodityLabel(current.komoditas) }} ·
                            {{ current.tahun }} TW {{ current.triwulan }} ·
                            {{ formatNumber(current.impact ?? current.jumlah) }} ekor
                        </span>
                    </div>
                    <button
                        type="button"
                        class="text-[11px] font-medium text-[#737B71] dark:text-[#B3B3B3] hover:text-[#171B17] dark:hover:text-[#F5F5F5]"
                        @click="
                            current = undefined;
                            reason = '';
                        "
                    >
                        Batal
                    </button>
                </div>

                <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    <label class="flex flex-1 flex-col gap-1 text-[11px] font-medium text-[#4B5563] dark:text-[#B3B3B3]">
                        <span>Alasan verifikasi (wajib)</span>
                        <input
                            v-model="reason"
                            type="text"
                            maxlength="500"
                            placeholder="Contoh: Telah dikonfirmasi dengan berita acara desa..."
                            class="h-8 w-full rounded-lg border border-[#E0E4DD] dark:border-[#242424] bg-[#FFFFFF] dark:bg-[#181818] px-2.5 text-xs text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#9CA3AF] dark:placeholder:text-[#666666] focus:border-[#00D084] focus:outline-none focus:ring-2 focus:ring-[#00D084]/30"
                        />
                    </label>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            :disabled="saving || !reason.trim()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg bg-[#00D084] px-3 text-xs font-bold text-[#062117] transition-colors hover:bg-[#00B98B] focus:outline-none focus:ring-2 focus:ring-[#00D084]/40 disabled:opacity-50"
                            @click="resolve('desa')"
                        >
                            <Loader2 v-if="saving" class="h-3.5 w-3.5 animate-spin" />
                            <span>Sahkan laporan desa</span>
                        </button>
                        <button
                            type="button"
                            :disabled="saving || !reason.trim()"
                            class="inline-flex h-8 items-center gap-1.5 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 text-xs font-semibold text-amber-800 dark:text-amber-300 transition-colors hover:bg-amber-500/20 focus:outline-none focus:ring-2 focus:ring-amber-500/30 disabled:opacity-50"
                            @click="resolve('rekap')"
                        >
                            <Loader2 v-if="saving" class="h-3.5 w-3.5 animate-spin" />
                            <span>Tandai rekap kecamatan</span>
                        </button>
                    </div>
                </div>
            </div>
        </template>
    </section>
</template>
