import { createContext, useContext } from 'react';
import type { AdminUser } from '@/components/admin/user-options';

/** Aksi baris tabel pengguna yang dimiliki halaman (sheet dan dialog); kolom tetap di module scope (D-265). */
export type UserActions = {
    onEditAccess: (user: AdminUser) => void;
    onResetPassword: (user: AdminUser) => void;
    onToggleStatus: (user: AdminUser) => void;
    onChangePhone: (user: AdminUser) => void;
};

const UserActionsContext = createContext<UserActions | null>(null);

export const UserActionsProvider = UserActionsContext.Provider;

export function useUserActions(): UserActions {
    const actions = useContext(UserActionsContext);

    if (actions === null) {
        throw new Error(
            'useUserActions harus dipakai di dalam UserActionsProvider.',
        );
    }

    return actions;
}
