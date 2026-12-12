import { Head, Link, usePage } from '@inertiajs/react';
import { CalendarPlus } from 'lucide-react';

import { isQueueToday } from '@/components/appointments/queue-today';
import {
    LiveQueueTodayCard,
    QueueTodaySection,
} from '@/components/appointments/queue-today-card';
import { UpcomingAppointmentList } from '@/components/appointments/upcoming-appointment-list';
import type { PatientDashboardAppointment } from '@/components/appointments/upcoming-appointment-list';
import type { PatientFollowUp } from '@/components/follow-ups/follow-up';
import { NextFollowUpCard } from '@/components/follow-ups/next-follow-up-card';
import { Button } from '@/components/ui/button';
import { dashboard } from '@/routes';
import { create as booking } from '@/routes/patient/booking';

/** Props `patient/dashboard` (domains/04-booking/backend.md §5, domains/06-clinical-records/backend.md §5.2, D-136, D-189): pendaftaran mendatang + kontrol berikutnya; sapaan dari `auth.user.name`. */
type Props = {
    upcomingAppointments: PatientDashboardAppointment[];
    nextFollowUp: PatientFollowUp | null;
};

/**
 * `patient/dashboard` (Beranda, domains/04-booking/ui.md §2.2, BOOK-06, BOOK-19; teks D-137): sapaan nama pemilik akun tanpa emoji,
 * "Pendaftaran mendatang" seluruh keluarga, tombol utama "Daftar ke dokter". Kartu "Antrean hari ini" (MT-T5.5-02,
 * D-158) paling atas setelah sapaan: satu kartu ter-poll per pendaftaran hari ini yang bernomor aktif. Kartu "Kontrol
 * berikutnya" (butir 4, D-190 c) sesudah "Pendaftaran mendatang", selalu tampil (jalan masuk ke halaman Kontrol, design/03-layout-navigation.md §3).
 */
export default function Dashboard({
    upcomingAppointments,
    nextFollowUp,
}: Props) {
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

                <NextFollowUpCard followUp={nextFollowUp} />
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
