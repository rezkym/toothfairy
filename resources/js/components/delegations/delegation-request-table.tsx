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
    'grid min-h-16 cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';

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
        <table
            data-test="delegation-request-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Asisten</th>
                    <th className={HEAD}>Field</th>
                    <th className={HEAD}>Cabang</th>
                    <th className={HEAD}>Berlaku sampai</th>
                    <th className={HEAD}>Alasan</th>
                    <th className={HEAD}>Status</th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {requests.map((request) => (
                    <DelegationRequestRow
                        key={request.id}
                        request={request}
                        onOpen={onOpen}
                    />
                ))}
            </tbody>
        </table>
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
        <tr
            data-test={prefix}
            className={ROW}
            onClick={(event) => {
                // Klik tombol nama diurus tombolnya sendiri.
                if (!(event.target as HTMLElement).closest('button')) {
                    onOpen(id);
                }
            }}
        >
            <td className={`col-start-1 row-start-1 min-w-0 ${CELL}`}>
                <button
                    type="button"
                    data-test={`view-${prefix}`}
                    aria-label={`Lihat permintaan ${request.assistant_name}`}
                    className="min-h-11 rounded-sm text-left text-base font-semibold break-words outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:min-h-6 md:text-sm md:font-medium"
                    onClick={() => onOpen(id)}
                >
                    {request.assistant_name}
                </button>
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
                className={`col-span-2 col-start-1 row-start-5 min-w-0 text-sm text-muted-foreground ${CELL}`}
            >
                <p
                    data-test={`${prefix}-reason`}
                    className="line-clamp-2 break-words"
                >
                    {request.reason}
                </p>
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
