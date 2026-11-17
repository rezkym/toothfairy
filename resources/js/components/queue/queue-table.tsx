import { Link } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import { LateRecommendation } from '@/components/queue/late-recommendation';
import { QUEUE_ACTIONS, queueTimeText } from '@/components/queue/queue-options';
import type {
    QueueAction,
    QueueAppointment,
} from '@/components/queue/queue-options';
import { appointmentStatusTone } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { show } from '@/routes/staff/appointments';

const CELL = 'md:table-cell md:h-12 md:px-2 md:py-3 md:align-middle lg:px-3';
const HEAD = 'h-10 px-2 text-left font-medium text-muted-foreground lg:px-3';
const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/**
 * Tabel antrean petugas (design/04 §7.1, §7.3; teks D-149 butir 6–8): No. (24px/700 `tabular-nums`), Pasien (+ "No. RM"),
 * Status (badge `status_label`, tone design/04 §5.1), Waktu (check-in/disetujui di zona cabang), lalu aksi utama per status
 * (`outline` sm, hanya bila `actions.*` dari server true) + menu titik tiga "Lihat detail" [D-28] + "Buka pemeriksaan" bila `visit_url` ada (OQ-25), lalu "Tandai Tidak Hadir" /
 * "Pulihkan ke antrean" bila flag server + handler ada (D-152, D-154 butir 1). Baris `in_service` berlatar
 * `--primary-soft`. Ponsel (<768px): daftar dua baris (design/03 §6) — nomor di kiri, nama + badge baris 1, waktu + aksi
 * baris 2.
 */
export function QueueTable({
    appointments,
    timeZone,
    processing,
    onAction,
    onMarkNoShow,
    onRestore,
}: {
    appointments: QueueAppointment[];
    timeZone: string;
    processing: boolean;
    onAction: (appointment: QueueAppointment, action: QueueAction) => void;
    /**
     * Opsional: "Tandai Tidak Hadir" di rekomendasi baris `late` (D-151) dan item menu baris bila `actions.mark_no_show`
     * (D-154 butir 1); hanya bila diberikan.
     */
    onMarkNoShow?: (appointment: QueueAppointment) => void;
    /** Opsional: item menu "Pulihkan ke antrean" bila `actions.restore` (D-152, D-154 butir 1). */
    onRestore?: (appointment: QueueAppointment) => void;
}) {
    return (
        <table
            data-test="queue-table"
            className="block w-full text-sm md:table"
        >
            <thead className="sr-only md:not-sr-only md:table-header-group">
                <tr className="md:table-row">
                    <th className={`${HEAD} w-16`}>No.</th>
                    <th className={HEAD}>Pasien</th>
                    <th className={HEAD}>Status</th>
                    <th className={HEAD}>Waktu</th>
                    <th className={HEAD}>
                        <span className="sr-only">Aksi</span>
                    </th>
                </tr>
            </thead>
            <tbody className="block md:table-row-group">
                {appointments.map((appointment) => {
                    const action = QUEUE_ACTIONS.find(
                        ({ key }) => appointment.actions[key],
                    );
                    const name = appointment.patient_name;

                    return (
                        <tr
                            key={appointment.id}
                            data-test={`queue-row-${appointment.id}`}
                            className={`grid grid-cols-[3rem_minmax(0,1fr)_auto] items-start gap-x-3 gap-y-1 border-b border-rule px-2 py-3 md:table-row md:px-0 md:py-0 ${
                                appointment.status === 'in_service'
                                    ? 'bg-primary-soft'
                                    : 'hover:bg-accent'
                            }`}
                        >
                            <td
                                className={`col-start-1 row-span-2 row-start-1 ${CELL}`}
                            >
                                <span
                                    data-test={`queue-number-${appointment.id}`}
                                    className="text-2xl font-bold tabular-nums"
                                >
                                    {appointment.queue_number}
                                </span>
                            </td>
                            <td
                                className={`col-start-2 row-start-1 min-w-0 md:w-2/5 ${CELL}`}
                            >
                                <p className="text-base font-semibold break-words md:text-sm md:font-medium">
                                    {name}
                                </p>
                                <p className="text-sm text-muted-foreground tabular-nums md:whitespace-nowrap">
                                    No. RM{' '}
                                    <span className="whitespace-nowrap">
                                        {appointment.medical_record_number}
                                    </span>
                                </p>
                                {appointment.status === 'late' && (
                                    <div className="mt-2">
                                        <LateRecommendation
                                            appointmentId={appointment.id}
                                            patientName={name}
                                            onMarkNoShow={
                                                onMarkNoShow &&
                                                (() =>
                                                    onMarkNoShow(appointment))
                                            }
                                        />
                                    </div>
                                )}
                            </td>
                            <td
                                className={`col-start-3 row-start-1 text-right md:text-left ${CELL}`}
                            >
                                <Badge
                                    tone={appointmentStatusTone(
                                        appointment.status,
                                    )}
                                >
                                    {appointment.status_label}
                                </Badge>
                            </td>
                            <td
                                className={`col-start-2 row-start-2 self-center text-sm text-muted-foreground tabular-nums ${CELL}`}
                            >
                                <span
                                    data-test={`queue-time-${appointment.id}`}
                                    className="md:whitespace-nowrap"
                                >
                                    {queueTimeText(appointment, timeZone)}
                                </span>
                            </td>
                            <td
                                className={`col-start-3 row-start-2 ${CELL} md:w-px`}
                            >
                                <div className="flex items-center justify-end gap-2">
                                    {action && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            size="sm"
                                            aria-label={action.ariaLabel(name)}
                                            data-test={`queue-action-${appointment.id}`}
                                            disabled={processing}
                                            className="h-11 md:h-8"
                                            onClick={() =>
                                                onAction(
                                                    appointment,
                                                    action.key,
                                                )
                                            }
                                        >
                                            {action.label}
                                        </Button>
                                    )}
                                    <DropdownMenu>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Menu ${name}`}
                                                data-test={`queue-menu-${appointment.id}`}
                                                className="size-11 md:size-8"
                                            >
                                                <EllipsisVertical
                                                    aria-hidden
                                                    className="size-5"
                                                />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                asChild
                                                className={MENU_ITEM}
                                            >
                                                <Link
                                                    href={show(appointment.id)}
                                                >
                                                    Lihat detail
                                                </Link>
                                            </DropdownMenuItem>
                                            {appointment.visit_url !== null && (
                                                <DropdownMenuItem
                                                    asChild
                                                    className={MENU_ITEM}
                                                >
                                                    <Link
                                                        href={
                                                            appointment.visit_url
                                                        }
                                                    >
                                                        Buka pemeriksaan
                                                    </Link>
                                                </DropdownMenuItem>
                                            )}
                                            {onMarkNoShow &&
                                                appointment.actions
                                                    .mark_no_show && (
                                                    <DropdownMenuItem
                                                        className={MENU_ITEM}
                                                        onSelect={() =>
                                                            onMarkNoShow(
                                                                appointment,
                                                            )
                                                        }
                                                    >
                                                        Tandai Tidak Hadir
                                                    </DropdownMenuItem>
                                                )}
                                            {onRestore &&
                                                appointment.actions.restore && (
                                                    <DropdownMenuItem
                                                        className={MENU_ITEM}
                                                        onSelect={() =>
                                                            onRestore(
                                                                appointment,
                                                            )
                                                        }
                                                    >
                                                        Pulihkan ke antrean
                                                    </DropdownMenuItem>
                                                )}
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                </div>
                            </td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}
