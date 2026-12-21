<script setup lang="ts">
import { ref, computed, watch, inject, onMounted, onUnmounted, type Ref, type ComputedRef } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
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
    LayoutDashboard,
    FolderKanban,
    PlusSquare,
    ShieldAlert,
    Building2,
    FileDown,
    User,
    Database,
    ShieldCheck,
    PhoneCall,
    Users,
    MapPin,
    Layers,
    CornerDownLeft,
    TrendingUp,
} from 'lucide-vue-next';
import ThemeToggle from '../ThemeToggle.vue';
import VetaLogo from '../VetaLogo.vue';
import NotificationPopover, { type NotificationNavigatePayload } from './NotificationPopover.vue';
import type { ExtendedAdminTab } from './AdminSidebarNav.vue';
import { usePermissions } from '../../../composables/ternakverse/usePermissions';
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
    (e: 'selectTab', tab: ExtendedAdminTab): void;
    (e: 'selectCategory', category: string): void;
    (e: 'globalSearch', query: string): void;
    (e: 'goToPublicPortal'): void;
    (e: 'goToDinasMap'): void;
    (e: 'dateRangeChanged', range: { startDate: string; endDate: string; label: string }): void;
    (e: 'filterYear', year: number | 'all'): void;
}>();

const { can, canAny } = usePermissions();
const page = usePage();

const portalUrls = computed(() => {
    const raw = (page.props as { portal_urls?: Record<string, string> } | undefined)?.portal_urls;
    return {
        dinas: raw?.dinas || '/internal/dinas',
        dashboard: raw?.dashboard || '/dinas/dashboard',
        audit: raw?.audit || '/admin/audit-logs',
    };
});

const topSearch = ref('');
const searchInputRef = ref<HTMLInputElement | null>(null);
const searchContainerRef = ref<HTMLElement | null>(null);
const isCommandPaletteOpen = ref(false);
const isMobileSearchFocused = ref(false);
const activeResultIndex = ref(0);

interface CommandPaletteMenuItem {
    id: string;
    kind: 'menu';
    label: string;
    sublabel: string;
    keywords: string;
    icon: typeof LayoutDashboard;
    tab?: ExtendedAdminTab;
    externalAction?: 'dinas_map' | 'public_portal' | 'dinas_dashboard' | 'audit_logs';
    badge?: string;
    superAdminOnly?: boolean;
    allowed?: () => boolean;
}

interface CommandPaletteKecamatanItem {
    id: string;
    kind: 'kecamatan';
    label: string;
    sublabel: string;
    zona: KecamatanData['zona'];
    nama: string;
}

interface CommandPaletteCommodityItem {
    id: string;
    kind: 'commodity';
    label: string;
    sublabel: string;
    filterKey: string;
    keywords: string;
}

type CommandPaletteItem =
    | CommandPaletteMenuItem
    | CommandPaletteKecamatanItem
    | CommandPaletteCommodityItem;

const MENU_PALETTE_ITEMS: CommandPaletteMenuItem[] = [
    {
        id: 'menu-dashboard',
        kind: 'menu',
        label: 'Dashboard',
        sublabel: 'Ringkasan KPI, grafik & aktivitas terbaru',
        keywords: 'beranda ringkasan utama kpi analitik',
        icon: LayoutDashboard,
        tab: 'dashboard',
        allowed: () => can('dashboard.view'),
    },
    {
        id: 'menu-data',
        kind: 'menu',
        label: 'Data Peternakan',
        sublabel: 'Tabel populasi, produksi & filter 27 kecamatan',
        keywords: 'tabel populasi ternak kecamatan survei',
        icon: FolderKanban,
        tab: 'data',
        allowed: () => canAny(['population.view', 'disease.view']),
    },
    {
        id: 'menu-produksi',
        kind: 'menu',
        label: 'Produksi Ternak',
        sublabel: 'Kelola data produksi daging, susu & telur',
        keywords: 'produksi komoditas daging susu telur pangan',
        icon: TrendingUp,
        tab: 'produksi',
        allowed: () => can('production.view'),
    },
    {
        id: 'menu-create',
        kind: 'menu',
        label: 'Input Data Baru',
        sublabel: 'Form input & pembaruan data survei triwulan',
        keywords: 'tambah form input survei entry baru',
        icon: PlusSquare,
        tab: 'create',
        allowed: () => canAny(['population.create', 'disease.create']),
    },
    {
        id: 'menu-ews',
        kind: 'menu',
        label: 'Monitoring EWS',
        sublabel: 'Peringatan dini wabah PMK, LSD & zonasi risiko',
        keywords: 'wabah pmk lsd zonasi darurat peringatan dini',
        icon: ShieldAlert,
        tab: 'ews',
        allowed: () => can('ews.view'),
    },
    {
        id: 'menu-rph',
        kind: 'menu',
        label: 'Fasilitas RPH',
        sublabel: 'Status operasional RPH, Puskeswan & Pasar Hewan',
        keywords: 'rumah potong hewan pasar hewan puskeswan fasilitas',
        icon: Building2,
        tab: 'rph',
        allowed: () => can('webgis.view'),
    },
    {
        id: 'menu-laporan',
        kind: 'menu',
        label: 'Ekspor Laporan',
        sublabel: 'Unduh laporan PDF, Excel, CSV & Dokumen Peta',
        keywords: 'pdf excel csv kugi iso dokumen peta unduh cetak rekap',
        icon: FileDown,
        tab: 'laporan',
        allowed: () => can('reports.view'),
    },
    {
        id: 'menu-profile',
        kind: 'menu',
        label: 'Pengaturan Akun',
        sublabel: 'Profil petugas, notifikasi & preferensi sesi',
        keywords: 'profil akun petugas sandi notifikasi',
        icon: User,
        tab: 'profile',
    },
    {
        id: 'menu-master-data',
        kind: 'menu',
        label: 'Data Referensi',
        sublabel: 'Kelola daftar wilayah, ternak & penyakit',
        keywords: 'referensi master wilayah jenis ternak penyakit',
        icon: Database,
        tab: 'master_data',
        badge: 'SA',
        superAdminOnly: true,
    },
    {
        id: 'menu-governance',
        kind: 'menu',
        label: 'Keamanan Sistem',
        sublabel: 'Mode pemeliharaan, pembatasan IP & pengumuman darurat',
        keywords: 'maintenance firewall ip banner darurat keamanan tata kelola',
        icon: ShieldCheck,
        tab: 'governance',
        badge: 'SA',
        superAdminOnly: true,
    },
    {
        id: 'menu-puskeswan-cs',
        kind: 'menu',
        label: 'Kontak Puskeswan',
        sublabel: 'Kelola kontak petugas layanan & WhatsApp VETA',
        keywords: 'kontak petugas whatsapp layanan puskeswan cs veta',
        icon: PhoneCall,
        tab: 'puskeswan_cs',
        badge: 'SA',
        superAdminOnly: true,
    },
    {
        id: 'menu-users',
        kind: 'menu',
        label: 'Kelola Pengguna',
        sublabel: 'Tambah, ubah & nonaktifkan akun pengguna internal',
        keywords: 'pengguna user staff admin akun manajemen',
        icon: Users,
        tab: 'users',
        badge: 'SA',
        superAdminOnly: true,
    },
    {
        id: 'menu-rbac',
        kind: 'menu',
        label: 'Role & Permission',
        sublabel: 'Matriks peran dan otorisasi hak akses modul',
        keywords: 'hak akses peran rbac otorisasi izin',
        icon: ShieldCheck,
        tab: 'rbac',
        badge: 'SA',
        superAdminOnly: true,
    },
    {
        id: 'menu-dinas-map',
        kind: 'menu',
        label: 'WebGIS Dinas',
        sublabel: 'Buka peta spasial kuantitatif interaktif Dinas',
        keywords: 'peta spasial gis webgis choropleth dinas',
        icon: Compass,
        externalAction: 'dinas_map',
        badge: 'Peta',
        allowed: () => can('webgis.view'),
    },
    {
        id: 'menu-dinas-dashboard',
        kind: 'menu',
        label: 'Dashboard Dinas',
        sublabel: 'Ringkasan analitik eksekutif Dinas Pertanian',
        keywords: 'eksekutif dinas dashboard analitik',
        icon: LayoutDashboard,
        externalAction: 'dinas_dashboard',
        badge: 'Dinas',
        allowed: () => can('dashboard.view'),
    },
    {
        id: 'menu-audit-logs',
        kind: 'menu',
        label: 'Riwayat Aktivitas',
        sublabel: 'Catatan perubahan data & aktivitas pengguna sistem',
        keywords: 'audit trail log forensik mutasi aktivitas riwayat',
        icon: ShieldCheck,
        externalAction: 'audit_logs',
        badge: 'Riwayat',
        allowed: () => can('audit.view'),
    },
    {
        id: 'menu-public-portal',
        kind: 'menu',
        label: 'Portal Publik',
        sublabel: 'Pratinjau portal informasi publik TernakVerse',
        keywords: 'publik pratinjau halaman depan portal',
        icon: Globe,
        externalAction: 'public_portal',
        badge: 'Publik',
    },
];

const COMMODITY_PALETTE_ITEMS: CommandPaletteCommodityItem[] = [
    {
        id: 'commodity-sapi-potong',
        kind: 'commodity',
        label: 'Sapi Potong',
        sublabel: 'Saring sentra populasi > 500 ekor',
        filterKey: 'sapi_potong',
        keywords: 'sapi potong daging ternak besar ruminansia',
    },
    {
        id: 'commodity-sapi-perah',
        kind: 'commodity',
        label: 'Sapi Perah',
        sublabel: 'Saring sentra populasi > 50 ekor',
        filterKey: 'sapi_perah',
        keywords: 'sapi perah susu laktasi ternak besar',
    },
    {
        id: 'commodity-kambing',
        kind: 'commodity',
        label: 'Kambing Potong',
        sublabel: 'Saring sentra populasi > 1.000 ekor',
        filterKey: 'kambing',
        keywords: 'kambing potong pedaging ternak kecil',
    },
    {
        id: 'commodity-kambing-perah',
        kind: 'commodity',
        label: 'Kambing Perah',
        sublabel: 'Saring sentra populasi > 200 ekor',
        filterKey: 'kambing_perah',
        keywords: 'kambing perah etawa susu ternak kecil',
    },
    {
        id: 'commodity-domba',
        kind: 'commodity',
        label: 'Domba',
        sublabel: 'Saring sentra populasi > 500 ekor',
        filterKey: 'domba',
        keywords: 'domba ternak kecil ruminansia',
    },
    {
        id: 'commodity-unggas',
        kind: 'commodity',
        label: 'Ayam Broiler / Potong',
        sublabel: 'Saring sentra populasi > 5.000 ekor',
        filterKey: 'unggas',
        keywords: 'ayam broiler potong pedaging unggas',
    },
    {
        id: 'commodity-ayam-petelur',
        kind: 'commodity',
        label: 'Ayam Petelur / Layer',
        sublabel: 'Saring sentra populasi > 1.000 ekor',
        filterKey: 'ayam_petelur',
        keywords: 'ayam petelur layer telur unggas',
    },
];

const normalizedPaletteQuery = computed(() => topSearch.value.trim().toLowerCase());

const paletteMenuResults = computed<CommandPaletteMenuItem[]>(() => {
    const q = normalizedPaletteQuery.value;
    const accessible = MENU_PALETTE_ITEMS.filter((item) => {
        if (props.isSuperAdmin) {
            return true;
        }
        if (item.superAdminOnly) {
            return false;
        }
        return item.allowed ? item.allowed() : true;
    });

    if (!q) {
        return accessible.slice(0, 6);
    }

    return accessible.filter(
        (item) =>
            item.label.toLowerCase().includes(q) ||
            item.sublabel.toLowerCase().includes(q) ||
            item.keywords.toLowerCase().includes(q)
    );
});

const paletteKecamatanResults = computed<CommandPaletteKecamatanItem[]>(() => {
    const q = normalizedPaletteQuery.value;
    const source = props.kecamatanList ?? [];
    const matched = !q
        ? source
        : source.filter(
              (k) =>
                  k.nama.toLowerCase().includes(q) ||
                  k.kode_kec.toLowerCase().includes(q)
          );

    const canViewPop = can('population.view');

    return matched.slice(0, 6).map((k) => ({
        id: `kec-${k.id || k.kode_kec}`,
        kind: 'kecamatan' as const,
        label: k.nama,
        sublabel: canViewPop
            ? `Kode ${k.kode_kec} · ${(k.sapi_potong || 0).toLocaleString('id-ID')} sapi potong`
            : `Kode ${k.kode_kec}`,
        zona: k.zona,
        nama: k.nama,
    }));
});

const paletteCommodityResults = computed<CommandPaletteCommodityItem[]>(() => {
    if (!can('population.view')) {
        return [];
    }
    const q = normalizedPaletteQuery.value;
    if (!q) {
        return COMMODITY_PALETTE_ITEMS;
    }
    return COMMODITY_PALETTE_ITEMS.filter(
        (item) =>
            item.label.toLowerCase().includes(q) ||
            item.sublabel.toLowerCase().includes(q) ||
            item.keywords.toLowerCase().includes(q)
    );
});

const flattenedPaletteItems = computed<CommandPaletteItem[]>(() => [
    ...paletteMenuResults.value,
    ...paletteKecamatanResults.value,
    ...paletteCommodityResults.value,
]);

const paletteIndexMap = computed<Map<string, number>>(() => {
    const map = new Map<string, number>();
    flattenedPaletteItems.value.forEach((item, idx) => {
        map.set(item.id, idx);
    });
    return map;
});

const activePaletteItemId = computed<string | undefined>(() => {
    const item = flattenedPaletteItems.value[activeResultIndex.value];
    return item ? `cmd-opt-${item.id}` : undefined;
});

watch(topSearch, () => {
    activeResultIndex.value = 0;
});

watch(flattenedPaletteItems, (items) => {
    if (activeResultIndex.value >= items.length) {
        activeResultIndex.value = 0;
    }
});

function openCommandPalette(): void {
    isCommandPaletteOpen.value = true;
    isDateDropdownOpen.value = false;
    isNotificationOpen.value = false;
    activeResultIndex.value = 0;
}

function closeCommandPalette(): void {
    isCommandPaletteOpen.value = false;
    isMobileSearchFocused.value = false;
}

function selectPaletteItem(item: CommandPaletteItem): void {
    if (item.kind === 'menu') {
        if (item.externalAction === 'dinas_map') {
            emit('goToDinasMap');
        } else if (item.externalAction === 'dinas_dashboard') {
            router.visit(portalUrls.value.dashboard);
        } else if (item.externalAction === 'audit_logs') {
            router.visit(portalUrls.value.audit);
        } else if (item.externalAction === 'public_portal') {
            emit('goToPublicPortal');
        } else if (item.tab) {
            emit('selectTab', item.tab);
        }
    } else if (item.kind === 'kecamatan') {
        emit('globalSearch', item.nama);
    } else if (item.kind === 'commodity') {
        emit('selectCategory', item.filterKey);
    }

    topSearch.value = '';
    isCommandPaletteOpen.value = false;
    isMobileSearchFocused.value = false;
    isQuickMenuOpen.value = false;
    searchInputRef.value?.blur();
}

function getZonaBadgeClass(zona: KecamatanData['zona']): string {
    if (zona === 'bahaya') {
        return 'bg-rose-500/15 text-rose-600 dark:text-rose-400 border-rose-500/25';
    }
    if (zona === 'waspada') {
        return 'bg-amber-500/15 text-amber-600 dark:text-amber-400 border-amber-500/25';
    }
    return 'bg-emerald-500/15 text-emerald-600 dark:text-[#00D084] border-emerald-500/25';
}

function getZonaBadgeLabel(zona: KecamatanData['zona']): string {
    if (zona === 'bahaya') return 'Bahaya';
    if (zona === 'waspada') return 'Waspada';
    return 'Aman';
}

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

function handleSelectTabFromNotification(tab: ExtendedAdminTab): void {
    isNotificationOpen.value = false;
    emit('selectTab', tab);
}

function handleUnreadCountUpdate(count: number): void {
    unreadNotificationCount.value = count;
}

// Interactive Date Range Dropdown Popover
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

const injectedActiveYear = inject<Ref<number | 'all'> | ComputedRef<number | 'all'> | null>('adminActiveYearFilter', null);
const activeYear = computed<number | 'all'>(() => injectedActiveYear?.value ?? 'all');
const hasUserSelectedDate = ref(false);
const isDateDropdownOpen = ref(false);
const dateDropdownRef = ref<HTMLElement | null>(null);

export interface DateRangePreset {
    id: string;
    label: string;
    sublabel: string;
    startDate: string;
    endDate: string;
    year: number | 'all';
}

const dateRangePresets = computed<DateRangePreset[]>(() => {
    const years = availableYears.value;
    const latest = latestAvailableYear.value;
    const earliest = earliestAvailableYear.value;
    const rangeLabel = earliest === latest ? String(latest) : `${earliest} - ${latest}`;

    const presets: DateRangePreset[] = [
        {
            id: 'all',
            label: `Semua Periode (${rangeLabel})`,
            sublabel: `Rentang Arsip Lengkap ${years.length} Tahun`,
            startDate: `${earliest}-01-01`,
            endDate: `${latest}-12-31`,
            year: 'all',
        },
    ];

    years.forEach((year, idx) => {
        const isLatest = idx === 0;
        const isEarliest = idx === years.length - 1 && years.length > 1;
        const label = isLatest
            ? `Tahun ${year} (Terbaru)`
            : isEarliest
                ? `Tahun ${year} (Data Awal)`
                : `Tahun ${year}`;
        const sublabel = year === 2026
            ? 'Data Berjalan Terkini (1 Okt 2026 - 31 Okt 2026)'
            : isLatest
                ? 'Data Berjalan Terkini'
                : isEarliest
                    ? 'Data Historis Awal Pencatatan'
                    : 'Data Tahunan Konsolidasi';
        presets.push({
            id: String(year),
            label,
            sublabel,
            startDate: `${year}-01-01`,
            endDate: `${year}-12-31`,
            year,
        });
    });

    return presets;
});

function getPresetForYear(year: number | 'all'): DateRangePreset | undefined {
    return dateRangePresets.value.find((p) => p.year === year) ?? dateRangePresets.value[0];
}

const initialPreset = getPresetForYear(activeYear.value);
const selectedDateRange = ref(
    initialPreset?.label ?? `Semua Periode (${earliestAvailableYear.value} - ${latestAvailableYear.value})`
);
const startDateInput = ref(initialPreset?.startDate ?? `${earliestAvailableYear.value}-01-01`);
const endDateInput = ref(initialPreset?.endDate ?? `${latestAvailableYear.value}-12-31`);

watch(
    [availableYears, latestAvailableYear],
    () => {
        if (hasUserSelectedDate.value) return;
        const preset = getPresetForYear(activeYear.value);
        if (!preset) return;
        selectedDateRange.value = preset.label;
        startDateInput.value = preset.startDate;
        endDateInput.value = preset.endDate;
    },
    { deep: true }
);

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
    hasUserSelectedDate.value = true;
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
    hasUserSelectedDate.value = true;
    selectedDateRange.value = label;

    const fallbackYearStr = String(latestAvailableYear.value);
    const startYear = parseInt(start.split('-')[0] ?? fallbackYearStr, 10);
    const endYear = parseInt(end.split('-')[0] ?? fallbackYearStr, 10);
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
    if (searchContainerRef.value && !searchContainerRef.value.contains(target)) {
        isCommandPaletteOpen.value = false;
    }
    if (dateDropdownRef.value && !dateDropdownRef.value.contains(target)) {
        isDateDropdownOpen.value = false;
    }
    if (notificationContainerRef.value && !notificationContainerRef.value.contains(target)) {
        isNotificationOpen.value = false;
    }
    if (quickMenuRef.value && !quickMenuRef.value.contains(target)) {
        isQuickMenuOpen.value = false;
        isMobileSearchFocused.value = false;
    }
}

function submitTopSearch(): void {
    if (topSearch.value.trim()) {
        emit('globalSearch', topSearch.value.trim());
        isCommandPaletteOpen.value = false;
        isMobileSearchFocused.value = false;
        isQuickMenuOpen.value = false;
    }
}

function handleSearchKeydown(e: KeyboardEvent): void {
    const items = flattenedPaletteItems.value;
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (!isCommandPaletteOpen.value && !isQuickMenuOpen.value) {
            openCommandPalette();
        }
        if (items.length > 0) {
            activeResultIndex.value = (activeResultIndex.value + 1) % items.length;
        }
        return;
    }
    if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (!isCommandPaletteOpen.value && !isQuickMenuOpen.value) {
            openCommandPalette();
        }
        if (items.length > 0) {
            activeResultIndex.value = (activeResultIndex.value - 1 + items.length) % items.length;
        }
        return;
    }
    if (e.key === 'Enter') {
        e.preventDefault();
        const isOpen = isCommandPaletteOpen.value || isMobileSearchFocused.value || topSearch.value.trim().length > 0;
        const selected = items[activeResultIndex.value];
        if (isOpen && selected) {
            selectPaletteItem(selected);
        } else {
            submitTopSearch();
        }
        return;
    }
    if (e.key === 'Escape') {
        e.preventDefault();
        closeCommandPalette();
        searchInputRef.value?.blur();
    }
}

function handleKeydown(e: KeyboardEvent): void {
    if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        openCommandPalette();
        searchInputRef.value?.focus();
        searchInputRef.value?.select();
    } else if (e.key === 'Escape') {
        isCommandPaletteOpen.value = false;
        isMobileSearchFocused.value = false;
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
            <!-- Search Bar Global with Ctrl+K Command Palette -->
            <div ref="searchContainerRef" class="relative hidden lg:flex items-center">
                <Search class="w-3.5 h-3.5 absolute left-3 dark:text-[#858585] text-[#737B71] pointer-events-none" />
                <input
                    ref="searchInputRef"
                    v-model="topSearch"
                    @focus="openCommandPalette"
                    @input="isCommandPaletteOpen = true"
                    @keydown="handleSearchKeydown"
                    type="text"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-controls="admin-command-palette-listbox"
                    :aria-expanded="isCommandPaletteOpen"
                    :aria-activedescendant="isCommandPaletteOpen ? activePaletteItemId : undefined"
                    placeholder="Cari menu, wilayah, atau komoditas"
                    class="w-44 xl:w-64 h-9 dark:bg-[#111111] bg-[#F4F5F2] border dark:border-[#1E1E1E] border-[#E0E4DD] focus:dark:border-[#00D084]/60 focus:border-[#00D084]/60 rounded-lg pl-8 xl:pl-9 pr-14 xl:pr-16 text-xs dark:text-[#F5F5F5] text-[#171B17] dark:placeholder:text-[#858585] placeholder:text-[#737B71] outline-none transition-colors"
                />
                <div class="absolute right-1.5 xl:right-2 flex items-center pointer-events-none">
                    <kbd class="px-1.5 py-0.5 text-[11px] xl:text-xs font-mono font-medium dark:text-[#B3B3B3] text-[#555E54] dark:bg-[#181818] bg-[#E4E8E1] border dark:border-[#1E1E1E] border-[#CBD2C8] rounded shadow-xs">Ctrl + K</kbd>
                </div>

                <!-- Command Palette Results Dropdown -->
                <div
                    v-if="isCommandPaletteOpen"
                    id="admin-command-palette-listbox"
                    role="listbox"
                    aria-label="Hasil pencarian global"
                    class="absolute right-0 top-full mt-1.5 w-[380px] xl:w-[420px] max-w-[calc(100vw-2rem)] rounded-xl bg-white dark:bg-[#141715] border border-[#E0E4DD] dark:border-[#1E2622] text-[#171B17] dark:text-[#F5F5F5] shadow-2xl z-50 overflow-hidden"
                >
                    <div class="max-h-[400px] overflow-y-auto p-1.5 space-y-2">
                        <!-- Group 1: Menu & Modul -->
                        <div v-if="paletteMenuResults.length > 0" class="space-y-0.5">
                            <div class="px-2.5 pt-1 pb-0.5 flex items-center justify-between text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#8A948E]">
                                <span>Menu &amp; Modul</span>
                                <span class="font-mono text-[9px]">{{ paletteMenuResults.length }}</span>
                            </div>
                            <button
                                v-for="item in paletteMenuResults"
                                :key="item.id"
                                :id="`cmd-opt-${item.id}`"
                                type="button"
                                role="option"
                                :aria-selected="paletteIndexMap.get(item.id) === activeResultIndex"
                                @mouseenter="activeResultIndex = paletteIndexMap.get(item.id) ?? 0"
                                @mousedown.prevent="selectPaletteItem(item)"
                                class="w-full text-left px-2.5 py-2 rounded-lg text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                :class="
                                    paletteIndexMap.get(item.id) === activeResultIndex
                                        ? 'bg-[#171B17] text-white dark:bg-[#1E2622] dark:text-[#F5F5F5]'
                                        : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#1B201D]'
                                "
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <component
                                        :is="item.icon"
                                        class="w-4 h-4 shrink-0"
                                        :class="
                                            paletteIndexMap.get(item.id) === activeResultIndex
                                                ? 'text-[#00D084]'
                                                : 'text-[#737B71] dark:text-[#8A948E]'
                                        "
                                    />
                                    <div class="min-w-0">
                                        <div class="font-medium truncate">{{ item.label }}</div>
                                        <div
                                            class="text-[10px] truncate"
                                            :class="
                                                paletteIndexMap.get(item.id) === activeResultIndex
                                                    ? 'text-[#B3B3B3] dark:text-[#9CA8A1]'
                                                    : 'text-[#737B71] dark:text-[#858585]'
                                            "
                                        >
                                            {{ item.sublabel }}
                                        </div>
                                    </div>
                                </div>
                                <span
                                    v-if="item.badge"
                                    class="text-[9px] font-mono font-bold px-1.5 py-0.5 rounded bg-[#00D084]/15 text-[#00D084] border border-[#00D084]/25 shrink-0"
                                >
                                    {{ item.badge }}
                                </span>
                            </button>
                        </div>

                        <!-- Group 2: Wilayah Kecamatan -->
                        <div v-if="paletteKecamatanResults.length > 0" class="space-y-0.5">
                            <div class="px-2.5 pt-1 pb-0.5 flex items-center justify-between text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#8A948E]">
                                <span>Wilayah Kecamatan</span>
                                <span class="font-mono text-[9px]">{{ paletteKecamatanResults.length }}</span>
                            </div>
                            <button
                                v-for="item in paletteKecamatanResults"
                                :key="item.id"
                                :id="`cmd-opt-${item.id}`"
                                type="button"
                                role="option"
                                :aria-selected="paletteIndexMap.get(item.id) === activeResultIndex"
                                @mouseenter="activeResultIndex = paletteIndexMap.get(item.id) ?? 0"
                                @mousedown.prevent="selectPaletteItem(item)"
                                class="w-full text-left px-2.5 py-2 rounded-lg text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                :class="
                                    paletteIndexMap.get(item.id) === activeResultIndex
                                        ? 'bg-[#171B17] text-white dark:bg-[#1E2622] dark:text-[#F5F5F5]'
                                        : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#1B201D]'
                                "
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <MapPin
                                        class="w-4 h-4 shrink-0"
                                        :class="
                                            paletteIndexMap.get(item.id) === activeResultIndex
                                                ? 'text-[#00D084]'
                                                : 'text-[#737B71] dark:text-[#8A948E]'
                                        "
                                    />
                                    <div class="min-w-0">
                                        <div class="font-medium truncate">{{ item.label }}</div>
                                        <div
                                            class="text-[10px] truncate"
                                            :class="
                                                paletteIndexMap.get(item.id) === activeResultIndex
                                                    ? 'text-[#B3B3B3] dark:text-[#9CA8A1]'
                                                    : 'text-[#737B71] dark:text-[#858585]'
                                            "
                                        >
                                            {{ item.sublabel }}
                                        </div>
                                    </div>
                                </div>
                                <span
                                    class="text-[9px] font-mono font-semibold px-1.5 py-0.5 rounded border shrink-0"
                                    :class="getZonaBadgeClass(item.zona)"
                                >
                                    {{ getZonaBadgeLabel(item.zona) }}
                                </span>
                            </button>
                        </div>

                        <!-- Group 3: Komoditas Ternak -->
                        <div v-if="paletteCommodityResults.length > 0" class="space-y-0.5">
                            <div class="px-2.5 pt-1 pb-0.5 flex items-center justify-between text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#8A948E]">
                                <span>Komoditas Ternak</span>
                                <span class="font-mono text-[9px]">{{ paletteCommodityResults.length }}</span>
                            </div>
                            <button
                                v-for="item in paletteCommodityResults"
                                :key="item.id"
                                :id="`cmd-opt-${item.id}`"
                                type="button"
                                role="option"
                                :aria-selected="paletteIndexMap.get(item.id) === activeResultIndex"
                                @mouseenter="activeResultIndex = paletteIndexMap.get(item.id) ?? 0"
                                @mousedown.prevent="selectPaletteItem(item)"
                                class="w-full text-left px-2.5 py-2 rounded-lg text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                :class="
                                    paletteIndexMap.get(item.id) === activeResultIndex
                                        ? 'bg-[#171B17] text-white dark:bg-[#1E2622] dark:text-[#F5F5F5]'
                                        : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#1B201D]'
                                "
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <Layers
                                        class="w-4 h-4 shrink-0"
                                        :class="
                                            paletteIndexMap.get(item.id) === activeResultIndex
                                                ? 'text-[#00D084]'
                                                : 'text-[#737B71] dark:text-[#8A948E]'
                                        "
                                    />
                                    <div class="min-w-0">
                                        <div class="font-medium truncate">{{ item.label }}</div>
                                        <div
                                            class="text-[10px] truncate"
                                            :class="
                                                paletteIndexMap.get(item.id) === activeResultIndex
                                                    ? 'text-[#B3B3B3] dark:text-[#9CA8A1]'
                                                    : 'text-[#737B71] dark:text-[#858585]'
                                            "
                                        >
                                            {{ item.sublabel }}
                                        </div>
                                    </div>
                                </div>
                                <CornerDownLeft
                                    v-if="paletteIndexMap.get(item.id) === activeResultIndex"
                                    class="w-3.5 h-3.5 text-[#00D084] shrink-0"
                                />
                            </button>
                        </div>

                        <!-- Empty State -->
                        <div
                            v-if="flattenedPaletteItems.length === 0"
                            class="px-3 py-6 text-center text-xs text-[#737B71] dark:text-[#8A948E]"
                        >
                            Tidak ada hasil untuk "<span class="font-semibold dark:text-[#F5F5F5] text-[#171B17]">{{ topSearch }}</span>". Tekan Enter untuk mencari di tabel data.
                        </div>
                    </div>

                    <!-- Footer Keyboard Hints -->
                    <div class="px-3 py-2 border-t border-[#E0E4DD] dark:border-[#1E2622] bg-[#FBFBFA] dark:bg-[#0E1210] flex items-center justify-between text-[10px] text-[#737B71] dark:text-[#8A948E]">
                        <div class="flex items-center gap-2">
                            <span><kbd class="px-1 py-0.5 rounded bg-[#E4E8E1] dark:bg-[#1E2622] font-mono text-[9px]">↑↓</kbd> navigasi</span>
                            <span><kbd class="px-1 py-0.5 rounded bg-[#E4E8E1] dark:bg-[#1E2622] font-mono text-[9px]">Enter</kbd> pilih</span>
                        </div>
                        <span><kbd class="px-1 py-0.5 rounded bg-[#E4E8E1] dark:bg-[#1E2622] font-mono text-[9px]">Esc</kbd> tutup</span>
                    </div>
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
                            {{ earliestAvailableYear }} &ndash; {{ latestAvailableYear }}
                        </span>
                    </div>

                    <!-- Presets Section -->
                    <div class="p-1.5 space-y-0.5">
                        <div class="px-2 pt-1 pb-0.5 text-[9px] font-semibold text-[#858585] dark:text-[#666666] uppercase tracking-wider">
                            Pilihan Periode Standar
                        </div>
                        <button
                            v-for="preset in dateRangePresets"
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
                                    :min="`${earliestAvailableYear}-01-01`"
                                    :max="`${latestAvailableYear}-12-31`"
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
                                    :min="`${earliestAvailableYear}-01-01`"
                                    :max="`${latestAvailableYear}-12-31`"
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
                v-if="can('webgis.view')"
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
                                    @focus="isMobileSearchFocused = true; activeResultIndex = 0"
                                    @input="isMobileSearchFocused = true"
                                    @keydown="handleSearchKeydown"
                                    type="text"
                                    role="combobox"
                                    aria-autocomplete="list"
                                    aria-controls="admin-mobile-command-palette-listbox"
                                    :aria-expanded="isMobileSearchFocused || topSearch.trim().length > 0"
                                    placeholder="Cari menu, wilayah, atau komoditas"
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

                        <!-- Mobile Inline Command Palette Results -->
                        <div
                            v-if="isMobileSearchFocused || topSearch.trim().length > 0"
                            id="admin-mobile-command-palette-listbox"
                            role="listbox"
                            aria-label="Hasil pencarian global mobile"
                            class="mt-2 max-h-60 overflow-y-auto rounded-lg bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E2622] p-1 space-y-1.5"
                        >
                            <div v-if="paletteMenuResults.length > 0" class="space-y-0.5">
                                <div class="px-2 pt-1 text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#8A948E]">
                                    Menu &amp; Modul
                                </div>
                                <button
                                    v-for="item in paletteMenuResults"
                                    :key="`mob-${item.id}`"
                                    type="button"
                                    role="option"
                                    :aria-selected="paletteIndexMap.get(item.id) === activeResultIndex"
                                    @click="selectPaletteItem(item)"
                                    class="w-full min-h-10 text-left px-2.5 py-1.5 rounded-md text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                    :class="
                                        paletteIndexMap.get(item.id) === activeResultIndex
                                            ? 'bg-[#171B17] text-white dark:bg-[#1E2622] dark:text-[#F5F5F5]'
                                            : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#1B201D]'
                                    "
                                >
                                    <div class="flex items-center gap-2 min-w-0">
                                        <component :is="item.icon" class="w-3.5 h-3.5 text-[#00D084] shrink-0" />
                                        <span class="font-medium truncate">{{ item.label }}</span>
                                    </div>
                                    <span
                                        v-if="item.badge"
                                        class="text-[9px] font-mono font-bold px-1 py-0.5 rounded bg-[#00D084]/15 text-[#00D084] shrink-0"
                                    >
                                        {{ item.badge }}
                                    </span>
                                </button>
                            </div>

                            <div v-if="paletteKecamatanResults.length > 0" class="space-y-0.5">
                                <div class="px-2 pt-1 text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#8A948E]">
                                    Wilayah Kecamatan
                                </div>
                                <button
                                    v-for="item in paletteKecamatanResults"
                                    :key="`mob-${item.id}`"
                                    type="button"
                                    role="option"
                                    :aria-selected="paletteIndexMap.get(item.id) === activeResultIndex"
                                    @click="selectPaletteItem(item)"
                                    class="w-full min-h-10 text-left px-2.5 py-1.5 rounded-md text-xs flex items-center justify-between gap-2 transition-colors cursor-pointer"
                                    :class="
                                        paletteIndexMap.get(item.id) === activeResultIndex
                                            ? 'bg-[#171B17] text-white dark:bg-[#1E2622] dark:text-[#F5F5F5]'
                                            : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#1B201D]'
                                    "
                                >
                                    <div class="flex items-center gap-2 min-w-0">
                                        <MapPin class="w-3.5 h-3.5 text-[#00D084] shrink-0" />
                                        <span class="font-medium truncate">{{ item.label }}</span>
                                    </div>
                                    <span
                                        class="text-[9px] font-mono px-1.5 py-0.5 rounded border shrink-0"
                                        :class="getZonaBadgeClass(item.zona)"
                                    >
                                        {{ getZonaBadgeLabel(item.zona) }}
                                    </span>
                                </button>
                            </div>

                            <div v-if="paletteCommodityResults.length > 0" class="space-y-0.5">
                                <div class="px-2 pt-1 text-[10px] font-semibold uppercase tracking-wider text-[#737B71] dark:text-[#8A948E]">
                                    Komoditas Ternak
                                </div>
                                <button
                                    v-for="item in paletteCommodityResults"
                                    :key="`mob-${item.id}`"
                                    type="button"
                                    role="option"
                                    :aria-selected="paletteIndexMap.get(item.id) === activeResultIndex"
                                    @click="selectPaletteItem(item)"
                                    class="w-full min-h-10 text-left px-2.5 py-1.5 rounded-md text-xs flex items-center gap-2 transition-colors cursor-pointer"
                                    :class="
                                        paletteIndexMap.get(item.id) === activeResultIndex
                                            ? 'bg-[#171B17] text-white dark:bg-[#1E2622] dark:text-[#F5F5F5]'
                                            : 'text-[#171B17] dark:text-[#F5F5F5] hover:bg-[#F4F5F2] dark:hover:bg-[#1B201D]'
                                    "
                                >
                                    <Layers class="w-3.5 h-3.5 text-[#00D084] shrink-0" />
                                    <span class="font-medium truncate">{{ item.label }}</span>
                                </button>
                            </div>

                            <div
                                v-if="flattenedPaletteItems.length === 0"
                                class="px-2.5 py-3 text-center text-xs text-[#737B71] dark:text-[#8A948E]"
                            >
                                Tidak ada hasil cocok. Tekan Cari untuk menyaring tabel.
                            </div>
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
                            v-if="can('webgis.view')"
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
                            v-for="preset in dateRangePresets"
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
