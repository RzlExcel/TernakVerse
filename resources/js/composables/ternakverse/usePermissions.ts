import { usePage } from '@inertiajs/vue3';
import { computed, type ComputedRef } from 'vue';

export interface AuthUserWithPermissions {
    id?: number;
    name?: string;
    nama?: string;
    email?: string;
    role?: string;
    is_superadmin?: boolean;
    is_admin?: boolean;
    is_staff?: boolean;
    is_stakeholder?: boolean;
    permissions?: string[];
    roles?: string[];
}

export interface UsePermissionsReturn {
    permissions: ComputedRef<string[]>;
    isSuperAdmin: ComputedRef<boolean>;
    can: (slug: string) => boolean;
    canAny: (slugs: string[]) => boolean;
    canAll: (slugs: string[]) => boolean;
}

const READ_ONLY_FALLBACK_SLUGS: ReadonlySet<string> = new Set([
    'dashboard.view',
    'dashboard.analytics',
    'population.view',
    'production.view',
    'disease.view',
    'webgis.view',
    'ews.view',
    'reports.view',
    'reports.export_pdf',
    'reports.export_excel',
    'reports.export_kugi',
    'reports.export_iso_xml',
]);

const SUPERADMIN_ONLY_PREFIXES = ['rbac.', 'users.', 'audit.'] as const;

function canByLegacyRoleFallback(role: string | undefined, slug: string): boolean {
    if (!role) {
        return false;
    }

    const normalized = role.toLowerCase();

    if (normalized === 'superadmin') {
        return true;
    }

    if (normalized === 'admin' || normalized === 'admin_dinas') {
        return !SUPERADMIN_ONLY_PREFIXES.some((prefix) => slug.startsWith(prefix));
    }

    if (normalized === 'staff' || normalized === 'stakeholder') {
        return READ_ONLY_FALLBACK_SLUGS.has(slug);
    }

    return false;
}

export function usePermissions(): UsePermissionsReturn {
    const page = usePage();

    const authUser = computed<AuthUserWithPermissions | null>(() => {
        const auth = page.props.auth as { user?: AuthUserWithPermissions | null } | undefined;
        return auth?.user ?? null;
    });

    const isSuperAdmin = computed<boolean>(() => {
        return authUser.value?.role === 'superadmin' || Boolean(authUser.value?.is_superadmin);
    });

    const permissions = computed<string[]>(() => {
        return Array.isArray(authUser.value?.permissions) ? authUser.value.permissions : [];
    });

    function can(slug: string): boolean {
        if (isSuperAdmin.value) {
            return true;
        }

        if (!authUser.value) {
            return false;
        }

        if (Array.isArray(authUser.value.permissions)) {
            return permissions.value.includes(slug);
        }

        return canByLegacyRoleFallback(authUser.value.role, slug);
    }

    function canAny(slugs: string[]): boolean {
        return isSuperAdmin.value || slugs.some((s) => can(s));
    }

    function canAll(slugs: string[]): boolean {
        return isSuperAdmin.value || slugs.every((s) => can(s));
    }

    return {
        permissions,
        isSuperAdmin,
        can,
        canAny,
        canAll,
    };
}
