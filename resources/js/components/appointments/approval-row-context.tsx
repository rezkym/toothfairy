import { createContext, useContext } from 'react';
import type { Approval } from '@/components/appointments/approval-options';

/**
 * Data dinamis halaman yang dibutuhkan sel persetujuan. Kolom Data Table ditulis di module scope (TanStack butuh referensi
 * stabil), jadi handler dan `processingId` dibaca sel lewat context ini, bukan lewat closure per render.
 */
export type ApprovalRowContextValue = {
    processingId: number | null;
    onOpen: (approval: Approval) => void;
    onApprove: (approval: Approval) => void;
};

export const ApprovalRowContext = createContext<ApprovalRowContextValue | null>(
    null,
);

export function useApprovalRow(): ApprovalRowContextValue {
    const value = useContext(ApprovalRowContext);

    if (value === null) {
        throw new Error('Sel persetujuan harus berada di dalam ApprovalTable.');
    }

    return value;
}
