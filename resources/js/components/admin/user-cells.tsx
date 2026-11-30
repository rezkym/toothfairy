import { usePage } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { useUserActions } from '@/components/admin/user-actions-context';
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

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/** Role (chip) dan, untuk akun Admin, cabangnya [D-244 butir 1]. */
export function UserRolesCell({ user }: { user: AdminUser }) {
    return (
        <>
            {user.roles.length === 0 ? (
                <span className="text-muted-foreground">—</span>
            ) : (
                <ul className="flex flex-wrap justify-end gap-1.5 md:justify-start">
                    {user.roles.map((role) => (
                        <li key={role.name}>
                            <Badge tone="neutral">{role.label}</Badge>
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
                            <li key={branch.id} className="min-w-0">
                                <Badge
                                    tone="neutral"
                                    className="h-auto min-h-6 max-w-full rounded-lg py-0.5 text-left break-words whitespace-normal"
                                >
                                    {branch.name}
                                </Badge>
                            </li>
                        ))}
                    </ul>
                ))}
        </>
    );
}

export function UserStatusCell({ user }: { user: AdminUser }) {
    return (
        <Badge tone={user.account_status === 'active' ? 'success' : 'neutral'}>
            {user.account_status_label}
        </Badge>
    );
}

export function UserLastLoginCell({ user }: { user: AdminUser }) {
    const { clinicTimezone } = usePage().props;

    return (
        <>
            <span className="md:hidden">Login terakhir: </span>
            {user.last_login_at === null
                ? 'Belum pernah masuk'
                : formatDateTime(user.last_login_at, clinicTimezone)}
        </>
    );
}

/**
 * Menu "Menu {nama}" mengikuti empat flag server (D-220 1): "Ubah role dan izin", "Reset password", "Ganti nomor HP", lalu
 * "Nonaktifkan"/"Aktifkan kembali". Tombolnya hanya dirender bila salah satu flag true.
 */
export function UserMenuCell({ user }: { user: AdminUser }) {
    const { onEditAccess, onResetPassword, onToggleStatus, onChangePhone } =
        useUserActions();

    if (
        !user.can_update_access &&
        !user.can_reset_password &&
        !user.can_change_phone &&
        !user.can_update_status
    ) {
        return null;
    }

    return (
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
                    <EllipsisVertical aria-hidden className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {user.can_update_access && (
                    <DropdownMenuItem
                        data-test={`user-${user.id}-edit-access`}
                        className={MENU_ITEM}
                        onSelect={() => onEditAccess(user)}
                    >
                        Ubah role dan izin
                    </DropdownMenuItem>
                )}
                {user.can_reset_password && (
                    <DropdownMenuItem
                        data-test={`user-${user.id}-reset`}
                        className={MENU_ITEM}
                        onSelect={() => onResetPassword(user)}
                    >
                        Reset password
                    </DropdownMenuItem>
                )}
                {user.can_change_phone && (
                    <DropdownMenuItem
                        data-test={`user-${user.id}-change-phone`}
                        className={MENU_ITEM}
                        onSelect={() => onChangePhone(user)}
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
                            onSelect={() => onToggleStatus(user)}
                        >
                            {user.account_status === 'active'
                                ? 'Nonaktifkan'
                                : 'Aktifkan kembali'}
                        </DropdownMenuItem>
                    </>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
