import { usePage } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { formatDateTime } from '@/lib/format-date';

/**
 * Tabel audit log `admin/audit-log` (design/06 §5, D-219 a): Waktu (zona klinik, design/07 §3), Pengguna ("Tanpa pengguna
 * (tamu)" bila `causer` null), Aksi (`action_label` + subline `log_label`), Objek ("{type_label} #{id}" atau "—") dan tombol
 * ghost "Detail" (pemicu keyboard sheet; klik baris di luar tombol juga membuka, pola `ApprovalTable`). Di ponsel menjadi daftar
 * (design/03 §6): baris 1 aksi + "Detail", baris 2 objek, baris 3 waktu · pengguna; tidak ada field yang hilang. Sheet-nya
 * dimiliki halaman.
 */
export function AuditLogTable({
    logs,
    onOpen,
}: {
    logs: AuditLogEntry[];
    onOpen: (log: AuditLogEntry) => void;
}) {
    const { clinicTimezone } = usePage().props;

    return (
        <Table data-test="audit-log-table">
            <TableHeader>
                <TableRow variant="head">
                    <TableHead>Waktu</TableHead>
                    <TableHead>Pengguna</TableHead>
                    <TableHead>Aksi</TableHead>
                    <TableHead>Objek</TableHead>
                    <TableHead>
                        <span className="sr-only">Detail</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {logs.map((log) => {
                    const time = formatDateTime(log.created_at, clinicTimezone);

                    return (
                        <TableRow
                            key={log.id}
                            data-test={`audit-log-${log.id}`}
                            interactive
                            className="grid-cols-[auto_minmax(0,1fr)_auto] gap-x-2"
                            onClick={(event: MouseEvent) => {
                                // Klik tombol di dalam baris diurus tombolnya sendiri.
                                if (
                                    !(event.target as HTMLElement).closest(
                                        'button',
                                    )
                                ) {
                                    onOpen(log);
                                }
                            }}
                        >
                            <TableCell
                                data-test={`audit-log-${log.id}-time`}
                                className="col-start-1 row-start-3 text-sm whitespace-nowrap text-muted-foreground tabular-nums md:text-foreground"
                            >
                                {time}
                            </TableCell>
                            <TableCell
                                data-test={`audit-log-${log.id}-causer`}
                                className="col-start-2 row-start-3 min-w-0 text-sm break-words text-muted-foreground before:mr-2 before:content-['·'] md:text-foreground md:before:content-none"
                            >
                                {log.causer === null ? (
                                    <span className="text-muted-foreground">
                                        Tanpa pengguna (tamu)
                                    </span>
                                ) : (
                                    log.causer.name
                                )}
                            </TableCell>
                            <TableCell
                                data-test={`audit-log-${log.id}-action`}
                                className="col-span-2 col-start-1 row-start-1 min-w-0 md:w-1/3"
                            >
                                <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                    {log.action_label}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {log.log_label}
                                </p>
                            </TableCell>
                            <TableCell
                                data-test={`audit-log-${log.id}-subject`}
                                className="col-span-2 col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums md:text-foreground"
                            >
                                {log.subject === null
                                    ? '—'
                                    : `${log.subject.type_label} #${log.subject.id}`}
                            </TableCell>
                            <TableCell className="col-start-3 row-span-2 row-start-1 md:w-px">
                                <Button
                                    type="button"
                                    variant="ghost"
                                    data-test={`audit-log-${log.id}-detail`}
                                    aria-label={`Lihat detail ${log.action_label}, ${time}`}
                                    className="h-11 md:h-8"
                                    onClick={() => onOpen(log)}
                                >
                                    Detail
                                </Button>
                            </TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    );
}
