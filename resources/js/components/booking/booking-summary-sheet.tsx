import { Clock } from 'lucide-react';
import { useRef } from 'react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import {
    appointmentStatusTone,
    formatSessionTime,
    sessionLocalDate,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { useIsPhone } from '@/hooks/use-is-phone';
import {
    formatDayOfMonth,
    formatLongDate,
    formatMonthShort,
} from '@/lib/format-date';

/** `flash.booking.appointment` (kontrak D-117, 03-system-design §2.2); waktu ISO-8601 UTC, tanpa nomor antrean. */
export type BookingSummary = {
    id: number;
    reference_number: string;
    patient_id: number;
    patient_name: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    created_at: string;
    status: string;
    status_label: string;
};

type BookingSummarySheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Pemanggil mengatur ke mana fokus kembali setelah sheet tertutup (design/05 §9, D-119 butir 3). */
    onCloseAutoFocus?: (event: Event) => void;
    appointment: BookingSummary;
};

/**
 * Sheet sukses varian pasien (design/05 §5, design/04 §8.2, D-119): "Pendaftaran terkirim", subjudul dengan jam kirim
 * di zona cabang, kartu tanggal `--primary`, sumur key-value, badge status dari server + kalimat nomor antrean,
 * tanpa nomor antrean dan tanpa data orang lain. Footer hanya "Daftar lagi" (tautan "Lihat pendaftaran" menunggu
 * T4.9-02). Fokus pindah ke judul saat terbuka; "Daftar lagi", × dan Esc sama-sama memanggil `onOpenChange(false)`.
 */
export function BookingSummarySheet({
    open,
    onOpenChange,
    onCloseAutoFocus,
    appointment,
}: BookingSummarySheetProps) {
    const isPhone = useIsPhone();
    const titleRef = useRef<HTMLHeadingElement>(null);
    const zone = appointment.branch_timezone;
    const localDate = sessionLocalDate(appointment.starts_at, zone);
    const sentAt = sessionLocalTime(appointment.created_at, zone).replace(
        ':',
        '.',
    );

    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetContent
                side={isPhone ? 'bottom' : 'right'}
                data-test="booking-summary-sheet"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    titleRef.current?.focus();
                }}
                onCloseAutoFocus={onCloseAutoFocus}
                className={
                    isPhone
                        ? 'h-svh gap-0 border-t-0'
                        : 'w-full gap-0 rounded-l-2xl sm:max-w-110'
                }
            >
                <SheetHeader className="gap-1 p-4 pr-14 md:p-6 md:pr-14">
                    <div className="flex items-center gap-2">
                        <Clock
                            aria-hidden="true"
                            className="size-5 shrink-0 text-warning-solid"
                        />
                        <SheetTitle
                            ref={titleRef}
                            tabIndex={-1}
                            data-test="booking-summary-title"
                            className="rounded-sm text-xl font-semibold outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                        >
                            Pendaftaran terkirim
                        </SheetTitle>
                    </div>
                    <SheetDescription className="text-xs tabular-nums">
                        Menunggu persetujuan petugas · dikirim {sentAt}
                    </SheetDescription>
                </SheetHeader>

                <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-4 md:px-6">
                    <div className="flex items-center gap-4">
                        <div
                            data-test="booking-summary-date-card"
                            className="flex size-16 shrink-0 flex-col items-center justify-center rounded-2xl bg-primary text-primary-foreground"
                        >
                            <span className="text-xs leading-4 font-medium">
                                {formatMonthShort(localDate)}
                            </span>
                            <span className="text-xl leading-7 font-semibold tabular-nums">
                                {formatDayOfMonth(localDate)}
                            </span>
                        </div>
                        <p
                            data-test="booking-summary-session"
                            className="text-base leading-6 font-semibold"
                        >
                            {formatLongDate(appointment.starts_at, zone)} ·{' '}
                            <span className="whitespace-nowrap">
                                {formatSessionTime(appointment)}
                            </span>
                        </p>
                    </div>

                    <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-xl bg-muted p-4 text-sm">
                        <dt className="text-muted-foreground">Pasien</dt>
                        <dd className="font-medium">
                            {appointment.patient_name}
                        </dd>
                        <dt className="text-muted-foreground">Dokter</dt>
                        <dd className="font-medium">
                            {appointment.doctor_name}
                        </dd>
                        <dt className="text-muted-foreground">Cabang</dt>
                        <dd className="font-medium">
                            {appointment.branch_name}
                        </dd>
                        <dt className="text-muted-foreground">No. referensi</dt>
                        <dd className="font-medium tabular-nums">
                            {appointment.reference_number}
                        </dd>
                    </dl>

                    <div className="flex flex-col items-start gap-2">
                        <Badge tone={appointmentStatusTone(appointment.status)}>
                            {appointment.status_label}
                        </Badge>
                        <p className="text-sm text-muted-foreground">
                            Nomor antrean diberikan setelah disetujui. Kami
                            kabari lewat notifikasi di aplikasi.
                        </p>
                    </div>
                </div>

                <SheetFooter className="mt-0 border-t border-border p-4 md:p-6">
                    <Button
                        type="button"
                        variant="outline"
                        data-test="booking-summary-register-again"
                        className={`${CONTROL_SIZE} w-full`}
                        onClick={() => onOpenChange(false)}
                    >
                        Daftar lagi
                    </Button>
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}
