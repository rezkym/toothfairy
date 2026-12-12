import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import {
    SessionBranchCell,
    SessionDoctorCell,
    SessionEditCell,
    SessionStatusCell,
} from '@/components/sessions/session-cells';
import {
    filledText,
    formatSessionDate,
    formatSessionTime,
} from '@/components/sessions/session-options';
import type { Session } from '@/components/sessions/session-options';

const columnHelper = createDataTableColumnHelper<Session>();

const DETAIL_CELL =
    'col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground';

/**
 * Kolom tabel sesi (domains/03-schedule-sessions/ui.md §2, D-102; D-265). `id` kolom yang dapat diurutkan = kunci whitelist
 * `SessionIndexRequest::listSort()`.
 */
export const sessionColumns = columnHelper.columns([
    columnHelper.accessor('starts_at', {
        id: 'date',
        header: 'Tanggal',
        enableSorting: true,
        cell: ({ row }) =>
            formatSessionDate(
                row.original.starts_at,
                row.original.branch_timezone,
            ),
        meta: {
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium md:whitespace-nowrap',
        },
    }),
    columnHelper.display({
        id: 'time',
        header: 'Jam',
        cell: ({ row }) => formatSessionTime(row.original),
        meta: {
            cell: 'col-start-1 row-start-2 text-sm tabular-nums md:whitespace-nowrap',
        },
    }),
    columnHelper.accessor('doctor_id', {
        id: 'doctor',
        header: 'Dokter',
        enableSorting: true,
        cell: ({ row }) => <SessionDoctorCell session={row.original} />,
        meta: { cell: DETAIL_CELL },
    }),
    columnHelper.accessor('branch_id', {
        id: 'branch',
        header: 'Cabang',
        enableSorting: true,
        cell: ({ row }) => <SessionBranchCell session={row.original} />,
        meta: { cell: DETAIL_CELL },
    }),
    columnHelper.display({
        id: 'filled',
        header: 'Terisi',
        cell: ({ row }) => (
            <>
                <span className="text-muted-foreground md:hidden">
                    Terisi:{' '}
                </span>
                {filledText(row.original)}
            </>
        ),
        meta: {
            head: 'text-right',
            testId: 'filled',
            cell: 'col-span-2 col-start-1 text-sm tabular-nums md:text-right md:font-medium',
        },
    }),
    columnHelper.display({
        id: 'status',
        header: 'Status',
        cell: ({ row }) => <SessionStatusCell session={row.original} />,
        meta: { cell: 'col-start-2 row-start-1 text-right md:text-left' },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <SessionEditCell session={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-start-2 self-center text-right',
        },
    }),
]);
