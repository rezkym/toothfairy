import type { PatientAppointmentDetail } from '@/components/appointments/appointment-detail';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';

/**
 * Alert `patient/appointments/show` (domains/04-booking/ui.md §2.3, design/04-components/02-cards-alerts-badges.md §3, teks D-139 butir 3): alasan penolakan (danger),
 * alasan pembatalan (info) — hanya bila alasan ada — dan permintaan ubah jadwal yang menunggu (info; teks diserahkan
 * ke bagian B oleh domains/04-booking/backend.md §5 D-138). Tanpa satu pun, tidak merender apa pun.
 */
export function AppointmentNotices({
    appointment,
}: {
    appointment: PatientAppointmentDetail;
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
                        Permintaan ubah jadwal menunggu persetujuan
                    </AlertTitle>
                    <AlertDescription>
                        <p>
                            Petugas akan menyetujui atau menolak permintaan
                            Anda. Jadwal saat ini tetap berlaku sampai ada
                            keputusan.
                        </p>
                    </AlertDescription>
                </Alert>
            )}
        </div>
    );
}
