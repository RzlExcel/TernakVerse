<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import { AlertCircle, ArrowRight, Eye, EyeOff, Lock, ShieldCheck, User, X } from 'lucide-vue-next';
import VetaLogo from '@/components/ternakverse/VetaLogo.vue';
import type { SharedData } from '@/types';

const props = defineProps<{
    open: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const page = usePage<SharedData>();

const portalUrls = computed(() => {
    const urls = (page.props as Record<string, any>)?.portal_urls ?? {};
    return {
        login_post:
            typeof urls.login_post === 'string' && urls.login_post.trim() !== ''
                ? urls.login_post
                : '/p/tv-8f4a2c/auth',
    };
});

const emailInputRef = ref<HTMLInputElement | null>(null);
const showPassword = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const errorMessage = computed(() => {
    const errs = form.errors as Record<string, string | undefined>;
    return errs.email || errs.password || errs.general || '';
});

function clearLegacySessionKeys(): void {
    if (typeof window !== 'undefined') {
        localStorage.removeItem('ternakverse_role');
        localStorage.removeItem('ternakverse_name');
    }
}

function closeModal(): void {
    if (form.processing) return;
    form.clearErrors();
    form.reset('password');
    showPassword.value = false;
    emit('close');
}

function handleKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && props.open) {
        event.preventDefault();
        closeModal();
    }
}

function handleSubmit(): void {
    clearLegacySessionKeys();
    form.post(portalUrls.value.login_post, {
        preserveScroll: true,
        onSuccess: () => {
            clearLegacySessionKeys();
            form.reset('password');
            showPassword.value = false;
            emit('close');
        },
        onError: () => {
            form.reset('password');
        },
    });
}

watch(
    () => props.open,
    (isOpen) => {
        if (typeof window !== 'undefined') {
            if (isOpen) {
                window.addEventListener('keydown', handleKeydown);
                nextTick(() => {
                    emailInputRef.value?.focus();
                });
            } else {
                window.removeEventListener('keydown', handleKeydown);
            }
        }
    },
    { immediate: true }
);

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('keydown', handleKeydown);
    }
});
</script>

<template>
    <Teleport to="body">
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="opacity-0"
            enter-to-class="opacity-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100"
            leave-to-class="opacity-0"
        >
            <div
                v-if="open"
                class="fixed inset-0 z-[9999] bg-black/75 backdrop-blur-sm flex items-center justify-center p-4 font-ui select-none"
                role="dialog"
                aria-modal="true"
                aria-labelledby="stealth-login-title"
                @click.self="closeModal"
            >
                <div
                    class="w-full max-w-md rounded-2xl bg-[#0E1210] border border-[#242B28] text-[#F5F5F5] shadow-2xl overflow-hidden animate-in zoom-in-95 duration-150"
                >
                    <!-- Header -->
                    <div class="px-5 py-4 border-b border-[#1E2521] bg-[#111614] flex items-center justify-between gap-3">
                        <div class="flex items-center gap-3 min-w-0">
                            <div class="w-10 h-10 rounded-xl bg-[#00D084]/10 border border-[#00D084]/25 flex items-center justify-center shrink-0">
                                <VetaLogo size="sm" :glow="true" />
                            </div>
                            <div class="min-w-0">
                                <div class="flex items-center gap-1.5">
                                    <h2 id="stealth-login-title" class="font-display font-bold text-sm text-[#F5F5F5] truncate">
                                        Otorisasi Internal
                                    </h2>
                                    <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-[#00D084]/10 border border-[#00D084]/25 text-[10px] font-semibold text-[#00D084] shrink-0">
                                        <ShieldCheck class="w-3 h-3" />
                                        RBAC
                                    </span>
                                </div>
                                <p class="text-[11px] text-[#8A948E] truncate mt-0.5">
                                    Dinas Pertanian Kabupaten Banyumas
                                </p>
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="closeModal"
                            :disabled="form.processing"
                            class="w-9 h-9 rounded-lg bg-[#161C19] border border-[#242B28] text-[#8A948E] hover:text-[#F5F5F5] hover:border-[#36423C] flex items-center justify-center transition-colors cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                            aria-label="Tutup dialog otorisasi"
                        >
                            <X class="w-4 h-4" />
                        </button>
                    </div>

                    <!-- Body -->
                    <form @submit.prevent="handleSubmit" class="p-5 space-y-4 text-xs">
                        <div
                            v-if="errorMessage"
                            role="alert"
                            class="p-3 rounded-xl bg-rose-950/60 border border-rose-800/80 text-rose-300 text-xs flex items-start gap-2"
                        >
                            <AlertCircle class="w-4 h-4 shrink-0 text-rose-400 mt-0.5" />
                            <span>{{ errorMessage }}</span>
                        </div>

                        <div>
                            <label for="stealth-login-email" class="block font-medium text-[#DCE2DB] mb-1.5">
                                Email Resmi Aparatur
                            </label>
                            <div class="relative">
                                <User class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[#6E776D] pointer-events-none" />
                                <input
                                    id="stealth-login-email"
                                    ref="emailInputRef"
                                    v-model="form.email"
                                    type="email"
                                    autocomplete="email"
                                    placeholder="nama@banyumaskab.go.id"
                                    required
                                    class="w-full h-11 bg-[#141A17] border border-[#242B28] rounded-lg pl-9 pr-3 text-xs text-[#F5F5F5] placeholder-[#6E776D] outline-none focus:border-[#00D084] focus:ring-1 focus:ring-[#00D084] transition-colors font-mono"
                                />
                            </div>
                        </div>

                        <div>
                            <label for="stealth-login-password" class="block font-medium text-[#DCE2DB] mb-1.5">
                                Kata Sandi
                            </label>
                            <div class="relative">
                                <Lock class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-[#6E776D] pointer-events-none" />
                                <input
                                    id="stealth-login-password"
                                    v-model="form.password"
                                    :type="showPassword ? 'text' : 'password'"
                                    autocomplete="current-password"
                                    required
                                    class="w-full h-11 bg-[#141A17] border border-[#242B28] rounded-lg pl-9 pr-11 text-xs text-[#F5F5F5] placeholder-[#6E776D] outline-none focus:border-[#00D084] focus:ring-1 focus:ring-[#00D084] transition-colors font-mono"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                                    class="absolute right-0 top-0 h-11 w-11 flex items-center justify-center text-[#8A948E] hover:text-[#F5F5F5] rounded-lg transition-colors cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084]"
                                >
                                    <EyeOff v-if="showPassword" class="w-4 h-4" />
                                    <Eye v-else class="w-4 h-4" />
                                </button>
                            </div>
                        </div>

                        <div class="flex items-center justify-between pt-0.5">
                            <label class="inline-flex items-center gap-2 cursor-pointer text-[#B8C0BC]">
                                <input
                                    v-model="form.remember"
                                    type="checkbox"
                                    class="w-4 h-4 rounded border-[#2E3833] bg-[#141A17] text-[#00D084] focus:ring-[#00D084] focus:ring-offset-[#0E1210]"
                                />
                                <span>Ingat sesi saya</span>
                            </label>
                        </div>

                        <div class="pt-1">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full h-11 rounded-lg bg-[#00D084] hover:bg-[#00E594] text-[#062117] font-bold text-xs shadow-sm transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#00D084] focus-visible:ring-offset-2 focus-visible:ring-offset-[#0E1210]"
                            >
                                <span>{{ form.processing ? 'Memverifikasi...' : 'Masuk ke Panel Operasional' }}</span>
                                <ArrowRight class="w-4 h-4" />
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </Teleport>
</template>
