import { Head, setLayoutProps } from '@inertiajs/react';
import { useRef } from 'react';

import { AppointmentActions } from '@/components/appointments/appointment-actions';

import { AppointmentDetailHeader } from '@/components/appointments/appointment-detail-header';
import { AppointmentInfoCards } from '@/components/appointments/appointment-info-cards';
import { AppointmentNotices } from '@/components/appointments/appointment-notices';
import { AppointmentStatusHistory } from '@/components/appointments/appointment-status-history';
import { isQueueToday } from '@/components/appointments/queue-today';
import {
    QueueTodayCard,
    QueueTodaySection,
    useMyAppointmentStatus,
} from '@/components/appointments/queue-today-card';
import type {
    PatientAppointmentDetail,
    PatientAppointmentEvent,
} from '@/components/appointments/appointment-detail';
import { dashboard } from '@/routes';
import { show } from '@/routes/patient/appointments';

/** Props `patient/appointments/show` (domains/04-booking/backend.md §5, D-138). */
type Props = {
    appointment: PatientAppointmentDetail;
    events: PatientAppointmentEvent[];
    bookingRules: { self_cancellation_cutoff_minutes: number };
};

/**
 * `patient/appointments/show` (domains/04-booking/ui.md §2.3, BOOK-06, PRD §11.1 Detail booking; teks D-139): header objek
 * "Pendaftaran BK-…" + badge + "Nomor antrean", alert alasan/ubah jadwal, kartu info, blok aksi "Ubah jadwal" (MT-T4.7-02,
 * D-143) + batal/tarik (MT-T4.6-02, D-140), riwayat status. Blok "Antrean hari ini" ter-poll (MT-T5.5-02, D-158) di
 * antara kartu info dan blok aksi bila sesi hari ini dan bernomor aktif; badge + "Nomor antrean" header ikut status
 * terbaru dari polling, tombol aksi tetap dari props (server memutuskan).
 */
export default function AppointmentShow({
    appointment,
    events,
    bookingRules,
}: Props) {
    // Sasaran fokus bila pemicu aksi hilang setelah status berubah (D-140 butir 6).
    const contentRef = useRef<HTMLDivElement>(null);
    const showQueue = isQueueToday(appointment);
    const polling = useMyAppointmentStatus(appointment.id, showQueue);
    const latest = polling.data;
    const headerAppointment =
        showQueue && latest !== null
            ? {
                  ...appointment,
                  status: latest.status,
                  status_label: latest.status_label,
                  queue_number: latest.queue_number,
              }
            : appointment;

    // Breadcrumb "Beranda › Pendaftaran"; h1 <1024px di top bar = judul breadcrumb terakhir (D-46), jadi cukup
    // "Pendaftaran" — nomor BK lengkap ada di badan halaman (keputusan USER 11 Nov 2026, D-144) — dengan tombol
    // Kembali ke Beranda (design/03-layout-navigation.md §3).
    setLayoutProps({
        breadcrumbs: [
            { title: 'Beranda', href: dashboard() },
            { title: 'Pendaftaran', href: show(appointment.id) },
        ],
        backHref: dashboard(),
    });

    return (
        <>
            <Head title={`Pendaftaran ${appointment.reference_number}`} />

            <div
                ref={contentRef}
                tabIndex={-1}
                data-test="appointment-content"
                className="-mx-4 space-y-6 px-4 outline-hidden md:mx-0 md:px-0"
            >
                <AppointmentDetailHeader appointment={headerAppointment} />
                <AppointmentNotices appointment={appointment} />
                <AppointmentInfoCards appointment={appointment} />
                {showQueue && (
                    <QueueTodaySection>
                        <QueueTodayCard
                            appointment={appointment}
                            polling={polling}
                        />
                    </QueueTodaySection>
                )}
                <AppointmentActions
                    appointment={appointment}
                    cutoffMinutes={
                        bookingRules.self_cancellation_cutoff_minutes
                    }
                    contentRef={contentRef}
                />
                <AppointmentStatusHistory
                    events={events}
                    timezone={appointment.branch_timezone}
                />
            </div>
        </>
    );
}
