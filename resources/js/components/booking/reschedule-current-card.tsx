import { SummaryRow } from '@/components/booking/booking-selection';
import { formatSessionTime } from '@/components/sessions/session-options';
import { formatLongDate } from '@/lib/format-date';
import { Card } from '@/components/ui/card';

/**
 * Prop `rescheduleAppointment` halaman booking/walk-in mode ubah jadwal (domains/04-booking/backend.md §5, D-131): pendaftaran
 * LAMA; waktu ISO-8601 UTC; `reschedule_deadline_at` = batas sementara DL-45 untuk pasien, null untuk petugas.
 */
export type RescheduleAppointment = {
    id: number;
    reference_number: string;
    patient_id: number;
    patient_name: string;
    doctor_id: number;
    doctor_name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    starts_at: string;
    ends_at: string;
    status: string;
    status_label: string;
    reschedule_deadline_at: string | null;
};

/**
 * Kartu "Jadwal saat ini" di header mode ubah jadwal (domains/04-booking/ui.md §2.1, D-143 butir 3): sumur key-value hanya-baca Pasien,
 * Dokter, Cabang, Jadwal (tanggal lengkap + jam + zona cabang, design/05-ux-writing.md §15.1), No. referensi.
 */
export function RescheduleCurrentCard({
    appointment,
}: {
    appointment: RescheduleAppointment;
}) {
    return (
        <Card
            role="region"
            data-test="reschedule-current"
            aria-labelledby="reschedule-current-title"
            className="gap-3"
        >
            <h2 id="reschedule-current-title" className="text-lg font-semibold">
                Jadwal saat ini
            </h2>
            <dl className="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-lg bg-muted p-4 text-sm">
                <SummaryRow label="Pasien">
                    {appointment.patient_name}
                </SummaryRow>
                <SummaryRow label="Dokter">
                    {appointment.doctor_name}
                </SummaryRow>
                <SummaryRow label="Cabang">
                    {appointment.branch_name}
                </SummaryRow>
                <SummaryRow label="Jadwal">
                    {formatLongDate(
                        appointment.starts_at,
                        appointment.branch_timezone,
                    )}{' '}
                    ·{' '}
                    <span className="whitespace-nowrap">
                        {formatSessionTime(appointment)}
                    </span>
                </SummaryRow>
                <SummaryRow label="No. referensi">
                    <span className="tabular-nums">
                        {appointment.reference_number}
                    </span>
                </SummaryRow>
            </dl>
        </Card>
    );
}
