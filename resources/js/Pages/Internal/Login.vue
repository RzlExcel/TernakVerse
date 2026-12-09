<script setup lang="ts">
import { computed, ref, onMounted } from 'vue';
import { Head, router, usePage } from '@inertiajs/vue3';
import ThemeToggle from '@/components/ternakverse/ThemeToggle.vue';
import type { SharedData } from '@/types';
import { Lock, User, ArrowRight, AlertCircle, Compass, Eye, EyeOff } from 'lucide-vue-next';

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

const email = ref('');
const password = ref('');
const showPassword = ref(false);
const isLoading = ref(false);
const errorMessage = ref('');

function clearLegacySessionKeys(): void {
    if (typeof window !== 'undefined') {
        localStorage.removeItem('ternakverse_role');
        localStorage.removeItem('ternakverse_name');
    }
}

onMounted(() => {
    clearLegacySessionKeys();
});

function handleLogin(): void {
    isLoading.value = true;
    errorMessage.value = '';
    clearLegacySessionKeys();
    router.post(portalUrls.value.login_post, {
        email: email.value,
        password: password.value,
    }, {
        onSuccess: () => {
            clearLegacySessionKeys();
        },
        onFinish: () => {
            isLoading.value = false;
        },
        onError: (errors) => {
            isLoading.value = false;
            errorMessage.value = (errors.email || errors.password || 'Kredensial tidak valid. Silakan coba lagi.') as string;
        },
    });
}
</script>

<template>
    <Head title="Login Portal Internal - TernakVerse Banyumas" />

    <div class="min-h-screen bg-[#FFFFFF] dark:bg-[#090909] text-[#171B17] dark:text-[#F5F5F5] flex flex-col justify-center items-center p-4 font-ui select-none relative overflow-hidden transition-colors">
        <!-- Floating ThemeToggle Top Right -->
        <div class="absolute top-4 right-4 z-20">
            <ThemeToggle size="sm" compact />
        </div>

        <!-- Logo & Header (Institutional GIS Style) -->
        <div class="text-center mb-7 relative z-10">
            <div class="inline-flex w-12 h-12 rounded-xl bg-[#F4F5F2] dark:bg-[#111513] items-center justify-center text-[#171B17] dark:text-[#00D084] border border-[#E0E4DD] dark:border-[#242D28] mb-3 shadow-tv-sm">
                <Compass class="w-6 h-6 stroke-[2]" />
            </div>
            <div class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-md bg-emerald-500/10 border border-emerald-500/25 text-emerald-700 dark:text-[#00D084] text-xs font-semibold tracking-normal mb-2 block mx-auto w-fit">
                Portal Otorisasi Aparatur
            </div>
            <h1 class="font-display font-bold text-2xl text-[#171B17] dark:text-white tracking-tight">
                TERNAKVERSE INTERNAL
            </h1>
            <p class="text-xs text-[#5F675D] dark:text-[#B8C0BC] mt-1">
                Dinas Pertanian Kabupaten Banyumas
            </p>
        </div>

        <!-- Card Login (Institutional Pure Obsidian & Slate) -->
        <div class="w-full max-w-md bg-[#F4F5F2] dark:bg-[#111111] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-xl p-6 sm:p-7 shadow-tv-card relative z-10 transition-colors">
            <h2 class="font-display font-bold text-lg text-[#171B17] dark:text-white mb-1">Masuk Sesi Petugas</h2>
            <p class="text-xs text-[#5F675D] dark:text-[#B8C0BC] mb-5">Masukkan email resmi dan kata sandi akun aparatur Anda untuk masuk sesuai hak akses.</p>

            <!-- Error Banner -->
            <div v-if="errorMessage" class="mb-4 p-3 rounded-xl bg-rose-500/10 dark:bg-rose-950/60 border border-rose-500/30 dark:border-rose-800/80 text-rose-700 dark:text-rose-300 text-xs flex items-center gap-2">
                <AlertCircle class="w-4 h-4 shrink-0 text-rose-500 dark:text-rose-400" />
                <span>{{ errorMessage }}</span>
            </div>

            <form @submit.prevent="handleLogin" class="space-y-4 text-xs">
                <div>
                    <label for="internal-email" class="block font-medium text-[#171B17] dark:text-[#F5F5F5] mb-1.5">Email Resmi Aparatur</label>
                    <div class="relative">
                        <User class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 dark:text-[#858585] pointer-events-none" />
                        <input
                            id="internal-email"
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            placeholder="nama@banyumaskab.go.id"
                            required
                            class="w-full h-11 sm:h-10 bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg pl-9 pr-3 text-xs text-[#171B17] dark:text-[#F5F5F5] placeholder-slate-400 dark:placeholder-[#858585] outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 transition-colors font-mono"
                        />
                    </div>
                </div>

                <div>
                    <label for="internal-password" class="block font-medium text-[#171B17] dark:text-[#F5F5F5] mb-1.5">Kata Sandi</label>
                    <div class="relative">
                        <Lock class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 dark:text-[#858585] pointer-events-none" />
                        <input
                            id="internal-password"
                            v-model="password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            class="w-full h-11 sm:h-10 bg-white dark:bg-[#181818] border border-[#E0E4DD] dark:border-[#1E1E1E] rounded-lg pl-9 pr-12 text-xs text-[#171B17] dark:text-[#F5F5F5] placeholder-slate-400 dark:placeholder-[#858585] outline-none focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500 transition-colors font-mono"
                        />
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
                            class="absolute right-0 top-0 h-11 w-11 sm:h-10 sm:w-10 flex items-center justify-center text-slate-400 dark:text-[#858585] hover:text-slate-600 dark:hover:text-[#F5F5F5] focus:outline-none focus-visible:ring-1 focus-visible:ring-emerald-500 rounded-lg transition-colors cursor-pointer"
                        >
                            <EyeOff v-if="showPassword" class="w-4 h-4 text-slate-400 dark:text-[#858585] hover:text-slate-600 dark:hover:text-[#F5F5F5]" />
                            <Eye v-else class="w-4 h-4 text-slate-400 dark:text-[#858585] hover:text-slate-600 dark:hover:text-[#F5F5F5]" />
                        </button>
                    </div>
                </div>

                <div class="pt-2">
                    <button
                        type="submit"
                        :disabled="isLoading"
                        class="w-full h-11 sm:h-10 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-sm transition-colors flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50 focus-visible:ring-2 focus-visible:ring-emerald-500 focus-visible:outline-none"
                    >
                        <span>{{ isLoading ? 'Memverifikasi' : 'Masuk ke Panel Operasional' }}</span>
                        <ArrowRight class="w-4 h-4" />
                    </button>
                </div>
            </form>

            <div class="mt-6 pt-4 border-t border-[#E0E4DD] dark:border-[#1E1E1E] text-center text-xs text-[#5F675D] dark:text-[#8A948E]">
                Akses diawasi oleh sistem enkripsi RBAC Pemerintah Kabupaten Banyumas.
            </div>
        </div>

        <!-- Link Kembali ke Publik -->
        <a href="/" class="mt-6 text-xs text-[#444C43] hover:text-[#171B17] dark:text-[#B3B3B3] dark:hover:text-[#00D084] transition-colors flex items-center gap-1 font-medium relative z-10">
            &larr; Kembali ke Portal WebGIS Publik
        </a>
    </div>
</template>
