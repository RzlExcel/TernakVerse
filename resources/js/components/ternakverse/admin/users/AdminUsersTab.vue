<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import {
    Users, ShieldCheck, UserCog, Eye, UserCheck, Search, RefreshCw,
    Plus, Edit, KeyRound, Trash2, X, AlertTriangle, Lock, Phone, BadgeInfo,
} from 'lucide-vue-next';
import {
    useUserManagement, getUserInitial, createEmptyUserForm, createUserFormFromRecord,
    type UserRecord, type UserFormState,
} from './useUserManagement';
import UserFormModal from './UserFormModal.vue';
import UserDeleteModal from './UserDeleteModal.vue';

const emit = defineEmits<{ (e: 'showToast', msg: string): void }>();

const {
    users, summary, assignableRoles, allRoles, isLoading, hasLoadedOnce, loadError, togglingUserId,
    isSubmitting, modalErrorMessage, validationErrors, isDeleting, deleteErrorMessage,
    searchQuery, roleFilter, statusFilter, hasActiveFilter,
    isSelf, isLastActiveSuperAdmin, getStatusToggleGuardReason, getDeleteGuardReason, getRoleMeta,
    fetchAssignableRoles, fetchUsers, resetFilters, clearFieldError, resetFormErrors, resetDeleteError,
    submitForm, toggleUserStatus, confirmDeleteUser,
} = useUserManagement((msg) => emit('showToast', msg));

const isFormModalOpen = ref(false);
const modalMode = ref<'create' | 'edit'>('create');
const editingUser = ref<UserRecord | null>(null);
const form = ref<UserFormState>(createEmptyUserForm());

const isDeleteModalOpen = ref(false);
const deletingUser = ref<UserRecord | null>(null);

const isEditingOwnOrLastSuperAdmin = computed(
    () => modalMode.value === 'edit' && Boolean(editingUser.value) && (isSelf(editingUser.value) || isLastActiveSuperAdmin(editingUser.value))
);
const isEditingSelf = computed(() => modalMode.value === 'edit' && Boolean(editingUser.value) && isSelf(editingUser.value));

const kpiCards = computed(() => {
    const activePct = summary.value.total > 0 ? Math.round((summary.value.aktif / summary.value.total) * 100) : 0;
    return [
        { id: 'total', label: 'Total Akun', value: summary.value.total, sublabel: `${summary.value.nonaktif} nonaktif`, icon: Users, accentClass: 'text-[#171B17] dark:text-[#F5F5F5]', iconBgClass: 'bg-white dark:bg-[#181818] text-[#171B17] dark:text-[#00D084]' },
        { id: 'superadmin', label: 'Super Admin', value: summary.value.superadmin, sublabel: 'Akses penuh sistem', icon: ShieldCheck, accentClass: 'text-emerald-700 dark:text-[#00D084]', iconBgClass: 'bg-emerald-500/10 text-emerald-700 dark:text-[#00D084]' },
        { id: 'admin', label: 'Admin Dinas', value: summary.value.admin, sublabel: 'Operasional & mutasi', icon: UserCog, accentClass: 'text-sky-700 dark:text-sky-400', iconBgClass: 'bg-sky-500/10 text-sky-700 dark:text-sky-400' },
        { id: 'staff', label: 'Staff Dinas (Read-Only)', value: summary.value.staff, sublabel: 'Monitoring & laporan', icon: Eye, accentClass: 'text-slate-700 dark:text-slate-300', iconBgClass: 'bg-slate-500/10 text-slate-700 dark:text-slate-300' },
        { id: 'aktif', label: 'Akun Aktif', value: summary.value.aktif, sublabel: `${activePct}% teraktivasi`, icon: UserCheck, accentClass: 'text-emerald-700 dark:text-[#00D084]', iconBgClass: 'bg-emerald-500/10 text-emerald-700 dark:text-[#00D084]' },
    ];
});

function openCreateModal(): void {
    modalMode.value = 'create';
    editingUser.value = null;
    form.value = createEmptyUserForm();
    resetFormErrors();
    isFormModalOpen.value = true;
}

function openEditModal(user: UserRecord): void {
    modalMode.value = 'edit';
    editingUser.value = user;
    form.value = createUserFormFromRecord(user);
    resetFormErrors();
    isFormModalOpen.value = true;
}

function closeFormModal(): void {
    if (isSubmitting.value) return;
    isFormModalOpen.value = false;
    editingUser.value = null;
    resetFormErrors();
}

async function handleFormSubmit(): Promise<void> {
    await submitForm(modalMode.value, form.value, editingUser.value, () => {
        isFormModalOpen.value = false;
        editingUser.value = null;
    });
}

function openDeleteModal(user: UserRecord): void {
    const guardReason = getDeleteGuardReason(user);
    if (guardReason) {
        emit('showToast', guardReason);
        return;
    }
    deletingUser.value = user;
    resetDeleteError();
    isDeleteModalOpen.value = true;
}

function closeDeleteModal(): void {
    if (isDeleting.value) return;
    isDeleteModalOpen.value = false;
    deletingUser.value = null;
    resetDeleteError();
}

async function handleDeleteConfirm(): Promise<void> {
    await confirmDeleteUser(deletingUser.value, () => {
        isDeleteModalOpen.value = false;
        deletingUser.value = null;
    });
}

function handleRefresh(): void {
    void Promise.all([fetchAssignableRoles(), fetchUsers()]);
}

onMounted(() => handleRefresh());
</script>

<template>
    <div class="w-full space-y-6 pb-20 text-[#171B17] dark:text-[#F5F5F5] font-ui antialiased">
        <!-- HEADER UTAMA -->
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-[#E0E4DD] dark:border-[#1E1E1E]">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-center text-[#171B17] dark:text-[#00D084] shadow-xs shrink-0">
                    <Users class="w-5 h-5 stroke-[2.2]" />
                </div>
                <div>
                    <h1 class="font-display font-extrabold text-2xl md:text-3xl tracking-tight text-[#171B17] dark:text-[#F5F5F5]">
                        Manajemen Akun Pengguna
                    </h1>
                    <p class="text-xs text-[#737B71] dark:text-[#858585] mt-0.5">
                        Kelola akun internal Dinas, penetapan peran akses, aktivasi, dan reset kata sandi
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <button
                    type="button"
                    @click="handleRefresh"
                    :disabled="isLoading"
                    class="h-9 px-3.5 rounded-lg bg-white dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] dark:hover:text-[#F5F5F5] flex items-center gap-2 transition-colors cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                >
                    <RefreshCw class="w-3.5 h-3.5" :class="isLoading ? 'animate-spin' : ''" />
                    <span>Muat Ulang</span>
                </button>
                <button
                    type="button"
                    @click="openCreateModal"
                    class="h-9 px-4 rounded-lg bg-[#171B17] hover:bg-[#282828] text-white dark:bg-[#00D084] dark:hover:bg-[#00F0A0] dark:text-[#062117] font-bold text-xs flex items-center gap-2 shadow-sm transition-all cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                >
                    <Plus class="w-4 h-4 stroke-[2.5]" />
                    <span>Tambah Akun Baru</span>
                </button>
            </div>
        </div>

        <!-- KPI SUMMARY CARDS -->
        <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
            <div
                v-for="card in kpiCards"
                :key="card.id"
                class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-4 shadow-xs flex flex-col justify-between gap-3"
            >
                <div class="flex items-center justify-between gap-2">
                    <span class="text-xs font-semibold text-[#737B71] dark:text-[#858585] leading-snug">{{ card.label }}</span>
                    <div class="w-8 h-8 rounded-lg border border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-center shrink-0" :class="card.iconBgClass">
                        <component :is="card.icon" class="w-4 h-4 stroke-[2.2]" />
                    </div>
                </div>
                <div>
                    <div class="font-display font-extrabold text-2xl tabular-nums leading-none" :class="card.accentClass">{{ card.value }}</div>
                    <div class="text-[11px] text-[#737B71] dark:text-[#858585] mt-1">{{ card.sublabel }}</div>
                </div>
            </div>
        </div>

        <!-- FILTER & SEARCH BAR -->
        <div class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-4 shadow-xs">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-5">
                    <label for="users-search-input" class="block text-[11px] font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">Cari Pengguna</label>
                    <div class="relative">
                        <Search class="w-4 h-4 text-[#737B71] dark:text-[#858585] absolute left-3 top-2.5 pointer-events-none" />
                        <input
                            id="users-search-input"
                            v-model="searchQuery"
                            type="text"
                            placeholder="Nama, email resmi, atau NIP pegawai..."
                            class="w-full h-9 pl-9 pr-8 rounded-lg bg-white dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none focus:border-[#171B17] dark:focus:border-[#00D084]"
                        />
                        <button
                            v-if="searchQuery"
                            type="button"
                            @click="searchQuery = ''"
                            aria-label="Bersihkan pencarian"
                            class="absolute right-2 top-1.5 w-6 h-6 rounded flex items-center justify-center text-[#737B71] hover:text-[#171B17] dark:text-[#858585] dark:hover:text-[#F5F5F5] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        >
                            <X class="w-3.5 h-3.5" />
                        </button>
                    </div>
                </div>

                <div class="md:col-span-3">
                    <label for="users-role-filter" class="block text-[11px] font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">Filter Peran</label>
                    <select
                        id="users-role-filter"
                        v-model="roleFilter"
                        class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#171B17] dark:focus:border-[#00D084]"
                    >
                        <option value="all">Semua Peran</option>
                        <option
                            v-for="roleItem in assignableRoles"
                            :key="roleItem.slug"
                            :value="roleItem.slug"
                        >
                            {{ roleItem.name }}
                        </option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label for="users-status-filter" class="block text-[11px] font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">Filter Status</label>
                    <select
                        id="users-status-filter"
                        v-model="statusFilter"
                        class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#171B17] dark:focus:border-[#00D084]"
                    >
                        <option value="all">Semua Status</option>
                        <option value="true">Aktif</option>
                        <option value="false">Nonaktif</option>
                    </select>
                </div>

                <div class="md:col-span-2 flex items-center justify-end gap-2">
                    <button
                        v-if="hasActiveFilter"
                        type="button"
                        @click="resetFilters"
                        class="w-full md:w-auto h-9 px-3 rounded-lg bg-white dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] dark:hover:text-[#F5F5F5] transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        Reset Filter
                    </button>
                    <span v-else class="text-[11px] font-mono text-[#737B71] dark:text-[#858585] h-9 inline-flex items-center">
                        {{ users.length }} akun tampil
                    </span>
                </div>
            </div>
        </div>

        <!-- ERROR BANNER -->
        <div v-if="loadError" role="alert" class="bg-rose-500/10 border border-rose-500/30 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-start gap-3">
                <AlertTriangle class="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                <div>
                    <h2 class="text-sm font-bold text-rose-700 dark:text-rose-300">Gagal Memuat Data Akun</h2>
                    <p class="text-xs text-rose-700/90 dark:text-rose-300/90 mt-0.5">{{ loadError }}</p>
                </div>
            </div>
            <button type="button" @click="fetchUsers" class="h-9 px-4 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shrink-0 cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500">
                Coba Lagi
            </button>
        </div>

        <!-- INITIAL SKELETON LOADING -->
        <div
            v-else-if="isLoading && !hasLoadedOnce"
            class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-5 space-y-3"
            aria-busy="true"
            aria-label="Memuat daftar akun pengguna"
        >
            <div v-for="n in 4" :key="n" class="h-14 rounded-xl bg-white/80 dark:bg-[#181818] animate-pulse"></div>
        </div>

        <!-- EMPTY STATE -->
        <div v-else-if="users.length === 0" class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-10 text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-center mx-auto text-[#737B71] dark:text-[#858585]">
                <Users class="w-6 h-6" />
            </div>
            <div>
                <h2 class="font-display font-bold text-base text-[#171B17] dark:text-[#F5F5F5]">
                    {{ hasActiveFilter ? 'Tidak Ada Akun yang Cocok' : 'Belum Ada Akun Pengguna' }}
                </h2>
                <p class="text-xs text-[#737B71] dark:text-[#858585] mt-1 max-w-md mx-auto">
                    {{ hasActiveFilter ? 'Ubah kata kunci pencarian atau setel ulang filter peran dan status untuk melihat akun lainnya.' : 'Tambahkan akun internal pertama untuk Admin Dinas atau Staff Dinas.' }}
                </p>
            </div>
            <div class="pt-1 flex items-center justify-center gap-2.5">
                <button v-if="hasActiveFilter" type="button" @click="resetFilters" class="h-9 px-4 rounded-lg bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] cursor-pointer hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E]">
                    Reset Filter
                </button>
                <button type="button" @click="openCreateModal" class="h-9 px-4 rounded-lg bg-[#171B17] hover:bg-[#282828] text-white dark:bg-[#00D084] dark:hover:bg-[#00F0A0] dark:text-[#062117] text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                    <Plus class="w-3.5 h-3.5" />
                    <span>Tambah Akun Baru</span>
                </button>
            </div>
        </div>

        <!-- TABEL PENGGUNA -->
        <div v-else class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl shadow-xs overflow-hidden">
            <div class="px-4 py-3 bg-[#F4F5F2] dark:bg-[#090909] border-b border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-between gap-2 text-xs">
                <span class="font-semibold text-[#444C43] dark:text-[#B3B3B3]">Daftar Akun Internal ({{ users.length }})</span>
                <span v-if="isLoading" class="text-[11px] text-[#00D084] font-semibold flex items-center gap-1.5">
                    <RefreshCw class="w-3 h-3 animate-spin" />
                    <span>Menyinkronkan...</span>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full min-w-[760px] text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2]/60 dark:bg-[#141414] text-[#737B71] dark:text-[#858585] uppercase tracking-wider text-[11px]">
                            <th scope="col" class="py-3 px-4 font-bold">Pengguna</th>
                            <th scope="col" class="py-3 px-4 font-bold">Email &amp; NIP / Telepon</th>
                            <th scope="col" class="py-3 px-4 font-bold">Peran</th>
                            <th scope="col" class="py-3 px-4 font-bold">Status</th>
                            <th scope="col" class="py-3 px-4 font-bold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E0E4DD] dark:divide-[#1E1E1E]">
                        <tr v-for="u in users" :key="u.id" class="hover:bg-[#F4F5F2]/60 dark:hover:bg-[#181818]/70 transition-colors">
                            <td class="py-3.5 px-4 align-middle">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="w-9 h-9 rounded-xl border flex items-center justify-center font-display font-bold text-sm shrink-0" :class="getRoleMeta(u.role).avatarClass">
                                        {{ getUserInitial(u.nama) }}
                                    </div>
                                    <div class="min-w-0 flex flex-wrap items-center gap-1.5">
                                        <span class="font-bold text-sm text-[#171B17] dark:text-[#F5F5F5] truncate max-w-[210px]" :title="u.nama">{{ u.nama }}</span>
                                        <span v-if="isSelf(u)" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-700 dark:text-[#00D084] border border-emerald-500/30 shrink-0">
                                            Akun Anda
                                        </span>
                                        <span
                                            v-if="isLastActiveSuperAdmin(u)"
                                            class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-500/10 text-amber-700 dark:text-amber-300 border border-amber-500/25 shrink-0"
                                            title="Satu-satunya Super Admin aktif (dilindungi dari lockout)"
                                        >
                                            <Lock class="w-2.5 h-2.5" />
                                            <span>Utama</span>
                                        </span>
                                    </div>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 align-middle">
                                <div class="space-y-0.5">
                                    <div class="font-mono text-xs font-semibold text-[#171B17] dark:text-[#F5F5F5] truncate max-w-[240px]" :title="u.email">{{ u.email }}</div>
                                    <div class="flex flex-wrap items-center gap-x-3 gap-y-0.5 text-[11px] font-mono tabular-nums text-[#737B71] dark:text-[#858585]">
                                        <span class="inline-flex items-center gap-1"><BadgeInfo class="w-3 h-3 shrink-0" />NIP: {{ u.nip_pegawai || '-' }}</span>
                                        <span v-if="u.nomor_telepon" class="inline-flex items-center gap-1"><Phone class="w-3 h-3 shrink-0" />{{ u.nomor_telepon }}</span>
                                    </div>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 align-middle">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-[11px] font-bold border whitespace-nowrap" :class="getRoleMeta(u.role).badgeClass">
                                    {{ getRoleMeta(u.role).label }}
                                </span>
                            </td>

                            <td class="py-3.5 px-4 align-middle">
                                <div class="flex items-center gap-2.5">
                                    <button
                                        type="button"
                                        role="switch"
                                        :aria-checked="Boolean(u.aktif)"
                                        :aria-label="`Ubah status aktif untuk ${u.nama}`"
                                        :disabled="togglingUserId === u.id || Boolean(getStatusToggleGuardReason(u))"
                                        :title="getStatusToggleGuardReason(u) || (u.aktif ? 'Klik untuk menonaktifkan akun' : 'Klik untuk mengaktifkan akun')"
                                        @click="toggleUserStatus(u)"
                                        class="relative inline-flex h-6 w-12 flex-shrink-0 items-center rounded-full p-0.5 border transition-colors duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                                        :class="[
                                            u.aktif ? 'bg-[#171B17] border-[#171B17] dark:bg-[#00D084] dark:border-[#00D084]' : 'bg-slate-200 border-[#CBD2C8] dark:bg-[#181818] dark:border-[#282828]',
                                            togglingUserId === u.id || getStatusToggleGuardReason(u) ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                                        ]"
                                    >
                                        <span aria-hidden="true" class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200" :class="u.aktif ? 'translate-x-6' : 'translate-x-0'"></span>
                                    </button>
                                    <span class="text-[11px] font-bold whitespace-nowrap" :class="u.aktif ? 'text-emerald-700 dark:text-[#00D084]' : 'text-[#737B71] dark:text-[#858585]'">
                                        {{ u.aktif ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>
                            </td>

                            <td class="py-3.5 px-4 align-middle text-right">
                                <div class="inline-flex items-center justify-end gap-2">
                                    <button
                                        type="button"
                                        @click="openEditModal(u)"
                                        :title="`Edit atau reset kata sandi ${u.nama}`"
                                        :aria-label="`Edit dan reset kata sandi ${u.nama}`"
                                        class="h-8 px-2.5 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] text-[11px] font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                                    >
                                        <Edit class="w-3.5 h-3.5" />
                                        <span>Edit</span>
                                        <KeyRound class="w-3 h-3 text-[#737B71] dark:text-[#858585]" />
                                    </button>
                                    <button
                                        type="button"
                                        @click="openDeleteModal(u)"
                                        :disabled="Boolean(getDeleteGuardReason(u))"
                                        :title="getDeleteGuardReason(u) || `Hapus akun ${u.nama}`"
                                        :aria-label="`Hapus akun ${u.nama}`"
                                        class="h-8 px-2.5 rounded-lg border text-[11px] font-semibold inline-flex items-center gap-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                                        :class="getDeleteGuardReason(u) ? 'bg-[#F4F5F2]/50 dark:bg-[#181818]/40 border-[#E0E4DD] dark:border-[#1E1E1E] text-[#737B71] dark:text-[#555555] opacity-55 cursor-not-allowed' : 'bg-rose-500/10 hover:bg-rose-500/20 border-rose-500/25 text-rose-700 dark:text-rose-400 cursor-pointer'"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                        <span class="hidden sm:inline">Hapus</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <UserFormModal
            v-model:form="form"
            :is-open="isFormModalOpen"
            :mode="modalMode"
            :editing-user="editingUser"
            :is-self-or-last-super-admin="isEditingOwnOrLastSuperAdmin"
            :is-self-user="isEditingSelf"
            :is-submitting="isSubmitting"
            :error-message="modalErrorMessage"
            :validation-errors="validationErrors"
            :assignable-roles="assignableRoles"
            :all-roles="allRoles"
            @close="closeFormModal"
            @submit="handleFormSubmit"
            @clear-field-error="clearFieldError"
        />

        <UserDeleteModal
            :is-open="isDeleteModalOpen"
            :user="deletingUser"
            :is-deleting="isDeleting"
            :error-message="deleteErrorMessage"
            @close="closeDeleteModal"
            @confirm="handleDeleteConfirm"
        />
    </div>
</template>
