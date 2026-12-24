import type { Page } from '@inertiajs/core';

import type { BadgeTone } from '@/components/ui/badge';
import { savedVersion } from '@/lib/clinical-version';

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
    /** Versi baris; dikirim balik sebagai `base_version` saat mengubah isi atau status. */
    version: number;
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

/** Apakah jawaban sukses ini memang milik simpanan tindak lanjut tersebut (D-985). */
export function isFollowUpSaved(
    page: Pick<Page, 'flash'>,
    visitId: number,
    followUpId: number,
): boolean {
    return (
        savedVersion(page, {
            kind: 'follow_up',
            visit_id: visitId,
            tooth_number: null,
            follow_up_id: followUpId,
        }) !== null
    );
}
