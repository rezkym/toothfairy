import type { StaffAppointmentDetail } from '@/components/appointments/staff-appointment-detail';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/**
 * Alert `staff/appointments/show` (design/06 §4, design/04 §4, 03-system-design §2.2 D-141, teks D-142 butir 4): alasan
 * penolakan (danger), alasan pembatalan (info) — hanya bila alasan ada — dan pemberitahuan bahwa ubah jadwal ditahan selama
 * ada permintaan ubah jadwal yang menunggu (info). Tanpa satu pun, tidak merender apa pun.
 */
export function StaffAppointmentNotices({
    appointment,
}: {
    appointment: StaffAppointmentDetail;
}) {
    const {
        rejection_reason: rejection,
        cancellation_reason: cancellation,
        has_pending_reschedule: pendingReschedule,
    } = appointment;

    if (rejection === null && cancellation === null && !pendingReschedule) {
        return null;
    }

    return (
        <div className="space-y-3">
            {rejection !== null && (
                <Alert variant="danger" data-test="appointment-notice-rejected">
                    <AlertTitle>Pendaftaran ditolak</AlertTitle>
                    <AlertDescription>
                        <p className="break-words">{rejection}</p>
                    </AlertDescription>
                </Alert>
            )}
            {cancellation !== null && (
                <Alert variant="info" data-test="appointment-notice-cancelled">
                    <AlertTitle>Pendaftaran dibatalkan</AlertTitle>
                    <AlertDescription>
                        <p className="break-words">{cancellation}</p>
                    </AlertDescription>
                </Alert>
            )}
            {pendingReschedule && (
                <Alert
                    variant="info"
                    data-test="appointment-notice-pending-reschedule"
                >
                    <AlertTitle>
                        Ada permintaan ubah jadwal yang menunggu persetujuan
                    </AlertTitle>
                    <AlertDescription>
                        <p>
                            Ubah jadwal ditahan sampai permintaan itu disetujui
                            atau ditolak.
                        </p>
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}
