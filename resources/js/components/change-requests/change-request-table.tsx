import { CHANGE_REQUEST_STATUS_TONE } from '@/components/change-requests/change-request-options';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { Badge } from '@/components/ui/badge';
import { formatDateTimeWithZone } from '@/lib/format-date';

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';
const ROW =
    'grid min-h-16 cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-2 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';

/**
 * Tabel permintaan perubahan (design/06 §4, design/04 §7.1, teks D-177 b/c): pasien + "No. RM" baris 2, field (chip neutral
 * berlabel server, termasuk "Catatan internal"), pengaju, waktu (zona cabang), badge `ChangeRequestStatus`; baris Ditolak
 * menampilkan "Catatan penolakan: …" (asisten melihat alasan penolakan). Nama pasien = tombol pembuka sheet, klik baris juga
 * membukanya (pola D-174). Ponsel: daftar baris (pola delegation-request-table).
 */
export function ChangeRequestTable({
    changeRequests,
    onOpen,
}: {
    changeRequests: ChangeRequest[];
    onOpen: (id: number) => void;
}) {
    return (
        <table
            data-test="change-request-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Pasien</th>
                    <th className={HEAD}>Field</th>
                    <th className={HEAD}>Pengaju</th>
                    <th className={HEAD}>Waktu</th>
                    <th className={HEAD}>Status</th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {changeRequests.map((item) => (
                    <ChangeRequestRow
                        key={item.id}
                        changeRequest={item}
                        onOpen={onOpen}
                    />
                ))}
            </tbody>
        </table>
    );
}

function ChangeRequestRow({
    changeRequest,
    onOpen,
}: {
    changeRequest: ChangeRequest;
    onOpen: (id: number) => void;
}) {
    const id = changeRequest.id;
    const prefix = `change-request-${id}`;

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
                    aria-label={`Lihat permintaan ${changeRequest.patient_name}`}
                    className="min-h-11 rounded-sm text-left text-base font-semibold break-words outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:min-h-6 md:text-sm md:font-medium"
                    onClick={() => onOpen(id)}
                >
                    {changeRequest.patient_name}
                </button>
                <p className="text-sm text-muted-foreground tabular-nums">
                    No. RM{' '}
                    <span className="whitespace-nowrap">
                        {changeRequest.medical_record_number}
                    </span>
                </p>
                {changeRequest.status === 'rejected' &&
                    changeRequest.review_note !== null && (
                        <p
                            data-test={`${prefix}-review-note`}
                            className="mt-1 text-sm break-words text-muted-foreground"
                        >
                            Catatan penolakan: {changeRequest.review_note}
                        </p>
                    )}
            </td>
            <td
                data-test={`${prefix}-fields`}
                className={`col-span-2 col-start-1 row-start-2 min-w-0 ${CELL}`}
            >
                <ul className="flex flex-wrap gap-1.5">
                    {changeRequest.fields.map((field) => (
                        <li key={field.value} className="flex-none">
                            <Badge tone="neutral">{field.label}</Badge>
                        </li>
                    ))}
                </ul>
            </td>
            <td
                data-test={`${prefix}-requester`}
                className={`col-span-2 col-start-1 row-start-3 min-w-0 text-sm break-words text-muted-foreground ${CELL}`}
            >
                {changeRequest.requested_by_name}
            </td>
            <td
                data-test={`${prefix}-created`}
                className={`col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums ${CELL}`}
            >
                {formatDateTimeWithZone(
                    changeRequest.created_at,
                    changeRequest.branch_timezone,
                )}
            </td>
            <td
                data-test={`${prefix}-status`}
                className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
            >
                <Badge tone={CHANGE_REQUEST_STATUS_TONE[changeRequest.status]}>
                    {changeRequest.status_label}
                </Badge>
            </td>
        </tr>
    );
}
