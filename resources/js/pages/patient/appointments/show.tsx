import { Head, setLayoutProps } from '@inertiajs/react';

import { AppointmentDetailHeader } from '@/components/appointments/appointment-detail-header';
import { AppointmentInfoCards } from '@/components/appointments/appointment-info-cards';
import { AppointmentNotices } from '@/components/appointments/appointment-notices';
import { AppointmentStatusHistory } from '@/components/appointments/appointment-status-history';
import type {
    PatientAppointmentDetail,
    PatientAppointmentEvent,
} from '@/components/appointments/appointment-detail';
import { dashboard } from '@/routes';
import { show } from '@/routes/patient/appointments';

/** Props `patient/appointments/show` (03-system-design §2.2, D-138); `bookingRules` dipakai MT-T4.6-02. */
type Props = {
    appointment: PatientAppointmentDetail;
    events: PatientAppointmentEvent[];
    bookingRules: { self_cancellation_cutoff_minutes: number };
};

/**
 * `patient/appointments/show` (design/06 §3, BOOK-06, PRD §11.1 Detail booking; teks D-139): header objek
 * "Pendaftaran BK-…" + badge + "Nomor antrean", alert alasan/ubah jadwal, kartu info, riwayat status. Tombol
 * batal/tarik (MT-T4.6-02), ubah jadwal (MT-T4.7-02) dan blok antrean ter-poll (T5.5) dikerjakan di tiketnya masing-masing.
 */
export default function AppointmentShow({ appointment, events }: Props) {
    const title = `Pendaftaran ${appointment.reference_number}`;

    // Breadcrumb "Beranda › Pendaftaran BK-…"; h1 <1024px di top bar = judul breadcrumb terakhir (D-46), dengan
    // tombol Kembali ke Beranda (design/03 §3).
    setLayoutProps({
        breadcrumbs: [
            { title: 'Beranda', href: dashboard() },
            { title, href: show(appointment.id) },
        ],
        backHref: dashboard(),
    });

    return (
        <>
            <Head title={title} />

            <div className="space-y-6">
                <AppointmentDetailHeader appointment={appointment} />
                <AppointmentNotices appointment={appointment} />
                <AppointmentInfoCards appointment={appointment} />
                <AppointmentStatusHistory
                    events={events}
                    timezone={appointment.branch_timezone}
                />
            </div>
        </>
    );
}
