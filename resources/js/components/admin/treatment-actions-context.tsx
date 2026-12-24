import { createContext, useContext } from 'react';

type TreatmentActions = { onEdit: (id: number) => void };

const TreatmentActionsContext = createContext<TreatmentActions | null>(null);

export const TreatmentActionsProvider = TreatmentActionsContext.Provider;

export function useTreatmentActions(): TreatmentActions {
    const actions = useContext(TreatmentActionsContext);

    if (actions === null) {
        throw new Error('TreatmentActionsProvider tidak terpasang.');
    }

    return actions;
}
