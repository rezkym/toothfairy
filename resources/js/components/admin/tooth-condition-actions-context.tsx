import { createContext, useContext } from 'react';

/** Aksi "Ubah" baris tabel kondisi gigi yang dimiliki halaman (sheet); kolom tetap di module scope (D-265). */
type ToothConditionActions = { onEdit: (id: number) => void };

const ToothConditionActionsContext =
    createContext<ToothConditionActions | null>(null);

export const ToothConditionActionsProvider =
    ToothConditionActionsContext.Provider;

export function useToothConditionActions(): ToothConditionActions {
    const actions = useContext(ToothConditionActionsContext);

    if (actions === null) {
        throw new Error(
            'useToothConditionActions harus dipakai di dalam ToothConditionActionsProvider.',
        );
    }

    return actions;
}
