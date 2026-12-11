import type { ColumnDef } from '@tanstack/react-table';
import {
    DelegationChipsCell,
    DelegationRevokeCell,
    ValidUntilCell,
} from '@/components/delegations/delegation-cells';
import {
    ACTIONS_META,
    BRANCH_META,
    FIELDS_META,
    NAME_META,
    STATUS_META,
    VALID_UNTIL_META,
} from '@/components/delegations/delegation-column-meta';
import { DELEGATION_STATUS_TONE } from '@/components/delegations/delegation-options';
import type {
    AssistantDelegation,
    Delegation,
} from '@/components/delegations/delegation-options';
import { createDataTableColumnHelper } from '@/components/data-table/data-table-features';
import type { DataTableFeatures } from '@/components/data-table/data-table-features';
import { Badge } from '@/components/ui/badge';

/**
 * Kolom setelah nama pada tabel delegasi dokter dan asisten (domains/06-clinical-records/ui.md §2.6, D-171, D-265). `id` kolom yang dapat diurutkan =
 * kunci whitelist `DelegationIndexRequest`.
 */
function delegationColumns<Row extends Delegation>(
    name: ColumnDef<DataTableFeatures, Row, string>,
    actions: ColumnDef<DataTableFeatures, Row>[] = [],
) {
    const columnHelper = createDataTableColumnHelper<Row>();

    return columnHelper.columns([
        name,
        columnHelper.display({
            id: 'fields',
            header: 'Field',
            cell: ({ row }) => (
                <DelegationChipsCell
                    fields={row.original.allowed_fields}
                    canManageVisibility={row.original.can_manage_visibility}
                />
            ),
            meta: FIELDS_META,
        }),
        columnHelper.accessor((row) => row.branch_name, {
            id: 'branch',
            header: 'Cabang',
            enableSorting: true,
            meta: BRANCH_META,
        }),
        columnHelper.accessor((row) => row.valid_until, {
            id: 'valid_until',
            header: 'Berlaku sampai',
            enableSorting: true,
            cell: ({ row }) => (
                <ValidUntilCell
                    value={row.original.valid_until}
                    timezone={row.original.branch_timezone}
                />
            ),
            meta: VALID_UNTIL_META,
        }),
        columnHelper.accessor((row) => row.status, {
            header: 'Status',
            cell: ({ row }) => (
                <Badge tone={DELEGATION_STATUS_TONE[row.original.status]}>
                    {row.original.status_label}
                </Badge>
            ),
            meta: STATUS_META,
        }),
        ...actions,
    ]);
}

const doctorHelper = createDataTableColumnHelper<Delegation>();
const assistantHelper = createDataTableColumnHelper<AssistantDelegation>();

export const doctorDelegationColumns = delegationColumns<Delegation>(
    doctorHelper.accessor('assistant_name', {
        id: 'assistant',
        header: 'Asisten',
        enableSorting: true,
        meta: NAME_META,
    }),
    [
        doctorHelper.display({
            id: 'actions',
            header: 'Aksi',
            cell: ({ row }) => (
                <DelegationRevokeCell delegation={row.original} />
            ),
            meta: ACTIONS_META,
        }),
    ],
);

export const assistantDelegationColumns =
    delegationColumns<AssistantDelegation>(
        assistantHelper.accessor('doctor_name', {
            id: 'doctor',
            header: 'Dokter',
            enableSorting: true,
            meta: NAME_META,
        }),
    );
