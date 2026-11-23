import { Link } from '@inertiajs/react';
import { EllipsisVertical } from 'lucide-react';
import type { QueueAppointment } from '@/components/queue/queue-options';
import { useQueueRow } from '@/components/queue/queue-row-context';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { show } from '@/routes/staff/appointments';

const MENU_ITEM = 'min-h-11 text-base md:min-h-10';

/**
 * Menu titik tiga baris antrean: "Lihat detail" [D-28], "Buka pemeriksaan" bila `visit_url` ada (OQ-25), lalu "Tandai Tidak
 * Hadir" / "Pulihkan ke antrean" bila flag server dan handler ada (D-152, D-154 butir 1).
 */
export function QueueRowMenu({
    appointment,
}: {
    appointment: QueueAppointment;
}) {
    const { onMarkNoShow, onRestore } = useQueueRow();
    const name = appointment.patient_name;

    return (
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
                    <EllipsisVertical aria-hidden className="size-5" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                <DropdownMenuItem asChild className={MENU_ITEM}>
                    <Link href={show(appointment.id)}>Lihat detail</Link>
                </DropdownMenuItem>
                {appointment.visit_url !== null && (
                    <DropdownMenuItem asChild className={MENU_ITEM}>
                        <Link href={appointment.visit_url}>
                            Buka pemeriksaan
                        </Link>
                    </DropdownMenuItem>
                )}
                {onMarkNoShow && appointment.actions.mark_no_show && (
                    <DropdownMenuItem
                        className={MENU_ITEM}
                        onSelect={() => onMarkNoShow(appointment)}
                    >
                        Tandai Tidak Hadir
                    </DropdownMenuItem>
                )}
                {onRestore && appointment.actions.restore && (
                    <DropdownMenuItem
                        className={MENU_ITEM}
                        onSelect={() => onRestore(appointment)}
                    >
                        Pulihkan ke antrean
                    </DropdownMenuItem>
                )}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
