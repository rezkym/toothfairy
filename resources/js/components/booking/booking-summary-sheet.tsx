import { Link } from '@inertiajs/react';
import { CircleCheck, Clock } from 'lucide-react';
import { useRef } from 'react';

import { CONTROL_SIZE } from '@/components/form-sheet';
import {
    appointmentStatusTone,
    formatSessionTime,
    sessionLocalDate,
    sessionLocalTime,
} from '@/components/sessions/session-options';
import { Alert, AlertTitle } from '@/components/ui/alert';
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
import { show as patientAppointment } from '@/routes/patient/appointments';
import { dashboard as staffDashboard } from '@/routes/staff';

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

/** `flash.walkInBooking.appointment` (kontrak D-128, 03-system-design §2.2): ringkasan + No. RM, nomor antrean, pembuat. */
export type WalkInBookingSummary = BookingSummary & {
    medical_record_number: string;
    queue_number: number;
    created_by_name: string;
};

/** Baris `flash.walkInBooking.queue` (D-128): seluruh pendaftaran sesi bernomor antrean; `is_new` hanya booking baru. */
export type WalkInQueueEntry = {
    id: number;
    queue_number: number;
    patient_name: string;
    status: string;
    status_label: string;
    is_new: boolean;
};

type BookingSummarySheetProps = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** Pemanggil mengatur ke mana fokus kembali setelah sheet tertutup (design/05 §9, D-119 butir 3). */
    onCloseAutoFocus?: (event: Event) => void;
    /**
     * Mode ubah jadwal (design/05 §6, D-131, D-143 butir 7): id pendaftaran LAMA. Judul per varian; pasien: footer
     * "Lihat pendaftaran" ke pendaftaran lama menggantikan "Daftar lagi"; petugas: subjudul "Dipindahkan oleh …".
     */
    rescheduleAppointmentId?: number | null;
} & (
    | { variant?: 'patient'; appointment: BookingSummary }
    | {
          /** Varian petugas (design/05 §5 kolom Petugas, D-129 butir 1B). */
          variant: 'staff';
          appointment: WalkInBookingSummary;
          queue: WalkInQueueEntry[];
          /** `temporary_account_message` dari server (07-security §2.1 butir 5); null untuk mode lain. */
          temporaryAccountMessage: string | null;
          /** "Daftarkan pasien lain": pemanggil membersihkan pilihan (03-system-design §2.2, D-128). */
          onRegisterAnother: () => void;
      }
);

/**
 * Sheet sukses (design/05 §5, design/04 §8.2). Varian pasien (D-119): "Pendaftaran terkirim", subjudul dengan jam
 * kirim di zona cabang, kartu tanggal `--primary`, sumur key-value, badge status dari server + kalimat nomor antrean,
 * tanpa nomor antrean dan tanpa data orang lain; footer hanya "Daftar lagi" (tautan "Lihat pendaftaran" menunggu
 * T4.9-02). Varian petugas (D-129 butir 1B/2g): "Pasien terdaftar", pembuat + jam, pesan akun sementara, No. RM, badge
 * Terdaftar + nomor antrean, "Antrean sesi ini" (baris baru disorot + "Baru"), footer "Daftarkan pasien lain" +
 * "Selesai" (staff.dashboard). Fokus pindah ke judul saat terbuka; × dan Esc memanggil `onOpenChange(false)`.
 */
export function BookingSummarySheet(props: BookingSummarySheetProps) {
    const { open, onOpenChange, onCloseAutoFocus, appointment } = props;
    const staff = props.variant === 'staff' ? props : null;
    const rescheduleFromId = props.rescheduleAppointmentId ?? null;
    const reschedule = rescheduleFromId !== null;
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
                        {staff ? (
                            <CircleCheck
                                aria-hidden="true"
                                className="size-5 shrink-0 text-success-solid"
                            />
                        ) : (
                            <Clock
                                aria-hidden="true"
                                className="size-5 shrink-0 text-warning-solid"
                            />
                        )}
                        <SheetTitle
                            ref={titleRef}
                            tabIndex={-1}
                            data-test="booking-summary-title"
                            className="rounded-sm text-xl font-semibold outline-hidden focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                        >
                            {staff
                                ? reschedule
                                    ? 'Jadwal dipindahkan'
                                    : 'Pasien terdaftar'
                                : reschedule
                                  ? 'Permintaan ubah jadwal terkirim'
                                  : 'Pendaftaran terkirim'}
                        </SheetTitle>
                    </div>
                    <SheetDescription className="text-xs tabular-nums">
                        {staff
                            ? `${reschedule ? 'Dipindahkan' : 'Didaftarkan'} oleh ${staff.appointment.created_by_name} · ${sentAt}`
                            : `Menunggu persetujuan petugas · dikirim ${sentAt}`}
                    </SheetDescription>
                </SheetHeader>

                <div className="flex flex-1 flex-col gap-4 overflow-y-auto px-4 pb-4 md:px-6">
                    {staff?.temporaryAccountMessage && (
                        <Alert
                            variant="warning"
                            data-test="booking-summary-temporary-account"
                        >
                            <AlertTitle>
                                {staff.temporaryAccountMessage}
                            </AlertTitle>
                        </Alert>
                    )}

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
                        {staff && (
                            <>
                                <dt className="text-muted-foreground">
                                    No. RM
                                </dt>
                                <dd className="font-medium tabular-nums">
                                    {staff.appointment.medical_record_number}
                                </dd>
                            </>
                        )}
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
                        {staff ? (
                            <p className="flex items-baseline gap-2 text-sm text-muted-foreground">
                                Nomor antrean{' '}
                                <span
                                    data-test="booking-summary-queue-number"
                                    className="text-2xl font-bold text-foreground tabular-nums"
                                >
                                    {staff.appointment.queue_number}
                                </span>
                            </p>
                        ) : (
                            <p className="text-sm text-muted-foreground">
                                Nomor antrean diberikan setelah disetujui. Kami
                                kabari lewat notifikasi di aplikasi.
                            </p>
                        )}
                    </div>

                    {staff && <QueueList queue={staff.queue} />}
                </div>

                <SheetFooter className="mt-0 border-t border-border p-4 md:p-6">
                    {staff ? (
                        <div className="flex flex-col gap-2 sm:flex-row">
                            <Button
                                type="button"
                                variant="outline"
                                data-test="booking-summary-register-another"
                                className={`${CONTROL_SIZE} sm:flex-1`}
                                onClick={staff.onRegisterAnother}
                            >
                                Daftarkan pasien lain
                            </Button>
                            <Button
                                asChild
                                className={`${CONTROL_SIZE} sm:flex-1`}
                            >
                                <Link
                                    href={staffDashboard()}
                                    data-test="booking-summary-done"
                                >
                                    Selesai
                                </Link>
                            </Button>
                        </div>
                    ) : rescheduleFromId !== null ? (
                        <Button asChild className={`${CONTROL_SIZE} w-full`}>
                            <Link
                                href={patientAppointment(rescheduleFromId)}
                                data-test="booking-summary-view-appointment"
                            >
                                Lihat pendaftaran
                            </Link>
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            data-test="booking-summary-register-again"
                            className={`${CONTROL_SIZE} w-full`}
                            onClick={() => onOpenChange(false)}
                        >
                            Daftar lagi
                        </Button>
                    )}
                </SheetFooter>
            </SheetContent>
        </Sheet>
    );
}

/**
 * "Antrean sesi ini" varian petugas (design/05 §5, meniru "Booked now" MP4): baris nomor + nama + badge status; baris
 * baru berlatar `--primary-soft` + badge "Baru" isian `--brand-pink-soft` bertuliskan `--foreground` (keputusan USER
 * 11 Nov 2026, D-144; DESIGN.md aturan emas 3).
 */
function QueueList({ queue }: { queue: WalkInQueueEntry[] }) {
    return (
        <section className="flex flex-col gap-2">
            <h3
                id="booking-summary-queue-title"
                className="text-sm font-semibold"
            >
                Antrean sesi ini
            </h3>
            <ul
                aria-labelledby="booking-summary-queue-title"
                className="flex flex-col gap-1"
            >
                {queue.map((entry) => (
                    <li
                        key={entry.id}
                        className={`flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm ${entry.is_new ? 'bg-primary-soft' : ''}`}
                    >
                        <span className="w-6 shrink-0 text-right font-semibold tabular-nums">
                            {entry.queue_number}
                        </span>
                        <span className="min-w-0 flex-1 truncate font-medium">
                            {entry.patient_name}
                        </span>
                        {entry.is_new && (
                            <Badge
                                tone="brand"
                                className="bg-brand-pink-soft"
                                data-test="booking-summary-queue-new"
                            >
                                Baru
                            </Badge>
                        )}
                        <Badge tone={appointmentStatusTone(entry.status)}>
                            {entry.status_label}
                        </Badge>
                    </li>
                ))}
            </ul>
        </section>
    );
}
