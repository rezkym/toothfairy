import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { ScheduleActionsProvider } from '@/components/schedules/schedule-context';
import {
    scheduleColumns,
    scheduleColumnsWithDoctor,
} from '@/components/schedules/schedule-columns';
import { SCHEDULE_KEYS } from '@/components/schedules/schedule-options';
import type {
    PracticeSchedule,
    ScheduleDoctor,
} from '@/components/schedules/schedule-options';
import { index } from '@/routes/staff/schedules';

/**
 * Tabel jadwal rutin (domains/03-schedule-sessions/ui.md §2, SCHED-03; teks D-91; D-265): Data Table dengan hari, jam, durasi sesi, cabang, dokter
 * (hanya bila lebih dari satu dokter), kuota default (rata kanan), badge status, dan "Ubah" per baris. Paginasi
 * `schedules_page`/`schedules_per_page`; urutan dari server (hari, jam mulai, id), tanpa urut kolom. Ponsel: daftar dua baris
 * (design/03-layout-navigation.md §6). Tanpa baris tabel tetap tampil dan `emptyState` berada di satu baris yang menjangkau semua kolom (D-273).
 */
export function ScheduleTable({
    schedules,
    doctors,
    emptyState,
    onEdit,
}: {
    schedules: Paginated<PracticeSchedule>;
    doctors: ScheduleDoctor[];
    emptyState: ReactNode;
    onEdit: (id: number) => void;
}) {
    const table = useDataTable({
        columns:
            doctors.length > 1 ? scheduleColumnsWithDoctor : scheduleColumns,
        rows: schedules.data,
        paginator: schedules,
        getRowId: (schedule) => String(schedule.id),
        url: index().url,
        keys: SCHEDULE_KEYS,
        selectable: false,
    });

    return (
        <ScheduleActionsProvider value={{ doctors, onEdit }}>
            <DataTable
                table={table}
                data-test="schedule-table"
                emptyState={emptyState}
                pagination={{
                    label: 'Halaman daftar jadwal rutin',
                    testId: 'schedule-pagination',
                }}
                rowProps={(schedule) => ({
                    'data-test': `schedule-${schedule.id}`,
                })}
            />
        </ScheduleActionsProvider>
    );
}
