import {
    DELEGATION_REQUEST_STATUS_TONE,
    delegationChips,
} from '@/components/delegations/delegation-options';
import type { DelegationRequest } from '@/components/delegations/delegation-options';
import { Badge } from '@/components/ui/badge';
import { formatDateTimeWithZone } from '@/lib/format-date';

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const ROW =
    'grid min-h-16 grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2 border-b border-rule py-3 md:table-row md:py-0';

/**
 * Daftar permintaan delegasi milik asisten (design/06 §4: status, catatan penolakan; teks D-174): dokter, field (chip
 * neutral + chip izin tampilan D-25), cabang, berlaku sampai (zona cabang), badge `DelegationRequestStatus` (design/04 §5.2).
 * Permintaan Ditolak menampilkan "Catatan penolakan: …" di bawah nama dokter. Ponsel: daftar baris (pola delegation-table).
 */
export function MyDelegationRequestList({
    requests,
}: {
    requests: DelegationRequest[];
}) {
    return (
        <>
            <table
                data-test="my-delegation-request-table"
                className="block w-full text-sm md:table"
            >
                <thead className="sr-only md:not-sr-only md:table-header-group">
                    <tr className="md:table-row">
                        <th className={HEAD}>Dokter</th>
                        <th className={HEAD}>Field</th>
                        <th className={HEAD}>Cabang</th>
                        <th className={HEAD}>Berlaku sampai</th>
                        <th className={HEAD}>Status</th>
                    </tr>
                </thead>
                <tbody className="block md:table-row-group">
                    {requests.map((request) => (
                        <MyDelegationRequestRow
                            key={request.id}
                            request={request}
                        />
                    ))}
                </tbody>
            </table>
            {requests.length === 0 && (
                <p
                    data-test="my-delegation-request-empty"
                    className="text-sm text-muted-foreground"
                >
                    Belum ada permintaan delegasi.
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
        <tr data-test={prefix} className={ROW}>
            <td className={`col-start-1 row-start-1 min-w-0 ${CELL}`}>
                <p
                    data-test={`${prefix}-doctor`}
                    className="text-base font-semibold break-words md:text-sm md:font-medium"
                >
                    {request.doctor_name}
                </p>
                {request.status === 'rejected' &&
                    request.review_note !== null && (
                        <p
                            data-test={`${prefix}-review-note`}
                            className="mt-1 text-sm break-words whitespace-pre-wrap text-muted-foreground"
                        >
                            {`Catatan penolakan: ${request.review_note}`}
                        </p>
                    )}
            </td>
            <td
                data-test={`${prefix}-fields`}
                className={`col-span-2 col-start-1 row-start-3 min-w-0 ${CELL}`}
            >
                <ul className="flex flex-wrap gap-1.5">
                    {chips.map((label) => (
                        <li key={label} className="flex-none">
                            <Badge tone="neutral">{label}</Badge>
                        </li>
                    ))}
                </ul>
            </td>
            <td
                data-test={`${prefix}-branch`}
                className={`col-start-1 row-start-2 min-w-0 text-sm break-words text-muted-foreground md:text-foreground ${CELL}`}
            >
                {request.branch_name}
            </td>
            <td
                data-test={`${prefix}-valid-until`}
                className={`col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums ${CELL}`}
            >
                <span className="md:hidden">Berlaku sampai: </span>
                {formatDateTimeWithZone(
                    request.requested_valid_until,
                    request.branch_timezone,
                )}
            </td>
            <td
                data-test={`${prefix}-status`}
                className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
            >
                <Badge tone={DELEGATION_REQUEST_STATUS_TONE[request.status]}>
                    {request.status_label}
                </Badge>
            </td>
        </tr>
    );
}
