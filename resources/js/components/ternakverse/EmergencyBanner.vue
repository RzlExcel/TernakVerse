<script setup lang="ts">
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Radio, Megaphone, AlertTriangle, X } from 'lucide-vue-next';
import type { EmergencyBannerConfig } from '../../composables/ternakverse/admin/useAdminGovernance';

const props = defineProps<{
    banner?: EmergencyBannerConfig;
}>();

const page = usePage();
const isDismissed = ref(false);

function parseBanner(val: unknown): EmergencyBannerConfig | undefined {
    if (val && typeof val === 'object') {
        const candidate = val as Record<string, unknown>;
        if (typeof candidate.message === 'string' && candidate.message.trim().length > 0) {
            const rawLevel = String(candidate.level || 'warning');
            const level: EmergencyBannerConfig['level'] =
                rawLevel === 'danger' || rawLevel === 'alert'
                    ? 'danger'
                    : rawLevel === 'info'
                    ? 'info'
                    : 'warning';

            return {
                enabled: Boolean(candidate.enabled),
                message: candidate.message,
                level,
            };
        }
    }
    return undefined;
}

const getPageBanner = (): EmergencyBannerConfig | undefined => {
    const rawProps = page.props as Record<string, unknown>;
    return parseBanner(rawProps.emergency_banner);
};

const liveBanner = ref<EmergencyBannerConfig | undefined>(props.banner !== undefined ? props.banner : getPageBanner());

watch(
    () => props.banner,
    (newVal) => {
        if (newVal !== undefined) {
            liveBanner.value = newVal;
            isDismissed.value = false;
        }
    },
    { deep: true }
);

watch(
    () => (page.props as Record<string, unknown>).emergency_banner,
    () => {
        if (props.banner !== undefined) {
            return;
        }
        const pageBanner = getPageBanner();
        if (pageBanner) {
            liveBanner.value = pageBanner;
            isDismissed.value = false;
        } else {
            liveBanner.value = undefined;
        }
    },
    { deep: true }
);

function handleBannerUpdated(event: Event): void {
    if (props.banner !== undefined) {
        return;
    }
    const customEvent = event as CustomEvent<EmergencyBannerConfig | Record<string, unknown>>;
    if (customEvent.detail && typeof customEvent.detail === 'object') {
        const parsed = parseBanner(customEvent.detail);
        if (parsed) {
            liveBanner.value = parsed;
            isDismissed.value = false;
        } else if (typeof (customEvent.detail as any).enabled === 'boolean') {
            const isEnabled = Boolean((customEvent.detail as any).enabled);
            if (liveBanner.value) {
                liveBanner.value = {
                    ...liveBanner.value,
                    enabled: isEnabled,
                };
            }
        }
    }
}

function handleFeaturesUpdated(event: Event): void {
    if (props.banner !== undefined) {
        return;
    }
    const customEvent = event as CustomEvent<Record<string, unknown>>;
    if (customEvent.detail && typeof customEvent.detail === 'object' && customEvent.detail.maintenance_banner !== undefined) {
        if (typeof customEvent.detail.maintenance_banner === 'boolean') {
            const maintenanceBannerEnabled = customEvent.detail.maintenance_banner;
            const isEmergencyBroadcast =
                Boolean(liveBanner.value?.enabled) &&
                (liveBanner.value?.level === 'danger' || liveBanner.value?.level === 'alert');

            if (liveBanner.value) {
                // Do not clobber active emergency broadcasts when maintenance_banner is turned off
                if (!maintenanceBannerEnabled && isEmergencyBroadcast) {
                    return;
                }
                if (liveBanner.value.enabled !== maintenanceBannerEnabled) {
                    liveBanner.value = {
                        ...liveBanner.value,
                        enabled: maintenanceBannerEnabled,
                    };
                }
            } else if (maintenanceBannerEnabled) {
                liveBanner.value = {
                    enabled: true,
                    message: 'Pemberitahuan: Sistem sedang dalam pemeliharaan berkala atau pemantauan operasional.',
                    level: 'warning',
                };
            }
            if (maintenanceBannerEnabled) {
                isDismissed.value = false;
            }
        }
    }
}

onMounted(() => {
    if (typeof window !== 'undefined') {
        window.addEventListener('governance:banner-updated', handleBannerUpdated);
        window.addEventListener('governance:features-updated', handleFeaturesUpdated);
    }
});

onUnmounted(() => {
    if (typeof window !== 'undefined') {
        window.removeEventListener('governance:banner-updated', handleBannerUpdated);
        window.removeEventListener('governance:features-updated', handleFeaturesUpdated);
    }
});

const effectiveBanner = computed<EmergencyBannerConfig | undefined>(() => {
    return props.banner !== undefined ? props.banner : liveBanner.value;
});

const isVisible = computed(() => {
    return !isDismissed.value && Boolean(effectiveBanner.value?.enabled && effectiveBanner.value?.message);
});

const iconComponent = computed(() => {
    const level = effectiveBanner.value?.level;
    if (level === 'danger' || level === 'alert') return AlertTriangle;
    if (level === 'warning') return Radio;
    return Megaphone;
});

const badgeLabel = computed(() => {
    const level = effectiveBanner.value?.level;
    if (level === 'danger' || level === 'alert') return 'Siaran Darurat';
    if (level === 'warning') return 'Peringatan';
    return 'Pengumuman';
});
</script>

<template>
    <div
        v-if="isVisible && effectiveBanner"
        class="p-3.5 rounded-xl border flex items-center justify-between gap-3 shadow-xs transition-all"
        :class="[
            effectiveBanner.level === 'danger' || effectiveBanner.level === 'alert'
                ? 'bg-rose-500/10 border-rose-500/30 text-rose-700 dark:text-rose-300'
                : effectiveBanner.level === 'warning'
                ? 'bg-amber-500/10 border-amber-500/30 text-amber-700 dark:text-amber-300'
                : 'bg-sky-500/10 border-sky-500/30 text-sky-700 dark:text-sky-300'
        ]"
        role="alert"
    >
        <div class="flex items-center gap-2.5 min-w-0">
            <span class="flex h-2.5 w-2.5 relative flex-shrink-0">
                <span
                    class="animate-ping absolute inline-flex h-full w-full rounded-full opacity-75"
                    :class="effectiveBanner.level === 'warning' ? 'bg-amber-400' : effectiveBanner.level === 'info' ? 'bg-sky-400' : 'bg-rose-400'"
                ></span>
                <span
                    class="relative inline-flex rounded-full h-2.5 w-2.5"
                    :class="effectiveBanner.level === 'warning' ? 'bg-amber-500' : effectiveBanner.level === 'info' ? 'bg-sky-500' : 'bg-rose-500'"
                ></span>
            </span>
            <component :is="iconComponent" class="w-4 h-4 flex-shrink-0" />
            <div class="text-xs font-semibold leading-relaxed truncate sm:text-clip">
                <span class="font-bold uppercase tracking-wider mr-1.5 text-[10px] px-1.5 py-0.5 rounded bg-black/10 dark:bg-white/10 shrink-0">
                    {{ badgeLabel }}
                </span>
                <span>{{ effectiveBanner.message }}</span>
            </div>
        </div>
        <button
            type="button"
            @click="isDismissed = true"
            class="min-h-[36px] min-w-[36px] p-2 rounded-lg flex items-center justify-center hover:bg-black/10 dark:hover:bg-white/10 text-current flex-shrink-0 cursor-pointer transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-current"
            aria-label="Tutup banner siaran darurat"
        >
            <X class="w-4 h-4" />
        </button>
    </div>
</template>
