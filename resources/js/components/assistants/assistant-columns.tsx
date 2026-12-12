import { ASSIGNMENT_TONE } from '@/components/assistants/assistant-options';
import type { Assistant } from '@/components/assistants/assistant-options';
import { AssistantRevokeCell } from '@/components/assistants/revoke-cells';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { Badge } from '@/components/ui/badge';
import { formatDateTime } from '@/lib/format-date';

const columnHelper = createDataTableColumnHelper<Assistant>();

/**
 * Kolom tabel asisten (domains/02-access-organization/ui.md §2.4, ACCESS-03; D-265). `id` kolom yang dapat diurutkan = kunci whitelist
 * `AssistantInviteIndexRequest::assistantListSort()`.
 */
export const assistantColumns = columnHelper.columns([
    columnHelper.accessor('name', {
        id: 'name',
        header: 'Nama',
        enableSorting: true,
        meta: {
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold break-words @table:text-sm @table:font-medium',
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
            <Badge tone={ASSIGNMENT_TONE[row.original.status]}>
                {row.original.status_label}
            </Badge>
        ),
        meta: {
            testId: 'status',
            cell: 'col-start-2 row-start-1 text-right @table:text-left',
        },
    }),
    columnHelper.accessor('created_at', {
        id: 'since',
        header: 'Sejak',
        enableSorting: true,
        cell: ({ row }) => (
            <>
                <span className="@table:hidden">Sejak: </span>
                {row.original.created_at === null
                    ? '—'
                    : formatDateTime(
                          row.original.created_at,
                          row.original.branch_timezone,
                      )}
            </>
        ),
        meta: {
            testId: 'since',
            cell: 'col-span-2 col-start-1 row-start-3 text-sm text-muted-foreground tabular-nums',
        },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <AssistantRevokeCell assistant={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-start-2 self-center text-right',
        },
    }),
]);
