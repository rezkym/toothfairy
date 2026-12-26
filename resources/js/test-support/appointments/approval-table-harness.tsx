import type { ComponentProps } from 'react';
import type { Approval } from '@/components/appointments/approval-options';
import {
    ApprovalTable,
    useApprovalTable,
} from '@/components/appointments/approval-table';

/** Pembungkus test: halaman membuat model tabel lewat `useApprovalTable`, test cukup memberi baris. */
export function ApprovalTableHarness({
    approvals,
    ...props
}: Omit<ComponentProps<typeof ApprovalTable>, 'table'> & {
    approvals: Approval[];
}) {
    const table = useApprovalTable(approvals);

    return <ApprovalTable table={table} {...props} />;
}
