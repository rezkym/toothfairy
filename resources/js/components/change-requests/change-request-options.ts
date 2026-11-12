import type { OdontogramDiffEntry } from '@/components/odontogram/odontogram-options';
import type { BadgeTone } from '@/components/ui/badge';
import type {
    ChangeRequestFieldKey,
    MedicalRecordFieldKey,
} from '@/components/visits/staff-visit';

/** Nilai `ChangeRequestStatus` (glossary §5.4); label dari server (`status_label`). */
export type ChangeRequestStatus =
    | 'pending'
    | 'approved'
    | 'rejected'
    | 'conflict';

/** Item `changeRequests.data` = StaffMedicalChangeRequestResource (03-system-design §2.2, D-176); waktu ISO UTC. */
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
    can: { approve: boolean; reject: boolean };
};

/** Filter `status` (D-176): `pending` (default) atau `completed` (Disetujui/Ditolak/Konflik). */
export type ChangeRequestFilters = { status: 'pending' | 'completed' };

type PaginatorLink = { url: string | null; label: string; active: boolean };

/** Paginator Resource Laravel `{data, links, meta}` (D-176 butir b). */
export type ChangeRequestPaginator = {
    data: ChangeRequest[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        from: number | null;
        last_page: number;
        links: PaginatorLink[];
        path: string;
        per_page: number;
        to: number | null;
        total: number;
    };
};

/** design/04 §5.2: `ChangeRequestStatus` → tone badge. */
export const CHANGE_REQUEST_STATUS_TONE: Record<
    ChangeRequestStatus,
    BadgeTone
> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
    conflict: 'danger',
};

/** Total di atas tabel "21 permintaan" (design/04 §7.1, D-177 b). */
export function changeRequestsCountText(total: number): string {
    return `${total} permintaan`;
}

/** Rentang paginasi "1–20 dari 21" (design/04 §7.1, pola D-122). */
export function changeRequestRangeText(
    from: number,
    to: number,
    total: number,
): string {
    return `${from}–${to} dari ${total}`;
}

/** Nilai perbandingan: null/kosong/spasi = "—" (design/04 §7.1, D-177 c). */
export function comparisonValueText(value: string | null | undefined): string {
    return value === null || value === undefined || value.trim() === ''
        ? '—'
        : value;
}
