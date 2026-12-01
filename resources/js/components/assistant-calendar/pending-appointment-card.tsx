import { router } from '@inertiajs/react';
import { CalendarClock, Check, Hourglass, X } from 'lucide-react';
import { useRef, useState } from 'react';
import type { Ref } from 'react';
import { toast } from 'sonner';
import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import {
    approveLabel,
    CALENDAR_TEXT,
    pendingLabel,
    rejectLabel,
} from '@/components/assistant-calendar/calendar-text';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import { approve } from '@/routes/staff/appointments';
import type { CalendarPendingAppointment } from '@/types/assistant-calendar';

type PendingAppointmentCardProps = {
    pending: CalendarPendingAppointment;
    /** Jam sesi + zona (untuk `aria-label`). */
    range: string;
    isOpen: boolean;
    tabIndex: 0 | -1;
    variant: BoxVariant;
    phone: boolean;
    onOpen: (trigger: HTMLElement) => void;
    /** Tolak: halaman membuka `RejectDialog` (dipakai ulang tanpa diubah); pemicu = kotak, untuk fokus kembali. */
    onReject: (target: RejectTarget, trigger: HTMLElement) => void;
    /** Setujui sukses atau gagal: kalender dimuat ulang. */
    onChanged: () => void;
    ref?: Ref<HTMLButtonElement>;
};

/**
 * Kotak menunggu persetujuan (design/04 §14.5a, D-315, D-323): latar putih, border putus-putus, tanpa nomor antrean,
 * badge "Belum disetujui", tanpa `opacity` pada teks. Saat hover/fokus (desktop) badge berganti tombol ikon Setujui/Tolak;
 * di ponsel aksi ada di kaki panel detail. Tidak bisa di-drag.
 */
export function PendingAppointmentCard({
    pending,
    range,
    isOpen,
    tabIndex,
    variant,
    phone,
    onOpen,
    onReject,
    onChanged,
    ref,
}: PendingAppointmentCardProps) {
    const getInitials = useInitials();
    const [approving, setApproving] = useState(false);
    const boxRef = useRef<HTMLButtonElement | null>(null);
    const showActions = !phone && (pending.can_approve || pending.can_reject);
    const isReschedule = pending.is_reschedule_request === true;

    function registerBox(element: HTMLButtonElement | null): void {
        boxRef.current = element;

        if (typeof ref === 'function') {
            ref(element);
        } else if (ref) {
            ref.current = element;
        }
    }

    function approvePending(): void {
        router.post(
            approve.url(pending.id),
            {},
            {
                preserveScroll: true,
                onStart: () => setApproving(true),
                onSuccess: () => onChanged(),
                // 422 (sesi ditutup/berakhir): toast galat dengan pesan server, kalender dimuat ulang (design/04 §14.5a).
                onError: (errors) => {
                    const message = Object.values(errors)[0];

                    if (message) {
                        toast.error(message);
                    }

                    onChanged();
                },
                onFinish: () => setApproving(false),
            },
        );
    }

    return (
        <div
            data-test={`calendar-pending-${pending.id}`}
            className={cn(
                'group/pending relative flex w-full shrink-0 items-center rounded-sm border-2 border-dashed border-input bg-card',
                phone ? 'min-h-11' : 'h-8',
                isOpen && 'ring-2 ring-primary',
            )}
        >
            <button
                ref={registerBox}
                type="button"
                tabIndex={tabIndex}
                data-test={`calendar-card-${pending.id}`}
                aria-label={pendingLabel(
                    pending.patient_name,
                    range,
                    isReschedule,
                )}
                title={pending.patient_name}
                aria-haspopup="dialog"
                aria-expanded={isOpen}
                onClick={(event) => onOpen(event.currentTarget)}
                className="flex h-full min-w-0 flex-1 cursor-pointer items-center gap-2 rounded-sm px-2 text-left outline-none hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
            >
                <Hourglass
                    aria-hidden="true"
                    className="size-4 shrink-0 text-muted-foreground"
                />
                <span
                    data-test="card-name"
                    className="min-w-0 flex-1 truncate text-sm font-medium text-foreground"
                >
                    {variant === 'tiny'
                        ? getInitials(pending.patient_name)
                        : pending.patient_name}
                </span>
                {isReschedule && (
                    <span
                        data-test="pending-reschedule"
                        className="flex shrink-0 items-center gap-1 text-xs font-medium text-muted-foreground"
                    >
                        <CalendarClock
                            aria-hidden="true"
                            className="size-3.5"
                        />
                        <span className={cn(variant !== 'full' && 'sr-only')}>
                            {CALENDAR_TEXT.rescheduleRequest}
                        </span>
                    </span>
                )}
                {variant !== 'tiny' && (
                    <Badge
                        tone="warning"
                        className={cn(
                            'shrink-0',
                            showActions &&
                                'group-focus-within/pending:opacity-0 group-hover/pending:opacity-0',
                        )}
                    >
                        {CALENDAR_TEXT.pendingBadge}
                    </Badge>
                )}
            </button>
            {showActions && (
                <span
                    data-test="pending-actions"
                    className="absolute inset-y-0 right-1 flex items-center gap-1 opacity-0 group-focus-within/pending:opacity-100 group-hover/pending:opacity-100"
                >
                    {pending.can_approve && (
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            tabIndex={tabIndex}
                            className="size-7 bg-card"
                            aria-label={approveLabel(pending.patient_name)}
                            disabled={approving}
                            onClick={approvePending}
                        >
                            {approving ? (
                                <Spinner />
                            ) : (
                                <Check aria-hidden="true" className="size-4" />
                            )}
                        </Button>
                    )}
                    {pending.can_reject && (
                        <Button
                            type="button"
                            variant="ghost"
                            size="icon"
                            tabIndex={tabIndex}
                            className="size-7 bg-card"
                            aria-label={rejectLabel(pending.patient_name)}
                            onClick={(event) =>
                                onReject(
                                    {
                                        id: pending.id,
                                        patientName: pending.patient_name,
                                    },
                                    boxRef.current ?? event.currentTarget,
                                )
                            }
                        >
                            <X aria-hidden="true" className="size-4" />
                        </Button>
                    )}
                </span>
            )}
        </div>
    );
}
