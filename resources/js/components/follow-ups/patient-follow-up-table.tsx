import type { ReactNode } from 'react';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { ExpandableText } from '@/components/expandable-text';
import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { FollowUpStatusBadge } from '@/components/follow-ups/follow-up-status-badge';
import type { Paginated } from '@/components/paginated';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { formatLongCalendarDate } from '@/lib/format-date';
import { index } from '@/routes/patient/follow-ups';

const columnHelper = createDataTableColumnHelper<PatientFollowUp>();

function FollowUpPatientCell({ followUp }: { followUp: PatientFollowUp }) {
    const getInitials = useInitials();

    return (
        <div className="flex items-center gap-3">
            <Avatar className="size-10 shrink-0">
                <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                    {getInitials(followUp.patient_name)}
                </AvatarFallback>
            </Avatar>
            <span className="min-w-0 text-base font-semibold break-words md:text-sm md:font-medium">
                {followUp.patient_name}
            </span>
        </div>
    );
}

const DETAIL_CELL =
    'col-start-1 min-w-0 text-sm break-words text-muted-foreground';

/**
 * Kolom `patient/follow-ups/index` (domains/06-clinical-records/ui.md §2.7, MED-07; D-189, D-190 d, D-255, D-265), diturunkan dari baris lama: avatar
 * dan nama pasien (selalu disebut, design/05-ux-writing.md §17), "Kontrol {tanggal lengkap}" (tanggal lokal cabang tanpa konversi) atau
 * "Tanggal kontrol belum ditentukan", dokter, cabang, Saran kontrol utuh (kolom kosong bila tidak ada), dan status. Bukan
 * tautan: tidak ada route detail kontrol (D-189). Tanpa urut kolom.
 */
const followUpColumns = columnHelper.columns([
    columnHelper.accessor('patient_name', {
        id: 'patient',
        header: 'Pasien',
        cell: ({ row }) => <FollowUpPatientCell followUp={row.original} />,
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.accessor('due_on', {
        id: 'due_on',
        header: 'Kontrol',
        cell: ({ row }) =>
            row.original.due_on === null
                ? 'Tanggal kontrol belum ditentukan'
                : `Kontrol ${formatLongCalendarDate(row.original.due_on)}`,
        meta: {
            cell: 'col-start-1 row-start-2 min-w-0 text-sm tabular-nums break-words',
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
    columnHelper.accessor('note', {
        id: 'note',
        header: 'Saran kontrol',
        cell: ({ row }) =>
            row.original.note === null ? null : (
                <div className="whitespace-pre-line">
                    <ExpandableText>{row.original.note}</ExpandableText>
                </div>
            ),
        meta: { cell: `${DETAIL_CELL} col-span-2 row-start-5` },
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
        meta: {
            cell: 'col-start-2 row-start-1 self-start text-right md:text-left',
        },
    }),
]);

/**
 * Tabel `patient/follow-ups/index` (D-255, D-265): Data Table dengan paginasi bawaan TanStack (`per_page`, kunci `page`),
 * tanpa teks jumlah. Tanpa baris, tabel tetap tampil dan `emptyState` ada di dalamnya (D-273).
 */
export function PatientFollowUpTable({
    followUps,
    emptyState,
}: {
    followUps: Paginated<PatientFollowUp>;
    emptyState: ReactNode;
}) {
    const table = useDataTable({
        columns: followUpColumns,
        rows: followUps.data,
        paginator: followUps,
        getRowId: (followUp) => String(followUp.id),
        url: index().url,
        selectable: false,
    });

    return (
        <DataTable
            table={table}
            data-test="patient-follow-ups"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman jadwal kontrol',
                testId: 'patient-follow-ups-pagination',
            }}
            rowProps={(followUp) => ({
                'data-test': `patient-follow-up-${followUp.id}`,
            })}
        />
    );
}
