/** Opsi `{value, label}` EnumOptionResource `MedicalRecordField` tanpa `internal_note` (domains/06-clinical-records/backend.md §5.2, D-170). */
export type DelegationFieldOption = { value: string; label: string };

/** Bentuk StaffDelegationResource (domains/06-clinical-records/backend.md §5.2, D-170); `valid_until` ISO UTC, diformat di `branch_timezone`. */
export type Delegation = {
    id: number;
    assistant_name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    allowed_fields: DelegationFieldOption[];
    can_manage_visibility: boolean;
    valid_until: string;
    status: 'active' | 'expired' | 'revoked';
    status_label: string;
};

/** Bentuk DelegationAssistantOptionResource (D-170, + `branch_timezone` D-171): satu opsi = pasangan asisten + cabang. */
export type DelegationAssistantOption = {
    assistant_user_id: number;
    name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
};

/** design/04-components/02-cards-alerts-badges.md §8.2: `DelegationStatus` → tone badge (kedaluwarsa dihitung dari `valid_until`, D-170). */
export const DELEGATION_STATUS_TONE: Record<
    Delegation['status'],
    'success' | 'neutral'
> = {
    active: 'success',
    expired: 'neutral',
    revoked: 'neutral',
};

/** Teks centang/chip izin tampilan persis D-25. */
export const MANAGE_VISIBILITY_LABEL = 'Boleh mengatur apa yang dilihat pasien';

/** Item `myDelegations` asisten (AssistantDelegationResource, D-173): bentuk StaffDelegationResource + dokter pemberi. */
export type AssistantDelegation = Delegation & {
    doctor_id: number;
    doctor_name: string;
};

/**
 * Item `requests` (dokter, hanya pending) dan `myRequests` (asisten, semua status) — StaffDelegationRequestResource D-173;
 * `requested_valid_until` ISO UTC, diformat di `branch_timezone`; `review_note` terisi saat Ditolak.
 */
export type DelegationRequest = {
    id: number;
    doctor_id: number;
    doctor_name: string;
    assistant_name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
    requested_fields: DelegationFieldOption[];
    requested_valid_until: string;
    can_manage_visibility: boolean;
    reason: string;
    status: 'pending' | 'approved' | 'rejected';
    status_label: string;
    review_note: string | null;
};

/** Opsi `doctorOptions` asisten (DelegationDoctorOptionResource, D-173): satu opsi = pasangan dokter + cabang assignment aktif. */
export type DelegationDoctorOption = {
    doctor_id: number;
    doctor_name: string;
    branch_id: number;
    branch_name: string;
    branch_timezone: string;
};

/** Isian awal sheet "Minta izin edit" dari query tab Visibilitas (DelegationRequestPrefillResource, D-173). */
export type DelegationRequestPrefill = {
    doctor_id: number;
    branch_id: number;
    can_manage_visibility: boolean;
};

/** design/04-components/02-cards-alerts-badges.md §8.2: `DelegationRequestStatus` → tone badge (D-32, D-36). */
export const DELEGATION_REQUEST_STATUS_TONE: Record<
    DelegationRequest['status'],
    'warning' | 'success' | 'danger'
> = {
    pending: 'warning',
    approved: 'success',
    rejected: 'danger',
};

/** Chip neutral per field + chip izin tampilan (teks D-25), dipakai tabel delegasi dan permintaan (D-171, D-174). */
export function delegationChips(
    fields: DelegationFieldOption[],
    canManageVisibility: boolean,
): string[] {
    return [
        ...fields.map((field) => field.label),
        ...(canManageVisibility ? [MANAGE_VISIBILITY_LABEL] : []),
    ];
}

/**
 * Kunci query empat daftar halaman `staff/delegations` (D-265, D-333); sama dengan nama paginator dan `DelegationIndexRequest`.
 * `search` = kata cari daftar itu (D-333; kunci `q` bersama tidak dipakai lagi).
 */
export const DELEGATION_KEYS = {
    page: 'delegations_page',
    sort: 'delegations_sort',
    direction: 'delegations_direction',
    perPage: 'delegations_per_page',
    search: 'delegations_q',
};
export const REQUEST_KEYS = {
    page: 'requests_page',
    sort: 'requests_sort',
    direction: 'requests_direction',
    perPage: 'requests_per_page',
    search: 'requests_q',
};
export const MY_DELEGATION_KEYS = {
    page: 'my_delegations_page',
    sort: 'my_delegations_sort',
    direction: 'my_delegations_direction',
    perPage: 'my_delegations_per_page',
    search: 'my_delegations_q',
};
export const MY_REQUEST_KEYS = {
    page: 'my_requests_page',
    sort: 'my_requests_sort',
    direction: 'my_requests_direction',
    perPage: 'my_requests_per_page',
    search: 'my_requests_q',
};

/** Prop `filters` `staff/delegations` (D-333): kata cari tiap daftar; kunci audiens lain selalu hadir (D-255), bernilai null bila tidak dikirim. */
export type DelegationFilters = {
    delegations_q: string | null;
    requests_q: string | null;
    my_delegations_q: string | null;
    my_requests_q: string | null;
};

/**
 * Prop `attention` `staff/delegations` (D-333): angka pil tab, tidak ikut hasil cari. `delegations` = delegasi Aktif yang berakhir
 * dalam 24 jam; `requests` = permintaan Menunggu (dokter: yang perlu ia setujui; asisten: permintaannya sendiri).
 */
export type DelegationAttention = { delegations: number; requests: number };

/** Kunci query tab `staff/delegations` (D-332, D-333): Delegasi = bawaan tanpa kunci, Permintaan = `?tab=permintaan`. */
export const DELEGATION_VIEW_KEY = 'tab';
export type DelegationsView = 'delegasi' | 'permintaan';
