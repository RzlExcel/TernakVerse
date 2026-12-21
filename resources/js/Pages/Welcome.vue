<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Compass, BarChart3, ShieldCheck, BookOpen } from 'lucide-vue-next';
import PublicPortal from './Public/Portal.vue';
</script>

<template>
    <PublicPortal>
        <div class="border-b border-[#1E1E1E] bg-[#0D100F] px-4 md:px-6 py-1.5 shrink-0">
            <div class="max-w-[1600px] mx-auto flex flex-wrap items-center justify-between gap-2 text-xs">
                <div class="flex items-center gap-2 text-[#B8C0BC]">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#00D084]"></span>
                    <span class="font-semibold text-[#F5F5F5]">Pusat Navigasi Portals:</span>
                    <span class="text-[#8A948E] hidden sm:inline">Akses langsung antarmuka mandiri:</span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5">
                    <Link
                        href="/portal"
                        class="px-2.5 py-1 rounded-lg dark:bg-[#141917] bg-[#F4F5F2] hover:dark:bg-[#1C2420] hover:bg-[#EDEFEB] border dark:border-[#242D28] border-[#E0E4DD] hover:border-[#00D084]/40 dark:text-[#F5F5F5] text-[#171B17] hover:dark:text-[#00D084] hover:text-[#00A86B] font-semibold transition-colors inline-flex items-center gap-1.5"
                    >
                        <Compass class="w-3.5 h-3.5 text-[#00D084]" />
                        <span>Portal Publik</span>
                    </Link>
                    <Link
                        href="/internal/dinas"
                        class="px-2.5 py-1 rounded-lg dark:bg-[#141917] bg-[#F4F5F2] hover:dark:bg-[#1C2420] hover:bg-[#EDEFEB] border dark:border-[#242D28] border-[#E0E4DD] hover:border-[#00D084]/40 dark:text-[#F5F5F5] text-[#171B17] hover:dark:text-[#00D084] hover:text-[#00A86B] font-semibold transition-colors inline-flex items-center gap-1.5"
                    >
                        <BarChart3 class="w-3.5 h-3.5 text-[#00D084]" />
                        <span>Portal Dinas</span>
                    </Link>
                    <Link
                        href="/internal/admin"
                        class="px-2.5 py-1 rounded-lg dark:bg-[#141917] bg-[#F4F5F2] hover:dark:bg-[#1C2420] hover:bg-[#EDEFEB] border dark:border-[#242D28] border-[#E0E4DD] hover:border-[#00D084]/40 dark:text-[#F5F5F5] text-[#171B17] hover:dark:text-[#00D084] hover:text-[#00A86B] font-semibold transition-colors inline-flex items-center gap-1.5"
                    >
                        <ShieldCheck class="w-3.5 h-3.5 text-[#00D084]" />
                        <span>Admin Balai</span>
                    </Link>
                    <Link
                        href="/design-rule"
                        class="px-2.5 py-1 rounded-lg dark:bg-[#141917] bg-[#F4F5F2] hover:dark:bg-[#1C2420] hover:bg-[#EDEFEB] border dark:border-[#242D28] border-[#E0E4DD] hover:border-[#00D084]/40 dark:text-[#B8C0BC] text-[#444C43] hover:dark:text-white hover:text-[#171B17] font-semibold transition-colors inline-flex items-center gap-1.5"
                    >
                        <BookOpen class="w-3.5 h-3.5 text-[#8A948E]" />
                        <span>Design Rule</span>
                    </Link>
                </div>
            </div>
        </div>
    </PublicPortal>
</template>
