import type { ComputedRef, Ref } from 'vue';
import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { Appearance, ResolvedAppearance } from '@/types';

export type { Appearance, ResolvedAppearance };

export type UseAppearanceReturn = {
    appearance: Ref<Appearance>;
    resolvedAppearance: ComputedRef<ResolvedAppearance>;
    updateAppearance: (value: Appearance) => void;
};

export const liveForcedDark = ref<boolean | null>(null);

const appearance = ref<Appearance>('system');

if (typeof window !== 'undefined') {
    window.addEventListener('governance:features-updated', (e: any) => {
        if (e?.detail && typeof e.detail.dark_mode_forced !== 'undefined') {
            liveForcedDark.value = Boolean(e.detail.dark_mode_forced);
            if (liveForcedDark.value) {
                appearance.value = 'dark';
                updateTheme('dark');
            } else {
                const saved = (localStorage.getItem('appearance') as Appearance | null) || 'system';
                appearance.value = saved;
                updateTheme(saved);
            }
        }
    });
}

export function isDarkModeForced(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    if (liveForcedDark.value !== null) {
        return liveForcedDark.value;
    }

    try {
        const page = usePage();
        const features = (page?.props as Record<string, any>)?.features;
        if (typeof features?.dark_mode_forced === 'boolean') {
            return features.dark_mode_forced;
        }
    } catch {
        // Outside component setup context
    }

    try {
        const appEl = document.getElementById('app');
        if (appEl?.dataset?.page) {
            const pageData = JSON.parse(appEl.dataset.page);
            if (typeof pageData?.props?.features?.dark_mode_forced === 'boolean') {
                return pageData.props.features.dark_mode_forced;
            }
        }
    } catch {
        // ignore DOM or JSON parsing error
    }

    return false;
}

export function updateTheme(value: Appearance): void {
    if (typeof window === 'undefined') {
        return;
    }

    if (isDarkModeForced()) {
        document.documentElement.classList.add('dark');
        return;
    }

    if (value === 'system') {
        const mediaQueryList = window.matchMedia(
            '(prefers-color-scheme: dark)',
        );
        const systemTheme = mediaQueryList.matches ? 'dark' : 'light';

        document.documentElement.classList.toggle(
            'dark',
            systemTheme === 'dark',
        );
    } else {
        document.documentElement.classList.toggle('dark', value === 'dark');
    }
}

const setCookie = (name: string, value: string, days = 365) => {
    if (typeof document === 'undefined') {
        return;
    }

    const maxAge = days * 24 * 60 * 60;

    document.cookie = `${name}=${value};path=/;max-age=${maxAge};SameSite=Lax`;
};

const mediaQuery = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return window.matchMedia('(prefers-color-scheme: dark)');
};

const getStoredAppearance = () => {
    if (typeof window === 'undefined') {
        return null;
    }

    return localStorage.getItem('appearance') as Appearance | null;
};

const prefersDark = (): boolean => {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.matchMedia('(prefers-color-scheme: dark)').matches;
};

const handleSystemThemeChange = () => {
    const currentAppearance = getStoredAppearance();

    updateTheme(currentAppearance || 'system');
};

export function initializeTheme(): void {
    if (typeof window === 'undefined') {
        return;
    }

    // Initialize theme from saved preference or default to system...
    const savedAppearance = getStoredAppearance();
    updateTheme(savedAppearance || 'system');

    // Set up system theme change listener...
    mediaQuery()?.addEventListener('change', handleSystemThemeChange);
}

export function useAppearance(): UseAppearanceReturn {
    onMounted(() => {
        if (isDarkModeForced()) {
            appearance.value = 'dark';
            updateTheme('dark');
            return;
        }

        const savedAppearance = localStorage.getItem(
            'appearance',
        ) as Appearance | null;

        if (savedAppearance) {
            appearance.value = savedAppearance;
        }
    });

    const resolvedAppearance = computed<ResolvedAppearance>(() => {
        if (isDarkModeForced()) {
            return 'dark';
        }

        if (appearance.value === 'system') {
            return prefersDark() ? 'dark' : 'light';
        }

        return appearance.value;
    });

    function updateAppearance(value: Appearance) {
        if (isDarkModeForced()) {
            if (value === 'light') {
                return;
            }
            appearance.value = 'dark';
            localStorage.setItem('appearance', 'dark');
            setCookie('appearance', 'dark');
            updateTheme('dark');
            return;
        }

        appearance.value = value;

        // Store in localStorage for client-side persistence...
        localStorage.setItem('appearance', value);

        // Store in cookie for SSR...
        setCookie('appearance', value);

        updateTheme(value);
    }

    return {
        appearance,
        resolvedAppearance,
        updateAppearance,
    };
}
