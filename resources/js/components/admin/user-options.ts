/** Cabang pada `branch_options` (aktif) dan `users[].branches` (semua kaitan Admin) [D-244 butir 1]. */
export type AdminBranch = { id: number; name: string };

/** Bentuk AdminUserResource (domains/02-access-organization/backend.md §5, D-80, D-213, D-220 1): satu baris `admin/users`. */
export type AdminUser = {
    id: number;
    name: string;
    phone: string;
    roles: { name: string; label: string }[];
    /** Izin LANGSUNG akun (urut abjad); izin bawaan role tidak dikirim (D-213 g). */
    permissions: string[];
    /** Cabang Admin (id + nama, urut id, termasuk yang nonaktif); `[]` untuk akun non-Admin [D-244 butir 1]. */
    branches: AdminBranch[];
    account_status: 'active' | 'inactive';
    account_status_label: string;
    last_login_at: string | null;
    can_update_access: boolean;
    can_update_status: boolean;
    /** Reset password manual (UserPolicy::resetPassword, D-220 1); false untuk akun sendiri dan Superadmin yang tidak boleh disentuh. */
    can_reset_password: boolean;
    /** Ganti nomor HP akun nonaktif (UserPolicy::changePhone, D-237 butir 2, D-248): hanya Superadmin, target nonaktif non-utama. */
    can_change_phone: boolean;
};

/** `role_options` (D-213 g): `assignable: false` = Dokter dan Pasien, tampil tetapi tidak dapat diubah. */
export type RoleOption = { name: string; label: string; assignable: boolean };

/** `permission_options` (D-213 g): 13 izin non-klinis, label dari server. */
export type PermissionOption = { name: string; label: string };

/** `filters` (D-213 g, D-255): nilai query `q` dan `role` yang sedang berlaku. */
export type UserFilterValues = { q: string | null; role: string | null };
