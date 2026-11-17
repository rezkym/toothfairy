import { usePage } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import type { AdminUser } from '@/components/admin/user-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { formatDateTime } from '@/lib/format-date';
import { formatPhone } from '@/lib/format-phone';

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/**
 * Tabel pengguna `admin/users` (design/06 §5, teks D-81; menu D-205, D-214 b): nama, nomor HP, role (chip), badge
 * `AccountStatus`, login terakhir; di ponsel menjadi daftar (design/03 §6): baris 1 nama + status + menu, baris 2 nomor
 * HP + role, baris 3 login terakhir. Menu "Menu {nama}" mengikuti tiga flag server (D-220 1): "Ubah role dan izin" (bila
 * `can_update_access`), "Reset password" (bila `can_reset_password`, D-204), "Ganti nomor HP" (bila `can_change_phone`, D-237 butir 2, akun nonaktif, Superadmin), lalu "Nonaktifkan"/"Aktifkan kembali" (bila
 * `can_update_status`); tombolnya hanya dirender bila salah satu flag true (akun sendiri dan baris Superadmin yang tidak
 * boleh disentuh semuanya false). Dialog/sheet-nya dimiliki halaman.
 */
export function UserTable({
    users,
    onEditAccess,
    onResetPassword,
    onToggleStatus,
    onChangePhone,
}: {
    users: AdminUser[];
    onEditAccess: (user: AdminUser) => void;
    onResetPassword: (user: AdminUser) => void;
    onToggleStatus: (user: AdminUser) => void;
    onChangePhone: (user: AdminUser) => void;
}) {
    const { clinicTimezone } = usePage().props;

    return (
        <table data-test="user-table" className="block w-full text-sm md:table">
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
                                <span className="text-muted-foreground">—</span>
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
                            {user.roles.some((role) => role.name === 'admin') &&
                                (user.branches.length === 0 ? (
                                    <p
                                        data-test={`user-${user.id}-branches`}
                                        className="mt-1.5 text-right text-sm text-muted-foreground md:text-left"
                                    >
                                        Belum ada cabang
                                    </p>
                                ) : (
                                    <ul
                                        aria-label="Cabang"
                                        data-test={`user-${user.id}-branches`}
                                        className="mt-1.5 flex flex-wrap justify-end gap-1.5 md:justify-start"
                                    >
                                        {user.branches.map((branch) => (
                                            <li
                                                key={branch.id}
                                                className="min-w-0"
                                            >
                                                <Badge
                                                    tone="neutral"
                                                    className="h-auto min-h-6 max-w-full rounded-xl py-0.5 text-left break-words whitespace-normal"
                                                >
                                                    {branch.name}
                                                </Badge>
                                            </li>
                                        ))}
                                    </ul>
                                ))}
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
                            <span className="md:hidden">Login terakhir: </span>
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
                            {(user.can_update_access ||
                                user.can_reset_password ||
                                user.can_change_phone ||
                                user.can_update_status) && (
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
                                        {user.can_update_access && (
                                            <DropdownMenuItem
                                                data-test={`user-${user.id}-edit-access`}
                                                className={MENU_ITEM}
                                                onSelect={() =>
                                                    onEditAccess(user)
                                                }
                                            >
                                                Ubah role dan izin
                                            </DropdownMenuItem>
                                        )}
                                        {user.can_reset_password && (
                                            <DropdownMenuItem
                                                data-test={`user-${user.id}-reset`}
                                                className={MENU_ITEM}
                                                onSelect={() =>
                                                    onResetPassword(user)
                                                }
                                            >
                                                Reset password
                                            </DropdownMenuItem>
                                        )}
                                        {user.can_change_phone && (
                                            <DropdownMenuItem
                                                data-test={`user-${user.id}-change-phone`}
                                                className={MENU_ITEM}
                                                onSelect={() =>
                                                    onChangePhone(user)
                                                }
                                            >
                                                Ganti nomor HP
                                            </DropdownMenuItem>
                                        )}
                                        {user.can_update_status && (
                                            <>
                                                <DropdownMenuSeparator />
                                                <DropdownMenuItem
                                                    data-test={`user-${user.id}-toggle-status`}
                                                    className={MENU_ITEM}
                                                    onSelect={() =>
                                                        onToggleStatus(user)
                                                    }
                                                >
                                                    {user.account_status ===
                                                    'active'
                                                        ? 'Nonaktifkan'
                                                        : 'Aktifkan kembali'}
                                                </DropdownMenuItem>
                                            </>
                                        )}
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            )}
                        </td>
                    </tr>
                ))}
            </tbody>
        </table>
    );
}
