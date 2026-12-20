import { appointmentStatusTone } from '@/components/sessions/session-options';
import type { AffectedAppointment } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';
import { formatPhone } from '@/lib/format-phone';

/**
 * Seksi baca-saja "Pendaftar terdampak" di sheet Ubah sesi (SCHED-12, kontrak D-103, tampilan D-104, D-645). Baris pola
 * design/04-components/03-tables-lists.md §Daftar baris tanpa ikon: baris 1 nama pasien dan badge (status, tone design/04-components/02-cards-alerts-badges.md §8.1;
 * "Tanpa akun" bernada warning bagi pasien yang tidak mendapat notifikasi), baris 2 nomor referensi dan nomor HP (design/05-ux-writing.md §15.3)
 * atau "Nomor HP belum ada.". Satu kalimat keterangan di atas daftar bila ada pasien tanpa akun: petugas menghubungi mereka lewat nomor HP.
 * Tanpa tautan/aksi: pemindahan massal masih OQ-07 dan halaman detail booking belum ada.
 */
export function AffectedAppointments({
    appointments,
}: {
    appointments: AffectedAppointment[];
}) {
    const hasWithoutAccount = appointments.some(
        (appointment) => !appointment.has_account,
    );

    return (
        <section
            data-test="affected-appointments"
            aria-labelledby="affected-appointments-title"
            className="grid gap-1"
        >
            <h3
                id="affected-appointments-title"
                className="text-base font-semibold"
            >
                Pendaftar terdampak
            </h3>
            <p className="text-sm text-muted-foreground">
                Pendaftaran berikut terdampak perubahan jam, tanggal, atau
                status sesi ini.
            </p>
            {hasWithoutAccount && (
                <p
                    data-test="affected-appointments-no-account-note"
                    className="text-sm"
                >
                    Pasien tanpa akun tidak mendapat notifikasi di website. Bila
                    pesan WhatsApp tidak dikirim, hubungi lewat nomor HP.
                </p>
            )}
            <ul>
                {appointments.map((appointment) => (
                    <li
                        key={appointment.id}
                        data-test={`affected-appointment-${appointment.id}`}
                        className="grid min-h-16 gap-1 border-b border-rule py-3"
                    >
                        <div className="flex flex-wrap items-start justify-between gap-x-3 gap-y-1">
                            <p className="min-w-0 flex-1 basis-48 text-base font-semibold break-words">
                                {appointment.patient_name}
                            </p>
                            <div
                                data-test={`affected-badges-${appointment.id}`}
                                className="flex shrink-0 flex-wrap gap-1"
                            >
                                <Badge
                                    tone={appointmentStatusTone(
                                        appointment.status,
                                    )}
                                >
                                    {appointment.status_label}
                                </Badge>
                                {!appointment.has_account && (
                                    <Badge
                                        tone="warning"
                                        data-test={`affected-no-account-${appointment.id}`}
                                    >
                                        Tanpa akun
                                    </Badge>
                                )}
                            </div>
                        </div>
                        <p className="text-sm text-muted-foreground tabular-nums">
                            <span className="whitespace-nowrap">
                                {appointment.reference_number}
                            </span>
                            {' · '}
                            <span
                                data-test={`affected-phone-${appointment.id}`}
                                className="whitespace-nowrap"
                            >
                                {appointment.contact_phone === null
                                    ? 'Nomor HP belum ada.'
                                    : formatPhone(appointment.contact_phone)}
                            </span>
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
