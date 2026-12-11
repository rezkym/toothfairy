import type { MouseEvent, ReactNode } from 'react';
import { CHANGE_REQUEST_STATUS_TONE } from '@/components/change-requests/change-request-options';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { DataTable } from '@/components/data-table/data-table';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import { useDataTable } from '@/components/data-table/use-data-table';
import { ExpandableText } from '@/components/expandable-text';
import type { Paginated } from '@/components/paginated';
import { RowOpenButton } from '@/components/row-open-button';
import { Badge } from '@/components/ui/badge';
import { formatDateTimeWithZone } from '@/lib/format-date';
import { index } from '@/routes/staff/change-requests';

/** Klik di dalam tombol "Tampilkan selengkapnya" tidak boleh membuka detail lewat klik baris. */
function stopRowOpen(event: MouseEvent): void {
    event.stopPropagation();
}

function PatientCell({ changeRequest }: { changeRequest: ChangeRequest }) {
    return (
        <>
            {/* Membuka detail lewat klik baris (event naik dari tombol), sehingga keyboard dan mouse satu jalur. */}
            <RowOpenButton
                data-test={`view-change-request-${changeRequest.id}`}
                aria-label={`Lihat permintaan ${changeRequest.patient_name}`}
            >
                {changeRequest.patient_name}
            </RowOpenButton>
            <p className="text-sm text-muted-foreground tabular-nums">
                No. RM{' '}
                <span className="whitespace-nowrap">
                    {changeRequest.medical_record_number}
                </span>
            </p>
            {changeRequest.status === 'rejected' &&
                changeRequest.review_note !== null && (
                    <div
                        data-test={`change-request-${changeRequest.id}-review-note`}
                        className="mt-1 text-sm text-muted-foreground"
                        onClick={stopRowOpen}
                    >
                        <ExpandableText>
                            {`Catatan penolakan: ${changeRequest.review_note}`}
                        </ExpandableText>
                    </div>
                )}
        </>
    );
}

function FieldsCell({ changeRequest }: { changeRequest: ChangeRequest }) {
    return (
        <ul className="flex flex-wrap gap-1.5">
            {changeRequest.fields.map((field) => (
                <li key={field.value} className="flex-none">
                    <Badge tone="neutral">{field.label}</Badge>
                </li>
            ))}
        </ul>
    );
}

const columnHelper = createDataTableColumnHelper<ChangeRequest>();

// Kunci `id` kolom yang dapat diurutkan = whitelist `MedicalChangeRequestIndexRequest::listSort()` (D-265).
const COLUMNS = columnHelper.columns([
    columnHelper.accessor('patient_name', {
        id: 'patient',
        header: 'Pasien',
        enableSorting: true,
        cell: ({ row }) => <PatientCell changeRequest={row.original} />,
        meta: { cell: 'col-start-1 row-start-1 min-w-0' },
    }),
    columnHelper.display({
        id: 'fields',
        header: 'Field',
        cell: ({ row }) => <FieldsCell changeRequest={row.original} />,
        meta: {
            cell: 'col-span-2 col-start-1 row-start-2 min-w-0',
            testId: 'fields',
        },
    }),
    columnHelper.accessor('requested_by_name', {
        id: 'requester',
        header: 'Pengaju',
        enableSorting: true,
        meta: {
            cell: 'col-span-2 col-start-1 row-start-3 min-w-0 text-sm break-words text-muted-foreground',
            testId: 'requester',
        },
    }),
    columnHelper.accessor('created_at', {
        id: 'created',
        header: 'Waktu',
        enableSorting: true,
        cell: ({ row: { original: item } }) =>
            formatDateTimeWithZone(item.created_at, item.branch_timezone),
        meta: {
            cell: 'col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums',
            testId: 'created',
        },
    }),
    columnHelper.accessor('status', {
        id: 'status',
        header: 'Status',
        cell: ({ row: { original: item } }) => (
            <Badge tone={CHANGE_REQUEST_STATUS_TONE[item.status]}>
                {item.status_label}
            </Badge>
        ),
        meta: {
            cell: 'col-start-2 row-start-1 text-right md:text-left',
            testId: 'status',
        },
    }),
]);

/**
 * Tabel permintaan perubahan (D-265, domains/06-clinical-records/ui.md §2.5, design/04-components/04-data-table.md §Pemakaian dan fitur, teks D-177 b/c): pasien + "No. RM" baris 2, field
 * (chip neutral berlabel server), pengaju, waktu (zona cabang), badge `ChangeRequestStatus`; baris Ditolak menampilkan
 * "Catatan penolakan: …". Urut di server pada Pasien, Pengaju, dan Waktu. Nama pasien = tombol pembuka sheet dan klik
 * baris juga membukanya (pola D-174). Ponsel: daftar baris.
 */
export function ChangeRequestTable({
    changeRequests,
    onOpen,
    emptyState,
}: {
    changeRequests: Paginated<ChangeRequest>;
    onOpen: (id: number) => void;
    emptyState: ReactNode;
}) {
    const table = useDataTable({
        columns: COLUMNS,
        rows: changeRequests.data,
        paginator: changeRequests,
        getRowId: (item) => String(item.id),
        selectable: false,
        url: index().url,
    });

    return (
        <DataTable
            table={table}
            data-test="change-request-table"
            emptyState={emptyState}
            pagination={{
                label: 'Halaman daftar permintaan perubahan',
                testId: 'change-request-pagination',
            }}
            rowProps={(item) => ({
                'data-test': `change-request-${item.id}`,
                interactive: true,
                className: 'gap-y-2',
                onClick: () => onOpen(item.id),
            })}
        />
    );
}
