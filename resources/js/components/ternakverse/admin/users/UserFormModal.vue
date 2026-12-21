<script setup lang="ts">
import { ref, computed, watch, nextTick, onUnmounted } from 'vue';
import { Plus, UserCog, X, AlertTriangle, Lock, Eye, EyeOff, Check } from 'lucide-vue-next';
import {
    DEFAULT_ASSIGNABLE_ROLES,
    getRoleMeta,
    normalizeRole,
    type AssignableRole,
    type UserFormState,
    type UserRecord,
    type UserRoleOption,
} from './useUserManagement';

const props = defineProps<{
    isOpen: boolean;
    mode: 'create' | 'edit';
    editingUser: UserRecord | null;
    isSelfOrLastSuperAdmin: boolean;
    isSelfUser?: boolean;
    isSubmitting: boolean;
    errorMessage: string | null;
    validationErrors: Record<string, string[]>;
    form: UserFormState;
    assignableRoles?: AssignableRole[];
    allRoles?: AssignableRole[];
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'submit'): void;
    (e: 'update:form', value: UserFormState): void;
    (e: 'clearFieldError', field: string): void;
}>();

const namaInputRef = ref<HTMLInputElement | null>(null);
const showPassword = ref(false);
const showPasswordConfirm = ref(false);
let lastFocusedElement: HTMLElement | null = null;

const roleOptions = computed<AssignableRole[]>(() => {
    const base = props.assignableRoles && props.assignableRoles.length > 0
        ? props.assignableRoles
        : DEFAULT_ASSIGNABLE_ROLES;

    const currentRole = normalizeRole(props.form.role);
    if (!currentRole || base.some((item) => normalizeRole(item.slug) === currentRole)) {
        return base;
    }

    const meta = getRoleMeta(currentRole, props.allRoles);
    const preservedLabel = meta.isActive ? meta.label : `${meta.label} (Nonaktif)`;

    return [
        ...base,
        {
            slug: currentRole,
            name: preservedLabel,
            description: meta.description,
            is_system: !meta.isCustom,
            is_active: meta.isActive,
        },
    ];
});

const selectedRoleMeta = computed(() => {
    const sources: AssignableRole[] = [];
    if (props.allRoles) sources.push(...props.allRoles);
    if (props.assignableRoles) sources.push(...props.assignableRoles);
    return getRoleMeta(props.form.role, sources);
});

function handleClose(): void {
    if (!props.isSubmitting) {
        emit('close');
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.isOpen && !props.isSubmitting) {
        emit('close');
    }
}

watch(
    () => props.isOpen,
    (open, wasOpen) => {
        if (open) {
            showPassword.value = false;
            showPasswordConfirm.value = false;
            lastFocusedElement = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            window.addEventListener('keydown', handleKeydown);
            void nextTick(() => {
                namaInputRef.value?.focus();
            });
        } else if (wasOpen) {
            window.removeEventListener('keydown', handleKeydown);
            const el = lastFocusedElement;
            lastFocusedElement = null;
            void nextTick(() => {
                if (el && typeof el.focus === 'function') {
                    el.focus();
                }
            });
        }
    },
    { immediate: true }
);

onUnmounted(() => {
    window.removeEventListener('keydown', handleKeydown);
});

function updateField<K extends keyof UserFormState>(field: K, value: UserFormState[K]): void {
    emit('update:form', {
        ...props.form,
        [field]: value,
    });
    emit('clearFieldError', field);
}

function firstFieldError(field: string): string | null {
    const list = props.validationErrors[field];
    return Array.isArray(list) && list.length > 0 ? list[0] : null;
}

function inputBorderClass(field: string): string {
    return firstFieldError(field)
        ? 'border-rose-500 focus:border-rose-500'
        : 'border-[#E0E4DD] dark:border-[#1E1E1E] focus:border-[#171B17] dark:focus:border-[#00D084]';
}
</script>

<template>
    <div
        v-if="isOpen"
        class="fixed inset-0 z-50 flex items-center justify-center p-4 overflow-y-auto"
        role="dialog"
        aria-modal="true"
        aria-labelledby="user-form-modal-title"
    >
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="handleClose"></div>
        <div class="relative z-10 bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] rounded-2xl p-5 sm:p-6 max-w-lg w-full shadow-2xl space-y-4 my-auto max-h-[92vh] overflow-y-auto">
            <!-- Header Modal -->
            <div class="flex items-center justify-between pb-3 border-b border-[#E0E4DD] dark:border-[#1E1E1E]">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#00D084] flex items-center justify-center shrink-0">
                        <Plus v-if="mode === 'create'" class="w-4 h-4 stroke-[2.5]" />
                        <UserCog v-else class="w-4 h-4 stroke-[2.2]" />
                    </div>
                    <div>
                        <h2 id="user-form-modal-title" class="font-display font-extrabold text-base text-[#171B17] dark:text-[#F5F5F5]">
                            {{ mode === 'create' ? 'Tambah Akun Pengguna Baru' : 'Edit Akun & Reset Kata Sandi' }}
                        </h2>
                        <p class="text-[11px] text-[#737B71] dark:text-[#858585]">
                            {{
                                mode === 'create'
                                    ? 'Daftarkan akun petugas internal Dinas dengan otorisasi peran.'
                                    : `Memperbarui akun ${editingUser?.email || ''}`
                            }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    @click="handleClose"
                    :disabled="isSubmitting"
                    aria-label="Tutup dialog formulir pengguna"
                    class="w-8 h-8 rounded-lg flex items-center justify-center text-[#737B71] dark:text-[#858585] hover:text-[#171B17] dark:hover:text-white hover:bg-[#F4F5F2] dark:hover:bg-[#181818] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>

            <!-- Server / Guardrail Error Banner -->
            <div
                v-if="errorMessage"
                role="alert"
                class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 flex items-start gap-2.5 text-xs text-rose-700 dark:text-rose-300"
            >
                <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5 text-rose-600 dark:text-rose-400" />
                <span>{{ errorMessage }}</span>
            </div>

            <!-- Anti-lockout Notice when editing self or last superadmin -->
            <div
                v-if="isSelfOrLastSuperAdmin"
                class="p-3 rounded-xl bg-amber-500/10 border border-amber-500/30 flex items-start gap-2.5 text-xs text-amber-800 dark:text-amber-300"
            >
                <Lock class="w-4 h-4 shrink-0 mt-0.5 text-amber-600 dark:text-amber-400" />
                <span>
                    {{
                        isSelfUser
                            ? 'Peran dan status aktif akun Anda sendiri dikunci untuk mencegah Anda kehilangan akses secara tidak sengaja.'
                            : 'Peran dan status aktif Super Admin aktif terakhir dikunci untuk mencegah lockout sistem.'
                    }}
                </span>
            </div>

            <!-- Form Inputs -->
            <form @submit.prevent="emit('submit')" class="space-y-3.5 text-xs" novalidate>
                <div>
                    <label for="user-form-nama" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                        Nama Lengkap <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="user-form-nama"
                        ref="namaInputRef"
                        :value="form.nama"
                        @input="updateField('nama', ($event.target as HTMLInputElement).value)"
                        type="text"
                        required
                        autocomplete="name"
                        placeholder="Contoh: drh. Siti Aminah, M.Si."
                        :aria-invalid="Boolean(firstFieldError('nama'))"
                        :aria-describedby="firstFieldError('nama') ? 'user-form-nama-error' : undefined"
                        class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none"
                        :class="inputBorderClass('nama')"
                    />
                    <p v-if="firstFieldError('nama')" id="user-form-nama-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                        {{ firstFieldError('nama') }}
                    </p>
                </div>

                <div>
                    <label for="user-form-email" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                        Email Resmi <span class="text-rose-500">*</span>
                    </label>
                    <input
                        id="user-form-email"
                        :value="form.email"
                        @input="updateField('email', ($event.target as HTMLInputElement).value)"
                        type="email"
                        required
                        autocomplete="email"
                        placeholder="nama@ternakverse.banyumas.go.id"
                        :aria-invalid="Boolean(firstFieldError('email'))"
                        :aria-describedby="firstFieldError('email') ? 'user-form-email-error' : undefined"
                        class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border font-mono text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none"
                        :class="inputBorderClass('email')"
                    />
                    <p v-if="firstFieldError('email')" id="user-form-email-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                        {{ firstFieldError('email') }}
                    </p>
                </div>

                <div>
                    <label for="user-form-role" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                        Peran Akses <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="user-form-role"
                        :value="form.role"
                        @change="updateField('role', ($event.target as HTMLSelectElement).value as UserRoleOption)"
                        :disabled="isSelfOrLastSuperAdmin"
                        :aria-invalid="Boolean(firstFieldError('role'))"
                        :aria-describedby="firstFieldError('role') ? 'user-form-role-error' : 'user-form-role-hint'"
                        class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] focus:outline-none focus:border-[#171B17] dark:focus:border-[#00D084] disabled:opacity-60 disabled:cursor-not-allowed"
                    >
                        <option
                            v-for="roleItem in roleOptions"
                            :key="roleItem.slug"
                            :value="roleItem.slug"
                        >
                            {{ roleItem.name }}
                        </option>
                    </select>
                    <p id="user-form-role-hint" class="text-[11px] text-[#737B71] dark:text-[#858585] mt-1.5 leading-relaxed bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg px-2.5 py-2">
                        {{ selectedRoleMeta.description }}
                    </p>
                    <p v-if="firstFieldError('role')" id="user-form-role-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                        {{ firstFieldError('role') }}
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="user-form-nip" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                            NIP Pegawai (Opsional)
                        </label>
                        <input
                            id="user-form-nip"
                            :value="form.nip_pegawai"
                            @input="updateField('nip_pegawai', ($event.target as HTMLInputElement).value)"
                            type="text"
                            maxlength="25"
                            placeholder="198501012010011001"
                            :aria-invalid="Boolean(firstFieldError('nip_pegawai'))"
                            :aria-describedby="firstFieldError('nip_pegawai') ? 'user-form-nip-error' : undefined"
                            class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border font-mono text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none"
                            :class="inputBorderClass('nip_pegawai')"
                        />
                        <p v-if="firstFieldError('nip_pegawai')" id="user-form-nip-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                            {{ firstFieldError('nip_pegawai') }}
                        </p>
                    </div>

                    <div>
                        <label for="user-form-phone" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                            Nomor Telepon (Opsional)
                        </label>
                        <input
                            id="user-form-phone"
                            :value="form.nomor_telepon"
                            @input="updateField('nomor_telepon', ($event.target as HTMLInputElement).value)"
                            type="text"
                            maxlength="25"
                            autocomplete="tel"
                            placeholder="081234567890"
                            :aria-invalid="Boolean(firstFieldError('nomor_telepon'))"
                            :aria-describedby="firstFieldError('nomor_telepon') ? 'user-form-phone-error' : undefined"
                            class="w-full h-9 px-3 rounded-lg bg-white dark:bg-[#090909] border font-mono text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none"
                            :class="inputBorderClass('nomor_telepon')"
                        />
                        <p v-if="firstFieldError('nomor_telepon')" id="user-form-phone-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                            {{ firstFieldError('nomor_telepon') }}
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                    <div>
                        <label for="user-form-password" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                            Kata Sandi
                            <span v-if="mode === 'create'" class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="user-form-password"
                                :value="form.password"
                                @input="updateField('password', ($event.target as HTMLInputElement).value)"
                                :type="showPassword ? 'text' : 'password'"
                                :required="mode === 'create'"
                                autocomplete="new-password"
                                :placeholder="mode === 'create' ? 'Minimal 8 karakter' : 'Kosongkan jika tidak diubah'"
                                :aria-invalid="Boolean(firstFieldError('password'))"
                                :aria-describedby="firstFieldError('password') ? 'user-form-password-error' : undefined"
                                class="w-full h-9 pl-3 pr-9 rounded-lg bg-white dark:bg-[#090909] border text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none"
                                :class="inputBorderClass('password')"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                class="absolute right-2 top-1.5 w-6 h-6 rounded flex items-center justify-center text-[#737B71] dark:text-[#858585] hover:text-[#171B17] dark:hover:text-[#F5F5F5] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            >
                                <EyeOff v-if="showPassword" class="w-3.5 h-3.5" />
                                <Eye v-else class="w-3.5 h-3.5" />
                            </button>
                        </div>
                        <p v-if="mode === 'edit' && !firstFieldError('password')" class="text-[11px] text-[#737B71] dark:text-[#858585] mt-1">
                            Kosongkan jika tidak mengubah kata sandi.
                        </p>
                        <p v-if="firstFieldError('password')" id="user-form-password-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                            {{ firstFieldError('password') }}
                        </p>
                    </div>

                    <div>
                        <label for="user-form-password-confirm" class="block font-semibold text-[#444C43] dark:text-[#B3B3B3] mb-1">
                            Konfirmasi Kata Sandi
                            <span v-if="mode === 'create' || form.password.length > 0" class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <input
                                id="user-form-password-confirm"
                                :value="form.password_confirmation"
                                @input="updateField('password_confirmation', ($event.target as HTMLInputElement).value)"
                                :type="showPasswordConfirm ? 'text' : 'password'"
                                :required="mode === 'create' || form.password.length > 0"
                                autocomplete="new-password"
                                placeholder="Ulangi kata sandi"
                                :aria-invalid="Boolean(firstFieldError('password_confirmation'))"
                                :aria-describedby="firstFieldError('password_confirmation') ? 'user-form-password-confirm-error' : undefined"
                                class="w-full h-9 pl-3 pr-9 rounded-lg bg-white dark:bg-[#090909] border text-[#171B17] dark:text-[#F5F5F5] placeholder:text-[#737B71] dark:placeholder:text-[#858585] focus:outline-none"
                                :class="inputBorderClass('password_confirmation')"
                            />
                            <button
                                type="button"
                                @click="showPasswordConfirm = !showPasswordConfirm"
                                :aria-label="showPasswordConfirm ? 'Sembunyikan konfirmasi kata sandi' : 'Tampilkan konfirmasi kata sandi'"
                                class="absolute right-2 top-1.5 w-6 h-6 rounded flex items-center justify-center text-[#737B71] dark:text-[#858585] hover:text-[#171B17] dark:hover:text-[#F5F5F5] cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            >
                                <EyeOff v-if="showPasswordConfirm" class="w-3.5 h-3.5" />
                                <Eye v-else class="w-3.5 h-3.5" />
                            </button>
                        </div>
                        <p v-if="firstFieldError('password_confirmation')" id="user-form-password-confirm-error" class="text-[11px] text-rose-600 dark:text-rose-400 mt-1">
                            {{ firstFieldError('password_confirmation') }}
                        </p>
                    </div>
                </div>

                <!-- Status Aktif Toggle -->
                <div class="p-3 rounded-xl bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] flex items-center justify-between gap-3">
                    <div>
                        <span class="font-semibold text-[#171B17] dark:text-[#F5F5F5] block">Status Akun Aktif</span>
                        <span class="text-[11px] text-[#737B71] dark:text-[#858585]">
                            Izinkan pengguna masuk dan mengakses portal sesuai perannya
                        </span>
                    </div>
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="form.aktif"
                        aria-label="Status akun aktif"
                        :disabled="isSelfOrLastSuperAdmin"
                        @click="updateField('aktif', !form.aktif)"
                        class="relative inline-flex h-6 w-14 flex-shrink-0 items-center rounded-full p-0.5 border transition-colors duration-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                        :class="[
                            form.aktif
                                ? 'bg-[#171B17] border-[#171B17] dark:bg-[#00D084] dark:border-[#00D084]'
                                : 'bg-slate-200 border-[#CBD2C8] dark:bg-[#111111] dark:border-[#282828]',
                            isSelfOrLastSuperAdmin ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
                        ]"
                    >
                        <span
                            class="absolute text-[9px] font-black tracking-wider select-none"
                            :class="form.aktif ? 'left-1.5 text-white dark:text-[#062117]' : 'right-1.5 text-[#737B71] dark:text-[#858585]'"
                        >
                            {{ form.aktif ? 'ON' : 'OFF' }}
                        </span>
                        <span
                            aria-hidden="true"
                            class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow ring-0 transition duration-200"
                            :class="form.aktif ? 'translate-x-8' : 'translate-x-0'"
                        ></span>
                    </button>
                </div>

                <!-- Footer Actions -->
                <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-[#E0E4DD] dark:border-[#1E1E1E]">
                    <button
                        type="button"
                        @click="handleClose"
                        :disabled="isSubmitting"
                        class="h-9 px-4 rounded-lg bg-white dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] dark:hover:text-white cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        Batal
                    </button>
                    <button
                        type="submit"
                        :disabled="isSubmitting"
                        class="h-9 px-5 rounded-lg bg-[#171B17] hover:bg-[#282828] text-white dark:bg-[#00D084] dark:hover:bg-[#00F0A0] dark:text-[#062117] text-xs font-bold flex items-center gap-2 cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                    >
                        <Check class="w-4 h-4 stroke-[2.5]" />
                        <span>
                            {{
                                isSubmitting
                                    ? 'Menyimpan...'
                                    : mode === 'create'
                                      ? 'Buat Akun'
                                      : 'Simpan Perubahan'
                            }}
                        </span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
