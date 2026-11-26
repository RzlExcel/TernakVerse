<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { PhoneCall, Plus, RefreshCw, Edit, Trash2, X, AlertTriangle, MessageCircle, Phone, MapPin, Clock, Search } from 'lucide-vue-next';
import { getCsrfToken, refreshCsrfToken } from '@/lib/csrf';

export interface PuskeswanCsContact {
    id: number;
    nama_puskeswan: string;
    nama_petugas: string;
    jabatan: string | null;
    nomor_whatsapp: string;
    nomor_telepon: string | null;
    wilayah_layanan: string | null;
    jam_layanan: string | null;
    aktif: boolean;
    urutan: number;
    whatsapp_url?: string | null;
}

interface CsFormState {
    nama_puskeswan: string;
    nama_petugas: string;
    jabatan: string;
    nomor_whatsapp: string;
    nomor_telepon: string;
    wilayah_layanan: string;
    jam_layanan: string;
    urutan: number;
    aktif: boolean;
}

interface ApiResponse {
    status?: string;
    message?: string;
    data?: PuskeswanCsContact | PuskeswanCsContact[];
    errors?: Record<string, string[]>;
}

const emit = defineEmits<{ (e: 'showToast', msg: string): void }>();

const contacts = ref<PuskeswanCsContact[]>([]);
const isLoading = ref(false);
const hasLoadedOnce = ref(false);
const loadError = ref<string | null>(null);
const searchQuery = ref('');
const togglingId = ref<number | null>(null);

const isFormOpen = ref(false);
const modalMode = ref<'create' | 'edit'>('create');
const editingContact = ref<PuskeswanCsContact | null>(null);
const isSubmitting = ref(false);
const modalError = ref<string | null>(null);
const validationErrors = ref<Record<string, string[]>>({});
const form = ref<CsFormState>(createEmptyForm());

const deletingContact = ref<PuskeswanCsContact | null>(null);
const isDeleting = ref(false);
const deleteError = ref<string | null>(null);

function createEmptyForm(): CsFormState {
    return {
        nama_puskeswan: '',
        nama_petugas: '',
        jabatan: '',
        nomor_whatsapp: '',
        nomor_telepon: '',
        wilayah_layanan: '',
        jam_layanan: 'Senin - Jumat, 08.00 - 15.00 WIB',
        urutan: 0,
        aktif: true,
    };
}

const filteredContacts = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return contacts.value;
    return contacts.value.filter((c) =>
        [c.nama_puskeswan, c.nama_petugas, c.jabatan, c.wilayah_layanan, c.nomor_whatsapp]
            .filter(Boolean)
            .some((v) => String(v).toLowerCase().includes(q)),
    );
});

const activeCount = computed(() => contacts.value.filter((c) => c.aktif).length);

async function fetchWithCsrf(url: string, options: RequestInit = {}): Promise<Response> {
    const method = (options.method || 'GET').toUpperCase();
    const buildHeaders = (token: string): Record<string, string> => ({
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        ...(options.body ? { 'Content-Type': 'application/json' } : {}),
        ...(token ? { 'X-CSRF-TOKEN': token } : {}),
        ...((options.headers as Record<string, string>) || {}),
    });
    let token = method !== 'GET' ? getCsrfToken() : '';
    let response = await fetch(url, { ...options, credentials: 'include', headers: buildHeaders(token) });
    if (response.status === 419 && method !== 'GET') {
        token = await refreshCsrfToken();
        response = await fetch(url, { ...options, credentials: 'include', headers: buildHeaders(token) });
    }
    return response;
}

async function fetchContacts(): Promise<void> {
    isLoading.value = true;
    loadError.value = null;
    try {
        const res = await fetchWithCsrf('/admin/api/puskeswan-cs', { method: 'GET', cache: 'no-store' });
        const body = (await res.json().catch(() => null)) as ApiResponse | null;
        if (!res.ok) {
            loadError.value = body?.message || `Gagal memuat kontak CS Puskeswan (HTTP ${res.status}).`;
            return;
        }
        contacts.value = Array.isArray(body?.data) ? body.data : [];
        hasLoadedOnce.value = true;
    } catch {
        loadError.value = 'Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.';
    } finally {
        isLoading.value = false;
    }
}

function openCreateModal(): void {
    modalMode.value = 'create';
    editingContact.value = null;
    form.value = { ...createEmptyForm(), urutan: contacts.value.length + 1 };
    modalError.value = null;
    validationErrors.value = {};
    isFormOpen.value = true;
}

function openEditModal(item: PuskeswanCsContact): void {
    modalMode.value = 'edit';
    editingContact.value = item;
    form.value = {
        nama_puskeswan: item.nama_puskeswan || '',
        nama_petugas: item.nama_petugas || '',
        jabatan: item.jabatan || '',
        nomor_whatsapp: item.nomor_whatsapp || '',
        nomor_telepon: item.nomor_telepon || '',
        wilayah_layanan: item.wilayah_layanan || '',
        jam_layanan: item.jam_layanan || '',
        urutan: Number(item.urutan ?? 0),
        aktif: Boolean(item.aktif),
    };
    modalError.value = null;
    validationErrors.value = {};
    isFormOpen.value = true;
}

function closeFormModal(): void {
    if (isSubmitting.value) return;
    isFormOpen.value = false;
    editingContact.value = null;
}

async function handleSubmit(): Promise<void> {
    isSubmitting.value = true;
    modalError.value = null;
    validationErrors.value = {};
    try {
        const isEdit = modalMode.value === 'edit' && editingContact.value;
        const url = isEdit ? `/admin/api/puskeswan-cs/${editingContact.value!.id}` : '/admin/api/puskeswan-cs';
        const payload = {
            nama_puskeswan: form.value.nama_puskeswan.trim(),
            nama_petugas: form.value.nama_petugas.trim(),
            jabatan: form.value.jabatan.trim() || null,
            nomor_whatsapp: form.value.nomor_whatsapp.trim(),
            nomor_telepon: form.value.nomor_telepon.trim() || null,
            wilayah_layanan: form.value.wilayah_layanan.trim() || null,
            jam_layanan: form.value.jam_layanan.trim() || null,
            urutan: Number(form.value.urutan) || 0,
            aktif: Boolean(form.value.aktif),
        };
        const res = await fetchWithCsrf(url, { method: isEdit ? 'PUT' : 'POST', body: JSON.stringify(payload) });
        const body = (await res.json().catch(() => null)) as ApiResponse | null;
        if (!res.ok) {
            if (body?.errors) validationErrors.value = body.errors;
            modalError.value = body?.message || `Gagal menyimpan kontak CS (HTTP ${res.status}).`;
            return;
        }
        isFormOpen.value = false;
        editingContact.value = null;
        emit('showToast', isEdit ? 'Kontak CS Puskeswan berhasil diperbarui.' : 'Kontak CS Puskeswan berhasil ditambahkan.');
        await fetchContacts();
    } catch {
        modalError.value = 'Terjadi kesalahan jaringan saat menyimpan kontak CS.';
    } finally {
        isSubmitting.value = false;
    }
}

async function toggleStatus(item: PuskeswanCsContact): Promise<void> {
    togglingId.value = item.id;
    try {
        const res = await fetchWithCsrf(`/admin/api/puskeswan-cs/${item.id}`, {
            method: 'PUT',
            body: JSON.stringify({ ...item, aktif: !item.aktif }),
        });
        const body = (await res.json().catch(() => null)) as ApiResponse | null;
        if (!res.ok) {
            emit('showToast', body?.message || 'Gagal memperbarui status kontak CS.');
            return;
        }
        item.aktif = !item.aktif;
        emit('showToast', `${item.nama_puskeswan} ${item.aktif ? 'diaktifkan' : 'dinonaktifkan'}.`);
    } catch {
        emit('showToast', 'Gagal terhubung ke server saat mengubah status.');
    } finally {
        togglingId.value = null;
    }
}

async function confirmDelete(): Promise<void> {
    if (!deletingContact.value) return;
    isDeleting.value = true;
    deleteError.value = null;
    try {
        const target = deletingContact.value;
        const res = await fetchWithCsrf(`/admin/api/puskeswan-cs/${target.id}`, { method: 'DELETE' });
        const body = (await res.json().catch(() => null)) as ApiResponse | null;
        if (!res.ok) {
            deleteError.value = body?.message || `Gagal menghapus kontak (HTTP ${res.status}).`;
            return;
        }
        deletingContact.value = null;
        emit('showToast', `Kontak ${target.nama_puskeswan} berhasil dihapus.`);
        await fetchContacts();
    } catch {
        deleteError.value = 'Gagal terhubung ke server saat menghapus kontak.';
    } finally {
        isDeleting.value = false;
    }
}

onMounted(() => void fetchContacts());
</script>

<template>
    <div class="w-full space-y-5 pb-20 text-[#171B17] dark:text-[#F5F5F5] font-ui antialiased">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-[#E0E4DD] dark:border-[#1E1E1E]">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-center text-[#171B17] dark:text-[#00D084] shadow-xs shrink-0">
                    <PhoneCall class="w-5 h-5 stroke-[2.2]" />
                </div>
                <div>
                    <h1 class="font-display font-extrabold text-2xl md:text-3xl tracking-tight">Kontak CS Petugas Puskeswan</h1>
                    <p class="text-xs text-[#737B71] dark:text-[#858585] mt-0.5">
                        Direktori nomor layanan Puskeswan Dinas Pertanian Kabupaten Banyumas untuk asisten Veta ({{ activeCount }} aktif dari {{ contacts.length }})
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2.5">
                <button type="button" @click="fetchContacts" :disabled="isLoading" class="h-9 px-3.5 rounded-lg bg-white dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#444C43] dark:text-[#B3B3B3] flex items-center gap-2 cursor-pointer disabled:opacity-60">
                    <RefreshCw class="w-3.5 h-3.5" :class="isLoading ? 'animate-spin' : ''" />
                    <span>Muat Ulang</span>
                </button>
                <button type="button" @click="openCreateModal" class="h-9 px-4 rounded-lg bg-[#171B17] hover:bg-[#282828] text-white dark:bg-[#00D084] dark:hover:bg-[#00F0A0] dark:text-[#062117] font-bold text-xs flex items-center gap-2 shadow-sm cursor-pointer">
                    <Plus class="w-4 h-4 stroke-[2.5]" />
                    <span>Tambah Kontak CS</span>
                </button>
            </div>
        </div>

        <div class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="relative flex-1 max-w-md">
                <Search class="w-4 h-4 text-[#737B71] dark:text-[#858585] absolute left-3 top-2.5 pointer-events-none" />
                <input v-model="searchQuery" type="text" placeholder="Cari Puskeswan, petugas, wilayah, atau WhatsApp..." class="w-full h-9 pl-9 pr-8 rounded-lg bg-white dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs focus:outline-none focus:border-[#171B17] dark:focus:border-[#00D084]" />
                <button v-if="searchQuery" type="button" @click="searchQuery = ''" aria-label="Bersihkan pencarian" class="absolute right-2 top-1.5 w-6 h-6 rounded flex items-center justify-center text-[#737B71] hover:text-[#171B17] dark:hover:text-[#F5F5F5] cursor-pointer">
                    <X class="w-3.5 h-3.5" />
                </button>
            </div>
            <span class="text-[11px] font-mono text-[#737B71] dark:text-[#858585]">{{ filteredContacts.length }} kontak ditampilkan</span>
        </div>

        <div v-if="loadError" role="alert" class="bg-rose-500/10 border border-rose-500/30 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-start gap-3">
                <AlertTriangle class="w-5 h-5 text-rose-600 dark:text-rose-400 shrink-0 mt-0.5" />
                <div>
                    <h2 class="text-sm font-bold text-rose-700 dark:text-rose-300">Gagal Memuat Kontak CS</h2>
                    <p class="text-xs text-rose-700/90 dark:text-rose-300/90 mt-0.5">{{ loadError }}</p>
                </div>
            </div>
            <button type="button" @click="fetchContacts" class="h-9 px-4 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shrink-0 cursor-pointer">Coba Lagi</button>
        </div>

        <div v-else-if="isLoading && !hasLoadedOnce" class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-4 space-y-3" aria-busy="true">
            <div v-for="n in 3" :key="n" class="h-14 rounded-xl bg-white/80 dark:bg-[#181818] animate-pulse"></div>
        </div>

        <div v-else-if="filteredContacts.length === 0" class="bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl p-10 text-center space-y-3">
            <div class="w-12 h-12 rounded-2xl bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-center mx-auto text-[#737B71]">
                <PhoneCall class="w-6 h-6" />
            </div>
            <h2 class="font-display font-bold text-base">{{ searchQuery ? 'Kontak Tidak Ditemukan' : 'Belum Ada Kontak CS Puskeswan' }}</h2>
            <p class="text-xs text-[#737B71] dark:text-[#858585] max-w-md mx-auto">
                {{ searchQuery ? 'Coba kata kunci lain atau hapus pencarian.' : 'Tambahkan kontak petugas Puskeswan agar peternak dapat langsung menghubungi via Veta.' }}
            </p>
            <button type="button" @click="openCreateModal" class="h-9 px-4 rounded-lg bg-[#171B17] text-white dark:bg-[#00D084] dark:text-[#062117] text-xs font-bold inline-flex items-center gap-1.5 cursor-pointer">
                <Plus class="w-3.5 h-3.5" />
                <span>Tambah Kontak CS</span>
            </button>
        </div>

        <div v-else class="bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-2xl shadow-xs overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[780px] text-left border-collapse text-xs">
                    <thead>
                        <tr class="border-b border-[#E0E4DD] dark:border-[#1E1E1E] bg-[#F4F5F2]/80 dark:bg-[#141414] text-[#737B71] dark:text-[#858585] uppercase tracking-wider text-[11px]">
                            <th scope="col" class="py-3 px-4 font-bold">Puskeswan</th>
                            <th scope="col" class="py-3 px-4 font-bold">Petugas &amp; Jabatan</th>
                            <th scope="col" class="py-3 px-4 font-bold">WhatsApp / Telepon</th>
                            <th scope="col" class="py-3 px-4 font-bold">Wilayah &amp; Jam Layanan</th>
                            <th scope="col" class="py-3 px-4 font-bold">Status</th>
                            <th scope="col" class="py-3 px-4 font-bold text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E0E4DD] dark:divide-[#1E1E1E]">
                        <tr v-for="c in filteredContacts" :key="c.id" class="hover:bg-[#F4F5F2]/60 dark:hover:bg-[#181818]/70 transition-colors">
                            <td class="py-3 px-4 align-middle">
                                <div class="font-bold text-sm">{{ c.nama_puskeswan }}</div>
                                <div class="text-[11px] font-mono text-[#737B71] dark:text-[#858585]">Urutan #{{ c.urutan }}</div>
                            </td>
                            <td class="py-3 px-4 align-middle">
                                <div class="font-semibold">{{ c.nama_petugas }}</div>
                                <div class="text-[11px] text-[#737B71] dark:text-[#858585]">{{ c.jabatan || 'Petugas Layanan' }}</div>
                            </td>
                            <td class="py-3 px-4 align-middle font-mono tabular-nums space-y-1">
                                <a v-if="c.whatsapp_url" :href="c.whatsapp_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 text-emerald-700 dark:text-[#00D084] hover:underline font-semibold">
                                    <MessageCircle class="w-3.5 h-3.5 shrink-0" /><span>{{ c.nomor_whatsapp }}</span>
                                </a>
                                <div v-else class="inline-flex items-center gap-1 font-semibold">
                                    <MessageCircle class="w-3.5 h-3.5 shrink-0 text-emerald-600" /><span>{{ c.nomor_whatsapp }}</span>
                                </div>
                                <div v-if="c.nomor_telepon" class="flex items-center gap-1 text-[11px] text-[#737B71] dark:text-[#858585]">
                                    <Phone class="w-3 h-3 shrink-0" /><span>{{ c.nomor_telepon }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-4 align-middle space-y-1 max-w-[240px]">
                                <div class="flex items-start gap-1">
                                    <MapPin class="w-3.5 h-3.5 text-emerald-600 dark:text-[#00D084] shrink-0 mt-0.5" /><span>{{ c.wilayah_layanan || '-' }}</span>
                                </div>
                                <div v-if="c.jam_layanan" class="flex items-center gap-1 text-[11px] text-[#737B71] dark:text-[#858585]">
                                    <Clock class="w-3 h-3 shrink-0" /><span>{{ c.jam_layanan }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-4 align-middle">
                                <div class="flex items-center gap-2">
                                    <button type="button" role="switch" :aria-checked="Boolean(c.aktif)" :aria-label="`Ubah status aktif untuk ${c.nama_puskeswan}`" :disabled="togglingId === c.id" @click="toggleStatus(c)" class="relative inline-flex h-6 w-11 flex-shrink-0 items-center rounded-full p-0.5 border transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]" :class="[c.aktif ? 'bg-[#171B17] border-[#171B17] dark:bg-[#00D084] dark:border-[#00D084]' : 'bg-slate-200 border-[#CBD2C8] dark:bg-[#181818] dark:border-[#282828]', togglingId === c.id ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer']">
                                        <span aria-hidden="true" class="pointer-events-none inline-block h-[18px] w-[18px] transform rounded-full bg-white shadow transition duration-200" :class="c.aktif ? 'translate-x-5' : 'translate-x-0'"></span>
                                    </button>
                                    <span class="text-[11px] font-semibold" :class="c.aktif ? 'text-emerald-700 dark:text-[#00D084]' : 'text-[#737B71]'">{{ c.aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                </div>
                            </td>
                            <td class="py-3 px-4 align-middle text-right">
                                <div class="inline-flex items-center gap-1.5">
                                    <button type="button" @click="openEditModal(c)" aria-label="Edit kontak" class="h-8 px-2.5 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#222222] border border-[#E0E4DD] dark:border-[#262626] text-xs font-semibold inline-flex items-center gap-1 cursor-pointer">
                                        <Edit class="w-3.5 h-3.5" /><span>Edit</span>
                                    </button>
                                    <button type="button" @click="deletingContact = c; deleteError = null" aria-label="Hapus kontak" class="h-8 px-2.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 border border-rose-500/25 text-rose-700 dark:text-rose-400 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer">
                                        <Trash2 class="w-3.5 h-3.5" /><span>Hapus</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="isFormOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" role="dialog" aria-modal="true">
            <div class="w-full max-w-lg rounded-2xl bg-white dark:bg-[#121212] border border-[#E0E4DD] dark:border-[#242424] shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-between">
                    <h2 class="font-display font-bold text-base">{{ modalMode === 'edit' ? 'Edit Kontak CS Puskeswan' : 'Tambah Kontak CS Puskeswan' }}</h2>
                    <button type="button" @click="closeFormModal" aria-label="Tutup modal" class="w-8 h-8 rounded-lg hover:bg-[#F4F5F2] dark:hover:bg-[#1E1E1E] flex items-center justify-center cursor-pointer"><X class="w-4 h-4" /></button>
                </div>
                <form @submit.prevent="handleSubmit" class="p-5 space-y-3 text-xs">
                    <div v-if="modalError" role="alert" class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-rose-700 dark:text-rose-300 font-medium">{{ modalError }}</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div class="sm:col-span-2">
                            <label class="block font-semibold mb-1">Nama Puskeswan <span class="text-rose-500">*</span></label>
                            <input v-model="form.nama_puskeswan" required type="text" placeholder="Contoh: Puskeswan Purwokerto" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] focus:outline-none focus:border-[#00D084]" />
                            <p v-if="validationErrors.nama_puskeswan" class="text-[11px] text-rose-500 mt-1">{{ validationErrors.nama_puskeswan[0] }}</p>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Nama Petugas <span class="text-rose-500">*</span></label>
                            <input v-model="form.nama_petugas" required type="text" placeholder="drh. Nama Petugas" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] focus:outline-none focus:border-[#00D084]" />
                            <p v-if="validationErrors.nama_petugas" class="text-[11px] text-rose-500 mt-1">{{ validationErrors.nama_petugas[0] }}</p>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Jabatan</label>
                            <input v-model="form.jabatan" type="text" placeholder="Medik Veteriner / Paramedik" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] focus:outline-none focus:border-[#00D084]" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Nomor WhatsApp <span class="text-rose-500">*</span></label>
                            <input v-model="form.nomor_whatsapp" required type="text" placeholder="0812xxxxxxxx / 62812xxxx" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] font-mono focus:outline-none focus:border-[#00D084]" />
                            <p v-if="validationErrors.nomor_whatsapp" class="text-[11px] text-rose-500 mt-1">{{ validationErrors.nomor_whatsapp[0] }}</p>
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Nomor Telepon (Opsional)</label>
                            <input v-model="form.nomor_telepon" type="text" placeholder="(0281) xxxxxx" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] font-mono focus:outline-none focus:border-[#00D084]" />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-semibold mb-1">Wilayah Layanan</label>
                            <input v-model="form.wilayah_layanan" type="text" placeholder="Contoh: Purwokerto Timur, Sokaraja, Kembaran" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] focus:outline-none focus:border-[#00D084]" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Jam Layanan</label>
                            <input v-model="form.jam_layanan" type="text" placeholder="Senin - Jumat, 08.00 - 15.00 WIB" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] focus:outline-none focus:border-[#00D084]" />
                        </div>
                        <div>
                            <label class="block font-semibold mb-1">Urutan Tampil</label>
                            <input v-model.number="form.urutan" type="number" min="0" class="w-full h-9 px-3 rounded-lg bg-[#F4F5F2] dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#242424] font-mono focus:outline-none focus:border-[#00D084]" />
                        </div>
                    </div>
                    <label class="flex items-center gap-2 pt-1 cursor-pointer select-none">
                        <input v-model="form.aktif" type="checkbox" class="rounded border-[#CBD2C8] text-emerald-600 focus:ring-[#00D084]" />
                        <span class="font-semibold">Tampilkan aktif di direktori CS Veta</span>
                    </label>
                    <div class="pt-3 border-t border-[#E0E4DD] dark:border-[#1E1E1E] flex justify-end gap-2">
                        <button type="button" @click="closeFormModal" :disabled="isSubmitting" class="h-9 px-4 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#242424] font-semibold cursor-pointer">Batal</button>
                        <button type="submit" :disabled="isSubmitting" class="h-9 px-4 rounded-lg bg-[#171B17] text-white dark:bg-[#00D084] dark:text-[#062117] font-bold cursor-pointer disabled:opacity-60">
                            {{ isSubmitting ? 'Menyimpan...' : modalMode === 'edit' ? 'Simpan Perubahan' : 'Tambah Kontak' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div v-if="deletingContact" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs" role="dialog" aria-modal="true">
            <div class="w-full max-w-md rounded-2xl bg-white dark:bg-[#121212] border border-[#E0E4DD] dark:border-[#242424] shadow-2xl p-5 space-y-4">
                <div class="flex items-start gap-3">
                    <div class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/25 flex items-center justify-center text-rose-600 dark:text-rose-400 shrink-0"><AlertTriangle class="w-5 h-5" /></div>
                    <div>
                        <h2 class="font-display font-bold text-base">Hapus Kontak CS Puskeswan?</h2>
                        <p class="text-xs text-[#737B71] dark:text-[#858585] mt-1">Kontak <strong class="text-[#171B17] dark:text-[#F5F5F5]">{{ deletingContact.nama_puskeswan }}</strong> ({{ deletingContact.nama_petugas }}) akan dihapus permanen.</p>
                    </div>
                </div>
                <div v-if="deleteError" role="alert" class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 text-xs text-rose-700 dark:text-rose-300">{{ deleteError }}</div>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="deletingContact = null" :disabled="isDeleting" class="h-9 px-4 rounded-lg bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#242424] text-xs font-semibold cursor-pointer">Batal</button>
                    <button type="button" @click="confirmDelete" :disabled="isDeleting" class="h-9 px-4 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold cursor-pointer disabled:opacity-60">{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Kontak' }}</button>
                </div>
            </div>
        </div>
    </div>
</template>
