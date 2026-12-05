import { createContext, useContext } from 'react';
import type { SessionDoctor } from '@/components/sessions/session-options';

/** Data dan aksi halaman yang dibutuhkan sel tabel sesi; kolom tetap di module scope (D-265). */
export type SessionActions = {
    doctors: SessionDoctor[];
    onEdit: (id: number) => void;
};

const SessionActionsContext = createContext<SessionActions | null>(null);

export const SessionActionsProvider = SessionActionsContext.Provider;

export function useSessionActions(): SessionActions {
    const actions = useContext(SessionActionsContext);

    if (actions === null) {
        throw new Error(
            'useSessionActions harus dipakai di dalam SessionActionsProvider.',
        );
    }

    return actions;
}
