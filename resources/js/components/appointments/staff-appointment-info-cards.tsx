import { Link } from '@inertiajs/react';
import {
    CalendarDays,
    MapPin,
    Stethoscope,
    UserRound,
    UsersRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';
import { formatSessionTime } from '@/components/sessions/session-options';
import { formatLongDate } from '@/lib/format-date';
import { Card } from '@/components/ui/card';

type Card = {
    key: string;
    label: string;
    icon: LucideIcon;
    value: ReactNode;
    /** Kartu terakhir melebar dua kolom ≥768px agar tidak yatim (design/04-components/02-cards-alerts-badges.md §4, D-142 butir 2). */
    wide?: boolean;
};

/**
 * Kartu info `staff/appointments/show` (design/04-components/02-cards-alerts-badges.md §4 Kartu info, domains/04-booking/ui.md §2.4, D-142 butir 2): kotak ikon netral 40px +
 * judul 16px/600 (label) + nilai. Keputusan USER (a) 11 Nov 2026: nilai berwarna teks utama (--foreground) 14px, bukan abu.
 * Lima kartu: Pasien (nama + No. RM), Dokter, Cabang, Sesi (tanggal lengkap + rentang jam zona cabang, design/05-ux-writing.md §15.1),
 * Sumber; grid 2 kolom ≥768px, 1 kolom ponsel.
 */
export function StaffAppointmentInfoCards({
    appointment,
}: {
    appointment: StaffAppointmentDetail;
}) {
    const cards: Card[] = [
        {
            key: 'patient',
            label: 'Pasien',
            icon: UserRound,
            value: (
                <>
                    {appointment.patient_url ? (
                        <Link
                            href={appointment.patient_url}
                            aria-label={`Buka halaman pasien ${appointment.patient_name}`}
                            className="block rounded-sm text-primary outline-none hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring focus-visible:outline-solid"
                        >
                            {appointment.patient_name}
                        </Link>
                    ) : (
                        <span className="block">
                            {appointment.patient_name}
                        </span>
                    )}
                    <span className="block tabular-nums">
                        No. RM {appointment.medical_record_number}
                    </span>
                </>
            ),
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
            label: 'Sesi',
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
        {
            key: 'source',
            label: 'Sumber',
            icon: UsersRound,
            value: appointment.source_label,
            wide: true,
        },
    ];

    return (
        <ul className="grid gap-3 md:grid-cols-2 md:gap-4">
            {cards.map(({ key, label, icon: Icon, value, wide }) => (
                <li
                    key={key}
                    data-test={`appointment-info-${key}`}
                    className={wide ? 'md:col-span-2' : undefined}
                >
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
