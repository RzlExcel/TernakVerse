<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import {
    LayoutDashboard,
    FolderKanban,
    PlusSquare,
    ShieldAlert,
    Building2,
    FileDown,
    User,
    ShieldCheck,
    Compass,
    LogOut,
    X,
    Database,
    ClipboardCheck,
    Users,
    PhoneCall,
    TrendingUp,
    FileSearch,
} from 'lucide-vue-next';
import VetaLogo from '../VetaLogo.vue';
import type { AdminTab } from '../../../composables/ternakverse/admin/useAdminPortal';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';

export type ExtendedAdminTab = AdminTab | 'uat' | 'users' | 'puskeswan_cs' | 'produksi';

const props = defineProps<{
    currentTab: ExtendedAdminTab;
    isMobileMenuOpen: boolean;
    isSidebarCollapsed: boolean;
    isSuperAdmin?: boolean;
    userRole?: string;
}>();

const emit = defineEmits<{
    (e: 'selectTab', tab: ExtendedAdminTab): void;
    (e: 'startCreateNew'): void;
    (e: 'update:isMobileMenuOpen', val: boolean): void;
    (e: 'goToPublicPortal'): void;
    (e: 'goToDinasMap'): void;
    (e: 'logout'): void;
}>();

interface NavItem {
    id: ExtendedAdminTab;
    label: string;
    group: 'utama' | 'monitoring';
    icon: typeof LayoutDashboard;
}

const { can, canAny } = usePermissions();
const page = usePage();

const portalUrls = computed(() => {
    const raw = (page.props as { portal_urls?: Record<string, string> } | undefined)?.portal_urls;
    return {
        dinas: raw?.dinas || '/internal/dinas',
        dashboard: raw?.dashboard || '/dinas/dashboard',
        uat: raw?.uat || '/internal/admin/uat',
        audit: raw?.audit || '/admin/audit-logs',
    };
});

const mainNavItems: NavItem[] = [
    { id: 'dashboard', label: 'Dashboard', group: 'utama', icon: LayoutDashboard },
    { id: 'data', label: 'Data Peternakan', group: 'utama', icon: FolderKanban },
    { id: 'produksi', label: 'Produksi Ternak', group: 'utama', icon: TrendingUp },
    { id: 'create', label: 'Input Data Baru', group: 'utama', icon: PlusSquare },
];

const allMonitoringNavItems: NavItem[] = [
    { id: 'ews', label: 'Monitoring EWS', group: 'monitoring', icon: ShieldAlert },
    { id: 'rph', label: 'Fasilitas RPH', group: 'monitoring', icon: Building2 },
    { id: 'uat', label: 'Hasil Uji Coba', group: 'monitoring', icon: ClipboardCheck },
    { id: 'master_data', label: 'Data Referensi', group: 'monitoring', icon: Database },
    { id: 'governance', label: 'Keamanan Sistem', group: 'monitoring', icon: ShieldCheck },
    { id: 'laporan', label: 'Ekspor Laporan', group: 'monitoring', icon: FileDown },
    { id: 'profile', label: 'Pengaturan Akun', group: 'monitoring', icon: User },
    { id: 'puskeswan_cs', label: 'Kontak Puskeswan', group: 'monitoring', icon: PhoneCall },
    { id: 'users', label: 'Kelola Pengguna', group: 'monitoring', icon: Users },
    { id: 'rbac', label: 'Role & Permission', group: 'monitoring', icon: ShieldCheck },
];

const SUPERADMIN_TABS: ReadonlySet<ExtendedAdminTab> = new Set([
    'master_data',
    'rbac',
    'governance',
    'users',
    'puskeswan_cs',
]);

function canViewNavItem(tab: ExtendedAdminTab): boolean {
    if (props.isSuperAdmin) {
        return true;
    }
    if (SUPERADMIN_TABS.has(tab)) {
        return false;
    }
    if (tab === 'dashboard') {
        return can('dashboard.view');
    }
    if (tab === 'data') {
        return canAny(['population.view', 'disease.view']);
    }
    if (tab === 'produksi') {
        return can('production.view');
    }
    if (tab === 'create') {
        return canAny(['population.create', 'disease.create']);
    }
    if (tab === 'ews') {
        return can('ews.view');
    }
    if (tab === 'rph') {
        return can('webgis.view');
    }
    if (tab === 'laporan') {
        return can('reports.view');
    }
    if (tab === 'uat') {
        return can('uat.view');
    }
    return true;
}

const visibleMainNavItems = computed<NavItem[]>(() => {
    if (props.isSuperAdmin) {
        return mainNavItems;
    }
    return mainNavItems.filter((item) => canViewNavItem(item.id));
});

const visibleMonitoringNavItems = computed<NavItem[]>(() => {
    if (props.isSuperAdmin) {
        return allMonitoringNavItems;
    }
    return allMonitoringNavItems.filter((item) => canViewNavItem(item.id));
});

const currentLiveTime = ref<string>('');

function updateLiveTime(): void {
    const now = new Date();
    currentLiveTime.value = new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    }).format(now);
}

let clockInterval: ReturnType<typeof setInterval> | null = null;

onMounted(() => {
    updateLiveTime();
    clockInterval = setInterval(updateLiveTime, 30000);
});

onUnmounted(() => {
    if (clockInterval) {
        clearInterval(clockInterval);
    }
});

function handleNavClick(tab: ExtendedAdminTab): void {
    if (tab === 'create') {
        emit('startCreateNew');
    } else {
        emit('selectTab', tab);
    }
    emit('update:isMobileMenuOpen', false);
}
</script>

<template>
    <!-- ==================================================== -->
    <!-- DESKTOP COLLAPSIBLE SIDEBAR (>= 1024px)              -->
    <!-- ==================================================== -->
    <aside
        class="hidden lg:flex h-full flex-shrink-0 dark:bg-[#0E1210] bg-[#F4F5F2] border-r dark:border-[#1E2622] border-[#E0E4DD] flex-col justify-between select-none z-20 transition-[width,padding] duration-200"
        :class="props.isSidebarCollapsed ? 'w-20 p-2' : 'w-60 p-3'"
    >
        <!-- BAGIAN MENU ATAS -->
        <div class="space-y-4 overflow-y-auto pr-0.5">
            <!-- Kategori 1: MENU UTAMA -->
            <div class="space-y-1">
                <div
                    v-if="!props.isSidebarCollapsed"
                    class="px-3 py-1 text-xs font-semibold tracking-normal dark:text-[#8A948E] text-[#737B71]"
                >
                    Menu Utama
                </div>
                <button
                    v-for="item in visibleMainNavItems"
                    :key="item.id"
                    type="button"
                    @click="handleNavClick(item.id)"
                    :title="item.label"
                    class="w-full h-9 rounded-lg flex items-center text-xs font-medium transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="[
                        props.isSidebarCollapsed ? 'justify-center px-0' : 'text-left px-3 gap-2.5 justify-between',
                        props.currentTab === item.id
                            ? 'bg-[#171B17] text-white shadow-xs font-semibold dark:bg-[#181818] dark:text-[#F5F5F5]'
                            : 'text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] hover:dark:text-[#F5F5F5] hover:bg-[#EDEFEB] hover:dark:bg-[#1E1E1E]',
                    ]"
                >
                    <div class="flex items-center min-w-0" :class="props.isSidebarCollapsed ? 'justify-center' : 'gap-2.5'">
                        <component
                            :is="item.icon"
                            class="w-4 h-4 flex-shrink-0"
                            :class="props.currentTab === item.id ? 'text-[#00D084]' : 'text-[#737B71] dark:text-[#B3B3B3]'"
                        />
                        <span v-if="!props.isSidebarCollapsed" class="truncate">{{ item.label }}</span>
                    </div>
                </button>
            </div>

            <!-- Kategori 2: MONITORING & FASILITAS -->
            <div class="space-y-1">
                <div
                    v-if="!props.isSidebarCollapsed"
                    class="px-3 py-1 text-xs font-semibold tracking-normal dark:text-[#8A948E] text-[#737B71]"
                >
                    MONITORING &amp; FASILITAS
                </div>
                <button
                    v-for="item in visibleMonitoringNavItems"
                    :key="item.id"
                    type="button"
                    @click="handleNavClick(item.id)"
                    :title="item.label"
                    class="w-full h-9 rounded-lg flex items-center text-xs font-medium transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="[
                        props.isSidebarCollapsed ? 'justify-center px-0' : 'text-left px-3 gap-2.5 justify-between',
                        props.currentTab === item.id
                            ? 'bg-[#171B17] text-white shadow-xs font-semibold dark:bg-[#181818] dark:text-[#F5F5F5]'
                            : 'text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] hover:dark:text-[#F5F5F5] hover:bg-[#EDEFEB] hover:dark:bg-[#1E1E1E]',
                    ]"
                >
                    <div class="flex items-center min-w-0" :class="props.isSidebarCollapsed ? 'justify-center' : 'gap-2.5'">
                        <component
                            :is="item.icon"
                            class="w-4 h-4 flex-shrink-0"
                            :class="props.currentTab === item.id ? 'text-[#00D084]' : 'text-[#737B71] dark:text-[#B3B3B3]'"
                        />
                        <span v-if="!props.isSidebarCollapsed" class="truncate">{{ item.label }}</span>
                    </div>
                    <span
                        v-if="!props.isSidebarCollapsed && (item.id === 'master_data' || item.id === 'governance' || item.id === 'rbac' || item.id === 'users' || item.id === 'puskeswan_cs')"
                        class="text-[9px] font-mono font-bold px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border border-emerald-500/20 shrink-0"
                    >
                        SA
                    </span>
                </button>
            </div>
        </div>

        <!-- BAGIAN BAWAH: STATUS SINKRONISASI, TAUTAN EKSTERNAL & LOGOUT -->
        <div class="pt-3 border-t dark:border-[#1E1E1E] border-[#E0E4DD] space-y-2 flex-shrink-0">
            <!-- Operational Sync Status Card -->
            <div
                v-if="!props.isSidebarCollapsed"
                class="p-2.5 rounded-xl dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] flex items-center gap-2.5 shadow-xs"
            >
                <span class="w-2 h-2 rounded-full bg-[#00D084] shrink-0"></span>
                <div class="min-w-0 flex-1">
                    <div class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] leading-tight truncate">
                        Sistem Berjalan Normal
                    </div>
                    <div class="text-xs dark:text-[#8A948E] text-[#737B71] leading-tight mt-0.5 truncate">
                        Terakhir sinkron: {{ currentLiveTime || 'Sinkronisasi...' }}
                    </div>
                </div>
            </div>
            <div
                v-else
                class="w-full flex justify-center py-1"
                :title="`Sistem Berjalan Normal (Terakhir sinkron: ${currentLiveTime || 'Sinkronisasi...'})`"
            >
                <span class="w-2.5 h-2.5 rounded-full bg-[#00D084]"></span>
            </div>

            <!-- Tautan Eksternal & Logout -->
            <div class="space-y-1">
                <div
                    v-if="!props.isSidebarCollapsed"
                    class="px-2 text-xs font-semibold tracking-normal dark:text-[#8A948E] text-[#737B71]"
                >
                    Tautan Eksternal
                </div>

                <button
                    v-if="can('webgis.view')"
                    type="button"
                    @click="emit('goToDinasMap')"
                    :title="`WebGIS Dinas (${portalUrls.dinas})`"
                    class="w-full h-8 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="props.isSidebarCollapsed ? 'justify-center px-0' : 'px-3 gap-2'"
                >
                    <Compass class="w-3.5 h-3.5 text-[#00D084] flex-shrink-0" />
                    <span v-if="!props.isSidebarCollapsed">WebGIS Dinas</span>
                </button>

                <a
                    v-if="can('dashboard.view')"
                    :href="portalUrls.dashboard"
                    title="Dashboard Eksekutif Dinas"
                    class="w-full h-8 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="props.isSidebarCollapsed ? 'justify-center px-0' : 'px-3 gap-2'"
                >
                    <LayoutDashboard class="w-3.5 h-3.5 text-teal-500 flex-shrink-0" />
                    <span v-if="!props.isSidebarCollapsed">Dashboard Dinas</span>
                </a>

                <a
                    v-if="can('audit.view')"
                    :href="portalUrls.audit"
                    title="Riwayat Aktivitas"
                    class="w-full h-8 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="props.isSidebarCollapsed ? 'justify-center px-0' : 'px-3 gap-2'"
                >
                    <FileSearch class="w-3.5 h-3.5 text-amber-500 flex-shrink-0" />
                    <span v-if="!props.isSidebarCollapsed">Riwayat Aktivitas</span>
                </a>

                <a
                    v-if="can('uat.view')"
                    :href="portalUrls.uat"
                    title="Halaman Hasil Uji Coba"
                    class="w-full h-8 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    :class="props.isSidebarCollapsed ? 'justify-center px-0' : 'px-3 gap-2'"
                >
                    <ClipboardCheck class="w-3.5 h-3.5 text-sky-500 flex-shrink-0" />
                    <span v-if="!props.isSidebarCollapsed">Halaman Uji Coba</span>
                </a>

                <button
                    type="button"
                    @click="emit('logout')"
                    title="Keluar Sesi"
                    class="w-full h-8 rounded-lg text-[#DC625F] hover:text-[#EF8784] dark:hover:bg-[#181818] hover:bg-[#FBEAEA] font-medium text-xs flex items-center transition-colors mt-1 cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#DC625F]"
                    :class="props.isSidebarCollapsed ? 'justify-center px-0' : 'px-3 gap-2'"
                >
                    <LogOut class="w-3.5 h-3.5 flex-shrink-0" />
                    <span v-if="!props.isSidebarCollapsed">Keluar Sesi</span>
                </button>
            </div>

            <!-- App Branding Footer -->
            <div
                v-if="!props.isSidebarCollapsed"
                class="px-2 pt-2 border-t dark:border-[#1E1E1E] border-[#E0E4DD] text-xs dark:text-[#8A948E] text-[#737B71] leading-snug"
            >
                <div class="font-bold dark:text-[#F5F5F5] text-[#171B17] tracking-wide">TERNAKVERSE</div>
                <div class="text-xs dark:text-[#8A948E] text-[#737B71]">Dinas Pertanian Kabupaten Banyumas</div>
            </div>
        </div>
    </aside>

    <!-- ==================================================== -->
    <!-- MOBILE SLIDE-OVER NAVIGATION DRAWER (< 1024px)       -->
    <!-- ==================================================== -->
    <div
        v-if="props.isMobileMenuOpen"
        class="fixed inset-0 z-50 lg:hidden flex"
        role="dialog"
        aria-modal="true"
        aria-label="Navigasi Panel Admin"
    >
        <!-- Backdrop -->
        <div
            class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity"
            @click="emit('update:isMobileMenuOpen', false)"
        ></div>

        <!-- Drawer Panel -->
        <aside class="relative z-10 w-72 max-w-[85vw] h-full dark:bg-[#0E1210] bg-[#F4F5F2] border-r dark:border-[#1E2622] border-[#E0E4DD] p-4 flex flex-col justify-between select-none shadow-2xl">
            <div class="space-y-4 overflow-y-auto">
                <!-- Header Drawer -->
                <div class="flex items-center justify-between pb-3 border-b dark:border-[#1E1E1E] border-[#E0E4DD]">
                    <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-xl dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] flex items-center justify-center text-[#00D084] shadow-xs shrink-0">
                            <VetaLogo size="sm" />
                        </div>
                        <div>
                            <div class="font-display font-extrabold text-sm dark:text-[#F5F5F5] text-[#171B17] leading-none">
                                TERNAKVERSE
                            </div>
                            <span class="text-xs font-mono text-[#00D084] font-bold">PANEL ADMIN</span>
                        </div>
                    </div>
                    <button
                        type="button"
                        @click="emit('update:isMobileMenuOpen', false)"
                        class="w-8 h-8 rounded-lg border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#181818] bg-white dark:text-[#B3B3B3] text-[#444C43] hover:dark:text-[#F5F5F5] hover:text-[#171B17] flex items-center justify-center cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        aria-label="Tutup menu navigasi"
                    >
                        <X class="w-4 h-4" />
                    </button>
                </div>

                <!-- MENU UTAMA -->
                <div class="space-y-1">
                    <div class="px-3 py-1 text-xs font-semibold tracking-normal dark:text-[#8A948E] text-[#737B71]">
                        Menu Utama
                    </div>
                    <button
                        v-for="item in visibleMainNavItems"
                        :key="item.id"
                        type="button"
                        @click="handleNavClick(item.id)"
                        class="w-full text-left px-3 h-10 rounded-lg flex items-center justify-between text-xs font-medium transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        :class="
                            props.currentTab === item.id
                                ? 'bg-[#171B17] text-white shadow-xs font-semibold dark:bg-[#181818] dark:text-[#F5F5F5]'
                                : 'text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] hover:dark:text-[#F5F5F5] hover:bg-[#EDEFEB] hover:dark:bg-[#1E1E1E]'
                        "
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <component
                                :is="item.icon"
                                class="w-4 h-4 flex-shrink-0"
                                :class="props.currentTab === item.id ? 'text-[#00D084]' : 'text-[#737B71] dark:text-[#B3B3B3]'"
                            />
                            <span class="truncate">{{ item.label }}</span>
                        </div>
                    </button>
                </div>

                <!-- MONITORING & FASILITAS -->
                <div class="space-y-1">
                    <div class="px-3 py-1 text-xs font-semibold tracking-normal dark:text-[#8A948E] text-[#737B71]">
                        MONITORING &amp; FASILITAS
                    </div>
                    <button
                        v-for="item in visibleMonitoringNavItems"
                        :key="item.id"
                        type="button"
                        @click="handleNavClick(item.id)"
                        class="w-full text-left px-3 h-10 rounded-lg flex items-center justify-between text-xs font-medium transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        :class="
                            props.currentTab === item.id
                                ? 'bg-[#171B17] text-white shadow-xs font-semibold dark:bg-[#181818] dark:text-[#F5F5F5]'
                                : 'text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] hover:dark:text-[#F5F5F5] hover:bg-[#EDEFEB] hover:dark:bg-[#1E1E1E]'
                        "
                    >
                        <div class="flex items-center gap-3 min-w-0">
                            <component
                                :is="item.icon"
                                class="w-4 h-4 flex-shrink-0"
                                :class="props.currentTab === item.id ? 'text-[#00D084]' : 'text-[#737B71] dark:text-[#B3B3B3]'"
                            />
                            <span class="truncate">{{ item.label }}</span>
                        </div>
                        <span
                            v-if="item.id === 'master_data' || item.id === 'governance' || item.id === 'rbac' || item.id === 'users' || item.id === 'puskeswan_cs'"
                            class="text-[9px] font-mono font-bold px-1.5 py-0.5 rounded bg-emerald-500/10 text-emerald-600 dark:text-[#00D084] border border-emerald-500/20 shrink-0"
                        >
                            SA
                        </span>
                    </button>
                </div>
            </div>

            <!-- Footer Drawer -->
            <div class="pt-3 border-t dark:border-[#1E1E1E] border-[#E0E4DD] space-y-2 flex-shrink-0">
                <!-- Mobile Sync Status Card -->
                <div class="p-2.5 rounded-xl dark:bg-[#181818] bg-white border dark:border-[#1E1E1E] border-[#E0E4DD] flex items-center gap-2.5 shadow-xs">
                    <span class="w-2 h-2 rounded-full bg-[#00D084] shrink-0"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-xs font-bold dark:text-[#F5F5F5] text-[#171B17] leading-tight">
                            Sistem Berjalan Normal
                        </div>
                        <div class="text-xs dark:text-[#8A948E] text-[#737B71] leading-tight mt-0.5">
                            Terakhir sinkron: {{ currentLiveTime || 'Sinkronisasi...' }}
                        </div>
                    </div>
                </div>

                <div class="space-y-1">
                    <button
                        v-if="can('webgis.view')"
                        type="button"
                        @click="emit('goToDinasMap')"
                        class="w-full h-9 px-3 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center gap-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <Compass class="w-4 h-4 text-[#00D084]" />
                        <span>WebGIS Dinas</span>
                    </button>
                    <a
                        v-if="can('dashboard.view')"
                        :href="portalUrls.dashboard"
                        class="w-full h-9 px-3 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center gap-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <LayoutDashboard class="w-4 h-4 text-teal-500" />
                        <span>Dashboard Dinas</span>
                    </a>
                    <a
                        v-if="can('audit.view')"
                        :href="portalUrls.audit"
                        class="w-full h-9 px-3 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center gap-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <FileSearch class="w-4 h-4 text-amber-500" />
                        <span>Riwayat Aktivitas</span>
                    </a>
                    <a
                        v-if="can('uat.view')"
                        :href="portalUrls.uat"
                        class="w-full h-9 px-3 rounded-lg dark:text-[#B3B3B3] text-[#444C43] hover:text-[#00D084] dark:hover:text-[#00D084] dark:hover:bg-[#1E1E1E] hover:bg-[#EDEFEB] font-medium text-xs flex items-center gap-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <ClipboardCheck class="w-4 h-4 text-sky-500" />
                        <span>Halaman Uji Coba</span>
                    </a>
                    <button
                        type="button"
                        @click="emit('logout')"
                        class="w-full h-9 px-3 rounded-lg text-[#DC625F] hover:text-[#EF8784] dark:hover:bg-[#181818] hover:bg-[#FBEAEA] font-medium text-xs flex items-center gap-2 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#DC625F]"
                    >
                        <LogOut class="w-4 h-4" />
                        <span>Keluar Sesi</span>
                    </button>
                </div>

                <!-- Drawer Branding -->
                <div class="px-2 pt-1 border-t dark:border-[#1E1E1E] border-[#E0E4DD] text-xs dark:text-[#8A948E] text-[#737B71]">
                    <div class="font-bold dark:text-[#F5F5F5] text-[#171B17]">TERNAKVERSE</div>
                    <div class="text-xs dark:text-[#8A948E] text-[#737B71]">Dinas Pertanian Kabupaten Banyumas</div>
                </div>
            </div>
        </aside>
    </div>
</template>
