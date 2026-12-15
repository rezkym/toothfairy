import { Head } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { UserAccessSheet } from '@/components/admin/user-access-sheet';
import { UserFilters } from '@/components/admin/user-filters';
import type {
    AdminBranch,
    AdminUser,
    RoleOption,
    UserFilterValues,
} from '@/components/admin/user-options';
import { UserPhoneSheet } from '@/components/admin/user-phone-sheet';
import { UserScopeNote } from '@/components/admin/user-scope-note';
import { UserStatusDialog } from '@/components/admin/user-status-dialog';
import { UserTable } from '@/components/admin/user-table';
import { focusTrigger } from '@/components/form-sheet';
import type { Paginated } from '@/components/paginated';
import { ManualResetDialog } from '@/components/password-reset/manual-reset-dialog';
import { Button } from '@/components/ui/button';
import { UserSheet } from '@/components/users/user-sheet';
import { index } from '@/routes/admin/users';
import { store as passwordReset } from '@/routes/admin/users/password-reset';

/** Props `admin/users` (domains/02-access-organization/backend.md §5, D-80, D-213 g, D-255): `users` = Resource collection berpaginasi `{data, links, meta}`. */
type Props = {
    users: Paginated<AdminUser>;
    filters: UserFilterValues;
    role_options: RoleOption[];
    /** Cabang aktif untuk sheet akses; hanya terisi bagi Superadmin (D-244 butir 1). */
    branch_options: AdminBranch[];
    /** False untuk Admin cabang: tanpa sheet akses; membuat akun asisten tetap tersedia lewat `can_create` (D-242 butir 3c, D-244 butir 2, D-627). */
    can_manage_all: boolean;
    can_create: boolean;
    /** Cabang aktif yang dipegang Admin untuk asisten baru; kosong bagi Superadmin (D-627). */
    assistant_branch_options: AdminBranch[];
};

/**
 * `admin/users` (domains/02-access-organization/ui.md §2.3, ACCESS-08/09; teks D-81, D-205, D-214): Data Table + sheet "Tambah pengguna", cari otomatis (`q`)
 * + filter role + paginasi dengan jumlah baris per halaman (`per_page`), menu baris "Ubah role dan izin" / "Reset password" / "Nonaktifkan" atau "Aktifkan
 * kembali" (dua aksi pertama dan terakhir hanya Superadmin lewat `can_update_*`, D-213). Satu tombol utama: "Tambah
 * pengguna". Tanpa halaman role terpisah. Hasil cari kosong menampilkan tabel dengan judul tetap dan satu baris kalimat (D-273);
 * tanpa filter daftar tidak pernah kosong (selalu memuat akun yang sedang masuk).
 */
export default function Users({
    users,
    filters,
    role_options: roleOptions,
    branch_options: branchOptions,
    can_manage_all: canManageAll,
    can_create: canCreate,
    assistant_branch_options: assistantBranchOptions,
}: Props) {
    const [isAddOpen, setAddOpen] = useState(false);
    // Akun yang sheet/dialognya terbuka; tetap tersimpan saat menutup agar fokus kembali ke menu barisnya.
    const [accessUser, setAccessUser] = useState<AdminUser | null>(null);
    const [isAccessOpen, setAccessOpen] = useState(false);
    const [statusUser, setStatusUser] = useState<AdminUser | null>(null);
    const [isStatusOpen, setStatusOpen] = useState(false);
    const [resetUser, setResetUser] = useState<AdminUser | null>(null);
    const [isResetOpen, setResetOpen] = useState(false);
    const [phoneUser, setPhoneUser] = useState<AdminUser | null>(null);
    const [isPhoneOpen, setPhoneOpen] = useState(false);

    return (
        <>
            <Head title="Pengguna" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Pengguna
                    </h1>
                    {canCreate && (
                        <Button
                            type="button"
                            data-test="add-user-button"
                            className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                            onClick={() => setAddOpen(true)}
                        >
                            <Plus aria-hidden />
                            Tambah pengguna
                        </Button>
                    )}
                </header>

                <UserScopeNote scoped={!canManageAll} />

                <UserFilters role={filters.role} roleOptions={roleOptions}>
                    <section className="space-y-3">
                        <UserTable
                            users={users}
                            emptyState={
                                <p data-test="user-empty">
                                    {!canManageAll &&
                                    filters.q === null &&
                                    filters.role === null
                                        ? 'Belum ada dokter atau asisten di cabang Anda.'
                                        : 'Tidak ada pengguna yang cocok. Periksa kata kunci atau pilih Semua role.'}
                                </p>
                            }
                            onEditAccess={(user) => {
                                setAccessUser(user);
                                setAccessOpen(true);
                            }}
                            onResetPassword={(user) => {
                                setResetUser(user);
                                setResetOpen(true);
                            }}
                            onToggleStatus={(user) => {
                                setStatusUser(user);
                                setStatusOpen(true);
                            }}
                            onChangePhone={(user) => {
                                setPhoneUser(user);
                                setPhoneOpen(true);
                            }}
                        />
                    </section>
                </UserFilters>
            </div>

            {canCreate && (
                <UserSheet
                    branchOptions={assistantBranchOptions}
                    open={isAddOpen}
                    onOpenChange={setAddOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, 'add-user-button')
                    }
                />
            )}
            {accessUser !== null && (
                <UserAccessSheet
                    user={accessUser}
                    roleOptions={roleOptions}
                    branchOptions={branchOptions}
                    open={isAccessOpen}
                    onOpenChange={setAccessOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, `user-${accessUser.id}-menu`)
                    }
                />
            )}
            <UserStatusDialog
                target={statusUser}
                open={isStatusOpen}
                onOpenChange={setStatusOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, `user-${statusUser?.id}-menu`)
                }
            />
            {phoneUser !== null && (
                <UserPhoneSheet
                    user={phoneUser}
                    open={isPhoneOpen}
                    onOpenChange={setPhoneOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, `user-${phoneUser.id}-menu`)
                    }
                />
            )}
            {resetUser !== null && (
                <ManualResetDialog
                    key={resetUser.id}
                    open={isResetOpen}
                    onOpenChange={setResetOpen}
                    onCloseAutoFocus={(event) =>
                        focusTrigger(event, `user-${resetUser.id}-menu`)
                    }
                    url={passwordReset.url(resetUser.id)}
                    accountName={resetUser.name}
                />
            )}
        </>
    );
}

Users.layout = {
    breadcrumbs: [
        {
            title: 'Pengguna',
            href: index(),
        },
    ],
};
