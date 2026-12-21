import { ref, computed, watch, onUnmounted } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { getCsrfToken, refreshCsrfToken } from '@/lib/csrf';

export type CanonicalUserRole = 'superadmin' | 'admin' | 'staff';
export type UserRoleOption = string;

export interface AssignableRole {
    slug: string;
    name: string;
    description: string;
    is_system?: boolean;
    is_active?: boolean;
}

export interface RoleMeta {
    key: string;
    label: string;
    description: string;
    badgeClass: string;
    avatarClass: string;
    isCustom: boolean;
    isActive: boolean;
}

interface RbacRoleApiItem {
    id?: number;
    name?: string;
    slug?: string;
    description?: string | null;
    is_system?: boolean;
    is_active?: boolean | number;
}

export interface UserRecord {
    id: number;
    nama: string;
    email: string;
    role: string;
    nip_pegawai: string | null;
    nomor_telepon: string | null;
    aktif: boolean;
}

export interface UserSummary {
    total: number;
    superadmin: number;
    admin: number;
    staff: number;
    aktif: number;
    nonaktif: number;
}

export interface UserFormState {
    nama: string;
    email: string;
    role: UserRoleOption;
    nip_pegawai: string;
    nomor_telepon: string;
    password: string;
    password_confirmation: string;
    aktif: boolean;
}

interface ApiUserResponse {
    status?: string;
    message?: string;
    data?: UserRecord | UserRecord[];
    summary?: UserSummary;
    errors?: Record<string, string[]>;
}

export const ROLE_DESCRIPTIONS: Record<string, string> = {
    superadmin:
        'Akses Penuh — Mengelola seluruh modul operasional, Dynamic RBAC, Master Data, Tata Kelola Keamanan, dan Manajemen Akun.',
    admin:
        'Operasional + Input/Edit — Mengelola sensus populasi, produksi, kasus penyakit, EWS, RPH, dan ekspor laporan.',
    staff:
        'Read-Only + Ekspor Laporan — Memantau dashboard eksekutif, peta WebGIS, analitik data, dan mengunduh laporan resmi.',
};

export const DEFAULT_ASSIGNABLE_ROLES: AssignableRole[] = [
    {
        slug: 'superadmin',
        name: 'Super Admin',
        description: ROLE_DESCRIPTIONS.superadmin,
        is_system: true,
        is_active: true,
    },
    {
        slug: 'admin',
        name: 'Admin Dinas',
        description: ROLE_DESCRIPTIONS.admin,
        is_system: true,
        is_active: true,
    },
    {
        slug: 'staff',
        name: 'Staff Dinas',
        description: ROLE_DESCRIPTIONS.staff,
        is_system: true,
        is_active: true,
    },
];

const EXCLUDED_ROLE_SLUGS = new Set(['admin_dinas', 'stakeholder', 'publik']);

const ROLE_META_MAP: Record<string, { label: string; badgeClass: string; avatarClass: string }> = {
    superadmin: {
        label: 'Super Admin',
        badgeClass: 'bg-emerald-500/15 text-emerald-700 dark:text-[#00D084] border-emerald-500/30',
        avatarClass: 'bg-emerald-500/10 border-emerald-500/30 text-emerald-700 dark:text-[#00D084]',
    },
    admin: {
        label: 'Admin Dinas',
        badgeClass: 'bg-sky-500/15 text-sky-700 dark:text-sky-400 border-sky-500/30',
        avatarClass: 'bg-sky-500/10 border-sky-500/30 text-sky-700 dark:text-sky-400',
    },
    staff: {
        label: 'Staff Dinas',
        badgeClass: 'bg-slate-500/15 text-slate-700 dark:text-slate-300 border-slate-500/30',
        avatarClass: 'bg-slate-500/10 border-slate-500/30 text-slate-700 dark:text-slate-300',
    },
};

const CUSTOM_ROLE_STYLE = {
    badgeClass: 'bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border-indigo-500/30',
    avatarClass: 'bg-indigo-500/10 border-indigo-500/30 text-indigo-700 dark:text-indigo-300',
};

export function formatRoleLabel(slug: string): string {
    const cleaned = slug.trim();
    if (!cleaned) return 'Staff Dinas';
    return cleaned
        .split(/[-_\s]+/)
        .filter(Boolean)
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

export function normalizeRole(role: string | null | undefined): UserRoleOption {
    const normalized = (role || '').toLowerCase().trim();
    if (!normalized) return 'staff';
    if (normalized === 'superadmin') return 'superadmin';
    if (normalized === 'admin' || normalized === 'admin_dinas') return 'admin';
    if (normalized === 'staff' || normalized === 'stakeholder') return 'staff';
    return normalized;
}

export function getRoleMeta(
    role: string | null | undefined,
    rolesSource?: readonly AssignableRole[]
): RoleMeta {
    const key = normalizeRole(role);
    const matchedRole = rolesSource?.find((item) => normalizeRole(item.slug) === key);
    const canonicalMeta = ROLE_META_MAP[key];

    if (canonicalMeta) {
        return {
            key,
            label: canonicalMeta.label,
            description: matchedRole?.description?.trim() || ROLE_DESCRIPTIONS[key] || '',
            badgeClass: canonicalMeta.badgeClass,
            avatarClass: canonicalMeta.avatarClass,
            isCustom: false,
            isActive: matchedRole ? matchedRole.is_active !== false : true,
        };
    }

    const label = matchedRole?.name?.trim() || formatRoleLabel(key);
    const description =
        matchedRole?.description?.trim() ||
        `Peran kustom RBAC (${label}) — cakupan izin mengikuti konfigurasi matriks RBAC.`;

    return {
        key,
        label,
        description,
        badgeClass: CUSTOM_ROLE_STYLE.badgeClass,
        avatarClass: CUSTOM_ROLE_STYLE.avatarClass,
        isCustom: true,
        isActive: matchedRole ? matchedRole.is_active !== false : true,
    };
}

export function getUserInitial(nama: string): string {
    const trimmed = (nama || '').trim();
    return trimmed.length > 0 ? trimmed.charAt(0).toUpperCase() : 'U';
}

export function createEmptyUserForm(): UserFormState {
    return {
        nama: '',
        email: '',
        role: 'admin',
        nip_pegawai: '',
        nomor_telepon: '',
        password: '',
        password_confirmation: '',
        aktif: true,
    };
}

export function createUserFormFromRecord(user: UserRecord): UserFormState {
    return {
        nama: user.nama || '',
        email: user.email || '',
        role: normalizeRole(user.role),
        nip_pegawai: user.nip_pegawai || '',
        nomor_telepon: user.nomor_telepon || '',
        password: '',
        password_confirmation: '',
        aktif: Boolean(user.aktif),
    };
}

export function useUserManagement(showToast: (msg: string) => void) {
    const page = usePage();
    const authUserId = computed<number | null>(() => {
        const rawId = (page.props as Record<string, unknown> & { auth?: { user?: { id?: number | string } } })?.auth?.user?.id;
        if (typeof rawId === 'number' && Number.isFinite(rawId)) return rawId;
        if (typeof rawId === 'string' && rawId.trim() !== '') {
            const parsed = Number(rawId);
            return Number.isFinite(parsed) ? parsed : null;
        }
        return null;
    });

    const users = ref<UserRecord[]>([]);
    const summary = ref<UserSummary>({ total: 0, superadmin: 0, admin: 0, staff: 0, aktif: 0, nonaktif: 0 });
    const activeSuperAdminIds = ref<Set<number>>(new Set());
    const assignableRoles = ref<AssignableRole[]>([...DEFAULT_ASSIGNABLE_ROLES]);
    const allRoles = ref<AssignableRole[]>([...DEFAULT_ASSIGNABLE_ROLES]);
    const isLoadingRoles = ref(false);

    const isLoading = ref(false);
    const hasLoadedOnce = ref(false);
    const loadError = ref<string | null>(null);
    const togglingUserId = ref<number | null>(null);

    const isSubmitting = ref(false);
    const modalErrorMessage = ref<string | null>(null);
    const validationErrors = ref<Record<string, string[]>>({});

    const isDeleting = ref(false);
    const deleteErrorMessage = ref<string | null>(null);

    const searchQuery = ref('');
    const roleFilter = ref<'all' | UserRoleOption>('all');
    const statusFilter = ref<'all' | 'true' | 'false'>('all');

    const hasActiveFilter = computed(
        () => searchQuery.value.trim().length > 0 || roleFilter.value !== 'all' || statusFilter.value !== 'all'
    );

    function isSelf(user: UserRecord | null | undefined): boolean {
        return Boolean(user && authUserId.value !== null && Number(user.id) === authUserId.value);
    }

    function isLastActiveSuperAdmin(user: UserRecord | null | undefined): boolean {
        if (!user || normalizeRole(user.role) !== 'superadmin' || !user.aktif) return false;
        if (activeSuperAdminIds.value.size > 0) {
            return activeSuperAdminIds.value.size <= 1 && activeSuperAdminIds.value.has(Number(user.id));
        }
        return summary.value.superadmin <= 1;
    }

    function getStatusToggleGuardReason(user: UserRecord): string | null {
        if (isSelf(user)) return 'Tidak dapat menonaktifkan akun Anda sendiri yang sedang aktif.';
        if (isLastActiveSuperAdmin(user)) {
            return 'Tidak dapat menonaktifkan satu-satunya Super Admin aktif untuk mencegah lockout sistem.';
        }
        return null;
    }

    function getDeleteGuardReason(user: UserRecord): string | null {
        if (isSelf(user)) return 'Anda tidak dapat menghapus akun Anda sendiri yang sedang digunakan.';
        if (isLastActiveSuperAdmin(user)) return 'Tidak dapat menghapus satu-satunya Super Admin aktif di sistem.';
        return null;
    }

    async function fetchWithCsrf(url: string, options: RequestInit = {}): Promise<Response> {
        const method = (options.method || 'GET').toUpperCase();
        const buildHeaders = (token: string): Record<string, string> => ({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(token ? { 'X-CSRF-TOKEN': token } : {}),
            ...((options.headers as Record<string, string>) || {}),
        });

        let token = method !== 'GET' ? getCsrfToken() : '';
        let response = await fetch(url, { ...options, credentials: 'include', headers: buildHeaders(token) });

        if (response.status === 419 && method !== 'GET') {
            token = await refreshCsrfToken();
            response = await fetch(url, { ...options, credentials: 'include', headers: buildHeaders(token) });
        }

        return response;
    }

    async function requestJson(url: string, options: RequestInit = {}) {
        const response = await fetchWithCsrf(url, options);
        const data = (await response.json().catch(() => null)) as ApiUserResponse | null;
        return { response, data };
    }

    function syncActiveSuperAdminId(userId: number, role: string | null | undefined, aktif: boolean): void {
        const nextIds = new Set(activeSuperAdminIds.value);
        if (normalizeRole(role) === 'superadmin' && aktif) {
            nextIds.add(userId);
        } else {
            nextIds.delete(userId);
        }
        activeSuperAdminIds.value = nextIds;
    }

    function updateActiveSuperAdminTracker(list: UserRecord[], isUnfiltered: boolean): void {
        if (isUnfiltered) {
            activeSuperAdminIds.value = new Set(
                list.filter((u) => normalizeRole(u.role) === 'superadmin' && Boolean(u.aktif)).map((u) => Number(u.id))
            );
            return;
        }
        const next = new Set(activeSuperAdminIds.value);
        for (const u of list) {
            const uid = Number(u.id);
            if (normalizeRole(u.role) === 'superadmin' && Boolean(u.aktif)) next.add(uid);
            else next.delete(uid);
        }
        activeSuperAdminIds.value = next;
    }

    async function fetchAssignableRoles(): Promise<void> {
        isLoadingRoles.value = true;
        try {
            const response = await fetchWithCsrf('/api/v1/internal/admin/rbac/roles', {
                method: 'GET',
                cache: 'no-store',
            });

            if (!response.ok) {
                assignableRoles.value = [...DEFAULT_ASSIGNABLE_ROLES];
                allRoles.value = [...DEFAULT_ASSIGNABLE_ROLES];
                return;
            }

            const payload = (await response.json().catch(() => null)) as { data?: RbacRoleApiItem[] } | null;
            const rawList = Array.isArray(payload?.data) ? payload.data : [];

            if (rawList.length === 0) {
                assignableRoles.value = [...DEFAULT_ASSIGNABLE_ROLES];
                allRoles.value = [...DEFAULT_ASSIGNABLE_ROLES];
                return;
            }

            const seen = new Set<string>();
            const parsedAll: AssignableRole[] = [];
            const parsedActive: AssignableRole[] = [];

            for (const item of rawList) {
                const slug = (item?.slug || '').toLowerCase().trim();
                if (!slug || EXCLUDED_ROLE_SLUGS.has(slug) || seen.has(slug)) {
                    continue;
                }
                seen.add(slug);

                const isActive = item.is_active !== false && item.is_active !== 0;
                const displayName = item.name?.trim() || formatRoleLabel(slug);
                const roleItem: AssignableRole = {
                    slug,
                    name: displayName,
                    description:
                        item.description?.trim() ||
                        ROLE_DESCRIPTIONS[slug] ||
                        `Peran kustom RBAC (${displayName}) — cakupan izin mengikuti konfigurasi matriks RBAC.`,
                    is_system: Boolean(item.is_system),
                    is_active: isActive,
                };

                parsedAll.push(roleItem);
                if (isActive) {
                    parsedActive.push(roleItem);
                }
            }

            allRoles.value = parsedAll.length > 0 ? parsedAll : [...DEFAULT_ASSIGNABLE_ROLES];
            assignableRoles.value = parsedActive.length > 0 ? parsedActive : [...DEFAULT_ASSIGNABLE_ROLES];
        } catch {
            assignableRoles.value = [...DEFAULT_ASSIGNABLE_ROLES];
            allRoles.value = [...DEFAULT_ASSIGNABLE_ROLES];
        } finally {
            isLoadingRoles.value = false;
        }
    }

    function resolveRoleMeta(role: string | null | undefined): RoleMeta {
        return getRoleMeta(role, allRoles.value);
    }

    async function fetchUsers(): Promise<void> {
        isLoading.value = true;
        loadError.value = null;

        try {
            const params = new URLSearchParams();
            if (searchQuery.value.trim()) params.set('search', searchQuery.value.trim());
            if (roleFilter.value !== 'all') params.set('role', roleFilter.value);
            if (statusFilter.value !== 'all') params.set('aktif', statusFilter.value);

            const qs = params.toString();
            const url = qs ? `/admin/api/users?${qs}` : '/admin/api/users';
            const { response, data } = await requestJson(url, { method: 'GET', cache: 'no-store' });

            if (!response.ok) {
                loadError.value = data?.message || `Gagal memuat daftar akun (HTTP ${response.status}).`;
                return;
            }

            const list = Array.isArray(data?.data) ? data.data : [];
            users.value = list;
            if (data?.summary) summary.value = data.summary;
            updateActiveSuperAdminTracker(list, !hasActiveFilter.value);
            hasLoadedOnce.value = true;
        } catch {
            loadError.value = 'Terjadi gangguan jaringan saat mengambil daftar akun pengguna.';
        } finally {
            isLoading.value = false;
        }
    }

    let searchDebounceTimer: ReturnType<typeof setTimeout> | null = null;
    watch(searchQuery, () => {
        if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
        searchDebounceTimer = setTimeout(() => void fetchUsers(), 280);
    });

    watch([roleFilter, statusFilter], () => void fetchUsers());

    onUnmounted(() => {
        if (searchDebounceTimer) clearTimeout(searchDebounceTimer);
    });

    function resetFilters(): void {
        if (searchDebounceTimer) {
            clearTimeout(searchDebounceTimer);
            searchDebounceTimer = null;
        }
        searchQuery.value = '';
        roleFilter.value = 'all';
        statusFilter.value = 'all';
        void fetchUsers();
    }

    function clearFieldError(field: string): void {
        if (validationErrors.value[field]) {
            const next = { ...validationErrors.value };
            delete next[field];
            validationErrors.value = next;
        }
        if (modalErrorMessage.value) modalErrorMessage.value = null;
    }

    function resetFormErrors(): void {
        modalErrorMessage.value = null;
        validationErrors.value = {};
    }

    function resetDeleteError(): void {
        deleteErrorMessage.value = null;
    }

    function validateUserForm(mode: 'create' | 'edit', formValues: UserFormState): Record<string, string[]> {
        const errors: Record<string, string[]> = {};
        if (!formValues.nama.trim()) errors.nama = ['Nama lengkap wajib diisi.'];
        if (!formValues.email.trim()) errors.email = ['Email resmi wajib diisi.'];

        const isCreate = mode === 'create';
        if (isCreate || formValues.password.length > 0) {
            if (!formValues.password || formValues.password.length < 8) {
                errors.password = [
                    isCreate ? 'Kata sandi wajib diisi minimal 8 karakter.' : 'Kata sandi baru minimal 8 karakter.',
                ];
            } else if (formValues.password !== formValues.password_confirmation) {
                errors.password_confirmation = ['Konfirmasi kata sandi tidak cocok.'];
            }
        }
        return errors;
    }

    async function submitForm(
        mode: 'create' | 'edit',
        formValues: UserFormState,
        editingUser: UserRecord | null,
        onSuccess?: () => void
    ): Promise<boolean> {
        if (isSubmitting.value) return false;
        resetFormErrors();

        const clientErrors = validateUserForm(mode, formValues);
        if (Object.keys(clientErrors).length > 0) {
            validationErrors.value = clientErrors;
            modalErrorMessage.value = 'Periksa kembali isian formulir yang ditandai merah.';
            return false;
        }

        isSubmitting.value = true;

        try {
            const payload: Record<string, unknown> = {
                nama: formValues.nama.trim(),
                email: formValues.email.trim().toLowerCase(),
                role: normalizeRole(formValues.role),
                nip_pegawai: formValues.nip_pegawai.trim() || null,
                nomor_telepon: formValues.nomor_telepon.trim() || null,
                aktif: formValues.aktif,
            };

            if (mode === 'create' || formValues.password.length > 0) {
                payload.password = formValues.password;
                payload.password_confirmation = formValues.password_confirmation;
            }

            const isEdit = mode === 'edit' && editingUser;
            const url = isEdit ? `/admin/api/users/${editingUser.id}` : '/admin/api/users';
            const { response, data } = await requestJson(url, {
                method: isEdit ? 'PUT' : 'POST',
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                if (data?.errors && typeof data.errors === 'object') {
                    validationErrors.value = data.errors;
                }
                const errMsg =
                    data?.message ||
                    (isEdit
                        ? `Gagal memperbarui akun (HTTP ${response.status}).`
                        : `Gagal membuat akun baru (HTTP ${response.status}).`);
                modalErrorMessage.value = errMsg;
                showToast(errMsg);
                return false;
            }

            const savedUser = data?.data && !Array.isArray(data.data) ? data.data : null;
            if (savedUser) {
                syncActiveSuperAdminId(Number(savedUser.id), savedUser.role, Boolean(savedUser.aktif));
            }

            onSuccess?.();
            await fetchUsers();
            showToast(
                data?.message ||
                    (isEdit ? 'Data akun pengguna berhasil diperbarui.' : 'Akun pengguna baru berhasil dibuat.')
            );
            return true;
        } catch {
            const msg = 'Terjadi gangguan jaringan saat menyimpan data akun.';
            modalErrorMessage.value = msg;
            showToast(msg);
            return false;
        } finally {
            isSubmitting.value = false;
        }
    }

    async function toggleUserStatus(user: UserRecord): Promise<void> {
        if (togglingUserId.value !== null) return;
        const guardReason = getStatusToggleGuardReason(user);
        if (guardReason) {
            showToast(guardReason);
            return;
        }

        togglingUserId.value = user.id;
        const nextAktif = !user.aktif;

        try {
            const { response, data } = await requestJson(`/admin/api/users/${user.id}`, {
                method: 'PUT',
                body: JSON.stringify({ aktif: nextAktif }),
            });

            if (!response.ok) {
                showToast(data?.message || `Gagal mengubah status akun (HTTP ${response.status}).`);
                return;
            }

            syncActiveSuperAdminId(Number(user.id), user.role, nextAktif);
            await fetchUsers();
            showToast(
                data?.message || `Akun ${user.nama} berhasil ${nextAktif ? 'diaktifkan' : 'dinonaktifkan'}.`
            );
        } catch {
            showToast('Terjadi gangguan jaringan saat memperbarui status akun.');
        } finally {
            togglingUserId.value = null;
        }
    }

    async function confirmDeleteUser(targetUser: UserRecord | null, onSuccess?: () => void): Promise<boolean> {
        if (!targetUser || isDeleting.value) return false;

        isDeleting.value = true;
        deleteErrorMessage.value = null;

        try {
            const { response, data } = await requestJson(`/admin/api/users/${targetUser.id}`, {
                method: 'DELETE',
            });

            if (!response.ok) {
                const errMsg = data?.message || `Gagal menghapus akun (HTTP ${response.status}).`;
                deleteErrorMessage.value = errMsg;
                showToast(errMsg);
                return false;
            }

            syncActiveSuperAdminId(Number(targetUser.id), null, false);
            onSuccess?.();
            await fetchUsers();
            showToast(data?.message || `Akun ${targetUser.nama} berhasil dihapus.`);
            return true;
        } catch {
            const msg = 'Terjadi gangguan jaringan saat menghapus akun pengguna.';
            deleteErrorMessage.value = msg;
            showToast(msg);
            return false;
        } finally {
            isDeleting.value = false;
        }
    }

    return {
        users, summary, activeSuperAdminIds, assignableRoles, allRoles, isLoadingRoles,
        isLoading, hasLoadedOnce, loadError, togglingUserId,
        isSubmitting, modalErrorMessage, validationErrors, isDeleting, deleteErrorMessage,
        searchQuery, roleFilter, statusFilter, hasActiveFilter,
        isSelf, isLastActiveSuperAdmin, getStatusToggleGuardReason, getDeleteGuardReason,
        getRoleMeta: resolveRoleMeta,
        fetchWithCsrf, fetchAssignableRoles, fetchUsers, resetFilters, clearFieldError, resetFormErrors, resetDeleteError,
        submitForm, toggleUserStatus, confirmDeleteUser,
    };
}
