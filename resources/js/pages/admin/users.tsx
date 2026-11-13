import { Head, usePage } from '@inertiajs/react';
import { EllipsisVertical, Plus } from 'lucide-react';
import { useState } from 'react';
import { focusTrigger } from '@/components/form-sheet';
import { ManualResetDialog } from '@/components/password-reset/manual-reset-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { UserSheet } from '@/components/users/user-sheet';
import { formatDateTime } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';
import { index } from '@/routes/admin/users';
import { store as passwordReset } from '@/routes/admin/users/password-reset';

/** Bentuk AdminUserResource (03-system-design §2.2, D-80). */
type AdminUser = {
    id: number;
    name: string;
    phone: string;
    roles: { name: string; label: string }[];
    account_status: 'active' | 'inactive';
    account_status_label: string;
    last_login_at: string | null;
};

type Props = {
    users: AdminUser[];
};

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';

/**
 * `admin/users` versi awal (design/06 §5, ACCESS-08; teks D-81): tabel nama, nomor HP, role (chip),
 * badge `AccountStatus`, login terakhir; di ponsel menjadi daftar (design/03 §6): baris 1 nama + status + menu,
 * baris 2 nomor HP + role, baris 3 login terakhir. Daftar + tambah asisten (D-80) + menu baris "Reset password" untuk
 * semua akun kecuali akun sendiri (UserPolicy::resetPassword D-204; akun nonaktif dijelaskan server di dialog, D-205);
 * cari, filter, dan nonaktifkan milik T8.3. Tanpa state kosong: daftar selalu memuat akun yang masuk.
 */
export default function Users({ users }: Props) {
    const { auth, clinicTimezone } = usePage().props;
    const [isAddOpen, setAddOpen] = useState(false);
    // Akun yang dialog reset-nya terbuka; tetap tersimpan saat dialog menutup agar fokus kembali ke menu barisnya.
    const [resetUser, setResetUser] = useState<AdminUser | null>(null);
    const [isResetOpen, setResetOpen] = useState(false);

    return (
        <>
            <Head title="Pengguna" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    {/* <1024px h1 ada di top bar (D-46); h1 ini hanya ≥1024px. */}
                    <h1 className="hidden text-2xl font-semibold lg:block">
                        Pengguna
                    </h1>
                    <Button
                        type="button"
                        data-test="add-user-button"
                        className="h-11 w-full md:ml-auto md:h-10 md:w-auto"
                        onClick={() => setAddOpen(true)}
                    >
                        <Plus aria-hidden />
                        Tambah pengguna
                    </Button>
                </header>

                <table
                    data-test="user-table"
                    className="block w-full text-sm md:table"
                >
                    <thead className="sr-only md:not-sr-only md:table-header-group">
                        <tr className="md:table-row">
                            <th className={HEAD}>Nama</th>
                            <th className={HEAD}>Nomor HP</th>
                            <th className={HEAD}>Role</th>
                            <th className={HEAD}>Status</th>
                            <th className={HEAD}>Login terakhir</th>
                            <th className={HEAD}>
                                <span className="sr-only">Aksi</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody className="block md:table-row-group">
                        {users.map((user) => (
                            <tr
                                key={user.id}
                                data-test={`user-${user.id}`}
                                className="grid min-h-16 grid-cols-[minmax(0,1fr)_auto_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
                            >
                                <td
                                    className={`col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium ${CELL}`}
                                >
                                    {user.name}
                                </td>
                                <td
                                    data-test={`user-${user.id}-phone`}
                                    className={`col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums md:text-foreground ${CELL}`}
                                >
                                    {formatPhone(user.phone)}
                                </td>
                                <td
                                    data-test={`user-${user.id}-roles`}
                                    className={`col-start-2 row-start-2 max-w-40 min-w-0 md:max-w-none ${CELL}`}
                                >
                                    {user.roles.length === 0 ? (
                                        <span className="text-muted-foreground">
                                            —
                                        </span>
                                    ) : (
                                        <ul className="flex flex-wrap justify-end gap-1.5 md:justify-start">
                                            {user.roles.map((role) => (
                                                <li key={role.name}>
                                                    <Badge tone="neutral">
                                                        {role.label}
                                                    </Badge>
                                                </li>
                                            ))}
                                        </ul>
                                    )}
                                </td>
                                <td
                                    data-test={`user-${user.id}-status`}
                                    className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                                >
                                    <Badge
                                        tone={
                                            user.account_status === 'active'
                                                ? 'success'
                                                : 'neutral'
                                        }
                                    >
                                        {user.account_status_label}
                                    </Badge>
                                </td>
                                <td
                                    data-test={`user-${user.id}-last-login`}
                                    className={`col-span-3 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums ${CELL}`}
                                >
                                    <span className="md:hidden">
                                        Login terakhir:{' '}
                                    </span>
                                    {user.last_login_at === null
                                        ? 'Belum pernah masuk'
                                        : formatDateTime(
                                              user.last_login_at,
                                              clinicTimezone,
                                          )}
                                </td>
                                <td
                                    className={`col-start-3 row-span-2 row-start-1 ${CELL} md:w-px`}
                                >
                                    {user.id !== auth.user.id && (
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Menu ${user.name}`}
                                                    data-test={`user-${user.id}-menu`}
                                                    className="size-11 md:size-8"
                                                >
                                                    <EllipsisVertical
                                                        aria-hidden
                                                        className="size-5"
                                                    />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    className="min-h-11 text-base md:min-h-10"
                                                    onSelect={() => {
                                                        setResetUser(user);
                                                        setResetOpen(true);
                                                    }}
                                                >
                                                    Reset password
                                                </DropdownMenuItem>
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>

            <UserSheet
                open={isAddOpen}
                onOpenChange={setAddOpen}
                onCloseAutoFocus={(event) =>
                    focusTrigger(event, 'add-user-button')
                }
            />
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
