import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import {
    exceptionColumns,
    exceptionColumnsWithDoctor,
} from '@/components/schedules/exception-columns';
import { ScheduleActionsProvider } from '@/components/schedules/schedule-context';
import { EXCEPTION_KEYS } from '@/components/schedules/schedule-options';
import type {
    ScheduleDoctor,
    ScheduleException,
} from '@/components/schedules/schedule-options';
import { index } from '@/routes/staff/schedules';

/**
 * Tabel pengecualian jadwal (domains/03-schedule-sessions/ui.md §2, SCHED-04; teks D-91; D-265): Data Table pengganti daftar baris lama, dengan tanggal
 * lengkap, alasan, cabang, dokter (hanya bila lebih dari satu dokter), dan "Ubah" per baris. Paginasi
 * `exceptions_page`/`exceptions_per_page`; urutan dari server (tanggal naik, id), tanpa urut kolom. Tanpa baris tabel tetap
 * tampil dan `emptyState` berada di satu baris yang menjangkau semua kolom (D-273).
 */
export function ExceptionTable({
    exceptions,
    doctors,
    emptyState,
    onEdit,
}: {
    exceptions: Paginated<ScheduleException>;
    doctors: ScheduleDoctor[];
    emptyState: ReactNode;
    onEdit: (id: number) => void;
}) {
    const table = useDataTable({
        columns:
            doctors.length > 1 ? exceptionColumnsWithDoctor : exceptionColumns,
        rows: exceptions.data,
        paginator: exceptions,
        getRowId: (exception) => String(exception.id),
        url: index().url,
        keys: EXCEPTION_KEYS,
        selectable: false,
    });

    return (
        <ScheduleActionsProvider value={{ doctors, onEdit }}>
            <DataTable
                table={table}
                data-test="exception-table"
                emptyState={emptyState}
                pagination={{
                    label: 'Halaman daftar pengecualian',
                    testId: 'exception-pagination',
                }}
                rowProps={(exception) => ({
                    'data-test': `exception-${exception.id}`,
                })}
            />
        </ScheduleActionsProvider>
    );
}
