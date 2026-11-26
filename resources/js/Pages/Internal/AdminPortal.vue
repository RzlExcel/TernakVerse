<script setup lang="ts">
import { ref, computed, onMounted, defineAsyncComponent } from 'vue';
import { Head, usePage } from '@inertiajs/vue3';
import DiagnosticBox from '../../components/ternakverse/DiagnosticBox.vue';
import AdminTopBar from '../../components/ternakverse/admin/AdminTopBar.vue';
import AdminSidebarNav from '../../components/ternakverse/admin/AdminSidebarNav.vue';
import AdminDashboardTab from '../../components/ternakverse/admin/AdminDashboardTab.vue';
import AdminWebGisTab from '../../components/ternakverse/admin/webgis/AdminWebGisTab.vue';
import AdminProfileTab from '../../components/ternakverse/admin/AdminProfileTab.vue';

const AdminDataTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/AdminDataTab.vue'));
const AdminCreateTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/AdminCreateTab.vue'));
const AdminEwsTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/AdminEwsTab.vue'));
const AdminRphTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/AdminRphTab.vue'));
const AdminLaporanTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/AdminLaporanTab.vue'));
const AdminRbacTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/rbac/AdminRbacTab.vue'));
const AdminMasterDataTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/AdminMasterDataTab.vue'));
const AdminGovernanceTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/governance/AdminGovernanceTab.vue'));
const AdminUsersTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/users/AdminUsersTab.vue'));
const AdminPuskeswanCsTab = defineAsyncComponent(() => import('../../components/ternakverse/admin/cs/AdminPuskeswanCsTab.vue'));
const AdminUatDashboardTab = defineAsyncComponent(() => import('./Admin/UatDashboard.vue'));
import AdminModals from '../../components/ternakverse/admin/AdminModals.vue';
import ChatbotDrawer from '../../components/ternakverse/ChatbotDrawer.vue';
import AdminEmergencyBanner from '../../components/ternakverse/admin/governance/AdminEmergencyBanner.vue';
import { useAdminPortal, type AdminTab } from '../../composables/ternakverse/admin/useAdminPortal';
import { useAdminGovernance } from '../../composables/ternakverse/admin/useAdminGovernance';
import type { ExtendedAdminTab } from '../../components/ternakverse/admin/AdminSidebarNav.vue';
import type { Ref } from 'vue';

const isChatOpen = ref(false);

const page = usePage();
const currentUser = computed(() => (page.props as any).auth?.user || null);
const isSuperAdmin = computed(() => currentUser.value?.role === 'superadmin' || currentUser.value?.is_superadmin === true);
const userRole = computed(() => currentUser.value?.role || 'admin');
const userName = computed(() => currentUser.value?.name || currentUser.value?.nama || 'Petugas Admin');

const {
    currentTab: baseCurrentTab,
    isMobileMenuOpen,
    isSidebarCollapsed,
    selectTab,
    kecamatanList,
    activeKecamatanList,
    activeYearFilter,
    handleYearFilter,
    auditLogs,
    toastMsg,
    showToast,
    searchQueryDashboard,
    isImportModalOpen,
    handleDashboardSearch,
    handleImportSuccess,
    searchQuery,
    selectedCategoryFilter,
    selectedZonaFilter,
    selectedWabahFilter,
    selectedPoskeswanFilter,
    minPopulasiFilter,
    isFilterModalOpen,
    isExportModalOpen,
    selectedRowIds,
    rowsPerPage,
    currentPage,
    filteredKecamatan,
    paginatedKecamatan,
    totalPages,
    hasActiveFilters,
    activeFilterCount,
    toggleSelectAll,
    toggleSelectRow,
    resetFilters,
    handleExport,
    isEditing,
    formData,
    startCreateNew,
    startEditKecamatan,
    handleSaveForm,
    deleteKecamatan,
    rphList,
    toggleRphStatus,
    ewsParams,
    recalculateZonasi,
    broadcastEwsAlert,
    profileSettings,
    isSavingProfile,
    saveProfileSettings,
    handleLogout,
    goToPublicPortal,
    goToDinasMap,
} = useAdminPortal();

const currentTab = baseCurrentTab as unknown as Ref<ExtendedAdminTab>;

function handleSelectNavTab(tab: ExtendedAdminTab): void {
    const resolvedTab: ExtendedAdminTab = tab === 'maintenance' ? 'governance' : tab;
    const superAdminTabs: ExtendedAdminTab[] = ['master_data', 'rbac', 'governance', 'users', 'puskeswan_cs'];
    if (!isSuperAdmin.value && superAdminTabs.includes(resolvedTab)) {
        showToast('Modul ini hanya dapat diakses oleh Super Administrator.');
        currentTab.value = 'dashboard';
        isMobileMenuOpen.value = false;
        return;
    }
    if (resolvedTab === 'governance' || resolvedTab === 'uat' || resolvedTab === 'users' || resolvedTab === 'puskeswan_cs') {
        currentTab.value = resolvedTab;
        isMobileMenuOpen.value = false;
    } else {
        selectTab(resolvedTab);
    }
}

function handleSafeSelectTab(tab: AdminTab | ExtendedAdminTab): void {
    const resolvedTab: ExtendedAdminTab = tab === 'maintenance' ? 'governance' : (tab as ExtendedAdminTab);
    const superAdminTabs: ExtendedAdminTab[] = ['master_data', 'rbac', 'governance', 'users', 'puskeswan_cs'];
    if (!isSuperAdmin.value && superAdminTabs.includes(resolvedTab)) {
        showToast('Modul ini hanya dapat diakses oleh Super Administrator.');
        currentTab.value = 'dashboard';
        return;
    }
    if (resolvedTab === 'governance' || resolvedTab === 'uat' || resolvedTab === 'users' || resolvedTab === 'puskeswan_cs') {
        currentTab.value = resolvedTab;
    } else {
        selectTab(resolvedTab as AdminTab);
    }
}

const {
    systemState,
    fetchSystemState,
} = useAdminGovernance();
onMounted(async () => {
    if (isSuperAdmin.value) {
        await fetchSystemState().catch(() => {
            // Silently ignore if governance state endpoint is unavailable
        });
    }
});

function handleGlobalSearch(query: string): void {
    searchQuery.value = query;
    selectTab('data');
}

const activeDateRange = ref<{ startDate: string; endDate: string; label: string }>({
    startDate: '2026-01-01',
    endDate: '2026-12-31',
    label: 'Tahun 2026 (Terbaru)',
});

function handleDateRangeFilter(range: { startDate: string; endDate: string; label: string }): void {
    activeDateRange.value = range;
    showToast(`Rentang data disaring: ${range.label}`);
}
</script>

<template>
    <Head title="Kelola Data Peternakan - Portal Admin Ternakverse" />

    <!-- CONTAINER UTAMA VIEWPORT TINGGI PENUH (Obsidian Dark / Porcelain Light) -->
    <div class="admin-viewport-shell w-screen overflow-hidden dark:bg-[#090909] bg-[#FFFFFF] dark:text-[#F5F5F5] text-[#171B17] flex flex-col font-ui antialiased selection:bg-[#00D084] selection:text-[#062117] transition-colors">
        <!-- TOP NAVBAR -->
        <AdminTopBar
            v-model:isMobileMenuOpen="isMobileMenuOpen"
            v-model:isSidebarCollapsed="isSidebarCollapsed"
            :userName="userName"
            :userRole="userRole"
            :isSuperAdmin="isSuperAdmin"
            :kecamatan-list="activeKecamatanList"
            @selectTab="handleSafeSelectTab"
            @globalSearch="handleGlobalSearch"
            @goToPublicPortal="goToPublicPortal"
            @goToDinasMap="goToDinasMap"
            @dateRangeChanged="handleDateRangeFilter"
            @filterYear="handleYearFilter"
        />

        <!-- ROW LAYOUT: SIDEBAR (COLLAPSIBLE DESKTOP + MOBILE DRAWER) + MAIN -->
        <div class="flex-1 min-h-0 flex w-full overflow-hidden">
            <AdminSidebarNav
                :currentTab="currentTab"
                v-model:isMobileMenuOpen="isMobileMenuOpen"
                :isSidebarCollapsed="isSidebarCollapsed"
                :isSuperAdmin="isSuperAdmin"
                :userRole="userRole"
                @selectTab="handleSelectNavTab"
                @startCreateNew="startCreateNew"
                @goToPublicPortal="goToPublicPortal"
                @goToDinasMap="goToDinasMap"
                @logout="handleLogout"
            />

            <!-- MAIN CONTENT AREA -->
            <main
                class="flex-1 h-full w-full dark:bg-[#090909] bg-[#FFFFFF] transition-colors"
                :class="currentTab === 'webgis' ? 'overflow-hidden p-2 sm:p-3 flex flex-col min-h-0' : 'overflow-y-auto p-4 sm:p-6'"
            >
                <!-- EMERGENCY BROADCAST BANNER -->
                <AdminEmergencyBanner :banner="systemState.emergency_banner" />

                <!-- 1. DASHBOARD TAB -->
                <AdminDashboardTab
                    v-if="currentTab === 'dashboard'"
                    v-model:searchQueryDashboard="searchQueryDashboard"
                    :auditLogs="auditLogs"
                    :kecamatanList="activeKecamatanList"
                    :selectedYear="activeYearFilter"
                    :dateRangeLabel="activeDateRange.label"
                    :rphList="rphList"
                    @search="handleDashboardSearch"
                    @openImportModal="isImportModalOpen = true"
                    @startCreateNew="startCreateNew"
                    @selectTab="selectTab"
                />

                <!-- 2. WEBGIS COMMAND CENTER TAB -->
                <AdminWebGisTab
                    v-else-if="currentTab === 'webgis'"
                    class="flex-1 min-h-0"
                    @selectTab="selectTab"
                    @startCreateNew="startCreateNew"
                />

                <!-- 3. DATA PETERNAKAN TAB -->
                <AdminDataTab
                    v-else-if="currentTab === 'data'"
                    v-model:searchQuery="searchQuery"
                    v-model:selectedCategoryFilter="selectedCategoryFilter"
                    v-model:selectedZonaFilter="selectedZonaFilter"
                    v-model:rowsPerPage="rowsPerPage"
                    v-model:currentPage="currentPage"
                    :hasActiveFilters="hasActiveFilters"
                    :activeFilterCount="activeFilterCount"
                    :selectedRowIds="selectedRowIds"
                    :filteredCount="filteredKecamatan.length"
                    :paginatedKecamatan="paginatedKecamatan"
                    :totalPages="totalPages"
                    :selectedYear="activeYearFilter"
                    @openFilterModal="isFilterModalOpen = true"
                    @openExportModal="isExportModalOpen = true"
                    @resetFilters="resetFilters"
                    @toggleSelectAll="toggleSelectAll"
                    @toggleSelectRow="toggleSelectRow"
                    @startCreateNew="startCreateNew"
                    @editKecamatan="startEditKecamatan"
                    @deleteKecamatan="deleteKecamatan"
                />

                <!-- 3. FORM CREATE / EDIT TAB -->
                <AdminCreateTab
                    v-else-if="currentTab === 'create'"
                    :isEditing="isEditing"
                    :formData="formData"
                    @save="handleSaveForm"
                    @cancel="selectTab('data')"
                />

                <!-- 4. MONITORING EWS TAB -->
                <AdminEwsTab
                    v-else-if="currentTab === 'ews'"
                    :ewsParams="ewsParams"
                    :kecamatanList="activeKecamatanList"
                    @recalculate="recalculateZonasi"
                    @broadcastAlert="broadcastEwsAlert"
                />

                <!-- 5. FASILITAS RPH TAB -->
                <AdminRphTab
                    v-else-if="currentTab === 'rph'"
                    :rphList="rphList"
                    @toggleStatus="toggleRphStatus"
                />

                <!-- 6. EKSPOR LAPORAN TAB -->
                <AdminLaporanTab
                    v-else-if="currentTab === 'laporan'"
                    @showToast="showToast"
                />

                <!-- 7. PENGATURAN AKUN / PROFILE TAB -->
                <AdminProfileTab
                    v-else-if="currentTab === 'profile'"
                    :profileSettings="profileSettings"
                    :isSuperAdmin="isSuperAdmin"
                    :isSaving="isSavingProfile"
                    @saveSettings="saveProfileSettings"
                    @logout="handleLogout"
                />

                <!-- 8. MANAJEMEN AKUN PENGGUNA TAB -->
                <AdminUsersTab
                    v-else-if="currentTab === 'users' && isSuperAdmin"
                    @showToast="showToast"
                />

                <!-- 9. MANAJEMEN RBAC TAB -->
                <AdminRbacTab
                    v-else-if="currentTab === 'rbac' && isSuperAdmin"
                />

                <!-- 10. MASTER DATA CRUD TAB -->
                <AdminMasterDataTab
                    v-else-if="currentTab === 'master_data' && isSuperAdmin"
                    @showToast="showToast"
                />

                <!-- 11. TATA KELOLA & KEAMANAN TAB -->
                <AdminGovernanceTab
                    v-else-if="currentTab === 'governance' && isSuperAdmin"
                    @showToast="showToast"
                />

                <!-- 12. KONTAK CS PETUGAS PUSKESWAN TAB -->
                <AdminPuskeswanCsTab
                    v-else-if="currentTab === 'puskeswan_cs' && isSuperAdmin"
                    @showToast="showToast"
                />

                <!-- 13. EVALUASI UAT DASHBOARD TAB -->
                <AdminUatDashboardTab
                    v-else-if="currentTab === 'uat'"
                    :is-embedded="true"
                    @showToast="showToast"
                />

                <!-- RESTRICTED ACCESS ALERT FOR NON-SUPERADMIN -->
                <div
                    v-else-if="['master_data', 'rbac', 'governance', 'users', 'puskeswan_cs'].includes(currentTab)"
                    class="p-8 text-center text-slate-400"
                >
                    Modul ini hanya dapat diakses oleh Super Administrator.
                </div>
            </main>
        </div>

        <!-- MODALS & TOAST NOTIFICATION -->
        <AdminModals
            v-model:isImportModalOpen="isImportModalOpen"
            v-model:isExportModalOpen="isExportModalOpen"
            v-model:isFilterModalOpen="isFilterModalOpen"
            v-model:selectedWabahFilter="selectedWabahFilter"
            v-model:selectedPoskeswanFilter="selectedPoskeswanFilter"
            v-model:minPopulasiFilter="minPopulasiFilter"
            :selectedRowCount="selectedRowIds.length"
            :filteredCount="filteredKecamatan.length"
            :toastMsg="toastMsg"
            @importSuccess="handleImportSuccess"
            @exportData="handleExport"
            @resetFilters="resetFilters"
        />

        <!-- FLOATING CHATBOT ASISTEN AI (Living Assistant) -->
        <ChatbotDrawer
            :kecamatan-list="kecamatanList"
            :is-open="isChatOpen"
            @open="isChatOpen = true"
            @close="isChatOpen = false"
        />

        <!-- DIAGNOSTIC BOX -->
        <DiagnosticBox />
    </div>
</template>

<style scoped>
.admin-viewport-shell {
    height: 100vh;
}
@supports (height: 100dvh) {
    .admin-viewport-shell {
        height: 100dvh;
    }
}
</style>
