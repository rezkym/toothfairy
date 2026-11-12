/** Opsi `{value, label}` EnumOptionResource `MedicalRecordField` tanpa `internal_note` (03-system-design §2.2, D-170). */
export type DelegationFieldOption = { value: string; label: string };

/** Bentuk StaffDelegationResource (03-system-design §2.2, D-170); `valid_until` ISO UTC, diformat di `branch_timezone`. */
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

/** design/04 §5.2: `DelegationStatus` → tone badge (kedaluwarsa dihitung dari `valid_until`, D-170). */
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
