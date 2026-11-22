import { TriangleAlert } from 'lucide-react';
import type { MouseEvent } from 'react';
import {
    canApprove,
    sessionPracticeText,
} from '@/components/appointments/approval-options';
import type { Approval } from '@/components/appointments/approval-options';
import { RowOpenButton } from '@/components/row-open-button';
import {
    appointmentStatusTone,
    formatSessionDate,
    formatSessionTime,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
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
        <Table data-test={testId}>
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Pasien</TableHead>
                    <TableHead>Sumber</TableHead>
                    <TableHead>Sesi</TableHead>
                    <TableHead>Diajukan</TableHead>
                    <TableHead>Status</TableHead>
                    <TableHead>
                        <span className="sr-only">Aksi</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {approvals.map((approval) => {
                    const { session, patient } = approval;
                    const zone = session.branch_timezone;

                    return (
                        <TableRow
                            key={approval.id}
                            data-test={`approval-${approval.id}`}
                            interactive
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
                            <TableCell className="col-start-1 row-start-1 min-w-0 md:w-1/4">
                                <RowOpenButton
                                    data-test={`view-approval-${approval.id}`}
                                    aria-label={`Lihat pendaftaran ${patient.name}`}
                                    onClick={() => onOpen(approval)}
                                >
                                    {patient.name}
                                </RowOpenButton>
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
                            </TableCell>
                            <TableCell className="col-start-1 row-start-2 self-center text-sm text-muted-foreground">
                                {approval.source_label}
                            </TableCell>
                            <TableCell className="col-span-2 col-start-1 min-w-0 text-sm">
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
                            </TableCell>
                            <TableCell className="col-span-2 col-start-1 text-sm text-muted-foreground tabular-nums">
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
                            </TableCell>
                            <TableCell className="col-start-2 row-start-1 text-right md:text-left">
                                <Badge
                                    tone={appointmentStatusTone(
                                        approval.status,
                                    )}
                                >
                                    {approval.status_label}
                                </Badge>
                            </TableCell>
                            <TableCell className="col-start-2 row-start-2 self-center text-right">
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
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );
}
