import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import type { Paginated } from '@/components/paginated';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import type { PatientVisitListItem } from '@/components/visits-history/patient-visit';
import { useInitials } from '@/hooks/use-initials';
import { formatLongDate } from '@/lib/format-date';
import { index, show } from '@/routes/patient/visits';

const columnHelper = createDataTableColumnHelper<PatientVisitListItem>();

function visitDate(visit: PatientVisitListItem): string {
    return formatLongDate(visit.started_at, visit.branch_timezone);
}

function VisitPatientCell({ visit }: { visit: PatientVisitListItem }) {
    const getInitials = useInitials();

    return (
        <div className="flex items-center gap-3">
            <Avatar className="size-10 shrink-0">
                <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                    {getInitials(visit.patient_name)}
                </AvatarFallback>
            </Avatar>
            <span className="min-w-0 text-base font-semibold break-words md:text-sm md:font-medium">
                {visit.patient_name}
            </span>
        </div>
    );
}

const DETAIL_CELL =
    'col-start-1 min-w-0 text-sm break-words text-muted-foreground';

/**
 * Kolom `patient/visits/index` (domains/06-clinical-records/ui.md §2.7, MED-11; D-191 a, D-192 f, D-255, D-265), diturunkan dari daftar baris lama:
 * avatar inisial dan nama pasien (selalu disebut, 04-security-privacy.md §Privasi (di layar)), tanggal lengkap zona cabang, dokter, cabang, dan
 * "Lihat kunjungan" → `patient/visits/show`. Hanya isi yang sudah tampil sebelumnya. Tanpa urut kolom.
 */
const visitColumns = columnHelper.columns([
    columnHelper.accessor('patient_name', {
        id: 'patient',
        header: 'Pasien',
        cell: ({ row }) => <VisitPatientCell visit={row.original} />,
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.display({
        id: 'date',
        header: 'Tanggal',
        cell: ({ row }) => visitDate(row.original),
        meta: {
            cell: 'col-start-1 row-start-2 min-w-0 text-sm tabular-nums md:whitespace-normal',
        },
    }),
    columnHelper.accessor('doctor_name', {
        id: 'doctor',
        header: 'Dokter',
        meta: { cell: `${DETAIL_CELL} row-start-3` },
    }),
    columnHelper.accessor('branch_name', {
        id: 'branch',
        header: 'Cabang',
        meta: { cell: `${DETAIL_CELL} row-start-4` },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => (
            <Button asChild variant="outline" size="sm" className="h-11 md:h-8">
                <Link
                    href={show(row.original.id)}
                    aria-label={`Lihat kunjungan ${row.original.patient_name} ${visitDate(row.original)}`}
                >
                    Lihat kunjungan
                </Link>
            </Button>
        ),
        meta: {
            hideHeader: true,
            cell: 'col-start-2 row-span-4 row-start-1 self-center text-right',
        },
    }),
]);

/**
 * Tabel `patient/visits/index` (D-255, D-265): Data Table dengan paginasi bawaan TanStack (`per_page`, kunci `page`), tanpa
 * teks jumlah. Filter anggota keluarga (`?patient=`) dan kata cari dibaca dari URL dan terbawa. Tanpa baris, tabel tetap
 * tampil dan `emptyState` ada di dalamnya (D-273).
 */
export function PatientVisitTable({
    visits,
    emptyState,
}: {
    visits: Paginated<PatientVisitListItem>;
    emptyState: ReactNode;
}) {
    const table = useDataTable({
        columns: visitColumns,
        rows: visits.data,
        paginator: visits,
        getRowId: (visit) => String(visit.id),
        url: index().url,
        selectable: false,
    });

    return (
        <DataTable
            table={table}
            data-test="patient-visits"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman riwayat kunjungan',
                testId: 'patient-visits-pagination',
            }}
            rowProps={(visit) => ({ 'data-test': `patient-visit-${visit.id}` })}
        />
    );
}
