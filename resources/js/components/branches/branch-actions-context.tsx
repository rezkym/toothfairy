import { createContext, useContext } from 'react';

/** Aksi "Ubah" dan "Jam buka" baris tabel cabang yang dimiliki halaman (sheet); kolom tetap di module scope (D-265, D-621). */
type BranchActions = {
    onEdit: (id: number) => void;
    onOpeningHours: (id: number) => void;
};

const BranchActionsContext = createContext<BranchActions | null>(null);

export const BranchActionsProvider = BranchActionsContext.Provider;

export function useBranchActions(): BranchActions {
    const actions = useContext(BranchActionsContext);

    if (actions === null) {
        throw new Error(
            'useBranchActions harus dipakai di dalam BranchActionsProvider.',
        );
    }

    return actions;
}
