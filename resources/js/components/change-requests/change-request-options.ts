import type { OdontogramDiffEntry } from '@/components/odontogram/odontogram-options';
import type { BadgeTone } from '@/components/ui/badge';
import type {
    ChangeRequestFieldKey,
    MedicalRecordFieldKey,
} from '@/components/visits/staff-visit';

/** Nilai `ChangeRequestStatus` (domains/06-clinical-records/spec.md §6); label dari server (`status_label`). */
export type ChangeRequestStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'conflict';

/** Item `changeRequests.data` = StaffMedicalChangeRequestResource (domains/06-clinical-records/backend.md §5.2, D-176); waktu ISO UTC. */
export type ChangeRequest = {
    id: number;
    visit_id: number;
    patient_name: string;
    medical_record_number: string;
    doctor_name: string;
    branch_name: string;
    branch_timezone: string;
    requested_by_name: string;
    created_at: string;
    status: ChangeRequestStatus;
    status_label: string;
    reason: string;
    review_note: string | null;
    reviewed_at: string | null;
    fields: { value: ChangeRequestFieldKey; label: string }[];
    before_values: Partial<Record<MedicalRecordFieldKey, string | null>>;
    proposed_values: Partial<Record<MedicalRecordFieldKey, string | null>>;
    /** Daftar lengkap sebelum/sesudah bila permintaan memuat odontogram (D-178); null bila tidak. */
    odontogram: {
        before: OdontogramDiffEntry[];
        after: OdontogramDiffEntry[];
    } | null;
    /** Nama tindakan sebelum dan sesudah; null bila pilihan tidak diusulkan. */
    treatment_choices: { before: string[]; after: string[] } | null;
    can: { approve: boolean; reject: boolean };
};

/** Filter `status` (D-176): `pending` (default) atau `completed` (Disetujui/Ditolak/Konflik); `q` kata kunci aktif (D-255). */
export type ChangeRequestFilters = {
    status: 'pending' | 'completed';
    q: string | null;
};

/** design/04-components/02-cards-alerts-badges.md §8.2: `ChangeRequestStatus` → tone badge. */
export const CHANGE_REQUEST_STATUS_TONE: Record<
    ChangeRequestStatus,
    BadgeTone
> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
    conflict: 'danger',
};

/** Nilai perbandingan: null/kosong/spasi = "—" (design/04-components/03-tables-lists.md §Tabel dan bingkai gulir, D-177 c). */
export function comparisonValueText(value: string | null | undefined): string {
    return value === null || value === undefined || value.trim() === ''
        ? '—'
        : value;
}
