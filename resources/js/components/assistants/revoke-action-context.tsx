import { createContext, useContext } from 'react';

/** Aksi baris tabel asisten dan undangan yang dimiliki halaman (dialog Cabut/Batalkan); kolom tetap di module scope (D-265). */
type RevokeAction = { onRevoke: (id: number) => void };

const RevokeActionContext = createContext<RevokeAction | null>(null);

export const RevokeActionProvider = RevokeActionContext.Provider;

export function useRevokeAction(): RevokeAction {
    const action = useContext(RevokeActionContext);

    if (action === null) {
        throw new Error(
            'useRevokeAction harus dipakai di dalam RevokeActionProvider.',
        );
    }

    return action;
}
