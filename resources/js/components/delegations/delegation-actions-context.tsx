import { createContext, useContext } from 'react';

/** Aksi baris yang dimiliki halaman (dialog Cabut, sheet detail permintaan); kolom tetap di module scope (D-265). */
const RevokeDelegationContext = createContext<((id: number) => void) | null>(
    null,
);
const OpenRequestContext = createContext<((id: number) => void) | null>(null);

export const RevokeDelegationProvider = RevokeDelegationContext.Provider;
export const OpenRequestProvider = OpenRequestContext.Provider;

export function useRevokeDelegation(): (id: number) => void {
    const onRevoke = useContext(RevokeDelegationContext);

    if (onRevoke === null) {
        throw new Error(
            'useRevokeDelegation harus dipakai di dalam RevokeDelegationProvider.',
        );
    }

    return onRevoke;
}

export function useOpenRequest(): (id: number) => void {
    const onOpen = useContext(OpenRequestContext);

    if (onOpen === null) {
        throw new Error(
            'useOpenRequest harus dipakai di dalam OpenRequestProvider.',
        );
    }

    return onOpen;
}
