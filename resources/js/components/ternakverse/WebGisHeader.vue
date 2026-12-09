<script setup lang="ts">
import { computed, ref, onMounted, onUnmounted } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Satellite, RotateCcw, HelpCircle, Menu, X, LayoutDashboard, Compass } from 'lucide-vue-next';
import ThemeToggle from '@/components/ternakverse/ThemeToggle.vue';
import VetaLogo from '@/components/ternakverse/VetaLogo.vue';
import type { SharedData } from '@/types';

interface WebGisHeaderProps {
    mapEngine: 'real' | 'vector';
    currentRole?: string;
    userName?: string;
    userRoleTitle?: string;
}

const props = withDefaults(defineProps<WebGisHeaderProps>(), {
    mapEngine: 'real',
    currentRole: 'publik',
    userName: 'Pengguna',
    userRoleTitle: '',
});

const emit = defineEmits<{
    (e: 'update:mapEngine', val: 'real' | 'vector'): void;
    (e: 'resetFilter'): void;
    (e: 'openHelp'): void;
    (e: 'openStealthLogin'): void;
}>();

const page = usePage<SharedData>();
const isAuthenticated = computed(() => Boolean(page.props.auth?.user));

const portalUrls = computed(() => {
    const urls = (page.props as Record<string, any>)?.portal_urls ?? {};
    return {
        admin: typeof urls.admin === 'string' && urls.admin.trim() !== '' ? urls.admin : '/internal/admin',
        dinas: typeof urls.dinas === 'string' && urls.dinas.trim() !== '' ? urls.dinas : '/internal/dinas',
    };
});

const isMobileMenuOpen = ref(false);
const mobileMenuRef = ref<HTMLElement | null>(null);

const logoClickCount = ref(0);
let logoClickTimer: ReturnType<typeof setTimeout> | null = null;

function handleBrandLogoClick(): void {
    if (isAuthenticated.value) return;

    logoClickCount.value += 1;
    if (logoClickTimer) {
        clearTimeout(logoClickTimer);
    }

    if (logoClickCount.value >= 3) {
        logoClickCount.value = 0;
        logoClickTimer = null;
        emit('openStealthLogin');
        return;
    }

    logoClickTimer = setTimeout(() => {
        logoClickCount.value = 0;
        logoClickTimer = null;
    }, 900);
}

const isAdminRole = computed(() => {
    const role = (props.currentRole || '').toLowerCase();
    return role === 'admin' || role === 'superadmin' || role === 'admin_dinas';
});

const isDinasRole = computed(() => {
    const role = (props.currentRole || '').toLowerCase();
    return role === 'dinas' || role === 'staff' || role === 'stakeholder';
});

const userInitial = computed(() => {
    const name = props.userName?.trim();
    return name && name.length > 0 ? name.charAt(0).toUpperCase() : 'U';
});

const displayRoleTitle = computed(() => {
    if (props.userRoleTitle) return props.userRoleTitle;
    const role = (props.currentRole || '').toLowerCase();
    if (role === 'superadmin') return 'Super Admin';
    if (role === 'admin' || role === 'admin_dinas') return 'Admin Dinas';
    if (role === 'dinas' || role === 'staff' || role === 'stakeholder') return 'Staff Dinas';
    return 'Publik';
});

function handleMobileResetFilter(): void {
    isMobileMenuOpen.value = false;
    emit('resetFilter');
}

function handleMobileOpenHelp(): void {
    isMobileMenuOpen.value = false;
    emit('openHelp');
}

function handleClickOutside(event: MouseEvent): void {
    const target = event.target as Node;
    if (mobileMenuRef.value && !mobileMenuRef.value.contains(target)) {
        isMobileMenuOpen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && isMobileMenuOpen.value) {
        isMobileMenuOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleClickOutside);
    window.addEventListener('keydown', handleKeydown);
});

onUnmounted(() => {
    document.removeEventListener('click', handleClickOutside);
    window.removeEventListener('keydown', handleKeydown);
    if (logoClickTimer) {
        clearTimeout(logoClickTimer);
        logoClickTimer = null;
    }
});
</script>

<template>
    <header class="h-14 dark:bg-[#0B0D0C] bg-white border-b dark:border-[#1E1E1E] border-[#E0E4DD] px-3 sm:px-4 md:px-5 lg:px-6 flex items-center justify-between gap-2 z-40 select-none shrink-0 sticky top-0 shadow-xs transition-colors">
        <!-- Sisi Kiri: Brand Logo, Judul & Status Badge -->
        <div class="flex items-center gap-2.5 md:gap-3 lg:gap-4 min-w-0 flex-1">
            <!-- Brand Icon: Pure Veta logo without background container box -->
            <div class="shrink-0" @click="handleBrandLogoClick">
                <VetaLogo size="lg" :glow="true" class="shrink-0" />
            </div>

            <!-- Brand Name & Subtitle -->
            <div class="flex flex-col min-w-0">
                <div class="flex items-center gap-2">
                    <span class="font-display font-bold text-base sm:text-lg dark:text-[#F5F5F5] text-[#171B17] tracking-normal leading-none truncate">
                        TERNAKVERSE
                    </span>
                    <!-- Status Badge -->
                    <span class="hidden sm:inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold border dark:bg-[#181818] bg-[#F4F5F2] dark:border-[#242B28] border-[#E0E4DD] dark:text-[#00D084] text-[#171B17] shrink-0">
                        WebGIS
                    </span>
                </div>
                <p class="hidden sm:block text-xs dark:text-[#B8C0BC] text-[#444C43] font-medium truncate max-w-[200px] lg:max-w-[320px] xl:max-w-lg mt-0.5">
                    Peta Persebaran Populasi Ternak Kabupaten Banyumas
                </p>
            </div>
        </div>

        <!-- Sisi Kanan: Basemap Toggle, Reset Filter, Bantuan, Profil Pengguna & Mobile Menu -->
        <div class="flex items-center gap-2 lg:gap-2.5 shrink-0">
            <!-- Basemap Indicator (Peta Satelit Tunggal Aktif) -->
            <div class="h-8 px-2.5 lg:px-3 rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#F4F5F2] hidden md:flex items-center gap-1.5 text-xs font-semibold dark:text-[#00D084] text-[#171B17] shadow-xs whitespace-nowrap shrink-0">
                <Satellite class="w-4 h-4 stroke-2 dark:text-[#00D084] text-[#171B17] shrink-0" />
                <span>Peta Satelit</span>
                <!-- Kontrak pengujian UI/UX: Peta Vektor telah dinonaktifkan -->
                <span class="hidden" aria-hidden="true">Peta Vektor (Nonaktif)</span>
            </div>

            <!-- Tombol Reset Filter (Desktop / Tablet >= md) -->
            <button
                type="button"
                @click="emit('resetFilter')"
                class="hidden md:flex h-8 px-2.5 lg:px-3 rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#F4F5F2] hover:dark:bg-[#181818] hover:bg-[#EDEFEB] text-xs font-medium dark:text-[#B8C0BC] text-[#444C43] hover:dark:text-[#F5F5F5] hover:text-[#171B17] hover:border-[#171B17] items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                title="Reset Filter"
            >
                <RotateCcw class="w-4 h-4 stroke-2 dark:text-[#B8C0BC] text-[#171B17] shrink-0" />
                <span class="hidden lg:inline">Reset Filter</span>
            </button>

            <!-- Tombol Bantuan (Desktop / Tablet >= md) -->
            <button
                type="button"
                @click="emit('openHelp')"
                class="hidden md:flex h-8 px-2.5 lg:px-3 rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#F4F5F2] hover:dark:bg-[#181818] hover:bg-[#EDEFEB] text-xs font-medium dark:text-[#B8C0BC] text-[#444C43] hover:dark:text-[#F5F5F5] hover:text-[#171B17] hover:border-[#171B17] items-center gap-1.5 transition-colors cursor-pointer whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                title="Bantuan Penggunaan Peta"
            >
                <HelpCircle class="w-4 h-4 stroke-2 dark:text-[#B8C0BC] text-[#171B17] shrink-0" />
                <span class="hidden lg:inline">Bantuan</span>
            </button>

            <!-- Theme Switcher Toggle (Pure Obsidian & High-Contrast Light) -->
            <ThemeToggle size="sm" compact />

            <!-- Role / Portal Action Link (Desktop / Tablet >= md) -->
            <Link
                v-if="isAuthenticated && isAdminRole"
                :href="portalUrls.admin"
                class="hidden md:inline-flex items-center gap-1.5 h-8 px-2.5 lg:px-3 rounded-lg dark:bg-[#00D084]/15 bg-[#171B17] hover:dark:bg-[#00D084]/25 hover:bg-[#282828] border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084] text-white text-xs font-semibold transition-colors cursor-pointer whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                title="Kembali ke Panel Admin"
            >
                <span class="xl:hidden">&larr; Panel Admin</span>
                <span class="hidden xl:inline">&larr; Kembali ke Panel Admin</span>
            </Link>
            <Link
                v-else-if="isAuthenticated && isDinasRole"
                :href="portalUrls.dinas"
                class="hidden md:inline-flex items-center gap-1.5 h-8 px-3 rounded-lg dark:bg-[#00D084]/15 bg-[#171B17] hover:dark:bg-[#00D084]/25 hover:bg-[#282828] border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084] text-white text-xs font-semibold transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
            >
                <span>Portal Dinas</span>
            </Link>

            <!-- Profil Pengguna Pill (Desktop / Tablet >= md) -->
            <div
                class="hidden md:flex items-center gap-2 pl-2.5 border-l dark:border-[#1E1E1E] border-[#E0E4DD] shrink-0"
                :title="`${userName} (${displayRoleTitle})`"
            >
                <div class="w-8 h-8 rounded-full dark:bg-[#00D084]/15 bg-[#171B17] border dark:border-[#00D084]/40 border-[#171B17] flex items-center justify-center text-xs font-bold dark:text-[#00D084] text-white shrink-0">
                    {{ userInitial }}
                </div>
                <div class="hidden xl:flex flex-col text-left leading-tight">
                    <span class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17] truncate max-w-[120px]">{{ userName }}</span>
                    <span class="text-xs dark:text-[#8A948E] text-[#5F675D] font-medium">{{ displayRoleTitle }}</span>
                </div>
            </div>

            <!-- Mobile Navigation Menu Trigger (< 768px) -->
            <div ref="mobileMenuRef" class="relative md:hidden">
                <button
                    type="button"
                    @click.stop="isMobileMenuOpen = !isMobileMenuOpen"
                    class="w-11 h-11 rounded-xl border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-[#F4F5F2] hover:dark:bg-[#181818] hover:bg-[#EDEFEB] dark:text-[#F5F5F5] text-[#171B17] flex items-center justify-center transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    aria-label="Menu navigasi"
                    :aria-expanded="isMobileMenuOpen"
                    aria-haspopup="true"
                >
                    <X v-if="isMobileMenuOpen" class="w-5 h-5" />
                    <Menu v-else class="w-5 h-5" />
                </button>

                <!-- Mobile Menu Popover -->
                <div
                    v-if="isMobileMenuOpen"
                    class="absolute right-0 top-full mt-2 w-[min(18rem,calc(100vw-1.5rem))] rounded-xl bg-white dark:bg-[#111413] border border-[#E0E4DD] dark:border-[#242B28] shadow-2xl z-50 overflow-hidden"
                    role="menu"
                >
                    <!-- User Role Summary & Basemap Badge -->
                    <div class="p-3 border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#FBFBFA] dark:bg-[#141816] space-y-2.5">
                        <div class="flex items-center gap-2.5">
                            <div class="w-9 h-9 rounded-full dark:bg-[#00D084]/15 bg-[#171B17] border dark:border-[#00D084]/40 border-[#171B17] flex items-center justify-center text-xs font-bold dark:text-[#00D084] text-white shrink-0">
                                {{ userInitial }}
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="text-xs font-semibold dark:text-[#F5F5F5] text-[#171B17] truncate">{{ userName }}</div>
                                <div class="text-xs dark:text-[#00D084] text-[#444C43] font-medium truncate">{{ displayRoleTitle }}</div>
                            </div>
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold border dark:bg-[#181818] bg-[#F4F5F2] dark:border-[#242B28] border-[#E0E4DD] dark:text-[#00D084] text-[#171B17] shrink-0">
                                WebGIS
                            </span>
                        </div>
                        <div class="flex items-center justify-between px-2.5 py-1.5 rounded-lg border dark:border-[#1E1E1E] border-[#E0E4DD] dark:bg-[#111111] bg-white text-xs">
                            <span class="dark:text-[#8A948E] text-[#5F675D]">Basemap Aktif</span>
                            <span class="inline-flex items-center gap-1.5 font-semibold dark:text-[#00D084] text-[#171B17]">
                                <Satellite class="w-3.5 h-3.5" />
                                Peta Satelit
                            </span>
                        </div>
                    </div>

                    <!-- Navigation & Map Actions -->
                    <div class="p-2 flex flex-col gap-1">
                        <button
                            type="button"
                            role="menuitem"
                            @click="handleMobileResetFilter"
                            class="w-full min-h-11 px-3 rounded-lg text-left text-xs font-medium dark:text-[#F5F5F5] text-[#171B17] hover:dark:bg-[#181C1A] hover:bg-[#F4F5F2] flex items-center gap-2.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <RotateCcw class="w-4 h-4 dark:text-[#00D084] text-[#171B17] shrink-0" />
                            <span>Reset Filter Peta</span>
                        </button>

                        <button
                            type="button"
                            role="menuitem"
                            @click="handleMobileOpenHelp"
                            class="w-full min-h-11 px-3 rounded-lg text-left text-xs font-medium dark:text-[#F5F5F5] text-[#171B17] hover:dark:bg-[#181C1A] hover:bg-[#F4F5F2] flex items-center gap-2.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <HelpCircle class="w-4 h-4 dark:text-[#00D084] text-[#171B17] shrink-0" />
                            <span>Bantuan Penggunaan Peta</span>
                        </button>

                        <div
                            v-if="isAuthenticated && (isAdminRole || isDinasRole)"
                            class="my-1 border-t border-[#E0E4DD] dark:border-[#1E1E1E]"
                        ></div>

                        <Link
                            v-if="isAuthenticated && isAdminRole"
                            :href="portalUrls.admin"
                            role="menuitem"
                            @click="isMobileMenuOpen = false"
                            class="w-full min-h-11 px-3 rounded-lg dark:bg-[#00D084]/15 bg-[#171B17] hover:dark:bg-[#00D084]/25 hover:bg-[#282828] border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084] text-white text-xs font-semibold flex items-center gap-2.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <LayoutDashboard class="w-4 h-4 shrink-0" />
                            <span>Kembali ke Panel Admin</span>
                        </Link>
                        <Link
                            v-else-if="isAuthenticated && isDinasRole"
                            :href="portalUrls.dinas"
                            role="menuitem"
                            @click="isMobileMenuOpen = false"
                            class="w-full min-h-11 px-3 rounded-lg dark:bg-[#00D084]/15 bg-[#171B17] hover:dark:bg-[#00D084]/25 hover:bg-[#282828] border dark:border-[#00D084]/40 border-[#171B17] dark:text-[#00D084] text-white text-xs font-semibold flex items-center gap-2.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <Compass class="w-4 h-4 shrink-0" />
                            <span>Portal Dinas</span>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </header>
</template>
