import { usePage } from '@inertiajs/react';
import type { MouseEvent } from 'react';
import type { AuditLogEntry } from '@/components/admin/audit-log-options';
import { Button } from '@/components/ui/button';
import { formatDateTime } from '@/lib/format-date';

const CELL = 'md:table-cell md:h-12 md:px-3 md:py-3 md:align-middle';
const HEAD = 'h-10 px-3 text-left font-medium text-muted-foreground';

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
        <table
            data-test="audit-log-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={HEAD}>Waktu</th>
                    <th className={HEAD}>Pengguna</th>
                    <th className={HEAD}>Aksi</th>
                    <th className={HEAD}>Objek</th>
                    <th className={HEAD}>
                        <span className="sr-only">Detail</span>
                    </th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {logs.map((log) => {
                    const time = formatDateTime(log.created_at, clinicTimezone);

                    return (
                        <tr
                            key={log.id}
                            data-test={`audit-log-${log.id}`}
                            className="grid min-h-16 cursor-pointer grid-cols-[auto_minmax(0,1fr)_auto] items-start gap-x-2 gap-y-1 border-b border-rule py-3 hover:bg-accent md:table-row md:py-0"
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
                            <td
                                data-test={`audit-log-${log.id}-time`}
                                className={`col-start-1 row-start-3 text-sm whitespace-nowrap text-muted-foreground tabular-nums md:text-foreground ${CELL}`}
                            >
                                {time}
                            </td>
                            <td
                                data-test={`audit-log-${log.id}-causer`}
                                className={`col-start-2 row-start-3 min-w-0 text-sm break-words text-muted-foreground before:mr-2 before:content-['·'] md:text-foreground md:before:content-none ${CELL}`}
                            >
                                {log.causer === null ? (
                                    <span className="text-muted-foreground">
                                        Tanpa pengguna (tamu)
                                    </span>
                                ) : (
                                    log.causer.name
                                )}
                            </td>
                            <td
                                data-test={`audit-log-${log.id}-action`}
                                className={`col-span-2 col-start-1 row-start-1 min-w-0 md:w-1/3 ${CELL}`}
                            >
                                <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                    {log.action_label}
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    {log.log_label}
                                </p>
                            </td>
                            <td
                                data-test={`audit-log-${log.id}-subject`}
                                className={`col-span-2 col-start-1 row-start-2 text-sm text-muted-foreground tabular-nums md:text-foreground ${CELL}`}
                            >
                                {log.subject === null
                                    ? '—'
                                    : `${log.subject.type_label} #${log.subject.id}`}
                            </td>
                            <td
                                className={`col-start-3 row-span-2 row-start-1 ${CELL} md:w-px`}
                            >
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
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}
