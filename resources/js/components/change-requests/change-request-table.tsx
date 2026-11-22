import { CHANGE_REQUEST_STATUS_TONE } from '@/components/change-requests/change-request-options';
import type { ChangeRequest } from '@/components/change-requests/change-request-options';
import { ExpandableText } from '@/components/expandable-text';
import { RowOpenButton } from '@/components/row-open-button';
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
        <Table data-test="change-request-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Pasien</TableHead>
                    <TableHead>Field</TableHead>
                    <TableHead>Pengaju</TableHead>
                    <TableHead>Waktu</TableHead>
                    <TableHead>Status</TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {changeRequests.map((item) => (
                    <ChangeRequestRow
                        key={item.id}
                        changeRequest={item}
                        onOpen={onOpen}
                    />
                ))}
            </TableBody>
        </Table>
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
                    aria-label={`Lihat permintaan ${changeRequest.patient_name}`}
                    onClick={() => onOpen(id)}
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
                            data-test={`${prefix}-review-note`}
                            className="mt-1 text-sm text-muted-foreground"
                        >
                            <ExpandableText>
                                {`Catatan penolakan: ${changeRequest.review_note}`}
                            </ExpandableText>
                        </div>
                    )}
            </TableCell>
            <TableCell
                data-test={`${prefix}-fields`}
                className="col-span-2 col-start-1 row-start-2 min-w-0"
            >
                <ul className="flex flex-wrap gap-1.5">
                    {changeRequest.fields.map((field) => (
                        <li key={field.value} className="flex-none">
                            <Badge tone="neutral">{field.label}</Badge>
                        </li>
                    ))}
                </ul>
            </TableCell>
            <TableCell
                data-test={`${prefix}-requester`}
                className="col-span-2 col-start-1 row-start-3 min-w-0 text-sm break-words text-muted-foreground"
            >
                {changeRequest.requested_by_name}
            </TableCell>
            <TableCell
                data-test={`${prefix}-created`}
                className="col-span-2 col-start-1 row-start-4 text-sm text-muted-foreground tabular-nums"
            >
                {formatDateTimeWithZone(
                    changeRequest.created_at,
                    changeRequest.branch_timezone,
                )}
            </TableCell>
            <TableCell
                data-test={`${prefix}-status`}
                className="col-start-2 row-start-1 text-right md:text-left"
            >
                <Badge tone={CHANGE_REQUEST_STATUS_TONE[changeRequest.status]}>
                    {changeRequest.status_label}
                </Badge>
            </TableCell>
        </TableRow>
    );
}
