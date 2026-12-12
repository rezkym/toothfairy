import type { BadgeTone } from '@/components/ui/badge';

/** Nilai `FollowUpStatus` (domains/06-clinical-records/spec.md §6); label tampil selalu dari server (`status_label`). */
export type FollowUpStatus = 'scheduled' | 'completed' | 'cancelled';

/**
 * Whitelist `PatientFollowUpResource` (domains/06-clinical-records/backend.md §5.2 (kontrol pasien), D-189). `due_on` = tanggal kalender lokal
 * cabang 'Y-m-d' (tanpa konversi zona) atau null; `note` = Saran kontrol.
 */
export type PatientFollowUp = {
    id: number;
    patient_name: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    due_on: string | null;
    note: string | null;
    status: FollowUpStatus;
    status_label: string;
};

/** Item `follow_ups` di `staff/visits/show` (`StaffFollowUpResource`, D-189). */
export type StaffFollowUp = {
    id: number;
    due_on: string | null;
    note: string | null;
    status: FollowUpStatus;
    status_label: string;
    can_update: boolean;
};

/** Item `follow_ups` di `staff/patients/show`: + kunjungan asal (`visit_started_at` ISO UTC) dan dokternya (D-189). */
export type StaffPatientFollowUp = StaffFollowUp & {
    visit_id: number;
    visit_started_at: string;
    doctor_name: string;
};

/** Tone badge `FollowUpStatus` (design/04-components/02-cards-alerts-badges.md §8.2): Terjadwal info, Selesai success, Dibatalkan neutral. */
const STATUS_TONE: Record<FollowUpStatus, BadgeTone> = {
    scheduled: 'info',
    completed: 'success',
    cancelled: 'neutral',
};

export function followUpStatusTone(status: FollowUpStatus): BadgeTone {
    return STATUS_TONE[status];
}
