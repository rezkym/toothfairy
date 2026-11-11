import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';

import { isQueueToday } from '@/components/appointments/queue-today';
import {
    LiveQueueTodayCard,
    QueueTodaySection,
} from '@/components/appointments/queue-today-card';
import { UpcomingAppointmentList } from '@/components/appointments/upcoming-appointment-list';
import type { PatientDashboardAppointment } from '@/components/appointments/upcoming-appointment-list';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { create as booking } from '@/routes/patient/booking';

/** Props `patient/dashboard` (03-system-design §2.2, D-136): hanya pendaftaran mendatang; sapaan dari `auth.user.name`. */
type Props = {
    upcomingAppointments: PatientDashboardAppointment[];
};

/**
 * `patient/dashboard` (Beranda, design/06 §3, BOOK-06, BOOK-19; teks D-137): sapaan nama pemilik akun tanpa emoji,
 * "Pendaftaran mendatang" seluruh keluarga, tombol utama "Daftar ke dokter". Kartu "Antrean hari ini" (MT-T5.5-02,
 * D-158) paling atas setelah sapaan: satu kartu ter-poll per pendaftaran hari ini yang bernomor aktif. "Kontrol
 * berikutnya" (T6.8) dikerjakan di tiketnya.
 */
export default function Dashboard({ upcomingAppointments }: Props) {
    const { auth } = usePage().props;
    const today = upcomingAppointments.filter((appointment) =>
        isQueueToday(appointment),
    );

    return (
        <>
            <Head title="Beranda" />

            <div className="space-y-6">
                <header className="flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
                    <div className="min-w-0 space-y-1">
                        {/* Ponsel/tablet: h1 ada di top bar pasien (D-46); h1 ini hanya ≥1024px. */}
                        <h1 className="hidden text-2xl font-semibold lg:block">
                            Beranda
                        </h1>
                        <p
                            data-test="patient-home-greeting"
                            className="text-xl font-semibold break-words"
                        >
                            Halo, {auth.user.name}
                        </p>
                    </div>

                    <Button asChild className="h-11 w-full md:h-10 md:w-auto">
                        <Link
                            href={booking()}
                            data-test="patient-home-register"
                        >
                            <CalendarPlus aria-hidden />
                            Daftar ke dokter
                        </Link>
                    </Button>
                </header>

                {today.length > 0 && (
                    <QueueTodaySection>
                        {today.map((appointment) => (
                            <LiveQueueTodayCard
                                key={appointment.id}
                                appointment={appointment}
                            />
                        ))}
                    </QueueTodaySection>
                )}

                <UpcomingAppointmentList appointments={upcomingAppointments} />
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Beranda',
            href: dashboard(),
        },
    ],
};
