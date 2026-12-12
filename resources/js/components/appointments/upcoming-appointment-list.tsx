import { Link } from '@inertiajs/react';
import {
    appointmentStatusTone,
    formatSessionTime,
} from '@/components/sessions/session-options';
import { Avatar, AvatarFallback } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { useInitials } from '@/hooks/use-initials';
import { formatLongDate } from '@/lib/format-date';
import { show } from '@/routes/patient/appointments';
import { Card } from '@/components/ui/card';

/** Whitelist `upcomingAppointments[]` (domains/04-booking/backend.md §5, D-136); waktu ISO-8601 UTC, ditampilkan di zona cabang. */
export type PatientDashboardAppointment = {
    id: number;
    reference_number: string;
    patient_name: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    status: string;
    status_label: string;
};

type Props = {
    appointments: PatientDashboardAppointment[];
};

/**
 * Seksi "Pendaftaran mendatang" Beranda pasien (domains/04-booking/ui.md §2.2 `patient/dashboard`, D-137): semua pendaftaran seluruh
 * anggota keluarga dalam urutan server, tanpa link "Lihat semua" [D-36]. Baris = daftar baris design/04-components/03-tables-lists.md §Daftar baris dan ringkasan:
 * avatar inisial, nama pasien (selalu disebut), "dokter · cabang", tanggal + rentang jam + zona cabang, badge status
 * (teks `status_label` dari server, tone design/04-components/02-cards-alerts-badges.md §8.1). Tiap baris satu tautan ke `patient/appointments/show`
 * (D-139 butir 6, kontrak tertunda D-137 dipenuhi MT-T4.9-02).
 * Kosong: bingkai dan judul tetap + satu kalimat (design/04-components/05-overlays-feedback.md §8).
 */
export function UpcomingAppointmentList({ appointments }: Props) {
    const getInitials = useInitials();

    return (
        <Card
            role="region"
            data-test="upcoming-appointments"
            aria-labelledby="upcoming-appointments-title"
            className="gap-0"
        >
            <h2
                id="upcoming-appointments-title"
                className="text-lg font-semibold"
            >
                Pendaftaran mendatang
            </h2>

            {appointments.length === 0 ? (
                <p className="mt-3 text-base text-muted-foreground">
                    Belum ada pendaftaran. Daftar ke dokter untuk mendapatkan
                    nomor antrean.
                </p>
            ) : (
                <ul className="mt-2 flex flex-col">
                    {appointments.map((appointment) => (
                        <li
                            key={appointment.id}
                            data-test={`upcoming-appointment-${appointment.id}`}
                            className="group/row"
                        >
                            <Link
                                href={show(appointment.id)}
                                data-test={`upcoming-appointment-link-${appointment.id}`}
                                className="-mx-2 flex items-center gap-3 rounded-lg px-2 outline-hidden hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                            >
                                <Avatar className="size-10 shrink-0">
                                    <AvatarFallback className="bg-muted text-sm font-semibold text-foreground">
                                        {getInitials(appointment.patient_name)}
                                    </AvatarFallback>
                                </Avatar>

                                <div className="grid min-h-16 min-w-0 flex-1 grid-cols-1 gap-x-3 gap-y-1 border-b border-rule py-3 group-last/row:border-b-0 md:grid-cols-[minmax(0,1fr)_auto]">
                                    <div className="min-w-0">
                                        <p className="text-base font-semibold break-words">
                                            {appointment.patient_name}
                                        </p>
                                        <p className="text-sm break-words text-muted-foreground">
                                            {appointment.doctor_name} ·{' '}
                                            {appointment.branch_name}
                                        </p>
                                        <p className="text-sm break-words text-muted-foreground tabular-nums">
                                            {formatLongDate(
                                                appointment.starts_at,
                                                appointment.branch_timezone,
                                            )}{' '}
                                            ·{' '}
                                            <span className="whitespace-nowrap">
                                                {formatSessionTime(appointment)}
                                            </span>
                                        </p>
                                    </div>

                                    <Badge
                                        tone={appointmentStatusTone(
                                            appointment.status,
                                        )}
                                        className="md:col-start-2 md:row-start-1 md:self-start"
                                    >
                                        {appointment.status_label}
                                    </Badge>
                                </div>
                            </Link>
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}
