export type UserPreferences = {
    notifEwsEmail?: boolean;
    notifWhatsappDarurat?: boolean;
    autoSyncGeoportal?: boolean;
};

export type User = {
    id: number;
    name: string;
    nama?: string;
    email: string;
    role?: string;
    nip_pegawai?: string | null;
    nomor_telepon?: string | null;
    aktif?: boolean;
    preferences?: UserPreferences | null;
    roles?: string[];
    permissions?: string[];
    is_superadmin?: boolean;
    is_admin?: boolean;
    is_staff?: boolean;
    is_stakeholder?: boolean;
    avatar?: string;
    email_verified_at: string | null;
    two_factor_enabled?: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
};

export type Auth = {
    user: User | null;
};

export type Passkey = {
    id: number;
    name: string;
    authenticator: string | null;
    created_at_diff: string;
    last_used_at_diff: string | null;
};

export type TwoFactorConfigContent = {
    title: string;
    description: string;
    buttonText: string;
};
