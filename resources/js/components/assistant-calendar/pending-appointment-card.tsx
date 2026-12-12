import { CalendarClock, Check, Hourglass, X } from 'lucide-react';
import { useRef } from 'react';
import type { Ref } from 'react';
import type { BoxVariant } from '@/components/assistant-calendar/appointment-card';
import {
    pendingNeeds,
    RESCHEDULE_TEXT_PX,
    statusFits,
} from '@/components/assistant-calendar/calendar-geometry';
import {
    approveLabel,
    CALENDAR_TEXT,
    pendingLabel,
    rejectLabel,
} from '@/components/assistant-calendar/calendar-text';
import { useApproveAppointment } from '@/components/assistant-calendar/panels/use-approve-appointment';
import type { RejectTarget } from '@/components/appointments/reject-dialog';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useInitials } from '@/hooks/use-initials';
import { cn } from '@/lib/utils';
import type { CalendarPendingAppointment } from '@/types/assistant-calendar';

type PendingAppointmentCardProps = {
    pending: CalendarPendingAppointment;
    /** Jam sesi + zona (untuk `aria-label`). */
    range: string;
    isOpen: boolean;
    tabIndex: 0 | -1;
    variant: BoxVariant;
    phone: boolean;
    /** Lebar kotak perkiraan dari aturan muat (D-377): badge dan teks "Pindah jadwal" tampak hanya bila nama tetap ≥ 48px. */
    cardPx?: number | null;
    /** Keputusan teks status SESI (D-378 (b)): `false` = badge disembunyikan, satu penanda utuh (titik/ikon kalender). */
    showStatus?: boolean;
    onOpen: (trigger: HTMLElement) => void;
    /** Tolak: halaman membuka `RejectDialog` (dipakai ulang tanpa diubah); pemicu = kotak, untuk fokus kembali. */
    onReject: (target: RejectTarget, trigger: HTMLElement) => void;
    /** Setujui sukses atau gagal: kalender dimuat ulang. */
    onChanged: () => void;
    ref?: Ref<HTMLButtonElement>;
};

/**
 * Kotak menunggu persetujuan (domains/08-assistant-calendar/ui-calendar-grid.md §3.5, D-315, D-323): latar putih, border putus-putus, tanpa nomor antrean,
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
    cardPx = null,
    showStatus = true,
    onOpen,
    onReject,
    onChanged,
    ref,
}: PendingAppointmentCardProps) {
    const getInitials = useInitials();
    // Setujui bersama panel (R2-REVIEW R5, P2): toast galat, 403/404, dan muat ulang seragam.
    const approval = useApproveAppointment({ onDone: onChanged });
    const approving = approval.approvingId === pending.id;
    const boxRef = useRef<HTMLButtonElement | null>(null);
    const showActions = !phone && (pending.can_approve || pending.can_reject);
    const isReschedule = pending.is_reschedule_request;
    // Penanda diputuskan per lebar kotak (D-377; dulu container query 16rem/24rem, D-375): badge utuh atau tidak tampak,
    // teks "Pindah jadwal" hanya bila badge dan teks sama-sama muat dengan nama ≥ 48px.
    const needs = pendingNeeds(isReschedule);
    // D-378 (b): badge ikut keputusan seragam sesi; teks "Pindah jadwal" tetap per kotak (hanya bila badge tampak).
    const showBadge =
        showStatus && variant !== 'tiny' && statusFits(cardPx, needs);
    const showRescheduleText =
        showBadge &&
        variant === 'full' &&
        statusFits(cardPx, needs, RESCHEDULE_TEXT_PX);
    // Status tetap berteks untuk mouse saat badge/label tidak tampak (D-375, seperti D-374).
    const boxTitle = [
        pending.patient_name,
        CALENDAR_TEXT.pendingBadge,
        ...(isReschedule ? [CALENDAR_TEXT.rescheduleRequest] : []),
    ].join(' · ');

    function registerBox(element: HTMLButtonElement | null): void {
        boxRef.current = element;

        if (typeof ref === 'function') {
            ref(element);
        } else if (ref) {
            ref.current = element;
        }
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
                title={boxTitle}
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
                    // Nama satu-satunya yang menyusut (D-375): penanda di kanannya utuh atau tidak tampak.
                    className="min-w-0 flex-auto truncate text-sm font-medium text-foreground"
                >
                    {variant === 'tiny'
                        ? getInitials(pending.patient_name)
                        : pending.patient_name}
                </span>
                {isReschedule && (
                    <span
                        data-test="pending-reschedule"
                        title={CALENDAR_TEXT.rescheduleRequest}
                        className="flex shrink-0 items-center gap-1 text-xs font-medium text-muted-foreground"
                    >
                        <CalendarClock
                            aria-hidden="true"
                            className="size-4 shrink-0"
                        />
                        <span
                            className={cn(
                                'whitespace-nowrap',
                                !showRescheduleText && 'sr-only',
                            )}
                        >
                            {CALENDAR_TEXT.rescheduleRequest}
                        </span>
                    </span>
                )}
                {!isReschedule && (
                    // Penanda tunggal saat badge tidak muat (D-375, D-377): titik warning tanpa pil. Kotak pindah jadwal
                    // memakai ikon kalender sebagai penanda tunggalnya.
                    <span
                        data-test="pending-dot"
                        aria-hidden="true"
                        className={cn(
                            'size-1.5 shrink-0 rounded-full bg-warning-solid',
                            showBadge && 'hidden',
                        )}
                    />
                )}
                {variant !== 'tiny' && (
                    // Pil utuh atau tidak tampak sama sekali (design/04-components/02-cards-alerts-badges.md §7: tidak pernah terpotong; D-375, D-377).
                    <Badge
                        tone="warning"
                        className={cn(
                            'shrink-0',
                            !showBadge && 'hidden',
                            showActions &&
                                'group-focus-within/pending:opacity-0 group-hover/pending:opacity-0',
                        )}
                    >
                        <span>{CALENDAR_TEXT.pendingBadge}</span>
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
                            // 28px juga di ≥768px: `md:size-7` mengalahkan `md:size-10` varian icon (V5 B9).
                            className="size-7 bg-card md:size-7"
                            aria-label={approveLabel(pending.patient_name)}
                            disabled={approving}
                            onClick={() => approval.approve(pending.id)}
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
                            // 28px juga di ≥768px: `md:size-7` mengalahkan `md:size-10` varian icon (V5 B9).
                            className="size-7 bg-card md:size-7"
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
