import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import type { StaffVisitHistoryItem } from '@/components/visits-history/patient-visit';
import { formatLongDate } from '@/lib/format-date';
import { show as showPatient } from '@/routes/staff/patients';
import { show } from '@/routes/staff/visits';

const columnHelper = createDataTableColumnHelper<StaffVisitHistoryItem>();

function visitDate(visit: StaffVisitHistoryItem): string {
    return formatLongDate(visit.started_at, visit.branch_timezone);
}

const DETAIL_CELL =
    'col-start-1 min-w-0 text-sm break-words text-muted-foreground';

/**
 * Kolom tab Kunjungan `staff/patients/show` dan kartu riwayat `staff/visits/show` (`StaffVisitHistoryList`) (domains/06-clinical-records/ui.md §2.8, D-191 e, D-255, D-265), diturunkan dari daftar baris lama:
 * tanggal lengkap menurut zona cabang kunjungan, dokter, cabang, dan "Lihat kunjungan" → `staff/visits/show`. Hanya
 * isi yang sudah tampil sebelumnya (tanpa isi klinis, D-128/D-132). Tanpa urut kolom.
 */
export const visitColumns = columnHelper.columns([
    columnHelper.display({
        id: 'date',
        header: 'Tanggal',
        cell: ({ row }) => visitDate(row.original),
        meta: {
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold tabular-nums md:text-sm md:font-medium',
        },
    }),
    columnHelper.accessor('doctor_name', {
        id: 'doctor',
        header: 'Dokter',
        meta: { cell: `${DETAIL_CELL} row-start-2` },
    }),
    columnHelper.accessor('branch_name', {
        id: 'branch',
        header: 'Cabang',
        meta: { cell: `${DETAIL_CELL} row-start-3` },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => (
            <Button asChild variant="outline" size="sm" className="h-11 md:h-8">
                <Link
                    href={show(row.original.id)}
                    aria-label={`Lihat kunjungan ${visitDate(row.original)}`}
                >
                    Lihat kunjungan
                </Link>
            </Button>
        ),
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-span-3 row-start-1 self-center text-right',
        },
    }),
]);

/**
 * Tab Kunjungan `staff/patients/show` (domains/06-clinical-records/ui.md §2.8, D-255, D-265): Data Table dengan paginasi bawaan TanStack
 * (`per_page`, kunci `page`) di bawah judul "Kunjungan" tanpa teks jumlah. Tanpa baris, tabel tetap tampil dan
 * `emptyState` ada di dalamnya (D-273).
 */
export function StaffVisitHistoryTable({
    patientId,
    visits,
    emptyState,
    withToolbar,
}: {
    patientId: number;
    visits: Paginated<StaffVisitHistoryItem>;
    emptyState: ReactNode;
    /**
     * Membungkus tabel dengan bar atas (kolom cari) DI DALAM `<section>`, sesudah judul: di ponsel urutan tampilan menjadi
     * judul → cari → tabel (D-392 S5). Tanpa ini hanya judul dan tabel.
     */
    withToolbar?: (dataTable: ReactNode) => ReactNode;
}) {
    const table = useDataTable({
        columns: visitColumns,
        rows: visits.data,
        paginator: visits,
        getRowId: (visit) => String(visit.id),
        url: showPatient(patientId).url,
        selectable: false,
    });

    const dataTable = (
        <DataTable
            table={table}
            data-test="patient-visit-history-table"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman kunjungan pasien',
                testId: 'patient-visit-history-pagination',
            }}
            rowProps={(visit) => ({
                'data-test': `patient-visit-history-${visit.id}`,
            })}
        />
    );

    return (
        <section
            data-test="patient-visit-history"
            aria-labelledby="patient-visit-history-title"
            className="space-y-3"
        >
            <h2
                id="patient-visit-history-title"
                className="text-base font-semibold"
            >
                Kunjungan
            </h2>
            {withToolbar === undefined ? dataTable : withToolbar(dataTable)}
        </section>
    );
}
