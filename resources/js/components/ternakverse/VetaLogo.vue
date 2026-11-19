<script setup lang="ts">
import { computed } from 'vue';

export type VetaLogoSize = 'xs' | 'sm' | 'md' | 'lg' | 'xl';

interface VetaLogoProps {
    size?: VetaLogoSize;
    glow?: boolean;
    primaryClass?: string;
    accentClass?: string;
    dotsClass?: string;
}

const props = withDefaults(defineProps<VetaLogoProps>(), {
    size: 'md',
    glow: false,
    primaryClass: '',
    accentClass: '',
    dotsClass: '',
});

const sizeClasses = computed(() => {
    switch (props.size) {
        case 'xs':
            return 'w-4 h-4';
        case 'sm':
            return 'w-6 h-6';
        case 'lg':
            return 'w-10 h-10';
        case 'xl':
            return 'w-14 h-14';
        case 'md':
        default:
            return 'w-8 h-8';
    }
});

const glowClass = computed(() => {
    return props.glow ? 'drop-shadow-[0_0_8px_rgba(0,208,132,0.65)]' : '';
});
</script>

<template>
    <svg
        xmlns="http://www.w3.org/2000/svg"
        viewBox="120 250 840 580"
        fill="none"
        :class="['shrink-0 select-none inline-block align-middle transition-all duration-200', sizeClasses, glowClass]"
        aria-hidden="true"
    >
        <g id="VetaLogo_Layer" data-name="Veta Logo">
            <!-- Path 1: Emerald swoosh / highlight accent -->
            <path
                d="M407.28264 701.74147 L513.1688 541.12188 C548.40407 487.67322 608.13792 455.50602 672.15576 455.50602 L831.52907 455.50602 L618.85927 766.02893 C577.76529 826.03097 488.98208 825.30705 448.87199 764.64289 Z"
                :class="props.accentClass || 'fill-[#00D084]'"
            />
            <!-- Path 2: Left diagonal stem of the V -->
            <path
                d="M135.12667 269.41081 L379.02425 658.59432 L512.0984 455.50602 L450.16697 358.9961 C414.34195 303.16871 352.56838 269.41081 286.23492 269.41081 Z"
                :class="props.primaryClass || 'fill-[#171B17] dark:fill-[#E0E4DD]'"
            />
            <!-- Path 3: Speech bubble on upper right -->
            <path
                d="M686.7368 344.62336 C686.7368 303.08462 720.41061 269.41081 761.94936 269.41081 L869.66078 269.41081 C911.19952 269.41081 944.87333 303.08462 944.87333 344.62336 C944.87333 370.76823 931.53325 393.79736 911.28838 407.27545 L911.28838 407.27545 L887.487 447.30287 C883.47812 430.00739 873.8685 422.66092 864.42965 419.83592 L841.10685 419.83592 L761.94936 419.83592 C720.41061 419.83592 686.7368 386.16211 686.7368 344.62336 Z"
                :class="props.primaryClass || 'fill-[#171B17] dark:fill-[#E0E4DD]'"
            />
            <!-- Speech bubble 3 dots -->
            <circle cx="750.24844" cy="340.0893" r="11.94826" :class="props.dotsClass || 'fill-white dark:fill-[#0E1210]'" />
            <circle cx="815.80507" cy="340.0893" r="11.94826" :class="props.dotsClass || 'fill-white dark:fill-[#0E1210]'" />
            <circle cx="881.17103" cy="340.0893" r="11.94826" :class="props.dotsClass || 'fill-white dark:fill-[#0E1210]'" />
        </g>
    </svg>
</template>
