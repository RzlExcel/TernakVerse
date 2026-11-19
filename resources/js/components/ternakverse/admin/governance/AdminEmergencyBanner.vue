<script setup lang="ts">
import EmergencyBanner from '../../EmergencyBanner.vue';
import type { EmergencyBannerConfig } from '../../../../composables/ternakverse/admin/useAdminGovernance';

defineProps<{
    banner?: EmergencyBannerConfig;
}>();
</script>

<template>
    <EmergencyBanner class="mb-4" :banner="banner" />
</template>
