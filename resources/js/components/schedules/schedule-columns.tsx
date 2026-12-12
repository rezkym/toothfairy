import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import {
    ScheduleBranchCell,
    ScheduleDoctorCell,
    ScheduleEditCell,
    ScheduleTimeCell,
} from '@/components/schedules/schedule-cells';
import { DAY_NAMES } from '@/components/schedules/schedule-options';
import type { PracticeSchedule } from '@/components/schedules/schedule-options';
import { Badge } from '@/components/ui/badge';

const columnHelper = createDataTableColumnHelper<PracticeSchedule>();

const DETAIL_CELL =
    'col-span-2 col-start-1 min-w-0 text-sm break-words text-muted-foreground';

const dayColumn = columnHelper.accessor('day_of_week', {
    id: 'day',
    header: 'Hari',
    cell: ({ row }) => DAY_NAMES[row.original.day_of_week],
    meta: {
        cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold md:text-sm md:font-medium',
    },
});

const timeColumn = columnHelper.display({
    id: 'time',
    header: 'Jam',
    cell: ({ row }) => <ScheduleTimeCell schedule={row.original} />,
    meta: { cell: 'col-start-1 row-start-2 text-sm tabular-nums' },
});

const durationColumn = columnHelper.accessor('session_duration_minutes', {
    id: 'duration',
    header: 'Durasi sesi',
    cell: ({ row }) => (
        <>
            <span className="md:hidden">Durasi sesi: </span>
            {`${row.original.session_duration_minutes} menit`}
        </>
    ),
    meta: {
        cell: 'col-span-2 col-start-1 text-sm text-muted-foreground tabular-nums',
    },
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

const capacityColumn = columnHelper.accessor('default_capacity', {
    id: 'capacity',
    header: 'Kuota default',
    cell: ({ row }) => (
        <>
            <span className="text-muted-foreground md:hidden">
                Kuota default:{' '}
            </span>
            {row.original.default_capacity}
        </>
    ),
    meta: {
        head: 'text-right',
        testId: 'capacity',
        cell: 'col-span-2 col-start-1 text-sm tabular-nums md:text-right md:font-medium',
    },
});

const statusColumn = columnHelper.accessor('is_active', {
    id: 'status',
    header: 'Status',
    cell: ({ row }) => (
        <Badge tone={row.original.is_active ? 'success' : 'neutral'}>
            {row.original.is_active ? 'Aktif' : 'Nonaktif'}
        </Badge>
    ),
    meta: { cell: 'col-start-2 row-start-1 text-right md:text-left' },
});

const actionsColumn = columnHelper.display({
    id: 'actions',
    header: 'Aksi',
    cell: ({ row }) => <ScheduleEditCell schedule={row.original} />,
    meta: {
        hideHeader: true,
        cell: 'col-start-2 row-start-2 self-center text-right',
    },
});

/**
 * Kolom tabel jadwal rutin (domains/03-schedule-sessions/ui.md §2, SCHED-03; D-265). Tanpa urut kolom. Dua susunan dengan referensi tetap (TanStack
 * butuh kolom stabil): kolom Dokter hanya tampil bila pemirsa punya lebih dari satu dokter.
 */
export const scheduleColumns = columnHelper.columns([
    dayColumn,
    timeColumn,
    durationColumn,
    branchColumn,
    capacityColumn,
    statusColumn,
    actionsColumn,
]);

export const scheduleColumnsWithDoctor = columnHelper.columns([
    dayColumn,
    timeColumn,
    durationColumn,
    branchColumn,
    doctorColumn,
    capacityColumn,
    statusColumn,
    actionsColumn,
]);
