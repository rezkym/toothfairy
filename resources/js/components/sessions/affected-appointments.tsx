import { appointmentStatusTone } from '@/components/sessions/session-options';
import type { AffectedAppointment } from '@/components/sessions/session-options';
import { Badge } from '@/components/ui/badge';

/**
 * Seksi baca-saja "Pendaftar terdampak" di sheet Ubah sesi (SCHED-12, kontrak D-103, tampilan D-104). Baris pola
 * design/04-components/03-tables-lists.md §Daftar baris dan ringkasan tanpa ikon: nama pasien, nomor referensi, badge status (tone design/04-components/02-cards-alerts-badges.md §8.1). Tanpa tautan/aksi:
 * pemindahan massal masih OQ-07 dan halaman detail booking belum ada.
 */
export function AffectedAppointments({
    appointments,
}: {
    appointments: AffectedAppointment[];
}) {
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
            <ul>
                {appointments.map((appointment) => (
                    <li
                        key={appointment.id}
                        data-test={`affected-appointment-${appointment.id}`}
                        className="flex min-h-16 items-center gap-3 border-b border-rule py-3"
                    >
                        <div className="min-w-0 flex-1">
                            <p className="text-base font-semibold break-words">
                                {appointment.patient_name}
                            </p>
                            <p className="text-sm text-muted-foreground tabular-nums">
                                {appointment.reference_number}
                            </p>
                        </div>
                        <Badge
                            tone={appointmentStatusTone(appointment.status)}
                            className="shrink-0"
                        >
                            {appointment.status_label}
                        </Badge>
                    </li>
                ))}
            </ul>
        </section>
    );
}
