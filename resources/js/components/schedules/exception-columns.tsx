import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { ExpandableText } from '@/components/expandable-text';
import {
    ExceptionEditCell,
    ScheduleBranchCell,
    ScheduleDoctorCell,
} from '@/components/schedules/schedule-cells';
import { formatExceptionDate } from '@/components/schedules/schedule-options';
import type { ScheduleException } from '@/components/schedules/schedule-options';

const columnHelper = createDataTableColumnHelper<ScheduleException>();

const DETAIL_CELL =
    'col-start-1 min-w-0 text-sm break-words text-muted-foreground';

const dateColumn = columnHelper.accessor('date', {
    id: 'date',
    header: 'Tanggal',
    cell: ({ row }) => formatExceptionDate(row.original.date),
    meta: {
        cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold break-words md:text-sm md:font-medium',
    },
});

const reasonColumn = columnHelper.accessor('reason', {
    id: 'reason',
    header: 'Alasan',
    cell: ({ row }) => (
        <ExpandableText>{row.original.reason ?? 'Tanpa alasan'}</ExpandableText>
    ),
    meta: { cell: DETAIL_CELL },
});

const branchColumn = columnHelper.display({
    id: 'branch',
    header: 'Cabang',
    cell: ({ row }) => <ScheduleBranchCell item={row.original} />,
    meta: { cell: DETAIL_CELL },
});

const doctorColumn = columnHelper.display({
    id: 'doctor',
    header: 'Dokter',
    cell: ({ row }) => <ScheduleDoctorCell item={row.original} />,
    meta: { cell: DETAIL_CELL },
});

const actionsColumn = columnHelper.display({
    id: 'actions',
    header: 'Aksi',
    cell: ({ row }) => <ExceptionEditCell exception={row.original} />,
    meta: {
        hideHeader: true,
        cell: 'col-start-2 row-span-3 row-start-1 self-center text-right',
    },
});

/**
 * Kolom tabel pengecualian jadwal (domains/03-schedule-sessions/ui.md §2, SCHED-04; D-265), diturunkan dari daftar baris lama: tanggal lengkap, alasan
 * ("Tampilkan selengkapnya" bila panjang, "Tanpa alasan" bila kosong), cabang, dokter (hanya bila lebih dari satu dokter), dan
 * "Ubah". Tanpa urut kolom. Dua susunan dengan referensi tetap (TanStack butuh kolom stabil).
 */
export const exceptionColumns = columnHelper.columns([
    dateColumn,
    reasonColumn,
    branchColumn,
    actionsColumn,
]);

export const exceptionColumnsWithDoctor = columnHelper.columns([
    dateColumn,
    reasonColumn,
    branchColumn,
    doctorColumn,
    actionsColumn,
]);
