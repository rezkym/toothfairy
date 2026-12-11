import { INVITE_TONE } from '@/components/assistants/assistant-options';
import type { Invite } from '@/components/assistants/assistant-options';
import { InviteRevokeCell } from '@/components/assistants/revoke-cells';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { Badge } from '@/components/ui/badge';
import { formatDateTimeWithZone } from '@/lib/format-date';

const columnHelper = createDataTableColumnHelper<Invite>();

/**
 * Kolom tabel undangan (domains/02-access-organization/ui.md §2.4, ACCESS-03; D-249, D-265). `id` kolom yang dapat diurutkan = kunci whitelist
 * `AssistantInviteIndexRequest::inviteListSort()`.
 */
export const inviteColumns = columnHelper.columns([
    columnHelper.accessor('masked_code', {
        id: 'code',
        header: 'Kode',
        meta: {
            testId: 'code',
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold tracking-widest tabular-nums @table:text-sm @table:font-medium',
        },
    }),
    columnHelper.accessor('branch_name', {
        id: 'branch',
        header: 'Cabang',
        enableSorting: true,
        meta: {
            testId: 'branch',
            cell: 'col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground @table:text-foreground',
        },
    }),
    columnHelper.accessor('status', {
        header: 'Status',
        cell: ({ row }) => (
            <Badge tone={INVITE_TONE[row.original.status]}>
                {row.original.status_label}
            </Badge>
        ),
        meta: {
            testId: 'status',
            cell: 'col-start-2 row-start-1 text-right @table:text-left',
        },
    }),
    columnHelper.accessor('expires_at', {
        id: 'expires',
        header: 'Kedaluwarsa',
        enableSorting: true,
        cell: ({ row }) => (
            <>
                <span className="@table:hidden">Kedaluwarsa: </span>
                {formatDateTimeWithZone(
                    row.original.expires_at,
                    row.original.branch_timezone,
                )}
            </>
        ),
        meta: {
            testId: 'expires',
            cell: 'col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <InviteRevokeCell invite={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-start-2 self-center text-right',
        },
    }),
]);
