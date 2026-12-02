import type { ColumnDef } from '@tanstack/react-table';
import {
    DelegationChipsCell,
    MyRequestDetailButton,
    MyRequestDoctorCell,
    RequestDetailButton,
    RequestOpenCell,
    ValidUntilCell,
} from '@/components/delegations/delegation-cells';
import {
    BRANCH_META,
    DETAIL_ONLY_META,
    FIELDS_META,
    OPEN_NAME_META,
    REASON_META,
    STATUS_META,
    VALID_UNTIL_META,
} from '@/components/delegations/delegation-column-meta';
import { DELEGATION_REQUEST_STATUS_TONE } from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import type { DataTableFeatures } from '@/components/data-table/data-table-features';
import { ExpandableText } from '@/components/expandable-text';
import { Badge } from '@/components/ui/badge';

const columnHelper = createDataTableColumnHelper<DelegationRequest>();

/**
 * Kolom permintaan delegasi dokter dan asisten (design/06 §4, D-174, D-265): sama kecuali kolom nama dan "Alasan" (hanya
 * dokter).
 * - Di bentuk tabel Field, Cabang, dan Alasan disembunyikan dan pindah ke "Detail" (D-332).
 * - `id` kolom yang dapat diurutkan = kunci whitelist `DelegationIndexRequest`.
 */
function requestColumns(
    name: ColumnDef<DataTableFeatures, DelegationRequest, string>,
    reason: ColumnDef<DataTableFeatures, DelegationRequest, string>[] = [],
    detail: ColumnDef<DataTableFeatures, DelegationRequest>,
) {
    return columnHelper.columns([
        name,
        columnHelper.display({
            id: 'fields',
            header: 'Field',
            cell: ({ row }) => (
                <DelegationChipsCell
                    fields={row.original.requested_fields}
                    canManageVisibility={row.original.can_manage_visibility}
                />
            ),
            meta: FIELDS_META,
        }),
        columnHelper.accessor('branch_name', {
            id: 'branch',
            header: 'Cabang',
            enableSorting: true,
            meta: BRANCH_META,
        }),
        columnHelper.accessor('requested_valid_until', {
            id: 'valid_until',
            header: 'Berlaku sampai',
            enableSorting: true,
            cell: ({ row }) => (
                <ValidUntilCell
                    value={row.original.requested_valid_until}
                    timezone={row.original.branch_timezone}
                />
            ),
            meta: VALID_UNTIL_META,
        }),
        ...reason,
        columnHelper.accessor('status', {
            header: 'Status',
            cell: ({ row }) => (
                <Badge
                    tone={DELEGATION_REQUEST_STATUS_TONE[row.original.status]}
                >
                    {row.original.status_label}
                </Badge>
            ),
            meta: STATUS_META,
        }),
        detail,
    ]);
}

export const doctorRequestColumns = requestColumns(
    columnHelper.accessor('assistant_name', {
        id: 'assistant',
        header: 'Asisten',
        enableSorting: true,
        cell: ({ row }) => <RequestOpenCell request={row.original} />,
        meta: OPEN_NAME_META,
    }),
    [
        columnHelper.accessor('reason', {
            header: 'Alasan',
            cell: ({ row }) => (
                <ExpandableText>{row.original.reason}</ExpandableText>
            ),
            meta: REASON_META,
        }),
    ],
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <RequestDetailButton request={row.original} />,
        meta: DETAIL_ONLY_META,
    }),
);

export const myRequestColumns = requestColumns(
    columnHelper.accessor('doctor_name', {
        id: 'doctor',
        header: 'Dokter',
        enableSorting: true,
        cell: ({ row }) => <MyRequestDoctorCell request={row.original} />,
        meta: OPEN_NAME_META,
    }),
    [],
    columnHelper.display({
        id: 'actions',
        header: 'Aksi',
        cell: ({ row }) => <MyRequestDetailButton request={row.original} />,
        meta: DETAIL_ONLY_META,
    }),
);
