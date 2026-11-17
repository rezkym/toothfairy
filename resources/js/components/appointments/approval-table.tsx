import { TriangleAlert } from 'lucide-react';
import type { MouseEvent } from 'react';
import {
    canApprove,
    sessionPracticeText,
} from '@/components/appointments/approval-options';
import type { Approval } from '@/components/appointments/approval-options';
import {
    appointmentStatusTone,
    formatSessionDate,
    formatSessionTime,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatDateTimeWithZone } from '@/lib/format-date';

const CELL = 'md:table-cell md:h-12 md:px-2 md:py-3 md:align-middle lg:px-3';
const HEAD = 'h-10 px-2 text-left font-medium text-muted-foreground lg:px-3';
const ROW =
    'grid min-h-16 cursor-pointer grid-cols-[minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0';

/**
 * Tabel persetujuan (design/04 §7.1, design/06 §4, D-122 butir 5): Pasien (+ No. RM), Sumber, Sesi (tanggal + jam,
 * baris 2 dokter · cabang), Diajukan, Status, aksi "Setujui" outline sm. Ponsel: daftar dua baris (design/03 §6).
 * Klik baris atau nama pasien (tombol, untuk keyboard) membuka sheet detail.
 */
export function ApprovalTable({
    testId,
    approvals,
    processingId,
    onOpen,
    onApprove,
}: {
    testId: string;
    approvals: Approval[];
    processingId: number | null;
    onOpen: (approval: Approval) => void;
    onApprove: (approval: Approval) => void;
}) {
    return (
        <table data-test={testId} className="block w-full text-sm md:table">
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Pasien</th>
                    <th className={HEAD}>Sumber</th>
                    <th className={HEAD}>Sesi</th>
                    <th className={HEAD}>Diajukan</th>
                    <th className={HEAD}>Status</th>
                    <th className={HEAD}>
                        <span className="sr-only">Aksi</span>
                    </th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {approvals.map((approval) => {
                    const { session, patient } = approval;
                    const zone = session.branch_timezone;

                    return (
                        <tr
                            key={approval.id}
                            data-test={`approval-${approval.id}`}
                            className={ROW}
                            onClick={(event: MouseEvent) => {
                                // Klik tombol di dalam baris (nama/Setujui) diurus tombolnya sendiri.
                                if (
                                    !(event.target as HTMLElement).closest(
                                        'button',
                                    )
                                ) {
                                    onOpen(approval);
                                }
                            }}
                        >
                            <td
                                className={`col-start-1 row-start-1 min-w-0 md:w-1/4 ${CELL}`}
                            >
                                <button
                                    type="button"
                                    data-test={`view-approval-${approval.id}`}
                                    aria-label={`Lihat pendaftaran ${patient.name}`}
                                    className="rounded-sm text-left text-base font-semibold break-words outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid md:text-sm md:font-medium"
                                    onClick={() => onOpen(approval)}
                                >
                                    {patient.name}
                                </button>
                                <p className="text-sm whitespace-nowrap text-muted-foreground tabular-nums">
                                    {patient.medical_record_number}
                                </p>
                                {approval.original_ended !== null && (
                                    <p
                                        data-test={`approval-original-ended-${approval.id}`}
                                        className="mt-1 flex items-start gap-1.5 text-sm text-warning-foreground"
                                    >
                                        <TriangleAlert
                                            aria-hidden
                                            className="mt-0.5 size-4 shrink-0"
                                        />
                                        <span className="min-w-0 break-words">
                                            {approval.original_ended.note}
                                        </span>
                                    </p>
                                )}
                            </td>
                            <td
                                className={`col-start-1 row-start-2 self-center text-sm text-muted-foreground ${CELL}`}
                            >
                                {approval.source_label}
                            </td>
                            <td
                                className={`col-span-2 col-start-1 min-w-0 text-sm ${CELL}`}
                            >
                                <p className="flex flex-wrap gap-x-1 tabular-nums">
                                    <span className="whitespace-nowrap">
                                        {formatSessionDate(
                                            session.starts_at,
                                            zone,
                                        )}{' '}
                                        ·
                                    </span>
                                    <span className="whitespace-nowrap">
                                        {formatSessionTime(session)}
                                    </span>
                                </p>
                                <p className="break-words text-muted-foreground">
                                    {sessionPracticeText(session)}
                                </p>
                            </td>
                            <td
                                className={`col-span-2 col-start-1 text-sm text-muted-foreground tabular-nums ${CELL}`}
                            >
                                <span className="md:hidden">Diajukan </span>
                                {/* Tanggal dan jam tidak dipotong di tengah; di bawah desktop jam turun ke baris 2. */}
                                {formatDateTimeWithZone(
                                    approval.created_at,
                                    zone,
                                )
                                    .split(', ')
                                    .map((part, i, parts) => (
                                        <span
                                            key={part}
                                            className="whitespace-nowrap md:block lg:inline"
                                        >
                                            {i < parts.length - 1
                                                ? `${part}, `
                                                : part}
                                        </span>
                                    ))}
                            </td>
                            <td
                                className={`col-start-2 row-start-1 text-right md:text-left ${CELL}`}
                            >
                                <Badge
                                    tone={appointmentStatusTone(
                                        approval.status,
                                    )}
                                >
                                    {approval.status_label}
                                </Badge>
                            </td>
                            <td
                                className={`col-start-2 row-start-2 self-center text-right ${CELL}`}
                            >
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    aria-label={`Setujui pendaftaran ${patient.name}`}
                                    data-test={`approve-approval-${approval.id}`}
                                    disabled={
                                        !canApprove(session) ||
                                        processingId === approval.id
                                    }
                                    className="h-11 md:h-8"
                                    onClick={() => onApprove(approval)}
                                >
                                    Setujui
                                </Button>
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}
