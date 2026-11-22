import {
    DELEGATION_REQUEST_STATUS_TONE,
    delegationChips,
} from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { ExpandableText } from '@/components/expandable-text';
import { Badge } from '@/components/ui/badge';
import { RowOpenButton } from '@/components/row-open-button';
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
 * Seksi "Permintaan" dokter (design/06 §4, design/04 §7.1, teks D-174): asisten, field diminta (chip neutral + chip izin
 * tampilan D-25), cabang, berlaku sampai (zona cabang), alasan (2 baris; utuh di sheet), badge `DelegationRequestStatus`.
 * Nama asisten = tombol pembuka sheet detail; klik baris juga membukanya (pola approval-table D-122). Tanpa Setujui per
 * baris: keputusan diambil di sheet setelah alasan dibaca. Ponsel: daftar baris (pola delegation-table D-171).
 */
export function DelegationRequestTable({
    requests,
    onOpen,
}: {
    requests: DelegationRequest[];
    onOpen: (id: number) => void;
}) {
    return (
        <Table data-test="delegation-request-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Asisten</TableHead>
                    <TableHead>Field</TableHead>
                    <TableHead>Cabang</TableHead>
                    <TableHead>Berlaku sampai</TableHead>
                    <TableHead>Alasan</TableHead>
                    <TableHead>Status</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {requests.map((request) => (
                    <DelegationRequestRow
                        key={request.id}
                        request={request}
                        onOpen={onOpen}
                    />
                ))}
            </TableBody>
        </Table>
    );
}

function DelegationRequestRow({
    request,
    onOpen,
}: {
    request: DelegationRequest;
    onOpen: (id: number) => void;
}) {
    const id = request.id;
    const prefix = `delegation-request-${id}`;
    const chips = delegationChips(
        request.requested_fields,
        request.can_manage_visibility,
    );

    return (
        <TableRow
            data-test={prefix}
            interactive
            className="gap-y-2"
            onClick={(event) => {
                // Klik tombol nama diurus tombolnya sendiri.
                if (!(event.target as HTMLElement).closest('button')) {
                    onOpen(id);
                }
            }}
        >
            <TableCell className="col-start-1 row-start-1 min-w-0">
                <RowOpenButton
                    data-test={`view-${prefix}`}
                    aria-label={`Lihat permintaan ${request.assistant_name}`}
                    onClick={() => onOpen(id)}
                >
                    {request.assistant_name}
                </RowOpenButton>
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
                data-test={`${prefix}-reason`}
                className="col-span-2 col-start-1 row-start-5 min-w-0 text-sm text-muted-foreground md:[&_button]:h-auto md:[&_button]:py-2 md:[&_button]:whitespace-normal"
            >
                <ExpandableText>{request.reason}</ExpandableText>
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
