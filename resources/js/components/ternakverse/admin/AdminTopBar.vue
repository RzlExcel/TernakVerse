<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import {
    Search,
    Compass,
    Globe,
    Menu,
    PanelLeftClose,
    PanelLeftOpen,
    Bell,
    Calendar,
    ChevronDown,
    Check,
    MoreVertical,
    X,
} from 'lucide-vue-next';
import ThemeToggle from '../ThemeToggle.vue';
import VetaLogo from '../VetaLogo.vue';
import NotificationPopover, { type NotificationNavigatePayload } from './NotificationPopover.vue';
import type { AdminTab } from '../../../composables/ternakverse/admin/useAdminPortal';
import type { KecamatanData } from '../../../data/banyumasData';

const props = withDefaults(
    defineProps<{
        isMobileMenuOpen: boolean;
        isSidebarCollapsed: boolean;
        userName?: string;
        userRole?: string;
        isSuperAdmin?: boolean;
        kecamatanList?: KecamatanData[];
    }>(),
    {
        userName: 'Pengguna',
        userRole: 'admin',
        isSuperAdmin: false,
        kecamatanList: () => [],
    }
);

const userInitial = computed(() => {
    const name = props.userName?.trim();
    return name && name.length > 0 ? name.charAt(0).toUpperCase() : 'U';
});

const userRoleBadge = computed(() => {
    const role = props.userRole?.toLowerCase();
    if (role === 'superadmin' || props.isSuperAdmin) {
        return {
            label: 'Super Admin',
            colorClass: 'text-[#00D084]',
        };
    }
    if (role === 'admin_dinas') {
        return {
            label: 'Admin Dinas Teknis',
            colorClass: 'text-sky-500 dark:text-sky-400',
        };
    }
    if (role === 'admin') {
        return {
            label: 'Administrator',
            colorClass: 'text-sky-500 dark:text-sky-400',
        };
    }
    if (role === 'staff' || role === 'stakeholder') {
        return {
            label: 'Staff Dinas',
            colorClass: 'text-slate-500 dark:text-slate-400',
        };
    }
    return {
        label: props.userRole || 'Admin',
        colorClass: 'text-[#00D084]',
    };
});

const emit = defineEmits<{
    (e: 'update:isMobileMenuOpen', val: boolean): void;
    (e: 'update:isSidebarCollapsed', val: boolean): void;
    (e: 'selectTab', tab: AdminTab): void;
    (e: 'globalSearch', query: string): void;
    (e: 'goToPublicPortal'): void;
    (e: 'goToDinasMap'): void;
    (e: 'dateRangeChanged', range: { startDate: string; endDate: string; label: string }): void;
    (e: 'filterYear', year: number | 'all'): void;
}>();

const topSearch = ref('');
const searchInputRef = ref<HTMLInputElement | null>(null);

// Interactive Notification Popover
const isNotificationOpen = ref(false);
const derivedUnreadCount = computed(() =>
    (props.kecamatanList ?? []).filter(
        (k) => k.zona === 'bahaya' || k.zona === 'waspada'
    ).length
);
const unreadNotificationCount = ref(derivedUnreadCount.value);
const notificationContainerRef = ref<HTMLElement | null>(null);

watch(derivedUnreadCount, (count) => {
    unreadNotificationCount.value = count;
});

// Interactive Mobile/Tablet Quick Menu (< 1024px)
const isQuickMenuOpen = ref(false);
const quickMenuRef = ref<HTMLElement | null>(null);

function handleNotificationNavigate(payload: NotificationNavigatePayload): void {
    isNotificationOpen.value = false;
    emit('selectTab', payload.tab);
}

function handleSelectTabFromNotification(tab: AdminTab): void {
    isNotificationOpen.value = false;
    emit('selectTab', tab);
}

function handleUnreadCountUpdate(count: number): void {
    unreadNotificationCount.value = count;
}

// Interactive Date Range Dropdown Popover
const isDateDropdownOpen = ref(false);
const selectedDateRange = ref('Tahun 2026 (Terbaru)');
const dateDropdownRef = ref<HTMLElement | null>(null);

const startDateInput = ref('2026-01-01');
const endDateInput = ref('2026-12-31');

export interface DateRangePreset {
    id: string;
    label: string;
    sublabel: string;
    startDate: string;
    endDate: string;
    year: number | 'all';
}

const DATE_RANGE_PRESETS: DateRangePreset[] = [
    {
        id: 'all',
        label: 'Semua Periode (2024 - 2026)',
        sublabel: 'Rentang Arsip Lengkap 3 Tahun',
        startDate: '2024-01-01',
        endDate: '2026-12-31',
        year: 'all',
    },
    {
        id: '2026',
        label: 'Tahun 2026 (Terbaru)',
        sublabel: 'Data Berjalan Terkini (1 Okt 2026 - 31 Okt 2026)',
        startDate: '2026-01-01',
        endDate: '2026-12-31',
        year: 2026,
    },
    {
        id: '2025',
        label: 'Tahun 2025',
        sublabel: 'Data Tahunan Konsolidasi',
        startDate: '2025-01-01',
        endDate: '2025-12-31',
        year: 2025,
    },
    {
        id: '2024',
        label: 'Tahun 2024 (Data Awal)',
        sublabel: 'Data Historis Awal Pencatatan',
        startDate: '2024-01-01',
        endDate: '2024-12-31',
        year: 2024,
    },
];

function formatDateDisplay(isoDate: string): string {
    if (!isoDate) return '';
    const parts = isoDate.split('-');
    if (parts.length === 3) {
        const [y, m, d] = parts;
        return `${d}/${m}/${y}`;
    }
    return isoDate;
}

function selectPreset(preset: DateRangePreset): void {
    selectedDateRange.value = preset.label;
    startDateInput.value = preset.startDate;
    endDateInput.value = preset.endDate;
    emit('dateRangeChanged', {
        startDate: preset.startDate,
        endDate: preset.endDate,
        label: preset.label,
    });
    emit('filterYear', preset.year);
    isDateDropdownOpen.value = false;
    isQuickMenuOpen.value = false;
}

function applyCustomDateRange(): void {
    if (!startDateInput.value || !endDateInput.value) return;

    let start = startDateInput.value;
    let end = endDateInput.value;
    if (start > end) {
        const temp = start;
        start = end;
        end = temp;
        startDateInput.value = start;
        endDateInput.value = end;
    }

    const startFormatted = formatDateDisplay(start);
    const endFormatted = formatDateDisplay(end);
    const label = `${startFormatted} - ${endFormatted}`;
    selectedDateRange.value = label;

    const startYear = parseInt(start.split('-')[0] ?? '2026', 10);
    const endYear = parseInt(end.split('-')[0] ?? '2026', 10);
    const year = startYear === endYear ? startYear : 'all';

    emit('dateRangeChanged', {
        startDate: start,
        endDate: end,
        label,
    });
    emit('filterYear', year);
    isDateDropdownOpen.value = false;
    isQuickMenuOpen.value = false;
}

function toggleQuickMenu(): void {
    isQuickMenuOpen.value = !isQuickMenuOpen.value;
    if (isQuickMenuOpen.value) {
        isNotificationOpen.value = false;
        isDateDropdownOpen.value = false;
    }
}

function handleQuickPortalPublic(): void {
    isQuickMenuOpen.value = false;
    emit('goToPublicPortal');
}

function handleQuickDinasMap(): void {
    isQuickMenuOpen.value = false;
    emit('goToDinasMap');
}

function handleClickOutside(event: MouseEvent): void {
    const target = event.target as Node;
    if (dateDropdownRef.value && !dateDropdownRef.value.contains(target)) {
        isDateDropdownOpen.value = false;
    }
    if (notificationContainerRef.value && !notificationContainerRef.value.contains(target)) {
        isNotificationOpen.value = false;
    }
    if (quickMenuRef.value && !quickMenuRef.value.contains(target)) {
        isQuickMenuOpen.value = false;
    }
}

function submitTopSearch(): void {
    if (topSearch.value.trim()) {
        emit('globalSearch', topSearch.value.trim());
        isQuickMenuOpen.value = false;
    }
}

function handleKeydown(e: KeyboardEvent): void {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        searchInputRef.value?.focus();
    } else if (e.key === 'Escape') {
        isQuickMenuOpen.value = false;
        isDateDropdownOpen.value = false;
        isNotificationOpen.value = false;
    }
}

onMounted(() => {
    window.addEventListener('keydown', handleKeydown);
    document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
    document.removeEventListener('click', handleClickOutside);
});
</script>

<template>
    <header class="h-14 w-full flex-shrink-0 dark:bg-[#0B0D0C] bg-white border-b dark:border-[#1E2622] border-[#E0E4DD] px-3 md:px-4 xl:px-6 flex items-center justify-between gap-2 z-40 select-none transition-colors">
        <!-- Brand Kiri + Hamburger Mobile + Collapse Desktop -->
        <div class="flex items-center gap-2 md:gap-2.5 lg:gap-3 min-w-0">
            <!-- Mobile Hamburger Drawer Trigger (< 1024px) -->
            <button
                type="button"
                @click="emit('update:isMobileMenuOpen', !props.isMobileMenuOpen)"
                class="lg:hidden w-11 h-11 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#00D084] hover:text-[#171B17] flex items-center justify-center shrink-0 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                aria-label="Buka menu navigasi"
                title="Menu Navigasi"
            >
                <Menu class="w-5 h-5" />
            </button>

            <!-- Desktop Sidebar Collapse Toggle (>= 1024px) -->
            <button
                type="button"
                @click="emit('update:isSidebarCollapsed', !props.isSidebarCollapsed)"
                class="hidden lg:flex w-9 h-9 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#00D084] hover:text-[#171B17] items-center justify-center shrink-0 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                :aria-label="props.isSidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'"
                :title="props.isSidebarCollapsed ? 'Perluas Sidebar' : 'Ciutkan Sidebar'"
            >
                <PanelLeftOpen v-if="props.isSidebarCollapsed" class="w-4 h-4" />
                <PanelLeftClose v-else class="w-4 h-4" />
            </button>

            <!-- Brand Icon -->
            <div class="hidden sm:flex w-9 h-9 rounded-xl dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] items-center justify-center text-[#00D084] shadow-xs shrink-0">
                <VetaLogo size="sm" />
            </div>

            <!-- Brand Title & Subtitle -->
            <div class="min-w-0">
                <div class="flex flex-col sm:flex-row sm:items-center gap-0.5 sm:gap-2">
                    <span class="font-display font-bold text-sm sm:text-base tracking-normal dark:text-[#F5F5F5] text-[#171B17] leading-tight truncate">
                        TERNAKVERSE
                    </span>
                    <span class="dark:bg-[#181818] bg-[#E4E8E1] border dark:border-[#1E1E1E] border-[#CBD2C8] text-[#00D084] text-[10px] sm:text-xs font-bold font-mono px-1.5 sm:px-2 py-0.5 rounded whitespace-nowrap shrink-0 self-start sm:self-auto leading-none sm:leading-normal">
                        PANEL ADMIN
                    </span>
                </div>
                <p class="text-xs dark:text-[#8A948E] text-[#737B71] hidden md:block leading-none mt-0.5 truncate max-w-[180px] lg:max-w-[190px] xl:max-w-xs">
                    Sistem Informasi Peternakan Kabupaten Banyumas
                </p>
            </div>
        </div>

        <!-- Bagian Kanan: Search Bar, Date Range, Navigasi Cepat, Quick Menu, Notifikasi, Theme Toggle & User Pill -->
        <div class="flex items-center gap-1.5 lg:gap-2 xl:gap-2.5 shrink-0">
            <!-- Search Bar Global with Ctrl+K shortcut badge -->
            <div class="relative hidden lg:flex items-center">
                <Search class="w-3.5 h-3.5 absolute left-3 dark:text-[#858585] text-[#737B71] pointer-events-none" />
                <input
                    ref="searchInputRef"
                    v-model="topSearch"
                    @keyup.enter="submitTopSearch"
                    type="text"
                    placeholder="Cari komoditas atau wilayah"
                    class="w-40 xl:w-60 h-9 dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] focus:dark:border-[#00D084]/60 focus:border-[#00D084]/60 rounded-lg pl-8 xl:pl-9 pr-14 xl:pr-16 text-xs dark:text-[#F5F5F5] text-[#171B17] dark:placeholder:text-[#858585] placeholder:text-[#737B71] outline-none transition-colors"
                />
                <div class="absolute right-1.5 xl:right-2 flex items-center pointer-events-none">
                    <kbd class="px-1.5 py-0.5 text-[11px] xl:text-xs font-mono font-medium dark:text-[#B3B3B3] text-[#555E54] dark:bg-[#181818] bg-[#E4E8E1] border dark:border-[#1E1E1E] border-[#CBD2C8] rounded shadow-xs">Ctrl + K</kbd>
                </div>
            </div>

            <!-- Date Range Picker interactive dropdown popover (>= 1024px) -->
            <div ref="dateDropdownRef" class="relative hidden lg:block">
                <button
                    type="button"
                    @click="isDateDropdownOpen = !isDateDropdownOpen"
                    class="flex items-center gap-1.5 xl:gap-2 h-9 dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/40 hover:border-[#171B17]/40 dark:text-[#F5F5F5] text-[#171B17] text-xs px-2.5 xl:px-3 rounded-lg transition-colors cursor-pointer select-none whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :title="`Rentang Waktu Data: ${selectedDateRange}`"
                    :aria-expanded="isDateDropdownOpen"
                    aria-haspopup="true"
                >
                    <Calendar class="w-3.5 h-3.5 dark:text-[#00D084] text-[#171B17] shrink-0" />
                    <span class="font-medium dark:text-[#F5F5F5] text-[#171B17] max-w-[100px] xl:max-w-none truncate">{{ selectedDateRange }}</span>
                    <ChevronDown
                        class="w-3 h-3 dark:text-[#858585] text-[#737B71] shrink-0 transition-transform duration-200"
                        :class="{ 'rotate-180': isDateDropdownOpen }"
                    />
                </button>

                <!-- Popover Dropdown -->
                <div
                    v-if="isDateDropdownOpen"
                    class="absolute right-0 top-full mt-1.5 w-80 rounded-xl bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] shadow-xl z-50 overflow-hidden focus:outline-none"
                    role="menu"
                >
                    <!-- Popover Header -->
                    <div class="px-3.5 py-2.5 border-b border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-between bg-[#FBFBFA] dark:bg-[#141414]">
                        <span class="text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]">
                            Rentang Waktu Data
                        </span>
                        <span class="text-[10px] font-mono px-1.5 py-0.5 rounded bg-[#00D084]/15 text-[#00D084] font-medium border border-[#00D084]/20">
                            2024 &ndash; 2026
                        </span>
                    </div>

                    <!-- Presets Section -->
                    <div class="p-1.5 space-y-0.5">
                        <div class="px-2 pt-1 pb-0.5 text-[9px] font-semibold text-[#858585] dark:text-[#666666] uppercase tracking-wider">
                            Pilihan Periode Standar
                        </div>
                        <button
                            v-for="preset in DATE_RANGE_PRESETS"
                            :key="preset.id"
                            type="button"
                            role="menuitem"
                            @click="selectPreset(preset)"
                            class="w-full text-left px-2.5 py-2 rounded-lg text-xs flex items-center justify-between transition-colors cursor-pointer group"
                            :class="[
                                selectedDateRange === preset.label
                                    ? 'bg-[#171B17] text-white dark:bg-[#252525] dark:text-[#00D084]'
                                    : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#222222]'
                            ]"
                        >
                            <div class="flex flex-col">
                                <span class="font-medium text-xs">{{ preset.label }}</span>
                                <span
                                    class="text-[10px] mt-0.5"
                                    :class="selectedDateRange === preset.label ? 'text-[#B3B3B3] dark:text-[#00D084]/80' : 'text-[#737B71] dark:text-[#858585]'"
                                >
                                    {{ preset.sublabel }}
                                </span>
                            </div>
                            <Check
                                v-if="selectedDateRange === preset.label"
                                class="w-3.5 h-3.5 shrink-0"
                                :class="selectedDateRange === preset.label ? 'text-white dark:text-[#00D084]' : ''"
                            />
                        </button>
                    </div>

                    <!-- Custom Standard Date Form Section -->
                    <div class="p-3 border-t border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#FBFBFA] dark:bg-[#121212]">
                        <div class="text-[9px] font-semibold text-[#858585] dark:text-[#666666] uppercase tracking-wider mb-2">
                            Pilih Rentang Tanggal Standar
                        </div>
                        <div class="grid grid-cols-2 gap-2 mb-2.5">
                            <div>
                                <label for="admin-topbar-start-date" class="block text-[10px] font-medium text-[#737B71] dark:text-[#858585] mb-1">
                                    Tanggal Mulai
                                </label>
                                <input
                                    id="admin-topbar-start-date"
                                    aria-label="Tanggal Mulai"
                                    v-model="startDateInput"
                                    type="date"
                                    min="2024-01-01"
                                    max="2026-12-31"
                                    class="w-full h-8 px-2 text-xs rounded-md bg-white dark:bg-[#1E1E1E] border border-[#CBD2C8] dark:border-[#333333] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:ring-1 focus:ring-[#00D084] focus:border-[#00D084] transition-colors [color-scheme:light] dark:[color-scheme:dark]"
                                />
                            </div>
                            <div>
                                <label for="admin-topbar-end-date" class="block text-[10px] font-medium text-[#737B71] dark:text-[#858585] mb-1">
                                    Tanggal Selesai
                                </label>
                                <input
                                    id="admin-topbar-end-date"
                                    aria-label="Tanggal Selesai"
                                    v-model="endDateInput"
                                    type="date"
                                    min="2024-01-01"
                                    max="2026-12-31"
                                    class="w-full h-8 px-2 text-xs rounded-md bg-white dark:bg-[#1E1E1E] border border-[#CBD2C8] dark:border-[#333333] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:ring-1 focus:ring-[#00D084] focus:border-[#00D084] transition-colors [color-scheme:light] dark:[color-scheme:dark]"
                                />
                            </div>
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1">
                            <span class="text-[10px] text-[#737B71] dark:text-[#858585]">
                                Format: Tanggal Biasa
                            </span>
                            <button
                                type="button"
                                @click="applyCustomDateRange"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#00D084] hover:bg-[#00B975] text-[#062117] transition-colors shadow-xs cursor-pointer flex items-center gap-1 active:scale-95 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            >
                                <Check class="w-3.5 h-3.5 stroke-[2.5]" />
                                <span>Terapkan</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Navigasi Cepat ke Portal Publik (Preview, >= 1024px) -->
            <button
                type="button"
                @click="emit('goToPublicPortal')"
                class="hidden lg:flex h-9 px-2.5 xl:px-3 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/40 hover:border-[#171B17]/40 text-xs font-medium dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#00D084] hover:text-[#171B17] items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                title="Buka Portal Publik (Pratinjau)"
            >
                <Globe class="w-3.5 h-3.5 shrink-0" />
                <span>Portal Publik</span>
            </button>

            <!-- Navigasi Cepat Kembali ke WebGIS Dinas (>= 1024px) -->
            <button
                type="button"
                @click="emit('goToDinasMap')"
                class="hidden lg:flex h-9 px-2.5 xl:px-3 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/50 hover:border-[#00D084]/50 text-xs font-medium text-[#00D084] items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                title="Buka Peta WebGIS Kuantitatif Dinas"
            >
                <Compass class="w-3.5 h-3.5 text-[#00D084] shrink-0" />
                <span>WebGIS Dinas</span>
            </button>

            <!-- Quick Menu Overflow Trigger (< 1024px: Search, Filter Tahun, Portal Publik, WebGIS Dinas) -->
            <div ref="quickMenuRef" class="relative lg:hidden">
                <button
                    type="button"
                    @click.stop="toggleQuickMenu"
                    class="w-11 h-11 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/40 hover:border-[#00D084]/40 flex items-center justify-center dark:text-[#F5F5F5] text-[#171B17] cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="{ 'dark:border-[#00D084] border-[#00D084] dark:text-[#00D084] text-[#00D084]': isQuickMenuOpen }"
                    aria-label="Menu cepat"
                    :aria-expanded="isQuickMenuOpen"
                    aria-haspopup="true"
                    title="Menu Cepat, Pencarian & Filter Periode"
                >
                    <X v-if="isQuickMenuOpen" class="w-4 h-4" />
                    <MoreVertical v-else class="w-4 h-4" />
                </button>

                <!-- Quick Menu Dropdown Panel -->
                <div
                    v-if="isQuickMenuOpen"
                    class="fixed left-3 right-3 top-14 mt-1 sm:absolute sm:left-auto sm:right-0 sm:top-full sm:mt-2 sm:w-80 max-h-[80vh] overflow-y-auto rounded-xl bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] shadow-2xl z-50"
                    role="menu"
                >
                    <!-- Pencarian Cepat -->
                    <div class="p-3 border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#FBFBFA] dark:bg-[#141414]">
                        <label for="admin-mobile-search" class="block text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585] mb-1.5">
                            Pencarian Global
                        </label>
                        <div class="flex items-center gap-1.5">
                            <div class="relative flex-1">
                                <Search class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 dark:text-[#858585] text-[#737B71] pointer-events-none" />
                                <input
                                    id="admin-mobile-search"
                                    v-model="topSearch"
                                    @keyup.enter="submitTopSearch"
                                    type="text"
                                    placeholder="Cari komoditas atau wilayah"
                                    class="w-full h-11 dark:bg-[#111111] bg-white border dark:border-[#242B28] border-[#CBD2C8] focus:border-[#00D084] rounded-lg pl-9 pr-3 text-xs dark:text-[#F5F5F5] text-[#171B17] dark:placeholder:text-[#858585] placeholder:text-[#737B71] outline-none transition-colors"
                                />
                            </div>
                            <button
                                type="button"
                                @click="submitTopSearch"
                                class="h-11 px-3 rounded-lg bg-[#00D084] hover:bg-[#00B975] text-[#062117] text-xs font-semibold shrink-0 cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            >
                                Cari
                            </button>
                        </div>
                    </div>

                    <!-- Navigasi Cepat Portal -->
                    <div class="p-2 border-b border-[#E0E4DD] dark:border-[#1E1E1E] flex flex-col gap-1">
                        <div class="px-2 pt-1 pb-0.5 text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]">
                            Navigasi Cepat
                        </div>
                        <button
                            type="button"
                            role="menuitem"
                            @click="handleQuickPortalPublic"
                            class="w-full min-h-11 px-3 rounded-lg text-left text-xs font-medium dark:text-[#F5F5F5] text-[#171B17] hover:bg-[#F4F5F2] dark:hover:bg-[#222222] flex items-center gap-2.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <Globe class="w-4 h-4 dark:text-[#B3B3B3] text-[#444C43] shrink-0" />
                            <span>Portal Publik</span>
                        </button>
                        <button
                            type="button"
                            role="menuitem"
                            @click="handleQuickDinasMap"
                            class="w-full min-h-11 px-3 rounded-lg text-left text-xs font-semibold text-[#00D084] hover:bg-[#F4F5F2] dark:hover:bg-[#222222] flex items-center gap-2.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <Compass class="w-4 h-4 text-[#00D084] shrink-0" />
                            <span>WebGIS Dinas</span>
                        </button>
                    </div>

                    <!-- Filter Tahun / Rentang Waktu -->
                    <div class="p-2 border-b border-[#E0E4DD] dark:border-[#1E1E1E] space-y-1">
                        <div class="px-2 pt-1 pb-0.5 flex items-center justify-between">
                            <span class="text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#858585]">
                                Filter Periode Data
                            </span>
                            <span class="text-[10px] font-mono text-[#00D084] truncate max-w-[140px]">{{ selectedDateRange }}</span>
                        </div>
                        <button
                            v-for="preset in DATE_RANGE_PRESETS"
                            :key="`mobile-${preset.id}`"
                            type="button"
                            role="menuitem"
                            @click="selectPreset(preset)"
                            class="w-full min-h-11 text-left px-3 py-2 rounded-lg text-xs flex items-center justify-between transition-colors cursor-pointer"
                            :class="[
                                selectedDateRange === preset.label
                                    ? 'bg-[#171B17] text-white dark:bg-[#252525] dark:text-[#00D084]'
                                    : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#222222]'
                            ]"
                        >
                            <span class="font-medium">{{ preset.label }}</span>
                            <Check
                                v-if="selectedDateRange === preset.label"
                                class="w-3.5 h-3.5 shrink-0"
                            />
                        </button>
                    </div>

                    <!-- Theme Switcher (< sm) -->
                    <div class="sm:hidden p-3 flex items-center justify-between bg-[#FBFBFA] dark:bg-[#141414]">
                        <span class="text-xs font-medium dark:text-[#B3B3B3] text-[#444C43]">Tampilan Tema</span>
                        <ThemeToggle size="sm" compact />
                    </div>
                </div>
            </div>

            <!-- Notification Bell & Interactive Popover -->
            <div ref="notificationContainerRef" class="relative">
                <button
                    type="button"
                    @click.stop="isNotificationOpen = !isNotificationOpen; if (isNotificationOpen) isQuickMenuOpen = false"
                    class="relative w-11 h-11 lg:w-9 lg:h-9 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/40 hover:border-[#00D084]/40 flex items-center justify-center dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#00D084] hover:text-[#171B17] cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="{ 'dark:border-[#00D084] border-[#00D084] dark:text-[#00D084] text-[#00D084]': isNotificationOpen }"
                    :aria-expanded="isNotificationOpen"
                    aria-haspopup="true"
                    aria-label="Pusat Peringatan & Notifikasi Dini"
                    title="Pusat Peringatan & Notifikasi Dini"
                >
                    <span
                        v-if="unreadNotificationCount > 0"
                        class="w-2 h-2 rounded-full bg-[#DC625F] absolute top-2 right-2 ring-2 dark:ring-[#090909] ring-white"
                    ></span>
                    <Bell class="w-4 h-4" />
                </button>

                <!-- Popover Dropdown -->
                <NotificationPopover
                    v-if="isNotificationOpen"
                    :is-open="isNotificationOpen"
                    :is-super-admin="props.isSuperAdmin"
                    :kecamatan-list="props.kecamatanList"
                    @close="isNotificationOpen = false"
                    @navigate="handleNotificationNavigate"
                    @select-tab="handleSelectTabFromNotification"
                    @update:unread-count="handleUnreadCountUpdate"
                />
            </div>

            <!-- Theme Toggle Component (Obsidian Dark <-> Porcelain Light, inline >= sm) -->
            <div class="hidden sm:flex shrink-0">
                <ThemeToggle size="sm" compact />
            </div>

            <!-- User Profile Pill: Dynamic Authenticated User -->
            <button
                type="button"
                @click="emit('selectTab', 'profile')"
                class="flex items-center justify-center gap-2 w-11 h-11 lg:w-auto lg:h-9 lg:px-2 xl:pl-2 xl:pr-3 rounded-lg dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] hover:dark:border-[#00D084]/50 hover:border-[#00D084]/50 cursor-pointer transition-colors shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                :title="`Profil: ${props.userName} (${userRoleBadge.label})`"
                :aria-label="`Profil: ${props.userName}`"
            >
                <div class="w-7 h-7 rounded-full bg-[#00D084] text-[#062117] font-bold text-xs flex items-center justify-center shrink-0 shadow-xs">
                    {{ userInitial }}
                </div>
                <div class="hidden xl:flex flex-col text-left leading-tight">
                    <span class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] truncate max-w-28">{{ props.userName }}</span>
                    <span class="text-xs font-medium" :class="userRoleBadge.colorClass">{{ userRoleBadge.label }}</span>
                </div>
                <ChevronDown class="w-3 h-3 dark:text-[#858585] text-[#737B71] hidden xl:inline" />
            </button>
        </div>
    </header>
</template>
