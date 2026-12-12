import { CalendarDays, MapPin, Stethoscope, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';
import { formatSessionTime } from '@/components/sessions/session-options';
import { formatLongDate } from '@/lib/format-date';
import { Card } from '@/components/ui/card';

type Card = {
    key: string;
    label: string;
    icon: LucideIcon;
    value: ReactNode;
};

/**
 * Kartu info `patient/appointments/show` (design/04-components/02-cards-alerts-badges.md §4 Kartu info, domains/04-booking/ui.md §2.3, teks D-139 butir 2): kotak ikon
 * netral 40px + judul 16px/600 (label) + nilai 14px berwarna teks utama (varian kartu data, keputusan USER 11 Nov 2026, D-144); grid 2 kolom ≥768px, 1 kolom ponsel; kartu sebaris
 * sama tinggi. Urutan Pasien, Dokter, Cabang, Jadwal; jadwal = tanggal lengkap + rentang jam dengan zona cabang
 * (design/05-ux-writing.md §15.1).
 */
export function AppointmentInfoCards({
    appointment,
}: {
    appointment: PatientAppointmentDetail;
}) {
    const cards: Card[] = [
        {
            key: 'patient',
            label: 'Pasien',
            icon: UserRound,
            value: appointment.patient_name,
        },
        {
            key: 'doctor',
            label: 'Dokter',
            icon: Stethoscope,
            value: appointment.doctor_name,
        },
        {
            key: 'branch',
            label: 'Cabang',
            icon: MapPin,
            value: appointment.branch_name,
        },
        {
            key: 'session',
            label: 'Jadwal',
            icon: CalendarDays,
            value: (
                <>
                    <span className="block">
                        {formatLongDate(
                            appointment.starts_at,
                            appointment.branch_timezone,
                        )}
                    </span>
                    <span className="block tabular-nums">
                        {formatSessionTime(appointment)}
                    </span>
                </>
            ),
        },
    ];

    return (
        <ul className="grid gap-3 md:grid-cols-2 md:gap-4">
            {cards.map(({ key, label, icon: Icon, value }) => (
                <li key={key} data-test={`appointment-info-${key}`}>
                    <Card className="h-full flex-row items-start gap-3">
                        <div className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-foreground">
                            <Icon aria-hidden className="size-5" />
                        </div>
                        <div className="min-w-0">
                            <h3 className="text-base font-semibold">{label}</h3>
                            <p
                                data-test={`appointment-info-value-${key}`}
                                className="text-sm break-words text-foreground"
                            >
                                {value}
                            </p>
                        </div>
                    </Card>
                </li>
            ))}
        </ul>
    );
}
