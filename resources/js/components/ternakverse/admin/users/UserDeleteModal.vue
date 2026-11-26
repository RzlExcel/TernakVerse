<script setup lang="ts">
import { ref, watch, nextTick, onUnmounted } from 'vue';
import { Trash2, AlertTriangle } from 'lucide-vue-next';
import { getRoleMeta, type UserRecord } from './useUserManagement';

const props = defineProps<{
    isOpen: boolean;
    user: UserRecord | null;
    isDeleting: boolean;
    errorMessage: string | null;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'confirm'): void;
}>();

const cancelBtnRef = ref<HTMLButtonElement | null>(null);
let lastFocusedElement: HTMLElement | null = null;

function handleClose(): void {
    if (!props.isDeleting) {
        emit('close');
    }
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.isOpen && !props.isDeleting) {
        emit('close');
    }
}

watch(
    () => props.isOpen,
    (open, wasOpen) => {
        if (open) {
            lastFocusedElement = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            window.addEventListener('keydown', handleKeydown);
            void nextTick(() => {
                cancelBtnRef.value?.focus();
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
</script>

<template>
    <div
        v-if="isOpen && user"
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
        role="dialog"
        aria-modal="true"
        aria-labelledby="user-delete-modal-title"
    >
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs" @click="handleClose"></div>
        <div class="relative z-10 bg-white dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] text-[#171B17] dark:text-[#F5F5F5] rounded-2xl p-6 max-w-md w-full shadow-2xl space-y-4">
            <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-xl bg-rose-500/10 border border-rose-500/30 flex items-center justify-center text-rose-600 dark:text-rose-400 shrink-0">
                    <Trash2 class="w-5 h-5 stroke-[2.2]" />
                </div>
                <div>
                    <h2 id="user-delete-modal-title" class="font-display font-extrabold text-base text-[#171B17] dark:text-[#F5F5F5]">
                        Konfirmasi Hapus Akun
                    </h2>
                    <p class="text-xs text-[#737B71] dark:text-[#858585] mt-1">
                        Anda yakin ingin menghapus akun pengguna berikut secara permanen?
                    </p>
                </div>
            </div>

            <div
                v-if="errorMessage"
                role="alert"
                class="p-3 rounded-xl bg-rose-500/10 border border-rose-500/30 flex items-start gap-2 text-xs text-rose-700 dark:text-rose-300"
            >
                <AlertTriangle class="w-4 h-4 shrink-0 mt-0.5 text-rose-600 dark:text-rose-400" />
                <span>{{ errorMessage }}</span>
            </div>

            <div class="p-3.5 rounded-xl bg-[#F4F5F2] dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] space-y-2 text-xs">
                <div class="flex justify-between gap-2">
                    <span class="text-[#737B71] dark:text-[#858585] font-semibold">Nama:</span>
                    <span class="font-bold text-[#171B17] dark:text-[#F5F5F5] text-right">{{ user.nama }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span class="text-[#737B71] dark:text-[#858585] font-semibold">Email:</span>
                    <span class="font-mono text-[#171B17] dark:text-[#F5F5F5] text-right break-all">{{ user.email }}</span>
                </div>
                <div class="flex justify-between gap-2 items-center">
                    <span class="text-[#737B71] dark:text-[#858585] font-semibold">Peran:</span>
                    <span
                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border"
                        :class="getRoleMeta(user.role).badgeClass"
                    >
                        {{ getRoleMeta(user.role).label }}
                    </span>
                </div>
            </div>

            <p class="text-[11px] text-[#737B71] dark:text-[#858585] leading-relaxed">
                Akses login akun ini akan segera dicabut. Jika hanya ingin menangguhkan akses sementara, Anda dapat menonaktifkan status akun melalui tombol sakelar di tabel.
            </p>

            <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-[#E0E4DD] dark:border-[#1E1E1E]">
                <button
                    ref="cancelBtnRef"
                    type="button"
                    @click="handleClose"
                    :disabled="isDeleting"
                    class="h-9 px-4 rounded-lg bg-white dark:bg-[#181818] hover:bg-[#E8EBE5] dark:hover:bg-[#1E1E1E] border border-[#E0E4DD] dark:border-[#1E1E1E] text-xs font-semibold text-[#444C43] dark:text-[#B3B3B3] hover:text-[#171B17] dark:hover:text-white cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                >
                    Batal
                </button>
                <button
                    type="button"
                    @click="emit('confirm')"
                    :disabled="isDeleting"
                    class="h-9 px-5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold flex items-center gap-2 cursor-pointer disabled:opacity-60 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-500"
                >
                    <Trash2 class="w-3.5 h-3.5" />
                    <span>{{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Akun' }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
