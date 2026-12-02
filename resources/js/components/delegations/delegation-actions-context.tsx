import { createContext, useContext } from 'react';

/**
 * Aksi baris yang dimiliki halaman (dialog Cabut, sheet detail permintaan, dialog detail D-332); kolom tetap di module
 * scope (D-265). `OpenRequest` menerima pemicu kedua: `'detail'` = tombol "Detail" (fokus kembali ke tombol itu), tanpa
 * argumen = nama/baris.
 */
export type OpenRequestTrigger = 'detail';

const RevokeDelegationContext = createContext<((id: number) => void) | null>(
    null,
);
const OpenRequestContext = createContext<
    ((id: number, trigger?: OpenRequestTrigger) => void) | null
>(null);
const DelegationDetailContext = createContext<((id: number) => void) | null>(
    null,
);

export const RevokeDelegationProvider = RevokeDelegationContext.Provider;
export const OpenRequestProvider = OpenRequestContext.Provider;
export const DelegationDetailProvider = DelegationDetailContext.Provider;

export function useRevokeDelegation(): (id: number) => void {
    const onRevoke = useContext(RevokeDelegationContext);

    if (onRevoke === null) {
        throw new Error(
            'useRevokeDelegation harus dipakai di dalam RevokeDelegationProvider.',
        );
    }

    return onRevoke;
}

export function useOpenRequest(): (
    id: number,
    trigger?: OpenRequestTrigger,
) => void {
    const onOpen = useContext(OpenRequestContext);

    if (onOpen === null) {
        throw new Error(
            'useOpenRequest harus dipakai di dalam OpenRequestProvider.',
        );
    }

    return onOpen;
}

export function useDelegationDetail(): (id: number) => void {
    const onDetail = useContext(DelegationDetailContext);

    if (onDetail === null) {
        throw new Error(
            'useDelegationDetail harus dipakai di dalam DelegationDetailProvider.',
        );
    }

    return onDetail;
}
