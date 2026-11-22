import {
    DELEGATION_REQUEST_STATUS_TONE,
    delegationChips,
} from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { ExpandableText } from '@/components/expandable-text';
import { Badge } from '@/components/ui/badge';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTimeWithZone } from '@/lib/format-date';

/**
 * Daftar permintaan delegasi milik asisten (design/06 §4: status, catatan penolakan; teks D-174): dokter, field (chip
 * neutral + chip izin tampilan D-25), cabang, berlaku sampai (zona cabang), badge `DelegationRequestStatus` (design/04 §5.2).
 * Permintaan Ditolak menampilkan "Catatan penolakan: …" di bawah nama dokter. Ponsel: daftar baris (pola delegation-table).
 */
export function MyDelegationRequestList({
    requests,
    isFiltered = false,
}: {
    requests: DelegationRequest[];
    isFiltered?: boolean;
}) {
    return (
        <>
            <Table data-test="my-delegation-request-table">
                <TableHeader>
                    <TableRow variant="head">
                        <TableHead>Dokter</TableHead>
                        <TableHead>Field</TableHead>
                        <TableHead>Cabang</TableHead>
                        <TableHead>Berlaku sampai</TableHead>
                        <TableHead>Status</TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {requests.map((request) => (
                        <MyDelegationRequestRow
                            key={request.id}
                            request={request}
                        />
                    ))}
                </TableBody>
            </Table>
            {requests.length === 0 && (
                <p
                    data-test="my-delegation-request-empty"
                    className="text-sm text-muted-foreground"
                >
                    {isFiltered
                        ? 'Tidak ada permintaan yang cocok. Periksa kata kunci.'
                        : 'Belum ada permintaan delegasi.'}
                </p>
            )}
        </>
    );
}

function MyDelegationRequestRow({ request }: { request: DelegationRequest }) {
    const prefix = `my-delegation-request-${request.id}`;
    const chips = delegationChips(
        request.requested_fields,
        request.can_manage_visibility,
    );

    return (
        <TableRow data-test={prefix} className="gap-y-2">
            <TableCell className="col-start-1 row-start-1 min-w-0">
                <p
                    data-test={`${prefix}-doctor`}
                    className="text-base font-semibold break-words md:text-sm md:font-medium"
                >
                    {request.doctor_name}
                </p>
                {request.status === 'rejected' &&
                    request.review_note !== null && (
                        <div
                            data-test={`${prefix}-review-note`}
                            className="mt-1 text-sm text-muted-foreground"
                        >
                            <ExpandableText>
                                {`Catatan penolakan: ${request.review_note}`}
                            </ExpandableText>
                        </div>
                    )}
            </TableCell>
            <TableCell
                data-test={`${prefix}-fields`}
                className="col-span-2 col-start-1 row-start-3 min-w-0"
            >
                <ul className="flex flex-wrap gap-1.5">
                    {chips.map((label) => (
                        <li key={label} className="flex-none">
                            <Badge tone="neutral">{label}</Badge>
                        </li>
                    ))}
                </ul>
            </TableCell>
            <TableCell
                data-test={`${prefix}-branch`}
                className="col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground"
            >
                {request.branch_name}
            </TableCell>
            <TableCell
                data-test={`${prefix}-valid-until`}
                className="col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums"
            >
                <span className="md:hidden">Berlaku sampai: </span>
                {formatDateTimeWithZone(
                    request.requested_valid_until,
                    request.branch_timezone,
                )}
            </TableCell>
            <TableCell
                data-test={`${prefix}-status`}
                className="col-start-2 row-start-1 text-right md:text-left"
            >
                <Badge tone={DELEGATION_REQUEST_STATUS_TONE[request.status]}>
                    {request.status_label}
                </Badge>
            </TableCell>
        </TableRow>
    );
}
