import { Head, setLayoutProps } from '@inertiajs/react';
import { useRef } from 'react';

import { AppointmentStatusHistory } from '@/components/appointments/appointment-status-history';
import { StaffAppointmentActions } from '@/components/appointments/staff-appointment-actions';
import type {
    StaffAppointmentDetail,
    StaffAppointmentEvent,
} from '@/components/appointments/staff-appointment-detail';
import { StaffAppointmentDetailHeader } from '@/components/appointments/staff-appointment-detail-header';
import { StaffAppointmentInfoCards } from '@/components/appointments/staff-appointment-info-cards';
import { StaffAppointmentNotices } from '@/components/appointments/staff-appointment-notices';
import { dashboard } from '@/routes/staff';
import { show as showAppointment } from '@/routes/staff/appointments';

/** Props `staff/appointments/show` (domains/04-booking/backend.md §5, D-141). */
type Props = {
    appointment: StaffAppointmentDetail;
    events: StaffAppointmentEvent[];
};

/**
 * `staff/appointments/show` (domains/04-booking/ui.md §2.4, BOOK-10, domains/04-booking/ui.md §1, D-28, teks dan pola D-142): header objek "Pendaftaran BK-…"
 * + badge + "Nomor antrean", alert alasan/ubah jadwal ditahan, kartu info, blok aksi "Batalkan pendaftaran" (dialog alasan
 * wajib), riwayat status (komponen riwayat pasien dipakai ulang, D-139). Dibuka dari persetujuan; tidak ada di menu sidebar
 * (design/03-layout-navigation-sidebar.md §2.1). Blok aksi memuat "Ubah jadwal" (MT-T4.7-02, D-143); tautan dari baris antrean (MT-T5.1-03) di tiketnya.
 */
export default function StaffAppointmentShow({ appointment, events }: Props) {
    // Sasaran fokus bila pemicu aksi hilang setelah status berubah.
    const contentRef = useRef<HTMLDivElement>(null);

    // Breadcrumb "Beranda › Pendaftaran" (D-142 butir 3); h1 <1024px di top bar = judul breadcrumb terakhir (D-46,
    // keputusan USER (b)): "Pendaftaran" saja, nomor BK lengkap ada di badan halaman.
    setLayoutProps({
        breadcrumbs: [
            { title: 'Beranda', href: dashboard() },
            { title: 'Pendaftaran', href: showAppointment(appointment.id) },
        ],
    });

    return (
        <>
            <Head title={`Pendaftaran ${appointment.reference_number}`} />

            <div
                ref={contentRef}
                tabIndex={-1}
                data-test="appointment-content"
                className="space-y-6 outline-hidden"
            >
                <StaffAppointmentDetailHeader appointment={appointment} />
                <StaffAppointmentNotices appointment={appointment} />
                <StaffAppointmentInfoCards appointment={appointment} />
                <StaffAppointmentActions
                    appointment={appointment}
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
