import { Link, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { ExpandableText } from '@/components/expandable-text';
import type { StaffPatientFollowUp } from '@/components/follow-ups/follow-up';
import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';
import type { Paginated } from '@/components/paginated';
import { Button } from '@/components/ui/button';
import { formatLongCalendarDate, formatLongDate } from '@/lib/format-date';
import { show as showPatient } from '@/routes/staff/patients';
import { show } from '@/routes/staff/visits';

const columnHelper = createDataTableColumnHelper<StaffPatientFollowUp>();

const DETAIL_CELL =
    'col-start-1 min-w-0 text-sm break-words text-muted-foreground';

function FollowUpVisitCell({ followUp }: { followUp: StaffPatientFollowUp }) {
    const { clinicTimezone } = usePage().props;

    return `Kunjungan ${formatLongDate(followUp.visit_started_at, clinicTimezone)} · ${followUp.doctor_name}`;
}

function FollowUpActionCell({ followUp }: { followUp: StaffPatientFollowUp }) {
    const { clinicTimezone } = usePage().props;

    return (
        <Button asChild variant="outline" size="sm" className="h-11 md:h-8">
            <Link
                href={show(followUp.visit_id, { query: { tab: 'follow-ups' } })}
                aria-label={`Lihat kunjungan ${formatLongDate(followUp.visit_started_at, clinicTimezone)}`}
                data-test={`follow-up-visit-${followUp.id}`}
            >
                Lihat kunjungan
            </Link>
        </Button>
    );
}

/**
 * Kolom tab Kontrol `staff/patients/show` (domains/06-clinical-records/ui.md §2.8, MED-07; D-189, D-190 d, D-255, D-265), diturunkan dari daftar baris
 * lama: tanggal kontrol lengkap ("Tanpa tanggal kontrol" bila kosong), status, Saran kontrol utuh ("—" bila kosong), kunjungan
 * asal dan dokternya, "Lihat kunjungan" ke tab Kontrol kunjungan. Hanya-baca dari halaman pasien (aksi ubah ada di
 * `staff/visits/show`); tanpa urut kolom.
 */
const followUpColumns = columnHelper.columns([
    columnHelper.accessor('due_on', {
        id: 'due_on',
        header: 'Tanggal kontrol',
        cell: ({ row }) =>
            row.original.due_on === null
                ? 'Tanpa tanggal kontrol'
                : formatLongCalendarDate(row.original.due_on),
        meta: {
            cell: 'col-start-1 row-start-1 min-w-0 text-base font-semibold break-words tabular-nums md:text-sm md:font-medium',
        },
    }),
    columnHelper.accessor('status', {
        id: 'status',
        header: 'Status',
        cell: ({ row }) => (
            <FollowUpStatusBadge
                status={row.original.status}
                statusLabel={row.original.status_label}
            />
        ),
        meta: { cell: 'col-start-2 row-start-1 text-right md:text-left' },
    }),
    columnHelper.accessor('note', {
        id: 'note',
        header: 'Saran kontrol',
        cell: ({ row }) => (
            <div className="whitespace-pre-line">
                <ExpandableText>{row.original.note ?? '—'}</ExpandableText>
            </div>
        ),
        meta: {
            cell: `${DETAIL_CELL} col-span-2 row-start-2 md:w-1/4 md:min-w-40`,
        },
    }),
    columnHelper.display({
        id: 'visit',
        header: 'Kunjungan',
        cell: ({ row }) => <FollowUpVisitCell followUp={row.original} />,
        meta: { cell: `${DETAIL_CELL} col-span-2 row-start-3` },
    }),
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <FollowUpActionCell followUp={row.original} />,
        meta: {
            hideHeader: true,
            cell: 'col-span-2 col-start-1 row-start-4 md:col-span-1',
        },
    }),
]);

/**
 * Tab Kontrol `staff/patients/show` (D-255, D-265): Data Table dengan paginasi bawaan TanStack (`per_page`, kunci `page`) di
 * bawah judul "Jadwal kontrol" tanpa teks jumlah. Tanpa baris, tabel tetap tampil dan `emptyState` ada di dalamnya (D-273).
 */
export function StaffPatientFollowUpTable({
    patientId,
    followUps,
    emptyState,
    withToolbar,
}: {
    patientId: number;
    followUps: Paginated<StaffPatientFollowUp>;
    emptyState: ReactNode;
    /**
     * Membungkus tabel dengan bar atas (kolom cari) DI DALAM `<section>`, sesudah judul: di ponsel urutan tampilan menjadi
     * judul → cari → tabel (D-392 S5). Tanpa ini hanya judul dan tabel.
     */
    withToolbar?: (dataTable: ReactNode) => ReactNode;
}) {
    const table = useDataTable({
        columns: followUpColumns,
        rows: followUps.data,
        paginator: followUps,
        getRowId: (followUp) => String(followUp.id),
        url: showPatient(patientId).url,
        selectable: false,
    });

    const dataTable = (
        <DataTable
            table={table}
            data-test="staff-follow-up-table"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman jadwal kontrol pasien',
                testId: 'staff-follow-up-pagination',
            }}
            rowProps={(followUp) => ({
                'data-test': `staff-follow-up-${followUp.id}`,
            })}
        />
    );

    return (
        <section
            data-test="staff-follow-up-list"
            aria-labelledby="staff-follow-up-list-title"
            className="space-y-3"
        >
            <h2
                id="staff-follow-up-list-title"
                className="text-base font-semibold"
            >
                Jadwal kontrol
            </h2>
            {withToolbar === undefined ? dataTable : withToolbar(dataTable)}
        </section>
    );
}
